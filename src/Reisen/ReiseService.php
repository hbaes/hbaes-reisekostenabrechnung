<?php
/**
 * Anlegen, Ändern, Löschen und Statuswechsel von Reisen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Belege\BelegRepository;
use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anlegen, Ändern, Löschen und Statuswechsel von Reisen.
 *
 * Jede Methode prüft die Rechte über Berechtigungen, protokolliert die Änderung und liefert bei Fehlern ein WP_Error.
 * Statuswechsel laufen mit WHERE status = <alt> gegen parallele Änderungen.
 */
final class ReiseService {

	/**
	 * Felder der Reise, die über das Formular geändert werden.
	 */
	private const KOPF_FELDER = array( 'zweck', 'reiseziel', 'mitreisende', 'beginn', 'ende', 'bemerkung' );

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
	 * @param BelegRepository $belege      Lesezugriff auf Belege.
	 * @param Saetze          $saetze      Sätze und Einstellungen.
	 * @param Kontext           $kontext     Aktiver Mandant.
	 * @param MandantRepository $mandanten   Mandanten.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly Berechnung $berechnung,
		private readonly ReiseRepository $reisen,
		private readonly Fehler $fehler,
		private readonly Validierung $validierung,
		private readonly BelegRepository $belege,
		private readonly Saetze $saetze,
		private readonly Kontext $kontext,
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Legt eine Reise als Entwurf an und erzeugt die Verpflegungstage.
	 *
	 * Der Mandant kommt aus `mandant_id` in der Eingabe (Block, Formular), sonst gilt der aktive Mandant des Benutzers.
	 *
	 * @param array<string, string> $eingabe     Formularwerte.
	 * @param int                   $benutzer_id Ersteller.
	 * @return int|WP_Error Neue Reise-ID.
	 */
	public function anlegen( array $eingabe, int $benutzer_id ) {
		$wpdb = $this->db->wpdb;

		$mandant = absint( $eingabe['mandant_id'] ?? 0 );
		$mandant = $mandant > 0 ? $mandant : $this->kontext->aktiv( $benutzer_id );

		if ( ! $this->mandanten->existiert( $mandant ) || ! $this->rechte->kann( $benutzer_id, Rollen::CAP_ERFASSEN, $mandant ) ) {
			return $this->fehler->zugriff_verweigert( 'Reise anlegen', 0, $benutzer_id );
		}

		$kopf = $this->validierung->kopf_validieren( $eingabe );
		if ( is_wp_error( $kopf ) ) {
			return $kopf;
		}

		$jetzt = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			$this->db->tabelle( 'reisen' ),
			array_merge(
				$kopf,
				array(
					'mandant_id'   => $mandant,
					'benutzer_id'  => $benutzer_id,
					'status'       => Status::ENTWURF,
					'erstellt_am'  => $jetzt,
					'geaendert_am' => $jetzt,
				)
			)
		);

		if ( false === $ok ) {
			return $this->fehler->db_fehler( 'Die Reise konnte nicht gespeichert werden.' );
		}

		$id    = (int) $wpdb->insert_id;
		$reise = $this->reisen->holen( $id );
		$this->verpflegung_synchronisieren( $reise );

		$this->log->info(
			'reise',
			sprintf( 'Reise #%d angelegt: %s (%s).', $id, $kopf['zweck'], $kopf['reiseziel'] ),
			array(
				'reise_id'   => $id,
				'mandant_id' => $mandant,
			) + $kopf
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
	public function aktualisieren( int $id, array $eingabe, int $benutzer_id ) {
		$wpdb = $this->db->wpdb;

		$reise = $this->reisen->holen( $id );
		if ( null === $reise ) {
			return $this->fehler->nicht_gefunden();
		}
		if ( ! $this->rechte->darf_bearbeiten( $reise, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( 'Reise bearbeiten', $id, $benutzer_id );
		}

		$kopf = $this->validierung->kopf_validieren( $eingabe );
		if ( is_wp_error( $kopf ) ) {
			return $kopf;
		}

		$zeitraum_geaendert = $kopf['beginn'] !== $reise->beginn || $kopf['ende'] !== $reise->ende;

		// Erfasste Positionen müssen im neuen Zeitraum liegen.
		if ( $zeitraum_geaendert ) {
			$ausserhalb = $this->positionen_ausserhalb( $id, substr( $kopf['beginn'], 0, 10 ), substr( $kopf['ende'], 0, 10 ), Berechtigungen::mandant_von( $reise ) );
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

		$aenderungen = $this->validierung->unterschiede( $reise, $kopf, self::KOPF_FELDER );
		if ( empty( $aenderungen ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$anzahl = $wpdb->update(
			$this->db->tabelle( 'reisen' ),
			$kopf + array( 'geaendert_am' => current_time( 'mysql' ) ),
			array(
				'id'     => $id,
				'status' => Status::ENTWURF,
			)
		);

		if ( 1 !== $anzahl ) {
			return $this->fehler->konflikt();
		}

		if ( $zeitraum_geaendert ) {
			$this->verpflegung_synchronisieren( $this->reisen->holen( $id ) );
		}

		$this->log->info(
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
	public function loeschen( int $id, int $benutzer_id ) {
		$wpdb = $this->db->wpdb;

		$reise = $this->reisen->holen( $id );
		if ( null === $reise ) {
			return $this->fehler->nicht_gefunden();
		}
		if ( ! $this->rechte->darf_bearbeiten( $reise, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( 'Reise löschen', $id, $benutzer_id );
		}

		$summen = $this->reisen->summen( $id );
		$belege = wp_list_pluck( $this->belege->fuer_reise( $id ), 'dateiname_original' );

		// Soft-Delete: Reise, Positionen und Belege bekommen denselben Zeitpunkt. Daran erkennt
		// wiederherstellen(), was zusammengehört (vorher einzeln Gelöschtes bleibt gelöscht).
		// Der Zeitpunkt muss nach jedem früheren Einzel-Löschen liegen (z. B. in derselben Sekunde),
		// sonst kämen einzeln gelöschte Einträge beim Wiederherstellen mit zurück.
		$jetzt = current_time( 'mysql' );
		foreach ( array_merge( ReiseRepository::KOSTENARTEN, array( 'belege' ) ) as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$zuletzt = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(geloescht_am) FROM %i WHERE reise_id = %d', $this->db->tabelle( $typ ), $id ) );
			if ( '' !== $zuletzt && $zuletzt >= $jetzt ) {
				$jetzt = gmdate( 'Y-m-d H:i:s', strtotime( $zuletzt . ' UTC' ) + 1 );
			}
		}
		foreach ( array_merge( ReiseRepository::KOSTENARTEN, array( 'belege' ) ) as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare( 'UPDATE %i SET geloescht_am = %s WHERE reise_id = %d AND geloescht_am IS NULL', $this->db->tabelle( $typ ), $jetzt, $id )
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$this->db->tabelle( 'reisen' ),
			array(
				'geloescht_am'  => $jetzt,
				'geloescht_von' => $benutzer_id,
			),
			array( 'id' => $id ),
			array( '%s', '%d' ),
			array( '%d' )
		);

		$this->log->info(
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

	/**
	 * Wechselt den Status einer Reise und setzt die zugehörigen Zeitstempel.
	 *
	 * @param int                  $id          Reise-ID.
	 * @param string               $neu         Ziel-Status.
	 * @param int                  $benutzer_id Handelnder Benutzer.
	 * @param string               $grund       Ablehnungsgrund (Pflicht bei „abgelehnt“).
	 * @param array<string, mixed> $erstattung  Bei „erstattet“ (Pflicht): erstattet_auf, erstattung_bemerkung.
	 * @return true|WP_Error
	 */
	public function status_wechseln( int $id, string $neu, int $benutzer_id, string $grund = '', array $erstattung = array() ) {
		$wpdb = $this->db->wpdb;

		$reise = $this->reisen->holen( $id );
		if ( null === $reise ) {
			return $this->fehler->nicht_gefunden();
		}

		$alt = (string) $reise->status;
		if ( ! $this->rechte->darf_wechseln( $reise, $neu, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( sprintf( 'Statuswechsel %s → %s', $alt, $neu ), $id, $benutzer_id );
		}

		$grund = sanitize_textarea_field( $grund );
		if ( Status::ABGELEHNT === $neu && '' === trim( $grund ) ) {
			return new WP_Error( 'rk_grund', __( 'Bitte einen Ablehnungsgrund angeben.', 'hbaes-reisekostenabrechnung' ) );
		}

		if ( Status::ERSTATTET === $neu ) {
			$erstattung = $this->validierung->erstattung_validieren( $erstattung );
			if ( is_wp_error( $erstattung ) ) {
				return $erstattung;
			}
		}

		$jetzt  = current_time( 'mysql' );
		$felder = array(
			'status'       => $neu,
			'geaendert_am' => $jetzt,
		);

		switch ( $neu ) {
			case Status::EINGEREICHT:
				$felder['eingereicht_am'] = $jetzt;
				break;
			case Status::ENTWURF:
				$felder['eingereicht_am'] = null;
				break;
			case Status::GENEHMIGT:
			case Status::ABGELEHNT:
				$felder['entschieden_von'] = $benutzer_id;
				$felder['entschieden_am']  = $jetzt;
				$felder['ablehnungsgrund'] = Status::ABGELEHNT === $neu ? $grund : null;
				break;
			case Status::ERSTATTET:
				$felder['erstattet_von']        = $benutzer_id;
				$felder['erstattet_am']         = $jetzt;
				$felder['erstattet_auf']        = $erstattung['erstattet_auf'];
				$felder['erstattung_bemerkung'] = $erstattung['erstattung_bemerkung'];
				break;
		}

		// Nur wechseln, wenn der Status inzwischen nicht von jemand anderem geändert wurde.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$anzahl = $wpdb->update(
			$this->db->tabelle( 'reisen' ),
			$felder,
			array(
				'id'     => $id,
				'status' => $alt,
			)
		);

		if ( 1 !== $anzahl ) {
			return $this->fehler->konflikt();
		}

		$bezeichnungen = Status::bezeichnungen();
		$vorgang       = array(
			Status::EINGEREICHT => 'eingereicht',
			Status::ENTWURF     => 'zurückgezogen',
			Status::GENEHMIGT   => 'genehmigt',
			Status::ABGELEHNT   => 'abgelehnt',
			Status::ERSTATTET   => 'erstattet',
		)[ $neu ] ?? $neu;

		// Eigene Reise genehmigt, abgelehnt oder erstattet (nur Supervisor): als Warnung protokollieren.
		$ohne_vier_augen = (int) $reise->benutzer_id === $benutzer_id
			&& in_array( $neu, array( Status::GENEHMIGT, Status::ABGELEHNT, Status::ERSTATTET ), true );

		$nachricht = sprintf( 'Reise #%d %s (%s → %s)', $id, $vorgang, $bezeichnungen[ $alt ] ?? $alt, $bezeichnungen[ $neu ] ?? $neu )
			. ( Status::ERSTATTET === $neu ? ', erstattet auf: ' . Status::erstattung_text( (object) $erstattung ) : '' )
			. ( $ohne_vier_augen ? ' – eigene Reise, ohne Vier-Augen-Prinzip.' : '.' );
		$kontext   = array_filter(
			array(
				'reise_id'             => $id,
				'alt'                  => $alt,
				'neu'                  => $neu,
				'summe'                => $this->reisen->summen( $id )['gesamt'],
				'ablehnungsgrund'      => Status::ABGELEHNT === $neu ? $grund : null,
				'erstattet_auf'        => Status::ERSTATTET === $neu ? $erstattung['erstattet_auf'] : null,
				'erstattung_bemerkung' => Status::ERSTATTET === $neu && '' !== $erstattung['erstattung_bemerkung'] ? $erstattung['erstattung_bemerkung'] : null,
				'ohne_vier_augen'      => $ohne_vier_augen ? true : null,
			),
			static fn( $wert ) => null !== $wert
		);

		if ( $ohne_vier_augen ) {
			$this->log->warnung( 'status', $nachricht, $kontext );
		} else {
			$this->log->info( 'status', $nachricht, $kontext );
		}

		/**
		 * Der Status einer Reise wurde geändert (z. B. für die E-Mail-Benachrichtigungen).
		 *
		 * @param int    $id          Reise-ID.
		 * @param string $alt         Bisheriger Status.
		 * @param string $neu         Neuer Status.
		 * @param int    $benutzer_id Handelnder Benutzer.
		 */
		do_action( 'hbaes_reisekosten_status_geaendert', $id, $alt, $neu, $benutzer_id );

		return true;
	}

	/**
	 * Erzeugt bzw. aktualisiert die Verpflegungstage passend zum Reisezeitraum.
	 * Bereits markierte Mahlzeiten bleiben für weiterhin enthaltene Tage erhalten. Wird Verpflegungsmehraufwand nicht
	 * abgerechnet (Einstellung), werden alle Tage der Reise entfernt.
	 *
	 * @param object $reise Reise.
	 */
	private function verpflegung_synchronisieren( object $reise ): void {
		$wpdb = $this->db->wpdb;

		$tabelle = $this->db->tabelle( 'verpflegung' );
		$mandant = Berechtigungen::mandant_von( $reise );
		$soll    = $this->saetze->verpflegung_abrechnen( $mandant ) ? $this->berechnung->verpflegungstage( $reise->beginn, $reise->ende, $mandant ) : array();
		$ist     = array();

		foreach ( $this->reisen->positionen( 'verpflegung', (int) $reise->id ) as $tag ) {
			if ( isset( $soll[ $tag->datum ] ) ) {
				$ist[ $tag->datum ] = $tag;
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $tabelle, array( 'geloescht_am' => current_time( 'mysql' ) ), array( 'id' => (int) $tag->id ), array( '%s' ), array( '%d' ) );
			}
		}

		foreach ( $soll as $datum => $tag ) {
			$vorhanden = $ist[ $datum ] ?? null;
			$kuerzung  = $this->berechnung->kuerzung(
				$vorhanden && $vorhanden->fruehstueck,
				$vorhanden && $vorhanden->mittagessen,
				$vorhanden && $vorhanden->abendessen,
				$tag['pauschale'],
				$mandant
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
	 * Gleicht alle Entwürfe an die Einstellungen „Verpflegungsmehraufwand abrechnen“ und „Übernachtungskosten abrechnen“
	 * an: Verpflegungstage neu erzeugen bzw. entfernen, Übernachtungen entfernen (Papierkorb), wenn sie nicht abgerechnet
	 * werden. Eingereichte, entschiedene, erstattete und archivierte Reisen bleiben unverändert. Läuft nach einer Änderung
	 * der Einstellungen (Plugin), deshalb ohne Rechteprüfung.
	 *
	 * @param int[]|null $nur     Nur diese Reisen (null = alle Entwürfe; für Tests, die keine fremden Entwürfe ändern dürfen).
	 * @param int        $mandant Mandant, dessen Einstellungen geändert wurden (nur seine Entwürfe).
	 * @return int Anzahl der geänderten Entwürfe.
	 */
	public function entwuerfe_angleichen( ?array $nur = null, int $mandant = MandantRepository::STANDARD ): int {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE mandant_id = %d AND status = %s AND archiviert_am IS NULL AND geloescht_am IS NULL',
				$this->db->tabelle( 'reisen' ),
				$mandant,
				Status::ENTWURF
			)
		);

		if ( null !== $nur ) {
			$ids = array_intersect( array_map( 'intval', $ids ), array_map( 'intval', $nur ) );
		}

		$geaendert       = array();
		$uebernachtungen = $this->saetze->uebernachtungen_abrechnen( $mandant );

		$stand = fn( int $id ): array => array(
			'summen'          => $this->reisen->summen( $id ),
			'verpflegung'     => count( $this->reisen->positionen( 'verpflegung', $id ) ),
			'uebernachtungen' => count( $this->reisen->positionen( 'uebernachtungen', $id ) ),
		);

		foreach ( array_map( 'intval', $ids ) as $id ) {
			$vorher = $stand( $id );

			$this->verpflegung_synchronisieren( $this->reisen->holen( $id ) );

			if ( ! $uebernachtungen ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						'UPDATE %i SET geloescht_am = %s WHERE reise_id = %d AND geloescht_am IS NULL',
						$this->db->tabelle( 'uebernachtungen' ),
						current_time( 'mysql' ),
						$id
					)
				);
			}

			$nachher = $stand( $id );
			if ( $vorher !== $nachher ) {
				$geaendert[ $id ] = array(
					'alt' => $vorher['summen']['gesamt'],
					'neu' => $nachher['summen']['gesamt'],
				);
				$this->reisen->beruehren( $id );
			}
		}

		if ( ! empty( $geaendert ) ) {
			$this->log->info(
				'reise',
				sprintf(
					'Entwürfe an die Einstellungen angepasst (Verpflegung %s, Übernachtungen %s): %s.',
					$this->saetze->verpflegung_abrechnen( $mandant ) ? 'an' : 'aus',
					$uebernachtungen ? 'an' : 'aus',
					implode( ', ', array_map( static fn( $id ) => '#' . $id, array_keys( $geaendert ) ) )
				),
				array(
					'summen'     => $geaendert,
					'mandant_id' => $mandant,
				)
			);
		}

		return count( $geaendert );
	}

	/**
	 * Positionen, die außerhalb eines Zeitraums liegen (für die Fehlermeldung).
	 *
	 * @param int    $reise_id Reise-ID.
	 * @param string $von      Y-m-d.
	 * @param string $bis      Y-m-d.
	 * @param int    $mandant  Mandant der Reise.
	 * @return string[]
	 */
	private function positionen_ausserhalb( int $reise_id, string $von, string $bis, int $mandant ): array {
		$liste = array();

		foreach ( $this->reisen->positionen( 'fahrtkosten', $reise_id ) as $fahrt ) {
			if ( $fahrt->datum < $von || $fahrt->datum > $bis ) {
				$liste[] = sprintf( 'Fahrt am %s', mysql2date( 'd.m.Y', $fahrt->datum ) );
			}
		}

		foreach ( $this->reisen->positionen( 'uebernachtungen', $reise_id ) as $nacht ) {
			$abreise = gmdate( 'Y-m-d', strtotime( $nacht->datum . ' UTC' ) + (int) $nacht->naechte * DAY_IN_SECONDS );
			if ( $nacht->datum < $von || $abreise > $bis ) {
				$liste[] = sprintf( 'Übernachtung ab %s', mysql2date( 'd.m.Y', $nacht->datum ) );
			}
		}

		// Spesen nur, wenn die Einstellung sie auf den Reisezeitraum beschränkt. Spesen ohne Datum (vor Schema 12)
		// hängen am Zeitraum nicht.
		$spesen = $this->saetze->spesen_nur_im_reisezeitraum( $mandant ) ? $this->reisen->positionen( 'spesen', $reise_id ) : array();
		foreach ( $spesen as $spese ) {
			if ( null !== $spese->datum && ( $spese->datum < $von || $spese->datum > $bis ) ) {
				$liste[] = sprintf( 'Spesen am %s', mysql2date( 'd.m.Y', $spese->datum ) );
			}
		}

		return $liste;
	}
}
