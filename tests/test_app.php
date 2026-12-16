<?php
/**
 * Test der neuen Oberfläche (ab 3.0.0): REST-Endpunkte der App (Rest\AppApi: Kontext, Listen, Detail, Kopfdaten,
 * Dashboard, Archiv) mit Rechten je Rolle, Schalter und Rückfall auf die klassische Ansicht (Admin\App) sowie die
 * Ausgabe der Seiten über HTTP.
 *
 * Läuft in einem eigenen Test-Mandanten „RKTEST…“. Die Endpunkte werden im selben Prozess über rest_do_request()
 * aufgerufen (dieselbe Rechteprüfung wie über HTTP), die Seiten über HTTP mit Testbenutzern.
 *
 * @package HbaesReisekosten
 */

use Hbaes\Reisekosten\Admin\App;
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
$tab      = rk( Datenbank::class )->tabelle( 'reisen' );
$basis    = get_option( 'siteurl' );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
$reisen   = array();

// Höchste Mandanten-ID vor dem Test: Aufgeräumt wird nur ein Mandant mit höherer ID UND Name „RKTEST…“.
$tab_m       = rk( Datenbank::class )->tabelle( Datenbank::TABELLE_MANDANTEN );
$mandant_max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $tab_m ) );
$mid         = 0;

// Aufräumen: Reisen, Benutzer, Protokoll, danach der Test-Mandant. Einmal, auch nach einer Ausnahme.
$aufraeumen = function () use ( &$reisen, &$benutzer, &$mid, $tab, $tab_m, $mandant_max ) {
	static $erledigt = false;
	global $wpdb;
	if ( $erledigt ) {
		return;
	}
	$erledigt = true;
	// Auch Reisen, die über die API entstanden sind (Mandant des Tests).
	if ( $mid > $mandant_max ) {
		$reisen = array_unique( array_merge( $reisen, array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE mandant_id = %d', $tab, $mid ) ) ) ) );
	}
	foreach ( $reisen as $id ) {
		rk( \Hbaes\Reisekosten\Belege\BelegService::class )->endgueltig_loeschen( 'reise_id = %d', array( (int) $id ) );
		foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen', 'belege' ) as $k ) {
			$wpdb->delete( rk( Datenbank::class )->tabelle( $k ), array( 'reise_id' => (int) $id ) );
		}
		$wpdb->delete( $tab, array( 'id' => (int) $id ) );
	}
	foreach ( $benutzer as $bb ) {
		WP_Session_Tokens::get_instance( $bb['id'] )->destroy_all();
		wp_delete_user( $bb['id'] );
	}
	$geloescht = rk_protokoll_aufraeumen();
	echo 'Aufgeräumt: ' . count( $reisen ) . ' Reisen, ' . count( $benutzer ) . " Benutzer, $geloescht Protokolleinträge aus dem Test." . PHP_EOL;

	if ( $mid <= 0 ) {
		return;
	}
	$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM %i WHERE id = %d', $tab_m, $mid ) );
	if ( $mid <= max( MandantRepository::STANDARD, $mandant_max ) || ! str_starts_with( $name, 'RKTEST' ) ) {
		echo "[Sicherung] Mandant #$mid wird NICHT entfernt (kein Testmandant)." . PHP_EOL;
		return;
	}
	$rest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mandant_id = %d', $tab, $mid ) );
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
};
register_shutdown_function( $aufraeumen );
set_exception_handler(
	function ( Throwable $e ) use ( $aufraeumen ) {
		echo 'Abbruch: ' . $e->getMessage() . PHP_EOL;
		$aufraeumen();
	}
);

// Rollen im Test-Mandanten; „adm“ ist der Reisekosten-Admin aller Mandanten (legt den Test-Mandanten an).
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
	$uid = wp_insert_user(
		array(
			'user_login'   => 'rktest_' . $k,
			'display_name' => 'RKTEST ' . ucfirst( $k ),
			'user_pass'    => wp_generate_password(),
			'role'         => 'adm' === $k ? $rolle : 'subscriber',
		)
	);
	if ( 'adm' === $k ) {
		$mid = rk( MandantService::class )->anlegen( 'RKTEST App ' . wp_generate_password( 6, false ), $uid );
		if ( ! is_int( $mid ) || $mid <= $mandant_max ) {
			echo 'ABBRUCH: Test-Mandant nicht angelegt' . ( is_wp_error( $mid ) ? ': ' . $mid->get_error_message() : '' ) . PHP_EOL;
			$mid = is_int( $mid ) ? $mid : 0;
			return;
		}
		update_user_meta( $uid, Kontext::META, $mid );
	} else {
		( new WP_User( $uid ) )->set_role( Rollen::rolle( $rolle, $mid ) );
	}
	// bootstrap.php markiert Testbenutzer als „klassisch“; hier gilt die neue Oberfläche.
	delete_user_meta( $uid, App::META_KLASSISCH );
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
$an = $benutzer['anna']['id'];
$be = $benutzer['bert']['id'];
$ge = $benutzer['gen']['id'];
$ab = $benutzer['abr']['id'];
$ad = $benutzer['adm']['id'];

/**
 * REST-Anfrage im selben Prozess als Benutzer.
 *
 * @return array{0: int, 1: mixed} Status und Daten.
 */
$rest = function ( int $uid, string $methode, string $pfad, array $daten = array() ): array {
	wp_set_current_user( $uid );
	$teile   = explode( '?', $pfad, 2 );
	$anfrage = new WP_REST_Request( $methode, '/hbaes-reisekosten/v1' . $teile[0] );
	if ( isset( $teile[1] ) ) {
		parse_str( $teile[1], $query );
		$anfrage->set_query_params( $query );
	}
	if ( $daten ) {
		$anfrage->set_body_params( $daten );
	}
	$antwort = rest_do_request( $anfrage );
	$status  = $antwort->get_status();
	$inhalt  = rest_get_server()->response_to_data( $antwort, false );
	wp_set_current_user( 0 );
	return array( $status, $inhalt );
};
$get = fn( $wer, $pfad ) => wp_remote_get(
	$basis . $pfad,
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);

// ------------------------------------------------------------------ Kontext
list( $s, $d ) = $rest( 0, 'GET', '/kontext' );
$t( 'Ohne Anmeldung: 401', 401 === $s, (string) $s );
list( $s, $d ) = $rest( $an, 'GET', '/kontext' );
$t( 'Kontext: aktiver Mandant und Rechte der Nutzerin', 200 === $s && $mid === $d['mandant'] && true === $d['rechte']['erfassen'] && false === $d['rechte']['genehmigen'] && false === $d['rechte']['uebersicht'], wp_json_encode( $d['rechte'] ?? $d ) );
$t( 'Kontext: Wertelisten und Überschriften', isset( $d['verkehrsmittel']['pkw_privat'], $d['erstattungswege']['ueberweisung'], $d['status']['entwurf'], $d['titel']['meine'] ) && $d['pro_seite'] >= 5 );
list( $s, $d ) = $rest( $ab, 'GET', '/kontext' );
$t( 'Kontext der Abrechnung: erstatten, Übersicht, Jahresabschluss', true === $d['rechte']['erstatten'] && true === $d['rechte']['uebersicht'] && true === $d['rechte']['archivieren'] && false === $d['rechte']['archiv_oeffnen'] );

// ------------------------------------------------------------------ Reise anlegen, ändern, lesen
list( $s, $d ) = $rest(
	$an,
	'POST',
	'/reisen',
	array(
		'zweck'     => 'RKTEST App Reise',
		'reiseziel' => 'Graz',
		'beginn'    => '2025-05-05T08:00',
		'ende'      => '2025-05-06T18:00',
		'bemerkung' => "Zeile 1\nZeile 2",
	)
);
$id = (int) ( $d['id'] ?? 0 );
if ( $id > 0 ) {
	$reisen[] = $id;
}
$t( 'Reise anlegen: 201 mit Detail', 201 === $s && $id > 0 && 'entwurf' === $d['reise']['status'] && $mid === $d['reise']['mandant'], (string) $s . ' ' . wp_json_encode( $d['message'] ?? '' ) );
$t( 'Detail: bearbeitbar, Einreichen erlaubt, zwei Verpflegungstage', true === $d['reise']['bearbeitbar'] && true === $d['reise']['aktionen']['einreichen'] && false === $d['reise']['aktionen']['genehmigen'] && 2 === count( (array) $d['reise']['verpflegung'] ) );
$t( 'Detail: Bemerkung mit Zeilenumbruch, Formularwerte', "Zeile 1\nZeile 2" === $d['reise']['bemerkung'] && '2025-05-05T08:00' === $d['reise']['beginn'] && '2025-05-05' === $d['reise']['formular']['von'] && '2025-05-06' === $d['reise']['formular']['bis'] );

list( $s, $d ) = $rest( $an, 'POST', '/reisen', array( 'zweck' => 'RKTEST App falsch', 'reiseziel' => 'X', 'beginn' => '2025-05-06T08:00', 'ende' => '2025-05-05T08:00' ) );
$t( 'Ende vor Beginn: 400 rk_eingabe', 400 === $s && 'rk_eingabe' === ( $d['code'] ?? '' ), (string) $s );

list( $s, $d ) = $rest( $be, 'GET', "/reisen/$id/detail" );
$t( 'Fremde Reise lesen: 404', 404 === $s, (string) $s );
list( $s, $d ) = $rest( $be, 'PUT', "/reisen/$id", array( 'zweck' => 'RKTEST gehackt', 'reiseziel' => 'X', 'beginn' => '2025-05-05T08:00', 'ende' => '2025-05-06T18:00' ) );
$t( 'Fremde Reise ändern: 403 rk_zugriff', 403 === $s && 'rk_zugriff' === ( $d['code'] ?? '' ), (string) $s );
list( $s, $d ) = $rest( $an, 'PUT', "/reisen/$id", array( 'zweck' => 'RKTEST App Reise', 'reiseziel' => 'Graz-Mitte', 'beginn' => '2025-05-05T08:00', 'ende' => '2025-05-07T18:00' ) );
$t( 'Kopfdaten ändern: neues Ziel, drei Verpflegungstage', 200 === $s && 'Graz-Mitte' === $d['reise']['reiseziel'] && 3 === count( (array) $d['reise']['verpflegung'] ), (string) $s );

list( $s, $d ) = $rest( $an, 'POST', "/reisen/$id/positionen/fahrtkosten", array( 'datum' => '2025-05-05', 'verkehrsmittel' => 'pkw_privat', 'strecke' => 'Linz – Graz', 'kilometer' => '200' ) );
list( $s, $d ) = $rest( $an, 'GET', "/reisen/$id/detail" );
$t( 'Fahrt über die bestehende API, Detail mit Satz und Summe', 1 === count( $d['fahrtkosten'] ) && 200.0 === $d['fahrtkosten'][0]['kilometer'] && $d['summen']['fahrtkosten'] > 0 && 'Privat-Pkw' === $d['fahrtkosten'][0]['verkehrsmittel_text'] );
$t( 'Detail: PDF-Link mit Nonce, nicht HTML-kodiert', str_contains( $d['pdf'], 'action=hbaes_rk_pdf' ) && str_contains( $d['pdf'], '&_wpnonce=' ) && ! str_contains( $d['pdf'], '&amp;' ) );

// ------------------------------------------------------------------ Listen und Workflow
list( $s, $d ) = $rest( $an, 'GET', '/reisen?ansicht=meine' );
$t( 'Meine Reisen: eigene Reise mit Summe', 200 === $s && 1 === $d['anzahl'] && $id === $d['reisen'][0]['id'] && $d['summe'] > 0 );
list( $s, $d ) = $rest( $be, 'GET', '/reisen?ansicht=meine' );
$t( 'Meine Reisen eines anderen: leer', 200 === $s && 0 === $d['anzahl'] );
list( $s, $d ) = $rest( $an, 'GET', '/reisen?ansicht=genehmigen' );
$t( 'Nutzerin: Zu genehmigen verweigert (403)', 403 === $s );
list( $s, $d ) = $rest( $ge, 'GET', '/reisen?ansicht=genehmigen' );
$t( 'Genehmiger: Entwurf nicht in der Liste', 200 === $s && 0 === $d['anzahl'] && 0 === $d['offen'] );

$rest( $an, 'POST', "/reisen/$id/status", array( 'neu' => 'eingereicht' ) );
list( $s, $d ) = $rest( $ge, 'GET', '/reisen?ansicht=genehmigen' );
$t( 'Nach dem Einreichen: Zu genehmigen „Offen (1)“ mit Datum', 1 === $d['offen'] && 1 === $d['anzahl'] && '' !== $d['reisen'][0]['datum_text'] && 'RKTEST Anna' === $d['reisen'][0]['antragsteller'] );
list( $s, $d ) = $rest( $ge, 'GET', "/reisen/$id/detail" );
$t( 'Genehmiger: Genehmigen und Ablehnen erlaubt, nicht bearbeitbar', true === $d['aktionen']['genehmigen'] && true === $d['aktionen']['ablehnen'] && false === $d['bearbeitbar'] && false === $d['aktionen']['zurueckziehen'] );
list( $s, $d ) = $rest( $an, 'GET', "/reisen/$id/detail" );
$t( 'Antragstellerin: Zurückziehen erlaubt, Hinweis „gesperrt“', true === $d['aktionen']['zurueckziehen'] && ! empty( $d['hinweise'] ) );
list( $s, $d ) = $rest( $an, 'PUT', "/reisen/$id", array( 'zweck' => 'RKTEST App Reise', 'reiseziel' => 'Graz', 'beginn' => '2025-05-05T08:00', 'ende' => '2025-05-07T18:00' ) );
$t( 'Eingereichte Reise ändern: 403', 403 === $s, (string) $s );

$rest( $ge, 'POST', "/reisen/$id/status", array( 'neu' => 'genehmigt' ) );
list( $s, $d ) = $rest( $ge, 'GET', '/reisen?ansicht=genehmigen&reiter=erledigt' );
$t( 'Reiter „Erledigt“: genehmigte Reise', 'erledigt' === $d['reiter'] && 1 === $d['anzahl'] && 'genehmigt' === $d['reisen'][0]['status'] );
list( $s, $d ) = $rest( $ab, 'GET', '/reisen?ansicht=erstatten' );
$t( 'Zu erstatten: Reise offen', 1 === $d['offen'] && $id === $d['reisen'][0]['id'] );
$rest( $ab, 'POST', "/reisen/$id/status", array( 'neu' => 'erstattet', 'erstattet_auf' => 'bar' ) );
list( $s, $d ) = $rest( $ab, 'GET', '/reisen?ansicht=erstatten&reiter=erstattet' );
$t( 'Reiter „Erstattet“: mit Zahlungsweg', 'erstattet' === $d['reiter'] && 1 === $d['anzahl'] && 'Bar' === $d['reisen'][0]['erstattet_auf'], wp_json_encode( $d['reisen'][0]['erstattet_auf'] ?? '' ) );

// ------------------------------------------------------------------ Übersicht, Dashboard, Archiv
list( $s, $d ) = $rest( $an, 'GET', '/reisen?ansicht=uebersicht' );
$t( 'Nutzerin: Übersicht verweigert (403)', 403 === $s );
list( $s, $d ) = $rest( $ab, 'GET', '/reisen?ansicht=uebersicht' );
$t( 'Übersicht der Abrechnung: 1 Reise, CSV-Link mit Mandant, Filterwerte', 200 === $s && 1 === $d['anzahl'] && str_contains( $d['csv'], 'mandant=' . $mid ) && in_array( 2025, $d['optionen']['jahre'], true ) && 1 === count( $d['optionen']['antragsteller'] ) );
list( $s, $d ) = $rest( $ab, 'GET', '/reisen?ansicht=uebersicht&status=genehmigt&seite=9' );
$t( 'Übersicht: Filter Status, Seite über dem Ende wird die letzte', 0 === $d['anzahl'] && 'genehmigt' === $d['filter']['status'] && 1 === $d['seite'] && '' === $d['csv'] );
list( $s, $d ) = $rest( $ab, 'GET', '/reisen?ansicht=uebersicht&status=quatsch&jahr=2025' );
$t( 'Übersicht: ungültiger Status wird ignoriert', 1 === $d['anzahl'] && '' === $d['filter']['status'] && 2025 === $d['filter']['jahr'] );

list( $s, $d ) = $rest( $ab, 'GET', '/dashboard?jahr=1999' );
$jahr_jetzt    = (int) wp_date( 'Y' );
$t( 'Dashboard: ungültiges Jahr → aktuelles, Erstattung im Jahr gezählt', 200 === $s && $jahr_jetzt === $d['jahr'] && 1 === $d['kacheln']['erstattet']['anzahl'] && 12 === count( $d['monate'] ) && 4 === count( $d['kostenarten'] ), (string) ( $d['jahr'] ?? $s ) );
$t( 'Dashboard: letzte Aktivitäten mit Reise', ! empty( $d['aktivitaeten'] ) && $id === $d['aktivitaeten'][0]['reise'] );

list( $s, $d ) = $rest( $an, 'POST', '/archiv/2025' );
$t( 'Nutzerin: Jahresabschluss verweigert', 403 === $s, (string) $s );
list( $s, $d ) = $rest( $ab, 'GET', '/reisen?ansicht=archiv' );
$t( 'Archiv vorher: 2025 archivierbar, noch kein Archivjahr', 0 === $d['anzahl'] && 2025 === ( $d['abschluss']['kandidaten'][0]['jahr'] ?? 0 ) && empty( $d['abschluss']['jahre'] ) && false === $d['abschluss']['darf_oeffnen'] );
list( $s, $d ) = $rest( $ab, 'POST', '/archiv/2025' );
$t( 'Jahresabschluss 2025: 1 Reise', 200 === $s && 1 === $d['anzahl'], (string) $s );
list( $s, $d ) = $rest( $ab, 'GET', '/reisen?ansicht=archiv' );
$t( 'Archiv nachher: Reise und Archivjahr mit Zeitpunkt', 1 === $d['anzahl'] && 2025 === $d['abschluss']['jahre'][0]['jahr'] && str_contains( $d['abschluss']['jahre'][0]['zuletzt'], 'RKTEST Abr' ) );
list( $s, $d ) = $rest( $ab, 'GET', "/reisen/$id/detail" );
$t( 'Archivierte Reise: Hinweis, keine Aktionen', '' !== $d['archiviert'] && ! in_array( true, $d['aktionen'], true ) );
list( $s, $d ) = $rest( $ab, 'DELETE', '/archiv/2025' );
$t( 'Abrechnung: Wieder öffnen verweigert', 403 === $s, (string) $s );
list( $s, $d ) = $rest( $ad, 'DELETE', '/archiv/2025' );
$t( 'Admin: Archivjahr wieder öffnen', 200 === $s && 1 === $d['anzahl'], (string) $s );

// ------------------------------------------------------------------ Löschen
list( $s, $d ) = $rest( $be, 'POST', '/reisen', array( 'zweck' => 'RKTEST App Bert', 'reiseziel' => 'Wels', 'beginn' => '2025-06-01T08:00', 'ende' => '2025-06-01T18:00' ) );
$bid = (int) ( $d['id'] ?? 0 );
if ( $bid > 0 ) {
	$reisen[] = $bid;
}
list( $s, $d ) = $rest( $an, 'DELETE', "/reisen/$bid" );
$t( 'Fremde Reise löschen: verweigert', in_array( $s, array( 403, 404 ), true ), (string) $s );
list( $s, $d ) = $rest( $be, 'DELETE', "/reisen/$bid" );
$t( 'Eigenen Entwurf löschen: Papierkorb', 200 === $s && null === $d['reise'] && null !== $wpdb->get_var( $wpdb->prepare( 'SELECT geloescht_am FROM %i WHERE id = %d', $tab, $bid ) ) );
list( $s, $d ) = $rest( $be, 'GET', "/reisen/$bid/detail" );
$t( 'Gelöschte Reise: 404', 404 === $s );

// ------------------------------------------------------------------ Schalter und klassische Ansicht
$app = rk( App::class );
wp_set_current_user( $an );
$t( 'App gilt standardmäßig', $app->aktiv() );
$aus = static fn( $wert ) => is_array( $wert ) ? array_merge( $wert, array( 'neue_oberflaeche' => 0.0 ) ) : array( 'neue_oberflaeche' => 0.0 );
add_filter( 'option_' . Saetze::option( $mid ), $aus );
add_filter( 'default_option_' . Saetze::option( $mid ), $aus );
$t( 'Schalter aus im Mandanten: klassisch', ! $app->aktiv() );
remove_filter( 'option_' . Saetze::option( $mid ), $aus );
remove_filter( 'default_option_' . Saetze::option( $mid ), $aus );
update_user_meta( $an, App::META_KLASSISCH, '1' );
$t( 'Eigene Wahl „Klassische Ansicht“: klassisch', ! $app->aktiv() );
delete_user_meta( $an, App::META_KLASSISCH );
wp_set_current_user( 0 );

$h = wp_remote_retrieve_body( $get( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' ) );
$t( 'Seite: Hülle der App, Skript mit wp-element', str_contains( $h, 'id="hbaes-rk-app"' ) && str_contains( $h, 'data-ansicht="meine"' ) && str_contains( $h, 'admin/js/app/app.js' ) && str_contains( $h, 'react' ) && str_contains( $h, 'hbaesRkApp' ) );
$t( 'Seite: Rückfall ohne JavaScript', str_contains( $h, '<noscript>' ) && str_contains( $h, 'hbaes_rk_ansicht=klassisch' ) );
$t( 'Seite: keine klassische Tabelle', ! str_contains( $h, '<table class="widefat striped hbaes-rk-tabelle' ) && ! str_contains( $h, 'ohne-neuladen.js' ) );
$h = wp_remote_retrieve_body( $get( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id . '&von=genehmigen' ) );
$t( 'Deep Link: App mit Startansicht der Hauptseite', str_contains( $h, 'id="hbaes-rk-app"' ) && str_contains( $h, 'data-ansicht="dashboard"' ) );
$h = wp_remote_retrieve_body( $get( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-einstellungen' ) );
$t( 'Andere Seiten bleiben ohne App', ! str_contains( $h, 'admin/js/app/app.js' ) );

// Umschalten über den Link (Nonce hängt an der Sitzung).
$_COOKIE[ LOGGED_IN_COOKIE ] = $benutzer['anna']['cookies'][1]->value;
wp_set_current_user( $an );
$link = App::umschalt_url( 'klassisch', admin_url( 'admin.php?page=hbaes-reisekosten-meine' ) );
wp_set_current_user( 0 );
unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
$r = $get( 'anna', wp_make_link_relative( $link ) );
wp_cache_delete( $an, 'user_meta' ); // Die Anfrage lief in einem anderen Prozess.
$t( 'Umschalten auf klassisch: Weiterleitung ohne Parameter, Wahl gespeichert', 302 === wp_remote_retrieve_response_code( $r ) && ! str_contains( wp_remote_retrieve_header( $r, 'location' ), 'hbaes_rk_ansicht' ) && '1' === get_user_meta( $an, App::META_KLASSISCH, true ), (string) wp_remote_retrieve_response_code( $r ) );
$h = wp_remote_retrieve_body( $get( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' ) );
$t( 'Klassische Ansicht: Tabelle und Link zur neuen Oberfläche', ! str_contains( $h, 'id="hbaes-rk-app"' ) && str_contains( $h, '<table class="widefat striped hbaes-rk-tabelle' ) && str_contains( $h, 'hbaes-rk-ansicht-wechsel' ) && str_contains( $h, 'hbaes_rk_ansicht=neu' ) );
$r = $get( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-meine&hbaes_rk_ansicht=neu&_wpnonce=falsch' );
wp_cache_delete( $an, 'user_meta' );
$t( 'Umschalten mit falscher Nonce: nichts geändert', '1' === get_user_meta( $an, App::META_KLASSISCH, true ) );

$debug = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Meldungen zum Plugin', ! file_exists( $debug ) || ! str_contains( (string) file_get_contents( $debug ), 'hbaes-reisekostenabrechnung' ) );
echo PHP_EOL . ( 0 === $fehler ? 'Alles OK' : "$fehler Fehler" ) . PHP_EOL;
