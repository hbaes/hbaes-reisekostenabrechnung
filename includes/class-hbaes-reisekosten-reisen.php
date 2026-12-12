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
	public const POSITIONEN = array( 'fahrtkosten', 'uebernachtungen' );

	/**
	 * Maximale Reisedauer in Tagen.
	 */
	public const MAX_TAGE = 90;

	/**
	 * Felder der Reise, die über das Formular geändert werden.
	 */
	private const KOPF_FELDER = array( 'zweck', 'reiseziel', 'beginn', 'ende', 'bemerkung' );

	/* ---------------------------------------------------------------------
	 * Lesen
	 * ------------------------------------------------------------------ */

	/**
	 * Eine Reise oder null.
	 *
	 * @param int $id Reise-ID.
	 * @return object|null
	 */
	public static function holen( int $id ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reise = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Hbaes_Reisekosten_Db::tabelle( 'reisen' ), $id ) );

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
				'SELECT * FROM %i WHERE benutzer_id = %d ORDER BY beginn DESC, id DESC',
				Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
				$benutzer_id
			)
		);
	}

	/**
	 * Reisen anderer Benutzer in bestimmten Status (für Genehmiger und Abrechnung).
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
				"SELECT * FROM %i WHERE status IN ( $platzhalter ) AND benutzer_id <> %d ORDER BY %i $richtung, id $richtung LIMIT %d",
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
				'SELECT COUNT(*) FROM %i WHERE status = %s AND benutzer_id <> %d',
				Hbaes_Reisekosten_Db::tabelle( 'reisen' ),
				$status,
				$ausser_benutzer
			)
		);
	}

	/**
	 * Positionen einer Reise (fahrtkosten, uebernachtungen oder verpflegung).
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
			$wpdb->prepare( 'SELECT * FROM %i WHERE reise_id = %d ORDER BY datum, id', Hbaes_Reisekosten_Db::tabelle( $typ ), $reise_id )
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
		$position = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Hbaes_Reisekosten_Db::tabelle( $typ ), $id ) );

		return $position ?: null;
	}

	/**
	 * Summen je Kategorie und gesamt.
	 *
	 * @param int $reise_id Reise-ID.
	 * @return array{fahrtkosten: float, verpflegung: float, uebernachtungen: float, gesamt: float}
	 */
	public static function summen( int $reise_id ): array {
		global $wpdb;

		$summen = array();
		foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen' ) as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$summen[ $typ ] = round(
				(float) $wpdb->get_var(
					$wpdb->prepare( 'SELECT COALESCE(SUM(betrag), 0) FROM %i WHERE reise_id = %d', Hbaes_Reisekosten_Db::tabelle( $typ ), $reise_id )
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
		$belege = Hbaes_Reisekosten_Belege::alle_loeschen( $id );

		foreach ( array( 'fahrtkosten', 'verpflegung', 'uebernachtungen' ) as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( Hbaes_Reisekosten_Db::tabelle( $typ ), array( 'reise_id' => $id ), array( '%d' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( Hbaes_Reisekosten_Db::tabelle( 'reisen' ), array( 'id' => $id ), array( '%d' ) );

		Hbaes_Reisekosten_Log::info(
			'reise',
			sprintf( 'Reise #%d gelöscht: %s (%s).', $id, $reise->zweck, $reise->reiseziel ),
			array(
				'reise_id' => $id,
				'zeitraum' => $reise->beginn . ' – ' . $reise->ende,
				'summen'   => $summen,
				'belege'   => $belege,
			)
		);

		return true;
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
	 * Legt eine Fahrt- oder Übernachtungsposition an bzw. ändert sie.
	 *
	 * @param string                $typ         fahrtkosten oder uebernachtungen.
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

		$daten = 'fahrtkosten' === $typ
			? self::fahrt_validieren( $eingabe, $reise )
			: self::uebernachtung_validieren( $eingabe, $reise );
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
	 * Löscht eine Fahrt- oder Übernachtungsposition.
	 *
	 * @param string $typ         fahrtkosten oder uebernachtungen.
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

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( Hbaes_Reisekosten_Db::tabelle( $typ ), array( 'id' => $position_id ), array( '%d' ) );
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
			'zweck'     => mb_substr( sanitize_text_field( (string) ( $eingabe['zweck'] ?? '' ) ), 0, 255 ),
			'reiseziel' => mb_substr( sanitize_text_field( (string) ( $eingabe['reiseziel'] ?? '' ) ), 0, 255 ),
			'beginn'    => self::zeitpunkt( (string) ( $eingabe['beginn'] ?? '' ) ),
			'ende'      => self::zeitpunkt( (string) ( $eingabe['ende'] ?? '' ) ),
			'bemerkung' => sanitize_textarea_field( (string) ( $eingabe['bemerkung'] ?? '' ) ),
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
				$wpdb->delete( $tabelle, array( 'id' => (int) $tag->id ), array( '%d' ) );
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

			if ( $vorhanden ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $tabelle, $werte, array( 'id' => (int) $vorhanden->id ) );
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
