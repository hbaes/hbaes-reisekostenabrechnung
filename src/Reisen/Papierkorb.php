<?php
/**
 * Gelöschte Reisen (Soft-Delete): auflisten, wiederherstellen und nach der Frist endgültig löschen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Belege\BelegService;
use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gelöschte Reisen (Soft-Delete): auflisten, wiederherstellen und nach der Frist endgültig löschen.
 */
final class Papierkorb {

	/**
	 * Nach so vielen Tagen im Papierkorb wird endgültig gelöscht (täglicher Cron).
	 */
	public const PAPIERKORB_TAGE = 30;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank       $db            Datenbankzugriff.
	 * @param Log             $log           Protokoll.
	 * @param Berechtigungen  $rechte        Rechteprüfung.
	 * @param ReiseRepository $reisen        Lesezugriff auf Reisen und Positionen.
	 * @param Fehler          $fehler        Fehlermeldungen der Fachlogik.
	 * @param BelegService    $beleg_service Ablage und Löschen von Belegen.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly ReiseRepository $reisen,
		private readonly Fehler $fehler,
		private readonly BelegService $beleg_service,
	) {}

	/**
	 * Gelöschte Reisen eines Mandanten, zuletzt gelöschte zuerst, jeweils mit der Summe der mitgelöschten Positionen.
	 *
	 * @param int $mandant Mandant.
	 * @return object[] Reisen mit zusätzlichem Feld summe.
	 */
	public function papierkorb( int $mandant = MandantRepository::STANDARD ): array {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reisen = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE mandant_id = %d AND geloescht_am IS NOT NULL ORDER BY geloescht_am DESC, id DESC', $this->tabelle_reisen(), $mandant )
		);

		foreach ( (array) $reisen as $reise ) {
			$reise->summe = $this->papierkorb_summe( $reise );
		}

		return (array) $reisen;
	}

	/**
	 * Summe der Positionen, die zusammen mit der Reise gelöscht wurden.
	 *
	 * @param object $reise Gelöschte Reise.
	 * @return float
	 */
	private function papierkorb_summe( object $reise ): float {
		$wpdb = $this->db->wpdb;

		$summe = 0.0;
		foreach ( ReiseRepository::KOSTENARTEN as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$summe += (float) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = %d AND geloescht_am = %s',
					$this->db->tabelle( $typ ),
					(int) $reise->id,
					$reise->geloescht_am
				)
			);
		}

		return round( $summe, 2 );
	}

	/**
	 * Holt eine gelöschte Reise samt den mit ihr gelöschten Positionen und Belegen zurück (nur Reisekosten-Admin).
	 *
	 * Vorher einzeln gelöschte Positionen und Belege (anderer Löschzeitpunkt) bleiben im Papierkorb.
	 *
	 * @param int $id          Reise-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public function wiederherstellen( int $id, int $benutzer_id ) {
		$wpdb = $this->db->wpdb;

		$reise = $this->reisen->holen( $id, true );
		if ( null === $reise || null === $reise->geloescht_am ) {
			return $this->fehler->nicht_gefunden();
		}

		// Recht im Mandanten der Reise.
		if ( ! $this->rechte->darf_papierkorb( $benutzer_id, Berechtigungen::mandant_von( $reise ) ) ) {
			return $this->fehler->zugriff_verweigert( 'Reise wiederherstellen', $id, $benutzer_id );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( array_merge( ReiseRepository::KOSTENARTEN, array( 'belege' ) ) as $typ ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET geloescht_am = NULL WHERE reise_id = %d AND geloescht_am = %s',
					$this->db->tabelle( $typ ),
					$id,
					$reise->geloescht_am
				)
			);
		}
		$anzahl = $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET geloescht_am = NULL, geloescht_von = NULL WHERE id = %d AND geloescht_am = %s', $this->tabelle_reisen(), $id, $reise->geloescht_am )
		);
		// phpcs:enable

		if ( 1 !== $anzahl ) {
			$this->log->fehler( 'datenbank', sprintf( 'Reise #%d konnte nicht wiederhergestellt werden.', $id ), array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Die Reise konnte nicht wiederhergestellt werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$this->log->info(
			'reise',
			sprintf( 'Reise #%d aus dem Papierkorb wiederhergestellt: %s (%s).', $id, $reise->zweck, $reise->reiseziel ),
			array(
				'reise_id'      => $id,
				'geloescht_am'  => $reise->geloescht_am,
				'geloescht_von' => (int) $reise->geloescht_von,
			)
		);

		return true;
	}

	/**
	 * Löscht alles endgültig, was länger als PAPIERKORB_TAGE im Papierkorb liegt (täglicher Cron).
	 *
	 * Ganze Reisen samt allen Positionen und Belegdateien, außerdem einzeln gelöschte Positionen und Belege.
	 *
	 * @param int|null $jetzt Unix-Zeitstempel (zum Testen), sonst die aktuelle Zeit.
	 * @return int Anzahl endgültig gelöschter Datensätze.
	 */
	public function papierkorb_leeren( ?int $jetzt = null ): int {
		$wpdb = $this->db->wpdb;

		// geloescht_am steht in lokaler Zeit (current_time), deshalb die Grenze ebenfalls lokal.
		$grenze = wp_date( 'Y-m-d H:i:s', ( $jetzt ?? time() ) - self::PAPIERKORB_TAGE * DAY_IN_SECONDS );
		$anzahl = 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reise_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE geloescht_am < %s', $this->tabelle_reisen(), $grenze ) ) );

		foreach ( $reise_ids as $reise_id ) {
			$anzahl += $this->beleg_service->endgueltig_loeschen( 'reise_id = %d', array( $reise_id ) );
			foreach ( ReiseRepository::KOSTENARTEN as $typ ) {
				$anzahl += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE reise_id = %d', $this->db->tabelle( $typ ), $reise_id ) );
			}
			$anzahl += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', $this->tabelle_reisen(), $reise_id ) );
		}

		// Einzeln gelöschte Positionen und Belege von Reisen, die es noch gibt.
		$anzahl += $this->beleg_service->endgueltig_loeschen( 'geloescht_am < %s', array( $grenze ) );
		foreach ( ReiseRepository::KOSTENARTEN as $typ ) {
			$anzahl += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE geloescht_am < %s', $this->db->tabelle( $typ ), $grenze ) );
		}
		// phpcs:enable

		if ( $anzahl > 0 ) {
			$this->log->info(
				'papierkorb',
				sprintf( 'Papierkorb geleert: %d Datensätze endgültig gelöscht, davon %d Reise(n).', $anzahl, count( $reise_ids ) ),
				array(
					'grenze'    => $grenze,
					'reise_ids' => $reise_ids,
				)
			);
		}

		return $anzahl;
	}

	/**
	 * Name der Reisetabelle.
	 *
	 * @return string
	 */
	private function tabelle_reisen(): string {
		return $this->db->tabelle( 'reisen' );
	}
}
