<?php
/**
 * Internes Protokoll (Tabelle hbaes_rk_log).
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schreibt und liest Protokolleinträge.
 */
final class Hbaes_Reisekosten_Log {

	public const INFO    = 'info';
	public const WARNUNG = 'warnung';
	public const FEHLER  = 'fehler';

	/**
	 * Einträge, die älter sind, werden von der Wartung gelöscht.
	 */
	public const AUFBEWAHRUNG_TAGE = 90;

	/**
	 * Löscht Einträge, die älter als AUFBEWAHRUNG_TAGE sind.
	 *
	 * @param int|null $jetzt Zeitpunkt für den Vergleich (für Tests), Standard: time().
	 * @return int Anzahl gelöschter Einträge.
	 */
	public static function aufraeumen( ?int $jetzt = null ): int {
		global $wpdb;

		$grenze = gmdate( 'Y-m-d H:i:s', ( $jetzt ?? time() ) - self::AUFBEWAHRUNG_TAGE * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$anzahl = (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE zeitpunkt < %s',
				Hbaes_Reisekosten_Db::tabelle( Hbaes_Reisekosten_Db::TABELLE_LOG ),
				$grenze
			)
		);

		if ( $anzahl > 0 ) {
			self::info( 'wartung', sprintf( '%d Protokolleinträge gelöscht (älter als %d Tage).', $anzahl, self::AUFBEWAHRUNG_TAGE ) );
		}

		return $anzahl;
	}

	/**
	 * Schreibt einen Eintrag. Zeitpunkt in UTC.
	 *
	 * @param string               $stufe     INFO, WARNUNG oder FEHLER.
	 * @param string               $bereich   Kurzer Bereichsname, z. B. „backup“.
	 * @param string               $nachricht Lesbare Meldung.
	 * @param array<string, mixed> $kontext   Zusätzliche Daten (als JSON gespeichert).
	 */
	public static function schreiben( string $stufe, string $bereich, string $nachricht, array $kontext = array() ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Hbaes_Reisekosten_Db::tabelle( Hbaes_Reisekosten_Db::TABELLE_LOG ),
			array(
				'zeitpunkt'   => current_time( 'mysql', true ),
				'stufe'       => $stufe,
				'bereich'     => $bereich,
				'nachricht'   => $nachricht,
				'kontext'     => empty( $kontext ) ? null : wp_json_encode( $kontext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'benutzer_id' => get_current_user_id(),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d' )
		);
	}

	/**
	 * Info-Eintrag.
	 *
	 * @param string               $bereich   Bereich.
	 * @param string               $nachricht Meldung.
	 * @param array<string, mixed> $kontext   Kontext.
	 */
	public static function info( string $bereich, string $nachricht, array $kontext = array() ): void {
		self::schreiben( self::INFO, $bereich, $nachricht, $kontext );
	}

	/**
	 * Warnung.
	 *
	 * @param string               $bereich   Bereich.
	 * @param string               $nachricht Meldung.
	 * @param array<string, mixed> $kontext   Kontext.
	 */
	public static function warnung( string $bereich, string $nachricht, array $kontext = array() ): void {
		self::schreiben( self::WARNUNG, $bereich, $nachricht, $kontext );
	}

	/**
	 * Fehler.
	 *
	 * @param string               $bereich   Bereich.
	 * @param string               $nachricht Meldung.
	 * @param array<string, mixed> $kontext   Kontext.
	 */
	public static function fehler( string $bereich, string $nachricht, array $kontext = array() ): void {
		self::schreiben( self::FEHLER, $bereich, $nachricht, $kontext );
	}

	/**
	 * Neueste Einträge zuerst.
	 *
	 * @param int $anzahl Maximale Anzahl.
	 * @return object[]
	 */
	public static function eintraege( int $anzahl = 200 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				// Nach Zeitpunkt, da wiederhergestellte Einträge ihre alten IDs behalten.
				'SELECT * FROM %i ORDER BY zeitpunkt DESC, id DESC LIMIT %d',
				Hbaes_Reisekosten_Db::tabelle( Hbaes_Reisekosten_Db::TABELLE_LOG ),
				$anzahl
			)
		);
	}
}
