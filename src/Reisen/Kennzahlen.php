<?php
/**
 * Kennzahlen für das Dashboard: offene Vorgänge, Erstattungen je Monat und Kostenart, letzte Statuswechsel.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nur Lesen. Alles bezieht sich auf einen Mandanten und zeigt nur, was der Benutzer sehen darf: Zahlen über fremde
 * Reisen laufen über Berechtigungen::sichtbarkeit_sql() (dieselbe Regel wie Übersicht und Archiv), die Arbeitslisten
 * über dieselben Abfragen wie die Menüzähler, die Aktivitäten über darf_ansehen() je Reise.
 */
final class Kennzahlen {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank       $db     Datenbankzugriff.
	 * @param Berechtigungen  $rechte Rechte und Sichtbarkeit.
	 * @param ReiseRepository $reisen Lesezugriff auf Reisen.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Berechtigungen $rechte,
		private readonly ReiseRepository $reisen,
	) {}

	/**
	 * Kacheln: eigene Entwürfe und eingereichte Reisen, Arbeitslisten (je nach Recht) und Erstattungen im Jahr.
	 *
	 * @param int $uid     Benutzer.
	 * @param int $mandant Mandant.
	 * @param int $jahr    Jahr für die Erstattungen.
	 * @return array<string, array{anzahl: int, summe: float}> Schlüssel: entwurf, eingereicht, genehmigen, erstatten, erstattet.
	 */
	public function kacheln( int $uid, int $mandant, int $jahr ): array {
		$kacheln = array(
			'entwurf'     => $this->eigene( $uid, $mandant, Status::ENTWURF ),
			'eingereicht' => $this->eigene( $uid, $mandant, Status::EINGEREICHT ),
		);

		$ausschluss = $this->rechte->listen_ausschluss( $uid, $mandant );
		if ( $this->rechte->kann( $uid, Rollen::CAP_GENEHMIGEN, $mandant ) ) {
			$kacheln['genehmigen'] = $this->arbeitsliste( Status::EINGEREICHT, $ausschluss, $mandant );
		}
		if ( $this->rechte->kann( $uid, Rollen::CAP_ERSTATTEN, $mandant ) ) {
			$kacheln['erstatten'] = $this->arbeitsliste( Status::GENEHMIGT, $ausschluss, $mandant );
		}

		$jahr_daten           = $this->jahr( $uid, $mandant, $jahr );
		$kacheln['erstattet'] = array(
			'anzahl' => $jahr_daten['anzahl'],
			'summe'  => $jahr_daten['summe'],
		);

		return $kacheln;
	}

	/**
	 * Erstattete Reisen eines Jahres (nach Erstattungsdatum, archivierte eingeschlossen): Summen je Monat und Kostenart.
	 *
	 * @param int $uid     Benutzer.
	 * @param int $mandant Mandant.
	 * @param int $jahr    Jahr.
	 * @return array{monate: array<int, float>, kostenarten: array<string, float>, summe: float, anzahl: int}
	 */
	public function jahr( int $uid, int $mandant, int $jahr ): array {
		$monate      = array_fill( 1, 12, 0.0 );
		$kostenarten = array_fill_keys( ReiseRepository::KOSTENARTEN, 0.0 );
		$anzahl      = 0;

		foreach ( $this->erstattete( $uid, $mandant, $jahr ) as $reise ) {
			$monat = (int) substr( (string) $reise->erstattet_am, 5, 2 );
			if ( $monat < 1 || $monat > 12 ) {
				continue;
			}
			++$anzahl;
			foreach ( ReiseRepository::KOSTENARTEN as $art ) {
				$betrag               = (float) $reise->$art;
				$monate[ $monat ]    += $betrag;
				$kostenarten[ $art ] += $betrag;
			}
		}

		return array(
			'monate'      => array_map( static fn( float $w ): float => round( $w, 2 ), $monate ),
			'kostenarten' => array_map( static fn( float $w ): float => round( $w, 2 ), $kostenarten ),
			'summe'       => round( array_sum( $kostenarten ), 2 ),
			'anzahl'      => $anzahl,
		);
	}

	/**
	 * Jahre mit sichtbaren Erstattungen, absteigend; das laufende Jahr ist immer dabei.
	 *
	 * @param int $uid     Benutzer.
	 * @param int $mandant Mandant.
	 * @return int[]
	 */
	public function jahre( int $uid, int $mandant ): array {
		$wpdb                  = $this->db->wpdb;
		list( $sicht, $werte ) = $this->rechte->sichtbarkeit_sql( $uid, $mandant );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
		$erstes = (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(r.erstattet_am) FROM %i r WHERE $sicht AND r.status = %s AND r.erstattet_am IS NOT NULL AND r.geloescht_am IS NULL",
				array_merge( array( $this->db->tabelle( 'reisen' ) ), $werte, array( Status::ERSTATTET ) )
			)
		);
		// phpcs:enable

		$aktuell = (int) wp_date( 'Y' );
		$von     = '' !== $erstes ? max( 2000, min( $aktuell, (int) substr( $erstes, 0, 4 ) ) ) : $aktuell;

		return range( $aktuell, $von );
	}

	/**
	 * Letzte Statuswechsel an Reisen, die der Benutzer ansehen darf (aus dem Protokoll des Mandanten).
	 *
	 * @param int $uid     Benutzer.
	 * @param int $mandant Mandant.
	 * @param int $anzahl  Höchstens so viele Einträge.
	 * @return array<int, array{zeitpunkt: string, benutzer_id: int, reise: object, alt: string, neu: string}>
	 */
	public function aktivitaeten( int $uid, int $mandant, int $anzahl = 8 ): array {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$eintraege = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT zeitpunkt, benutzer_id, kontext FROM %i WHERE mandant_id = %d AND bereich = %s ORDER BY zeitpunkt DESC, id DESC LIMIT 300',
				$this->db->tabelle( Datenbank::TABELLE_LOG ),
				$mandant,
				'status'
			)
		);

		$ergebnis = array();
		$reisen   = array();
		foreach ( $eintraege as $eintrag ) {
			$kontext = json_decode( (string) $eintrag->kontext, true );
			$id      = is_array( $kontext ) ? (int) ( $kontext['reise_id'] ?? 0 ) : 0;
			if ( $id <= 0 ) {
				continue;
			}
			if ( ! array_key_exists( $id, $reisen ) ) {
				$reise         = $this->reisen->holen( $id );
				$reisen[ $id ] = null !== $reise && Berechtigungen::mandant_von( $reise ) === $mandant && $this->rechte->darf_ansehen( $reise, $uid ) ? $reise : null;
			}
			if ( null === $reisen[ $id ] ) {
				continue;
			}

			$ergebnis[] = array(
				'zeitpunkt'   => (string) $eintrag->zeitpunkt,
				'benutzer_id' => (int) $eintrag->benutzer_id,
				'reise'       => $reisen[ $id ],
				'alt'         => (string) ( $kontext['alt'] ?? '' ),
				'neu'         => (string) ( $kontext['neu'] ?? '' ),
			);
			if ( count( $ergebnis ) >= $anzahl ) {
				break;
			}
		}

		return $ergebnis;
	}

	/**
	 * Eigene Reisen eines Status im Mandanten (nicht gelöscht, nicht archiviert).
	 *
	 * @param int    $uid     Benutzer.
	 * @param int    $mandant Mandant.
	 * @param string $status  Status.
	 * @return array{anzahl: int, summe: float}
	 */
	private function eigene( int $uid, int $mandant, string $status ): array {
		return $this->zaehlen( 'r.benutzer_id = %d', array( $uid ), $mandant, $status );
	}

	/**
	 * Arbeitsliste wie die Menüzähler: Status im Mandanten, ohne archivierte, eigene Reisen ausgeschlossen (außer
	 * Supervisor, dann ist $ausschluss 0).
	 *
	 * @param string $status     Status.
	 * @param int    $ausschluss Benutzer, dessen Reisen nicht zählen (0 = keiner).
	 * @param int    $mandant    Mandant.
	 * @return array{anzahl: int, summe: float}
	 */
	private function arbeitsliste( string $status, int $ausschluss, int $mandant ): array {
		return $this->zaehlen( 'r.benutzer_id <> %d', array( $ausschluss ), $mandant, $status );
	}

	/**
	 * Anzahl und Summe der Reisen mit einer Zusatzbedingung.
	 *
	 * @param string            $bedingung Feste Bedingung mit Platzhaltern (Alias r).
	 * @param array<int, mixed> $werte     Werte der Platzhalter.
	 * @param int               $mandant   Mandant.
	 * @param string            $status    Status.
	 * @return array{anzahl: int, summe: float}
	 */
	private function zaehlen( string $bedingung, array $werte, int $mandant, string $status ): array {
		$wpdb   = $this->db->wpdb;
		$reisen = $this->db->tabelle( 'reisen' );
		$where  = "$bedingung AND r.mandant_id = %d AND r.status = %s AND r.archiviert_am IS NULL AND r.geloescht_am IS NULL";
		$werte  = array_merge( $werte, array( $mandant, $status ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
		$anzahl = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i r WHERE $where", array_merge( array( $reisen ), $werte ) ) );
		$summe  = 0.0;
		if ( $anzahl > 0 ) {
			foreach ( ReiseRepository::KOSTENARTEN as $art ) {
				$summe += (float) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE geloescht_am IS NULL AND reise_id IN (SELECT r.id FROM %i r WHERE $where)",
						array_merge( array( $this->db->tabelle( $art ), $reisen ), $werte )
					)
				);
			}
		}
		// phpcs:enable

		return array(
			'anzahl' => $anzahl,
			'summe'  => round( $summe, 2 ),
		);
	}

	/**
	 * Sichtbare erstattete Reisen eines Jahres mit den Summen je Kostenart.
	 *
	 * @param int $uid     Benutzer.
	 * @param int $mandant Mandant.
	 * @param int $jahr    Jahr (Erstattungsdatum).
	 * @return object[]
	 */
	private function erstattete( int $uid, int $mandant, int $jahr ): array {
		$wpdb                  = $this->db->wpdb;
		list( $sicht, $werte ) = $this->rechte->sichtbarkeit_sql( $uid, $mandant );
		$p                     = array_map( array( $this->db, 'tabelle' ), ReiseRepository::KOSTENARTEN );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id, r.erstattet_am,
					(SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = r.id AND geloescht_am IS NULL) AS fahrtkosten,
					(SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = r.id AND geloescht_am IS NULL) AS verpflegung,
					(SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = r.id AND geloescht_am IS NULL) AS uebernachtungen,
					(SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = r.id AND geloescht_am IS NULL) AS spesen
				FROM %i r
				WHERE $sicht AND r.status = %s AND r.geloescht_am IS NULL AND r.erstattet_am >= %s AND r.erstattet_am < %s",
				array_merge(
					$p,
					array( $this->db->tabelle( 'reisen' ) ),
					$werte,
					array( Status::ERSTATTET, sprintf( '%04d-01-01 00:00:00', $jahr ), sprintf( '%04d-01-01 00:00:00', $jahr + 1 ) )
				)
			)
		);
		// phpcs:enable
	}
}
