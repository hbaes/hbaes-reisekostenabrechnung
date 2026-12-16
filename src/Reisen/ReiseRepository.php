<?php
/**
 * Lesezugriffe auf Reisen und Positionen (Listen, Suche, Summen, CSV-Zeilen).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Generator;
use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Berechtigungen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lesezugriffe auf Reisen und Positionen (Listen, Suche, Summen, CSV-Zeilen).
 *
 * Jede Abfrage filtert geloescht_am IS NULL (Papierkorb).
 */
final class ReiseRepository {

	/**
	 * Frei erfassbare Positionstypen (Verpflegung wird aus dem Zeitraum erzeugt).
	 */
	public const POSITIONEN = array( 'fahrtkosten', 'uebernachtungen', 'spesen' );

	/**
	 * Alle Kostenarten (Positionstabellen mit Spalte betrag), Grundlage aller Summen.
	 */
	public const KOSTENARTEN = array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' );

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank      $db         Datenbankzugriff.
	 * @param Log            $log        Protokoll.
	 * @param Berechtigungen $rechte     Rechteprüfung.
	 * @param Berechnung     $berechnung Pauschalen, Kürzungen, km-Geld, Dauer.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly Berechnung $berechnung,
	) {}

	/**
	 * Eine Reise oder null. Gelöschte Reisen (Papierkorb) nur mit $auch_geloescht.
	 *
	 * @param int  $id             Reise-ID.
	 * @param bool $auch_geloescht Auch Reisen im Papierkorb liefern.
	 * @return object|null
	 */
	public function holen( int $id, bool $auch_geloescht = false ): ?object {
		$wpdb = $this->db->wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $auch_geloescht ) {
			$reise = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->db->tabelle( 'reisen' ), $id ) );
		} else {
			$reise = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND geloescht_am IS NULL', $this->db->tabelle( 'reisen' ), $id ) );
		}
		// phpcs:enable

		return $reise ? $reise : null;
	}

	/**
	 * Reisen eines Benutzers, neueste zuerst.
	 *
	 * @param int      $benutzer_id Benutzer.
	 * @param int|null $mandant     Nur Reisen dieses Mandanten (null = alle).
	 * @return object[]
	 */
	public function fuer_benutzer( int $benutzer_id, ?int $mandant = null ): array {
		$wpdb = $this->db->wpdb;

		if ( null !== $mandant ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE benutzer_id = %d AND mandant_id = %d AND geloescht_am IS NULL ORDER BY beginn DESC, id DESC',
					$this->db->tabelle( 'reisen' ),
					$benutzer_id,
					$mandant
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE benutzer_id = %d AND geloescht_am IS NULL ORDER BY beginn DESC, id DESC',
				$this->db->tabelle( 'reisen' ),
				$benutzer_id
			)
		);
	}

	/**
	 * Reisen anderer Benutzer in bestimmten Status (für Genehmiger und Abrechnung), ohne archivierte.
	 *
	 * @param string[] $status          Status-Werte.
	 * @param int      $ausser_benutzer Reisen dieses Benutzers auslassen (Vier-Augen-Prinzip).
	 * @param string   $sortierung      Spalte für die Sortierung: eingereicht_am, entschieden_am oder erstattet_am.
	 * @param bool     $absteigend      Neueste zuerst.
	 * @param int      $limit           Höchstzahl.
	 * @param int      $mandant         Mandant.
	 * @return object[]
	 */
	public function nach_status( array $status, int $ausser_benutzer, string $sortierung = 'eingereicht_am', bool $absteigend = false, int $limit = 200, int $mandant = MandantRepository::STANDARD ): array {
		$wpdb = $this->db->wpdb;

		$status = array_values( array_filter( $status, array( Status::class, 'ist_gueltig' ) ) );
		if ( empty( $status ) ) {
			return array();
		}
		$sortierung  = in_array( $sortierung, array( 'eingereicht_am', 'entschieden_am', 'erstattet_am' ), true ) ? $sortierung : 'eingereicht_am';
		$richtung    = $absteigend ? 'DESC' : 'ASC';
		$platzhalter = implode( ', ', array_fill( 0, count( $status ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Platzhalter und Richtung sind fest.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE mandant_id = %d AND status IN ( $platzhalter ) AND benutzer_id <> %d AND archiviert_am IS NULL AND geloescht_am IS NULL ORDER BY %i $richtung, id $richtung LIMIT %d",
				array_merge( array( $this->db->tabelle( 'reisen' ), $mandant ), $status, array( $ausser_benutzer, $sortierung, $limit ) )
			)
		);
		// phpcs:enable
	}

	/**
	 * Anzahl der Reisen anderer Benutzer in einem Status (für den Zähler im Menü).
	 *
	 * @param string $status          Status-Wert.
	 * @param int    $ausser_benutzer Reisen dieses Benutzers nicht zählen.
	 * @param int    $mandant         Mandant.
	 * @return int
	 */
	public function anzahl_nach_status( string $status, int $ausser_benutzer, int $mandant = MandantRepository::STANDARD ): int {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE mandant_id = %d AND status = %s AND benutzer_id <> %d AND archiviert_am IS NULL AND geloescht_am IS NULL',
				$this->db->tabelle( 'reisen' ),
				$mandant,
				$status,
				$ausser_benutzer
			)
		);
	}

	/**
	 * Gefilterte Reisen für Übersicht und Archiv, nur die für den Benutzer sichtbaren.
	 *
	 * Filter: status (Status-Wert), jahr (Jahr des Reisebeginns), antragsteller (Benutzer-ID).
	 *
	 * @param array<string, mixed> $filter      Filterwerte.
	 * @param int                  $benutzer_id Handelnder Benutzer.
	 * @param bool                 $archiv      True: nur archivierte, false: nur nicht archivierte.
	 * @param int                  $seite       Seite (ab 1).
	 * @param int                  $pro_seite   Einträge je Seite.
	 * @return array{reisen: object[], anzahl: int, summe: float}
	 */
	public function suchen( array $filter, int $benutzer_id, bool $archiv, int $seite = 1, int $pro_seite = 50 ): array {
		$wpdb = $this->db->wpdb;

		list( $bedingung, $werte ) = $this->such_bedingung( $filter, $benutzer_id, $archiv );
		$reisen_tabelle            = $this->db->tabelle( 'reisen' );
		$positionen                = array_map( array( $this->db, 'tabelle' ), self::KOSTENARTEN );
		$pro_seite                 = max( 1, min( 500, $pro_seite ) );
		$versatz                   = ( max( 1, $seite ) - 1 ) * $pro_seite;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
		$anzahl = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i r WHERE $bedingung", array_merge( array( $reisen_tabelle ), $werte ) )
		);

		// Summe je Reise über korrelierte Unterabfragen (läuft auf MariaDB und SQLite).
		$reisen = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*,
					(SELECT COALESCE(SUM(p1.betrag), 0) FROM %i p1 WHERE p1.reise_id = r.id AND p1.geloescht_am IS NULL)
					+ (SELECT COALESCE(SUM(p2.betrag), 0) FROM %i p2 WHERE p2.reise_id = r.id AND p2.geloescht_am IS NULL)
					+ (SELECT COALESCE(SUM(p3.betrag), 0) FROM %i p3 WHERE p3.reise_id = r.id AND p3.geloescht_am IS NULL)
					+ (SELECT COALESCE(SUM(p4.betrag), 0) FROM %i p4 WHERE p4.reise_id = r.id AND p4.geloescht_am IS NULL) AS summe
				FROM %i r WHERE $bedingung ORDER BY r.beginn DESC, r.id DESC LIMIT %d OFFSET %d",
				array_merge( $positionen, array( $reisen_tabelle ), $werte, array( $pro_seite, $versatz ) )
			)
		);

		// Gesamtsumme aller Treffer (nicht nur der aktuellen Seite).
		$summe = 0.0;
		foreach ( $positionen as $tabelle ) {
			$summe += (float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE geloescht_am IS NULL AND reise_id IN (SELECT r.id FROM %i r WHERE $bedingung)",
					array_merge( array( $tabelle, $reisen_tabelle ), $werte )
				)
			);
		}
		// phpcs:enable

		return array(
			'reisen' => $reisen,
			'anzahl' => $anzahl,
			'summe'  => round( $summe, 2 ),
		);
	}

	/**
	 * Alle Treffer für den CSV-Export, blockweise geladen, mit den Summen je Kostenart.
	 *
	 * Dieselben Filter und dieselbe Sichtbarkeit wie suchen(), aber ohne Seitenbegrenzung.
	 * Jede Reise hat zusätzlich fahrtkosten, verpflegung, uebernachtungen, spesen und summe.
	 *
	 * @param array<string, mixed> $filter      Filterwerte.
	 * @param int                  $benutzer_id Handelnder Benutzer.
	 * @param bool                 $archiv      True: nur archivierte, false: nur nicht archivierte.
	 * @param int                  $block       Reisen je Abfrage.
	 * @return Generator<int, object>
	 */
	public function export_zeilen( array $filter, int $benutzer_id, bool $archiv, int $block = 500 ): Generator {
		$wpdb = $this->db->wpdb;

		list( $bedingung, $werte ) = $this->such_bedingung( $filter, $benutzer_id, $archiv );
		$reisen_tabelle            = $this->db->tabelle( 'reisen' );
		$positionen                = array_map( array( $this->db, 'tabelle' ), self::KOSTENARTEN );
		$block                     = max( 1, $block );
		$versatz                   = 0;

		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
			$reisen = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT r.*,
						(SELECT COALESCE(SUM(p1.betrag), 0) FROM %i p1 WHERE p1.reise_id = r.id AND p1.geloescht_am IS NULL) AS fahrtkosten,
						(SELECT COALESCE(SUM(p2.betrag), 0) FROM %i p2 WHERE p2.reise_id = r.id AND p2.geloescht_am IS NULL) AS verpflegung,
						(SELECT COALESCE(SUM(p3.betrag), 0) FROM %i p3 WHERE p3.reise_id = r.id AND p3.geloescht_am IS NULL) AS uebernachtungen,
						(SELECT COALESCE(SUM(p4.betrag), 0) FROM %i p4 WHERE p4.reise_id = r.id AND p4.geloescht_am IS NULL) AS spesen
					FROM %i r WHERE $bedingung ORDER BY r.beginn DESC, r.id DESC LIMIT %d OFFSET %d",
					array_merge( $positionen, array( $reisen_tabelle ), $werte, array( $block, $versatz ) )
				)
			);
			// phpcs:enable

			foreach ( (array) $reisen as $reise ) {
				$reise->summe = round( (float) $reise->fahrtkosten + (float) $reise->verpflegung + (float) $reise->uebernachtungen + (float) $reise->spesen, 2 );
				yield $reise;
			}
			$versatz += $block;
			$geladen  = is_array( $reisen ) ? count( $reisen ) : 0;
		} while ( $geladen === $block );
	}

	/**
	 * Werte für die Filter-Auswahl: vorhandene Jahre und Antragsteller unter den sichtbaren Reisen.
	 *
	 * @param int  $benutzer_id Handelnder Benutzer.
	 * @param bool $archiv      Archiv oder laufende Reisen.
	 * @return array{jahre: int[], antragsteller: int[]}
	 */
	public function filter_werte( int $benutzer_id, bool $archiv ): array {
		$wpdb = $this->db->wpdb;

		list( $bedingung, $werte ) = $this->such_bedingung( array(), $benutzer_id, $archiv );
		$tabelle                   = $this->db->tabelle( 'reisen' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
		$jahre = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT SUBSTR(r.beginn, 1, 4) AS jahr FROM %i r WHERE $bedingung ORDER BY jahr DESC", array_merge( array( $tabelle ), $werte ) ) );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT r.benutzer_id FROM %i r WHERE $bedingung", array_merge( array( $tabelle ), $werte ) ) );
		// phpcs:enable

		return array(
			'jahre'         => array_map( 'intval', $jahre ),
			'antragsteller' => array_map( 'intval', $ids ),
		);
	}

	/**
	 * WHERE-Bedingung (Tabellenalias r) aus Sichtbarkeit, Archiv-Zustand und Filtern.
	 *
	 * @param array<string, mixed> $filter      Filterwerte.
	 * @param int                  $benutzer_id Handelnder Benutzer.
	 * @param bool                 $archiv      Archiv oder laufende Reisen.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function such_bedingung( array $filter, int $benutzer_id, bool $archiv ): array {
		list( $sicht, $werte ) = $this->rechte->sichtbarkeit_sql( $benutzer_id );
		$teile                 = array( $sicht, 'r.geloescht_am IS NULL', $archiv ? 'r.archiviert_am IS NOT NULL' : 'r.archiviert_am IS NULL' );

		$status = (string) ( $filter['status'] ?? '' );
		if ( Status::ist_gueltig( $status ) ) {
			$teile[] = 'r.status = %s';
			$werte[] = $status;
		}

		$jahr = (int) ( $filter['jahr'] ?? 0 );
		if ( $jahr >= 2000 && $jahr <= 2100 ) {
			$teile[] = 'r.beginn >= %s AND r.beginn < %s';
			$werte[] = sprintf( '%04d-01-01 00:00:00', $jahr );
			$werte[] = sprintf( '%04d-01-01 00:00:00', $jahr + 1 );
		}

		$antragsteller = (int) ( $filter['antragsteller'] ?? 0 );
		if ( $antragsteller > 0 ) {
			$teile[] = 'r.benutzer_id = %d';
			$werte[] = $antragsteller;
		}

		return array( implode( ' AND ', $teile ), $werte );
	}

	/**
	 * Positionen einer Reise (fahrtkosten, uebernachtungen, spesen oder verpflegung), nach Datum sortiert.
	 * Spesen aus der Zeit vor Schema 12 haben kein Datum (NULL) und stehen vorne.
	 *
	 * @param string $typ      Positionstyp.
	 * @param int    $reise_id Reise-ID.
	 * @return object[]
	 */
	public function positionen( string $typ, int $reise_id ): array {
		$wpdb = $this->db->wpdb;

		if ( ! $this->ist_positionstyp( $typ, true ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE reise_id = %d AND geloescht_am IS NULL ORDER BY datum, id', $this->db->tabelle( $typ ), $reise_id ) );
	}

	/**
	 * Eine Position oder null.
	 *
	 * @param string $typ Positionstyp.
	 * @param int    $id  Positions-ID.
	 * @return object|null
	 */
	public function position_holen( string $typ, int $id ): ?object {
		$wpdb = $this->db->wpdb;

		if ( ! $this->ist_positionstyp( $typ, true ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$position = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND geloescht_am IS NULL', $this->db->tabelle( $typ ), $id ) );

		return $position ? $position : null;
	}

	/**
	 * Summen je Kategorie und gesamt.
	 *
	 * @param int $reise_id Reise-ID.
	 * @return array{fahrtkosten: float, verpflegung: float, uebernachtungen: float, spesen: float, gesamt: float}
	 */
	public function summen( int $reise_id ): array {
		$wpdb = $this->db->wpdb;

		$summen = array();
		foreach ( self::KOSTENARTEN as $typ ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$summen[ $typ ] = round(
				(float) $wpdb->get_var(
					$wpdb->prepare( 'SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = %d AND geloescht_am IS NULL', $this->db->tabelle( $typ ), $reise_id )
				),
				2
			);
			// phpcs:enable
		}
		$summen['gesamt'] = round( array_sum( $summen ), 2 );

		return $summen;
	}

	/**
	 * Anzeigename eines Positionstyps.
	 *
	 * @param string $typ Positionstyp.
	 * @return string
	 */
	public function positionsname( string $typ ): string {
		return array(
			'fahrtkosten'     => __( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ),
			'uebernachtungen' => __( 'Übernachtung', 'hbaes-reisekostenabrechnung' ),
			'verpflegung'     => __( 'Verpflegung', 'hbaes-reisekostenabrechnung' ),
			'spesen'          => __( 'Spesen', 'hbaes-reisekostenabrechnung' ),
		)[ $typ ] ?? $typ;
	}

	/**
	 * Prüft den Positionstyp.
	 *
	 * @param string $typ                Typ.
	 * @param bool   $verpflegung_erlaubt Verpflegung zulassen (nur lesend).
	 * @return bool
	 */
	public function ist_positionstyp( string $typ, bool $verpflegung_erlaubt = false ): bool {
		return in_array( $typ, self::POSITIONEN, true ) || ( $verpflegung_erlaubt && 'verpflegung' === $typ );
	}

	/**
	 * Dauer einer Reise in Minuten: der gespeicherte Wert, sonst berechnet (z. B. vor dem Nachtragen).
	 *
	 * @param object $reise Reise.
	 * @return int
	 */
	public function dauer( object $reise ): int {
		$gespeichert = (int) ( $reise->dauer_minuten ?? 0 );

		return $gespeichert > 0 ? $gespeichert : $this->berechnung->dauer_minuten( (string) $reise->beginn, (string) $reise->ende );
	}

	/**
	 * Trägt die Dauer bei Reisen ohne gespeicherten Wert nach (Schema-Update, Wiederherstellung älterer Backups).
	 *
	 * @return int Anzahl aktualisierter Reisen.
	 */
	public function dauer_nachtragen(): int {
		$wpdb = $this->db->wpdb;

		$tabelle = $this->db->tabelle( 'reisen' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reisen = $wpdb->get_results( $wpdb->prepare( 'SELECT id, beginn, ende FROM %i WHERE dauer_minuten = 0 AND ende > beginn', $tabelle ) );
		$anzahl = 0;

		foreach ( (array) $reisen as $reise ) {
			$minuten = $this->berechnung->dauer_minuten( $reise->beginn, $reise->ende );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $minuten > 0 && $wpdb->update( $tabelle, array( 'dauer_minuten' => $minuten ), array( 'id' => (int) $reise->id ), array( '%d' ), array( '%d' ) ) ) {
				++$anzahl;
			}
		}

		if ( $anzahl > 0 ) {
			$this->log->info( 'reise', sprintf( 'Dauer bei %d Reise(n) nachgetragen.', $anzahl ) );
		}

		return $anzahl;
	}

	/**
	 * Aktualisiert den Änderungszeitpunkt einer Reise.
	 *
	 * @param int $reise_id Reise-ID.
	 */
	public function beruehren( int $reise_id ): void {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $this->db->tabelle( 'reisen' ), array( 'geaendert_am' => current_time( 'mysql' ) ), array( 'id' => $reise_id ) );
	}
}
