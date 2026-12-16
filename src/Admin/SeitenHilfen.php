<?php
/**
 * Gemeinsame Hilfen der Admin-Seiten: Meldungen, Hinweise, Formatierung, Rechteprüfung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wird von ReisenSeite und Uebersicht genutzt.
 * Meldungen laufen über dasselbe Transient, damit sie seitenübergreifend nach Redirects erscheinen.
 */
trait SeitenHilfen {

	/**
	 * Eingaben aus einem fehlgeschlagenen Formular (zum erneuten Befüllen).
	 *
	 * @var array<string, mixed>
	 */
	protected array $alte_eingabe = array();

	/**
	 * Einträge je Seite des aktuellen Benutzers (Ansicht anpassen), für data-pro-seite und serverseitiges Blättern.
	 *
	 * @return int
	 */
	protected function pro_seite(): int {
		return Seitenweise::pro_seite();
	}

	/**
	 * Bricht ab, wenn der Benutzer die Capability nicht hat.
	 *
	 * @param string $capability Benötigtes Recht.
	 */
	protected function darf_oder_sterben( string $capability ): void {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Merkt eine Meldung (und ggf. Eingaben) für die nächste Seite.
	 *
	 * @param string               $typ     success, error oder info.
	 * @param string               $text    Meldung.
	 * @param array<string, mixed> $eingabe Formularwerte zum erneuten Befüllen.
	 */
	protected function merken( string $typ, string $text, array $eingabe = array() ): void {
		set_transient(
			'hbaes_rk_meldung_' . get_current_user_id(),
			array(
				'typ'     => $typ,
				'text'    => $text,
				'eingabe' => $eingabe,
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Gibt eine gemerkte Meldung aus und übernimmt gemerkte Eingaben.
	 */
	protected function meldungen_ausgeben(): void {
		$schluessel = 'hbaes_rk_meldung_' . get_current_user_id();
		$meldung    = get_transient( $schluessel );

		if ( ! is_array( $meldung ) ) {
			return;
		}

		delete_transient( $schluessel );
		$this->alte_eingabe = is_array( $meldung['eingabe'] ?? null ) ? $meldung['eingabe'] : array();
		$this->hinweis( (string) $meldung['typ'], (string) $meldung['text'] );
	}

	/**
	 * Admin-Hinweis.
	 *
	 * @param string $typ  success, error, warning oder info.
	 * @param string $text Meldung.
	 */
	protected function hinweis( string $typ, string $text ): void {
		$typ = in_array( $typ, array( 'success', 'error', 'warning', 'info' ), true ) ? $typ : 'info';
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $typ ), esc_html( $text ) );
	}

	/**
	 * Link „Zurück“.
	 *
	 * @param string $url Ziel.
	 */
	protected function zurueck_link( string $url ): void {
		printf(
			'<p class="hbaes-rk-zurueck"><a class="button hbaes-rk-zurueck-knopf" href="%s"><span aria-hidden="true">&larr;</span> %s</a></p>',
			esc_url( $url ),
			esc_html__( 'Zurück', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Weiterleiten und beenden.
	 *
	 * @param string $url Ziel.
	 * @return never
	 */
	protected function weiter( string $url ): never {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Betrag formatieren.
	 *
	 * @param float $betrag Betrag.
	 * @return string
	 */
	protected function geld( float $betrag ): string {
		return number_format_i18n( $betrag, 2 ) . ' €';
	}

	/**
	 * Status einer Reise als farbiges Badge, bei archivierten Reisen mit zweitem Badge „archiviert“.
	 *
	 * @param object $reise Reise (Felder status, archiviert_am).
	 */
	protected function status_marke( object $reise ): void {
		$status = (string) $reise->status;
		printf(
			'<span class="hbaes-rk-status hbaes-rk-status--%s">%s</span>',
			esc_attr( sanitize_html_class( $status ) ),
			esc_html( Status::bezeichnungen()[ $status ] ?? $status )
		);
		if ( Status::ist_archiviert( $reise ) ) {
			printf( '<span class="hbaes-rk-status hbaes-rk-status--archiviert">%s</span>', esc_html__( 'archiviert', 'hbaes-reisekostenabrechnung' ) );
		}
	}

	/**
	 * Zeitraum einer Reise.
	 *
	 * @param object $reise Reise.
	 * @return string
	 */
	protected function zeitraum( object $reise ): string {
		return mysql2date( 'd.m.Y H:i', $reise->beginn ) . ' – ' . mysql2date( 'd.m.Y H:i', $reise->ende );
	}

	/**
	 * Anzeigename eines Benutzers.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return string
	 */
	protected function benutzername( int $benutzer_id ): string {
		$benutzer = get_userdata( $benutzer_id );

		return $benutzer ? $benutzer->display_name : sprintf( '#%d', $benutzer_id );
	}

	/**
	 * Gibt den Hinweis aus, dass der Antragsteller selbst entschieden bzw. erstattet hat (Supervisor).
	 *
	 * @param bool $anzeigen Hinweis ausgeben (sonst nichts).
	 */
	protected function ohne_vier_augen_hinweis( bool $anzeigen ): void {
		if ( $anzeigen ) {
			echo ' <strong class="hbaes-rk-warnung">' . esc_html__( '– eigene Reise, ohne Vier-Augen-Prinzip', 'hbaes-reisekostenabrechnung' ) . '</strong>';
		}
	}
}
