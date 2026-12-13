<?php
/**
 * Liefert einen Beleg nach Rechteprüfung als Download aus.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Belege;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Reisen\Fehler;
use Hbaes\Reisekosten\Reisen\ReiseRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Liefert einen Beleg nach Rechteprüfung als Download aus.
 */
final class BelegDownload {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log             $log           Protokoll.
	 * @param Berechtigungen  $rechte        Rechteprüfung.
	 * @param ReiseRepository $reisen        Lesezugriff auf Reisen und Positionen.
	 * @param Fehler          $fehler        Fehlermeldungen der Fachlogik.
	 * @param BelegRepository $belege        Lesezugriff auf Belege.
	 * @param BelegService    $beleg_service Ablage und Löschen von Belegen.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly ReiseRepository $reisen,
		private readonly Fehler $fehler,
		private readonly BelegRepository $belege,
		private readonly BelegService $beleg_service,
	) {}

	/**
	 * Liefert einen Beleg nach Rechteprüfung als Download aus und beendet die Anfrage.
	 *
	 * @param int $id          Beleg-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 */
	public function ausliefern( int $id, int $benutzer_id ): void {
		$beleg = $this->belege->holen( $id );
		$reise = $beleg ? $this->reisen->holen( (int) $beleg->reise_id ) : null;

		if ( null === $beleg || null === $reise ) {
			wp_die( esc_html__( 'Beleg nicht gefunden.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 404 ) );
		}

		if ( ! $this->rechte->darf_ansehen( $reise, $benutzer_id ) ) {
			$this->fehler->zugriff_verweigert( 'Beleg herunterladen', (int) $reise->id, $benutzer_id, array( 'beleg_id' => $id ) );
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}

		$pfad = $this->beleg_service->pfad( $beleg );
		if ( null === $pfad ) {
			$this->log->fehler(
				'beleg',
				sprintf( 'Belegdatei zu Beleg #%d fehlt.', $id ),
				array(
					'reise_id'  => (int) $reise->id,
					'dateipfad' => $beleg->dateipfad,
				)
			);
			wp_die( esc_html__( 'Die Belegdatei ist nicht vorhanden.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 404 ) );
		}

		$this->log->info(
			'beleg',
			sprintf( 'Beleg #%d „%s“ der Reise #%d heruntergeladen.', $id, $beleg->dateiname_original, (int) $reise->id ),
			array(
				'reise_id' => (int) $reise->id,
				'beleg_id' => $id,
			)
		);

		$dateiname = str_replace( array( '"', "\r", "\n", '\\' ), '', $beleg->dateiname_original );

		nocache_headers();
		header( 'Content-Type: ' . ( in_array( $beleg->mime_typ, BelegService::MIME_TYPEN, true ) ? $beleg->mime_typ : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . $dateiname . '"; filename*=UTF-8\'\'' . rawurlencode( $dateiname ) );
		header( 'Content-Length: ' . (string) filesize( $pfad ) );
		header( 'X-Content-Type-Options: nosniff' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $pfad );
		exit;
	}
}
