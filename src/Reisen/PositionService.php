<?php
/**
 * Fahrten, Übernachtungen und Spesen speichern bzw. löschen, gestellte Mahlzeiten erfassen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fahrten, Übernachtungen und Spesen speichern bzw. löschen, gestellte Mahlzeiten erfassen.
 */
final class PositionService {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank       $db          Datenbankzugriff.
	 * @param Log             $log         Protokoll.
	 * @param Berechtigungen  $rechte      Rechteprüfung.
	 * @param Berechnung      $berechnung  Pauschalen, Kürzungen, km-Geld, Dauer.
	 * @param ReiseRepository $reisen      Lesezugriff auf Reisen und Positionen.
	 * @param Fehler          $fehler      Fehlermeldungen der Fachlogik.
	 * @param Validierung     $validierung Prüfung der Eingaben.
	 * @param Saetze          $saetze      Einstellungen (abgerechnete Kostenarten).
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly Berechnung $berechnung,
		private readonly ReiseRepository $reisen,
		private readonly Fehler $fehler,
		private readonly Validierung $validierung,
		private readonly Saetze $saetze,
	) {}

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
	public function position_speichern( string $typ, int $reise_id, array $eingabe, int $benutzer_id, int $position_id = 0 ) {
		$wpdb = $this->db->wpdb;

		if ( ! $this->reisen->ist_positionstyp( $typ ) ) {
			return new WP_Error( 'rk_typ', __( 'Unbekannter Positionstyp.', 'hbaes-reisekostenabrechnung' ) );
		}

		$reise = $this->reisen->holen( $reise_id );
		if ( null === $reise ) {
			return $this->fehler->nicht_gefunden();
		}
		if ( ! $this->rechte->darf_bearbeiten( $reise, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( $this->reisen->positionsname( $typ ) . ' speichern', $reise_id, $benutzer_id );
		}
		if ( 'uebernachtungen' === $typ && ! $this->saetze->uebernachtungen_abrechnen( Berechtigungen::mandant_von( $reise ) ) ) {
			return new WP_Error( 'rk_kostenart', __( 'Übernachtungskosten werden nicht abgerechnet (Einstellung).', 'hbaes-reisekostenabrechnung' ) );
		}

		$alt = null;
		if ( $position_id > 0 ) {
			$alt = $this->reisen->position_holen( $typ, $position_id );
			if ( null === $alt || (int) $alt->reise_id !== $reise_id ) {
				return $this->fehler->nicht_gefunden();
			}
		}

		$daten = match ( $typ ) {
			'fahrtkosten' => $this->validierung->fahrt_validieren( $eingabe, $reise ),
			'spesen'      => $this->validierung->spesen_validieren( $eingabe, $reise ),
			default       => $this->validierung->uebernachtung_validieren( $eingabe, $reise ),
		};
		if ( is_wp_error( $daten ) ) {
			return $daten;
		}

		$tabelle = $this->db->tabelle( $typ );
		$name    = $this->reisen->positionsname( $typ );

		if ( null === $alt ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			if ( false === $wpdb->insert( $tabelle, $daten + array( 'reise_id' => $reise_id ) ) ) {
				return $this->fehler->db_fehler( 'Die Position konnte nicht gespeichert werden.' );
			}
			$position_id = (int) $wpdb->insert_id;

			$this->log->info(
				'position',
				sprintf( '%s #%d zu Reise #%d hinzugefügt (%s €).', $name, $position_id, $reise_id, number_format( (float) $daten['betrag'], 2, ',', '.' ) ),
				array(
					'reise_id'    => $reise_id,
					'position_id' => $position_id,
					'typ'         => $typ,
				) + $daten
			);
		} else {
			$aenderungen = $this->validierung->unterschiede( $alt, $daten, array_keys( $daten ) );
			if ( empty( $aenderungen ) ) {
				return $position_id;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( false === $wpdb->update( $tabelle, $daten, array( 'id' => $position_id ) ) ) {
				return $this->fehler->db_fehler( 'Die Position konnte nicht gespeichert werden.' );
			}

			$this->log->info(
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

		$this->reisen->beruehren( $reise_id );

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
	public function position_loeschen( string $typ, int $reise_id, int $position_id, int $benutzer_id ) {
		$wpdb = $this->db->wpdb;

		if ( ! $this->reisen->ist_positionstyp( $typ ) ) {
			return new WP_Error( 'rk_typ', __( 'Unbekannter Positionstyp.', 'hbaes-reisekostenabrechnung' ) );
		}

		$reise    = $this->reisen->holen( $reise_id );
		$position = $this->reisen->position_holen( $typ, $position_id );
		if ( null === $reise || null === $position || (int) $position->reise_id !== $reise_id ) {
			return $this->fehler->nicht_gefunden();
		}
		if ( ! $this->rechte->darf_bearbeiten( $reise, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( $this->reisen->positionsname( $typ ) . ' löschen', $reise_id, $benutzer_id );
		}

		// Soft-Delete, endgültig gelöscht wird nach der Frist im Papierkorb.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $this->db->tabelle( $typ ), array( 'geloescht_am' => current_time( 'mysql' ) ), array( 'id' => $position_id ), array( '%s' ), array( '%d' ) );
		$this->reisen->beruehren( $reise_id );

		$this->log->info(
			'position',
			sprintf( '%s #%d der Reise #%d gelöscht (%s €).', $this->reisen->positionsname( $typ ), $position_id, $reise_id, number_format( (float) $position->betrag, 2, ',', '.' ) ),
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
	public function mahlzeiten_speichern( int $reise_id, array $auswahl, int $benutzer_id ) {
		$wpdb = $this->db->wpdb;

		$reise = $this->reisen->holen( $reise_id );
		if ( null === $reise ) {
			return $this->fehler->nicht_gefunden();
		}
		if ( ! $this->rechte->darf_bearbeiten( $reise, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( 'Mahlzeiten speichern', $reise_id, $benutzer_id );
		}
		if ( ! $this->saetze->verpflegung_abrechnen( Berechtigungen::mandant_von( $reise ) ) ) {
			return new WP_Error( 'rk_kostenart', __( 'Verpflegungsmehraufwand wird nicht abgerechnet (Einstellung).', 'hbaes-reisekostenabrechnung' ) );
		}

		$aenderungen = array();

		foreach ( $this->reisen->positionen( 'verpflegung', $reise_id ) as $tag ) {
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
			$kuerzung  = $this->berechnung->kuerzung( $neu['fruehstueck'], $neu['mittagessen'], $neu['abendessen'], $pauschale, Berechtigungen::mandant_von( $reise ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$this->db->tabelle( 'verpflegung' ),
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
			$this->reisen->beruehren( $reise_id );
			$this->log->info(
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
}
