<?php
/**
 * REST-Endpunkte der React-App (ab 3.0.0): Kontext, Listen, Detail, Kopfdaten, Dashboard und Archiv.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Rest;

use Hbaes\Reisekosten\Belege\BelegRepository;
use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Archiv;
use Hbaes\Reisekosten\Reisen\Berechnung;
use Hbaes\Reisekosten\Reisen\Kennzahlen;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\ReiseService;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;
use Hbaes\Reisekosten\Reisen\Status;
use Hbaes\Reisekosten\Admin\Seitenweise;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wie RestApi ohne Fachlogik: Lesen über Repository/Kennzahlen/Archiv mit denselben Rechteprüfungen wie die PHP-Seiten,
 * Schreiben nur über die Dienste. Listen arbeiten im aktiven Mandanten des Benutzers, die Detailansicht im Mandanten
 * der Reise (wie die klassischen Seiten).
 */
final class AppApi {

	/**
	 * Ansichten der Liste.
	 */
	public const ANSICHTEN = array( 'meine', 'genehmigen', 'erstatten', 'uebersicht', 'archiv' );

	/**
	 * Höchstzahl der Arbeitslisten (wie die klassischen Seiten).
	 */
	private const LISTEN_LIMIT = 200;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param ReiseRepository $reisen        Reisen lesen.
	 * @param ReiseService    $reise_service Reisen schreiben.
	 * @param BelegRepository $belege        Belege lesen.
	 * @param Berechtigungen  $rechte        Rechte.
	 * @param Kontext         $kontext       Aktiver Mandant.
	 * @param Anzeige         $anzeige       Überschriften, Mandantenname.
	 * @param Saetze          $saetze        Sätze und Schalter.
	 * @param Spesenarten     $spesenarten   Spesenarten.
	 * @param Berechnung      $berechnung    Verkehrsmittel, Tagesarten, Dauer.
	 * @param Kennzahlen      $kennzahlen    Dashboard.
	 * @param Archiv          $archiv        Jahresabschluss.
	 */
	public function __construct(
		private readonly ReiseRepository $reisen,
		private readonly ReiseService $reise_service,
		private readonly BelegRepository $belege,
		private readonly Berechtigungen $rechte,
		private readonly Kontext $kontext,
		private readonly Anzeige $anzeige,
		private readonly Saetze $saetze,
		private readonly Spesenarten $spesenarten,
		private readonly Berechnung $berechnung,
		private readonly Kennzahlen $kennzahlen,
		private readonly Archiv $archiv,
	) {}

	/**
	 * Hook registrieren.
	 */
	public function registrieren(): void {
		add_action( 'rest_api_init', array( $this, 'routen_anlegen' ) );
	}

	/**
	 * Routen anlegen (Grundrecht wie RestApi: angemeldet und in irgendeinem Mandanten „erfassen“).
	 */
	public function routen_anlegen(): void {
		$ns    = RestApi::NAMESPACE;
		$recht = array( $this, 'darf_zugreifen' );

		register_rest_route(
			$ns,
			'/kontext',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'kontext_lesen' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			$ns,
			'/reisen',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'liste' ),
					'permission_callback' => $recht,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reise_anlegen' ),
					'permission_callback' => $recht,
				),
			)
		);
		register_rest_route(
			$ns,
			'/reisen/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PUT, PATCH',
					'callback'            => array( $this, 'reise_aendern' ),
					'permission_callback' => $recht,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'reise_loeschen' ),
					'permission_callback' => $recht,
				),
			)
		);
		register_rest_route(
			$ns,
			'/reisen/(?P<id>\d+)/detail',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'detail' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			$ns,
			'/dashboard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'dashboard' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			$ns,
			'/archiv/(?P<jahr>\d{4})',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'archivieren' ),
					'permission_callback' => $recht,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'archiv_oeffnen' ),
					'permission_callback' => $recht,
				),
			)
		);
	}

	/**
	 * Grundrecht.
	 *
	 * @return true|WP_Error
	 */
	public function darf_zugreifen(): bool|WP_Error {
		if ( is_user_logged_in() && $this->rechte->kann_irgendwo( get_current_user_id(), Rollen::CAP_ERFASSEN ) ) {
			return true;
		}

		return new WP_Error( 'rk_zugriff', __( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}

	/**
	 * GET /kontext: aktiver Mandant, Rechte darin, Wertelisten und Überschriften der Ansichten.
	 *
	 * @return WP_REST_Response
	 */
	public function kontext_lesen(): WP_REST_Response {
		$uid     = get_current_user_id();
		$mandant = $this->kontext->aktiv( $uid );

		return new WP_REST_Response(
			array(
				'mandant'          => $mandant,
				'mandant_name'     => $this->anzeige->name( $mandant ),
				'rechte'           => array(
					'erfassen'       => $this->rechte->kann( $uid, Rollen::CAP_ERFASSEN, $mandant ),
					'genehmigen'     => $this->rechte->kann( $uid, Rollen::CAP_GENEHMIGEN, $mandant ),
					'erstatten'      => $this->rechte->kann( $uid, Rollen::CAP_ERSTATTEN, $mandant ),
					'uebersicht'     => $this->rechte->darf_uebersicht( $uid, $mandant ),
					'archivieren'    => $this->rechte->darf_archivieren( $uid, $mandant ),
					'archiv_oeffnen' => $this->rechte->darf_archiv_oeffnen( $uid, $mandant ),
				),
				'titel'            => array(
					'dashboard'  => $this->anzeige->ueberschrift( __( 'Reisekosten – Dashboard', 'hbaes-reisekostenabrechnung' ), $mandant ),
					'meine'      => $this->anzeige->ueberschrift( __( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ), $mandant ),
					'neu'        => $this->anzeige->ueberschrift( __( 'Neue Reise', 'hbaes-reisekostenabrechnung' ), $mandant ),
					'genehmigen' => $this->anzeige->ueberschrift( __( 'Reisen genehmigen', 'hbaes-reisekostenabrechnung' ), $mandant ),
					'erstatten'  => $this->anzeige->ueberschrift( __( 'Reisen erstatten', 'hbaes-reisekostenabrechnung' ), $mandant ),
					'uebersicht' => $this->anzeige->ueberschrift( __( 'Übersicht aller Reisen', 'hbaes-reisekostenabrechnung' ), $mandant ),
					'archiv'     => $this->anzeige->ueberschrift( __( 'Archiv', 'hbaes-reisekostenabrechnung' ), $mandant ),
				),
				'status'           => Status::bezeichnungen(),
				'erstattungswege'  => Status::erstattungswege(),
				'verkehrsmittel'   => $this->berechnung->verkehrsmittel(),
				'neu_hinweis'      => $this->neu_hinweis( $mandant ),
				'pro_seite'        => Seitenweise::pro_seite( $uid ),
				'benutzer'         => $uid,
			)
		);
	}

	/**
	 * GET /reisen?ansicht=…: Liste einer Ansicht im aktiven Mandanten (dieselben Daten und Rechte wie die PHP-Seite).
	 *
	 * @param WP_REST_Request $anfrage Anfrage (ansicht, reiter, status, jahr, antragsteller, seite).
	 * @return WP_REST_Response|WP_Error
	 */
	public function liste( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$uid     = get_current_user_id();
		$mandant = $this->kontext->aktiv( $uid );
		$ansicht = sanitize_key( (string) $anfrage->get_param( 'ansicht' ) );
		$reiter  = sanitize_key( (string) $anfrage->get_param( 'reiter' ) );
		$ansicht = in_array( $ansicht, self::ANSICHTEN, true ) ? $ansicht : 'meine';

		switch ( $ansicht ) {
			case 'genehmigen':
			case 'erstatten':
				$cap = 'genehmigen' === $ansicht ? Rollen::CAP_GENEHMIGEN : Rollen::CAP_ERSTATTEN;
				if ( ! $this->rechte->kann( $uid, $cap, $mandant ) ) {
					return $this->verweigert();
				}
				return new WP_REST_Response( $this->arbeitsliste( $ansicht, $reiter, $uid, $mandant ) );

			case 'uebersicht':
			case 'archiv':
				if ( ! $this->rechte->darf_uebersicht( $uid, $mandant ) ) {
					return $this->verweigert();
				}
				return new WP_REST_Response( $this->suche( 'archiv' === $ansicht, $anfrage, $uid, $mandant ) );

			default:
				if ( ! $this->rechte->kann( $uid, Rollen::CAP_ERFASSEN, $mandant ) ) {
					return $this->verweigert();
				}
				$zeilen = array_map( fn( object $r ): array => $this->zeile( $r ), $this->reisen->fuer_benutzer( $uid, $mandant ) );
				return new WP_REST_Response(
					array(
						'ansicht' => 'meine',
						'reisen'  => $zeilen,
						'anzahl'  => count( $zeilen ),
						'summe'   => round( array_sum( array_column( $zeilen, 'summe' ) ), 2 ),
					)
				);
		}
	}

	/**
	 * POST /reisen: neue Reise (Felder wie das Formular, mandant_id optional, sonst aktiver Mandant).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reise_anlegen( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$ergebnis = $this->reise_service->anlegen( $this->kopf( $anfrage ) + array( 'mandant_id' => absint( $anfrage->get_param( 'mandant_id' ) ) ), get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			return $this->fehler( $ergebnis );
		}

		return new WP_REST_Response(
			array(
				'meldung' => __( 'Reise angelegt. Jetzt Fahrten, Übernachtungen und Belege erfassen.', 'hbaes-reisekostenabrechnung' ),
				'id'      => (int) $ergebnis,
				'reise'   => $this->detail_daten( (int) $ergebnis ),
			),
			201
		);
	}

	/**
	 * PUT /reisen/<id>: Kopfdaten ändern.
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reise_aendern( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$id       = (int) $anfrage['id'];
		$ergebnis = $this->reise_service->aktualisieren( $id, $this->kopf( $anfrage ), get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			return $this->fehler( $ergebnis );
		}

		return new WP_REST_Response(
			array(
				'meldung' => __( 'Reise gespeichert.', 'hbaes-reisekostenabrechnung' ),
				'id'      => $id,
				'reise'   => $this->detail_daten( $id ),
			)
		);
	}

	/**
	 * DELETE /reisen/<id>: Reise in den Papierkorb.
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reise_loeschen( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$ergebnis = $this->reise_service->loeschen( (int) $anfrage['id'], get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			return $this->fehler( $ergebnis );
		}

		return new WP_REST_Response(
			array(
				'meldung' => __( 'Reise gelöscht. Ein Reisekosten-Admin kann sie 30 Tage lang aus dem Papierkorb wiederherstellen.', 'hbaes-reisekostenabrechnung' ),
				'reise'   => null,
			)
		);
	}

	/**
	 * GET /reisen/<id>/detail: alles, was die Detailansicht braucht (nur mit Leserecht, sonst 404).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function detail( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$daten = $this->detail_daten( (int) $anfrage['id'] );

		return null === $daten
			? new WP_Error( 'rk_nicht_gefunden', __( 'Reise nicht gefunden.', 'hbaes-reisekostenabrechnung' ), array( 'status' => 404 ) )
			: new WP_REST_Response( $daten );
	}

	/**
	 * Daten der Detailansicht oder null ohne Leserecht. Öffentlich, damit RestApi nach einer Aktion denselben Stand
	 * liefern kann.
	 *
	 * @param int $id Reise-ID.
	 * @return array<string, mixed>|null
	 */
	public function detail_daten( int $id ): ?array {
		$uid   = get_current_user_id();
		$reise = $this->reisen->holen( $id );
		if ( null === $reise || ! $this->rechte->darf_ansehen( $reise, $uid ) ) {
			return null;
		}

		$mandant     = Berechtigungen::mandant_von( $reise );
		$bearbeitbar = $this->rechte->darf_bearbeiten( $reise, $uid );
		$summen      = $this->reisen->summen( $id );
		$belege      = $this->belege->fuer_reise( $id );
		$eigene      = (int) $reise->benutzer_id === $uid;
		$verpflegung = $this->saetze->verpflegung_abrechnen( $mandant );
		$naechte_an  = $this->saetze->uebernachtungen_abrechnen( $mandant );
		$tage        = $this->reisen->positionen( 'verpflegung', $id );
		$naechte     = $this->reisen->positionen( 'uebernachtungen', $id );
		$saetze      = $this->saetze->alle( $mandant );
		$tagesarten  = $this->berechnung->tagesarten();
		$verkehr     = $this->berechnung->verkehrsmittel();
		$beleg_namen = array();
		foreach ( $belege as $beleg ) {
			$beleg_namen[ (int) $beleg->id ] = (string) $beleg->dateiname_original;
		}

		// Hinweise wie auf der klassischen Detailseite.
		$hinweise = array();
		if ( $eigene && in_array( $reise->status, array( Status::EINGEREICHT, Status::GENEHMIGT ), true ) && ( $this->rechte->kann( $uid, Rollen::CAP_GENEHMIGEN, $mandant ) || $this->rechte->kann( $uid, Rollen::CAP_ERSTATTEN, $mandant ) ) && ! $this->rechte->darf_vier_augen_aufheben( $uid, $mandant ) ) {
			$hinweise[] = __( 'Das ist deine eigene Reise. Genehmigen bzw. Erstatten muss jemand anderes (Vier-Augen-Prinzip).', 'hbaes-reisekostenabrechnung' );
		}
		if ( Status::ist_archiviert( $reise ) ) {
			$hinweise[] = __( 'Diese Reise ist archiviert (Jahresabschluss) und kann nicht mehr geändert werden.', 'hbaes-reisekostenabrechnung' );
		}
		if ( ! $bearbeitbar && $eigene && Status::EINGEREICHT === $reise->status ) {
			$hinweise[] = __( 'Die Reise ist eingereicht und gesperrt. Zum Ändern zuerst zurückziehen.', 'hbaes-reisekostenabrechnung' );
		}

		$spesen_im_zeitraum = $this->saetze->spesen_nur_im_reisezeitraum( $mandant );
		$spesenarten        = $this->spesenarten->alle( $mandant );

		return array(
			'id'           => $id,
			'mandant'      => $mandant,
			'mandant_name' => $this->anzeige->name( $mandant ),
			'titel'        => $this->anzeige->ueberschrift( (string) $reise->zweck, $mandant ),
			'zweck'        => (string) $reise->zweck,
			'reiseziel'    => (string) $reise->reiseziel,
			'mitreisende'  => (string) ( $reise->mitreisende ?? '' ),
			'bemerkung'    => (string) ( $reise->bemerkung ?? '' ),
			'beginn'       => mysql2date( 'Y-m-d\TH:i', $reise->beginn ),
			'ende'         => mysql2date( 'Y-m-d\TH:i', $reise->ende ),
			'zeitraum'     => $this->zeitraum( $reise ),
			'dauer'        => $this->berechnung->dauer_text( $this->reisen->dauer( $reise ) ),
			'status'       => (string) $reise->status,
			'status_text'  => Status::bezeichnungen()[ $reise->status ] ?? (string) $reise->status,
			'archiviert'   => Status::ist_archiviert( $reise ) ? $this->wann_wer( (string) $reise->archiviert_am, (int) $reise->archiviert_von ) : '',
			'eigene'       => $eigene,
			'antragsteller' => $this->name( (int) $reise->benutzer_id ),
			'eingereicht'  => empty( $reise->eingereicht_am ) ? '' : mysql2date( 'd.m.Y H:i', $reise->eingereicht_am ),
			'entschieden'  => empty( $reise->entschieden_am ) ? '' : $this->wann_wer( (string) $reise->entschieden_am, (int) $reise->entschieden_von ),
			'selbst_entschieden' => Status::selbst_entschieden( $reise ),
			'ablehnungsgrund' => (string) ( $reise->ablehnungsgrund ?? '' ),
			'erstattet'    => empty( $reise->erstattet_am ) ? '' : $this->wann_wer( (string) $reise->erstattet_am, (int) $reise->erstattet_von ),
			'selbst_erstattet' => Status::selbst_erstattet( $reise ),
			'erstattet_auf' => Status::erstattung_text( $reise ),
			'summen'       => $summen,
			'bearbeitbar'  => $bearbeitbar,
			'aktionen'     => array(
				'einreichen'    => $this->rechte->darf_wechseln( $reise, Status::EINGEREICHT, $uid ),
				'zurueckziehen' => $this->rechte->darf_wechseln( $reise, Status::ENTWURF, $uid ),
				'genehmigen'    => $this->rechte->darf_wechseln( $reise, Status::GENEHMIGT, $uid ),
				'ablehnen'      => $this->rechte->darf_wechseln( $reise, Status::ABGELEHNT, $uid ),
				'erstatten'     => $this->rechte->darf_wechseln( $reise, Status::ERSTATTET, $uid ),
				'loeschen'      => $bearbeitbar,
			),
			'hinweise'     => $hinweise,
			'pdf'          => self::nonce_url( admin_url( 'admin-post.php?action=hbaes_rk_pdf&reise=' . $id ), 'hbaes_rk_pdf_' . $id ),
			'fahrtkosten'  => array_map(
				fn( object $p ): array => array(
					'id'                  => (int) $p->id,
					'datum'               => (string) $p->datum,
					'datum_text'          => mysql2date( 'd.m.Y', $p->datum ),
					'verkehrsmittel'      => (string) $p->verkehrsmittel,
					'verkehrsmittel_text' => $verkehr[ $p->verkehrsmittel ] ?? (string) $p->verkehrsmittel,
					'strecke'             => (string) $p->strecke,
					'kilometer'           => null === $p->kilometer ? null : (float) $p->kilometer,
					'km_satz'             => null === $p->km_satz ? null : (float) $p->km_satz,
					'betrag'              => (float) $p->betrag,
					'beleg_id'            => null === $p->beleg_id ? 0 : (int) $p->beleg_id,
					'beleg'               => $beleg_namen[ (int) $p->beleg_id ] ?? '',
				),
				$this->reisen->positionen( 'fahrtkosten', $id )
			),
			'verpflegung'  => ( $verpflegung || ! empty( $tage ) ) ? array_map(
				fn( object $t ): array => array(
					'datum'       => (string) $t->datum,
					'datum_text'  => date_i18n( 'D., d.m.Y', strtotime( $t->datum ) ),
					'tagesart'    => $tagesarten[ $t->tagesart ] ?? (string) $t->tagesart,
					'pauschale'   => (float) $t->pauschale,
					'fruehstueck' => (bool) $t->fruehstueck,
					'mittagessen' => (bool) $t->mittagessen,
					'abendessen'  => (bool) $t->abendessen,
					'kuerzung'    => (float) $t->kuerzung,
					'betrag'      => (float) $t->betrag,
				),
				$tage
			) : null,
			'uebernachtungen' => ( $naechte_an || ! empty( $naechte ) ) ? array_map(
				fn( object $p ): array => array(
					'id'                    => (int) $p->id,
					'datum'                 => (string) $p->datum,
					'datum_text'            => mysql2date( 'd.m.Y', $p->datum ),
					'naechte'               => (int) $p->naechte,
					'unterkunft'            => (string) $p->unterkunft,
					'betrag'                => (float) $p->betrag,
					'fruehstueck_inklusive' => (bool) $p->fruehstueck_inklusive,
					'beleg_id'              => null === $p->beleg_id ? 0 : (int) $p->beleg_id,
					'beleg'                 => $beleg_namen[ (int) $p->beleg_id ] ?? '',
				),
				$naechte
			) : null,
			'spesen'       => array_map(
				function ( object $p ) use ( $mandant ): array {
					$art = null !== $p->einzelpreis ? $this->spesenarten->finden( (string) $p->spesenart, $mandant ) : null;
					return array(
						'id'          => (int) $p->id,
						'datum'       => null === $p->datum ? '' : (string) $p->datum,
						'datum_text'  => null === $p->datum ? '–' : mysql2date( 'd.m.Y', $p->datum ),
						'text'        => Spesenarten::text( $p ),
						'spesenart'   => (string) $p->spesenart,
						'wahl'        => null !== $art ? (string) $art['name'] : Spesenarten::SONSTIGE,
						'menge'       => null === $p->menge ? null : (float) $p->menge,
						'einzelpreis' => null === $p->einzelpreis ? null : (float) $p->einzelpreis,
						'betrag'      => (float) $p->betrag,
						'beleg_id'    => null === $p->beleg_id ? 0 : (int) $p->beleg_id,
						'beleg'       => $beleg_namen[ (int) $p->beleg_id ] ?? '',
					);
				},
				$this->reisen->positionen( 'spesen', $id )
			),
			'belege'       => array_map(
				fn( object $b ): array => array(
					'id'           => (int) $b->id,
					'name'         => (string) $b->dateiname_original,
					'beschreibung' => (string) $b->beschreibung,
					'groesse'      => size_format( (int) $b->groesse ),
					'hochgeladen'  => mysql2date( 'd.m.Y H:i', $b->hochgeladen_am ),
					'url'          => self::nonce_url( admin_url( 'admin-post.php?action=hbaes_rk_beleg_herunterladen&beleg=' . (int) $b->id ), 'hbaes_rk_beleg_' . (int) $b->id ),
				),
				$belege
			),
			'formular'     => array(
				'von'                       => substr( (string) $reise->beginn, 0, 10 ),
				'bis'                       => substr( (string) $reise->ende, 0, 10 ),
				'spesen_im_zeitraum'        => $spesen_im_zeitraum,
				'verpflegung_abrechnen'     => $verpflegung,
				'uebernachtungen_abrechnen' => $naechte_an,
				'km_saetze'                 => array(
					'pkw_privat'      => (float) ( $saetze['km_pkw'] ?? 0 ),
					'motorrad_privat' => (float) ( $saetze['km_motorrad'] ?? 0 ),
				),
				'spesenarten'               => array_values( $spesenarten ),
				'sonstige'                  => Spesenarten::SONSTIGE,
			),
		);
	}

	/**
	 * GET /dashboard?jahr=…: Kacheln, Erstattungen je Monat, Kostenarten, letzte Statuswechsel (aktiver Mandant).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function dashboard( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$uid     = get_current_user_id();
		$mandant = $this->kontext->aktiv( $uid );
		if ( ! $this->rechte->kann( $uid, Rollen::CAP_ERFASSEN, $mandant ) ) {
			return $this->verweigert();
		}

		$jahre = $this->kennzahlen->jahre( $uid, $mandant );
		$jahr  = absint( $anfrage->get_param( 'jahr' ) );
		$jahr  = in_array( $jahr, $jahre, true ) ? $jahr : $jahre[0];
		$daten = $this->kennzahlen->jahr( $uid, $mandant, $jahr );

		$monate = array();
		foreach ( $daten['monate'] as $nr => $betrag ) {
			$monate[] = array(
				'nr'     => (int) $nr,
				'kurz'   => date_i18n( 'M', mktime( 0, 0, 0, (int) $nr, 1, $jahr ) ),
				'lang'   => date_i18n( 'F Y', mktime( 0, 0, 0, (int) $nr, 1, $jahr ) ),
				'betrag' => (float) $betrag,
			);
		}
		$kostenarten = array();
		foreach ( $daten['kostenarten'] as $art => $betrag ) {
			$kostenarten[] = array(
				'art'    => (string) $art,
				'name'   => $this->reisen->positionsname( (string) $art ),
				'betrag' => (float) $betrag,
				'anteil' => $daten['summe'] > 0 ? round( $betrag / $daten['summe'] * 100, 1 ) : 0.0,
			);
		}
		$aktivitaeten = array();
		foreach ( $this->kennzahlen->aktivitaeten( $uid, $mandant ) as $eintrag ) {
			$aktivitaeten[] = array(
				'reise'       => (int) $eintrag['reise']->id,
				'zweck'       => (string) $eintrag['reise']->zweck,
				'neu'         => $eintrag['neu'],
				'neu_text'    => Status::bezeichnungen()[ $eintrag['neu'] ] ?? $eintrag['neu'],
				'wer'         => $this->name( $eintrag['benutzer_id'] ),
				/* translators: %s: Zeitspanne, z. B. „5 Minuten“. */
				'wann'        => sprintf( __( 'vor %s', 'hbaes-reisekostenabrechnung' ), human_time_diff( (int) strtotime( $eintrag['zeitpunkt'] . ' UTC' ) ) ),
			);
		}

		return new WP_REST_Response(
			array(
				'jahr'         => $jahr,
				'jahre'        => $jahre,
				'kacheln'      => $this->kennzahlen->kacheln( $uid, $mandant, $jahr ),
				'alle'         => $this->rechte->darf_uebersicht( $uid, $mandant ),
				'monate'       => $monate,
				'summe'        => (float) $daten['summe'],
				'anzahl'       => (int) $daten['anzahl'],
				'kostenarten'  => $kostenarten,
				'aktivitaeten' => $aktivitaeten,
			)
		);
	}

	/**
	 * POST /archiv/<jahr>: Jahresabschluss im aktiven Mandanten (Rechte prüft Archiv).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function archivieren( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$uid      = get_current_user_id();
		$jahr     = (int) $anfrage['jahr'];
		$ergebnis = $this->archiv->archivieren( $jahr, $uid, $this->kontext->aktiv( $uid ) );
		if ( is_wp_error( $ergebnis ) ) {
			return $this->fehler( $ergebnis );
		}

		return new WP_REST_Response(
			array(
				/* translators: 1: Anzahl Reisen, 2: Jahr. */
				'meldung' => sprintf( _n( '%1$s Reise des Jahres %2$d archiviert.', '%1$s Reisen des Jahres %2$d archiviert.', (int) $ergebnis, 'hbaes-reisekostenabrechnung' ), number_format_i18n( (int) $ergebnis ), $jahr ),
				'anzahl'  => (int) $ergebnis,
			)
		);
	}

	/**
	 * DELETE /archiv/<jahr>: Archivjahr wieder öffnen (nur verwalten, prüft Archiv).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function archiv_oeffnen( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$uid      = get_current_user_id();
		$jahr     = (int) $anfrage['jahr'];
		$ergebnis = $this->archiv->archiv_oeffnen( $jahr, $uid, $this->kontext->aktiv( $uid ) );
		if ( is_wp_error( $ergebnis ) ) {
			return $this->fehler( $ergebnis );
		}

		return new WP_REST_Response(
			array(
				/* translators: 1: Anzahl Reisen, 2: Jahr. */
				'meldung' => sprintf( _n( '%1$s Reise des Jahres %2$d wieder geöffnet.', '%1$s Reisen des Jahres %2$d wieder geöffnet.', (int) $ergebnis, 'hbaes-reisekostenabrechnung' ), number_format_i18n( (int) $ergebnis ), $jahr ),
				'anzahl'  => (int) $ergebnis,
			)
		);
	}

	/**
	 * Arbeitsliste „Zu genehmigen“ bzw. „Zu erstatten“ mit Reitern (wie ReisenSeite).
	 *
	 * @param string $ansicht genehmigen|erstatten.
	 * @param string $reiter  '' (offen), erledigt bzw. erstattet.
	 * @param int    $uid     Benutzer.
	 * @param int    $mandant Mandant.
	 * @return array<string, mixed>
	 */
	private function arbeitsliste( string $ansicht, string $reiter, int $uid, int $mandant ): array {
		$ausser = $this->rechte->listen_ausschluss( $uid, $mandant );
		if ( 'genehmigen' === $ansicht ) {
			$fertig = 'erledigt' === $reiter;
			$reisen = $fertig
				? $this->reisen->nach_status( array( Status::GENEHMIGT, Status::ABGELEHNT, Status::ERSTATTET ), $ausser, 'entschieden_am', true, self::LISTEN_LIMIT, $mandant )
				: $this->reisen->nach_status( array( Status::EINGEREICHT ), $ausser, 'eingereicht_am', false, self::LISTEN_LIMIT, $mandant );
			$feld   = $fertig ? 'entschieden_am' : 'eingereicht_am';
			$offen  = $this->reisen->anzahl_nach_status( Status::EINGEREICHT, $ausser, $mandant );
		} else {
			$fertig = 'erstattet' === $reiter;
			$reisen = $fertig
				? $this->reisen->nach_status( array( Status::ERSTATTET ), $ausser, 'erstattet_am', true, self::LISTEN_LIMIT, $mandant )
				: $this->reisen->nach_status( array( Status::GENEHMIGT ), $ausser, 'entschieden_am', false, self::LISTEN_LIMIT, $mandant );
			$feld   = $fertig ? 'erstattet_am' : 'entschieden_am';
			$offen  = $this->reisen->anzahl_nach_status( Status::GENEHMIGT, $ausser, $mandant );
		}

		$zeilen = array();
		foreach ( $reisen as $reise ) {
			$zeile               = $this->zeile( $reise );
			$zeile['datum_text'] = empty( $reise->$feld ) ? '' : mysql2date( 'd.m.Y H:i', $reise->$feld );
			$zeilen[]            = $zeile;
		}

		return array(
			'ansicht'  => $ansicht,
			'reiter'   => $fertig ? ( 'genehmigen' === $ansicht ? 'erledigt' : 'erstattet' ) : '',
			'offen'    => $offen,
			'eigene'   => 0 === $ausser,
			'reisen'   => $zeilen,
			'anzahl'   => count( $zeilen ),
			'summe'    => round( array_sum( array_column( $zeilen, 'summe' ) ), 2 ),
		);
	}

	/**
	 * Übersicht bzw. Archiv: seitenweise Suche mit Filtern, Filterwerte, CSV-Link; im Archiv zusätzlich Jahresabschluss.
	 *
	 * @param bool            $archiv  Archiv.
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @param int             $uid     Benutzer.
	 * @param int             $mandant Mandant.
	 * @return array<string, mixed>
	 */
	private function suche( bool $archiv, WP_REST_Request $anfrage, int $uid, int $mandant ): array {
		$status = sanitize_key( (string) $anfrage->get_param( 'status' ) );
		$filter = array(
			'status'        => Status::ist_gueltig( $status ) ? $status : '',
			'jahr'          => absint( $anfrage->get_param( 'jahr' ) ),
			'antragsteller' => absint( $anfrage->get_param( 'antragsteller' ) ),
		);
		$pro    = Seitenweise::pro_seite( $uid );
		$seite  = max( 1, absint( $anfrage->get_param( 'seite' ) ) );
		$treffer = $this->reisen->suchen( $filter, $uid, $archiv, $seite, $pro );
		$seiten  = max( 1, (int) ceil( $treffer['anzahl'] / $pro ) );
		if ( $seite > $seiten ) {
			$seite   = $seiten;
			$treffer = $this->reisen->suchen( $filter, $uid, $archiv, $seite, $pro );
		}
		$werte = $this->reisen->filter_werte( $uid, $archiv );

		$personen = array();
		foreach ( $werte['antragsteller'] as $pid ) {
			$personen[] = array(
				'id'   => (int) $pid,
				'name' => $this->name( (int) $pid ),
			);
		}
		usort( $personen, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );

		$csv = self::nonce_url(
			add_query_arg(
				array_filter(
					array(
						'action'        => 'hbaes_rk_csv',
						'bereich'       => $archiv ? 'archiv' : 'uebersicht',
						'mandant'       => $mandant,
						'status'        => $filter['status'],
						'jahr'          => $filter['jahr'],
						'antragsteller' => $filter['antragsteller'],
					)
				),
				admin_url( 'admin-post.php' )
			),
			'hbaes_rk_csv'
		);

		$antwort = array(
			'ansicht'  => $archiv ? 'archiv' : 'uebersicht',
			'reisen'   => array_map( fn( object $r ): array => $this->zeile( $r, (float) $r->summe ), $treffer['reisen'] ),
			'anzahl'   => (int) $treffer['anzahl'],
			'summe'    => (float) $treffer['summe'],
			'seite'    => $seite,
			'seiten'   => $seiten,
			'filter'   => $filter,
			'optionen' => array(
				'status'        => $archiv ? Archiv::ARCHIV_STATUS : array_keys( Status::bezeichnungen() ),
				'jahre'         => $werte['jahre'],
				'antragsteller' => $personen,
			),
			'csv'      => $treffer['anzahl'] > 0 ? $csv : '',
		);

		if ( $archiv ) {
			$kandidaten = array();
			if ( $this->rechte->darf_archivieren( $uid, $mandant ) ) {
				foreach ( $this->archiv->archiv_kandidaten( $mandant ) as $jahr => $k ) {
					if ( $k['archivierbar'] > 0 ) {
						$kandidaten[] = array( 'jahr' => (int) $jahr ) + $k;
					}
				}
			}
			$jahre = array();
			foreach ( $this->archiv->archivjahre( $mandant ) as $jahr => $j ) {
				$jahre[] = array(
					'jahr'    => (int) $jahr,
					'anzahl'  => (int) $j['anzahl'],
					'summe'   => (float) $j['summe'],
					'zuletzt' => $this->wann_wer( (string) $j['zuletzt_am'], (int) $j['zuletzt_von'] ),
				);
			}
			$antwort['abschluss'] = array(
				'darf_archivieren' => $this->rechte->darf_archivieren( $uid, $mandant ),
				'darf_oeffnen'     => $this->rechte->darf_archiv_oeffnen( $uid, $mandant ),
				'kandidaten'       => $kandidaten,
				'jahre'            => $jahre,
				'aktuelles_jahr'   => (int) wp_date( 'Y' ),
			);
		}

		return $antwort;
	}

	/**
	 * Listenzeile einer Reise.
	 *
	 * @param object     $reise Reise.
	 * @param float|null $summe Summe (sonst berechnet).
	 * @return array<string, mixed>
	 */
	private function zeile( object $reise, ?float $summe = null ): array {
		return array(
			'id'            => (int) $reise->id,
			'zweck'         => (string) $reise->zweck,
			'reiseziel'     => (string) $reise->reiseziel,
			'zeitraum'      => $this->zeitraum( $reise ),
			'jahr'          => (int) substr( (string) $reise->beginn, 0, 4 ),
			'status'        => (string) $reise->status,
			'status_text'   => Status::bezeichnungen()[ $reise->status ] ?? (string) $reise->status,
			'archiviert'    => Status::ist_archiviert( $reise ),
			'antragsteller' => $this->name( (int) $reise->benutzer_id ),
			'erstattet_auf' => Status::erstattung_text( $reise ),
			'summe'         => round( $summe ?? $this->reisen->summen( (int) $reise->id )['gesamt'], 2 ),
		);
	}

	/**
	 * Kopffelder aus der Anfrage (bereinigt wie in ReisenAktionen::reise_speichern()).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return array<string, string>
	 */
	private function kopf( WP_REST_Request $anfrage ): array {
		$eingabe = array();
		foreach ( array( 'zweck', 'reiseziel', 'mitreisende', 'beginn', 'ende' ) as $feld ) {
			$wert             = $anfrage->get_param( $feld );
			$eingabe[ $feld ] = is_scalar( $wert ) ? sanitize_text_field( (string) $wert ) : '';
		}
		$bemerkung            = $anfrage->get_param( 'bemerkung' );
		$eingabe['bemerkung'] = is_scalar( $bemerkung ) ? sanitize_textarea_field( (string) $bemerkung ) : '';

		return $eingabe;
	}

	/**
	 * Hinweis im Formular „Neue Reise“ passend zu den abgerechneten Kostenarten.
	 *
	 * @param int $mandant Mandant.
	 * @return string
	 */
	private function neu_hinweis( int $mandant ): string {
		$hinweis  = $this->saetze->verpflegung_abrechnen( $mandant )
			? __( 'Die Verpflegungstage werden aus Beginn und Ende automatisch erzeugt.', 'hbaes-reisekostenabrechnung' ) . ' '
			: '';
		$hinweis .= $this->saetze->uebernachtungen_abrechnen( $mandant )
			? __( 'Fahrten, Übernachtungen, Spesen und Belege erfasst du nach dem Speichern.', 'hbaes-reisekostenabrechnung' )
			: __( 'Fahrten, Spesen und Belege erfasst du nach dem Speichern.', 'hbaes-reisekostenabrechnung' );

		return $hinweis;
	}

	/**
	 * Adresse mit Nonce, ohne HTML-Kodierung (wp_nonce_url() liefert „&amp;“, das in JSON für die App falsch wäre).
	 *
	 * @param string $url    Adresse.
	 * @param string $aktion Nonce-Aktion.
	 * @return string
	 */
	private static function nonce_url( string $url, string $aktion ): string {
		return add_query_arg( '_wpnonce', wp_create_nonce( $aktion ), $url );
	}

	/**
	 * Zeitraum einer Reise als Text.
	 *
	 * @param object $reise Reise.
	 * @return string
	 */
	private function zeitraum( object $reise ): string {
		return mysql2date( 'd.m.Y H:i', $reise->beginn ) . ' – ' . mysql2date( 'd.m.Y H:i', $reise->ende );
	}

	/**
	 * „Datum Uhrzeit, Name“.
	 *
	 * @param string $zeit Zeitpunkt (lokale Zeit).
	 * @param int    $uid  Benutzer.
	 * @return string
	 */
	private function wann_wer( string $zeit, int $uid ): string {
		return sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $zeit ), $this->name( $uid ) );
	}

	/**
	 * Anzeigename eines Benutzers.
	 *
	 * @param int $uid Benutzer.
	 * @return string
	 */
	private function name( int $uid ): string {
		$benutzer = get_userdata( $uid );

		return $benutzer ? $benutzer->display_name : sprintf( '#%d', $uid );
	}

	/**
	 * Fehler eines Dienstes mit HTTP-Status (wie RestApi).
	 *
	 * @param WP_Error $fehler Fehler.
	 * @return WP_Error
	 */
	private function fehler( WP_Error $fehler ): WP_Error {
		$status = array(
			'rk_zugriff'        => 403,
			'rk_nicht_gefunden' => 404,
			'rk_konflikt'       => 409,
			'rk_datenbank'      => 500,
		);
		$code   = (string) $fehler->get_error_code();

		return new WP_Error( $code, $fehler->get_error_message(), array( 'status' => $status[ $code ] ?? 400 ) );
	}

	/**
	 * Ansicht ohne Recht im aktiven Mandanten.
	 *
	 * @return WP_Error
	 */
	private function verweigert(): WP_Error {
		return new WP_Error( 'rk_zugriff', __( 'Keine Berechtigung für diese Ansicht im aktiven Mandanten.', 'hbaes-reisekostenabrechnung' ), array( 'status' => 403 ) );
	}
}
