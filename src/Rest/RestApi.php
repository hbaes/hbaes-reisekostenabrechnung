<?php
/**
 * REST-API „hbaes-reisekosten/v1“ für die Bedienung der Detailseite ohne Neuladen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Rest;

use Hbaes\Reisekosten\Belege\BelegRepository;
use Hbaes\Reisekosten\Belege\BelegService;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\PositionService;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\ReiseService;
use Hbaes\Reisekosten\Reisen\Status;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wie die Formular-Handler (Admin\ReisenAktionen) ohne Fachlogik: Eingaben bereinigen → Dienst aufrufen → Antwort.
 * Rechte, Validierung und Protokoll liegen in den Diensten. Schutz gegen CSRF über die REST-Nonce (Header X-WP-Nonce,
 * Cookie-Anmeldung), das Grundrecht prüft permission_callback.
 *
 * Erfolg: { meldung, reise } mit dem aktuellen Stand der Reise (Status, Summen, Bearbeitbarkeit).
 * Fehler: WP_Error mit dem Code aus Reisen\Fehler und passendem HTTP-Status.
 */
final class RestApi {

	/**
	 * Namespace der Routen.
	 */
	public const NAMESPACE = 'hbaes-reisekosten/v1';

	/**
	 * HTTP-Status je Fehlercode (alle anderen: 400).
	 */
	private const HTTP_STATUS = array(
		'rk_zugriff'        => 403,
		'rk_nicht_gefunden' => 404,
		'rk_konflikt'       => 409,
		'rk_datenbank'      => 500,
	);

	/**
	 * Felder einer Position (wie im Formular).
	 */
	private const POSITIONSFELDER = array( 'datum', 'verkehrsmittel', 'strecke', 'kilometer', 'betrag', 'naechte', 'unterkunft', 'fruehstueck_inklusive', 'spesenart', 'spesenart_wahl', 'menge', 'beleg_id' );

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param ReiseRepository $reisen           Lesezugriff auf Reisen.
	 * @param ReiseService    $reise_service    Statuswechsel.
	 * @param PositionService $position_service Positionen und Mahlzeiten.
	 * @param BelegService    $beleg_service    Belege hochladen und löschen.
	 * @param BelegRepository $belege           Belege lesen.
	 * @param Berechtigungen  $rechte           Rechte.
	 */
	public function __construct(
		private readonly ReiseRepository $reisen,
		private readonly ReiseService $reise_service,
		private readonly PositionService $position_service,
		private readonly BelegService $beleg_service,
		private readonly BelegRepository $belege,
		private readonly Berechtigungen $rechte,
	) {}

	/**
	 * Hook registrieren.
	 */
	public function registrieren(): void {
		add_action( 'rest_api_init', array( $this, 'routen_anlegen' ) );
	}

	/**
	 * Handle des Skripts für die Bedienung ohne Neuladen (admin/js/ohne-neuladen.js).
	 */
	public const SKRIPT = 'hbaes-rk-ohne-neuladen';

	/**
	 * Skript einbinden (Backend: Hauptseite, Frontend: Blöcke) samt Adresse der API, REST-Nonce und Texten.
	 * Braucht das Skript „hbaes-rk-reisen“ (Formulare einrichten), es muss vorher registriert sein.
	 */
	public static function skript_einbinden(): void {
		if ( ! wp_script_is( self::SKRIPT, 'registered' ) ) {
			wp_register_script(
				self::SKRIPT,
				HBAES_REISEKOSTEN_URL . 'admin/js/ohne-neuladen.js',
				array( 'hbaes-rk-reisen' ),
				HBAES_REISEKOSTEN_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
			$daten = array(
				'root'  => esc_url_raw( rest_url( self::NAMESPACE . '/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'texte' => array(
					'laden'      => __( 'Wird gespeichert …', 'hbaes-reisekostenabrechnung' ),
					'hochladen'  => __( 'Wird hochgeladen … {prozent} %', 'hbaes-reisekostenabrechnung' ),
					'fehler'     => __( 'Die Aktion ist fehlgeschlagen. Bitte die Seite neu laden.', 'hbaes-reisekostenabrechnung' ),
					'ziehen'     => __( 'Datei hierher ziehen oder auswählen', 'hbaes-reisekostenabrechnung' ),
					'abbrechen'  => __( 'Abbrechen', 'hbaes-reisekostenabrechnung' ),
					'schliessen' => __( 'Meldung schließen', 'hbaes-reisekostenabrechnung' ),
				),
			);
			wp_add_inline_script( self::SKRIPT, 'window.hbaesRkRest = ' . wp_json_encode( $daten ) . ';', 'before' );
		}
		wp_enqueue_script( self::SKRIPT );
	}

	/**
	 * Routen anlegen.
	 */
	public function routen_anlegen(): void {
		$reise = '/reisen/(?P<id>\d+)';
		$recht = array( $this, 'darf_zugreifen' );

		register_rest_route(
			self::NAMESPACE,
			$reise,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'reise_lesen' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$reise . '/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'status_wechseln' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$reise . '/positionen/(?P<typ>[a-z]+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'position_speichern' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$reise . '/positionen/(?P<typ>[a-z]+)/(?P<pos>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'position_speichern' ),
					'permission_callback' => $recht,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'position_loeschen' ),
					'permission_callback' => $recht,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$reise . '/mahlzeiten',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'mahlzeiten_speichern' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$reise . '/belege',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'beleg_hochladen' ),
				'permission_callback' => $recht,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$reise . '/belege/(?P<beleg>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'beleg_loeschen' ),
				'permission_callback' => $recht,
			)
		);
	}

	/**
	 * Grundrecht wie bei admin-post.php: angemeldet und in irgendeinem Mandanten „erfassen“. Das Recht im Mandanten der
	 * Reise prüfen die Dienste.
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
	 * GET /reisen/<id>: aktueller Stand der Reise (nur mit Leserecht).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reise_lesen( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$daten = $this->stand( (int) $anfrage['id'] );

		return is_wp_error( $daten ) ? $daten : new WP_REST_Response( $daten );
	}

	/**
	 * POST /reisen/<id>/status: neu, grund, erstattet_auf, erstattung_bemerkung.
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function status_wechseln( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$id         = (int) $anfrage['id'];
		$neu        = sanitize_key( $this->text( $anfrage, 'neu' ) );
		$grund      = is_scalar( $anfrage['grund'] ) ? sanitize_textarea_field( (string) $anfrage['grund'] ) : '';
		$erstattung = array(
			'erstattet_auf'        => sanitize_key( $this->text( $anfrage, 'erstattet_auf' ) ),
			'erstattung_bemerkung' => $this->text( $anfrage, 'erstattung_bemerkung' ),
		);
		$reise      = $this->reisen->holen( $id );

		$ergebnis = $this->reise_service->status_wechseln( $id, $neu, get_current_user_id(), $grund, $erstattung );

		return $this->antwort( $ergebnis, $id, Status::wechsel_meldung( $neu, $reise ? (string) $reise->zweck : '' ) );
	}

	/**
	 * POST /reisen/<id>/positionen/<typ>[/<pos>]: Position anlegen oder ändern (Felder wie im Formular).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function position_speichern( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$id      = (int) $anfrage['id'];
		$eingabe = array();
		foreach ( self::POSITIONSFELDER as $feld ) {
			$eingabe[ $feld ] = $this->text( $anfrage, $feld );
		}

		$ergebnis = $this->position_service->position_speichern( sanitize_key( (string) $anfrage['typ'] ), $id, $eingabe, get_current_user_id(), (int) ( $anfrage['pos'] ?? 0 ) );

		return $this->antwort( $ergebnis, $id, __( 'Position gespeichert.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * DELETE /reisen/<id>/positionen/<typ>/<pos>.
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function position_loeschen( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$id       = (int) $anfrage['id'];
		$ergebnis = $this->position_service->position_loeschen( sanitize_key( (string) $anfrage['typ'] ), $id, (int) $anfrage['pos'], get_current_user_id() );

		return $this->antwort( $ergebnis, $id, __( 'Position gelöscht.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * POST /reisen/<id>/mahlzeiten: mahlzeiten[<datum>][fruehstueck|mittagessen|abendessen] = 1 (fehlend = nicht gestellt).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function mahlzeiten_speichern( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$id      = (int) $anfrage['id'];
		$roh     = is_array( $anfrage['mahlzeiten'] ) ? $anfrage['mahlzeiten'] : array();
		$auswahl = array();
		foreach ( $this->reisen->positionen( 'verpflegung', $id ) as $tag ) {
			foreach ( array( 'fruehstueck', 'mittagessen', 'abendessen' ) as $mahlzeit ) {
				$auswahl[ $tag->datum ][ $mahlzeit ] = ! empty( $roh[ $tag->datum ][ $mahlzeit ] );
			}
		}

		$ergebnis = $this->position_service->mahlzeiten_speichern( $id, $auswahl, get_current_user_id() );

		return $this->antwort( $ergebnis, $id, __( 'Mahlzeiten gespeichert, Verpflegung neu berechnet.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * POST /reisen/<id>/belege: Datei „beleg“ (multipart/form-data) und „beschreibung“.
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function beleg_hochladen( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$id      = (int) $anfrage['id'];
		$dateien = $anfrage->get_file_params();
		$datei   = isset( $dateien['beleg'] ) && is_array( $dateien['beleg'] ) ? $dateien['beleg'] : array();

		$ergebnis = $this->beleg_service->hochladen( $id, $datei, $this->text( $anfrage, 'beschreibung' ), get_current_user_id() );

		return $this->antwort( $ergebnis, $id, __( 'Beleg hochgeladen.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * DELETE /reisen/<id>/belege/<beleg>.
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function beleg_loeschen( WP_REST_Request $anfrage ): WP_REST_Response|WP_Error {
		$id       = (int) $anfrage['id'];
		$ergebnis = $this->beleg_service->loeschen( $id, (int) $anfrage['beleg'], get_current_user_id() );

		return $this->antwort( $ergebnis, $id, __( 'Beleg gelöscht.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * Antwort aus dem Ergebnis eines Dienstes.
	 *
	 * @param mixed  $ergebnis Rückgabe des Dienstes (WP_Error bei Fehler).
	 * @param int    $id       Reise-ID.
	 * @param string $meldung  Erfolgsmeldung.
	 * @return WP_REST_Response|WP_Error
	 */
	private function antwort( mixed $ergebnis, int $id, string $meldung ): WP_REST_Response|WP_Error {
		if ( is_wp_error( $ergebnis ) ) {
			return $this->fehler( $ergebnis );
		}

		// Nach dem Statuswechsel darf der Benutzer die Reise unter Umständen nicht mehr sehen: dann ohne Stand.
		$stand = $this->stand( $id );

		return new WP_REST_Response(
			array(
				'meldung' => $meldung,
				'reise'   => is_wp_error( $stand ) ? null : $stand,
			)
		);
	}

	/**
	 * WP_Error eines Dienstes mit HTTP-Status.
	 *
	 * @param WP_Error $fehler Fehler.
	 * @return WP_Error
	 */
	private function fehler( WP_Error $fehler ): WP_Error {
		$code = (string) $fehler->get_error_code();

		return new WP_Error( $code, $fehler->get_error_message(), array( 'status' => self::HTTP_STATUS[ $code ] ?? 400 ) );
	}

	/**
	 * Stand einer Reise für die Oberfläche (nur mit Leserecht).
	 *
	 * @param int $id Reise-ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private function stand( int $id ): array|WP_Error {
		$uid   = get_current_user_id();
		$reise = $this->reisen->holen( $id );
		if ( null === $reise || ! $this->rechte->darf_ansehen( $reise, $uid ) ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Reise nicht gefunden.', 'hbaes-reisekostenabrechnung' ), array( 'status' => 404 ) );
		}

		return array(
			'id'          => (int) $reise->id,
			'mandant'     => Berechtigungen::mandant_von( $reise ),
			'zweck'       => (string) $reise->zweck,
			'status'      => (string) $reise->status,
			'status_text' => Status::bezeichnungen()[ $reise->status ] ?? (string) $reise->status,
			'archiviert'  => Status::ist_archiviert( $reise ),
			'bearbeitbar' => $this->rechte->darf_bearbeiten( $reise, $uid ),
			'summen'      => $this->reisen->summen( $id ),
			'belege'      => count( $this->belege->fuer_reise( $id ) ),
		);
	}

	/**
	 * Textparameter (bereinigt).
	 *
	 * @param WP_REST_Request $anfrage Anfrage.
	 * @param string          $name    Name.
	 * @return string
	 */
	private function text( WP_REST_Request $anfrage, string $name ): string {
		$wert = $anfrage->get_param( $name );

		return is_scalar( $wert ) ? sanitize_text_field( (string) $wert ) : '';
	}
}
