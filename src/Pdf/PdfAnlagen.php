<?php
/**
 * Hängt Belege an das PDF an: Bilder, übernehmbare PDFs oder als Dateianhang mit Hinweisseite.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Pdf;

use Hbaes\Reisekosten\Belege\BelegService;
use RuntimeException;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hängt Belege an das PDF an: Bilder, übernehmbare PDFs oder als Dateianhang mit Hinweisseite.
 */
final class PdfAnlagen {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param BelegService $beleg_service Ablage und Löschen von Belegen.
	 */
	public function __construct(
		private readonly BelegService $beleg_service,
	) {}

	/**
	 * Hängt einen Beleg an. Liefert null bei Erfolg, sonst den Fehlergrund (dann steht eine Hinweisseite im PDF).
	 *
	 * @param PdfDokument $pdf    Dokument.
	 * @param object      $beleg  Beleg.
	 * @param string      $nummer Belegnummer (B1 …).
	 * @return string|null
	 */
	public function anlage( PdfDokument $pdf, object $beleg, string $nummer ): ?string {
		$titel = sprintf( 'Anlage %s: %s', $nummer, $beleg->dateiname_original );
		if ( '' !== (string) $beleg->beschreibung ) {
			$titel .= ' – ' . $beleg->beschreibung;
		}

		$pfad = $this->beleg_service->pfad( $beleg );
		if ( null === $pfad ) {
			$this->hinweisseite( $pdf, $titel, 'Die Belegdatei ist nicht vorhanden.' );
			return 'Datei fehlt';
		}

		try {
			if ( 'application/pdf' === $beleg->mime_typ ) {
				$this->pdf_anhaengen( $pdf, $pfad, $titel );
			} else {
				$this->bild_anhaengen( $pdf, $pfad, (string) $beleg->mime_typ, $titel );
			}
		} catch ( \Throwable $fehler ) {
			// Z. B. PDF mit komprimierter Querverweistabelle (kann das freie FPDI nicht) oder verschlüsselt:
			// Originaldatei als Dateianhang einbetten, damit nichts verloren geht.
			$pdf->naechste_ohne_rahmen = false;
			$anhang                    = $this->anhang_name( $beleg, $nummer );
			$pdf->anhang_hinzufuegen( $pfad, $anhang, $titel, (string) $beleg->mime_typ );
			$this->hinweisseite(
				$pdf,
				$titel,
				sprintf(
					"Dieser Beleg kann nicht als Seite dargestellt werden. Die Originaldatei ist als Dateianhang „%s“ in diesem PDF enthalten.\nÖffnen über die Büroklammer bzw. die Anhänge-Leiste des PDF-Readers (z. B. Adobe Acrobat Reader, Firefox). Alternativ kann der Beleg in der Reisekostenabrechnung einzeln heruntergeladen werden.",
					$anhang
				)
			);
			return $fehler->getMessage();
		}

		return null;
	}

	/**
	 * Dateiname eines Belegs als Anhang, mit Belegnummer davor (z. B. „B3-Rechnung.pdf“).
	 *
	 * @param object $beleg  Beleg.
	 * @param string $nummer Belegnummer.
	 * @return string
	 */
	private function anhang_name( object $beleg, string $nummer ): string {
		$name = str_replace( array( '/', '\\', '"', "\r", "\n" ), '', (string) $beleg->dateiname_original );

		return $nummer . '-' . ( '' !== $name ? $name : 'beleg' );
	}

	/**
	 * Bild (JPG/PNG) auf eine eigene Seite, eingepasst unter der Überschrift.
	 *
	 * @param PdfDokument $pdf   Dokument.
	 * @param string      $pfad  Absoluter Pfad.
	 * @param string      $mime  MIME-Typ.
	 * @param string      $titel Überschrift.
	 * @throws RuntimeException Wenn die Bildgröße nicht lesbar ist oder ein PNG nicht umgewandelt werden kann.
	 */
	private function bild_anhaengen( PdfDokument $pdf, string $pfad, string $mime, string $titel ): void {
		$groesse = getimagesize( $pfad );
		if ( false === $groesse || $groesse[0] <= 0 || $groesse[1] <= 0 ) {
			throw new RuntimeException( 'Bildgröße nicht lesbar' );
		}

		// FPDF kann keine Interlaced- und 16-Bit-PNGs: vorher über GD in ein einfaches PNG umwandeln.
		$temp = null;
		if ( 'image/png' === $mime && $this->png_braucht_umwandlung( $pfad ) ) {
			$temp = $this->png_umwandeln( $pfad );
			$pfad = $temp;
		}

		try {
			$this->bild_seite( $pdf, $pfad, $mime, $titel, $groesse );
		} finally {
			if ( null !== $temp ) {
				wp_delete_file( $temp );
			}
		}
	}

	/**
	 * Seite mit eingepasstem Bild.
	 *
	 * @param PdfDokument              $pdf     Dokument.
	 * @param string                   $pfad    Absoluter Pfad.
	 * @param string                   $mime    MIME-Typ.
	 * @param string                   $titel   Überschrift.
	 * @param array<int|string, mixed> $groesse Ergebnis von getimagesize().
	 */
	private function bild_seite( PdfDokument $pdf, string $pfad, string $mime, string $titel, array $groesse ): void {
		// Querformat für breite Bilder.
		$quer = $groesse[0] > $groesse[1] * 1.15;
		$pdf->AddPage( $quer ? 'L' : 'P' );
		$this->anlagen_titel( $pdf, $titel );

		$max_b  = $pdf->GetPageWidth() - 30;
		$max_h  = $pdf->unterkante() - $pdf->GetY() - 2;
		$faktor = min( $max_b / $groesse[0], $max_h / $groesse[1] );

		// Kleine Bilder nicht über ihre natürliche Größe (96 dpi) hinaus aufblasen.
		$faktor = min( $faktor, 25.4 / 96 * 2 );

		$breite = $groesse[0] * $faktor;
		$hoehe  = $groesse[1] * $faktor;
		$x      = ( $pdf->GetPageWidth() - $breite ) / 2;

		$pdf->Image( $pfad, $x, $pdf->GetY() + 1, $breite, $hoehe, 'image/png' === $mime ? 'PNG' : 'JPG' );
	}

	/**
	 * Prüft im PNG-Kopf (IHDR) auf 16 Bit Farbtiefe oder Interlacing.
	 *
	 * @param string $pfad Absoluter Pfad.
	 * @return bool
	 */
	private function png_braucht_umwandlung( string $pfad ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei, nur die ersten Bytes.
		$kopf = file_get_contents( $pfad, false, null, 0, 29 );
		if ( false === $kopf || strlen( $kopf ) < 29 ) {
			return false;
		}

		return ord( $kopf[24] ) > 8 || 0 !== ord( $kopf[28] );
	}

	/**
	 * Schreibt ein PNG über GD neu (8 Bit, ohne Interlacing) in eine temporäre Datei.
	 *
	 * @param string $pfad Absoluter Pfad.
	 * @return string Pfad der temporären Datei.
	 * @throws RuntimeException Ohne GD oder wenn das PNG nicht lesbar bzw. nicht umwandelbar ist.
	 */
	private function png_umwandeln( string $pfad ): string {
		if ( ! function_exists( 'imagecreatefrompng' ) ) {
			throw new RuntimeException( 'PNG-Format wird ohne GD nicht unterstützt' );
		}

		$bild = imagecreatefrompng( $pfad );
		if ( false === $bild ) {
			throw new RuntimeException( 'PNG nicht lesbar' );
		}
		imageinterlace( $bild, false );
		imagesavealpha( $bild, true );

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$temp = wp_tempnam( 'hbaes-rk-beleg.png' );
		$ok   = imagepng( $bild, $temp ); // GdImage wird automatisch freigegeben (imagedestroy ist ab PHP 8.5 veraltet).

		if ( ! $ok ) {
			wp_delete_file( $temp );
			throw new RuntimeException( 'PNG konnte nicht umgewandelt werden' );
		}

		return $temp;
	}

	/**
	 * Alle Seiten eines PDF-Belegs übernehmen, jeweils in Originalgröße mit kleinem Stempel.
	 *
	 * @param PdfDokument $pdf   Dokument.
	 * @param string      $pfad  Absoluter Pfad.
	 * @param string      $titel Überschrift.
	 */
	private function pdf_anhaengen( PdfDokument $pdf, string $pfad, string $titel ): void {
		// Erst vollständig einlesen, damit bei einem defekten Beleg keine halbe Anlage entsteht.
		$anzahl = $pdf->setSourceFile( $pfad );
		$seiten = array();
		for ( $nr = 1; $nr <= $anzahl; $nr++ ) {
			$seiten[ $nr ] = $pdf->importPage( $nr );
		}

		foreach ( $seiten as $nr => $vorlage ) {
			$format                    = $pdf->getTemplateSize( $vorlage );
			$pdf->naechste_ohne_rahmen = true;
			$pdf->AddPage( $format['orientation'], array( $format['width'], $format['height'] ) );
			$pdf->useTemplate( $vorlage, 0, 0, $format['width'], $format['height'] );

			// Stempel oben links, damit die Seite der Abrechnung zugeordnet werden kann.
			$stempel = $titel . ( $anzahl > 1 ? sprintf( ' (Seite %d/%d)', $nr, $anzahl ) : '' );
			$pdf->SetFont( 'Helvetica', '', 7 );
			$text   = PdfDokument::kodieren( $stempel );
			$breite = min( $pdf->GetStringWidth( $text ) + 4, $format['width'] - 10 );
			$pdf->SetFillColor( 255, 255, 255 );
			$pdf->SetDrawColor( 150, 150, 150 );
			$pdf->SetXY( 5, 4 );
			$pdf->Cell( $breite, 5, $text, 1, 0, 'L', true );
		}
	}

	/**
	 * Überschrift einer Anlagenseite.
	 *
	 * @param PdfDokument $pdf   Dokument.
	 * @param string      $titel Text.
	 */
	private function anlagen_titel( PdfDokument $pdf, string $titel ): void {
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		$pdf->MultiCell( 0, 6, PdfDokument::kodieren( $titel ) );
		$pdf->Ln( 2 );
	}

	/**
	 * Hinweisseite statt eines Belegs, der nicht eingebettet werden konnte.
	 *
	 * @param PdfDokument $pdf     Dokument.
	 * @param string      $titel   Überschrift.
	 * @param string      $hinweis Hinweistext.
	 */
	private function hinweisseite( PdfDokument $pdf, string $titel, string $hinweis ): void {
		$pdf->AddPage( 'P' );
		$this->anlagen_titel( $pdf, $titel );
		$pdf->SetFont( 'Helvetica', '', 10 );
		$pdf->SetFillColor( 252, 240, 216 );
		$pdf->MultiCell( 0, 5.5, PdfDokument::kodieren( $hinweis ), 0, 'L', true );
	}
}
