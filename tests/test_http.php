<?php
/**
 * Ende-zu-Ende-Test über HTTP: echte Seitenaufrufe, Formular-Nonces und Multipart-Upload.
 *
 * @package HbaesReisekosten
 */

global $wpdb;
require __DIR__ . '/bootstrap.php';
$fehler = 0;
$t      = function ( string $text, bool $ok, string $info = '' ) use ( &$fehler ) {
	if ( ! $ok ) {
		++$fehler;
	}
	echo ( $ok ? 'OK     ' : 'FEHLER ' ) . $text . ( '' !== $info ? "  [$info]" : '' ) . PHP_EOL;
};

$basis = untrailingslashit( get_option( 'siteurl' ) );

// Testbenutzer mit Sitzung und Auth-Cookies.
$uid     = wp_insert_user(
	array(
		'user_login' => 'rktest_http',
		'user_pass'  => wp_generate_password(),
		'role'       => 'hbaes_rk_nutzer',
	)
);
$ablauf  = time() + HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( $uid )->create( $ablauf );
$cookies = array(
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

$get  = function ( string $pfad ) use ( $basis, $cookies ) {
	return wp_remote_get(
		$basis . $pfad,
		array(
			'cookies'     => $cookies,
			'redirection' => 0,
			'timeout'     => 30,
		)
	);
};
$post = function ( array $felder, ?array $datei = null ) use ( $basis, $cookies ) {
	$args = array(
		'cookies'     => $cookies,
		'redirection' => 0,
		'timeout'     => 30,
	);
	if ( null === $datei ) {
		$args['body'] = $felder;
	} else {
		$grenze = 'rk' . wp_generate_password( 16, false );
		$body   = '';
		foreach ( $felder as $k => $v ) {
			$body .= "--$grenze\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
		}
		$body           .= "--$grenze\r\nContent-Disposition: form-data; name=\"beleg\"; filename=\"{$datei['name']}\"\r\nContent-Type: {$datei['typ']}\r\n\r\n{$datei['inhalt']}\r\n--$grenze--\r\n";
		$args['body']    = $body;
		$args['headers'] = array( 'Content-Type' => 'multipart/form-data; boundary=' . $grenze );
	}
	return wp_remote_post( $basis . '/wp-admin/admin-post.php', $args );
};
// Nonce aus dem Formular mit der passenden action holen.
$nonce = function ( string $html, string $aktion, string $zusatz = '' ) {
	foreach ( preg_split( '/<form\b/i', $html ) as $form ) {
		if ( str_contains( $form, 'value="' . $aktion . '"' ) && ( '' === $zusatz || str_contains( $form, $zusatz ) ) && preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $form, $m ) ) {
			return $m[1];
		}
	}
	return '';
};
$ziel  = fn( $antwort ) => wp_remote_retrieve_header( $antwort, 'location' );
$code  = fn( $antwort ) => is_wp_error( $antwort ) ? $antwort->get_error_message() : (string) wp_remote_retrieve_response_code( $antwort );

// 1. Seite „Neue Reise“.
$r    = $get( '/wp-admin/admin.php?page=hbaes-reisekosten-neu' );
$html = wp_remote_retrieve_body( $r );
$n    = $nonce( $html, 'hbaes_rk_reise_speichern' );
$t( 'Seite „Neue Reise“ lädt mit Nonce', '200' === $code( $r ) && '' !== $n, 'HTTP ' . $code( $r ) );

// 2. Ungültig absenden → Fehler und Werte bleiben erhalten.
$r    = $post(
	array(
		'action'    => 'hbaes_rk_reise_speichern',
		'_wpnonce'  => $n,
		'reise_id'  => 0,
		'zweck'     => 'RKHTTP Kunde',
		'reiseziel' => '',
		'beginn'    => '2026-11-03T08:00',
		'ende'      => '2026-11-04T17:00',
	)
);
$html = wp_remote_retrieve_body( $get( '/wp-admin/admin.php?page=hbaes-reisekosten-neu' ) );
$t( 'Fehlende Pflichtangabe → Fehlermeldung, Eingabe erhalten', str_contains( $html, 'Bitte das Reiseziel angeben' ) && str_contains( $html, 'value="RKHTTP Kunde"' ) );

// 3. Gültig absenden → Weiterleitung zur Detailseite.
$n = $nonce( $html, 'hbaes_rk_reise_speichern' );
$r = $post(
	array(
		'action'    => 'hbaes_rk_reise_speichern',
		'_wpnonce'  => $n,
		'reise_id'  => 0,
		'zweck'     => 'RKHTTP Kunde',
		'reiseziel' => 'Salzburg',
		'beginn'    => '2026-11-03T08:00',
		'ende'      => '2026-11-04T17:00',
		'bemerkung' => "Zeile 1\nZeile 2",
	)
);
preg_match( '/reise=(\d+)/', (string) $ziel( $r ), $m );
$id = (int) ( $m[1] ?? 0 );
$t( 'Reise per Formular angelegt', '302' === $code( $r ) && $id > 0, "Reise $id" );

$detail = fn() => wp_remote_retrieve_body( $get( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $id ) );
$html   = $detail();
$t( 'Detailseite mit Erfolgsmeldung und 2 Verpflegungstagen', str_contains( $html, 'Reise angelegt' ) && 2 === substr_count( $html, 'name="mahlzeiten[' ) / 3 );

// 4. Fahrt hinzufügen.
$r    = $post(
	array(
		'action'         => 'hbaes_rk_position_speichern',
		'_wpnonce'       => $nonce( $html, 'hbaes_rk_position_speichern', 'value="fahrtkosten"' ),
		'typ'            => 'fahrtkosten',
		'reise_id'       => $id,
		'pos_id'         => 0,
		'datum'          => '2026-11-03',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'Linz – Salzburg',
		'kilometer'      => '135',
		'beleg_id'       => 0,
	)
);
$html = $detail();
$t( 'Fahrt per Formular gespeichert (40,50 €)', '302' === $code( $r ) && str_contains( $html, 'Linz – Salzburg' ) && str_contains( $html, '40,50 €' ) );

// 5. Beleg per Multipart hochladen (echtes is_uploaded_file/move_uploaded_file).
$pdf  = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
$r    = $post(
	array(
		'action'       => 'hbaes_rk_beleg_hochladen',
		'_wpnonce'     => $nonce( $html, 'hbaes_rk_beleg_hochladen' ),
		'reise_id'     => $id,
		'beschreibung' => 'Hotelrechnung',
	),
	array(
		'name'   => 'Hotel Rechnung (Nov).pdf',
		'typ'    => 'application/pdf',
		'inhalt' => $pdf,
	)
);
$html = $detail();
$t( 'Beleg hochgeladen, Originalname lesbar', '302' === $code( $r ) && str_contains( $html, 'Hotel Rechnung (Nov).pdf' ) && str_contains( $html, 'Beleg hochgeladen' ) );

$r    = $post(
	array(
		'action'       => 'hbaes_rk_beleg_hochladen',
		'_wpnonce'     => $nonce( $html, 'hbaes_rk_beleg_hochladen' ),
		'reise_id'     => $id,
		'beschreibung' => '',
	),
	array(
		'name'   => 'skript.pdf',
		'typ'    => 'application/pdf',
		'inhalt' => '<?php phpinfo();',
	)
);
$html = $detail();
$t( 'Getarnte PHP-Datei abgelehnt', str_contains( $html, 'Nur PDF-, JPG- und PNG-Dateien' ) );

// 6. Download über das Plugin, direkter Zugriff gesperrt.
preg_match( '/href="([^"]*hbaes_rk_beleg_herunterladen[^"]*)"/', $html, $m );
$dl = $get( str_replace( $basis, '', html_entity_decode( $m[1] ?? '' ) ) );
$t( 'Download liefert die PDF mit Originalnamen', '200' === $code( $dl ) && wp_remote_retrieve_body( $dl ) === $pdf && str_contains( (string) wp_remote_retrieve_header( $dl, 'content-disposition' ), 'Hotel Rechnung (Nov).pdf' ) );
$beleg  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE reise_id = %d', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'belege' ), $id ) );
$direkt = wp_remote_get( $basis . '/wp-content/uploads/hbaes-reisekosten-belege/' . $beleg->dateipfad );
$t( 'Direkter URL-Zugriff auf die Datei', '200' !== $code( $direkt ) || wp_remote_retrieve_body( $direkt ) !== $pdf, 'HTTP ' . $code( $direkt ) . ' (lokaler PHP-Server ignoriert .htaccess)' );

// 7. Mahlzeiten speichern.
$r    = $post(
	array(
		'action'                              => 'hbaes_rk_mahlzeiten_speichern',
		'_wpnonce'                            => $nonce( $html, 'hbaes_rk_mahlzeiten_speichern' ),
		'reise_id'                            => $id,
		'mahlzeiten[2026-11-04][fruehstueck]' => '1',
	)
);
$html = $detail();
$t( 'Frühstück am Abreisetag → 14,00 − 5,60 = 8,40 €', str_contains( $html, '8,40 €' ) );

// 8. Einreichen → gesperrt, Formulare verschwinden.
$r    = $post(
	array(
		'action'   => 'hbaes_rk_status',
		'_wpnonce' => $nonce( $html, 'hbaes_rk_status', 'value="eingereicht"' ),
		'reise_id' => $id,
		'neu'      => 'eingereicht',
	)
);
$html = $detail();
$t( 'Eingereicht: Hinweis, kein Hinzufügen-Formular, Zurückziehen-Button', str_contains( $html, 'Reise eingereicht' ) && ! str_contains( $html, 'hbaes_rk_position_speichern' ) && str_contains( $html, 'value="entwurf"' ) );

// 9. Manipulierte Anfrage trotz Sperre (alter Nonce) → abgewiesen.
$alt_nonce = wp_create_nonce( 'x' );
$r         = $post(
	array(
		'action'   => 'hbaes_rk_position_speichern',
		'_wpnonce' => 'ungueltig',
		'typ'      => 'fahrtkosten',
		'reise_id' => $id,
	)
);
$t( 'Ungültiger Nonce → abgewiesen', ( in_array( $code( $r ), array( '403', '200' ), true ) && str_contains( wp_remote_retrieve_body( $r ), 'link you followed has expired' ) ) || '403' === $code( $r ), 'HTTP ' . $code( $r ) );

// 10. Liste.
$html = wp_remote_retrieve_body( $get( '/wp-admin/admin.php?page=hbaes-reisekosten-meine' ) );
$t( 'Liste zeigt Reise mit Summe und Status', str_contains( $html, 'RKHTTP Kunde' ) && str_contains( $html, 'Eingereicht' ) && str_contains( $html, '62,90 €' ) );

// 11. Fremde Reise ansehen → verweigert.
$fremd = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE benutzer_id <> %d ORDER BY id DESC LIMIT 1', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' ), $uid ) );
$html  = wp_remote_retrieve_body( $get( '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $fremd ) );
$t( 'Fremde Reise nicht sichtbar', $fremd > 0 && str_contains( $html, 'keine Berechtigung' ), "Reise $fremd" );

// 12. PHP-Fehler in den Antworten?
$log = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Warnungen/Fehler zum Plugin im debug.log', ! file_exists( $log ) || ! preg_match( '/hbaes-reisekostenabrechnung/', (string) file_get_contents( $log, false, null, max( 0, filesize( $log ) - 20000 ) ) ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle HTTP-Prüfungen bestanden' ) . PHP_EOL;
update_option( 'rktest_http_uid', $uid, false );
