<?php
/**
 * Liefert die Reisekostenabrechnung als PDF aus (mit Rechteprüfung und Protokoll).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Pdf;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Reisen\Fehler;
use Hbaes\Reisekosten\Reisen\ReiseRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Liefert die Reisekostenabrechnung als PDF aus (mit Rechteprüfung und Protokoll).
 */
final class PdfExport {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log             $log          Protokoll.
	 * @param Berechtigungen  $rechte       Rechteprüfung.
	 * @param ReiseRepository $reisen       Lesezugriff auf Reisen und Positionen.
	 * @param Fehler          $fehler       Fehlermeldungen der Fachlogik.
	 * @param PdfErzeuger     $pdf_erzeuger Erzeugung des PDFs.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly ReiseRepository $reisen,
		private readonly Fehler $fehler,
		private readonly PdfErzeuger $pdf_erzeuger,
	) {}

	/**
	 * Liefert das PDF nach Rechteprüfung als Download aus und beendet die Anfrage.
	 *
	 * @param int $reise_id    Reise-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 */
	public function ausliefern( int $reise_id, int $benutzer_id ): void {
		$reise = $this->reisen->holen( $reise_id );
		if ( null === $reise ) {
			wp_die( esc_html__( 'Die Reise wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 404 ) );
		}

		if ( ! $this->rechte->darf_ansehen( $reise, $benutzer_id ) ) {
			$this->fehler->zugriff_verweigert( 'PDF herunterladen', $reise_id, $benutzer_id );
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}

		wp_raise_memory_limit( 'admin' );

		try {
			$ergebnis = $this->pdf_erzeuger->erzeugen( $reise );
		} catch ( \Throwable $fehler ) {
			$this->log->fehler(
				'pdf',
				sprintf( 'PDF der Reise #%d konnte nicht erzeugt werden.', $reise_id ),
				array( 'fehler' => $fehler->getMessage() )
			);
			wp_die( esc_html__( 'Das PDF konnte nicht erzeugt werden. Details stehen im Protokoll.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 500 ) );
		}

		$this->log->info(
			'pdf',
			sprintf( 'PDF der Reise #%d „%s“ heruntergeladen (%d Seiten, %s).', $reise_id, $reise->zweck, $ergebnis['seiten'], size_format( strlen( $ergebnis['pdf'] ) ) ),
			array(
				'reise_id'           => $reise_id,
				'status'             => $reise->status,
				'belege_eingebettet' => $ergebnis['eingebettet'],
				'belege_fehlerhaft'  => $ergebnis['fehlerhaft'],
			)
		);

		$dateiname = $this->dateiname( $reise );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $dateiname . '"' );
		header( 'Content-Length: ' . (string) strlen( $ergebnis['pdf'] ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $ergebnis['pdf']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binärdaten (PDF).
		exit;
	}

	/**
	 * Dateiname für den Download (nur ASCII, ohne Anführungszeichen).
	 *
	 * @param object $reise Reise.
	 * @return string
	 */
	public function dateiname( object $reise ): string {
		$teil = sanitize_title( remove_accents( (string) $reise->zweck ) );
		$teil = substr( preg_replace( '/[^a-z0-9-]/', '', $teil ) ?? '', 0, 60 );

		return sprintf( 'Reisekostenabrechnung-%d%s.pdf', (int) $reise->id, '' !== $teil ? '-' . $teil : '' );
	}
}
