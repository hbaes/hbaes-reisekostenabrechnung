<?php
/**
 * Test der REST-API „hbaes-reisekosten/v1“ (ab 2.8.0): Positionen, Mahlzeiten, Belege und Statuswechsel über HTTP mit
 * REST-Nonce, Rechte (fremde Reisen, gesperrte Reisen, ohne Nonce), Fehlercodes und Einbindung des Skripts.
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
		$mid = rk( MandantService::class )->anlegen( 'RKTEST REST ' . wp_generate_password( 6, false ), $uid );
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
$rs   = rk( ReiseService::class );
$api  = $basis . '/' . rest_get_url_prefix() . '/hbaes-reisekosten/v1/';
$jahr = (int) wp_date( 'Y' );

// REST-Aufruf mit Cookies und REST-Nonce ($mit_nonce = false: ohne Header). Liefert [ HTTP-Status, JSON ].
$rest = function ( string $wer, string $methode, string $pfad, array $felder = array(), ?array $datei = null, bool $mit_nonce = true ) use ( &$benutzer, $api, $nonce ) {
	$args = array(
		'method'      => $methode,
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
		'headers'     => $mit_nonce ? array( 'X-WP-Nonce' => $nonce( $wer, 'wp_rest' ) ) : array(),
	);
	if ( null === $datei ) {
		if ( ! empty( $felder ) ) {
			$args['body'] = $felder;
		}
	} else {
		$grenze = 'rk' . wp_generate_password( 16, false );
		$body   = '';
		foreach ( $felder as $k => $v ) {
			$body .= "--$grenze\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
		}
		$body                           .= "--$grenze\r\nContent-Disposition: form-data; name=\"beleg\"; filename=\"{$datei['name']}\"\r\nContent-Type: {$datei['typ']}\r\n\r\n{$datei['inhalt']}\r\n--$grenze--\r\n";
		$args['body']                    = $body;
		$args['headers']['Content-Type'] = 'multipart/form-data; boundary=' . $grenze;
	}
	$antwort = wp_remote_request( $api . $pfad, $args );

	return array( (int) wp_remote_retrieve_response_code( $antwort ), json_decode( wp_remote_retrieve_body( $antwort ), true ) );
};

// Zweitägige Reise von Anna im Test-Mandanten.
$id = $rs->anlegen(
	array(
		'zweck'     => 'RKTEST REST',
		'reiseziel' => 'Linz',
		'beginn'    => sprintf( '%04d-02-10 08:00', $jahr ),
		'ende'      => sprintf( '%04d-02-11 18:00', $jahr ),
	),
	$an
);
if ( is_wp_error( $id ) ) {
	$t( 'Testreise anlegen', false, $id->get_error_message() );
	return;
}
$reisen[] = $id;
$tag      = sprintf( '%04d-02-10', $jahr );

// Lesen.
list( $s, $j ) = $rest( 'anna', 'GET', 'reisen/' . $id );
$t( 'GET Reise: eigene lesbar', 200 === $s && 'entwurf' === ( $j['status'] ?? '' ) && true === ( $j['bearbeitbar'] ?? null ), "HTTP $s" );
list( $s ) = $rest( 'bert', 'GET', 'reisen/' . $id );
$t( 'GET Reise: fremde Reise 404', 404 === $s, "HTTP $s" );
list( $s, $j ) = $rest( 'anna', 'GET', 'reisen/' . $id, array(), null, false );
$t( 'Ohne REST-Nonce: kein Zugriff', 401 === $s || 403 === $s, "HTTP $s " . ( $j['code'] ?? '' ) );

// Position anlegen, ändern, Fehler.
$felder        = array(
	'datum'          => $tag,
	'spesenart_wahl' => 'sonstige',
	'spesenart'      => 'RKTEST Startgeld',
	'betrag'         => '12,50',
);
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/positionen/spesen", $felder );
$t( 'Spese anlegen', 200 === $s && 12.5 === (float) ( $j['reise']['summen']['spesen'] ?? 0 ) && 'Position gespeichert.' === ( $j['meldung'] ?? '' ), "HTTP $s " . wp_json_encode( $j ) );
$spese         = rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->positionen( 'spesen', $id )[0] ?? null;
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/positionen/spesen/" . (int) ( $spese->id ?? 0 ), array_merge( $felder, array( 'betrag' => '20' ) ) );
$t( 'Spese ändern', 200 === $s && 20.0 === (float) ( $j['reise']['summen']['spesen'] ?? 0 ), "HTTP $s" );
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/positionen/spesen", array_merge( $felder, array( 'betrag' => '' ) ) );
$t( 'Ungültige Eingabe: 400 rk_eingabe', 400 === $s && 'rk_eingabe' === ( $j['code'] ?? '' ) && '' !== ( $j['message'] ?? '' ), "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/positionen/unbekannt", $felder );
$t( 'Unbekannter Typ: Fehler', 400 === $s && 'rk_typ' === ( $j['code'] ?? '' ), "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest( 'bert', 'POST', "reisen/$id/positionen/spesen", $felder );
$t( 'Fremde Reise: Position anlegen verweigert', in_array( $s, array( 403, 404 ), true ), "HTTP $s " . ( $j['code'] ?? '' ) );

// Fahrt mit km-Geld (Server rechnet).
list( $s, $j ) = $rest(
	'anna',
	'POST',
	"reisen/$id/positionen/fahrtkosten",
	array(
		'datum'          => $tag,
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'Linz – Wels',
		'kilometer'      => '100',
	)
);
$t( 'Fahrt mit km-Geld', 200 === $s && (float) ( $j['reise']['summen']['fahrtkosten'] ?? 0 ) > 0, "HTTP $s " . wp_json_encode( $j['reise']['summen'] ?? null ) );

// Mahlzeiten.
$vorher        = (float) rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->summen( $id )['verpflegung'];
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/mahlzeiten", array( "mahlzeiten[$tag][fruehstueck]" => '1' ) );
$t( 'Mahlzeiten speichern: Verpflegung gekürzt', 200 === $s && (float) ( $j['reise']['summen']['verpflegung'] ?? 0 ) < $vorher, "HTTP $s vorher $vorher" );

// Beleg hochladen und löschen.
$datei         = array(
	'name'   => 'ticket.jpg',
	'typ'    => 'image/jpeg',
	'inhalt' => (string) file_get_contents( rk_testdateien() . 'ticket.jpg' ),
);
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/belege", array( 'beschreibung' => 'RKTEST Ticket' ), $datei );
$t( 'Beleg hochladen', 200 === $s && 1 === ( $j['reise']['belege'] ?? 0 ), "HTTP $s " . ( $j['message'] ?? '' ) );
list( $s, $j ) = $rest(
	'anna',
	'POST',
	"reisen/$id/belege",
	array(),
	array(
		'name'   => 'boese.php',
		'typ'    => 'application/pdf',
		'inhalt' => '<?php echo 1;',
	)
);
$t( 'Ungültiger Beleg: 400 rk_upload', 400 === $s && 'rk_upload' === ( $j['code'] ?? '' ), "HTTP $s " . ( $j['code'] ?? '' ) );
$beleg         = rk( \Hbaes\Reisekosten\Belege\BelegRepository::class )->fuer_reise( $id )[0] ?? null;
list( $s, $j ) = $rest( 'anna', 'DELETE', "reisen/$id/belege/" . (int) ( $beleg->id ?? 0 ) );
$t( 'Beleg löschen', 200 === $s && 0 === ( $j['reise']['belege'] ?? -1 ), "HTTP $s" );

// Position löschen.
list( $s, $j ) = $rest( 'anna', 'DELETE', "reisen/$id/positionen/spesen/" . (int) ( $spese->id ?? 0 ) );
$t( 'Spese löschen', 200 === $s && 0.0 === (float) ( $j['reise']['summen']['spesen'] ?? -1 ), "HTTP $s" );

// Statuswechsel.
list( $s, $j ) = $rest( 'bert', 'POST', "reisen/$id/status", array( 'neu' => 'eingereicht' ) );
$t( 'Fremde Reise einreichen verweigert', in_array( $s, array( 403, 404 ), true ), "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/status", array( 'neu' => 'eingereicht' ) );
$t( 'Einreichen', 200 === $s && 'eingereicht' === ( $j['reise']['status'] ?? '' ) && false === ( $j['reise']['bearbeitbar'] ?? null ) && 'Reise eingereicht.' === ( $j['meldung'] ?? '' ), "HTTP $s" );
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/positionen/spesen", $felder );
$t( 'Eingereichte Reise: Position verweigert (403)', 403 === $s && 'rk_zugriff' === ( $j['code'] ?? '' ), "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest( 'anna', 'POST', "reisen/$id/status", array( 'neu' => 'genehmigt' ) );
$t( 'Eigene Reise genehmigen verweigert', 403 === $s, "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest( 'gen', 'POST', "reisen/$id/status", array( 'neu' => 'abgelehnt' ) );
$t( 'Ablehnen ohne Grund: Fehler', 400 === $s && 'rk_grund' === ( $j['code'] ?? '' ), "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest( 'gen', 'POST', "reisen/$id/status", array( 'neu' => 'genehmigt' ) );
$t( 'Genehmigen durch Genehmiger', 200 === $s && 'genehmigt' === ( $j['reise']['status'] ?? '' ), "HTTP $s" );
list( $s, $j ) = $rest( 'gen', 'POST', "reisen/$id/status", array( 'neu' => 'genehmigt' ) );
$t( 'Doppelt genehmigen verweigert', 403 === $s || 409 === $s, "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest( 'abr', 'POST', "reisen/$id/status", array( 'neu' => 'erstattet' ) );
$t( 'Erstatten ohne Zahlungsweg: 400', 400 === $s, "HTTP $s " . ( $j['code'] ?? '' ) );
list( $s, $j ) = $rest(
	'abr',
	'POST',
	"reisen/$id/status",
	array(
		'neu'           => 'erstattet',
		'erstattet_auf' => 'bar',
	)
);
$t( 'Erstatten mit Zahlungsweg', 200 === $s && 'erstattet' === ( $j['reise']['status'] ?? '' ), "HTTP $s" );

// Oberfläche: Detailseite mit Bereich und Skript, Positionsseite ohne Bereich.
$h = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id );
$t( 'Detailseite: Bereich für den Austausch', str_contains( $h, 'class="hbaes-rk-detail" data-reise="' . $id . '"' ) );
$t( 'Detailseite: Skript und API-Adresse', str_contains( $h, 'ohne-neuladen.js' ) && str_contains( $h, 'hbaesRkRest' ) && str_contains( $h, 'hbaes-reisekosten\/v1' ) );
$h = $html( 'anna', '/wp-admin/admin.php?page=hbaes-reisekosten-meine' );
$t( 'Meine Reisen: kein Skript', ! str_contains( $h, 'ohne-neuladen.js' ) );

// Protokoll: Aktionen über die API landen wie gewohnt im Protokoll.
$text = implode( ' | ', $wpdb->get_col( $wpdb->prepare( 'SELECT nachricht FROM %i WHERE mandant_id = %d', $log_tab, $mid ) ) );
$t( 'Protokoll enthält Statuswechsel', str_contains( $text, 'eingereicht' ) && str_contains( $text, 'genehmigt' ), substr( $text, 0, 120 ) );

$debug = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Meldungen zum Plugin', ! file_exists( $debug ) || ! str_contains( (string) file_get_contents( $debug ), 'hbaes-reisekostenabrechnung' ) );
echo PHP_EOL . ( 0 === $fehler ? 'Alles OK' : "$fehler Fehler" ) . PHP_EOL;
