<?php
/**
 * Gemeinsamer Start aller Testskripte: Schutzabfrage, Sicherheitsnetz und Hilfsfunktionen.
 *
 * Ausführen nur über WP-CLI (`studio wp eval-file tests/test_….php` bzw. tests/alle-tests.ps1) und nur in
 * einer lokalen oder Entwicklungsumgebung (wp_get_environment_type()). Die Tests legen Reisen, Benutzer
 * und Dateien an.
 *
 * Sicherheitsnetz: Merkt sich beim Start die höchsten IDs und entfernt beim Skriptende (auch nach einem
 * Abbruch) nur, was danach entstanden ist: Reisen mit Zweck „RK…“ samt Positionen, Belegen und Dateien,
 * Benutzer „rktest_…“, Protokolleinträge und den temporären Testordner. Nie mehr. Es nutzt bewusst keine
 * Plugin-Klassen, damit es auch nach einem Umbau noch aufräumt.
 *
 * @package HbaesReisekosten
 */

// Nur im WordPress-Kontext über WP-CLI.
if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

if ( ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
	echo 'Abbruch: Die Tests laufen nur in einer lokalen oder Entwicklungsumgebung (WP_ENVIRONMENT_TYPE), nicht in „'
		. wp_get_environment_type() . '“.' . PHP_EOL;
	exit( 1 );
}

global $wpdb;
require_once ABSPATH . 'wp-admin/includes/user.php';

$GLOBALS['rk_sicherung'] = array(
	'reise'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $wpdb->prefix . 'hbaes_rk_reisen' ) ),
	'log'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $wpdb->prefix . 'hbaes_rk_log' ) ),
	'user'   => (int) $wpdb->get_var( "SELECT COALESCE(MAX(ID), 0) FROM {$wpdb->users}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	'ordner' => null,
);

/**
 * Entfernt alle Testdaten dieses Laufs (nur einmal).
 */
function rk_aufraeumen(): void {
	global $wpdb;
	if ( ! empty( $GLOBALS['rk_sicherung']['erledigt'] ) ) {
		return;
	}
	$GLOBALS['rk_sicherung']['erledigt'] = true;
	$s                                   = $GLOBALS['rk_sicherung'];
	$p                                   = $wpdb->prefix . 'hbaes_rk_';
	// Wie Infrastruktur\Pfade::belege_verzeichnis(), aber ohne Plugin-Klassen (relative Angaben gelten ab ABSPATH).
	$belege = defined( 'HBAES_REISEKOSTEN_BELEGE_DIR' ) && '' !== trim( (string) HBAES_REISEKOSTEN_BELEGE_DIR )
		? trim( (string) HBAES_REISEKOSTEN_BELEGE_DIR )
		: trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'hbaes-reisekosten-belege/';
	if ( ! path_is_absolute( $belege ) ) {
		$belege = ABSPATH . ltrim( $belege, '/\\' );
	}
	$belege = trailingslashit( wp_normalize_path( $belege ) );

	$users = get_users(
		array(
			'search'         => 'rktest_*',
			'search_columns' => array( 'user_login' ),
			'fields'         => 'ID',
		)
	);
	$neu   = array_filter( $users, fn( $u ) => (int) $u > $s['user'] );
	// Neue Reisen mit Testzweck „RK…“ oder von einem in diesem Lauf angelegten Testbenutzer.
	$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %d AND zweck LIKE %s', $p . 'reisen', $s['reise'], 'RK%' ) ) );
	foreach ( $neu as $uid ) {
		$ids = array_merge( $ids, array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %d AND benutzer_id = %d', $p . 'reisen', $s['reise'], (int) $uid ) ) ) );
	}
	$ids = array_unique( $ids );
	foreach ( $ids as $id ) {
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT dateipfad FROM %i WHERE reise_id = %d', $p . 'belege', $id ) ) as $pfad ) {
			if ( '' !== $pfad && ! str_contains( $pfad, '..' ) && is_file( $belege . $pfad ) ) {
				wp_delete_file( $belege . $pfad );
			}
		}
		foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen', 'belege' ) as $k ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE reise_id = %d', $p . $k, $id ) );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', $p . 'reisen', $id ) );
	}

	foreach ( $neu as $uid ) {
		WP_Session_Tokens::get_instance( (int) $uid )->destroy_all();
		wp_delete_user( (int) $uid );
	}
	delete_option( 'rktest_http_uid' );

	$log = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', $p . 'log', $s['log'] ) );

	if ( null !== $s['ordner'] && is_dir( $s['ordner'] ) ) {
		rk_ordner_loeschen( $s['ordner'] );
	}

	echo PHP_EOL . sprintf( '[Sicherung] %d Testreise(n), %d Testbenutzer, %d Protokolleinträge entfernt', count( $ids ), count( $neu ), $log ) . PHP_EOL;
}

register_shutdown_function( 'rk_aufraeumen' );

// Der Fatal-Error-Handler von WordPress beendet per wp_die(), danach laufen keine Shutdown-Funktionen mehr.
set_exception_handler(
	function ( Throwable $e ) {
		echo PHP_EOL . 'Uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL;
		rk_aufraeumen();
		exit( 1 );
	}
);

/**
 * Eine Reise, die schon vor dem Testlauf existierte (für „bleibt unverändert“-Prüfungen), oder null.
 *
 * @return object|null Zeile mit id.
 */
function rk_bestehende_reise(): ?object {
	global $wpdb;
	$reise = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM %i WHERE id <= %d AND geloescht_am IS NULL ORDER BY id LIMIT 1', $wpdb->prefix . 'hbaes_rk_reisen', $GLOBALS['rk_sicherung']['reise'] ) );
	if ( ! $reise ) {
		echo 'ÜBERSPRUNGEN Prüfung an einer bestehenden Reise: Vor dem Test gab es keine Reise.' . PHP_EOL;
	}
	return $reise ? $reise : null;
}

/**
 * Dienst aus dem Plugin-Container.
 *
 * @template T of object
 * @param class-string<T> $klasse Klasse.
 * @return T
 */
function rk( string $klasse ): object {
	return \Hbaes\Reisekosten\Plugin::instanz()->holen( ltrim( $klasse, '\\' ) );
}

/**
 * Löscht einen Ordner rekursiv (nur innerhalb des temporären Verzeichnisses).
 *
 * @param string $ordner Ordner.
 */
function rk_ordner_loeschen( string $ordner ): void {
	$tmp = realpath( get_temp_dir() );
	$ist = realpath( $ordner );
	if ( false === $tmp || false === $ist || ! str_starts_with( $ist, $tmp . DIRECTORY_SEPARATOR ) || ! str_contains( basename( $ist ), 'hbaes-rk-tests-' ) ) {
		return;
	}
	$eintraege = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $ist, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $eintraege as $eintrag ) {
		$eintrag->isDir() ? rmdir( $eintrag->getPathname() ) : unlink( $eintrag->getPathname() );
	}
	rmdir( $ist );
}

/**
 * Temporärer Ordner dieses Testlaufs (wird beim Aufräumen gelöscht), mit abschließendem Schrägstrich.
 *
 * @return string
 */
function rk_testordner(): string {
	if ( null === $GLOBALS['rk_sicherung']['ordner'] ) {
		$ordner = trailingslashit( get_temp_dir() ) . 'hbaes-rk-tests-' . wp_generate_password( 8, false, false );
		wp_mkdir_p( $ordner );
		$GLOBALS['rk_sicherung']['ordner'] = $ordner;
	}

	return trailingslashit( $GLOBALS['rk_sicherung']['ordner'] );
}

/**
 * Erzeugt die Testbelege (einmal je Lauf) und liefert den Ordner.
 *
 * - ticket.jpg, hotel.png (interlaced, transparent)
 * - programm.pdf: normales PDF mit zwei Seiten (wird eingebunden)
 * - compressed-xref.pdf: PDF 1.5 mit Querverweis-Stream (das freie FPDI kann es nicht lesen → Dateianhang)
 * - verschluesselt.pdf: PDF mit /Encrypt im Trailer (FPDI lehnt es ab → Dateianhang)
 *
 * @return string Ordner mit abschließendem Schrägstrich.
 */
function rk_testdateien(): string {
	$ordner = rk_testordner() . 'testdateien/';
	if ( is_file( $ordner . 'verschluesselt.pdf' ) ) {
		return $ordner;
	}
	wp_mkdir_p( $ordner );

	$bild = imagecreatetruecolor( 900, 1200 );
	imagefill( $bild, 0, 0, imagecolorallocate( $bild, 255, 255, 240 ) );
	imagestring( $bild, 5, 40, 40, 'RKTEST Bahnticket', imagecolorallocate( $bild, 0, 0, 0 ) );
	imagejpeg( $bild, $ordner . 'ticket.jpg', 85 );

	$bild = imagecreatetruecolor( 1600, 700 );
	imagesavealpha( $bild, true );
	imagefill( $bild, 0, 0, imagecolorallocatealpha( $bild, 0, 0, 255, 100 ) );
	imagestring( $bild, 5, 40, 40, 'RKTEST Hotelrechnung', imagecolorallocate( $bild, 0, 0, 0 ) );
	imageinterlace( $bild, true );
	imagepng( $bild, $ordner . 'hotel.png' );

	$pdf = new \Hbaes_Reisekosten_Vendor_FPDF();
	$pdf->SetFont( 'Helvetica', '', 14 );
	foreach ( array( 'Seite 1', 'Seite 2' ) as $text ) {
		$pdf->AddPage();
		$pdf->Cell( 0, 10, 'RKTEST Tagungsprogramm - ' . $text );
	}
	$pdf->Output( 'F', $ordner . 'programm.pdf' );

	file_put_contents( $ordner . 'compressed-xref.pdf', rk_pdf_mit_xref_stream() );
	file_put_contents( $ordner . 'verschluesselt.pdf', rk_pdf_verschluesselt() );

	return $ordner;
}

/**
 * Minimales PDF 1.5, dessen Querverweistabelle ein Stream ist (/Type /XRef statt „xref“).
 *
 * @return string
 */
function rk_pdf_mit_xref_stream(): string {
	$inhalt  = "BT /F1 18 Tf 50 750 Td (RKTEST Parkhaus PDF 1.5) Tj ET\n";
	$objekte = array(
		1 => '<< /Type /Catalog /Pages 2 0 R >>',
		2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
		4 => '<< /Length ' . strlen( $inhalt ) . " >>\nstream\n" . $inhalt . 'endstream',
		5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
	);
	$pdf     = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
	$offsets = array();
	foreach ( $objekte as $nr => $obj ) {
		$offsets[ $nr ] = strlen( $pdf );
		$pdf           .= "$nr 0 obj\n$obj\nendobj\n";
	}
	// Querverweis-Stream (Objekt 6): Einträge mit Breiten 1/4/2 Byte, unkomprimiert.
	$xref_nr             = 6;
	$offsets[ $xref_nr ] = strlen( $pdf );
	$daten               = pack( 'CNn', 0, 0, 65535 );
	for ( $nr = 1; $nr <= $xref_nr; $nr++ ) {
		$daten .= pack( 'CNn', 1, $offsets[ $nr ], 0 );
	}
	$pdf .= "$xref_nr 0 obj\n<< /Type /XRef /Size " . ( $xref_nr + 1 ) . ' /W [1 4 2] /Root 1 0 R /Length ' . strlen( $daten ) . " >>\nstream\n" . $daten . "\nendstream\nendobj\n";
	$pdf .= "startxref\n" . $offsets[ $xref_nr ] . "\n%%EOF\n";

	return $pdf;
}

/**
 * Minimales PDF mit Verschlüsselungs-Wörterbuch im Trailer (Standard-Handler, RC4 40 Bit).
 *
 * @return string
 */
function rk_pdf_verschluesselt(): string {
	$objekte = array(
		1 => '<< /Type /Catalog /Pages 2 0 R >>',
		2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
		4 => '<< /Filter /Standard /V 1 /R 2 /O <' . str_repeat( 'AB', 32 ) . '> /U <' . str_repeat( 'CD', 32 ) . '> /P -44 >>',
	);
	$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
	$offsets = array();
	foreach ( $objekte as $nr => $obj ) {
		$offsets[ $nr ] = strlen( $pdf );
		$pdf           .= "$nr 0 obj\n$obj\nendobj\n";
	}
	$xref = strlen( $pdf );
	$pdf .= 'xref' . "\n0 " . ( count( $objekte ) + 1 ) . "\n0000000000 65535 f \n";
	foreach ( $offsets as $offset ) {
		$pdf .= sprintf( "%010d 00000 n \n", $offset );
	}
	$pdf .= 'trailer' . "\n<< /Size " . ( count( $objekte ) + 1 ) . ' /Root 1 0 R /Encrypt 4 0 R /ID [<' . str_repeat( '01', 16 ) . '> <' . str_repeat( '01', 16 ) . "> ] >>\nstartxref\n$xref\n%%EOF\n";

	return $pdf;
}
