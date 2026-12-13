<?php
/**
 * PDF-Dokument auf Basis von FPDF/FPDI: Kopf- und Fußzeile, Wasserzeichen, Tabellen.
 *
 * FPDF/FPDI kommen präfixiert aus vendor-prefixed/ und werden erst beim Erzeugen eines PDFs geladen (Autoloader).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Pdf;

use Hbaes\Reisekosten\Vendor\setasign\Fpdi\Fpdi;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seitenlayout der Reisekostenabrechnung.
 *
 * Alle Texte werden als UTF-8 übergeben und hier für die Standardschriften nach Windows-1252 umgewandelt.
 * Methodennamen von FPDF (Header, Footer, Cell …) sind vorgegeben, eigene Methoden sind deutsch benannt.
 */
class PdfDokument extends Fpdi {

	/**
	 * Linker Text der Kopfzeile (z. B. Name der Website).
	 *
	 * @var string
	 */
	public string $kopf_links = '';

	/**
	 * Rechter Text der Kopfzeile.
	 *
	 * @var string
	 */
	public string $kopf_rechts = '';

	/**
	 * Linker Text der Fußzeile.
	 *
	 * @var string
	 */
	public string $fuss_links = '';

	/**
	 * Wasserzeichen (leer = keins).
	 *
	 * @var string
	 */
	public string $wasserzeichen = '';

	/**
	 * Nächste Seite ohne Kopf-/Fußzeile und Wasserzeichen (für übernommene PDF-Belegseiten).
	 *
	 * Wird beim nächsten AddPage() verbraucht. Ein einfacher Schalter reicht nicht, weil FPDF die
	 * Fußzeile einer Seite erst beim AddPage() der folgenden Seite zeichnet.
	 *
	 * @var bool
	 */
	public bool $naechste_ohne_rahmen = false;

	/**
	 * Seitennummern ohne Kopf-/Fußzeile.
	 *
	 * @var array<int, true>
	 */
	private array $seiten_ohne_rahmen = array();

	/**
	 * Dateianhänge (eingebettete Originaldateien).
	 *
	 * @var array<int, array{pfad: string, name: string, beschreibung: string, mime: string}>
	 */
	private array $anhaenge = array();

	/**
	 * Objektnummer des Namensbaums der Anhänge (0 = keine Anhänge).
	 *
	 * @var int
	 */
	private int $anhaenge_objekt = 0;

	/**
	 * Bettet eine Datei als Dateianhang ein (in Acrobat, Firefox u. a. über die Büroklammer/Anhänge-Leiste erreichbar).
	 *
	 * @param string $pfad         Absoluter Pfad.
	 * @param string $name         Dateiname im PDF (UTF-8).
	 * @param string $beschreibung Beschreibung (UTF-8).
	 * @param string $mime         MIME-Typ.
	 */
	public function anhang_hinzufuegen( string $pfad, string $name, string $beschreibung, string $mime ): void {
		$this->anhaenge[] = array(
			'pfad'         => $pfad,
			'name'         => $name,
			'beschreibung' => $beschreibung,
			'mime'         => preg_match( '#^[a-z]+/[a-z0-9.+-]+$#', $mime ) ? $mime : 'application/octet-stream',
		);
	}

	/**
	 * Schreibt nach den Ressourcen die eingebetteten Dateien und ihren Namensbaum.
	 */
	protected function _putresources() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, PSR2.Methods.MethodDeclaration.Underscore -- Von FPDF vorgegeben.
		parent::_putresources();

		if ( empty( $this->anhaenge ) ) {
			return;
		}

		$eintraege = array();
		foreach ( $this->anhaenge as $i => $anhang ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Belegdatei.
			$daten       = (string) file_get_contents( $anhang['pfad'] );
			$komprimiert = (string) gzcompress( $daten );

			// Datenstrom der Datei.
			$this->_newobj();
			$datei = $this->n;
			$this->_put( sprintf( '<</Type /EmbeddedFile /Subtype /%s /Filter /FlateDecode /Length %d /Params <</Size %d>>>>', str_replace( '/', '#2F', $anhang['mime'] ), strlen( $komprimiert ), strlen( $daten ) ) );
			$this->_putstream( $komprimiert );
			$this->_put( 'endobj' );

			// Dateibeschreibung (/F als ASCII für alte Reader, /UF mit Umlauten).
			$this->_newobj();
			$this->_put(
				sprintf(
					'<</Type /Filespec /F %s /UF %s /Desc %s /EF <</F %d 0 R>>>>',
					$this->_textstring( remove_accents( $anhang['name'] ) ),
					$this->_textstring( $anhang['name'] ),
					$this->_textstring( $anhang['beschreibung'] ),
					$datei
				)
			);
			$this->_put( 'endobj' );

			// Schlüssel müssen sortiert sein: fortlaufende Nummer voranstellen.
			$eintraege[] = sprintf( '%s %d 0 R', $this->_textstring( sprintf( '%03d %s', $i + 1, remove_accents( $anhang['name'] ) ) ), $this->n );
		}

		$this->_newobj();
		$this->anhaenge_objekt = $this->n;
		$this->_put( '<</Names [' . implode( ' ', $eintraege ) . ']>>' );
		$this->_put( 'endobj' );
	}

	/**
	 * Ergänzt den Katalog um den Verweis auf die Anhänge.
	 */
	protected function _putcatalog() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, PSR2.Methods.MethodDeclaration.Underscore -- Von FPDF vorgegeben.
		parent::_putcatalog();

		if ( $this->anhaenge_objekt > 0 ) {
			$this->_put( sprintf( '/Names <</EmbeddedFiles %d 0 R>>', $this->anhaenge_objekt ) );
		}
	}

	/**
	 * Wandelt UTF-8 in Windows-1252 für die Standardschriften um.
	 *
	 * @param string $text UTF-8-Text.
	 * @return string
	 */
	public static function kodieren( string $text ): string {
		// Zeichen, die es in Windows-1252 nicht gibt, vorher ersetzen.
		$text = strtr(
			$text,
			array(
				"\u{2212}" => '-', // Minuszeichen.
				"\u{00A0}" => ' ',
				"\u{202F}" => ' ',
				"\u{2009}" => ' ',
				"\u{2192}" => '->',
			)
		);

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- iconv meldet nicht darstellbare Zeichen als Notice.
		$ergebnis = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $text ) : false;
		if ( false === $ergebnis ) {
			$ergebnis = mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
		}

		return (string) $ergebnis;
	}

	/**
	 * Kopfzeile (von FPDF bei jeder neuen Seite aufgerufen).
	 */
	public function Header() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Von FPDF vorgegeben.
		if ( $this->naechste_ohne_rahmen ) {
			$this->seiten_ohne_rahmen[ $this->PageNo() ] = true;
			$this->naechste_ohne_rahmen                  = false;
			return;
		}

		if ( '' !== $this->wasserzeichen ) {
			$this->wasserzeichen_ausgeben();
		}

		$this->SetFont( 'Helvetica', '', 8 );
		$this->SetTextColor( 110, 110, 110 );
		$this->SetXY( $this->lMargin, 10 );
		$breite = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
		$this->Cell( $breite / 2, 5, self::kodieren( $this->kopf_links ) );
		$this->Cell( $breite / 2, 5, self::kodieren( $this->kopf_rechts ), 0, 0, 'R' );
		$this->SetDrawColor( 200, 200, 200 );
		$this->Line( $this->lMargin, 15.5, $this->GetPageWidth() - $this->rMargin, 15.5 );
		$this->SetTextColor( 0, 0, 0 );
		$this->SetXY( $this->lMargin, 20 );
	}

	/**
	 * Fußzeile mit Seitenzahl.
	 */
	public function Footer() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Von FPDF vorgegeben.
		if ( isset( $this->seiten_ohne_rahmen[ $this->PageNo() ] ) ) {
			return;
		}

		$this->SetY( -14 );
		$this->SetFont( 'Helvetica', '', 8 );
		$this->SetTextColor( 110, 110, 110 );
		$breite = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
		$this->Cell( $breite * 0.75, 5, self::kodieren( $this->fuss_links ) );
		$this->Cell( $breite * 0.25, 5, self::kodieren( sprintf( 'Seite %d von {nb}', $this->PageNo() ) ), 0, 0, 'R' );
		$this->SetTextColor( 0, 0, 0 );
	}

	/**
	 * Großes, schräges Wasserzeichen in hellem Grau hinter dem Inhalt.
	 */
	private function wasserzeichen_ausgeben(): void {
		$this->SetFont( 'Helvetica', 'B', 80 );
		$this->SetTextColor( 235, 235, 235 );

		$text    = self::kodieren( $this->wasserzeichen );
		$breite  = $this->GetStringWidth( $text );
		$mitte_x = $this->GetPageWidth() / 2;
		$mitte_y = $this->GetPageHeight() / 2;

		// Um 45° um die Seitenmitte drehen (PDF-Koordinaten: Ursprung unten links, Einheit pt).
		$winkel = deg2rad( 45 );
		$cos    = cos( $winkel );
		$sin    = sin( $winkel );
		$cx     = $mitte_x * $this->k;
		$cy     = ( $this->h - $mitte_y ) * $this->k;
		$this->_out( sprintf( 'q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $cos, $sin, -$sin, $cos, $cx, $cy, -$cx, -$cy ) );
		$this->Text( $mitte_x - $breite / 2, $mitte_y + 10, $text );
		$this->_out( 'Q' );

		$this->SetTextColor( 0, 0, 0 );
	}

	/**
	 * Abschnittsüberschrift; beginnt eine neue Seite, wenn nicht mehr genug Platz ist.
	 *
	 * @param string $text Überschrift.
	 */
	public function ueberschrift( string $text ): void {
		$this->platz_sichern( 22 );
		$this->Ln( 3 );
		$this->SetFont( 'Helvetica', 'B', 12 );
		$this->Cell( 0, 7, self::kodieren( $text ), 0, 1 );
		$this->SetFont( 'Helvetica', '', 9 );
	}

	/**
	 * Zweispaltige Liste Bezeichnung: Wert (Wert darf mehrzeilig sein).
	 *
	 * @param array<int, array{0: string, 1: string}> $zeilen Paare aus Bezeichnung und Wert.
	 * @param float                                   $links  Breite der Bezeichnungsspalte.
	 */
	public function felder( array $zeilen, float $links = 38 ): void {
		$breite = $this->GetPageWidth() - $this->lMargin - $this->rMargin - $links;

		foreach ( $zeilen as $zeile ) {
			$this->SetFont( 'Helvetica', '', 9 );
			$hoehe = 5 * $this->zeilen_anzahl( $breite, self::kodieren( $zeile[1] ) );
			$this->platz_sichern( $hoehe );

			$this->SetTextColor( 90, 90, 90 );
			$this->Cell( $links, 5, self::kodieren( $zeile[0] ) );
			$this->SetTextColor( 0, 0, 0 );
			$this->MultiCell( $breite, 5, self::kodieren( $zeile[1] ) );
		}
	}

	/**
	 * Tabelle mit Kopfzeile, umbrechenden Zellen und optionaler Fußzeile.
	 *
	 * Spalten: titel, breite (mm), ausrichtung (L|C|R). Die Kopfzeile wird nach einem Seitenumbruch wiederholt.
	 *
	 * Die Fußzeile ist array( Beschriftung, Spaltenindex, Wert ): Die Beschriftung reicht über alle Spalten vor dem Index,
	 * der Wert steht in der Spalte mit dem Index.
	 *
	 * @param array<int, array{titel: string, breite: float, ausrichtung?: string}> $spalten Spalten.
	 * @param array<int, array<int, string>>                                        $zeilen  Zellwerte je Zeile.
	 * @param array{0: string, 1: int, 2: string}|null                              $fuss    Fußzeile (fett) oder null.
	 * @param string                                                                $leer    Text, wenn es keine Zeilen gibt.
	 */
	public function tabelle( array $spalten, array $zeilen, ?array $fuss = null, string $leer = '' ): void {
		$this->platz_sichern( 18 );
		$this->tabellenkopf( $spalten );

		if ( empty( $zeilen ) && '' !== $leer ) {
			$gesamt = array_sum( array_column( $spalten, 'breite' ) );
			$this->SetFont( 'Helvetica', 'I', 9 );
			$this->SetTextColor( 110, 110, 110 );
			$this->Cell( $gesamt, 6, self::kodieren( $leer ), 'B', 1 );
			$this->SetTextColor( 0, 0, 0 );
		}

		$this->SetFont( 'Helvetica', '', 9 );
		foreach ( $zeilen as $zeile ) {
			if ( $this->zeile( $spalten, $zeile, false ) ) {
				$this->tabellenkopf( $spalten );
				$this->zeile( $spalten, $zeile, false );
			}
		}

		if ( null !== $fuss ) {
			// Spalten vor dem Wert zu einer zusammenfassen.
			$index        = max( 1, min( (int) $fuss[1], count( $spalten ) - 1 ) );
			$fuss_spalten = array_merge(
				array(
					array(
						'titel'  => '',
						'breite' => array_sum( array_column( array_slice( $spalten, 0, $index ), 'breite' ) ),
					),
				),
				array_slice( $spalten, $index )
			);
			$fuss_werte   = array( (string) $fuss[0], (string) $fuss[2] );

			$this->SetFont( 'Helvetica', 'B', 9 );
			if ( $this->zeile( $fuss_spalten, $fuss_werte, true ) ) {
				$this->tabellenkopf( $spalten );
				$this->SetFont( 'Helvetica', 'B', 9 );
				$this->zeile( $fuss_spalten, $fuss_werte, true );
			}
			$this->SetFont( 'Helvetica', '', 9 );
		}

		$this->Ln( 2 );
	}

	/**
	 * Kopfzeile einer Tabelle.
	 *
	 * @param array<int, array{titel: string, breite: float, ausrichtung?: string}> $spalten Spalten.
	 */
	private function tabellenkopf( array $spalten ): void {
		$this->SetFont( 'Helvetica', 'B', 8.5 );
		$this->SetFillColor( 238, 238, 238 );
		$this->SetDrawColor( 190, 190, 190 );
		foreach ( $spalten as $spalte ) {
			$this->Cell( $spalte['breite'], 6, self::kodieren( $spalte['titel'] ), 'TB', 0, $spalte['ausrichtung'] ?? 'L', true );
		}
		$this->Ln();
		$this->SetFont( 'Helvetica', '', 9 );
	}

	/**
	 * Eine Tabellenzeile. Liefert true (ohne zu zeichnen), wenn sie nicht mehr auf die Seite passt –
	 * dann hat die Methode bereits eine neue Seite begonnen.
	 *
	 * @param array<int, array{titel: string, breite: float, ausrichtung?: string}> $spalten Spalten.
	 * @param array<int, string>                                                    $werte   Zellwerte.
	 * @param bool                                                                  $fuss    Fußzeile (Linie oben).
	 * @return bool
	 */
	private function zeile( array $spalten, array $werte, bool $fuss ): bool {
		$texte  = array();
		$zeilen = 1;
		foreach ( $spalten as $i => $spalte ) {
			$texte[ $i ] = self::kodieren( (string) ( $werte[ $i ] ?? '' ) );
			$zeilen      = max( $zeilen, $this->zeilen_anzahl( $spalte['breite'], $texte[ $i ] ) );
		}
		$hoehe = 5 * $zeilen + 1;

		if ( $this->GetY() + $hoehe > $this->PageBreakTrigger ) {
			$this->AddPage( $this->CurOrientation );
			return true;
		}

		$x = $this->GetX();
		$y = $this->GetY();
		foreach ( $spalten as $i => $spalte ) {
			$this->SetXY( $x, $y + 0.5 );
			$this->MultiCell( $spalte['breite'], 5, $texte[ $i ], 0, $spalte['ausrichtung'] ?? 'L' );
			$x += $spalte['breite'];
		}

		$this->SetDrawColor( 190, 190, 190 );
		if ( $fuss ) {
			$this->Line( $this->lMargin, $y, $x, $y );
		}
		$this->Line( $this->lMargin, $y + $hoehe, $x, $y + $hoehe );
		$this->SetXY( $this->lMargin, $y + $hoehe );

		return false;
	}

	/**
	 * Beginnt eine neue Seite, wenn weniger als $hoehe mm Platz bleibt.
	 *
	 * @param float $hoehe Benötigte Höhe in mm.
	 */
	public function platz_sichern( float $hoehe ): void {
		if ( $this->GetY() + $hoehe > $this->PageBreakTrigger ) {
			$this->AddPage( $this->CurOrientation );
		}
	}

	/**
	 * Unterer Rand des beschreibbaren Bereichs (mm).
	 *
	 * @return float
	 */
	public function unterkante(): float {
		return (float) $this->PageBreakTrigger;
	}

	/**
	 * Anzahl Zeilen, die MultiCell für den Text in dieser Breite braucht (bereits umgewandelter Text).
	 *
	 * @param float  $breite Zellbreite in mm.
	 * @param string $text   Text in Windows-1252.
	 * @return int
	 */
	public function zeilen_anzahl( float $breite, string $text ): int {
		$cw   = $this->CurrentFont['cw'];
		$wmax = ( $breite - 2 * $this->cMargin ) * 1000 / $this->FontSize;
		$s    = rtrim( str_replace( "\r", '', $text ), "\n" );
		$nb   = strlen( $s );

		$sep = -1;
		$i   = 0;
		$j   = 0;
		$l   = 0;
		$nl  = 1;
		while ( $i < $nb ) {
			$c = $s[ $i ];
			if ( "\n" === $c ) {
				++$i;
				$sep = -1;
				$j   = $i;
				$l   = 0;
				++$nl;
				continue;
			}
			if ( ' ' === $c ) {
				$sep = $i;
			}
			$l += $cw[ $c ] ?? 500;
			if ( $l > $wmax ) {
				if ( -1 === $sep ) {
					if ( $i === $j ) {
						++$i;
					}
				} else {
					$i = $sep + 1;
				}
				$sep = -1;
				$j   = $i;
				$l   = 0;
				++$nl;
			} else {
				++$i;
			}
		}

		return $nl;
	}
}
