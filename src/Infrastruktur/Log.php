<?php
/**
 * Schreibt und liest Protokolleinträge (Tabelle hbaes_rk_log, Zeitpunkt in UTC).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Infrastruktur;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schreibt und liest Protokolleinträge (Tabelle hbaes_rk_log, Zeitpunkt in UTC).
 */
final class Log {

	public const INFO = 'info';

	public const WARNUNG = 'warnung';

	public const FEHLER = 'fehler';

	/**
	 * Einträge, die älter sind, werden von der Wartung gelöscht.
	 */
	public const AUFBEWAHRUNG_TAGE = 90;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank $db Datenbankzugriff.
	 */
	public function __construct(
		private readonly Datenbank $db,
	) {}

	/**
	 * Löscht Einträge, die älter als AUFBEWAHRUNG_TAGE sind.
	 *
	 * @param int|null $jetzt Zeitpunkt für den Vergleich (für Tests), Standard: time().
	 * @return int Anzahl gelöschter Einträge.
	 */
	public function aufraeumen( ?int $jetzt = null ): int {
		$wpdb = $this->db->wpdb;

		$grenze = gmdate( 'Y-m-d H:i:s', ( $jetzt ?? time() ) - self::AUFBEWAHRUNG_TAGE * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$anzahl = (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE zeitpunkt < %s',
				$this->db->tabelle( Datenbank::TABELLE_LOG ),
				$grenze
			)
		);

		if ( $anzahl > 0 ) {
			$this->info( 'wartung', sprintf( '%d Protokolleinträge gelöscht (älter als %d Tage).', $anzahl, self::AUFBEWAHRUNG_TAGE ) );
		}

		return $anzahl;
	}

	/**
	 * Schreibt einen Eintrag. Zeitpunkt in UTC.
	 *
	 * Danach feuert die Action `hbaes_reisekosten_protokolliert` mit der ID des Eintrags (z. B. für die Tests, die damit
	 * beim Aufräumen nur ihre eigenen Einträge entfernen).
	 *
	 * @param string               $stufe     INFO, WARNUNG oder FEHLER.
	 * @param string               $bereich   Kurzer Bereichsname, z. B. „backup“.
	 * @param string               $nachricht Lesbare Meldung.
	 * @param array<string, mixed> $kontext   Zusätzliche Daten (als JSON gespeichert).
	 */
	public function schreiben( string $stufe, string $bereich, string $nachricht, array $kontext = array() ): void {
		$wpdb = $this->db->wpdb;

		$tabelle = $this->db->tabelle( Datenbank::TABELLE_LOG );
		$zeile   = array(
			'zeitpunkt'   => current_time( 'mysql', true ),
			'stufe'       => $stufe,
			'bereich'     => $bereich,
			'nachricht'   => $nachricht,
			'kontext'     => empty( $kontext ) ? null : wp_json_encode( $kontext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'benutzer_id' => get_current_user_id(),
			'mandant_id'  => $this->mandant( $kontext ),
		);

		// Vor dem Schema-Update auf Version 14 fehlt die Spalte mandant_id: dann ohne sie schreiben.
		$wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( $tabelle, $zeile, array( '%s', '%s', '%s', '%s', '%s', '%d', '%d' ) );
		$wpdb->suppress_errors( false );
		if ( false === $ok ) {
			unset( $zeile['mandant_id'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert( $tabelle, $zeile, array( '%s', '%s', '%s', '%s', '%s', '%d' ) );
		}

		if ( $wpdb->insert_id ) {
			/**
			 * Ein Protokolleintrag wurde geschrieben.
			 *
			 * @param int    $id      ID des Eintrags.
			 * @param string $stufe   info, warnung oder fehler.
			 * @param string $bereich Bereich, z. B. „reise“.
			 */
			do_action( 'hbaes_reisekosten_protokolliert', (int) $wpdb->insert_id, $stufe, $bereich );
		}
	}

	/**
	 * Mandant eines Eintrags: mandant_id aus dem Kontext, sonst der Mandant der Reise (reise_id), sonst 0 (übergreifend).
	 *
	 * @param array<string, mixed> $kontext Kontext.
	 * @return int
	 */
	private function mandant( array $kontext ): int {
		if ( isset( $kontext['mandant_id'] ) && is_numeric( $kontext['mandant_id'] ) ) {
			return (int) $kontext['mandant_id'];
		}

		if ( ! empty( $kontext['reise_id'] ) && is_numeric( $kontext['reise_id'] ) ) {
			$wpdb = $this->db->wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT mandant_id FROM %i WHERE id = %d', $this->db->tabelle( 'reisen' ), (int) $kontext['reise_id'] ) );
		}

		return 0;
	}

	/**
	 * Info-Eintrag.
	 *
	 * @param string               $bereich   Bereich.
	 * @param string               $nachricht Meldung.
	 * @param array<string, mixed> $kontext   Kontext.
	 */
	public function info( string $bereich, string $nachricht, array $kontext = array() ): void {
		$this->schreiben( self::INFO, $bereich, $nachricht, $kontext );
	}

	/**
	 * Warnung.
	 *
	 * @param string               $bereich   Bereich.
	 * @param string               $nachricht Meldung.
	 * @param array<string, mixed> $kontext   Kontext.
	 */
	public function warnung( string $bereich, string $nachricht, array $kontext = array() ): void {
		$this->schreiben( self::WARNUNG, $bereich, $nachricht, $kontext );
	}

	/**
	 * Fehler.
	 *
	 * @param string               $bereich   Bereich.
	 * @param string               $nachricht Meldung.
	 * @param array<string, mixed> $kontext   Kontext.
	 */
	public function fehler( string $bereich, string $nachricht, array $kontext = array() ): void {
		$this->schreiben( self::FEHLER, $bereich, $nachricht, $kontext );
	}

	/**
	 * Neueste Einträge zuerst.
	 *
	 * @param int        $anzahl    Maximale Anzahl.
	 * @param int[]|null $mandanten Nur Einträge dieser Mandanten (0 = übergreifend), null = alle.
	 * @return object[]
	 */
	public function eintraege( int $anzahl = 200, ?array $mandanten = null ): array {
		$wpdb = $this->db->wpdb;

		if ( null === $mandanten ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_results(
				$wpdb->prepare(
					// Nach Zeitpunkt, da wiederhergestellte Einträge ihre alten IDs behalten.
					'SELECT * FROM %i ORDER BY zeitpunkt DESC, id DESC LIMIT %d',
					$this->db->tabelle( Datenbank::TABELLE_LOG ),
					$anzahl
				)
			);
		}

		$mandanten = empty( $mandanten ) ? array( -1 ) : array_map( 'intval', $mandanten );
		$liste     = implode( ', ', array_fill( 0, count( $mandanten ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Platzhalterliste ist fest.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE mandant_id IN ( $liste ) ORDER BY zeitpunkt DESC, id DESC LIMIT %d",
				array_merge( array( $this->db->tabelle( Datenbank::TABELLE_LOG ) ), $mandanten, array( $anzahl ) )
			)
		);
		// phpcs:enable
	}
}
