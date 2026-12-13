<?php
/**
 * Präfixiert FPDF und FPDI in den eigenen Namensraum (Ersatz für Strauss, das unter Windows scheitert).
 *
 * Läuft automatisch vor jedem Erzeugen des Autoloaders (`pre-autoload-dump` in composer.json), also bei install/update/dump-autoload.
 * Kopiert die benötigten Dateien aus vendor/setasign/ nach vendor-prefixed/ und benennt um:
 *
 * - Klasse `FPDF`                 → `Hbaes_Reisekosten_Vendor_FPDF`
 * - Konstante `FPDF_FONTPATH`     → `HBAES_REISEKOSTEN_VENDOR_FPDF_FONTPATH`
 * - Namensraum `setasign\…`       → `Hbaes\Reisekosten\Vendor\setasign\…`
 *
 * So kollidiert das Plugin nicht mit anderen Plugins, die eine andere FPDF/FPDI-Version laden.
 * Die TCPDF-/tFPDF-Varianten von FPDI werden nicht gebraucht und deshalb nicht kopiert.
 * Ohne vendor/setasign/ (z. B. bei `composer install --no-dev`) bleibt vendor-prefixed/ unverändert.
 *
 * @package HbaesReisekosten
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

const KLASSE_FPDF  = 'Hbaes_Reisekosten_Vendor_FPDF';
const NAMENSRAUM   = 'Hbaes\\Reisekosten\\Vendor\\';
const KONSTANTE    = 'HBAES_REISEKOSTEN_VENDOR_FPDF_FONTPATH';
const AUSGELASSEN  = array( 'src/Tcpdf/', 'src/Tfpdf/', 'src/TcpdfFpdi.php', 'src/autoload.php' );

$basis  = dirname( __DIR__ );
$quelle = $basis . '/vendor/setasign';
$ziel   = $basis . '/vendor-prefixed/setasign';

if ( ! is_dir( $quelle . '/fpdf' ) || ! is_dir( $quelle . '/fpdi' ) ) {
	fwrite( STDOUT, "vendor-praefixieren: vendor/setasign fehlt (install --no-dev?), vendor-prefixed/ bleibt unverändert.\n" );
	exit( 0 );
}

/**
 * Löscht ein Verzeichnis rekursiv.
 *
 * @param string $pfad Verzeichnis.
 */
function verzeichnis_loeschen( string $pfad ): void {
	if ( ! is_dir( $pfad ) ) {
		return;
	}
	$eintraege = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $pfad, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $eintraege as $eintrag ) {
		$eintrag->isDir() ? rmdir( $eintrag->getPathname() ) : unlink( $eintrag->getPathname() );
	}
	rmdir( $pfad );
}

/**
 * Liefert alle Dateien unterhalb eines Verzeichnisses als relative Pfade (mit /).
 *
 * @param string $pfad Verzeichnis.
 * @return string[]
 */
function dateien( string $pfad ): array {
	$liste = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $pfad, FilesystemIterator::SKIP_DOTS ) ) as $datei ) {
		$liste[] = str_replace( '\\', '/', substr( $datei->getPathname(), strlen( $pfad ) + 1 ) );
	}
	sort( $liste );
	return $liste;
}

/**
 * Schreibt eine Datei mit LF-Zeilenenden (wie .gitattributes es verlangt).
 *
 * @param string $datei  Zielpfad.
 * @param string $inhalt Inhalt.
 */
function schreiben( string $datei, string $inhalt ): void {
	if ( ! is_dir( dirname( $datei ) ) ) {
		mkdir( dirname( $datei ), 0777, true );
	}
	file_put_contents( $datei, str_replace( "\r\n", "\n", $inhalt ) );
}

/**
 * Ersetzt genau einmal bzw. mindestens einmal und bricht sonst ab (schützt vor stillen Fehlern bei neuen Versionen).
 *
 * @param string $muster  Regulärer Ausdruck.
 * @param string $ersatz  Ersatz.
 * @param string $inhalt  Text.
 * @param string $wo      Dateiname für die Fehlermeldung.
 * @return string
 */
function ersetzen( string $muster, string $ersatz, string $inhalt, string $wo ): string {
	$neu = preg_replace( $muster, $ersatz, $inhalt, -1, $anzahl );
	if ( null === $neu || 0 === $anzahl ) {
		fwrite( STDERR, "vendor-praefixieren: Muster $muster in $wo nicht gefunden.\n" );
		exit( 1 );
	}
	return $neu;
}

verzeichnis_loeschen( dirname( $ziel ) );

// FPDF: Klasse und Konstante umbenennen, Schriften und Lizenz mitnehmen.
$fpdf = (string) file_get_contents( $quelle . '/fpdf/fpdf.php' );
$fpdf = ersetzen( '/^class FPDF\b/m', 'class ' . KLASSE_FPDF, $fpdf, 'fpdf.php' );
$fpdf = ersetzen( '/\bFPDF_FONTPATH\b/', KONSTANTE, $fpdf, 'fpdf.php' );
schreiben( $ziel . '/fpdf/fpdf.php', $fpdf );
schreiben( $ziel . '/fpdf/license.txt', (string) file_get_contents( $quelle . '/fpdf/license.txt' ) );
foreach ( dateien( $quelle . '/fpdf/font' ) as $datei ) {
	schreiben( $ziel . '/fpdf/font/' . $datei, (string) file_get_contents( $quelle . '/fpdf/font/' . $datei ) );
}

// FPDI: Namensraum setasign\ präfixieren und die Elternklasse \FPDF umbiegen.
schreiben( $ziel . '/fpdi/LICENSE.txt', (string) file_get_contents( $quelle . '/fpdi/LICENSE.txt' ) );
$anzahl = 0;
foreach ( dateien( $quelle . '/fpdi' ) as $datei ) {
	if ( ! str_starts_with( $datei, 'src/' ) || ! str_ends_with( $datei, '.php' ) ) {
		continue;
	}
	foreach ( AUSGELASSEN as $weg ) {
		if ( str_starts_with( $datei, $weg ) ) {
			continue 2;
		}
	}
	$inhalt = (string) file_get_contents( $quelle . '/fpdi/' . $datei );
	$inhalt = ersetzen( '/(?<![\w\\\\])(\\\\?)setasign\\\\/', '$1' . str_replace( '\\', '\\\\', NAMENSRAUM ) . 'setasign\\\\', $inhalt, $datei );
	$inhalt = preg_replace( '/\\\\FPDF\b(?!_)/', '\\\\' . KLASSE_FPDF, $inhalt );
	schreiben( $ziel . '/fpdi/' . $datei, $inhalt );
	++$anzahl;
}

// Kontrolle: Es darf kein unpräfixierter Verweis übrig sein.
foreach ( dateien( dirname( $ziel ) ) as $datei ) {
	if ( ! str_ends_with( $datei, '.php' ) || str_contains( $datei, '/font/' ) ) {
		continue;
	}
	$inhalt = (string) file_get_contents( dirname( $ziel ) . '/' . $datei );
	if ( preg_match( '/^\s*(namespace|use)\s+setasign\\\\|\bextends\s+\\\\FPDF\b|^class FPDF\b/m', $inhalt ) ) {
		fwrite( STDERR, "vendor-praefixieren: unpräfixierter Verweis in $datei.\n" );
		exit( 1 );
	}
}

// Versionen für die README festhalten.
$versionen = array();
$installed = json_decode( (string) file_get_contents( $basis . '/vendor/composer/installed.json' ), true );
foreach ( $installed['packages'] ?? $installed as $paket ) {
	if ( in_array( $paket['name'] ?? '', array( 'setasign/fpdf', 'setasign/fpdi' ), true ) ) {
		$versionen[] = '- ' . $paket['name'] . ' ' . $paket['version'];
	}
}
schreiben(
	dirname( $ziel ) . '/README.md',
	"# vendor-prefixed\n\nAutomatisch erzeugt von `tools/vendor-praefixieren.php`, **nicht von Hand ändern**.\n\n" . implode( "\n", $versionen ) . "\n\n" .
	"FPDF heißt hier `" . KLASSE_FPDF . "`, FPDI liegt im Namensraum `" . NAMENSRAUM . "setasign\\Fpdi`.\n"
);

fwrite( STDOUT, "vendor-praefixieren: FPDF und $anzahl FPDI-Dateien nach vendor-prefixed/ geschrieben.\n" );
