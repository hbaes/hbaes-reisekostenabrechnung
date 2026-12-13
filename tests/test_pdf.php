<?php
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
$scratch  = rk_testordner();
$log_tab  = rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'log' );
$log_max  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $log_tab ) );
$basis    = get_option( 'siteurl' );
$ablauf   = time() + HOUR_IN_SECONDS;
$benutzer = array();
foreach ( array(
	'nutzer' => 'hbaes_rk_nutzer',
	'fremd'  => 'hbaes_rk_nutzer',
	'gen'    => 'hbaes_rk_genehmiger',
	'abr'    => 'hbaes_rk_abrechnung',
) as $k => $rolle ) {
	$alt = get_user_by( 'login', 'rktest_' . $k );
	if ( $alt ) {
		wp_delete_user( $alt->ID );
	}
	$uid            = wp_insert_user(
		array(
			'user_login'   => 'rktest_' . $k,
			'display_name' => 'RKTEST ' . ucfirst( $k ) . ' Müller',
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
$r = 0;
register_shutdown_function(
	function () use ( &$r, &$benutzer, $log_tab, $log_max ) {
		global $wpdb;
		if ( $r ) {
			rk( \Hbaes\Reisekosten\Belege\BelegService::class )->endgueltig_loeschen( 'reise_id = %d', array( (int) $r ) );
			foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' ) as $k ) {
				$wpdb->delete( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( $k ), array( 'reise_id' => (int) $r ) );
			}
			$wpdb->delete( rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' ), array( 'id' => (int) $r ) );
		}
		foreach ( $benutzer as $bb ) {
			WP_Session_Tokens::get_instance( $bb['id'] )->destroy_all();
			wp_delete_user( $bb['id'] );
		}
		$geloescht = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', $log_tab, $log_max ) );
		echo "Aufgeräumt: Reise $r, Belege, " . count( $benutzer ) . " Benutzer, $geloescht Protokolleinträge aus dem Test. Übrige Reisen: " . $wpdb->get_var( $wpdb->prepare( 'SELECT GROUP_CONCAT(id) FROM %i', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'reisen' ) ) ) . ', übrige Belege: ' . $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', rk( \Hbaes\Reisekosten\Infrastruktur\Datenbank::class )->tabelle( 'belege' ) ) ) . PHP_EOL;
	}
);
$get      = fn( $wer, $pfad ) => wp_remote_get(
	$basis . $pfad,
	array(
		'cookies'     => $benutzer[ $wer ]['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$pdf_link = function ( string $h ) {
	return preg_match( '#href="([^"]*action=hbaes_rk_pdf[^"]*)"#', $h, $m ) ? html_entity_decode( $m[1] ) : '';
};
// Gültigen PDF-Link für einen Benutzer erzeugen (Nonce hängt am Session-Token aus dem Cookie).
$link_fuer = function ( string $wer, int $reise ) use ( &$benutzer, $basis ) {
	$_COOKIE[ LOGGED_IN_COOKIE ] = $benutzer[ $wer ]['cookies'][1]->value;
	wp_set_current_user( $benutzer[ $wer ]['id'] );
	$url = wp_nonce_url( $basis . '/wp-admin/admin-post.php?action=hbaes_rk_pdf&reise=' . $reise, 'hbaes_rk_pdf_' . $reise );
	wp_set_current_user( 0 );
	unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	return html_entity_decode( $url );
};
$seiten    = function ( string $datei ) {
	try {
		$f = new \Hbaes\Reisekosten\Vendor\setasign\Fpdi\Fpdi();
		return $f->setSourceFile( $datei );
	} catch ( \Throwable $e ) {
		return 0;
	}
};

// Testdateien erzeugen: JPG (hochkant), PNG interlaced mit Alpha (quer), PDFs aus den FPDI-Testdaten.
$dateien = rk_testdateien();
$bild    = imagecreatetruecolor( 900, 1200 );
imagefill( $bild, 0, 0, imagecolorallocate( $bild, 255, 255, 240 ) );
imagestring( $bild, 5, 40, 40, 'RKTEST Bahnticket Linz - Muenchen 89,90 EUR', imagecolorallocate( $bild, 0, 0, 0 ) );
imagerectangle( $bild, 10, 10, 889, 1189, imagecolorallocate( $bild, 200, 0, 0 ) );
imagejpeg( $bild, $dateien . 'ticket.jpg', 85 );
$bild = imagecreatetruecolor( 1600, 700 );
imagesavealpha( $bild, true );
imagefill( $bild, 0, 0, imagecolorallocatealpha( $bild, 0, 0, 255, 100 ) );
imagestring( $bild, 5, 40, 40, 'RKTEST Hotelrechnung (PNG interlaced, transparent)', imagecolorallocate( $bild, 0, 0, 0 ) );
imageinterlace( $bild, true );
imagepng( $bild, $dateien . 'hotel.png' );
$kopf = file_get_contents( $dateien . 'hotel.png', false, null, 0, 29 );
$t( 'Test-PNG ist interlaced', 1 === ord( $kopf[28] ) );

// Reise mit Positionen und Belegen.
$n = $benutzer['nutzer']['id'];
$r = rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->anlegen(
	array(
		'zweck'     => 'RKTEST Messe „Interpädagogica“ – Präsentation & Standdienst',
		'reiseziel' => 'München',
		'beginn'    => '2026-11-16 07:00',
		'ende'      => '2026-11-18 19:30',
		'bemerkung' => "Zeile 1 mit Umlauten: äöüß ÄÖÜ €\nZeile 2 … Ende",
	),
	$n
);
$t( 'Reise angelegt', is_int( $r ), is_wp_error( $r ) ? $r->get_error_message() : '' );
$b = array();
foreach ( array(
	'ticket.jpg'          => 'Bahnticket',
	'hotel.png'           => 'Hotelrechnung',
	'compressed-xref.pdf' => 'Parkhaus (PDF 1.6)',
	'programm.pdf'        => 'Tagungsprogramm',
	'verschluesselt.pdf'  => 'Verschlüsselte Rechnung',
) as $datei => $beschreibung ) {
	$b[ $datei ] = rk( \Hbaes\Reisekosten\Belege\BelegService::class )->ablegen( $r, $dateien . $datei, $datei, $beschreibung, $n );
	$t( "Beleg $datei abgelegt", is_int( $b[ $datei ] ), is_wp_error( $b[ $datei ] ) ? $b[ $datei ]->get_error_message() : '' );
}
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r,
	array(
		'datum'          => '2026-11-16',
		'verkehrsmittel' => 'bahn',
		'strecke'        => 'Linz Hbf – München Hbf (ICE, 2. Klasse, mit sehr langer Streckenbeschreibung zum Testen des Umbruchs)',
		'betrag'         => '89,90',
		'beleg_id'       => $b['ticket.jpg'],
	),
	$n
);
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'fahrtkosten',
	$r,
	array(
		'datum'          => '2026-11-18',
		'verkehrsmittel' => 'pkw_privat',
		'strecke'        => 'München – Linz',
		'kilometer'      => '270',
	),
	$n
);
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->position_speichern(
	'uebernachtungen',
	$r,
	array(
		'datum'                 => '2026-11-16',
		'naechte'               => '2',
		'unterkunft'            => 'Hotel Bayerischer Hof',
		'betrag'                => '298,00',
		'beleg_id'              => $b['hotel.png'],
		'fruehstueck_inklusive' => '1',
	),
	$n
);
rk( \Hbaes\Reisekosten\Reisen\PositionService::class )->mahlzeiten_speichern(
	$r,
	array(
		'2026-11-17' => array(
			'fruehstueck' => '1',
			'mittagessen' => '1',
		),
		'2026-11-18' => array( 'fruehstueck' => '1' ),
	),
	$n
);

// Entwurf: Ersteller lädt herunter.
$d    = wp_remote_retrieve_body( $get( 'nutzer', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r ) );
$link = $pdf_link( $d );
$t( 'Detailseite hat Button „PDF herunterladen“', '' !== $link && str_contains( $d, 'PDF herunterladen' ) );
$a = wp_remote_get(
	$link,
	array(
		'cookies'     => $benutzer['nutzer']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$k = wp_remote_retrieve_body( $a );
$t( 'Entwurf: HTTP 200, application/pdf, beginnt mit %PDF', 200 === wp_remote_retrieve_response_code( $a ) && 'application/pdf' === wp_remote_retrieve_header( $a, 'content-type' ) && str_starts_with( $k, '%PDF' ), 'HTTP ' . wp_remote_retrieve_response_code( $a ) . ' ' . substr( wp_strip_all_tags( $k ), 0, 120 ) );
$t( 'Dateiname im Header', str_contains( (string) wp_remote_retrieve_header( $a, 'content-disposition' ), 'filename="Reisekostenabrechnung-' . $r . '-rktest-messe-interpaedagogica' ), (string) wp_remote_retrieve_header( $a, 'content-disposition' ) );
file_put_contents( $scratch . 'pdf_entwurf.pdf', $k );
$n_seiten = $seiten( $scratch . 'pdf_entwurf.pdf' );
$erwartet = 2 + 1 + 1 + max( 1, $seiten( $dateien . 'compressed-xref.pdf' ) ) + $seiten( $dateien . 'programm.pdf' ) + 1;
echo '       Seiten Word2010: ' . $seiten( $dateien . 'programm.pdf' ) . ', compressed-xref lesbar: ' . ( $seiten( $dateien . 'compressed-xref.pdf' ) ? 'ja' : 'nein' ) . PHP_EOL;
$t( 'PDF ist mit FPDI lesbar, Seitenzahl plausibel', $n_seiten >= $erwartet - 1 && $n_seiten <= $erwartet, "$n_seiten Seiten, erwartet ca. $erwartet" );

// Einreichen und genehmigen.
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r, 'eingereicht', $n );
$t(
	'Abrechnung darf eingereichte Reise nicht als PDF laden',
	403 === wp_remote_retrieve_response_code(
		wp_remote_get(
			$link_fuer( 'abr', $r ),
			array(
				'cookies'     => $benutzer['abr']['cookies'],
				'redirection' => 0,
			)
		)
	)
);
rk( \Hbaes\Reisekosten\Reisen\ReiseService::class )->status_wechseln( $r, 'genehmigt', $benutzer['gen']['id'] );

$d    = wp_remote_retrieve_body( $get( 'gen', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r . '&von=genehmigen' ) );
$link = $pdf_link( $d );
$a    = wp_remote_get(
	$link,
	array(
		'cookies'     => $benutzer['gen']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$t( 'Genehmiger lädt genehmigte Reise als PDF', 200 === wp_remote_retrieve_response_code( $a ) && str_starts_with( wp_remote_retrieve_body( $a ), '%PDF' ) );
file_put_contents( $scratch . 'pdf_genehmigt.pdf', wp_remote_retrieve_body( $a ) );

$d        = wp_remote_retrieve_body( $get( 'abr', '/wp-admin/admin.php?page=hbaes-reisekosten&aktion=ansehen&reise=' . $r . '&von=erstatten' ) );
$link_abr = $pdf_link( $d );
$a        = wp_remote_get(
	$link_abr,
	array(
		'cookies'     => $benutzer['abr']['cookies'],
		'redirection' => 0,
		'timeout'     => 60,
	)
);
$t( 'Abrechnung lädt genehmigte Reise als PDF', 200 === wp_remote_retrieve_response_code( $a ) && str_starts_with( wp_remote_retrieve_body( $a ), '%PDF' ) );

// Fremder Nutzer mit gültigem eigenem Nonce: verweigert und protokolliert.
$fremd_link = $link_fuer( 'fremd', $r );
$a          = wp_remote_get(
	$fremd_link,
	array(
		'cookies'     => $benutzer['fremd']['cookies'],
		'redirection' => 0,
	)
);
$t( 'Fremder Nutzer: HTTP 403, kein PDF', 403 === wp_remote_retrieve_response_code( $a ) && ! str_starts_with( wp_remote_retrieve_body( $a ), '%PDF' ), 'HTTP ' . wp_remote_retrieve_response_code( $a ) );

// Link eines anderen Benutzers (fremder Nonce) wird abgewiesen.
$a = wp_remote_get(
	$link,
	array(
		'cookies'     => $benutzer['nutzer']['cookies'],
		'redirection' => 0,
	)
);
$t( 'Nonce des Genehmigers gilt nicht für den Nutzer', 403 === wp_remote_retrieve_response_code( $a ) && ! str_starts_with( wp_remote_retrieve_body( $a ), '%PDF' ), 'HTTP ' . wp_remote_retrieve_response_code( $a ) );

// Unkomprimiertes PDF direkt erzeugen, um den Text zu prüfen.
wp_set_current_user( $benutzer['gen']['id'] );
$erg = rk( \Hbaes\Reisekosten\Pdf\PdfErzeuger::class )->erzeugen( rk( \Hbaes\Reisekosten\Reisen\ReiseRepository::class )->holen( $r ) );
wp_set_current_user( 0 );
echo '       Eingebettet: ' . wp_json_encode( $erg['eingebettet'] ) . ' Fehlerhaft: ' . wp_json_encode( $erg['fehlerhaft'], JSON_UNESCAPED_UNICODE ) . ' Belege: ' . wp_json_encode( $b ) . PHP_EOL;
$t( 'JPG, PNG und Word-PDF eingebettet, verschlüsseltes PDF als Hinweisseite', in_array( $b['ticket.jpg'], $erg['eingebettet'], true ) && in_array( $b['hotel.png'], $erg['eingebettet'], true ) && in_array( $b['programm.pdf'], $erg['eingebettet'], true ) && isset( $erg['fehlerhaft'][ $b['verschluesselt.pdf'] ] ) );

// Dateianhänge: aus dem PDF auslesen und mit den Originalen vergleichen.
preg_match_all( '#<</Type /EmbeddedFile /Subtype /(\S+) /Filter /FlateDecode /Length (\d+) /Params <</Size (\d+)>>>>\nstream\n#', $erg['pdf'], $treffer, PREG_OFFSET_CAPTURE );
$inhalte = array();
foreach ( $treffer[0] as $i => $m ) {
	$inhalte[] = gzuncompress( substr( $erg['pdf'], $m[1] + strlen( $m[0] ), (int) $treffer[2][ $i ][0] ) );
}
$t( 'Zwei Dateianhänge eingebettet (PDF 1.6 und verschlüsselt)', 2 === count( $inhalte ), count( $inhalte ) . ' gefunden' );
$t( 'Anhänge sind byte-identisch mit den Originalen', 2 === count( $inhalte ) && file_get_contents( $dateien . 'compressed-xref.pdf' ) === $inhalte[0] && file_get_contents( $dateien . 'verschluesselt.pdf' ) === $inhalte[1] );
$t( 'Katalog verweist auf die Anhänge, Namen mit Belegnummer', (bool) preg_match( '#/Names <</EmbeddedFiles \d+ 0 R>>#', $erg['pdf'] ) && str_contains( $erg['pdf'], '(B3-compressed-xref.pdf)' ) && str_contains( $erg['pdf'], '(B5-verschluesselt.pdf)' ) );
file_put_contents( $scratch . 'pdf_direkt.pdf', $erg['pdf'] );

// Protokoll.
$eintraege = $wpdb->get_results( $wpdb->prepare( 'SELECT stufe, bereich, nachricht FROM %i WHERE id > %d ORDER BY id', $log_tab, $log_max ) );
$text      = implode( "\n", array_map( fn( $e ) => "$e->stufe|$e->bereich|$e->nachricht", $eintraege ) );
$t( 'Protokoll: 3 erfolgreiche Downloads', 3 === preg_match_all( '/info\|pdf\|PDF der Reise #' . $r . '.*heruntergeladen/u', $text ) );
$t( 'Protokoll: Warnung zum nicht eingebetteten Beleg', (bool) preg_match( '/warnung\|pdf\|.*\d Beleg\(e\) nicht als Seite eingebettet/u', $text ) );
$t( 'Protokoll: verweigerte Zugriffe (Abrechnung bei eingereicht, fremder Nutzer)', 2 === preg_match_all( '/warnung\\|.*PDF herunterladen/u', $text ) );

$debug = WP_CONTENT_DIR . '/debug.log';
$t( 'Keine PHP-Meldungen zum Plugin', ! file_exists( $debug ) || ! str_contains( (string) file_get_contents( $debug ), 'hbaes-reisekostenabrechnung' ) );

echo PHP_EOL . ( $fehler ? "$fehler FEHLER" : 'Alle Prüfungen bestanden' ) . PHP_EOL;
