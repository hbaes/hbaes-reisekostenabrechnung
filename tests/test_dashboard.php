<?php
/**
 * Test des Dashboards (ab 2.7.0): Kacheln je Recht, Erstattungen je Monat und Kostenart, letzte Aktivitäten nur mit
 * Leserecht, Startseite im Backend und Menüpunkt „Meine Reisen“.
 *
 * Läuft in einem eigenen Test-Mandanten „RKTEST…“, damit die Zahlen nicht von echten Reisen abhängen.
 *
 * @package HbaesReisekosten
 */

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Mandanten\MandantService;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;
use Hbaes\Reisekosten\Reisen\Kennzahlen;
use Hbaes\Reisekosten\Reisen\PositionService;
use Hbaes\Reisekosten\Reisen\ReiseService;

global $wpdb;
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
$fehler   = 0;
$t        = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};
$tab      = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' );
$log_tab  = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' );
$log_max  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $log_tab ) );
$basis    = get_option( 'siteurl' );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
$reisen   = array();

// Höchste Mandanten-ID vor dem Test: Aufgeräumt wird nur ein Mandant mit höherer ID UND Name „RKTEST…“.
$tab_m       = rk( Datenbank::class )->tabelle( Datenbank::TABELLE_MANDANTEN );
$mandant_max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $tab_m ) );
$mid         = 0;

// Aufräumen auch nach einem Abbruch.
register_shutdown_function(
	function () use ( &$reisen, &$benutzer, $log_tab, $log_max, $tab ) {
		global $wpdb;
		foreach ( $reisen as $id ) {
			rk( \Hbaes\Reisekosten\Belege\BelegService::class )->endgueltig_loeschen( 'reise_id = %d', array( (int) $id ) );
			foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' ) as $k ) {
				$wpdb->delete( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), array( 'reise_id' => (int) $id ) );
			}
			$wpdb->delete( $tab, array( 'id' => (int) $id ) );
		}
		foreach ( $benutzer as $bb ) {
			WP_Session_Tokens::get_instance( $bb['id'] )->destroy_all();
			wp_delete_user( $bb['id'] );
		}
		$geloescht = rk_protokoll_aufraeumen();
		echo 'Aufgeräumt: ' . count( $reisen ) . ' Reisen, ' . count( $benutzer ) . " Benutzer, $geloescht Protokolleinträge aus dem Test." . PHP_EOL;
	}
);

// Danach (Shutdown-Funktionen laufen in der Reihenfolge der Registrierung) den Test-Mandanten samt Rollen und Optionen.
register_shutdown_function(
	function () use ( &$mid, $wpdb, $tab_m, $mandant_max ) {
		if ( $mid <= 0 ) {
			return;
		}
		$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM %i WHERE id = %d', $tab_m, $mid ) );
		if ( $mid <= max( MandantRepository::STANDARD, $mandant_max ) || ! str_starts_with( $name, 'RKTEST' ) ) {
			echo "[Sicherung] Mandant #$mid wird NICHT entfernt (kein Testmandant)." . PHP_EOL;
			return;
		}
		$rest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mandant_id = %d', rk( Datenbank::class )->tabelle( 'reisen' ), $mid ) );
		if ( $rest > 0 ) {
			echo "[Sicherung] Mandant #$mid hat noch $rest Reise(n) und bleibt bestehen." . PHP_EOL;
			return;
		}
		foreach ( Rollen::ARTEN as $art ) {
			remove_role( Rollen::rolle( $art, $mid ) );
		}
		delete_option( Saetze::option( $mid ) );
		delete_option( Spesenarten::option( $mid ) );
		$wpdb->delete( $tab_m, array( 'id' => $mid ) );
		rk( MandantRepository::class )->cache_leeren();
		echo "Test-Mandant #$mid entfernt." . PHP_EOL;
	}
);

// Rollenart im Test-Mandanten; „adm“ ist der Reisekosten-Admin aller Mandanten (legt den Test-Mandanten an).
foreach ( array(
	'adm'  => 'hbaes_rk_admin',
	'anna' => 'nutzer',
	'bert' => 'nutzer',
	'gen'  => 'genehmiger',
	'abr'  => 'abrechnung',
) as $k => $rolle ) {
	$alt = get_user_by( 'login', 'rktest_' . $k );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$uid            = wp_insert_user(
		array(
			'user_login'   => 'rktest_' . $k,
			'display_name' => 'RKTEST ' . ucfirst( $k ),
			'user_pass'    => wp_generate_password(),
			'role'         => 'adm' === $k ? $rolle : 'subscriber',
		)
	);
	if ( 'adm' === $k ) {
		$mid = rk( MandantService::class )->anlegen( 'RKTEST Dashboard ' . wp_generate_password( 6, false ), $uid );
		if ( ! is_int( $mid ) || $mid <= $mandant_max ) {
			echo 'ABBRUCH: Test-Mandant nicht angelegt' . ( is_wp_error( $mid ) ? ': ' . $mid->get_error_message() : '' ) . PHP_EOL;
			$mid = is_int( $mid ) ? $mid : 0;
			return;
		}
		// Der Admin aller Mandanten sieht auf den Seiten den aktiven Mandanten: den Test-Mandanten.
		update_user_meta( $uid, Kontext::META, $mid );
	} else {
		( new WP_User( $uid ) )->set_role( Rollen::rolle( $rolle, $mid ) );
	}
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
$get   = fn( $wer, $pfad ) => wp_remote_get(
	$basis . $pfad,
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$html  = fn( $wer, $pfad ) => wp_remote_retrieve_body( $get( $wer, $pfad ) );
$post  = fn( $wer, $felder ) => wp_remote_post(
	$basis . '/wp-admin/admin-post.php',
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => $felder,
	)
);
$nonce = function ( string $wer, string $aktion ) use ( &$benutzer ) {
	$_COOKIE[ LOGGED_IN_COOKIE ] = $benutzer[ $wer ]['cookies'][1]->value;
	wp_set_current_user( $benutzer[ $wer ]['id'] );
	$n = wp_create_nonce( $aktion );
	wp_set_current_user( 0 );
	unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	return $n;
};


$an   = $benutzer['anna']['id'];
$be   = $benutzer['bert']['id'];
$ge   = $benutzer['gen']['id'];
$ab   = $benutzer['abr']['id'];
$jahr = (int) wp_date( 'Y' );
$k    = rk( Kennzahlen::class );
$rs   = rk( ReiseService::class );
$neu  = function ( string $zweck, int $wer, string $tag, float $betrag ) use ( &$reisen, $t, $rs ) {
	$id = $rs->anlegen(
		array(
			'zweck'     => 'RKTEST ' . $zweck,
			'reiseziel' => 'Linz',
			'beginn'    => $tag . ' 08:00',
			'ende'      => $tag . ' 12:00',
		),
		$wer
	);
	if ( is_wp_error( $id ) ) {
		$t( "Reise $zweck anlegen", false, $id->get_error_message() );
		return 0;
	}
	$reisen[] = $id;
	rk( PositionService::class )->position_speichern(
		'spesen',
		$id,
		array(
			'datum'          => $tag,
			'spesenart_wahl' => 'sonstige',
			'spesenart'      => 'RKTEST Gebühr',
			'betrag'         => (string) $betrag,
		),
		$wer
	);
	return $id;
};

// Reisen: Anna 1 erstattet (40 €), Anna 2 eingereicht (15 €), Anna 3 Entwurf (5 €), Bert 1 genehmigt (20 €).
$tag = sprintf( '%04d-01-15', $jahr );
$a1  = $neu( 'Anna erstattet', $an, $tag, 40.0 );
$a2  = $neu( 'Anna eingereicht', $an, $tag, 15.0 );
$a3  = $neu( 'Anna Entwurf', $an, $tag, 5.0 );
$b1  = $neu( 'Bert genehmigt', $be, $tag, 20.0 );
foreach ( array( $a1 => $an, $a2 => $an, $b1 => $be ) as $id => $wer ) {
	$rs->status_wechseln( $id, 'eingereicht', $wer );
}
$rs->status_wechseln( $a1, 'genehmigt', $ge );
$rs->status_wechseln( $b1, 'genehmigt', $ge );
$e = $rs->status_wechseln( $a1, 'erstattet', $ab, '', array( 'erstattet_auf' => 'bar', 'erstattung_bemerkung' => '' ) );
$t( 'Testreisen vorbereitet', true === $e, is_wp_error( $e ) ? $e->get_error_message() : '' );

// Kacheln.
$ka = $k->kacheln( $an, $mid, $jahr );
$t( 'Anna: 1 Entwurf (5 €)', 1 === $ka['entwurf']['anzahl'] && 5.0 === $ka['entwurf']['summe'], wp_json_encode( $ka['entwurf'] ) );
$t( 'Anna: 1 eingereicht (15 €)', 1 === $ka['eingereicht']['anzahl'] && 15.0 === $ka['eingereicht']['summe'] );
$t( 'Anna: keine Arbeitslisten', ! isset( $ka['genehmigen'] ) && ! isset( $ka['erstatten'] ) );
$t( 'Anna: erstattet 40 € (nur eigene)', 1 === $ka['erstattet']['anzahl'] && 40.0 === $ka['erstattet']['summe'], wp_json_encode( $ka['erstattet'] ) );

$kb = $k->kacheln( $be, $mid, $jahr );
$t( 'Bert: sieht Annas Erstattung nicht', 0 === $kb['erstattet']['anzahl'] );

$kg = $k->kacheln( $ge, $mid, $jahr );
$t( 'Genehmiger: 1 zu genehmigen (Anna eingereicht)', isset( $kg['genehmigen'] ) && 1 === $kg['genehmigen']['anzahl'] && 15.0 === $kg['genehmigen']['summe'], wp_json_encode( $kg['genehmigen'] ?? null ) );
$t( 'Genehmiger: keine Kachel „zu erstatten“', ! isset( $kg['erstatten'] ) );

$kab = $k->kacheln( $ab, $mid, $jahr );
$t( 'Abrechnung: 1 zu erstatten (20 €)', isset( $kab['erstatten'] ) && 1 === $kab['erstatten']['anzahl'] && 20.0 === $kab['erstatten']['summe'] );
$t( 'Abrechnung: erstattet 40 € (alle sichtbaren)', 40.0 === $kab['erstattet']['summe'] );

// Monate und Kostenarten.
$d     = $k->jahr( $ab, $mid, $jahr );
$monat = (int) wp_date( 'n' );
$t( 'Erstattung im aktuellen Monat', 40.0 === $d['monate'][ $monat ] && 40.0 === $d['summe'], wp_json_encode( $d['monate'] ) );
$t( 'Kostenart Spesen 40 €', 40.0 === $d['kostenarten']['spesen'] && 0.0 === $d['kostenarten']['fahrtkosten'] );
$t( 'Jahre enthalten das laufende Jahr', in_array( $jahr, $k->jahre( $ab, $mid ), true ) );
$leer = $k->jahr( $ab, $mid, $jahr - 5 );
$t( 'Leeres Jahr ohne Beträge', 0 === $leer['anzahl'] && 0.0 === $leer['summe'] );

// Aktivitäten: nur Reisen mit Leserecht.
$ids = fn( array $v ) => array_unique( array_map( fn( $e ) => (int) $e['reise']->id, $v ) );
$va  = $ids( $k->aktivitaeten( $an, $mid, 20 ) );
$vb  = $ids( $k->aktivitaeten( $be, $mid, 20 ) );
$vg  = $ids( $k->aktivitaeten( $ge, $mid, 20 ) );
$t( 'Aktivitäten Anna: eigene, nicht Berts', in_array( $a1, $va, true ) && ! in_array( $b1, $va, true ) );
$t( 'Aktivitäten Bert: nicht Annas', ! in_array( $a1, $vb, true ) && in_array( $b1, $vb, true ) );
$t( 'Aktivitäten Genehmiger: beide', in_array( $a1, $vg, true ) && in_array( $b1, $vg, true ) );

// Backend: Startseite = Dashboard, „Meine Reisen“ eigener Menüpunkt, alte Liste über aktion=liste.
$h = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten' );
$t( 'Startseite zeigt das Dashboard', str_contains( $h, 'hbaes-rk-dashboard' ) && str_contains( $h, 'Meine Entwürfe' ) );
$t( 'Startseite: Diagramm und Kostenarten', str_contains( $h, 'hbaes-rk-diagramm' ) && str_contains( $h, 'hbaes-rk-anteil-liste' ) );
$t( 'Menü enthält „Meine Reisen“', str_contains( $h, 'page=hbaes-reisekosten-meine' ) );
$t( 'Anna: keine Kachel „Zu genehmigen“', ! str_contains( $h, 'hbaes-rk-kachel--genehmigen' ) );
$h = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' );
$t( 'Seite „Meine Reisen“ listet eigene Reisen', str_contains( $h, 'hbaes-rk-meine-reisen' ) && str_contains( $h, 'RKTEST Anna Entwurf' ) );
$h = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=liste' );
$t( 'Alter Link aktion=liste zeigt die Liste', str_contains( $h, 'hbaes-rk-meine-reisen' ) );
$h = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten' );
$t( 'Genehmiger: Kachel „Zu genehmigen“', str_contains( $h, 'hbaes-rk-kachel--genehmigen' ) );
$h = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $a2 . '&von=genehmigen' );
$t( 'Detailseite unverändert erreichbar', str_contains( $h, 'RKTEST Anna eingereicht' ) );

// Block „Reisekosten: Dashboard“ (direkt gerendert, als Anna und ohne Anmeldung).
$t( 'Block registriert, Kategorie Reisekosten', 'hbaes-reisekosten' === ( WP_Block_Type_Registry::get_instance()->get_registered( 'hbaes-reisekosten/dashboard' )->category ?? '' ) );
wp_set_current_user( $an );
$bh = do_blocks( '<!-- wp:hbaes-reisekosten/dashboard {"mandant":' . $mid . '} /-->' );
$t( 'Block zeigt Kacheln für Anna', str_contains( $bh, 'hbaes-rk-dashboard' ) && str_contains( $bh, 'Meine Entwürfe' ) );
$t( 'Block ohne Links auf das Backend', ! str_contains( $bh, 'wp-admin/admin.php' ) );
wp_set_current_user( 0 );
$bh = do_blocks( '<!-- wp:hbaes-reisekosten/dashboard {"mandant":' . $mid . '} /-->' );
$t( 'Block ohne Anmeldung: Anmelde-Hinweis', str_contains( $bh, 'Reisekosten-Dashboard zu sehen' ) && ! str_contains( $bh, 'hbaes-rk-dashboard' ) );

echo PHP_EOL . ( 0 === $fehler ? 'Alles OK' : "$fehler Fehler" ) . PHP_EOL;
