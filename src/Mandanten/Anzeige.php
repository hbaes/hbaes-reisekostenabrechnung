<?php
/**
 * Mandantenname in Überschriften und Umschalter des aktiven Mandanten im Backend.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten;

use Hbaes\Reisekosten\Reisen\Saetze;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mandantenname in Überschriften und Umschalter des aktiven Mandanten im Backend.
 */
final class Anzeige {

	/** Aktion (admin-post.php) zum Wechseln des aktiven Mandanten. */
	public const AKTION_WECHSELN = 'hbaes_rk_mandant_wechseln';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Kontext           $kontext   Aktiver Mandant.
	 * @param MandantRepository $mandanten Mandanten.
	 * @param Saetze            $saetze    Einstellung „Mandant in Überschriften“.
	 */
	public function __construct(
		private readonly Kontext $kontext,
		private readonly MandantRepository $mandanten,
		private readonly Saetze $saetze,
	) {}

	/**
	 * Hooks registrieren (nur im Backend).
	 */
	public function registrieren(): void {
		add_action( 'all_admin_notices', array( $this, 'umschalter_ausgeben' ) );
		add_action( 'admin_post_' . self::AKTION_WECHSELN, array( $this, 'wechseln' ) );
	}

	/**
	 * Aktiver Mandant des angemeldeten Benutzers.
	 *
	 * @return int
	 */
	public function aktiv(): int {
		return $this->kontext->aktiv( get_current_user_id() );
	}

	/**
	 * Name eines Mandanten (Standard: der aktive).
	 *
	 * @param int|null $mandant Mandanten-ID.
	 * @return string
	 */
	public function name( ?int $mandant = null ): string {
		return $this->mandanten->name( $mandant ?? $this->aktiv() );
	}

	/**
	 * Überschrift mit Mandantenname, wenn die Einstellung des Mandanten es vorsieht, z. B. „Meine Reisen – Musterverein“.
	 *
	 * @param string   $titel   Überschrift.
	 * @param int|null $mandant Mandant (Standard: der aktive).
	 * @return string Unescaped.
	 */
	public function ueberschrift( string $titel, ?int $mandant = null ): string {
		$mandant = $mandant ?? $this->aktiv();

		if ( ! $this->saetze->mandant_in_ueberschrift( $mandant ) ) {
			return $titel;
		}

		return $titel . ' – ' . $this->mandanten->name( $mandant );
	}

	/**
	 * Umschalter oberhalb der Plugin-Seiten, wenn der Benutzer mehr als einen Mandanten hat.
	 */
	public function umschalter_ausgeben(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Seitenerkennung.
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! str_starts_with( $seite, 'hbaes-reisekosten' ) ) {
			return;
		}

		$uid   = get_current_user_id();
		$ids   = $this->kontext->mandanten_fuer( $uid );
		$aktiv = $this->kontext->aktiv( $uid );
		if ( count( $ids ) < 2 ) {
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="hbaes-rk-mandant-wahl" style="margin:12px 20px 0 2px;display:flex;gap:8px;align-items:center">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::AKTION_WECHSELN ) . '">';
		wp_nonce_field( self::AKTION_WECHSELN );
		echo '<label for="hbaes-rk-mandant"><strong>' . esc_html__( 'Mandant:', 'hbaes-reisekostenabrechnung' ) . '</strong></label>';
		echo '<select id="hbaes-rk-mandant" name="mandant" onchange="this.form.submit()">';
		foreach ( $ids as $id ) {
			printf( '<option value="%d"%s>%s</option>', (int) $id, selected( $id, $aktiv, false ), esc_html( $this->mandanten->name( $id ) ) );
		}
		echo '</select>';
		echo '<noscript><button type="submit" class="button">' . esc_html__( 'Wechseln', 'hbaes-reisekostenabrechnung' ) . '</button></noscript>';
		echo '</form>';
	}

	/**
	 * Handler: aktiven Mandanten wechseln und zur vorherigen Plugin-Seite zurück (Detail- und Bearbeitungsseiten einer
	 * Reise gehören zum alten Mandanten, deshalb zurück auf die Startseite der jeweiligen Liste).
	 */
	public function wechseln(): never {
		check_admin_referer( self::AKTION_WECHSELN );

		$mandant = isset( $_POST['mandant'] ) ? absint( wp_unslash( $_POST['mandant'] ) ) : 0;
		$this->kontext->setzen( get_current_user_id(), $mandant );

		$ziel     = admin_url( 'admin.php?page=hbaes-reisekosten' );
		$herkunft = wp_get_referer();
		if ( $herkunft ) {
			$teile = wp_parse_url( $herkunft );
			parse_str( $teile['query'] ?? '', $parameter );
			$seite = sanitize_key( (string) ( $parameter['page'] ?? '' ) );
			if ( str_starts_with( $seite, 'hbaes-reisekosten' ) ) {
				$ziel = admin_url( 'admin.php?page=' . $seite );
			}
		}

		wp_safe_redirect( $ziel );
		exit;
	}
}
