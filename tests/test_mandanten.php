<?php
/**
 * Mandanten (2.0.0): Schema 14, Rechte je Mandant, aktiver Mandant, Einstellungen je Mandant, Sichtbarkeit,
 * Gruppenpflege, Umbenennen, Löschen, Backup und Wiederherstellung je Mandant, Oberfläche.
 *
 * Legt eigene Mandanten „RKTEST …“ an und entfernt sie am Ende physisch samt Rollen, Optionen, Beleg- und
 * Backup-Unterordner (nur die Ordner dieser Mandanten).
 *
 * @package HbaesReisekosten
 */

global $wpdb;
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Installation\Backup;
use Hbaes\Reisekosten\Installation\Schema;
use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Mandanten\MandantService;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\PositionService;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\ReiseService;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Status;
use Hbaes\Reisekosten\Belege\BelegService;

$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

$db        = rk( Datenbank::class );
$pfade     = rk( Pfade::class );
$mandanten = rk( MandantRepository::class );
$service   = rk( MandantService::class );
$kontext   = rk( Kontext::class );
$rechte    = rk( Berechtigungen::class );
$reisen    = rk( ReiseService::class );
$repo      = rk( ReiseRepository::class );
$tab_m     = $db->tabelle( Datenbank::TABELLE_MANDANTEN );

// --- Aufräumen der eigenen Mandanten (physisch), auch nach einem Abbruch ---
// Nur Mandanten, die dieser Lauf angelegt hat: ID über dem bisherigen Höchstwert UND Name „RKTEST…“. Nie den
// Standard-Mandanten, nie einen bestehenden (sonst gingen Rollen, Einstellungen und Belege echter Mandanten verloren).
$GLOBALS['rk_mandanten'] = array();
$mandant_max             = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $tab_m ) );
$mandanten_aufraeumen    = function () use ( $wpdb, $tab_m, $pfade, $mandanten, $mandant_max ) {
	foreach ( $GLOBALS['rk_mandanten'] as $mid ) {
		$mid  = (int) $mid;
		$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM %i WHERE id = %d', $tab_m, $mid ) );
		if ( $mid <= max( MandantRepository::STANDARD, $mandant_max ) || ( '' !== $name && ! str_starts_with( $name, 'RKTEST' ) ) ) {
			echo "[Sicherung] Mandant #$mid wird NICHT entfernt (kein Testmandant)." . PHP_EOL;
			continue;
		}
		// Reisen des Mandanten entfernt rk_aufraeumen() (Zweck RKTEST); hier nur Mandant, Rollen, Optionen, Ordner.
		foreach ( Rollen::ARTEN as $art ) {
			remove_role( Rollen::rolle( $art, $mid ) );
		}
		delete_option( Saetze::option( $mid ) );
		delete_option( \Hbaes\Reisekosten\Reisen\Spesenarten::option( $mid ) );
		$wpdb->delete( $tab_m, array( 'id' => $mid ) );
		foreach ( array( $pfade->belege_verzeichnis(), $pfade->backup_verzeichnis() ) as $basis ) {
			$ordner = $basis . Pfade::mandanten_ordner( $mid );
			if ( is_dir( $ordner ) && str_starts_with( basename( untrailingslashit( $ordner ) ), 'm' ) ) {
				$eintraege = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $ordner, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
				foreach ( $eintraege as $eintrag ) {
					$eintrag->isDir() ? rmdir( $eintrag->getPathname() ) : unlink( $eintrag->getPathname() );
				}
				rmdir( $ordner );
			}
		}
	}
	$GLOBALS['rk_mandanten'] = array();
	$mandanten->cache_leeren();
};
// Läuft nach rk_aufraeumen() (aus bootstrap.php), das die Testreisen samt Belegdateien schon entfernt hat.
register_shutdown_function( $mandanten_aufraeumen );

// --- Schema ---
$t( 'Schema-Version 14', (int) get_option( Schema::OPTION_SCHEMA ) >= 14 );
$t( 'Tabelle Mandanten vorhanden', $db->existiert( $tab_m ) );
$spalten_r = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $db->tabelle( 'reisen' ) ) );
$spalten_l = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $db->tabelle( Datenbank::TABELLE_LOG ) ) );
$t( 'Spalte reisen.mandant_id und log.mandant_id', in_array( 'mandant_id', $spalten_r, true ) && in_array( 'mandant_id', $spalten_l, true ) );
$t( 'Standard-Mandant steht in der Tabelle', 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d AND geloescht_am IS NULL', $tab_m, MandantRepository::STANDARD ) ) );
if ( 0 === $mandant_max ) {
	echo 'ABBRUCH: Die Mandanten-Tabelle ist leer, ohne Standard-Mandant läuft der Test nicht.' . PHP_EOL;
	return;
}
$t( 'Keine Reise ohne Mandant', 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mandant_id NOT IN ( SELECT id FROM %i )', $db->tabelle( 'reisen' ), $tab_m ) ) );
$t( 'Belege liegen im Ordner ihres Mandanten', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE dateipfad <> '' AND dateipfad NOT LIKE %s", $db->tabelle( 'belege' ), 'm%' ) ) );

// --- Rollen ---
$t( 'Globale Rolle „Admin (alle Mandanten)“', null !== get_role( Rollen::ROLLE_ADMIN ) && get_role( Rollen::ROLLE_ADMIN )->has_cap( Rollen::CAP_MANDANTEN ) );
$t( 'Standard-Rollen behalten ihre Kennung, Rechte mit m1', null !== get_role( Rollen::ROLLE_NUTZER ) && get_role( Rollen::ROLLE_NUTZER )->has_cap( 'hbaes_rk_m1_erfassen' ) && ! get_role( Rollen::ROLLE_NUTZER )->has_cap( Rollen::CAP_ERFASSEN ) );
$t( 'Admin-Rolle des Standard-Mandanten', null !== get_role( 'hbaes_rk_m1_admin' ) && get_role( 'hbaes_rk_m1_admin' )->has_cap( 'hbaes_rk_m1_verwalten' ) );
$t( 'WP-Administrator darf Mandanten verwalten', get_role( 'administrator' )->has_cap( Rollen::CAP_MANDANTEN ) );

// --- Testbenutzer ---
$basis    = untrailingslashit( get_option( 'siteurl' ) );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
foreach ( array(
	'gadm' => Rollen::ROLLE_ADMIN,      // global.
	'n1'   => Rollen::ROLLE_NUTZER,     // nur Standard.
	'g1'   => Rollen::ROLLE_GENEHMIGER, // nur Standard.
	'na'   => 'subscriber',             // bekommt Rollen in Mandant A.
	'ga'   => 'subscriber',
) as $k => $rolle ) {
	$alt = get_user_by( 'login', 'rktest_' . $k );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$uid            = wp_insert_user(
		array(
			'user_login'   => 'rktest_' . $k,
			'display_name' => 'RKTEST ' . strtoupper( $k ),
			'user_pass'    => wp_generate_password(),
			'role'         => $rolle,
		)
	);
	$token          = WP_Session_Tokens::get_instance( $uid )->create( $ablauf );
	$benutzer[ $k ] = array(
		'id'      => $uid,
		'cookies' => array(
			new WP_Http_Cookie(
				array(
					'name'  => AUTH_COOKIE,
					'value' => wp_generate_auth_cookie( $uid, $ablauf, 'auth', $token ),
				)
			),
			new WP_Http_Cookie(
				array(
					'name'  => LOGGED_IN_COOKIE,
					'value' => wp_generate_auth_cookie( $uid, $ablauf, 'logged_in', $token ),
				)
			),
		),
	);
}
$id_von = fn( $k ) => $benutzer[ $k ]['id'];
$html   = fn( $wer, $pfad ) => wp_remote_get(
	$basis . $pfad,
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 30,
	)
);

// --- Mandant anlegen ---
$verweigert = $service->anlegen( 'RKTEST verboten', $id_von( 'n1' ) );
$t( 'Nutzer darf keinen Mandanten anlegen', is_wp_error( $verweigert ) && 'rk_zugriff' === $verweigert->get_error_code() );

$a = $service->anlegen( 'RKTEST Mandant A', $id_von( 'gadm' ) );
$t( 'Globaler Admin legt Mandant an', is_int( $a ) && $a > 1, is_wp_error( $a ) ? $a->get_error_message() : '' );
if ( ! is_int( $a ) ) {
	echo PHP_EOL . "$fehler FEHLER" . PHP_EOL;
	return;
}
$GLOBALS['rk_mandanten'][] = $a;

$doppelt = $service->anlegen( 'rktest mandant a', $id_von( 'gadm' ) );
$t( 'Doppelter Name abgelehnt (ohne Groß-/Kleinschreibung)', is_wp_error( $doppelt ) && 'rk_eingabe' === $doppelt->get_error_code() );
$t( 'Rollen des Mandanten mit Namen angelegt', null !== get_role( Rollen::rolle( 'nutzer', $a ) ) && str_contains( wp_roles()->roles[ Rollen::rolle( 'genehmiger', $a ) ]['name'] ?? '', 'RKTEST Mandant A' ) );
$t( 'Rechte-Kennung mit Mandanten-ID', get_role( Rollen::rolle( 'nutzer', $a ) )->has_cap( "hbaes_rk_m{$a}_erfassen" ) );
$t( 'Rechte-Bezeichnung mit Mandantenname', str_contains( Rollen::mandanten_rechte( $a, 'RKTEST Mandant A' )[ "hbaes_rk_m{$a}_erfassen" ], 'RKTEST Mandant A' ) );

// --- Gruppenpflege ---
$t( 'Nutzer darf keine Rollen setzen', is_wp_error( $service->rollen_setzen( $a, $id_von( 'na' ), array( 'nutzer' ), $id_von( 'n1' ) ) ) );
$t( 'Rollen setzen: Nutzer in A', true === $service->rollen_setzen( $a, $id_von( 'na' ), array( 'nutzer' ), $id_von( 'gadm' ) ) );
$t( 'Rollen setzen: Genehmiger in A', true === $service->rollen_setzen( $a, $id_von( 'ga' ), array( 'nutzer', 'genehmiger', 'unsinn' ), $id_von( 'gadm' ) ) );
$t( 'Mitglieder von A', array( 'nutzer' ) === ( $service->mitglieder( $a )[ $id_von( 'na' ) ] ?? null ) && array( 'nutzer', 'genehmiger' ) === ( $service->mitglieder( $a )[ $id_von( 'ga' ) ] ?? null ) );

// --- Aktiver Mandant und Rechte ---
$t( 'Mandanten von na = nur A', array( $a ) === $kontext->mandanten_fuer( $id_von( 'na' ) ) );
$t( 'Aktiver Mandant von na = A (ohne Auswahl)', $a === $kontext->aktiv( $id_von( 'na' ) ) );
$t( 'Mandanten von n1 = nur Standard', array( 1 ) === $kontext->mandanten_fuer( $id_von( 'n1' ) ) );
$t( 'Globaler Admin: alle Mandanten', in_array( $a, $kontext->mandanten_fuer( $id_von( 'gadm' ) ), true ) && in_array( 1, $kontext->mandanten_fuer( $id_von( 'gadm' ) ), true ) );
$t( 'kann(): na erfasst in A, nicht in Standard', $rechte->kann( $id_von( 'na' ), Rollen::CAP_ERFASSEN, $a ) && ! $rechte->kann( $id_von( 'na' ), Rollen::CAP_ERFASSEN, 1 ) );
$t( 'kann(): n1 erfasst in Standard, nicht in A', $rechte->kann( $id_von( 'n1' ), Rollen::CAP_ERFASSEN, 1 ) && ! $rechte->kann( $id_von( 'n1' ), Rollen::CAP_ERFASSEN, $a ) );
$t( 'user_can() ohne Kennung gilt im aktiven Mandanten', user_can( $id_von( 'na' ), Rollen::CAP_ERFASSEN ) && ! user_can( $id_von( 'na' ), Rollen::CAP_GENEHMIGEN ) );
$t( 'Globaler Admin verwaltet jeden Mandanten', $rechte->kann( $id_von( 'gadm' ), Rollen::CAP_VERWALTEN, $a ) && $rechte->kann( $id_von( 'gadm' ), Rollen::CAP_VERWALTEN, 1 ) );
$t( 'Mandant setzen: nur Mandanten mit Rechten', false === $kontext->setzen( $id_von( 'n1' ), $a ) && 1 === $kontext->aktiv( $id_von( 'n1' ) ) );

// --- Reisen im Mandanten ---
$reise = fn( string $zweck, int $uid, int $mandant ) => $reisen->anlegen(
	array(
		'zweck'      => $zweck,
		'reiseziel'  => 'Graz',
		'beginn'     => '2026-11-10T08:00',
		'ende'       => '2026-11-10T18:00',
		'mandant_id' => $mandant,
	),
	$uid
);
$falsch = $reise( 'RKTEST falscher Mandant', $id_von( 'na' ), 1 );
$t( 'Reise in fremdem Mandanten abgelehnt', is_wp_error( $falsch ) && 'rk_zugriff' === $falsch->get_error_code() );
$ra = $reise( 'RKTEST Reise A', $id_von( 'na' ), $a );
$t( 'Reise in A angelegt', is_int( $ra ), is_wp_error( $ra ) ? $ra->get_error_message() : '' );
$t( 'Reise trägt Mandant A', is_int( $ra ) && $a === (int) $repo->holen( $ra )->mandant_id );
$t( 'Ohne mandant_id: aktiver Mandant', is_int( $r0 = $reisen->anlegen( array( 'zweck' => 'RKTEST ohne Mandant', 'reiseziel' => 'Graz', 'beginn' => '2026-11-11T08:00', 'ende' => '2026-11-11T18:00' ), $id_von( 'na' ) ) ) && $a === (int) $repo->holen( $r0 )->mandant_id );

// --- Einstellungen je Mandant (nur per Filter, nichts gespeichert) ---
$t( 'Optionsname je Mandant', 'hbaes_reisekosten_saetze' === Saetze::option( 1 ) && "hbaes_reisekosten_saetze_m{$a}" === Saetze::option( $a ) && $a === Saetze::mandant_aus_option( Saetze::option( $a ) ) );
$filter = fn( $wert ) => array_merge( is_array( $wert ) ? $wert : array(), array( 'km_pkw' => 0.5, 'mandant_in_ueberschrift' => 0 ) );
add_filter( 'option_' . Saetze::option( $a ), $filter );
add_filter( 'default_option_' . Saetze::option( $a ), $filter );
$saetze = rk( Saetze::class );
$t( 'km-Satz in A eigen, Standard unverändert', 0.5 === (float) $saetze->alle( $a )['km_pkw'] && 0.5 !== (float) $saetze->alle( 1 )['km_pkw'] );
$fahrt = rk( PositionService::class )->position_speichern(
	'fahrtkosten',
	$ra,
	array(
		'datum'          => '2026-11-10',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'RKTEST Linz – Graz',
		'kilometer'      => '100',
	),
	$id_von( 'na' )
);
$t( 'Fahrt in A mit dem km-Satz von A berechnet', is_int( $fahrt ) && 50.0 === (float) $repo->position_holen( 'fahrtkosten', $fahrt )->betrag, is_int( $fahrt ) ? (string) $repo->position_holen( 'fahrtkosten', $fahrt )->betrag : '' );

$anzeige = rk( Anzeige::class );
$t( 'Überschrift ohne Namen, wenn in A ausgeschaltet', 'Meine Reisen' === $anzeige->ueberschrift( 'Meine Reisen', $a ) );
$standard_titel = $anzeige->ueberschrift( 'Meine Reisen', 1 );
$t( 'Überschrift im Standard mit Namen (Standardwert)', ! $saetze->mandant_in_ueberschrift( 1 ) || str_starts_with( $standard_titel, 'Meine Reisen – ' ) );

// --- Sichtbarkeit und Workflow über Mandanten hinweg ---
$reisen->status_wechseln( $ra, Status::EINGEREICHT, $id_von( 'na' ) );
$obj = $repo->holen( $ra );
$t( 'Genehmiger des Standards sieht Reise in A nicht', ! $rechte->darf_ansehen( $obj, $id_von( 'g1' ) ) );
$t( 'Genehmiger des Standards darf in A nicht genehmigen', ! $rechte->darf_wechseln( $obj, Status::GENEHMIGT, $id_von( 'g1' ) ) );
$t( 'Genehmiger von A sieht und genehmigt', $rechte->darf_ansehen( $obj, $id_von( 'ga' ) ) && $rechte->darf_wechseln( $obj, Status::GENEHMIGT, $id_von( 'ga' ) ) );
$liste_g1 = $repo->nach_status( array( Status::EINGEREICHT ), $id_von( 'g1' ), 'eingereicht_am', false, 200, 1 );
$t( 'Arbeitsliste Standard enthält Reise aus A nicht', ! in_array( $ra, array_map( 'intval', wp_list_pluck( $liste_g1, 'id' ) ), true ) );
$liste_ga = $repo->nach_status( array( Status::EINGEREICHT ), $id_von( 'ga' ), 'eingereicht_am', false, 200, $a );
$t( 'Arbeitsliste A enthält die Reise', in_array( $ra, array_map( 'intval', wp_list_pluck( $liste_ga, 'id' ) ), true ) );
$t( 'Genehmigen in A', true === $reisen->status_wechseln( $ra, Status::GENEHMIGT, $id_von( 'ga' ) ) );
$t( 'Protokoll trägt Mandant A', $a === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT mandant_id FROM %i WHERE kontext LIKE %s ORDER BY id DESC LIMIT 1', $db->tabelle( Datenbank::TABELLE_LOG ), '%"reise_id":' . $ra . '%' ) ) );

// --- Umbenennen ---
$t( 'Umbenennen', true === $service->umbenennen( $a, 'RKTEST Mandant A2', $id_von( 'gadm' ) ) && 'RKTEST Mandant A2' === $mandanten->name( $a ) );
$t( 'Rollenname folgt dem neuen Namen', str_contains( wp_roles()->roles[ Rollen::rolle( 'nutzer', $a ) ]['name'] ?? '', 'RKTEST Mandant A2' ) );
$t( 'Standard nicht löschbar', is_wp_error( $service->loeschen( 1, $id_von( 'gadm' ) ) ) );
$t( 'Mandant mit Reisen nicht löschbar', is_wp_error( $service->loeschen( $a, $id_von( 'gadm' ) ) ) );

// --- Backup und Wiederherstellung eines Mandanten ---
$c = $service->anlegen( 'RKTEST Mandant C', $id_von( 'gadm' ) );
$GLOBALS['rk_mandanten'][] = $c;
$service->rollen_setzen( $c, $id_von( 'na' ), array( 'nutzer' ), $id_von( 'gadm' ) );
$rc    = $reise( 'RKTEST Reise C', $id_von( 'na' ), $c );
$beleg = rk( BelegService::class )->ablegen( $rc, rk_testdateien() . 'ticket.jpg', 'ticket.jpg', 'RKTEST Ticket', $id_von( 'na' ) );
$pfad  = is_int( $beleg ) ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT dateipfad FROM %i WHERE id = %d', $db->tabelle( 'belege' ), $beleg ) ) : '';
$t( 'Beleg liegt im Ordner von C', str_starts_with( $pfad, "m{$c}/" ) && is_file( $pfade->belege_verzeichnis() . $pfad ), $pfad );

$name = $service->backup_erstellen( $c, $id_von( 'gadm' ) );
$ziel = $pfade->backup_verzeichnis() . Pfade::mandanten_ordner( $c ) . ( is_string( $name ) ? $name : '' ) . '/';
$t( 'Backup von C erstellt', is_string( $name ) && is_file( $ziel . Backup::DATEI_DATEN ) && is_file( $ziel . 'belege/' . $pfad ), is_wp_error( $name ) ? $name->get_error_message() : $ziel );
$json = is_string( $name ) ? json_decode( (string) file_get_contents( $ziel . Backup::DATEI_DATEN ), true ) : array();
$t( 'Backup enthält nur Reisen von C, Rollen und Mandant', array( $rc ) === array_map( 'intval', wp_list_pluck( $json['tabellen']['reisen'] ?? array(), 'id' ) ) && 'RKTEST Mandant C' === ( $json['mandant']['name'] ?? '' ) && array( 'nutzer' ) === ( $json['rollen']['rktest_na'] ?? null ) );
$t( 'Belege bleiben beim Backup an Ort und Stelle', is_file( $pfade->belege_verzeichnis() . $pfad ) );
$t( 'Wiederherstellen in Mandant mit Reisen abgelehnt', is_wp_error( $service->backup_wiederherstellen( $c, (string) $name, $id_von( 'gadm' ) ) ) );

// C „verlieren“: Reise, Beleg und Mandant physisch weg (nur Testdaten), Rollen entfernen.
wp_delete_file( $pfade->belege_verzeichnis() . $pfad );
$wpdb->delete( $db->tabelle( 'belege' ), array( 'reise_id' => $rc ) );
$wpdb->delete( $db->tabelle( 'verpflegung' ), array( 'reise_id' => $rc ) );
$wpdb->delete( $db->tabelle( 'reisen' ), array( 'id' => $rc ) );
$wpdb->delete( $tab_m, array( 'id' => $c ) );
foreach ( Rollen::ARTEN as $art ) {
	remove_role( Rollen::rolle( $art, $c ) );
}
$mandanten->cache_leeren();
$t( 'Mandant C entfernt', ! $mandanten->existiert( $c ) && null === get_role( Rollen::rolle( 'nutzer', $c ) ) );

$t( 'Nutzer darf nicht wiederherstellen', is_wp_error( $service->backup_wiederherstellen( $c, (string) $name, $id_von( 'n1' ) ) ) );
$neu = $service->backup_wiederherstellen( $c, (string) $name, $id_von( 'gadm' ) );
$t( 'Backup wiederhergestellt, Mandant mit alter ID', $c === $neu, is_wp_error( $neu ) ? $neu->get_error_message() : (string) $neu );
$mandanten->cache_leeren();
$zurueck = $repo->holen( $rc );
$t( 'Mandant C mit Namen zurück', 'RKTEST Mandant C' === $mandanten->name( $c ) );
$t( 'Reise C mit alter ID und Mandant', $zurueck && $c === (int) $zurueck->mandant_id && 'RKTEST Reise C' === $zurueck->zweck );
$pfad_neu = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT dateipfad FROM %i WHERE reise_id = %d', $db->tabelle( 'belege' ), $rc ) );
$t( 'Beleg-Datei zurück im Ordner von C', str_starts_with( $pfad_neu, "m{$c}/" ) && is_file( $pfade->belege_verzeichnis() . $pfad_neu ), $pfad_neu );
$t( 'Rolle des Benutzers in C wiederhergestellt', in_array( Rollen::rolle( 'nutzer', $c ), get_userdata( $id_von( 'na' ) )->roles, true ) );
$t( 'Backup als wiederhergestellt markiert', is_dir( untrailingslashit( $ziel ) . Backup::SUFFIX_WIEDERHERGESTELLT ) );

// --- Oberfläche ---
$r = $html( 'gadm', '/wp-admin/admin.php?page=hbaes-reisekosten-mandanten' );
$t( 'Seite Mandanten für globalen Admin', 200 === wp_remote_retrieve_response_code( $r ) && str_contains( wp_remote_retrieve_body( $r ), 'RKTEST Mandant A2' ) );
$r = $html( 'n1', '/wp-admin/admin.php?page=hbaes-reisekosten-mandanten' );
$t( 'Seite Mandanten für Nutzer gesperrt', 200 !== wp_remote_retrieve_response_code( $r ) );
$r = $html( 'na', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' );
$b = wp_remote_retrieve_body( $r );
$t( 'Meine Reisen mit Umschalter (zwei Mandanten)', 200 === wp_remote_retrieve_response_code( $r ) && str_contains( $b, 'hbaes-rk-mandant-wahl' ) && str_contains( $b, 'RKTEST Reise A' ) );
$r = $html( 'n1', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' );
$b = wp_remote_retrieve_body( $r );
$t( 'Nutzer des Standards: kein Umschalter, keine Reise aus A', 200 === wp_remote_retrieve_response_code( $r ) && ! str_contains( $b, 'hbaes-rk-mandant-wahl' ) && ! str_contains( $b, 'RKTEST Reise A' ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
