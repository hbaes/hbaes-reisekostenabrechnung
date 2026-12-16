<?php
/**
 * Jahresabschluss: archivierbare Jahre, Archivieren und Wieder-Öffnen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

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
 * Jahresabschluss: archivierbare Jahre, Archivieren und Wieder-Öffnen.
 */
final class Archiv {

	/**
	 * Status, die beim Jahresabschluss archiviert werden (abgeschlossene Reisen).
	 */
	public const ARCHIV_STATUS = array( Status::ERSTATTET, Status::ABGELEHNT );

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank      $db     Datenbankzugriff.
	 * @param Log            $log    Protokoll.
	 * @param Berechtigungen $rechte Rechteprüfung.
	 * @param Fehler         $fehler Fehlermeldungen der Fachlogik.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly Fehler $fehler,
	) {}

	/**
	 * Jahre mit noch nicht archivierten Reisen: abgeschlossene (archivierbar) und offene je Jahr.
	 *
	 * @param int $mandant Mandant.
	 * @return array<int, array{archivierbar: int, offen: int, summe: float}> Jahr => Werte, neuestes zuerst.
	 */
	public function archiv_kandidaten( int $mandant = MandantRepository::STANDARD ): array {
		$wpdb = $this->db->wpdb;

		$tabelle = $this->db->tabelle( 'reisen' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT SUBSTR(beginn, 1, 4) AS jahr,
					SUM(CASE WHEN status IN (%s, %s) THEN 1 ELSE 0 END) AS archivierbar,
					SUM(CASE WHEN status IN (%s, %s) THEN 0 ELSE 1 END) AS offen
				FROM %i WHERE mandant_id = %d AND archiviert_am IS NULL AND geloescht_am IS NULL GROUP BY SUBSTR(beginn, 1, 4) ORDER BY jahr DESC',
				self::ARCHIV_STATUS[0],
				self::ARCHIV_STATUS[1],
				self::ARCHIV_STATUS[0],
				self::ARCHIV_STATUS[1],
				$tabelle,
				$mandant
			)
		);

		$ergebnis = array();
		foreach ( $zeilen as $zeile ) {
			$ergebnis[ (int) $zeile->jahr ] = array(
				'archivierbar' => (int) $zeile->archivierbar,
				'offen'        => (int) $zeile->offen,
				'summe'        => $this->jahres_summe( (int) $zeile->jahr, false, $mandant ),
			);
		}

		return $ergebnis;
	}

	/**
	 * Bereits archivierte Jahre mit Anzahl, Summe und letzter Archivierung.
	 *
	 * @param int $mandant Mandant.
	 * @return array<int, array{anzahl: int, summe: float, zuletzt_am: string, zuletzt_von: int}> Jahr => Werte.
	 */
	public function archivjahre( int $mandant = MandantRepository::STANDARD ): array {
		$wpdb = $this->db->wpdb;

		$tabelle = $this->db->tabelle( 'reisen' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT SUBSTR(beginn, 1, 4) AS jahr, COUNT(*) AS anzahl, MAX(archiviert_am) AS zuletzt_am
				FROM %i WHERE mandant_id = %d AND archiviert_am IS NOT NULL AND geloescht_am IS NULL GROUP BY SUBSTR(beginn, 1, 4) ORDER BY jahr DESC',
				$tabelle,
				$mandant
			)
		);

		$ergebnis = array();
		foreach ( $zeilen as $zeile ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$von = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT archiviert_von FROM %i WHERE mandant_id = %d AND archiviert_am = %s ORDER BY id DESC LIMIT 1', $tabelle, $mandant, $zeile->zuletzt_am ) );

			$ergebnis[ (int) $zeile->jahr ] = array(
				'anzahl'      => (int) $zeile->anzahl,
				'summe'       => $this->jahres_summe( (int) $zeile->jahr, true, $mandant ),
				'zuletzt_am'  => (string) $zeile->zuletzt_am,
				'zuletzt_von' => $von,
			);
		}

		return $ergebnis;
	}

	/**
	 * Summe der abgeschlossenen bzw. archivierten Reisen eines Jahres.
	 *
	 * @param int  $jahr    Jahr des Reisebeginns.
	 * @param bool $archiv  True: archivierte Reisen, false: archivierbare (noch nicht archiviert).
	 * @param int  $mandant Mandant.
	 * @return float
	 */
	private function jahres_summe( int $jahr, bool $archiv, int $mandant ): float {
		$wpdb = $this->db->wpdb;

		$summe = 0.0;
		foreach ( ReiseRepository::KOSTENARTEN as $typ ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Eingefügt wird nur eine von zwei festen Bedingungen.
			$summe += (float) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE geloescht_am IS NULL AND reise_id IN (
						SELECT id FROM %i WHERE mandant_id = %d AND geloescht_am IS NULL AND beginn >= %s AND beginn < %s AND status IN (%s, %s) AND ' . ( $archiv ? 'archiviert_am IS NOT NULL' : 'archiviert_am IS NULL' ) . '
					)',
					$this->db->tabelle( $typ ),
					$this->db->tabelle( 'reisen' ),
					$mandant,
					sprintf( '%04d-01-01 00:00:00', $jahr ),
					sprintf( '%04d-01-01 00:00:00', $jahr + 1 ),
					self::ARCHIV_STATUS[0],
					self::ARCHIV_STATUS[1]
				)
			);
			// phpcs:enable
		}

		return round( $summe, 2 );
	}

	/**
	 * Jahresabschluss: archiviert alle abgeschlossenen Reisen (erstattet, abgelehnt) mit Reisebeginn im Jahr.
	 *
	 * Offene Reisen des Jahres bleiben unberührt und können mit einem weiteren Abschluss nachgeholt werden.
	 *
	 * @param int $jahr        Jahr des Reisebeginns.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @param int $mandant     Mandant.
	 * @return int|WP_Error Anzahl archivierter Reisen.
	 */
	public function archivieren( int $jahr, int $benutzer_id, int $mandant = MandantRepository::STANDARD ) {
		$wpdb = $this->db->wpdb;

		if ( ! $this->rechte->darf_archivieren( $benutzer_id, $mandant ) ) {
			$this->fehler->zugriff_verweigert( 'Jahr archivieren', 0, $benutzer_id, array( 'jahr' => $jahr ) );
			return new WP_Error( 'rk_zugriff', __( 'Den Jahresabschluss dürfen nur die Abrechnung und der Reisekosten-Admin auslösen.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( $jahr < 2000 || $jahr > (int) wp_date( 'Y' ) ) {
			return new WP_Error( 'rk_jahr', __( 'Ungültiges Jahr.', 'hbaes-reisekostenabrechnung' ) );
		}

		$ids = $this->jahres_ids( $jahr, false, $mandant );
		if ( empty( $ids ) ) {
			return new WP_Error( 'rk_archiv_leer', __( 'In diesem Jahr gibt es keine abgeschlossenen Reisen, die noch nicht archiviert sind.', 'hbaes-reisekostenabrechnung' ) );
		}

		$jetzt       = current_time( 'mysql' );
		$platzhalter = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Platzhalter sind fest.
		$anzahl = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET archiviert_am = %s, archiviert_von = %d WHERE id IN ( $platzhalter ) AND archiviert_am IS NULL AND geloescht_am IS NULL AND status IN (%s, %s)",
				array_merge( array( $this->db->tabelle( 'reisen' ), $jetzt, $benutzer_id ), $ids, self::ARCHIV_STATUS )
			)
		);
		// phpcs:enable

		if ( false === $anzahl ) {
			$this->log->fehler( 'datenbank', sprintf( 'Jahresabschluss %d fehlgeschlagen.', $jahr ), array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Die Archivierung ist fehlgeschlagen.', 'hbaes-reisekostenabrechnung' ) );
		}

		$offen = $this->archiv_kandidaten( $mandant )[ $jahr ]['offen'] ?? 0;
		$this->log->info(
			'archiv',
			sprintf( 'Jahresabschluss %d: %d Reise(n) archiviert%s.', $jahr, $anzahl, $offen ? sprintf( ', %d noch offen', $offen ) : '' ),
			array(
				'jahr'       => $jahr,
				'reise_ids'  => $ids,
				'offen'      => $offen,
				'mandant_id' => $mandant,
			)
		);

		return (int) $anzahl;
	}

	/**
	 * Öffnet ein Archivjahr wieder (nur Reisekosten-Admin): Die Reisen erscheinen wieder in den Listen.
	 *
	 * @param int $jahr        Jahr des Reisebeginns.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @param int $mandant     Mandant.
	 * @return int|WP_Error Anzahl wieder geöffneter Reisen.
	 */
	public function archiv_oeffnen( int $jahr, int $benutzer_id, int $mandant = MandantRepository::STANDARD ) {
		$wpdb = $this->db->wpdb;

		if ( ! $this->rechte->darf_archiv_oeffnen( $benutzer_id, $mandant ) ) {
			$this->fehler->zugriff_verweigert( 'Archivjahr öffnen', 0, $benutzer_id, array( 'jahr' => $jahr ) );
			return new WP_Error( 'rk_zugriff', __( 'Ein Archivjahr darf nur der Reisekosten-Admin wieder öffnen.', 'hbaes-reisekostenabrechnung' ) );
		}

		$ids = $this->jahres_ids( $jahr, true, $mandant );
		if ( empty( $ids ) ) {
			return new WP_Error( 'rk_archiv_leer', __( 'Für dieses Jahr gibt es keine archivierten Reisen.', 'hbaes-reisekostenabrechnung' ) );
		}

		$platzhalter = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Platzhalter sind fest.
		$anzahl = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET archiviert_am = NULL, archiviert_von = NULL WHERE id IN ( $platzhalter )",
				array_merge( array( $this->db->tabelle( 'reisen' ) ), $ids )
			)
		);
		// phpcs:enable

		if ( false === $anzahl ) {
			$this->log->fehler( 'datenbank', sprintf( 'Archivjahr %d konnte nicht geöffnet werden.', $jahr ), array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Das Archivjahr konnte nicht geöffnet werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$this->log->warnung(
			'archiv',
			sprintf( 'Archivjahr %d wieder geöffnet: %d Reise(n).', $jahr, $anzahl ),
			array(
				'jahr'       => $jahr,
				'reise_ids'  => $ids,
				'mandant_id' => $mandant,
			)
		);

		return (int) $anzahl;
	}

	/**
	 * IDs der archivierbaren (bzw. archivierten) Reisen eines Jahres.
	 *
	 * @param int  $jahr   Jahr des Reisebeginns.
	 * @param bool $archiv  True: archivierte, false: abgeschlossene, noch nicht archivierte.
	 * @param int  $mandant Mandant.
	 * @return int[]
	 */
	private function jahres_ids( int $jahr, bool $archiv, int $mandant ): array {
		$wpdb = $this->db->wpdb;

		$von = sprintf( '%04d-01-01 00:00:00', $jahr );
		$bis = sprintf( '%04d-01-01 00:00:00', $jahr + 1 );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $archiv
			? $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE mandant_id = %d AND beginn >= %s AND beginn < %s AND archiviert_am IS NOT NULL AND geloescht_am IS NULL ORDER BY id', $this->db->tabelle( 'reisen' ), $mandant, $von, $bis ) )
			: $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE mandant_id = %d AND beginn >= %s AND beginn < %s AND archiviert_am IS NULL AND geloescht_am IS NULL AND status IN (%s, %s) ORDER BY id', $this->db->tabelle( 'reisen' ), $mandant, $von, $bis, self::ARCHIV_STATUS[0], self::ARCHIV_STATUS[1] ) );
		// phpcs:enable

		return array_map( 'intval', $ids );
	}
}
