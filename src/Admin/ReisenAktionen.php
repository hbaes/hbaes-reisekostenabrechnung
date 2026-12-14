<?php
/**
 * Formular-Handler (admin-post.php) für Reisen, Positionen, Belege und PDF.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Belege\BelegDownload;
use Hbaes\Reisekosten\Belege\BelegService;
use Hbaes\Reisekosten\Pdf\PdfExport;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\PositionService;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\ReiseService;
use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ablauf jedes Handlers: Nonce und Grundrecht prüfen → Fachlogik aufrufen → Meldung merken → Redirect.
 * Fachlogik und Rechteprüfung im Detail liegen in den Diensten (ReiseService, PositionService, BelegService …).
 */
final class ReisenAktionen {

	use SeitenHilfen;

	/**
	 * Aktionen für admin-post.php => Handler-Methode (Nonces pro Objekt, z. B. hbaes_rk_status_<id>).
	 */
	private const AKTIONEN = array(
		'hbaes_rk_reise_speichern'      => 'reise_speichern',
		'hbaes_rk_reise_loeschen'       => 'reise_loeschen',
		'hbaes_rk_status'               => 'status_aendern',
		'hbaes_rk_position_speichern'   => 'position_speichern',
		'hbaes_rk_position_loeschen'    => 'position_loeschen',
		'hbaes_rk_mahlzeiten_speichern' => 'mahlzeiten_speichern',
		'hbaes_rk_beleg_hochladen'      => 'beleg_hochladen',
		'hbaes_rk_beleg_loeschen'       => 'beleg_loeschen',
		'hbaes_rk_beleg_herunterladen'  => 'beleg_herunterladen',
		'hbaes_rk_pdf'                  => 'pdf_herunterladen',
	);

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param ReiseRepository $reisen           Lesezugriff auf Reisen.
	 * @param ReiseService    $reise_service    Schreiben von Reisen.
	 * @param PositionService $position_service Schreiben von Positionen.
	 * @param BelegService    $beleg_service    Ablage und Löschen von Belegen.
	 * @param BelegDownload   $beleg_download   Download von Belegen.
	 * @param PdfExport       $pdf_export       PDF-Ausgabe.
	 * @param Berechtigungen  $rechte           Grundrecht in irgendeinem Mandanten.
	 */
	public function __construct(
		private readonly ReiseRepository $reisen,
		private readonly ReiseService $reise_service,
		private readonly PositionService $position_service,
		private readonly BelegService $beleg_service,
		private readonly BelegDownload $beleg_download,
		private readonly PdfExport $pdf_export,
		private readonly Berechtigungen $rechte,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		foreach ( self::AKTIONEN as $aktion => $methode ) {
			add_action( 'admin_post_' . $aktion, array( $this, $methode ) );
		}
	}

	/**
	 * Reise anlegen oder Kopfdaten speichern.
	 */
	public function reise_speichern(): void {
		$this->anfrage_pruefen( 'hbaes_rk_reise_speichern' );

		$id      = $this->post_int( 'reise_id' );
		$uid     = get_current_user_id();
		$eingabe = array(
			'zweck'       => $this->post_text( 'zweck' ),
			'reiseziel'   => $this->post_text( 'reiseziel' ),
			'mitreisende' => $this->post_text( 'mitreisende' ),
			'beginn'      => $this->post_text( 'beginn' ),
			'ende'        => $this->post_text( 'ende' ),
			'bemerkung'   => isset( $_POST['bemerkung'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bemerkung'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- In anfrage_pruefen() geprüft.
			'mandant_id'  => $this->post_int( 'mandant_id' ),
		);

		$ergebnis = $id > 0
			? $this->reise_service->aktualisieren( $id, $eingabe, $uid )
			: $this->reise_service->anlegen( $eingabe, $uid );

		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message(), $eingabe );
			$this->weiter(
				$id > 0 ? ReisenSeite::url(
					array(
						'aktion' => 'bearbeiten',
						'reise'  => $id,
					)
				) : admin_url( 'admin.php?page=' . ReisenSeite::SLUG_NEU )
			);
		}

		$this->merken( 'success', $id > 0 ? __( 'Reise gespeichert.', 'hbaes-reisekostenabrechnung' ) : __( 'Reise angelegt. Jetzt Fahrten, Übernachtungen und Belege erfassen.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter(
			ReisenSeite::url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $id > 0 ? $id : (int) $ergebnis,
				)
			)
		);
	}

	/**
	 * Reise löschen.
	 */
	public function reise_loeschen(): void {
		$id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_reise_loeschen_' . $id );

		$ergebnis = $this->reise_service->loeschen( $id, get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message() );
			$this->weiter(
				ReisenSeite::url(
					array(
						'aktion' => 'ansehen',
						'reise'  => $id,
					)
				)
			);
		}

		$this->merken( 'success', __( 'Reise gelöscht.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( ReisenSeite::url() );
	}

	/**
	 * Status ändern (Einreichen, Zurückziehen, Genehmigen, Ablehnen, Erstatten).
	 */
	public function status_aendern(): void {
		$id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_status_' . $id );

		$neu   = sanitize_key( $this->post_text( 'neu' ) );
		$reise = $this->reisen->holen( $id );
		$zweck = $reise ? $reise->zweck : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce oben geprüft.
		$grund = isset( $_POST['grund'] ) && is_scalar( $_POST['grund'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['grund'] ) ) : '';

		// Genehmiger und Abrechnung kehren nach der Entscheidung zu ihrer Liste zurück.
		$von = array(
			Status::GENEHMIGT => 'genehmigen',
			Status::ABGELEHNT => 'genehmigen',
			Status::ERSTATTET => 'erstatten',
		)[ $neu ] ?? '';

		$erstattung = array(
			'erstattet_auf'        => sanitize_key( $this->post_text( 'erstattet_auf' ) ),
			'erstattung_bemerkung' => $this->post_text( 'erstattung_bemerkung' ),
		);

		$ergebnis = $this->reise_service->status_wechseln( $id, $neu, get_current_user_id(), $grund, $erstattung );

		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message(), array_merge( array( '_neu' => $neu ), $erstattung ) );
			$this->weiter(
				ReisenSeite::url(
					array_filter(
						array(
							'aktion' => 'ansehen',
							'reise'  => $id,
							'von'    => $von,
						)
					)
				)
			);
		}

		$texte = array(
			Status::EINGEREICHT => __( 'Reise eingereicht.', 'hbaes-reisekostenabrechnung' ),
			Status::ENTWURF     => __( 'Reise zurückgezogen – sie kann wieder bearbeitet werden.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			Status::GENEHMIGT   => __( 'Reise „%s“ genehmigt.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			Status::ABGELEHNT   => __( 'Reise „%s“ abgelehnt.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			Status::ERSTATTET   => __( 'Reise „%s“ als erstattet markiert.', 'hbaes-reisekostenabrechnung' ),
		);
		$this->merken( 'success', sprintf( $texte[ $neu ] ?? __( 'Status geändert.', 'hbaes-reisekostenabrechnung' ), $zweck ) );

		if ( 'genehmigen' === $von ) {
			$this->weiter( admin_url( 'admin.php?page=' . ReisenSeite::SLUG_GENEHMIGEN ) );
		}
		if ( 'erstatten' === $von ) {
			$this->weiter( admin_url( 'admin.php?page=' . ReisenSeite::SLUG_ERSTATTEN ) );
		}
		$this->weiter(
			ReisenSeite::url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $id,
				)
			)
		);
	}

	/**
	 * Fahrt- oder Übernachtungsposition speichern.
	 */
	public function position_speichern(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_position_speichern_' . $reise_id );

		$typ     = sanitize_key( $this->post_text( 'typ' ) );
		$pos_id  = $this->post_int( 'pos_id' );
		$eingabe = array(
			'datum'                 => $this->post_text( 'datum' ),
			'verkehrsmittel'        => $this->post_text( 'verkehrsmittel' ),
			'strecke'               => $this->post_text( 'strecke' ),
			'kilometer'             => $this->post_text( 'kilometer' ),
			'betrag'                => $this->post_text( 'betrag' ),
			'naechte'               => $this->post_text( 'naechte' ),
			'unterkunft'            => $this->post_text( 'unterkunft' ),
			'fruehstueck_inklusive' => $this->post_text( 'fruehstueck_inklusive' ),
			'spesenart'             => $this->post_text( 'spesenart' ),
			'spesenart_wahl'        => $this->post_text( 'spesenart_wahl' ),
			'menge'                 => $this->post_text( 'menge' ),
			'beleg_id'              => $this->post_text( 'beleg_id' ),
		);

		$ergebnis = $this->position_service->position_speichern( $typ, $reise_id, $eingabe, get_current_user_id(), $pos_id );

		if ( is_wp_error( $ergebnis ) ) {
			$this->merken(
				'error',
				$ergebnis->get_error_message(),
				$eingabe + array(
					'_typ' => $typ,
					'_pos' => $pos_id,
				)
			);
			$this->weiter(
				$pos_id > 0
					? ReisenSeite::url(
						array(
							'aktion' => 'position',
							'reise'  => $reise_id,
							'typ'    => $typ,
							'pos'    => $pos_id,
						)
					)
					: ReisenSeite::url(
						array(
							'aktion' => 'ansehen',
							'reise'  => $reise_id,
						)
					) . '#rk-' . $typ
			);
		}

		$this->merken( 'success', __( 'Position gespeichert.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter(
			ReisenSeite::url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $reise_id,
				)
			) . '#rk-' . $typ
		);
	}

	/**
	 * Fahrt- oder Übernachtungsposition löschen.
	 */
	public function position_loeschen(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$typ      = sanitize_key( $this->post_text( 'typ' ) );
		$pos_id   = $this->post_int( 'pos_id' );
		$this->anfrage_pruefen( 'hbaes_rk_position_loeschen_' . $typ . '_' . $pos_id );

		$ergebnis = $this->position_service->position_loeschen( $typ, $reise_id, $pos_id, get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Position gelöscht.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter(
			ReisenSeite::url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $reise_id,
				)
			) . '#rk-' . $typ
		);
	}

	/**
	 * Gestellte Mahlzeiten speichern.
	 */
	public function mahlzeiten_speichern(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_mahlzeiten_' . $reise_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce oben geprüft; es wird nur das Vorhandensein der Schlüssel ausgewertet.
		$roh     = isset( $_POST['mahlzeiten'] ) && is_array( $_POST['mahlzeiten'] ) ? wp_unslash( $_POST['mahlzeiten'] ) : array();
		$auswahl = array();
		foreach ( $this->reisen->positionen( 'verpflegung', $reise_id ) as $tag ) {
			foreach ( array( 'fruehstueck', 'mittagessen', 'abendessen' ) as $mahlzeit ) {
				$auswahl[ $tag->datum ][ $mahlzeit ] = ! empty( $roh[ $tag->datum ][ $mahlzeit ] );
			}
		}

		$ergebnis = $this->position_service->mahlzeiten_speichern( $reise_id, $auswahl, get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Mahlzeiten gespeichert, Verpflegung neu berechnet.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter(
			ReisenSeite::url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $reise_id,
				)
			) . '#rk-verpflegung'
		);
	}

	/**
	 * Beleg hochladen.
	 */
	public function beleg_hochladen(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_beleg_hochladen_' . $reise_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce geprüft; Datei wird in Belege::ablegen() validiert.
		$datei = isset( $_FILES['beleg'] ) && is_array( $_FILES['beleg'] ) ? $_FILES['beleg'] : array();

		$ergebnis = $this->beleg_service->hochladen( $reise_id, $datei, $this->post_text( 'beschreibung' ), get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Beleg hochgeladen.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter(
			ReisenSeite::url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $reise_id,
				)
			) . '#rk-belege'
		);
	}

	/**
	 * Beleg löschen.
	 */
	public function beleg_loeschen(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$beleg_id = $this->post_int( 'beleg_id' );
		$this->anfrage_pruefen( 'hbaes_rk_beleg_loeschen_' . $beleg_id );

		$ergebnis = $this->beleg_service->loeschen( $reise_id, $beleg_id, get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Beleg gelöscht.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter(
			ReisenSeite::url(
				array(
					'aktion' => 'ansehen',
					'reise'  => $reise_id,
				)
			) . '#rk-belege'
		);
	}

	/**
	 * Beleg herunterladen (GET mit Nonce).
	 */
	public function beleg_herunterladen(): void {
		$beleg_id = isset( $_GET['beleg'] ) ? absint( $_GET['beleg'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce folgt.
		$this->anfrage_pruefen( 'hbaes_rk_beleg_' . $beleg_id );

		$this->beleg_download->ausliefern( $beleg_id, get_current_user_id() );
	}

	/**
	 * Abrechnung als PDF herunterladen (GET mit Nonce).
	 */
	public function pdf_herunterladen(): void {
		$reise_id = isset( $_GET['reise'] ) ? absint( $_GET['reise'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce folgt.
		$this->anfrage_pruefen( 'hbaes_rk_pdf_' . $reise_id );

		$this->pdf_export->ausliefern( $reise_id, get_current_user_id() );
	}

	/**
	 * Weiterleiten und beenden. Kam das Formular aus einem Block (Feld rk_ziel), geht es zurück auf dessen Seite
	 * (überschreibt SeitenHilfen::weiter()).
	 *
	 * @param string $url Ziel im Backend.
	 * @return never
	 */
	protected function weiter( string $url ): never {
		$basis = $this->frontend_basis();
		if ( '' !== $basis ) {
			$url = ReisenSeite::frontend_ziel( $url, $basis );
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Rücksprungadresse aus dem Feld rk_ziel: nur Seiten dieser Website außerhalb von wp-admin, sonst leer.
	 *
	 * @return string
	 */
	private function frontend_basis(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird vor jeder Weiterleitung in anfrage_pruefen() geprüft.
		$ziel = isset( $_POST[ ReisenSeite::ZIEL_FELD ] ) && is_scalar( $_POST[ ReisenSeite::ZIEL_FELD ] ) ? esc_url_raw( wp_unslash( (string) $_POST[ ReisenSeite::ZIEL_FELD ] ) ) : '';
		if ( '' === $ziel ) {
			return '';
		}

		$ziel = (string) wp_validate_redirect( $ziel, '' );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' === $ziel || wp_parse_url( $ziel, PHP_URL_HOST ) !== $host || str_starts_with( $ziel, admin_url() ) ) {
			return '';
		}

		return strtok( $ziel, '#' );
	}

	/**
	 * Prüft Nonce und Grundrecht einer schreibenden Anfrage.
	 *
	 * @param string $nonce_aktion Nonce-Aktion.
	 */
	private function anfrage_pruefen( string $nonce_aktion ): void {
		check_admin_referer( $nonce_aktion );
		$this->darf_erfassen_oder_sterben();
	}

	/**
	 * Textfeld aus $_POST (Nonce wird vorher in anfrage_pruefen() geprüft).
	 *
	 * @param string $name Feldname.
	 * @return string
	 */
	private function post_text( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) ) : '';
	}

	/**
	 * Ganzzahl aus $_POST.
	 *
	 * @param string $name Feldname.
	 * @return int
	 */
	private function post_int( string $name ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? absint( $_POST[ $name ] ) : 0;
	}

	/**
	 * Bricht ab, wenn der Benutzer in keinem Mandanten Reisekosten erfassen darf. Das Recht im Mandanten der Reise
	 * prüfen die Dienste (ein Block kann einen anderen Mandanten zeigen als den aktiven im Backend).
	 */
	private function darf_erfassen_oder_sterben(): void {
		if ( ! $this->rechte->kann_irgendwo( get_current_user_id(), Rollen::CAP_ERFASSEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}
	}
}
