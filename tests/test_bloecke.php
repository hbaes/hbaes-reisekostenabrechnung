<?php
/**
 * Test der Gutenberg-Blöcke „Reisekosten: Erfassung“, „Meine Reisen“, „Genehmigung“, „Abrechnung“, „Übersicht“ und
 * „Archiv“ (in einem eigenen Test-Mandanten, damit kein Jahresabschluss echte Reisen erfasst): Registrierung,
 * Rechteprüfung,
 * Umleitung der Formulare zurück ins Frontend und kompletter Ablauf über HTTP.
 *
 * @package HbaesReisekosten
 */

use Hbaes\Reisekosten\Admin\ReisenSeite;
use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Mandanten\MandantService;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\ReiseService;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;

global $wpdb;
require __DIR__ . '/bootstrap.php';
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

// Test-Mandanten (Block „Archiv“) physisch entfernen, auch nach einem Abbruch. Nur Mandanten dieses Laufs: ID über dem
// bisherigen Höchstwert UND Name „RKTEST…“. Läuft nach rk_aufraeumen() aus bootstrap.php (entfernt die Testreisen).
$tab_m       = rk( Datenbank::class )->tabelle( Datenbank::TABELLE_MANDANTEN );
$mandant_max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $tab_m ) );
$test_mandanten = array();
register_shutdown_function(
	function () use ( &$test_mandanten, $wpdb, $tab_m, $mandant_max ) {
		foreach ( $test_mandanten as $mid ) {
			$name = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM %i WHERE id = %d', $tab_m, $mid ) );
			if ( $mid <= max( MandantRepository::STANDARD, $mandant_max ) || ! str_starts_with( $name, 'RKTEST' ) ) {
				echo "[Sicherung] Mandant #$mid wird NICHT entfernt (kein Testmandant)." . PHP_EOL;
				continue;
			}
			foreach ( Rollen::ARTEN as $art ) {
				remove_role( Rollen::rolle( $art, $mid ) );
			}
			delete_option( Saetze::option( $mid ) );
			delete_option( Spesenarten::option( $mid ) );
			$wpdb->delete( $tab_m, array( 'id' => $mid ) );
		}
		rk( MandantRepository::class )->cache_leeren();
	}
);

// 1. Registrierung.
$registry = WP_Block_Type_Registry::get_instance();
$erfassung = $registry->get_registered( 'hbaes-reisekosten/erfassung' );
$meine     = $registry->get_registered( 'hbaes-reisekosten/meine-reisen' );
$t( 'Beide Blöcke registriert, dynamisch', null !== $erfassung && null !== $meine && $erfassung->is_dynamic() && $meine->is_dynamic() );
$t( 'Skripte und Stil registriert', wp_script_is( 'hbaes-rk-bloecke', 'registered' ) && wp_script_is( 'hbaes-rk-reisen', 'registered' ) && wp_style_is( 'hbaes-rk-frontend', 'registered' ) );
$t( 'Editor-Skript und Frontend-Skript am Block', in_array( 'hbaes-rk-bloecke', (array) $erfassung->editor_script_handles, true ) && in_array( 'hbaes-rk-reisen', (array) $meine->view_script_handles, true ) );

$kategorien = apply_filters( 'block_categories_all', array(), null );
$alle_in_kategorie = true;
foreach ( array( 'erfassung', 'meine-reisen', 'genehmigung', 'abrechnung', 'uebersicht', 'archiv' ) as $kurz ) {
	$typ               = $registry->get_registered( 'hbaes-reisekosten/' . $kurz );
	$alle_in_kategorie = $alle_in_kategorie && null !== $typ && 'hbaes-reisekosten' === $typ->category;
}
$t( 'Kategorie „Reisekosten“ registriert (einmal)', 1 === count( array_keys( array_column( $kategorien, 'slug' ), 'hbaes-reisekosten', true ) ) && in_array( 'Reisekosten', array_column( $kategorien, 'title' ), true ) );
$t( 'Alle sechs Blöcke in der Kategorie „Reisekosten“', $alle_in_kategorie );
$t( 'Kategorie wird nicht doppelt angehängt', 1 === count( array_keys( array_column( apply_filters( 'block_categories_all', $kategorien, null ), 'slug' ), 'hbaes-reisekosten', true ) ) );

// 2. Umleitung: Backend-Ziel → Frontend.
$seite = 'https://beispiel.invalid/reisen/';
$t(
	'Detailseite mit Anker → rk_aktion/rk_reise',
	ReisenSeite::frontend_ziel( ReisenSeite::url( array( 'aktion' => 'ansehen', 'reise' => 7 ) ) . '#rk-fahrtkosten', $seite ) === $seite . '?rk_aktion=ansehen&rk_reise=7#rk-fahrtkosten'
);
$t( '„Neue Reise“ → rk_aktion=neu', ReisenSeite::frontend_ziel( admin_url( 'admin.php?page=' . ReisenSeite::SLUG_NEU ), $seite ) === $seite . '?rk_aktion=neu' );
$t( 'Andere Seite (Zu genehmigen) → Startansicht', ReisenSeite::frontend_ziel( admin_url( 'admin.php?page=' . ReisenSeite::SLUG_GENEHMIGEN ), $seite ) === $seite );
$t( 'Alte rk_-Parameter der Basis werden ersetzt', ReisenSeite::frontend_url( $seite . '?rk_reise=3&x=1', array( 'aktion' => 'neu' ) ) === $seite . '?x=1&rk_aktion=neu' );

// 3. Ausgabe je nach Benutzer (direkt gerendert).
$nutzer  = wp_insert_user(
	array(
		'user_login' => 'rktest_block_nutzer',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'rktest_block_nutzer@example.invalid',
		'role'       => 'hbaes_rk_nutzer',
	)
);
$andere  = wp_insert_user(
	array(
		'user_login' => 'rktest_block_andere',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_nutzer',
	)
);
$abonnent = wp_insert_user(
	array(
		'user_login' => 'rktest_block_abo',
		'user_pass'  => wp_generate_password(),
		'role'       => 'subscriber',
	)
);

wp_set_current_user( 0 );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/erfassung /-->' );
$t( 'Nicht angemeldet: Hinweis mit Anmelde-Link, kein Formular', str_contains( $html, 'wp-login.php' ) && ! str_contains( $html, '<form' ) );

wp_set_current_user( $abonnent );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/meine-reisen /-->' );
$t( 'Ohne Recht: „Keine Berechtigung“, keine Daten', str_contains( $html, 'Keine Berechtigung' ) && ! str_contains( $html, '<table' ) );

wp_set_current_user( $nutzer );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/erfassung /-->' );
$t( 'Erfassung: Formular „Neue Reise“ mit Rücksprungfeld', str_contains( $html, 'value="hbaes_rk_reise_speichern"' ) && str_contains( $html, 'name="rk_ziel"' ) && str_contains( $html, 'hbaes-rk-frontend' ) );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/meine-reisen /-->' );
$t( 'Meine Reisen: Liste mit Link „Neue Reise“ im Frontend', str_contains( $html, 'Noch keine Reisen erfasst' ) && str_contains( $html, 'rk_aktion=neu' ) && ! str_contains( $html, 'wp-admin/admin.php?page=hbaes-reisekosten-neu' ) );

// Reise eines anderen Benutzers (für den Zugriffstest).
$fremd = rk( ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Block fremd',
		'reiseziel' => 'Graz',
		'beginn'    => '2026-10-05T08:00',
		'ende'      => '2026-10-05T18:00',
	),
	$andere
);
wp_set_current_user( 0 );

// 4. Testseiten mit den Blöcken.
$seite_erfassung = wp_insert_post(
	array(
		'post_title'   => 'RKTEST Blöcke Erfassung',
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:hbaes-reisekosten/erfassung /-->',
	)
);
$seite_meine     = wp_insert_post(
	array(
		'post_title'   => 'RKTEST Blöcke Meine Reisen',
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:hbaes-reisekosten/meine-reisen /-->',
	)
);
$url_erfassung   = get_permalink( $seite_erfassung );
$url_meine       = get_permalink( $seite_meine );

// HTTP-Hilfen (Cookies je Benutzer).
$cookies = function ( int $uid ): array {
	$ablauf = time() + HOUR_IN_SECONDS;
	$token  = WP_Session_Tokens::get_instance( $uid )->create( $ablauf );
	return array(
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
	);
};
$keks    = $cookies( $nutzer );
$get     = fn( string $url, array $k = array() ) => wp_remote_get(
	$url,
	array(
		'cookies'     => $k,
		'redirection' => 0,
		'timeout'     => 30,
	)
);
$post    = fn( array $felder ) => wp_remote_post(
	admin_url( 'admin-post.php' ),
	array(
		'cookies'     => $keks,
		'redirection' => 0,
		'timeout'     => 30,
		'body'        => $felder,
	)
);
$nonce   = function ( string $html, string $aktion, string $zusatz = '' ): string {
	foreach ( preg_split( '/<form\b/i', $html ) as $form ) {
		if ( str_contains( $form, 'value="' . $aktion . '"' ) && ( '' === $zusatz || str_contains( $form, $zusatz ) ) && preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $form, $m ) ) {
			return $m[1];
		}
	}
	return '';
};
$ziel    = fn( $antwort ) => html_entity_decode( (string) wp_remote_retrieve_header( $antwort, 'location' ) );
$code    = fn( $antwort ) => is_wp_error( $antwort ) ? $antwort->get_error_message() : (string) wp_remote_retrieve_response_code( $antwort );
$body    = fn( $antwort ) => is_wp_error( $antwort ) ? '' : wp_remote_retrieve_body( $antwort );

// 5. Seiten ohne Anmeldung bzw. ohne Recht.
$r = $get( $url_erfassung );
$t( 'Seite ohne Anmeldung: Anmelde-Link, nicht cachebar', '200' === $code( $r ) && str_contains( $body( $r ), 'wp-login.php?redirect_to=' ) && str_contains( (string) wp_remote_retrieve_header( $r, 'cache-control' ), 'no-cache' ), 'HTTP ' . $code( $r ) );
$r = $get( $url_meine, $cookies( $abonnent ) );
$t( 'Seite als Abonnent: „Keine Berechtigung“', str_contains( $body( $r ), 'Keine Berechtigung' ) && ! str_contains( $body( $r ), 'class="widefat' ) && ! str_contains( $body( $r ), 'Neue Reise' ) );

// 6. Kompletter Ablauf im Frontend.
$html = $body( $get( $url_erfassung, $keks ) );
$n    = $nonce( $html, 'hbaes_rk_reise_speichern' );
$t( 'Formular „Neue Reise“ mit Nonce, Rücksprungfeld und Skript', '' !== $n && str_contains( $html, 'name="rk_ziel" value="' . esc_url( $url_erfassung ) . '"' ) && str_contains( $html, 'admin/js/reisen.js' ) );

$r = $post(
	array(
		'action'    => 'hbaes_rk_reise_speichern',
		'_wpnonce'  => $n,
		'rk_ziel'   => $url_erfassung,
		'reise_id'  => 0,
		'zweck'     => 'RKTEST Block',
		'reiseziel' => '',
		'beginn'    => '2026-10-12T08:00',
		'ende'      => '2026-10-13T17:00',
	)
);
$t( 'Fehlerhafte Eingabe → zurück auf das Formular im Frontend', '302' === $code( $r ) && str_starts_with( $ziel( $r ), $url_erfassung ) && str_contains( $ziel( $r ), 'rk_aktion=neu' ), $ziel( $r ) );
$html = $body( $get( $ziel( $r ), $keks ) );
$t( 'Fehlermeldung und Eingaben bleiben erhalten', str_contains( $html, 'Bitte das Reiseziel angeben' ) && str_contains( $html, 'value="RKTEST Block"' ) );

$r = $post(
	array(
		'action'    => 'hbaes_rk_reise_speichern',
		'_wpnonce'  => $nonce( $html, 'hbaes_rk_reise_speichern' ),
		'rk_ziel'   => $url_erfassung,
		'reise_id'  => 0,
		'zweck'     => 'RKTEST Block',
		'reiseziel' => 'Wien',
		'beginn'    => '2026-10-12T08:00',
		'ende'      => '2026-10-13T17:00',
	)
);
preg_match( '/rk_reise=(\d+)/', $ziel( $r ), $m );
$id = (int) ( $m[1] ?? 0 );
$t( 'Reise angelegt → Detailansicht im Frontend', $id > 0 && str_starts_with( $ziel( $r ), $url_erfassung ) && str_contains( $ziel( $r ), 'rk_aktion=ansehen' ), $ziel( $r ) );

$detail_url = ReisenSeite::frontend_url( $url_erfassung, array( 'aktion' => 'ansehen', 'reise' => $id ) );
$html       = $body( $get( $detail_url, $keks ) );
$t( 'Detail: Meldung, Verpflegungstage, Formulare mit Rücksprungfeld', str_contains( $html, 'Reise angelegt' ) && str_contains( $html, 'name="mahlzeiten[' ) && substr_count( $html, 'name="rk_ziel"' ) >= 5 );
$t( 'Detail: Links bleiben im Frontend', str_contains( $html, esc_url( ReisenSeite::frontend_url( $url_erfassung, array( 'aktion' => 'bearbeiten', 'reise' => $id ) ) ) ) && ! str_contains( $html, 'page=hbaes-reisekosten&amp;aktion' ) );

$r = $post(
	array(
		'action'         => 'hbaes_rk_position_speichern',
		'_wpnonce'       => $nonce( $html, 'hbaes_rk_position_speichern', 'value="fahrtkosten"' ),
		'rk_ziel'        => $url_erfassung,
		'typ'            => 'fahrtkosten',
		'reise_id'       => $id,
		'pos_id'         => 0,
		'datum'          => '2026-10-12',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'Linz – Wien',
		'kilometer'      => '185',
		'beleg_id'       => 0,
	)
);
$t( 'Fahrt gespeichert → zurück zum Abschnitt im Frontend', str_starts_with( $ziel( $r ), $url_erfassung ) && str_ends_with( $ziel( $r ), '#rk-fahrtkosten' ), $ziel( $r ) );
$html = $body( $get( $detail_url, $keks ) );
$t( 'Fahrt mit km-Geld in der Detailansicht (55,50 €)', str_contains( $html, 'Linz – Wien' ) && str_contains( $html, '55,50 €' ) );

$r = $post(
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $html, 'hbaes_rk_status', 'value="eingereicht"' ),
		'rk_ziel'  => $url_erfassung,
		'reise_id' => $id,
		'neu'      => 'eingereicht',
	)
);
$status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $wpdb->prefix . 'hbaes_rk_reisen', $id ) );
$t( 'Einreichen im Frontend', 'eingereicht' === $status && str_starts_with( $ziel( $r ), $url_erfassung ), $ziel( $r ) );
$html = $body( $get( $detail_url, $keks ) );
$t( 'Eingereicht: gesperrt, Zurückziehen möglich, keine Bearbeitung', str_contains( $html, 'value="entwurf"' ) && ! str_contains( $html, 'value="hbaes_rk_position_speichern"' ) );

// 7. Meine Reisen.
$html = $body( $get( $url_meine, $keks ) );
$t( 'Meine Reisen: eigene Reise mit Link auf die Detailansicht der Seite', str_contains( $html, 'RKTEST Block' ) && str_contains( $html, esc_url( ReisenSeite::frontend_url( $url_meine, array( 'aktion' => 'ansehen', 'reise' => $id ) ) ) ) && ! str_contains( $html, 'RKTEST Block fremd' ) );
$html = $body( $get( ReisenSeite::frontend_url( $url_meine, array( 'aktion' => 'ansehen', 'reise' => $id ) ), $keks ) );
$t( 'Meine Reisen: Detail mit PDF-Link', str_contains( $html, 'Linz – Wien' ) && str_contains( $html, 'action=hbaes_rk_pdf' ) );

// 8. Zugriffsschutz.
$html = $body( $get( ReisenSeite::frontend_url( $url_meine, array( 'aktion' => 'ansehen', 'reise' => $fremd ) ), $keks ) );
$t( 'Fremde Reise im Frontend nicht sichtbar', str_contains( $html, 'keine Berechtigung' ) && ! str_contains( $html, 'Graz' ) );

$zurueckziehen = $nonce( $body( $get( $detail_url, $keks ) ), 'hbaes_rk_status', 'value="entwurf"' );
foreach ( array( 'https://example.com/boese/', admin_url( 'users.php' ) ) as $boese ) {
	$r = $post(
		array(
			'action'   => 'hbaes_rk_status',
			'_wpnonce' => $zurueckziehen,
			'rk_ziel'  => $boese,
			'reise_id' => $id,
			'neu'      => 'eingereicht' === $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $wpdb->prefix . 'hbaes_rk_reisen', $id ) ) ? 'entwurf' : 'eingereicht',
		)
	);
	$t( 'Fremdes Rücksprungziel ignoriert (' . $boese . ')', str_starts_with( $ziel( $r ), admin_url( 'admin.php' ) ) && ! str_contains( $ziel( $r ), 'example.com' ), $ziel( $r ) );
}

// 9. Block „Genehmigung“.
$genehmigung = $registry->get_registered( 'hbaes-reisekosten/genehmigung' );
$t( 'Genehmigung: registriert, dynamisch, mit Mandant-Attribut', null !== $genehmigung && $genehmigung->is_dynamic() && isset( $genehmigung->attributes['mandant'] ) );

$genehmiger = wp_insert_user(
	array(
		'user_login' => 'rktest_block_genehmiger',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_genehmiger',
	)
);

wp_set_current_user( 0 );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/genehmigung /-->' );
$t( 'Genehmigung ohne Anmeldung: Anmelde-Link, keine Liste', str_contains( $html, 'wp-login.php' ) && str_contains( $html, 'Reisen zu genehmigen' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( $nutzer );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/genehmigung /-->' );
$t( 'Genehmigung als Nutzer: „Keine Berechtigung“, keine Liste', str_contains( $html, 'keine Reisen genehmigen' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( $genehmiger );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/genehmigung {"mandant":999999} /-->' );
$t( 'Genehmigung mit unbekanntem Mandanten: „Keine Berechtigung“', str_contains( $html, 'Keine Berechtigung' ) && ! str_contains( $html, '<table' ) );

// Eigene eingereichte Reise des Genehmigers (darf er nicht genehmigen, also auch nicht im Block sehen).
$eigene = rk( ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Block eigene',
		'reiseziel' => 'Salzburg',
		'beginn'    => '2026-10-20T08:00',
		'ende'      => '2026-10-20T18:00',
	),
	$genehmiger
);
rk( ReiseService::class )->status_wechseln( $eigene, 'eingereicht', $genehmiger );

// Die Reise des Nutzers muss eingereicht sein (Abschnitt 8 schaltet den Status hin und her).
if ( 'eingereicht' !== $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $wpdb->prefix . 'hbaes_rk_reisen', $id ) ) ) {
	rk( ReiseService::class )->status_wechseln( $id, 'eingereicht', $nutzer );
}
wp_set_current_user( 0 );

$seite_genehmigung = wp_insert_post(
	array(
		'post_title'   => 'RKTEST Blöcke Genehmigung',
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:hbaes-reisekosten/genehmigung /-->',
	)
);
$url_genehmigung   = get_permalink( $seite_genehmigung );
$keks_g            = $cookies( $genehmiger );
$post_g            = fn( array $felder ) => wp_remote_post(
	admin_url( 'admin-post.php' ),
	array(
		'cookies'     => $keks_g,
		'redirection' => 0,
		'timeout'     => 30,
		'body'        => $felder,
	)
);
$status_von        = fn( int $reise ) => $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $wpdb->prefix . 'hbaes_rk_reisen', $reise ) );
$detail_g          = ReisenSeite::frontend_url( $url_genehmigung, array( 'aktion' => 'ansehen', 'reise' => $id ) );

$r = $get( $url_genehmigung, $keks );
$t( 'Seite „Genehmigung“ als Nutzer: „Keine Berechtigung“', str_contains( $body( $r ), 'keine Reisen genehmigen' ) && ! str_contains( $body( $r ), 'RKTEST Block' ) );

$html = $body( $get( $url_genehmigung, $keks_g ) );
$t( 'Liste: eingereichte Reise mit Link auf die Detailansicht der Seite', str_contains( $html, 'Reisen genehmigen' ) && str_contains( $html, esc_url( $detail_g ) ) && ! str_contains( $html, 'page=hbaes-reisekosten&amp;aktion' ) );
$t( 'Liste: keine eigene, keine fremde Entwurfsreise', ! str_contains( $html, 'RKTEST Block eigene' ) && ! str_contains( $html, 'RKTEST Block fremd' ) );
$t( 'Liste: Reiter „Erledigt“ im Frontend', str_contains( $html, esc_url( ReisenSeite::frontend_url( $url_genehmigung, array( 'reiter' => 'erledigt' ) ) ) ) );

$html = $body( $get( $detail_g, $keks_g ) );
$t( 'Detail: Genehmigen und Ablehnen mit Rücksprungfeld', str_contains( $html, 'value="genehmigt"' ) && str_contains( $html, 'value="abgelehnt"' ) && str_contains( $html, 'name="rk_ziel" value="' . esc_url( $url_genehmigung ) . '"' ) );
$t( 'Detail: keine Bearbeitung, Zurück-Link auf die Liste', ! str_contains( $html, 'value="hbaes_rk_position_speichern"' ) && ! str_contains( $html, 'rk_aktion=bearbeiten' ) && str_contains( $html, 'Linz – Wien' ) );

foreach ( array( 'eigene' => $eigene, 'fremder Entwurf' => $fremd ) as $art => $reise_id ) {
	$html = $body( $get( ReisenSeite::frontend_url( $url_genehmigung, array( 'aktion' => 'ansehen', 'reise' => $reise_id ) ), $keks_g ) );
	$t( 'Detail im Block nicht sichtbar: ' . $art, str_contains( $html, 'keine Berechtigung' ) && ! str_contains( $html, 'value="genehmigt"' ) );
}
$html = $body( $get( ReisenSeite::frontend_url( $url_genehmigung, array( 'aktion' => 'bearbeiten', 'reise' => $id ) ), $keks_g ) );
$t( 'Andere Aktion im Block → Liste', str_contains( $html, 'Reisen genehmigen' ) && ! str_contains( $html, 'value="hbaes_rk_reise_speichern"' ) );

$html = $body( $get( $detail_g, $keks_g ) );
$r    = $post_g(
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $html, 'hbaes_rk_status', 'value="abgelehnt"' ),
		'rk_ziel'  => $url_genehmigung,
		'reise_id' => $id,
		'neu'      => 'abgelehnt',
		'grund'    => '',
	)
);
$t( 'Ablehnen ohne Grund → zurück auf die Detailansicht im Block', 'eingereicht' === $status_von( $id ) && str_starts_with( $ziel( $r ), $url_genehmigung ) && str_contains( $ziel( $r ), 'rk_aktion=ansehen' ), $ziel( $r ) );

$html = $body( $get( $ziel( $r ), $keks_g ) );
$r    = $post_g(
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $html, 'hbaes_rk_status', 'value="genehmigt"' ),
		'rk_ziel'  => $url_genehmigung,
		'reise_id' => $id,
		'neu'      => 'genehmigt',
	)
);
$t( 'Genehmigen im Block → genehmigt, zurück auf die Liste', 'genehmigt' === $status_von( $id ) && strtok( $ziel( $r ), '#' ) === $url_genehmigung, $ziel( $r ) );
$html = $body( $get( $url_genehmigung, $keks_g ) );
$t( 'Liste: Erfolgsmeldung, Reise nicht mehr offen', str_contains( $html, 'genehmigt.' ) && ! str_contains( $html, esc_url( $detail_g ) ) );
$html = $body( $get( ReisenSeite::frontend_url( $url_genehmigung, array( 'reiter' => 'erledigt' ) ), $keks_g ) );
$t( 'Reiter „Erledigt“: genehmigte Reise mit Status', str_contains( $html, esc_url( $detail_g ) ) && str_contains( $html, 'Genehmigt' ) );

// 10. Block „Abrechnung“ (die Reise des Nutzers ist jetzt genehmigt).
$abrechnung_block = $registry->get_registered( 'hbaes-reisekosten/abrechnung' );
$t( 'Abrechnung: registriert, dynamisch, mit Mandant-Attribut', null !== $abrechnung_block && $abrechnung_block->is_dynamic() && isset( $abrechnung_block->attributes['mandant'] ) );

$abrechner = wp_insert_user(
	array(
		'user_login' => 'rktest_block_abrechnung',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_abrechnung',
	)
);

wp_set_current_user( 0 );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/abrechnung /-->' );
$t( 'Abrechnung ohne Anmeldung: Anmelde-Link, keine Liste', str_contains( $html, 'wp-login.php' ) && str_contains( $html, 'Reisen zu erstatten' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( $genehmiger );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/abrechnung /-->' );
$t( 'Abrechnung als Genehmiger: „Keine Berechtigung“, keine Liste', str_contains( $html, 'keine Reisen erstatten' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( 0 );

$seite_abrechnung = wp_insert_post(
	array(
		'post_title'   => 'RKTEST Blöcke Abrechnung',
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:hbaes-reisekosten/abrechnung /-->',
	)
);
$url_abrechnung   = get_permalink( $seite_abrechnung );
$keks_a           = $cookies( $abrechner );
$post_a           = fn( array $felder ) => wp_remote_post(
	admin_url( 'admin-post.php' ),
	array(
		'cookies'     => $keks_a,
		'redirection' => 0,
		'timeout'     => 30,
		'body'        => $felder,
	)
);
$detail_a         = ReisenSeite::frontend_url( $url_abrechnung, array( 'aktion' => 'ansehen', 'reise' => $id ) );

$html = $body( $get( $url_abrechnung, $keks_a ) );
$t( 'Liste: genehmigte Reise mit Link auf die Detailansicht der Seite', str_contains( $html, 'Reisen erstatten' ) && str_contains( $html, esc_url( $detail_a ) ) && ! str_contains( $html, 'page=hbaes-reisekosten&amp;aktion' ) );
$t( 'Liste: keine eingereichte Reise, Reiter „Erstattet“ im Frontend', ! str_contains( $html, 'RKTEST Block eigene' ) && str_contains( $html, esc_url( ReisenSeite::frontend_url( $url_abrechnung, array( 'reiter' => 'erstattet' ) ) ) ) );

$html = $body( $get( $detail_a, $keks_a ) );
$t( 'Detail: Erstatten-Formular mit Rücksprungfeld, kein Genehmigen', str_contains( $html, 'name="erstattet_auf"' ) && str_contains( $html, 'value="erstattet"' ) && ! str_contains( $html, 'value="abgelehnt"' ) && str_contains( $html, 'name="rk_ziel" value="' . esc_url( $url_abrechnung ) . '"' ) );
$t( 'Detail: keine Bearbeitung', ! str_contains( $html, 'value="hbaes_rk_position_speichern"' ) && ! str_contains( $html, 'rk_aktion=bearbeiten' ) );

$html_e = $body( $get( ReisenSeite::frontend_url( $url_abrechnung, array( 'aktion' => 'ansehen', 'reise' => $eigene ) ), $keks_a ) );
$t( 'Eingereichte Reise im Block „Abrechnung“ nicht sichtbar', str_contains( $html_e, 'keine Berechtigung' ) && ! str_contains( $html_e, 'Salzburg' ) );

$r = $post_a(
	array(
		'action'        => 'hbaes_rk_status',
		'_wpnonce'      => $nonce( $html, 'hbaes_rk_status', 'value="erstattet"' ),
		'rk_ziel'       => $url_abrechnung,
		'reise_id'      => $id,
		'neu'           => 'erstattet',
		'erstattet_auf' => '',
	)
);
$t( 'Erstatten ohne Zahlungsweg → zurück auf die Detailansicht im Block', 'genehmigt' === $status_von( $id ) && str_starts_with( $ziel( $r ), $url_abrechnung ) && str_contains( $ziel( $r ), 'rk_aktion=ansehen' ), $ziel( $r ) );

$html = $body( $get( $ziel( $r ), $keks_a ) );
$r    = $post_a(
	array(
		'action'               => 'hbaes_rk_status',
		'_wpnonce'             => $nonce( $html, 'hbaes_rk_status', 'value="erstattet"' ),
		'rk_ziel'              => $url_abrechnung,
		'reise_id'             => $id,
		'neu'                  => 'erstattet',
		'erstattet_auf'        => 'ueberweisung',
		'erstattung_bemerkung' => 'RKTEST Buchung 42',
	)
);
$t( 'Erstatten im Block → erstattet, zurück auf die Liste', 'erstattet' === $status_von( $id ) && strtok( $ziel( $r ), '#' ) === $url_abrechnung, $ziel( $r ) );
$html = $body( $get( $url_abrechnung, $keks_a ) );
$t( 'Liste: Erfolgsmeldung, Reise nicht mehr offen', str_contains( $html, 'als erstattet markiert' ) && ! str_contains( $html, esc_url( $detail_a ) ) );
$html = $body( $get( ReisenSeite::frontend_url( $url_abrechnung, array( 'reiter' => 'erstattet' ) ), $keks_a ) );
$t( 'Reiter „Erstattet“: Reise mit Zahlungsweg', str_contains( $html, esc_url( $detail_a ) ) && str_contains( $html, 'Überweisung' ) );

// 11. Block „Übersicht“ (Reise des Nutzers erstattet, eigene des Genehmigers eingereicht, fremde ist Entwurf).
$uebersicht_block = $registry->get_registered( 'hbaes-reisekosten/uebersicht' );
$t( 'Übersicht: registriert, dynamisch, mit Mandant-Attribut', null !== $uebersicht_block && $uebersicht_block->is_dynamic() && isset( $uebersicht_block->attributes['mandant'] ) );
$t( 'Filter im Frontend mit Präfix (paged → rk_seite)', ReisenSeite::frontend_url( $seite, array( 'status' => 'erstattet', 'paged' => 2 ) ) === $seite . '?rk_status=erstattet&rk_seite=2' );

wp_set_current_user( 0 );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/uebersicht /-->' );
$t( 'Übersicht ohne Anmeldung: Anmelde-Link, keine Liste', str_contains( $html, 'wp-login.php' ) && str_contains( $html, 'Übersicht der Reisen' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( $nutzer );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/uebersicht /-->' );
$t( 'Übersicht als Nutzer: „Keine Berechtigung“, keine Liste', str_contains( $html, 'Übersicht der Reisen nicht sehen' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( $abrechner );
$html = do_blocks( '<!-- wp:hbaes-reisekosten/uebersicht /-->' );
$t( 'Übersicht als Abrechnung: Liste mit Filterformular', str_contains( $html, 'Übersicht aller Reisen' ) && str_contains( $html, 'name="rk_status"' ) );
wp_set_current_user( 0 );

$seite_uebersicht = wp_insert_post(
	array(
		'post_title'   => 'RKTEST Blöcke Übersicht',
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:hbaes-reisekosten/uebersicht /-->',
	)
);
$url_uebersicht   = get_permalink( $seite_uebersicht );
$filter_nutzer    = array( 'antragsteller' => $nutzer );
$liste_nutzer     = ReisenSeite::frontend_url( $url_uebersicht, $filter_nutzer );
$detail_u         = ReisenSeite::frontend_url( $url_uebersicht, array( 'aktion' => 'ansehen', 'reise' => $id, 'antragsteller' => $nutzer, 'paged' => 1 ) );

$html = $body( $get( $liste_nutzer, $keks_g ) );
$t( 'Gefiltert nach Antragsteller: Reise mit Detail-Link samt Filter', str_contains( $html, 'RKTEST Block' ) && str_contains( $html, esc_url( $detail_u ) ) && ! str_contains( $html, 'page=hbaes-reisekosten&amp;aktion' ) );
$t( 'Filterformular: Felder mit Präfix, Ziel ist die Seite, kein Backend', str_contains( $html, 'name="rk_antragsteller"' ) && ! str_contains( $html, 'name="antragsteller"' ) && str_contains( $html, 'action="' . esc_url( strtok( $url_uebersicht, '?' ) ) . '"' ) && ! str_contains( $html, 'name="page" value="hbaes-reisekosten-uebersicht"' ) );
$t( 'Filter zurücksetzen führt auf die Seite des Blocks', str_contains( $html, 'href="' . esc_url( $url_uebersicht ) . '">' ) );
preg_match( '/href="([^"]*action=hbaes_rk_csv[^"]*)"/', $html, $m );
$csv_url = html_entity_decode( $m[1] ?? '' );
$t( 'CSV-Link mit Mandant und Filter', str_contains( $csv_url, 'mandant=1' ) && str_contains( $csv_url, 'antragsteller=' . $nutzer ), $csv_url );
$r = $get( $csv_url, $keks_g );
$t( 'CSV-Export aus dem Block', '200' === $code( $r ) && str_contains( (string) wp_remote_retrieve_header( $r, 'content-type' ), 'text/csv' ) && str_contains( $body( $r ), 'RKTEST Block' ), 'HTTP ' . $code( $r ) );

$html = $body( $get( ReisenSeite::frontend_url( $url_uebersicht, array( 'antragsteller' => $andere ) ), $keks_g ) );
$t( 'Fremder Entwurf erscheint nicht', ! str_contains( $html, 'RKTEST Block fremd' ) && str_contains( $html, 'Keine Reisen gefunden' ) );
$html = $body( $get( ReisenSeite::frontend_url( $url_uebersicht, array( 'antragsteller' => $genehmiger ) ), $keks_g ) );
$t( 'Eigene eingereichte Reise erscheint (wie im Backend)', str_contains( $html, 'RKTEST Block eigene' ) );

$html = $body( $get( $detail_u, $keks_g ) );
$t( 'Detail: Positionen, keine Bearbeitung', str_contains( $html, 'Linz – Wien' ) && ! str_contains( $html, 'value="hbaes_rk_position_speichern"' ) && ! str_contains( $html, 'rk_aktion=bearbeiten' ) );
$t( 'Detail: Zurück-Link behält den Filter', str_contains( $html, esc_url( ReisenSeite::frontend_url( $url_uebersicht, array( 'antragsteller' => $nutzer, 'paged' => 1 ) ) ) ) );

$html = $body( $get( ReisenSeite::frontend_url( $url_uebersicht, array( 'aktion' => 'ansehen', 'reise' => $eigene ) ), $keks_g ) );
$t( 'Detail eigene Reise: sichtbar, ohne Genehmigen (Vier-Augen-Prinzip)', str_contains( $html, 'Salzburg' ) && ! str_contains( $html, 'value="genehmigt"' ) );
$html = $body( $get( ReisenSeite::frontend_url( $url_uebersicht, array( 'aktion' => 'ansehen', 'reise' => $fremd ) ), $keks_g ) );
$t( 'Detail fremder Entwurf: nicht sichtbar', str_contains( $html, 'keine Berechtigung' ) && ! str_contains( $html, 'Graz' ) );

// 12. Block „Archiv“ im eigenen Test-Mandanten (ein Jahresabschluss erfasst alle abgeschlossenen Reisen eines Jahres).
$archiv_block = $registry->get_registered( 'hbaes-reisekosten/archiv' );
$t( 'Archiv: registriert, dynamisch, mit Mandant-Attribut', null !== $archiv_block && $archiv_block->is_dynamic() && isset( $archiv_block->attributes['mandant'] ) );

$rk_admin = wp_insert_user(
	array(
		'user_login' => 'rktest_block_admin',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_admin',
	)
);
$mid = rk( MandantService::class )->anlegen( 'RKTEST Block Archiv ' . wp_generate_password( 6, false ), $rk_admin );
$t( 'Test-Mandant angelegt', is_int( $mid ) && $mid > $mandant_max, is_wp_error( $mid ) ? $mid->get_error_message() : '' );
if ( ! is_int( $mid ) ) {
	echo PHP_EOL . ++$fehler . ' FEHLER' . PHP_EOL;
	return;
}
$test_mandanten[] = $mid;
rk( MandantService::class )->rollen_setzen( $mid, $abrechner, array( 'abrechnung' ), $rk_admin );
rk( MandantService::class )->rollen_setzen( $mid, $genehmiger, array( 'genehmiger' ), $rk_admin );

// Abgeschlossene Testreisen 2024 direkt anlegen (der Workflow ist oben getestet).
$tab_r       = rk( Datenbank::class )->tabelle( 'reisen' );
$archiv_neu  = function ( string $zweck, string $status ) use ( $wpdb, $tab_r, $mid, $nutzer, $abrechner, $genehmiger ): int {
	$jetzt = current_time( 'mysql' );
	$wpdb->insert(
		$tab_r,
		array(
			'mandant_id'      => $mid,
			'benutzer_id'     => $nutzer,
			'zweck'           => $zweck,
			'reiseziel'       => 'Innsbruck',
			'beginn'          => '2024-05-06 08:00:00',
			'ende'            => '2024-05-06 18:00:00',
			'dauer_minuten'   => 600,
			'status'          => $status,
			'eingereicht_am'  => '2024-05-07 09:00:00',
			'entschieden_von' => $genehmiger,
			'entschieden_am'  => '2024-05-08 09:00:00',
			'erstattet_von'   => 'erstattet' === $status ? $abrechner : null,
			'erstattet_am'    => 'erstattet' === $status ? '2024-05-09 09:00:00' : null,
			'erstattet_auf'   => 'erstattet' === $status ? 'bar' : null,
			'ablehnungsgrund' => 'abgelehnt' === $status ? 'RKTEST' : null,
			'erstellt_am'     => $jetzt,
			'geaendert_am'    => $jetzt,
		)
	);
	return (int) $wpdb->insert_id;
};
$a_erstattet = $archiv_neu( 'RKTEST Archiv erstattet', 'erstattet' );
$a_abgelehnt = $archiv_neu( 'RKTEST Archiv abgelehnt', 'abgelehnt' );
$a_offen     = $archiv_neu( 'RKTEST Archiv offen', 'genehmigt' );
$archiviert  = fn( int $reise ) => null !== $wpdb->get_var( $wpdb->prepare( 'SELECT archiviert_am FROM %i WHERE id = %d', $tab_r, $reise ) );
$fremde_archiv = fn() => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mandant_id <> %d AND archiviert_am IS NOT NULL', $tab_r, $mid ) );
$fremde_vorher = $fremde_archiv();

$block_archiv = '<!-- wp:hbaes-reisekosten/archiv {"mandant":' . $mid . '} /-->';
wp_set_current_user( 0 );
$html = do_blocks( $block_archiv );
$t( 'Archiv ohne Anmeldung: Anmelde-Link, keine Liste', str_contains( $html, 'wp-login.php' ) && str_contains( $html, 'Archiv der Reisen' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( $nutzer );
$html = do_blocks( $block_archiv );
$t( 'Archiv als Nutzer: „Keine Berechtigung“', str_contains( $html, 'Archiv der Reisen nicht sehen' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( $genehmiger );
$html = do_blocks( $block_archiv );
$t( 'Archiv als Genehmiger: Archivjahre, kein Jahresabschluss', str_contains( $html, 'Archivierte Jahre' ) && ! str_contains( $html, 'hbaes_rk_archivieren' ) );
wp_set_current_user( 0 );

$seite_archiv = wp_insert_post(
	array(
		'post_title'   => 'RKTEST Blöcke Archiv',
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => $block_archiv,
	)
);
$url_archiv   = get_permalink( $seite_archiv );
$keks_adm     = $cookies( $rk_admin );
$post_als     = fn( array $k, array $felder ) => wp_remote_post(
	admin_url( 'admin-post.php' ),
	array(
		'cookies'     => $k,
		'redirection' => 0,
		'timeout'     => 30,
		'body'        => $felder,
	)
);

$html = $body( $get( $url_archiv, $keks_a ) );
$t( 'Abrechnung: Jahresabschluss 2024 im Mandanten des Blocks', str_contains( $html, 'Jahr 2024 archivieren' ) && str_contains( $html, 'name="mandant" value="' . $mid . '"' ) && str_contains( $html, 'name="rk_ziel" value="' . esc_url( $url_archiv ) . '"' ) );
$t( 'Abrechnung: kein „Wieder öffnen“', ! str_contains( $html, 'hbaes_rk_archiv_oeffnen' ) );

$r = $post_a(
	array(
		'action'   => 'hbaes_rk_archivieren',
		'_wpnonce' => $nonce( $html, 'hbaes_rk_archivieren', 'value="2024"' ),
		'jahr'     => 2024,
		'mandant'  => $mid,
		'rk_ziel'  => $url_archiv,
	)
);
$t( 'Jahresabschluss im Block → zurück auf die Seite des Blocks', strtok( $ziel( $r ), '#' ) === $url_archiv, $ziel( $r ) );
$t( 'Abgeschlossene Reisen archiviert, offene nicht', $archiviert( $a_erstattet ) && $archiviert( $a_abgelehnt ) && ! $archiviert( $a_offen ) );
$t( 'Andere Mandanten unverändert', $fremde_archiv() === $fremde_vorher );

$html = $body( $get( $url_archiv, $keks_a ) );
$t( 'Meldung und archiviertes Jahr mit Link auf die Seite', str_contains( $html, '2 Reisen des Jahres 2024 archiviert.' ) && str_contains( $html, esc_url( ReisenSeite::frontend_url( $url_archiv, array( 'jahr' => 2024 ) ) ) ) );
$detail_ar = ReisenSeite::frontend_url( $url_archiv, array( 'aktion' => 'ansehen', 'reise' => $a_erstattet, 'paged' => 1 ) );
$t( 'Archivliste: erstattete Reise mit Detail-Link, CSV mit Mandant', str_contains( $html, esc_url( $detail_ar ) ) && str_contains( $html, 'bereich=archiv' ) && str_contains( $html, 'mandant=' . $mid ) );

$html = $body( $get( $detail_ar, $keks_a ) );
$t( 'Detail im Archiv: archiviert, schreibgeschützt', str_contains( $html, 'Diese Reise ist archiviert' ) && ! str_contains( $html, 'name="erstattet_auf"' ) );
$html = $body( $get( ReisenSeite::frontend_url( $url_archiv, array( 'aktion' => 'ansehen', 'reise' => $a_offen ) ), $keks_a ) );
$t( 'Nicht archivierte Reise im Archiv-Block nicht sichtbar', str_contains( $html, 'keine Berechtigung' ) );
$html = $body( $get( ReisenSeite::frontend_url( $url_archiv, array( 'aktion' => 'ansehen', 'reise' => $id ) ), $keks_a ) );
$t( 'Reise eines anderen Mandanten im Archiv-Block nicht sichtbar', str_contains( $html, 'keine Berechtigung' ) );

$html = $body( $get( $url_archiv, $keks_adm ) );
$t( 'Admin aller Mandanten: „Wieder öffnen“ mit Mandant', str_contains( $html, 'value="hbaes_rk_archiv_oeffnen"' ) && str_contains( $html, 'name="mandant" value="' . $mid . '"' ) );
$r = $post_als(
	$keks_adm,
	array(
		'action'   => 'hbaes_rk_archiv_oeffnen',
		'_wpnonce' => $nonce( $html, 'hbaes_rk_archiv_oeffnen', 'value="2024"' ),
		'jahr'     => 2024,
		'mandant'  => $mid,
		'rk_ziel'  => $url_archiv,
	)
);
$t( 'Wieder öffnen im Block → zurück, Reisen nicht mehr archiviert', strtok( $ziel( $r ), '#' ) === $url_archiv && ! $archiviert( $a_erstattet ) && ! $archiviert( $a_abgelehnt ), $ziel( $r ) );
$html = $body( $get( $url_archiv, $keks_adm ) );
$t( 'Meldung „wieder geöffnet“, kein Archivjahr mehr', str_contains( $html, 'Archivjahr 2024 wieder geöffnet' ) && str_contains( $html, 'Noch kein Jahr archiviert' ) );

echo PHP_EOL . ( 0 === $fehler ? 'Alle Prüfungen bestanden' : $fehler . ' FEHLER' ) . PHP_EOL;
