<?php
/**
 * Datenschicht für Reisen und ihre Positionen.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lesen und Schreiben von Reisen, Positionen und Verpflegungstagen.
 *
 * Alle schreibenden Methoden prüfen die Rechte über Hbaes_Reisekosten_Status,
 * protokollieren über Hbaes_Reisekosten_Log und liefern bei Fehlern ein WP_Error.
 */
final class Hbaes_Reisekosten_Reisen {

	/**
	 * Frei erfassbare Positionstypen (Verpflegung wird aus dem Zeitraum erzeugt).
	 */
	public const POSITIONEN = array( 'fahrtkosten', 'uebernachtungen', 'spesen' );

	/**
	 * Alle Kostenarten (Positionstabellen mit Spalte betrag), Grundlage aller Summen.
	 */
	public const KOSTENARTEN = array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' );

	/**
	 * Maximale Reisedauer in Tagen.
	 */
	public const MAX_TAGE = 90;

	/**
	 * Felder der Reise, die über das Formular geändert werden.
	 */
	private const KOPF_FELDER = array( 'zweck', 'reiseziel', 'mitreisende', 'beginn', 'ende', 'bemerkung' );

	/* ---------------------------------------------------------------------
	 * Lesen
	 * ------------------------------------------------------------------ */

	/**
	 * Eine Reise oder null. Gelöschte Reisen (Papierkorb) nur mit $auch_geloescht.
	 *
	 * @param int  $id             Reise-ID.
	 * @param bool $auch_geloescht Auch Reisen im Papierkorb liefern.
	 * @return object|null
	 */
	public static function holen( int $id, bool $auch_geloescht = false ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reise = $wpdb->get_row(
			$wpdb->prepare(
				$auch_geloescht ? 'SELECT * FROM %i WHERE id = %d' : 'SELECT * FROM %i WHERE id = %d AND geloescht_am IS NULL',
				Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
				$id
			)
		);

		return $reise ?: null;
	}

	/**
	 * Reisen eines Benutzers, neueste zuerst.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return object[]
	 */
	public static function fuer_benutzer( int $benutzer_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE benutzer_id = %d AND geloescht_am IS NULL ORDER BY beginn DESC, id DESC',
				Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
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
	 * @return object[]
	 */
	public static function nach_status( array $status, int $ausser_benutzer, string $sortierung = 'eingereicht_am', bool $absteigend = false, int $limit = 200 ): array {
		global $wpdb;

		$status = array_values( array_filter( $status, array( Hbaes_Reisekosten_Status::class, 'ist_gueltig' ) ) );
		if ( empty( $status ) ) {
			return array();
		}
		$sortierung  = in_array( $sortierung, array( 'eingereicht_am', 'entschieden_am', 'erstattet_am' ), true ) ? $sortierung : 'eingereicht_am';
		$richtung    = $absteigend ? 'DESC' : 'ASC';
		$platzhalter = implode( ', ', array_fill( 0, count( $status ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter und Richtung sind fest.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status IN ( $platzhalter ) AND benutzer_id <> %d AND archiviert_am IS NULL AND geloescht_am IS NULL ORDER BY %i $richtung, id $richtung LIMIT %d",
				array_merge( array( Hbaes_Reisekosten_Db::tabelle( 'reisen' ) ), $status, array( $ausser_benutzer, $sortierung, $limit ) )
			)
		);
		// phpcs:enable
	}

	/**
	 * Anzahl der Reisen anderer Benutzer in einem Status (für den Zähler im Menü).
	 *
	 * @param string $status          Status-Wert.
	 * @param int    $ausser_benutzer Reisen dieses Benutzers nicht zählen.
	 * @return int
	 */
	public static function anzahl_nach_status( string $status, int $ausser_benutzer ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE status = %s AND benutzer_id <> %d AND archiviert_am IS NULL AND geloescht_am IS NULL',
				Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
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
	public static function suchen( array $filter, int $benutzer_id, bool $archiv, int $seite = 1, int $pro_seite = 50 ): array {
		global $wpdb;

		list( $bedingung, $werte ) = self::such_bedingung( $filter, $benutzer_id, $archiv );
		$reisen_tabelle            = Hbaes_Reisekosten_Db::tabelle( 'reisen' );
		$positionen                = array_map( array( 'Hbaes_Reisekosten_Db', 'tabelle' ), self::KOSTENARTEN );
		$pro_seite                 = max( 1, min( 200, $pro_seite ) );
		$versatz                   = ( max( 1, $seite ) - 1 ) * $pro_seite;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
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
	 * Dauer einer Reise in Minuten: der gespeicherte Wert, sonst berechnet (z. B. vor dem Nachtragen).
	 *
	 * @param object $reise Reise.
	 * @return int
	 */
	public static function dauer( object $reise ): int {
		$gespeichert = (int) ( $reise->dauer_minuten ?? 0 );

		return $gespeichert > 0 ? $gespeichert : Hbaes_Reisekosten_Berechnung::dauer_minuten( (string) $reise->beginn, (string) $reise->ende );
	}

	/**
	 * Trägt die Dauer bei Reisen ohne gespeicherten Wert nach (Schema-Update, Wiederherstellung älterer Backups).
	 *
	 * @return int Anzahl aktualisierter Reisen.
	 */
	public static function dauer_nachtragen(): int {
		global $wpdb;

		$tabelle = Hbaes_Reisekosten_Db::tabelle( 'reisen' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reisen = $wpdb->get_results( $wpdb->prepare( 'SELECT id, beginn, ende FROM %i WHERE dauer_minuten = 0 AND ende > beginn', $tabelle ) );
		$anzahl = 0;

		foreach ( (array) $reisen as $reise ) {
			$minuten = Hbaes_Reisekosten_Berechnung::dauer_minuten( $reise->beginn, $reise->ende );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $minuten > 0 && $wpdb->update( $tabelle, array( 'dauer_minuten' => $minuten ), array( 'id' => (int) $reise->id ), array( '%d' ), array( '%d' ) ) ) {
				++$anzahl;
			}
		}

		if ( $anzahl > 0 ) {
			Hbaes_Reisekosten_Log::info( 'reise', sprintf( 'Dauer bei %d Reise(n) nachgetragen.', $anzahl ) );
		}

		return $anzahl;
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
	public static function export_zeilen( array $filter, int $benutzer_id, bool $archiv, int $block = 500 ): Generator {
		global $wpdb;

		list( $bedingung, $werte ) = self::such_bedingung( $filter, $benutzer_id, $archiv );
		$reisen_tabelle            = Hbaes_Reisekosten_Db::tabelle( 'reisen' );
		$positionen                = array_map( array( 'Hbaes_Reisekosten_Db', 'tabelle' ), self::KOSTENARTEN );
		$block                     = max( 1, $block );
		$versatz                   = 0;

		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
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
		} while ( is_array( $reisen ) && count( $reisen ) === $block );
	}

	/**
	 * Werte für die Filter-Auswahl: vorhandene Jahre und Antragsteller unter den sichtbaren Reisen.
	 *
	 * @param int  $benutzer_id Handelnder Benutzer.
	 * @param bool $archiv      Archiv oder laufende Reisen.
	 * @return array{jahre: int[], antragsteller: int[]}
	 */
	public static function filter_werte( int $benutzer_id, bool $archiv ): array {
		global $wpdb;

		list( $bedingung, $werte ) = self::such_bedingung( array(), $benutzer_id, $archiv );
		$tabelle                   = Hbaes_Reisekosten_Db::tabelle( 'reisen' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Bedingung besteht nur aus festen Teilen mit Platzhaltern.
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
	private static function such_bedingung( array $filter, int $benutzer_id, bool $archiv ): array {
		list( $sicht, $werte ) = self::sichtbarkeit_sql( $benutzer_id );
		$teile                 = array( $sicht, 'r.geloescht_am IS NULL', $archiv ? 'r.archiviert_am IS NOT NULL' : 'r.archiviert_am IS NULL' );

		$status = (string) ( $filter['status'] ?? '' );
		if ( Hbaes_Reisekosten_Status::ist_gueltig( $status ) ) {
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
	 * Sichtbarkeit als SQL (Alias r) – dieselbe Regel wie Hbaes_Reisekosten_Status::darf_ansehen().
	 *
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	public static function sichtbarkeit_sql( int $benutzer_id ): array {
		$teile = array();
		$werte = array();

		if ( user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERFASSEN ) ) {
			$teile[] = 'r.benutzer_id = %d';
			$werte[] = $benutzer_id;
		}
		if ( user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN ) || user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_VERWALTEN ) ) {
			$teile[] = 'r.status <> %s';
			$werte[] = Hbaes_Reisekosten_Status::ENTWURF;
		}
		if ( user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN ) ) {
			$teile[] = 'r.status IN (%s, %s)';
			$werte[] = Hbaes_Reisekosten_Status::GENEHMIGT;
			$werte[] = Hbaes_Reisekosten_Status::ERSTATTET;
		}

		return array( empty( $teile ) ? '1 = 0' : '(' . implode( ' OR ', $teile ) . ')', $werte );
	}

	/* ---------------------------------------------------------------------
	 * Archiv (Jahresabschluss)
	 * ------------------------------------------------------------------ */

	/**
	 * Status, die beim Jahresabschluss archiviert werden (abgeschlossene Reisen).
	 */
	public const ARCHIV_STATUS = array( Hbaes_Reisekosten_Status::ERSTATTET, Hbaes_Reisekosten_Status::ABGELEHNT );

	/**
	 * Jahre mit noch nicht archivierten Reisen: abgeschlossene (archivierbar) und offene je Jahr.
	 *
	 * @return array<int, array{archivierbar: int, offen: int, summe: float}> Jahr => Werte, neuestes zuerst.
	 */
	public static function archiv_kandidaten(): array {
		global $wpdb;

		$tabelle = Hbaes_Reisekosten_Db::tabelle( 'reisen' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT SUBSTR(beginn, 1, 4) AS jahr,
					SUM(CASE WHEN status IN (%s, %s) THEN 1 ELSE 0 END) AS archivierbar,
					SUM(CASE WHEN status IN (%s, %s) THEN 0 ELSE 1 END) AS offen
				FROM %i WHERE archiviert_am IS NULL AND geloescht_am IS NULL GROUP BY SUBSTR(beginn, 1, 4) ORDER BY jahr DESC',
				self::ARCHIV_STATUS[0],
				self::ARCHIV_STATUS[1],
				self::ARCHIV_STATUS[0],
				self::ARCHIV_STATUS[1],
				$tabelle
			)
		);

		$ergebnis = array();
		foreach ( $zeilen as $zeile ) {
			$ergebnis[ (int) $zeile->jahr ] = array(
				'archivierbar' => (int) $zeile->archivierbar,
				'offen'        => (int) $zeile->offen,
				'summe'        => self::jahres_summe( (int) $zeile->jahr, false ),
			);
		}

		return $ergebnis;
	}

	/**
	 * Bereits archivierte Jahre mit Anzahl, Summe und letzter Archivierung.
	 *
	 * @return array<int, array{anzahl: int, summe: float, zuletzt_am: string, zuletzt_von: int}> Jahr => Werte.
	 */
	public static function archivjahre(): array {
		global $wpdb;

		$tabelle = Hbaes_Reisekosten_Db::tabelle( 'reisen' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT SUBSTR(beginn, 1, 4) AS jahr, COUNT(*) AS anzahl, MAX(archiviert_am) AS zuletzt_am
				FROM %i WHERE archiviert_am IS NOT NULL AND geloescht_am IS NULL GROUP BY SUBSTR(beginn, 1, 4) ORDER BY jahr DESC',
				$tabelle
			)
		);

		$ergebnis = array();
		foreach ( $zeilen as $zeile ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$von = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT archiviert_von FROM %i WHERE archiviert_am = %s ORDER BY id DESC LIMIT 1', $tabelle, $zeile->zuletzt_am ) );

			$ergebnis[ (int) $zeile->jahr ] = array(
				'anzahl'      => (int) $zeile->anzahl,
				'summe'       => self::jahres_summe( (int) $zeile->jahr, true ),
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
	 * @return float
	 */
	private static function jahres_summe( int $jahr, bool $archiv ): float {
		global $wpdb;

		$summe = 0.0;
		foreach ( self::KOSTENARTEN as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$summe += (float) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE geloescht_am IS NULL AND reise_id IN (
						SELECT id FROM %i WHERE geloescht_am IS NULL AND beginn >= %s AND beginn < %s AND status IN (%s, %s) AND ' . ( $archiv ? 'archiviert_am IS NOT NULL' : 'archiviert_am IS NULL' ) . '
					)',
					Hbaes_Reisekosten_Db::tabelle( $typ ),
					Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
					sprintf( '%04d-01-01 00:00:00', $jahr ),
					sprintf( '%04d-01-01 00:00:00', $jahr + 1 ),
					self::ARCHIV_STATUS[0],
					self::ARCHIV_STATUS[1]
				)
			);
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
	 * @return int|WP_Error Anzahl archivierter Reisen.
	 */
	public static function archivieren( int $jahr, int $benutzer_id ) {
		global $wpdb;

		if ( ! Hbaes_Reisekosten_Status::darf_archivieren( $benutzer_id ) ) {
			self::zugriff_verweigert( 'Jahr archivieren', 0, $benutzer_id, array( 'jahr' => $jahr ) );
			return new WP_Error( 'rk_zugriff', __( 'Den Jahresabschluss dürfen nur die Abrechnung und der Reisekosten-Admin auslösen.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( $jahr < 2000 || $jahr > (int) wp_date( 'Y' ) ) {
			return new WP_Error( 'rk_jahr', __( 'Ungültiges Jahr.', 'hbaes-reisekostenabrechnung' ) );
		}

		$ids = self::jahres_ids( $jahr, false );
		if ( empty( $ids ) ) {
			return new WP_Error( 'rk_archiv_leer', __( 'In diesem Jahr gibt es keine abgeschlossenen Reisen, die noch nicht archiviert sind.', 'hbaes-reisekostenabrechnung' ) );
		}

		$jetzt       = current_time( 'mysql' );
		$platzhalter = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter sind fest.
		$anzahl = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET archiviert_am = %s, archiviert_von = %d WHERE id IN ( $platzhalter ) AND archiviert_am IS NULL AND geloescht_am IS NULL AND status IN (%s, %s)",
				array_merge( array( Hbaes_Reisekosten_Db::tabelle( 'reisen' ), $jetzt, $benutzer_id ), $ids, self::ARCHIV_STATUS )
			)
		);
		// phpcs:enable

		if ( false === $anzahl ) {
			Hbaes_Reisekosten_Log::fehler( 'datenbank', sprintf( 'Jahresabschluss %d fehlgeschlagen.', $jahr ), array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Die Archivierung ist fehlgeschlagen.', 'hbaes-reisekostenabrechnung' ) );
		}

		$offen = self::archiv_kandidaten()[ $jahr ]['offen'] ?? 0;
		Hbaes_Reisekosten_Log::info(
			'archiv',
			sprintf( 'Jahresabschluss %d: %d Reise(n) archiviert%s.', $jahr, $anzahl, $offen ? sprintf( ', %d noch offen', $offen ) : '' ),
			array(
				'jahr'     => $jahr,
				'reise_ids' => $ids,
				'offen'    => $offen,
			)
		);

		return (int) $anzahl;
	}

	/**
	 * Öffnet ein Archivjahr wieder (nur Reisekosten-Admin): Die Reisen erscheinen wieder in den Listen.
	 *
	 * @param int $jahr        Jahr des Reisebeginns.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return int|WP_Error Anzahl wieder geöffneter Reisen.
	 */
	public static function archiv_oeffnen( int $jahr, int $benutzer_id ) {
		global $wpdb;

		if ( ! Hbaes_Reisekosten_Status::darf_archiv_oeffnen( $benutzer_id ) ) {
			self::zugriff_verweigert( 'Archivjahr öffnen', 0, $benutzer_id, array( 'jahr' => $jahr ) );
			return new WP_Error( 'rk_zugriff', __( 'Ein Archivjahr darf nur der Reisekosten-Admin wieder öffnen.', 'hbaes-reisekostenabrechnung' ) );
		}

		$ids = self::jahres_ids( $jahr, true );
		if ( empty( $ids ) ) {
			return new WP_Error( 'rk_archiv_leer', __( 'Für dieses Jahr gibt es keine archivierten Reisen.', 'hbaes-reisekostenabrechnung' ) );
		}

		$platzhalter = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalter sind fest.
		$anzahl = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET archiviert_am = NULL, archiviert_von = NULL WHERE id IN ( $platzhalter )",
				array_merge( array( Hbaes_Reisekosten_Db::tabelle( 'reisen' ) ), $ids )
			)
		);
		// phpcs:enable

		if ( false === $anzahl ) {
			Hbaes_Reisekosten_Log::fehler( 'datenbank', sprintf( 'Archivjahr %d konnte nicht geöffnet werden.', $jahr ), array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Das Archivjahr konnte nicht geöffnet werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		Hbaes_Reisekosten_Log::warnung(
			'archiv',
			sprintf( 'Archivjahr %d wieder geöffnet: %d Reise(n).', $jahr, $anzahl ),
			array(
				'jahr'      => $jahr,
				'reise_ids' => $ids,
			)
		);

		return (int) $anzahl;
	}

	/**
	 * IDs der archivierbaren (bzw. archivierten) Reisen eines Jahres.
	 *
	 * @param int  $jahr   Jahr des Reisebeginns.
	 * @param bool $archiv True: archivierte, false: abgeschlossene, noch nicht archivierte.
	 * @return int[]
	 */
	private static function jahres_ids( int $jahr, bool $archiv ): array {
		global $wpdb;

		$von = sprintf( '%04d-01-01 00:00:00', $jahr );
		$bis = sprintf( '%04d-01-01 00:00:00', $jahr + 1 );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $archiv
			? $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE beginn >= %s AND beginn < %s AND archiviert_am IS NOT NULL AND geloescht_am IS NULL ORDER BY id', Hbaes_Reisekosten_Db::tabelle( 'reisen' ), $von, $bis ) )
			: $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE beginn >= %s AND beginn < %s AND archiviert_am IS NULL AND geloescht_am IS NULL AND status IN (%s, %s) ORDER BY id', Hbaes_Reisekosten_Db::tabelle( 'reisen' ), $von, $bis, self::ARCHIV_STATUS[0], self::ARCHIV_STATUS[1] ) );
		// phpcs:enable

		return array_map( 'intval', $ids );
	}

	/**
	 * Positionen einer Reise (fahrtkosten, uebernachtungen, spesen oder verpflegung). Spesen haben kein Datum.
	 *
	 * @param string $typ      Positionstyp.
	 * @param int    $reise_id Reise-ID.
	 * @return object[]
	 */
	public static function positionen( string $typ, int $reise_id ): array {
		global $wpdb;

		if ( ! self::ist_positionstyp( $typ, true ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				'spesen' === $typ ? 'SELECT * FROM %i WHERE reise_id = %d AND geloescht_am IS NULL ORDER BY id' : 'SELECT * FROM %i WHERE reise_id = %d AND geloescht_am IS NULL ORDER BY datum, id',
				Hbaes_Reisekosten_Db::tabelle( $typ ),
				$reise_id
			)
		);
	}

	/**
	 * Eine Position oder null.
	 *
	 * @param string $typ Positionstyp.
	 * @param int    $id  Positions-ID.
	 * @return object|null
	 */
	public static function position_holen( string $typ, int $id ): ?object {
		global $wpdb;

		if ( ! self::ist_positionstyp( $typ, true ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$position = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND geloescht_am IS NULL', Hbaes_Reisekosten_Db::tabelle( $typ ), $id ) );

		return $position ?: null;
	}

	/**
	 * Summen je Kategorie und gesamt.
	 *
	 * @param int $reise_id Reise-ID.
	 * @return array{fahrtkosten: float, verpflegung: float, uebernachtungen: float, spesen: float, gesamt: float}
	 */
	public static function summen( int $reise_id ): array {
		global $wpdb;

		$summen = array();
		foreach ( self::KOSTENARTEN as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$summen[ $typ ] = round(
				(float) $wpdb->get_var(
					$wpdb->prepare( 'SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = %d AND geloescht_am IS NULL', Hbaes_Reisekosten_Db::tabelle( $typ ), $reise_id )
				),
				2
			);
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
	public static function positionsname( string $typ ): string {
		return array(
			'fahrtkosten'     => __( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ),
			'uebernachtungen' => __( 'Übernachtung', 'hbaes-reisekostenabrechnung' ),
			'verpflegung'     => __( 'Verpflegung', 'hbaes-reisekostenabrechnung' ),
			'spesen'          => __( 'Spesen', 'hbaes-reisekostenabrechnung' ),
		)[ $typ ] ?? $typ;
	}

	/* ---------------------------------------------------------------------
	 * Reise anlegen, ändern, löschen
	 * ------------------------------------------------------------------ */

	/**
	 * Legt eine Reise als Entwurf an und erzeugt die Verpflegungstage.
	 *
	 * @param array<string, string> $eingabe     Formularwerte.
	 * @param int                   $benutzer_id Ersteller.
	 * @return int|WP_Error Neue Reise-ID.
	 */
	public static function anlegen( array $eingabe, int $benutzer_id ) {
		global $wpdb;

		if ( ! user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERFASSEN ) ) {
			return self::zugriff_verweigert( 'Reise anlegen', 0, $benutzer_id );
		}

		$kopf = self::kopf_validieren( $eingabe );
		if ( is_wp_error( $kopf ) ) {
			return $kopf;
		}

		$jetzt = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
			array_merge(
				$kopf,
				array(
					'benutzer_id'  => $benutzer_id,
					'status'       => Hbaes_Reisekosten_Status::ENTWURF,
					'erstellt_am'  => $jetzt,
					'geaendert_am' => $jetzt,
				)
			)
		);

		if ( false === $ok ) {
			return self::db_fehler( 'Die Reise konnte nicht gespeichert werden.' );
		}

		$id    = (int) $wpdb->insert_id;
		$reise = self::holen( $id );
		self::verpflegung_synchronisieren( $reise );

		Hbaes_Reisekosten_Log::info(
			'reise',
			sprintf( 'Reise #%d angelegt: %s (%s).', $id, $kopf['zweck'], $kopf['reiseziel'] ),
			array( 'reise_id' => $id ) + $kopf
		);

		return $id;
	}

	/**
	 * Ändert die Kopfdaten einer Reise (nur im Entwurf, nur Ersteller).
	 *
	 * @param int                   $id          Reise-ID.
	 * @param array<string, string> $eingabe     Formularwerte.
	 * @param int                   $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public static function aktualisieren( int $id, array $eingabe, int $benutzer_id ) {
		global $wpdb;

		$reise = self::holen( $id );
		if ( null === $reise ) {
			return self::nicht_gefunden();
		}
		if ( ! Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $benutzer_id ) ) {
			return self::zugriff_verweigert( 'Reise bearbeiten', $id, $benutzer_id );
		}

		$kopf = self::kopf_validieren( $eingabe );
		if ( is_wp_error( $kopf ) ) {
			return $kopf;
		}

		$zeitraum_geaendert = $kopf['beginn'] !== $reise->beginn || $kopf['ende'] !== $reise->ende;

		// Erfasste Positionen müssen im neuen Zeitraum liegen.
		if ( $zeitraum_geaendert ) {
			$ausserhalb = self::positionen_ausserhalb( $id, substr( $kopf['beginn'], 0, 10 ), substr( $kopf['ende'], 0, 10 ) );
			if ( ! empty( $ausserhalb ) ) {
				return new WP_Error(
					'rk_zeitraum',
					sprintf(
						/* translators: %s: Liste der Positionen. */
						__( 'Der neue Zeitraum ist nicht möglich, weil diese Positionen außerhalb liegen: %s. Bitte zuerst anpassen oder löschen.', 'hbaes-reisekostenabrechnung' ),
						implode( ', ', $ausserhalb )
					)
				);
			}
		}

		$aenderungen = self::unterschiede( $reise, $kopf, self::KOPF_FELDER );
		if ( empty( $aenderungen ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$anzahl = $wpdb->update(
			Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
			$kopf + array( 'geaendert_am' => current_time( 'mysql' ) ),
			array(
				'id'     => $id,
				'status' => Hbaes_Reisekosten_Status::ENTWURF,
			)
		);

		if ( 1 !== $anzahl ) {
			return self::konflikt();
		}

		if ( $zeitraum_geaendert ) {
			self::verpflegung_synchronisieren( self::holen( $id ) );
		}

		Hbaes_Reisekosten_Log::info(
			'reise',
			sprintf( 'Reise #%d geändert (%s).', $id, implode( ', ', array_keys( $aenderungen ) ) ),
			array(
				'reise_id'    => $id,
				'aenderungen' => $aenderungen,
			)
		);

		return true;
	}

	/**
	 * Löscht eine Reise samt Positionen und Belegen (nur im Entwurf, nur Ersteller).
	 *
	 * @param int $id          Reise-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public static function loeschen( int $id, int $benutzer_id ) {
		global $wpdb;

		$reise = self::holen( $id );
		if ( null === $reise ) {
			return self::nicht_gefunden();
		}
		if ( ! Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $benutzer_id ) ) {
			return self::zugriff_verweigert( 'Reise löschen', $id, $benutzer_id );
		}

		$summen = self::summen( $id );
		$belege = wp_list_pluck( Hbaes_Reisekosten_Belege::fuer_reise( $id ), 'dateiname_original' );

		// Soft-Delete: Reise, Positionen und Belege bekommen denselben Zeitpunkt. Daran erkennt
		// wiederherstellen(), was zusammengehört (vorher einzeln Gelöschtes bleibt gelöscht).
		// Der Zeitpunkt muss nach jedem früheren Einzel-Löschen liegen (z. B. in derselben Sekunde),
		// sonst kämen einzeln gelöschte Einträge beim Wiederherstellen mit zurück.
		$jetzt = current_time( 'mysql' );
		foreach ( array_merge( self::KOSTENARTEN, array( 'belege' ) ) as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$zuletzt = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(geloescht_am) FROM %i WHERE reise_id = %d', Hbaes_Reisekosten_Db::tabelle( $typ ), $id ) );
			if ( '' !== $zuletzt && $zuletzt >= $jetzt ) {
				$jetzt = gmdate( 'Y-m-d H:i:s', strtotime( $zuletzt . ' UTC' ) + 1 );
			}
		}
		foreach ( array_merge( self::KOSTENARTEN, array( 'belege' ) ) as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare( 'UPDATE %i SET geloescht_am = %s WHERE reise_id = %d AND geloescht_am IS NULL', Hbaes_Reisekosten_Db::tabelle( $typ ), $jetzt, $id )
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
			array(
				'geloescht_am'  => $jetzt,
				'geloescht_von' => $benutzer_id,
			),
			array( 'id' => $id ),
			array( '%s', '%d' ),
			array( '%d' )
		);

		Hbaes_Reisekosten_Log::info(
			'reise',
			sprintf( 'Reise #%d in den Papierkorb verschoben: %s (%s).', $id, $reise->zweck, $reise->reiseziel ),
			array(
				'reise_id' => $id,
				'zeitraum' => $reise->beginn . ' – ' . $reise->ende,
				'summen'   => $summen,
				'belege'   => $belege,
			)
		);

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Papierkorb (Soft-Delete)
	 * ------------------------------------------------------------------ */

	/**
	 * Nach so vielen Tagen im Papierkorb wird endgültig gelöscht (täglicher Cron).
	 */
	public const PAPIERKORB_TAGE = 30;

	/**
	 * Gelöschte Reisen, zuletzt gelöschte zuerst, jeweils mit der Summe der mitgelöschten Positionen.
	 *
	 * @return object[] Reisen mit zusätzlichem Feld summe.
	 */
	public static function papierkorb(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reisen = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE geloescht_am IS NOT NULL ORDER BY geloescht_am DESC, id DESC', self::tabelle_reisen() )
		);

		foreach ( (array) $reisen as $reise ) {
			$reise->summe = self::papierkorb_summe( $reise );
		}

		return (array) $reisen;
	}

	/**
	 * Summe der Positionen, die zusammen mit der Reise gelöscht wurden.
	 *
	 * @param object $reise Gelöschte Reise.
	 * @return float
	 */
	private static function papierkorb_summe( object $reise ): float {
		global $wpdb;

		$summe = 0.0;
		foreach ( self::KOSTENARTEN as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$summe += (float) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = %d AND geloescht_am = %s',
					Hbaes_Reisekosten_Db::tabelle( $typ ),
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
	public static function wiederherstellen( int $id, int $benutzer_id ) {
		global $wpdb;

		if ( ! Hbaes_Reisekosten_Status::darf_papierkorb( $benutzer_id ) ) {
			return self::zugriff_verweigert( 'Reise wiederherstellen', $id, $benutzer_id );
		}

		$reise = self::holen( $id, true );
		if ( null === $reise || null === $reise->geloescht_am ) {
			return self::nicht_gefunden();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( array_merge( self::KOSTENARTEN, array( 'belege' ) ) as $typ ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET geloescht_am = NULL WHERE reise_id = %d AND geloescht_am = %s',
					Hbaes_Reisekosten_Db::tabelle( $typ ),
					$id,
					$reise->geloescht_am
				)
			);
		}
		$anzahl = $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET geloescht_am = NULL, geloescht_von = NULL WHERE id = %d AND geloescht_am = %s', self::tabelle_reisen(), $id, $reise->geloescht_am )
		);
		// phpcs:enable

		if ( 1 !== $anzahl ) {
			Hbaes_Reisekosten_Log::fehler( 'datenbank', sprintf( 'Reise #%d konnte nicht wiederhergestellt werden.', $id ), array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Die Reise konnte nicht wiederhergestellt werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		Hbaes_Reisekosten_Log::info(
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
	public static function papierkorb_leeren( ?int $jetzt = null ): int {
		global $wpdb;

		// geloescht_am steht in lokaler Zeit (current_time), deshalb die Grenze ebenfalls lokal.
		$grenze = wp_date( 'Y-m-d H:i:s', ( $jetzt ?? time() ) - self::PAPIERKORB_TAGE * DAY_IN_SECONDS );
		$anzahl = 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reise_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE geloescht_am < %s', self::tabelle_reisen(), $grenze ) ) );

		foreach ( $reise_ids as $reise_id ) {
			$anzahl += Hbaes_Reisekosten_Belege::endgueltig_loeschen( 'reise_id = %d', array( $reise_id ) );
			foreach ( self::KOSTENARTEN as $typ ) {
				$anzahl += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE reise_id = %d', Hbaes_Reisekosten_Db::tabelle( $typ ), $reise_id ) );
			}
			$anzahl += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id = %d', self::tabelle_reisen(), $reise_id ) );
		}

		// Einzeln gelöschte Positionen und Belege von Reisen, die es noch gibt.
		$anzahl += Hbaes_Reisekosten_Belege::endgueltig_loeschen( 'geloescht_am < %s', array( $grenze ) );
		foreach ( self::KOSTENARTEN as $typ ) {
			$anzahl += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE geloescht_am < %s', Hbaes_Reisekosten_Db::tabelle( $typ ), $grenze ) );
		}
		// phpcs:enable

		if ( $anzahl > 0 ) {
			Hbaes_Reisekosten_Log::info(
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
	private static function tabelle_reisen(): string {
		return Hbaes_Reisekosten_Db::tabelle( 'reisen' );
	}

	/**
	 * Wechselt den Status einer Reise und setzt die zugehörigen Zeitstempel.
	 *
	 * @param int    $id          Reise-ID.
	 * @param string $neu         Ziel-Status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @param string $grund       Ablehnungsgrund (Pflicht bei „abgelehnt“).
	 * @return true|WP_Error
	 */
	public static function status_wechseln( int $id, string $neu, int $benutzer_id, string $grund = '' ) {
		global $wpdb;

		$reise = self::holen( $id );
		if ( null === $reise ) {
			return self::nicht_gefunden();
		}

		$alt = (string) $reise->status;
		if ( ! Hbaes_Reisekosten_Status::darf_wechseln( $reise, $neu, $benutzer_id ) ) {
			return self::zugriff_verweigert( sprintf( 'Statuswechsel %s → %s', $alt, $neu ), $id, $benutzer_id );
		}

		$grund = sanitize_textarea_field( $grund );
		if ( Hbaes_Reisekosten_Status::ABGELEHNT === $neu && '' === trim( $grund ) ) {
			return new WP_Error( 'rk_grund', __( 'Bitte einen Ablehnungsgrund angeben.', 'hbaes-reisekostenabrechnung' ) );
		}

		$jetzt  = current_time( 'mysql' );
		$felder = array(
			'status'       => $neu,
			'geaendert_am' => $jetzt,
		);

		switch ( $neu ) {
			case Hbaes_Reisekosten_Status::EINGEREICHT:
				$felder['eingereicht_am'] = $jetzt;
				break;
			case Hbaes_Reisekosten_Status::ENTWURF:
				$felder['eingereicht_am'] = null;
				break;
			case Hbaes_Reisekosten_Status::GENEHMIGT:
			case Hbaes_Reisekosten_Status::ABGELEHNT:
				$felder['entschieden_von'] = $benutzer_id;
				$felder['entschieden_am']  = $jetzt;
				$felder['ablehnungsgrund'] = Hbaes_Reisekosten_Status::ABGELEHNT === $neu ? $grund : null;
				break;
			case Hbaes_Reisekosten_Status::ERSTATTET:
				$felder['erstattet_von'] = $benutzer_id;
				$felder['erstattet_am']  = $jetzt;
				break;
		}

		// Nur wechseln, wenn der Status inzwischen nicht von jemand anderem geändert wurde.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$anzahl = $wpdb->update(
			Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
			$felder,
			array(
				'id'     => $id,
				'status' => $alt,
			)
		);

		if ( 1 !== $anzahl ) {
			return self::konflikt();
		}

		$bezeichnungen = Hbaes_Reisekosten_Status::bezeichnungen();
		$vorgang       = array(
			Hbaes_Reisekosten_Status::EINGEREICHT => 'eingereicht',
			Hbaes_Reisekosten_Status::ENTWURF     => 'zurückgezogen',
			Hbaes_Reisekosten_Status::GENEHMIGT   => 'genehmigt',
			Hbaes_Reisekosten_Status::ABGELEHNT   => 'abgelehnt',
			Hbaes_Reisekosten_Status::ERSTATTET   => 'erstattet',
		)[ $neu ] ?? $neu;

		Hbaes_Reisekosten_Log::info(
			'status',
			sprintf( 'Reise #%d %s (%s → %s).', $id, $vorgang, $bezeichnungen[ $alt ] ?? $alt, $bezeichnungen[ $neu ] ?? $neu ),
			array_filter(
				array(
					'reise_id'        => $id,
					'alt'             => $alt,
					'neu'             => $neu,
					'summe'           => self::summen( $id )['gesamt'],
					'ablehnungsgrund' => Hbaes_Reisekosten_Status::ABGELEHNT === $neu ? $grund : null,
				),
				static fn( $wert ) => null !== $wert
			)
		);

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Positionen
	 * ------------------------------------------------------------------ */

	/**
	 * Legt eine Fahrt-, Übernachtungs- oder Spesenposition an bzw. ändert sie.
	 *
	 * @param string                $typ         fahrtkosten, uebernachtungen oder spesen.
	 * @param int                   $reise_id    Reise-ID.
	 * @param array<string, string> $eingabe     Formularwerte.
	 * @param int                   $benutzer_id Handelnder Benutzer.
	 * @param int                   $position_id 0 = neu anlegen.
	 * @return int|WP_Error Positions-ID.
	 */
	public static function position_speichern( string $typ, int $reise_id, array $eingabe, int $benutzer_id, int $position_id = 0 ) {
		global $wpdb;

		if ( ! self::ist_positionstyp( $typ ) ) {
			return new WP_Error( 'rk_typ', __( 'Unbekannter Positionstyp.', 'hbaes-reisekostenabrechnung' ) );
		}

		$reise = self::holen( $reise_id );
		if ( null === $reise ) {
			return self::nicht_gefunden();
		}
		if ( ! Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $benutzer_id ) ) {
			return self::zugriff_verweigert( self::positionsname( $typ ) . ' speichern', $reise_id, $benutzer_id );
		}

		$alt = null;
		if ( $position_id > 0 ) {
			$alt = self::position_holen( $typ, $position_id );
			if ( null === $alt || (int) $alt->reise_id !== $reise_id ) {
				return self::nicht_gefunden();
			}
		}

		$daten = match ( $typ ) {
			'fahrtkosten' => self::fahrt_validieren( $eingabe, $reise ),
			'spesen'      => self::spesen_validieren( $eingabe, $reise ),
			default       => self::uebernachtung_validieren( $eingabe, $reise ),
		};
		if ( is_wp_error( $daten ) ) {
			return $daten;
		}

		$tabelle = Hbaes_Reisekosten_Db::tabelle( $typ );
		$name    = self::positionsname( $typ );

		if ( null === $alt ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			if ( false === $wpdb->insert( $tabelle, $daten + array( 'reise_id' => $reise_id ) ) ) {
				return self::db_fehler( 'Die Position konnte nicht gespeichert werden.' );
			}
			$position_id = (int) $wpdb->insert_id;

			Hbaes_Reisekosten_Log::info(
				'position',
				sprintf( '%s #%d zu Reise #%d hinzugefügt (%s €).', $name, $position_id, $reise_id, number_format( (float) $daten['betrag'], 2, ',', '.' ) ),
				array(
					'reise_id'    => $reise_id,
					'position_id' => $position_id,
					'typ'         => $typ,
				) + $daten
			);
		} else {
			$aenderungen = self::unterschiede( $alt, $daten, array_keys( $daten ) );
			if ( empty( $aenderungen ) ) {
				return $position_id;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( false === $wpdb->update( $tabelle, $daten, array( 'id' => $position_id ) ) ) {
				return self::db_fehler( 'Die Position konnte nicht gespeichert werden.' );
			}

			Hbaes_Reisekosten_Log::info(
				'position',
				sprintf( '%s #%d der Reise #%d geändert (%s).', $name, $position_id, $reise_id, implode( ', ', array_keys( $aenderungen ) ) ),
				array(
					'reise_id'    => $reise_id,
					'position_id' => $position_id,
					'typ'         => $typ,
					'aenderungen' => $aenderungen,
				)
			);
		}

		self::beruehren( $reise_id );

		return $position_id;
	}

	/**
	 * Löscht eine Fahrt-, Übernachtungs- oder Spesenposition.
	 *
	 * @param string $typ         fahrtkosten, uebernachtungen oder spesen.
	 * @param int    $reise_id    Reise-ID.
	 * @param int    $position_id Positions-ID.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public static function position_loeschen( string $typ, int $reise_id, int $position_id, int $benutzer_id ) {
		global $wpdb;

		if ( ! self::ist_positionstyp( $typ ) ) {
			return new WP_Error( 'rk_typ', __( 'Unbekannter Positionstyp.', 'hbaes-reisekostenabrechnung' ) );
		}

		$reise    = self::holen( $reise_id );
		$position = self::position_holen( $typ, $position_id );
		if ( null === $reise || null === $position || (int) $position->reise_id !== $reise_id ) {
			return self::nicht_gefunden();
		}
		if ( ! Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $benutzer_id ) ) {
			return self::zugriff_verweigert( self::positionsname( $typ ) . ' löschen', $reise_id, $benutzer_id );
		}

		// Soft-Delete, endgültig gelöscht wird nach der Frist im Papierkorb.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Hbaes_Reisekosten_Db::tabelle( $typ ), array( 'geloescht_am' => current_time( 'mysql' ) ), array( 'id' => $position_id ), array( '%s' ), array( '%d' ) );
		self::beruehren( $reise_id );

		Hbaes_Reisekosten_Log::info(
			'position',
			sprintf( '%s #%d der Reise #%d gelöscht (%s €).', self::positionsname( $typ ), $position_id, $reise_id, number_format( (float) $position->betrag, 2, ',', '.' ) ),
			array(
				'reise_id' => $reise_id,
				'typ'      => $typ,
				'position' => (array) $position,
			)
		);

		return true;
	}

	/**
	 * Speichert die gestellten Mahlzeiten und berechnet die Verpflegungstage neu.
	 *
	 * @param int                                $reise_id    Reise-ID.
	 * @param array<string, array<string, bool>> $auswahl     Datum => [fruehstueck, mittagessen, abendessen].
	 * @param int                                $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public static function mahlzeiten_speichern( int $reise_id, array $auswahl, int $benutzer_id ) {
		global $wpdb;

		$reise = self::holen( $reise_id );
		if ( null === $reise ) {
			return self::nicht_gefunden();
		}
		if ( ! Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $benutzer_id ) ) {
			return self::zugriff_verweigert( 'Mahlzeiten speichern', $reise_id, $benutzer_id );
		}

		$aenderungen = array();

		foreach ( self::positionen( 'verpflegung', $reise_id ) as $tag ) {
			$neu = array(
				'fruehstueck' => ! empty( $auswahl[ $tag->datum ]['fruehstueck'] ),
				'mittagessen' => ! empty( $auswahl[ $tag->datum ]['mittagessen'] ),
				'abendessen'  => ! empty( $auswahl[ $tag->datum ]['abendessen'] ),
			);
			$alt = array(
				'fruehstueck' => (bool) $tag->fruehstueck,
				'mittagessen' => (bool) $tag->mittagessen,
				'abendessen'  => (bool) $tag->abendessen,
			);

			if ( $neu === $alt ) {
				continue;
			}

			$pauschale = (float) $tag->pauschale;
			$kuerzung  = Hbaes_Reisekosten_Berechnung::kuerzung( $neu['fruehstueck'], $neu['mittagessen'], $neu['abendessen'], $pauschale );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				Hbaes_Reisekosten_Db::tabelle( 'verpflegung' ),
				array_map( 'intval', $neu ) + array(
					'kuerzung' => $kuerzung,
					'betrag'   => round( max( 0, $pauschale - $kuerzung ), 2 ),
				),
				array( 'id' => (int) $tag->id )
			);

			$aenderungen[ $tag->datum ] = array(
				'alt'        => array_keys( array_filter( $alt ) ),
				'neu'        => array_keys( array_filter( $neu ) ),
				'betrag_alt' => (float) $tag->betrag,
				'betrag_neu' => round( max( 0, $pauschale - $kuerzung ), 2 ),
			);
		}

		if ( ! empty( $aenderungen ) ) {
			self::beruehren( $reise_id );
			Hbaes_Reisekosten_Log::info(
				'position',
				sprintf( 'Gestellte Mahlzeiten der Reise #%d geändert (%d Tage).', $reise_id, count( $aenderungen ) ),
				array(
					'reise_id'    => $reise_id,
					'aenderungen' => $aenderungen,
				)
			);
		}

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Hilfen (auch für andere Klassen)
	 * ------------------------------------------------------------------ */

	/**
	 * Protokolliert einen verweigerten Zugriff und liefert den passenden Fehler.
	 *
	 * @param string               $aktion      Beschreibung der versuchten Aktion.
	 * @param int                  $reise_id    Betroffene Reise (0 = keine).
	 * @param int                  $benutzer_id Handelnder Benutzer.
	 * @param array<string, mixed> $kontext     Zusätzliche Angaben.
	 * @return WP_Error
	 */
	public static function zugriff_verweigert( string $aktion, int $reise_id, int $benutzer_id, array $kontext = array() ): WP_Error {
		Hbaes_Reisekosten_Log::warnung(
			'zugriff',
			sprintf( 'Zugriff verweigert: %s%s.', $aktion, $reise_id > 0 ? sprintf( ' (Reise #%d)', $reise_id ) : '' ),
			array(
				'reise_id'    => $reise_id,
				'benutzer_id' => $benutzer_id,
			) + $kontext
		);

		return new WP_Error(
			'rk_zugriff',
			__( 'Diese Aktion ist nicht erlaubt. Eingereichte und entschiedene Reisen können nicht mehr bearbeitet werden.', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Aktualisiert den Änderungszeitpunkt einer Reise.
	 *
	 * @param int $reise_id Reise-ID.
	 */
	public static function beruehren( int $reise_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Hbaes_Reisekosten_Db::tabelle( 'reisen' ), array( 'geaendert_am' => current_time( 'mysql' ) ), array( 'id' => $reise_id ) );
	}

	/**
	 * Wandelt eine Benutzereingabe (Komma oder Punkt) in eine Zahl um.
	 *
	 * @param mixed $wert Eingabe.
	 * @return float|null Null bei ungültiger Eingabe.
	 */
	public static function zahl( $wert ): ?float {
		$wert = str_replace( ',', '.', trim( (string) $wert ) );

		return is_numeric( $wert ) ? (float) $wert : null;
	}

	/* ---------------------------------------------------------------------
	 * Interna
	 * ------------------------------------------------------------------ */

	/**
	 * Prüft den Positionstyp.
	 *
	 * @param string $typ                Typ.
	 * @param bool   $verpflegung_erlaubt Verpflegung zulassen (nur lesend).
	 * @return bool
	 */
	private static function ist_positionstyp( string $typ, bool $verpflegung_erlaubt = false ): bool {
		return in_array( $typ, self::POSITIONEN, true ) || ( $verpflegung_erlaubt && 'verpflegung' === $typ );
	}

	/**
	 * Validiert und normalisiert die Kopfdaten.
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @return array<string, string>|WP_Error
	 */
	private static function kopf_validieren( array $eingabe ) {
		$kopf = array(
			'zweck'       => mb_substr( sanitize_text_field( (string) ( $eingabe['zweck'] ?? '' ) ), 0, 255 ),
			'reiseziel'   => mb_substr( sanitize_text_field( (string) ( $eingabe['reiseziel'] ?? '' ) ), 0, 255 ),
			'mitreisende' => mb_substr( sanitize_text_field( (string) ( $eingabe['mitreisende'] ?? '' ) ), 0, 255 ),
			'beginn'      => self::zeitpunkt( (string) ( $eingabe['beginn'] ?? '' ) ),
			'ende'        => self::zeitpunkt( (string) ( $eingabe['ende'] ?? '' ) ),
			'bemerkung'   => sanitize_textarea_field( (string) ( $eingabe['bemerkung'] ?? '' ) ),
		);

		$fehler = array();
		if ( '' === $kopf['zweck'] ) {
			$fehler[] = __( 'Bitte den Reisezweck angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( '' === $kopf['reiseziel'] ) {
			$fehler[] = __( 'Bitte das Reiseziel angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( null === $kopf['beginn'] || null === $kopf['ende'] ) {
			$fehler[] = __( 'Bitte Beginn und Ende mit Datum und Uhrzeit angeben.', 'hbaes-reisekostenabrechnung' );
		} elseif ( $kopf['ende'] <= $kopf['beginn'] ) {
			$fehler[] = __( 'Das Ende muss nach dem Beginn liegen.', 'hbaes-reisekostenabrechnung' );
		} elseif ( strtotime( $kopf['ende'] ) - strtotime( $kopf['beginn'] ) > self::MAX_TAGE * DAY_IN_SECONDS ) {
			/* translators: %d: Anzahl Tage. */
			$fehler[] = sprintf( __( 'Eine Reise darf höchstens %d Tage dauern.', 'hbaes-reisekostenabrechnung' ), self::MAX_TAGE );
		}

		if ( ! empty( $fehler ) ) {
			return new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
		}

		// Dauer wird mitgespeichert, damit sie in der Datenbank auswertbar ist.
		$kopf['dauer_minuten'] = Hbaes_Reisekosten_Berechnung::dauer_minuten( $kopf['beginn'], $kopf['ende'] );

		return $kopf;
	}

	/**
	 * Validiert eine Fahrtkostenposition.
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @param object                $reise   Reise.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function fahrt_validieren( array $eingabe, object $reise ) {
		$fehler         = array();
		$datum          = self::datum_im_zeitraum( (string) ( $eingabe['datum'] ?? '' ), $reise );
		$verkehrsmittel = sanitize_key( (string) ( $eingabe['verkehrsmittel'] ?? '' ) );
		$strecke        = mb_substr( sanitize_text_field( (string) ( $eingabe['strecke'] ?? '' ) ), 0, 255 );
		$beleg_id       = self::beleg_pruefen( $eingabe['beleg_id'] ?? 0, (int) $reise->id );

		if ( null === $datum ) {
			$fehler[] = __( 'Das Datum muss innerhalb des Reisezeitraums liegen.', 'hbaes-reisekostenabrechnung' );
		}
		if ( ! array_key_exists( $verkehrsmittel, Hbaes_Reisekosten_Berechnung::verkehrsmittel() ) ) {
			$fehler[] = __( 'Bitte ein Verkehrsmittel wählen.', 'hbaes-reisekostenabrechnung' );
		}
		if ( '' === $strecke ) {
			$fehler[] = __( 'Bitte die Strecke angeben (z. B. „Linz – München“).', 'hbaes-reisekostenabrechnung' );
		}
		if ( is_wp_error( $beleg_id ) ) {
			$fehler[] = $beleg_id->get_error_message();
		}

		$daten = array(
			'datum'          => $datum,
			'verkehrsmittel' => $verkehrsmittel,
			'strecke'        => $strecke,
			'kilometer'      => null,
			'km_satz'        => null,
			'betrag'         => 0.0,
			'beleg_id'       => is_wp_error( $beleg_id ) ? null : $beleg_id,
		);

		if ( Hbaes_Reisekosten_Berechnung::ist_km_abrechnung( $verkehrsmittel ) ) {
			$km = self::zahl( $eingabe['kilometer'] ?? '' );
			if ( null === $km || $km <= 0 || $km > 100000 ) {
				$fehler[] = __( 'Bitte die gefahrenen Kilometer angeben.', 'hbaes-reisekostenabrechnung' );
			} else {
				$daten['kilometer'] = round( $km, 1 );
				$daten              = array_merge( $daten, Hbaes_Reisekosten_Berechnung::kilometergeld( $verkehrsmittel, $daten['kilometer'] ) );
			}
		} else {
			$betrag = self::zahl( $eingabe['betrag'] ?? '' );
			if ( null === $betrag || $betrag <= 0 || $betrag > 1000000 ) {
				$fehler[] = __( 'Bitte den Betrag laut Beleg angeben.', 'hbaes-reisekostenabrechnung' );
			} else {
				$daten['betrag'] = round( $betrag, 2 );
			}
		}

		return empty( $fehler ) ? $daten : new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
	}

	/**
	 * Validiert eine Übernachtungsposition.
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @param object                $reise   Reise.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function uebernachtung_validieren( array $eingabe, object $reise ) {
		$fehler     = array();
		$datum      = self::datum_im_zeitraum( (string) ( $eingabe['datum'] ?? '' ), $reise );
		$naechte    = absint( $eingabe['naechte'] ?? 0 );
		$unterkunft = mb_substr( sanitize_text_field( (string) ( $eingabe['unterkunft'] ?? '' ) ), 0, 255 );
		$betrag     = self::zahl( $eingabe['betrag'] ?? '' );
		$beleg_id   = self::beleg_pruefen( $eingabe['beleg_id'] ?? 0, (int) $reise->id );

		if ( null === $datum ) {
			$fehler[] = __( 'Das Anreisedatum muss innerhalb des Reisezeitraums liegen.', 'hbaes-reisekostenabrechnung' );
		}
		if ( $naechte < 1 ) {
			$fehler[] = __( 'Bitte die Anzahl der Nächte angeben.', 'hbaes-reisekostenabrechnung' );
		} elseif ( null !== $datum && gmdate( 'Y-m-d', strtotime( $datum . ' UTC' ) + $naechte * DAY_IN_SECONDS ) > substr( $reise->ende, 0, 10 ) ) {
			$fehler[] = __( 'Die Übernachtung reicht über das Reiseende hinaus.', 'hbaes-reisekostenabrechnung' );
		}
		if ( '' === $unterkunft ) {
			$fehler[] = __( 'Bitte die Unterkunft angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( null === $betrag || $betrag < 0 || $betrag > 1000000 ) {
			$fehler[] = __( 'Bitte den Betrag laut Rechnung angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( is_wp_error( $beleg_id ) ) {
			$fehler[] = $beleg_id->get_error_message();
		}

		if ( ! empty( $fehler ) ) {
			return new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
		}

		return array(
			'datum'                 => $datum,
			'naechte'               => $naechte,
			'unterkunft'            => $unterkunft,
			'betrag'                => round( (float) $betrag, 2 ),
			'fruehstueck_inklusive' => empty( $eingabe['fruehstueck_inklusive'] ) ? 0 : 1,
			'beleg_id'              => $beleg_id,
		);
	}

	/**
	 * Validiert eine Spesenposition (Spesenart als Freitext, z. B. Startgeld; Beleg optional).
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @param object                $reise   Reise.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function spesen_validieren( array $eingabe, object $reise ) {
		$fehler    = array();
		$spesenart = mb_substr( sanitize_text_field( (string) ( $eingabe['spesenart'] ?? '' ) ), 0, 255 );
		$betrag    = self::zahl( $eingabe['betrag'] ?? '' );
		$beleg_id  = self::beleg_pruefen( $eingabe['beleg_id'] ?? 0, (int) $reise->id );

		if ( '' === $spesenart ) {
			$fehler[] = __( 'Bitte die Spesenart angeben (z. B. Startgeld).', 'hbaes-reisekostenabrechnung' );
		}
		if ( null === $betrag || $betrag <= 0 || $betrag > 1000000 ) {
			$fehler[] = __( 'Bitte den Betrag der Spesen angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( is_wp_error( $beleg_id ) ) {
			$fehler[] = $beleg_id->get_error_message();
		}

		if ( ! empty( $fehler ) ) {
			return new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
		}

		return array(
			'spesenart' => $spesenart,
			'betrag'    => round( $betrag, 2 ),
			'beleg_id'  => $beleg_id,
		);
	}

	/**
	 * Erzeugt bzw. aktualisiert die Verpflegungstage passend zum Reisezeitraum.
	 * Bereits markierte Mahlzeiten bleiben für weiterhin enthaltene Tage erhalten.
	 *
	 * @param object $reise Reise.
	 */
	private static function verpflegung_synchronisieren( object $reise ): void {
		global $wpdb;

		$tabelle = Hbaes_Reisekosten_Db::tabelle( 'verpflegung' );
		$soll    = Hbaes_Reisekosten_Berechnung::verpflegungstage( $reise->beginn, $reise->ende );
		$ist     = array();

		foreach ( self::positionen( 'verpflegung', (int) $reise->id ) as $tag ) {
			if ( isset( $soll[ $tag->datum ] ) ) {
				$ist[ $tag->datum ] = $tag;
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $tabelle, array( 'geloescht_am' => current_time( 'mysql' ) ), array( 'id' => (int) $tag->id ), array( '%s' ), array( '%d' ) );
			}
		}

		foreach ( $soll as $datum => $tag ) {
			$vorhanden = $ist[ $datum ] ?? null;
			$kuerzung  = Hbaes_Reisekosten_Berechnung::kuerzung(
				$vorhanden && $vorhanden->fruehstueck,
				$vorhanden && $vorhanden->mittagessen,
				$vorhanden && $vorhanden->abendessen,
				$tag['pauschale']
			);
			$werte     = array(
				'tagesart'  => $tag['tagesart'],
				'pauschale' => $tag['pauschale'],
				'kuerzung'  => $kuerzung,
				'betrag'    => round( max( 0, $tag['pauschale'] - $kuerzung ), 2 ),
			);

			// Ein früher entfernter Tag liegt noch im Papierkorb (eindeutiger Schlüssel reise_id + datum):
			// wiederbeleben statt neu anlegen, ohne die alten Mahlzeiten.
			$geloescht = $vorhanden ? 0 : (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare( 'SELECT id FROM %i WHERE reise_id = %d AND datum = %s AND geloescht_am IS NOT NULL', $tabelle, (int) $reise->id, $datum )
			);

			if ( $vorhanden ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $tabelle, $werte, array( 'id' => (int) $vorhanden->id ) );
			} elseif ( $geloescht > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$tabelle,
					$werte + array(
						'fruehstueck'  => 0,
						'mittagessen'  => 0,
						'abendessen'   => 0,
						'geloescht_am' => null,
					),
					array( 'id' => $geloescht )
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$tabelle,
					$werte + array(
						'reise_id' => (int) $reise->id,
						'datum'    => $datum,
					)
				);
			}
		}
	}

	/**
	 * Positionen, die außerhalb eines Zeitraums liegen (für die Fehlermeldung).
	 *
	 * @param int    $reise_id Reise-ID.
	 * @param string $von      Y-m-d.
	 * @param string $bis      Y-m-d.
	 * @return string[]
	 */
	private static function positionen_ausserhalb( int $reise_id, string $von, string $bis ): array {
		$liste = array();

		foreach ( self::positionen( 'fahrtkosten', $reise_id ) as $fahrt ) {
			if ( $fahrt->datum < $von || $fahrt->datum > $bis ) {
				$liste[] = sprintf( 'Fahrt am %s', mysql2date( 'd.m.Y', $fahrt->datum ) );
			}
		}

		foreach ( self::positionen( 'uebernachtungen', $reise_id ) as $nacht ) {
			$abreise = gmdate( 'Y-m-d', strtotime( $nacht->datum . ' UTC' ) + (int) $nacht->naechte * DAY_IN_SECONDS );
			if ( $nacht->datum < $von || $abreise > $bis ) {
				$liste[] = sprintf( 'Übernachtung ab %s', mysql2date( 'd.m.Y', $nacht->datum ) );
			}
		}

		return $liste;
	}

	/**
	 * Wandelt eine Zeitangabe (datetime-local oder MySQL) in „Y-m-d H:i:s“ um.
	 *
	 * @param string $wert Eingabe.
	 * @return string|null
	 */
	private static function zeitpunkt( string $wert ): ?string {
		foreach ( array( 'Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $format ) {
			$zeit = DateTimeImmutable::createFromFormat( '!' . $format, trim( $wert ), wp_timezone() );
			if ( $zeit && $zeit->format( $format ) === trim( $wert ) ) {
				return $zeit->format( 'Y-m-d H:i:s' );
			}
		}

		return null;
	}

	/**
	 * Prüft ein Datum (Y-m-d) gegen den Reisezeitraum.
	 *
	 * @param string $wert  Eingabe.
	 * @param object $reise Reise.
	 * @return string|null Datum oder null.
	 */
	private static function datum_im_zeitraum( string $wert, object $reise ): ?string {
		$datum = DateTimeImmutable::createFromFormat( '!Y-m-d', trim( $wert ) );
		if ( ! $datum || $datum->format( 'Y-m-d' ) !== trim( $wert ) ) {
			return null;
		}

		$wert = $datum->format( 'Y-m-d' );

		return ( $wert >= substr( $reise->beginn, 0, 10 ) && $wert <= substr( $reise->ende, 0, 10 ) ) ? $wert : null;
	}

	/**
	 * Prüft, ob ein Beleg zur Reise gehört.
	 *
	 * @param mixed $wert     Beleg-ID aus dem Formular (0/leer = kein Beleg).
	 * @param int   $reise_id Reise-ID.
	 * @return int|null|WP_Error
	 */
	private static function beleg_pruefen( $wert, int $reise_id ) {
		$beleg_id = absint( $wert );
		if ( 0 === $beleg_id ) {
			return null;
		}

		$beleg = Hbaes_Reisekosten_Belege::holen( $beleg_id );
		if ( null === $beleg || (int) $beleg->reise_id !== $reise_id ) {
			return new WP_Error( 'rk_beleg', __( 'Der gewählte Beleg gehört nicht zu dieser Reise.', 'hbaes-reisekostenabrechnung' ) );
		}

		return $beleg_id;
	}

	/**
	 * Vergleicht gespeicherte und neue Werte.
	 *
	 * @param object               $alt    Gespeicherter Datensatz.
	 * @param array<string, mixed> $neu    Neue Werte.
	 * @param string[]             $felder Zu vergleichende Felder.
	 * @return array<string, array{alt: mixed, neu: mixed}>
	 */
	private static function unterschiede( object $alt, array $neu, array $felder ): array {
		$unterschiede = array();

		foreach ( $felder as $feld ) {
			$vorher  = $alt->$feld ?? null;
			$nachher = $neu[ $feld ] ?? null;

			// Zahlen numerisch vergleichen („78.00“ aus der DB entspricht 78.0).
			$gleich = ( is_numeric( $vorher ) && is_numeric( $nachher ) )
				? abs( (float) $vorher - (float) $nachher ) < 0.001
				: (string) $vorher === (string) $nachher;

			if ( ! $gleich ) {
				$unterschiede[ $feld ] = array(
					'alt' => $vorher,
					'neu' => $nachher,
				);
			}
		}

		return $unterschiede;
	}

	/**
	 * Fehler „nicht gefunden“.
	 *
	 * @return WP_Error
	 */
	private static function nicht_gefunden(): WP_Error {
		return new WP_Error( 'rk_nicht_gefunden', __( 'Die Reise oder Position wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * Fehler bei gleichzeitiger Änderung.
	 *
	 * @return WP_Error
	 */
	private static function konflikt(): WP_Error {
		return new WP_Error( 'rk_konflikt', __( 'Die Reise wurde inzwischen geändert. Bitte die Seite neu laden.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * Datenbankfehler protokollieren.
	 *
	 * @param string $text Meldung.
	 * @return WP_Error
	 */
	private static function db_fehler( string $text ): WP_Error {
		global $wpdb;

		Hbaes_Reisekosten_Log::fehler( 'datenbank', $text, array( 'fehler' => $wpdb->last_error ) );

		return new WP_Error( 'rk_datenbank', $text );
	}
}
