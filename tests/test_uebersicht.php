<?php
/**
 * Test der Seiten „Übersicht“ und „Archiv“: Sichtbarkeit, Filter, Seitennavigation, Jahresabschluss und Wieder öffnen.
 *
 * Läuft in einem eigenen Test-Mandanten „RKTEST…“: Ein Jahresabschluss erfasst alle abgeschlossenen Reisen eines Jahres
 * im Mandanten, „Wieder öffnen“ alle archivierten. Im Standard-Mandanten würde das echte Reisen verändern.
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
		$mid = rk( MandantService::class )->anlegen( 'RKTEST Übersicht ' . wp_generate_password( 6, false ), $uid );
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
$hat   = fn( string $h, int $id ) => str_contains( $h, '>#' . $id . '<' );
$U     = '/wp-admin/admin.php?page=hbaes-reisekosten-uebersicht';
$A     = '/wp-admin/admin.php?page=hbaes-reisekosten-archiv';

// Testreisen anlegen.
$an  = $benutzer['anna']['id'];
$be  = $benutzer['bert']['id'];
$ge  = $benutzer['gen']['id'];
$ab  = $benutzer['abr']['id'];
$neu = function ( string $zweck, int $wer, string $beginn, string $ende ) use ( &$reisen, $t ) {
	$id = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
		array(
			'zweck'     => 'RKTEST ' . $zweck,
			'reiseziel' => 'Linz',
			'beginn'    => $beginn,
			'ende'      => $ende,
		),
		$wer
	);
	if ( is_wp_error( $id ) ) {
		$t( "Reise $zweck anlegen", false, $id->get_error_message() );
		return 0;
	}
	$reisen[] = $id;
	return $id;
};
$r1  = $neu( 'Anna 2025 erstattet', $an, '2025-03-10 08:00', '2025-03-10 18:00' );
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r1,
	array(
		'datum'          => '2025-03-10',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'Linz – Wels',
		'betrag'         => '40,00',
	),
	$an
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'eingereicht', $an );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'genehmigt', $ge );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r1, 'erstattet', $ab, '', array( 'erstattet_auf' => 'ueberweisung' ) );
$r2 = $neu( 'Bert 2025 abgelehnt', $be, '2025-06-02 08:00', '2025-06-02 17:00' );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r2, 'eingereicht', $be );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r2, 'abgelehnt', $ge, 'Nicht dienstlich.' );
$r3 = $neu( 'Anna 2025 genehmigt', $an, '2025-11-20 08:00', '2025-11-20 18:00' );
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r3,
	array(
		'datum'          => '2025-11-20',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'Linz – Graz',
		'betrag'         => '60,50',
	),
	$an
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r3, 'eingereicht', $an );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r3, 'genehmigt', $ge );
$r4 = $neu( 'Bert 2026 eingereicht', $be, '2026-02-05 08:00', '2026-02-05 18:00' );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r4, 'eingereicht', $be );
$r5 = $neu( 'Anna 2026 Entwurf', $an, '2026-04-01 08:00', '2026-04-01 18:00' );
$r6 = $neu( 'Bert 2024 erstattet', $be, '2024-09-09 08:00', '2024-09-09 18:00' );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r6, 'eingereicht', $be );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r6, 'genehmigt', $ge );
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r6, 'erstattet', $ab, '', array( 'erstattet_auf' => 'bar' ) );
$t( 'Testreisen im Test-Mandanten', $mid > $mandant_max && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id IN (' . implode( ',', array_map( 'intval', array( $r1, $r2, $r3, $r4, $r5, $r6 ) ) ) . ') AND mandant_id <> %d', $tab, $mid ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nur Ganzzahlen.
$t( 'Testreisen im richtigen Status', 'erstattet' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 )->status && 'abgelehnt' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 )->status && 'genehmigt' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r3 )->status && 'eingereicht' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r4 )->status && 'erstattet' === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r6 )->status );

// 52 eingereichte Reisen 2023 für die Seitennavigation (direkt, ohne Positionen).
for ( $i = 1; $i <= 52; $i++ ) {
	$wpdb->insert(
		$tab,
		array(
			'mandant_id'     => $mid,
			'benutzer_id'    => $be,
			'zweck'          => 'RKTEST Masse ' . $i,
			'reiseziel'      => 'Steyr',
			'beginn'         => sprintf( '2023-05-%02d 08:00:00', 1 + $i % 28 ),
			'ende'           => sprintf( '2023-05-%02d 18:00:00', 1 + $i % 28 ),
			'status'         => 'eingereicht',
			'eingereicht_am' => '2023-06-01 10:00:00',
			'erstellt_am'    => '2023-05-01 10:00:00',
			'geaendert_am'   => '2023-05-01 10:00:00',
		)
	);
	$reisen[] = (int) $wpdb->insert_id;
}

// Archivierte Reisen anderer Mandanten: dürfen sich durch den Test nicht ändern.
$fremd_archiv  = fn() => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mandant_id <> %d AND archiviert_am IS NOT NULL', $tab, $mid ) );
$fremd_vorher  = $fremd_archiv();

$sum = fn( array $ids ) => array_sum( array_map( fn( $id ) => rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $id )['gesamt'], $ids ) );

// Menü und Zugriff.
$h = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' );
$t( 'Nutzer: kein Menü Übersicht/Archiv', ! str_contains( $h, 'page=hbaes-reisekosten-uebersicht' ) && ! str_contains( $h, 'page=hbaes-reisekosten-archiv' ) );
$v = $get( 'anna', $U );
$t( 'Nutzer: Übersicht nicht erreichbar, keine Daten', ! str_contains( wp_remote_retrieve_body( $v ), 'RKTEST Bert' ) && in_array( wp_remote_retrieve_response_code( $v ), array( 403, 404 ), true ), 'HTTP ' . wp_remote_retrieve_response_code( $v ) );
foreach ( array( 'gen', 'abr', 'adm' ) as $wer ) {
	$h = $html( $wer, '/wp-admin/admin.php?page=hbaes-reisekosten-meine' );
	$t( "$wer: Menüpunkte Übersicht und Archiv", str_contains( $h, 'page=hbaes-reisekosten-uebersicht' ) && str_contains( $h, 'page=hbaes-reisekosten-archiv' ) );
}

// Sichtbarkeit.
$h = $html( 'gen', $U . '&jahr=2025' );
$t( 'Genehmiger 2025: r1, r2, r3 (alle außer Entwürfen)', $hat( $h, $r1 ) && $hat( $h, $r2 ) && $hat( $h, $r3 ) && str_contains( $h, '3 Reisen, Summe ' . number_format( $sum( array( $r1, $r2, $r3 ) ), 2, ',', '.' ) . ' €' ), 'Summe erwartet ' . $sum( array( $r1, $r2, $r3 ) ) );
$h = $html( 'gen', $U . '&jahr=2026' );
$t( 'Genehmiger 2026: r4, nicht der fremde Entwurf r5', $hat( $h, $r4 ) && ! $hat( $h, $r5 ) );
$h = $html( 'abr', $U );
$t( 'Abrechnung: nur genehmigte/erstattete (r1, r3, r6), keine abgelehnte/eingereichte', $hat( $h, $r1 ) && $hat( $h, $r3 ) && $hat( $h, $r6 ) && ! $hat( $h, $r2 ) && ! $hat( $h, $r4 ) && ! $hat( $h, $r5 ) );
$h = $html( 'adm', $U . '&jahr=2025' );
$t( 'Reisekosten-Admin sieht alles außer Entwürfen', $hat( $h, $r1 ) && $hat( $h, $r2 ) && $hat( $h, $r3 ) );
$d = $html( 'adm', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r2 );
$t( 'Reisekosten-Admin darf abgelehnte Reise öffnen', str_contains( $d, 'Nicht dienstlich.' ) && ! str_contains( $d, 'Du hast keine Berechtigung, diese Reise anzusehen.' ) );
$t( 'Reisekosten-Admin darf fremden Entwurf nicht öffnen', str_contains( $html( 'adm', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r5 ), 'Du hast keine Berechtigung, diese Reise anzusehen.' ) );

// Filter.
$h = $html( 'gen', $U . '&status=abgelehnt' );
$t( 'Filter Status abgelehnt', $hat( $h, $r2 ) && ! $hat( $h, $r1 ) && str_contains( $h, '1 Reise, Summe' ) );
$h = $html( 'gen', $U . '&antragsteller=' . $an );
$t( 'Filter Antragsteller Anna (r1, r3, kein Bert)', $hat( $h, $r1 ) && $hat( $h, $r3 ) && ! $hat( $h, $r2 ) && ! $hat( $h, $r4 ) );
$h = $html( 'gen', $U . '&antragsteller=' . $be . '&jahr=2025&status=abgelehnt' );
$t( 'Filter kombiniert', $hat( $h, $r2 ) && str_contains( $h, '1 Reise, Summe' ) );
$t( 'Auswahllisten: Jahre und Antragsteller, gewählte Werte markiert', str_contains( $h, '<option value="2023"' ) && str_contains( $h, "value=\"2025\"  selected='selected'" ) && str_contains( $h, 'RKTEST Anna' ) && str_contains( $h, "value=\"abgelehnt\"  selected='selected'" ) );
$t( 'Filter zurücksetzen angeboten', str_contains( $h, 'Filter zurücksetzen' ) );
$h = $html( 'gen', $U . '&status=quatsch&jahr=abc' );
$t( 'Ungültige Filterwerte werden ignoriert', $hat( $h, $r1 ) && $hat( $h, $r4 ) );

// Seitennavigation: Standard 20 Einträge je Seite, dann eigene Einstellung (Ansicht anpassen) 50.
$h = $html( 'gen', $U . '&jahr=2023' );
$t( 'Standard: Seite 1 mit 20 Zeilen, Seitennavigation', 20 === substr_count( $h, 'RKTEST Masse' ) && str_contains( $h, 'page-numbers' ) && str_contains( $h, '52 Reisen' ), substr_count( $h, 'RKTEST Masse' ) . ' Treffer' );
$h = $html( 'gen', $U . '&jahr=2023&paged=3' );
$t( 'Standard: Seite 3 mit 12 Zeilen', 12 === substr_count( $h, 'RKTEST Masse' ), substr_count( $h, 'RKTEST Masse' ) . ' Treffer' );
update_user_meta( $benutzer['gen']['id'], \Hbaes\Reisekosten\Admin\Seitenweise::OPTION, 50 );
$h = $html( 'gen', $U . '&jahr=2023' );
$t( 'Einstellung 50: Seite 1 mit 50 Zeilen', 50 === substr_count( $h, 'RKTEST Masse' ), substr_count( $h, 'RKTEST Masse' ) . ' Treffer' );
$h = $html( 'gen', $U . '&jahr=2023&paged=2' );
$t( 'Einstellung 50: Seite 2 mit 2 Zeilen', 2 === substr_count( $h, 'RKTEST Masse' ) );
$t( 'Feld „Einträge pro Seite“ unter „Ansicht anpassen“', str_contains( $h, \Hbaes\Reisekosten\Admin\Seitenweise::OPTION ) );

// Zurück-Link behält Filter.
$d = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r2 . '&von=uebersicht&jahr=2025&status=abgelehnt' );
$t( 'Detail: Zurück zur Übersicht mit Filtern', (bool) preg_match( '#href="[^"]*page=hbaes-reisekosten-uebersicht[^"]*(jahr=2025[^"]*status=abgelehnt|status=abgelehnt[^"]*jahr=2025)#', $d ) );

// Archiv: Jahresabschluss durch die Abrechnung.
$h = $html( 'abr', $A );
$t( 'Archiv: Jahresabschluss 2025 mit 2 abgeschlossenen, 1 offenen', (bool) preg_match( '#<strong>2025</strong></td>\s*<td[^>]*>2</td>\s*<td[^>]*>' . preg_quote( number_format( $sum( array( $r1, $r2 ) ), 2, ',', '.' ), '#' ) . ' €</td>\s*<td[^>]*><span[^>]*>1</span>#', $h ) && str_contains( $h, 'Jahr 2025 archivieren' ) );
$t( 'Archiv: kein „Wieder öffnen“ für die Abrechnung', ! str_contains( $h, 'hbaes_rk_archiv_oeffnen' ) );
$hg = $html( 'gen', $A );
$t( 'Genehmiger sieht Archiv, aber keinen Jahresabschluss', ! str_contains( $hg, 'hbaes_rk_archivieren' ) && str_contains( $hg, 'Archivierte Jahre' ) );
$r = $post(
	'gen',
	array(
		'action'   => 'hbaes_rk_archivieren',
		'jahr'     => 2024,
		'_wpnonce' => $nonce( 'gen', 'hbaes_rk_archivieren_2024' ),
	)
);
$t( 'Genehmiger kann nicht archivieren (Datenschicht)', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r6 )->archiviert_am );
preg_match( '#name="jahr" value="2025">\s*<input type="hidden" id="_wpnonce" name="_wpnonce" value="([a-f0-9]+)"#', $h, $m );
$r = $post(
	'abr',
	array(
		'action'   => 'hbaes_rk_archivieren',
		'jahr'     => 2025,
		'_wpnonce' => $m[1] ?? '',
	)
);
$t( 'Archivieren → Weiterleitung ins Archiv', str_contains( (string) wp_remote_retrieve_header( $r, 'location' ), 'page=hbaes-reisekosten-archiv' ) );
$h = $html( 'abr', $A );
$t( 'Meldung „2 Reisen des Jahres 2025 archiviert.“', str_contains( $h, '2 Reisen des Jahres 2025 archiviert.' ) );
$x1 = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 );
$t( 'r1 und r2 archiviert (von Abrechnung), r3 (offen) nicht', null !== $x1->archiviert_am && (int) $x1->archiviert_von === $ab && null !== rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 )->archiviert_am && null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r3 )->archiviert_am );
$t( 'Archivierte Jahre: 2025 mit 2 Reisen', (bool) preg_match( '#jahr=2025">2025</a></strong></td>\s*<td[^>]*>2</td>#', $h ) );
$t( 'Jahresabschluss 2025 bietet keine weiteren an (r3 noch offen)', ! str_contains( $h, 'Jahr 2025 archivieren' ) );

// Auswirkungen.
$h = $html( 'gen', $U . '&jahr=2025' );
$t( 'Übersicht: archivierte Reisen weg, offene bleibt', ! $hat( $h, $r1 ) && ! $hat( $h, $r2 ) && $hat( $h, $r3 ) );
$h = $html( 'gen', $A . '&jahr=2025' );
$t( 'Archivliste (Genehmiger): r1, r2', $hat( $h, $r1 ) && $hat( $h, $r2 ) && ! $hat( $h, $r3 ) );
$h = $html( 'abr', $A . '&jahr=2025' );
$t( 'Archivliste (Abrechnung): nur r1, nicht die abgelehnte', $hat( $h, $r1 ) && ! $hat( $h, $r2 ) );
$h = $html( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten-genehmigen&reiter=erledigt' );
$t( 'Genehmiger-Reiter „Erledigt“ ohne archivierte', ! str_contains( $h, 'RKTEST Anna 2025 erstattet' ) && ! str_contains( $h, 'RKTEST Bert 2025 abgelehnt' ) && str_contains( $h, 'RKTEST Anna 2025 genehmigt' ) );
$h = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' );
$t( 'Meine Reisen: Badges „Erstattet“ und „archiviert“', str_contains( $h, '<span class="hbaes-rk-status hbaes-rk-status--erstattet">Erstattet</span><span class="hbaes-rk-status hbaes-rk-status--archiviert">archiviert</span>' ) );
$d = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r1 );
$t( 'Detail: Hinweis und Zeile „Archiviert“', str_contains( $d, 'Diese Reise ist archiviert' ) && str_contains( $d, 'RKTEST Abr' ) );
$t( 'Archivierte Reise: kein Statuswechsel möglich', ! rk( \Hbaes\Reisekosten\Rechte\Berechtigungen::class )->darf_wechseln( $x1, 'erstattet', $ab ) && ! rk( \Hbaes\Reisekosten\Rechte\Berechtigungen::class )->darf_bearbeiten( $x1, $an ) );
preg_match( '#href="([^"]*action=hbaes_rk_pdf[^"]*)"#', $d, $m );
$p = wp_remote_get(
	html_entity_decode( $m[1] ?? '' ),
	array(
		'cookies'     => $benutzer['anna']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$t( 'PDF der archivierten Reise abrufbar', 200 === wp_remote_retrieve_response_code( $p ) && str_starts_with( wp_remote_retrieve_body( $p ), '%PDF' ) );

// Wieder öffnen.
$r = $post(
	'abr',
	array(
		'action'   => 'hbaes_rk_archiv_oeffnen',
		'jahr'     => 2025,
		'_wpnonce' => $nonce( 'abr', 'hbaes_rk_archiv_oeffnen_2025' ),
	)
);
$t( 'Abrechnung darf Archivjahr nicht öffnen', null !== rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 )->archiviert_am && str_contains( $html( 'abr', $A ), 'nur der Reisekosten-Admin' ) );
$h = $html( 'adm', $A );
$t( 'Admin sieht „Wieder öffnen“', str_contains( $h, 'hbaes_rk_archiv_oeffnen' ) );
preg_match( '#value="hbaes_rk_archiv_oeffnen">\s*<input type="hidden" name="jahr" value="2025">\s*<input type="hidden" id="_wpnonce" name="_wpnonce" value="([a-f0-9]+)"#', $h, $m );
$post(
	'adm',
	array(
		'action'   => 'hbaes_rk_archiv_oeffnen',
		'jahr'     => 2025,
		'_wpnonce' => $m[1] ?? '',
	)
);
$t( 'Admin öffnet 2025 wieder: r1, r2 nicht mehr archiviert', null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r1 )->archiviert_am && null === rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r2 )->archiviert_am && str_contains( $html( 'adm', $A ), 'Archivjahr 2025 wieder geöffnet (2 Reisen)' ) );
$r = rk( \Hbaes\Reisekosten\Reisen\Archiv::class )->archivieren( (int) wp_date( 'Y' ) + 1, $ab, $mid );
$t( 'Zukünftiges Jahr wird abgelehnt', is_wp_error( $r ) );
$t( 'Archivierte Reisen anderer Mandanten unverändert', $fremd_archiv() === $fremd_vorher );

// Protokoll.
$eintraege = $wpdb->get_results( $wpdb->prepare( 'SELECT stufe, bereich, nachricht FROM %i WHERE id > %d ORDER BY id', $log_tab, $log_max ) );
$text      = implode( "\n", array_map( fn( $e ) => "$e->stufe|$e->bereich|$e->nachricht", $eintraege ) );
$t( 'Protokoll: Jahresabschluss mit offenen', (bool) preg_match( '/info\|archiv\|Jahresabschluss 2025: 2 Reise\(n\) archiviert, 1 noch offen/u', $text ) );
$t( 'Protokoll: Wieder öffnen als Warnung', (bool) preg_match( '/warnung\|archiv\|Archivjahr 2025 wieder geöffnet/u', $text ) );
$t( 'Protokoll: verweigerte Versuche (Genehmiger archivieren, Abrechnung öffnen)', str_contains( $text, 'Zugriff verweigert: Jahr archivieren' ) && str_contains( $text, 'Zugriff verweigert: Archivjahr öffnen' ) );

$debug = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Meldungen zum Plugin', ! file_exists( $debug ) || ! str_contains( (string) file_get_contents( $debug ), 'hbaes-reisekostenabrechnung' ) );
echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
