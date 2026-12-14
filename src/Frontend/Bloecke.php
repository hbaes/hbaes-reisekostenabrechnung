<?php
/**
 * Gutenberg-Blöcke „Reisekosten: Erfassung“ und „Reisekosten: Meine Reisen“ (dynamisch, Ausgabe über ReisenSeite).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Frontend;

use Hbaes\Reisekosten\Admin\ReisenSeite;
use Hbaes\Reisekosten\Rechte\Rollen;
use WP_Post;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registriert die Blöcke und gibt sie mit Rechteprüfung aus.
 *
 * Beide Blöcke zeigen dieselbe Frontend-Ansicht (Liste, Neue Reise, Detail, Bearbeiten, Positionen) und unterscheiden sich
 * nur in der Startansicht. Formulare gehen wie im Backend an admin-post.php (gleiche Nonces, Rechte und Dienste), das
 * Feld rk_ziel führt danach zurück auf die Seite des Blocks.
 */
final class Bloecke {

	/**
	 * Blockname => Startansicht.
	 */
	public const BLOECKE = array(
		'hbaes-reisekosten/erfassung'    => 'neu',
		'hbaes-reisekosten/meine-reisen' => 'liste',
	);

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param ReisenSeite $seite Ansichten der Reisen (Vorlagen wie im Backend).
	 */
	public function __construct(
		private readonly ReisenSeite $seite,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'init', array( $this, 'bloecke_registrieren' ) );
		add_action( 'template_redirect', array( $this, 'nicht_cachen' ) );
	}

	/**
	 * Skripte, Stile und Blöcke registrieren.
	 */
	public function bloecke_registrieren(): void {
		wp_register_script(
			'hbaes-rk-bloecke',
			HBAES_REISEKOSTEN_URL . 'blocks/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			HBAES_REISEKOSTEN_VERSION,
			true
		);
		wp_set_script_translations( 'hbaes-rk-bloecke', 'hbaes-reisekostenabrechnung', HBAES_REISEKOSTEN_DIR . 'languages' );

		// Dasselbe Skript wie im Backend (Betrag berechnen, Dauer-Vorschau, Spesenarten).
		wp_register_script(
			'hbaes-rk-reisen',
			HBAES_REISEKOSTEN_URL . 'admin/js/reisen.js',
			array(),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_register_style( 'hbaes-rk-frontend', HBAES_REISEKOSTEN_URL . 'blocks/frontend.css', array(), HBAES_REISEKOSTEN_VERSION );

		foreach ( self::BLOECKE as $name => $start ) {
			register_block_type(
				HBAES_REISEKOSTEN_DIR . 'blocks/' . substr( $name, strlen( 'hbaes-reisekosten/' ) ),
				array(
					'render_callback' => fn(): string => $this->ausgeben( $start ),
				)
			);
		}
	}

	/**
	 * Ausgabe eines Blocks mit Rechteprüfung.
	 *
	 * @param string $start Startansicht (liste oder neu).
	 * @return string HTML.
	 */
	public function ausgeben( string $start ): string {
		ob_start();
		echo '<div ' . get_block_wrapper_attributes( array( 'class' => 'hbaes-rk-frontend' ) ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escaped selbst.

		if ( ! is_user_logged_in() ) {
			printf(
				'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'Bitte melde dich an, um deine Reisekosten zu erfassen.', 'hbaes-reisekostenabrechnung' ),
				esc_url( wp_login_url( $this->aktuelle_url() ) ),
				esc_html__( 'Anmelden', 'hbaes-reisekostenabrechnung' )
			);
		} elseif ( ! current_user_can( Rollen::CAP_ERFASSEN ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Keine Berechtigung: Du darfst keine Reisekosten erfassen.', 'hbaes-reisekostenabrechnung' )
			);
		} else {
			wp_enqueue_script( 'hbaes-rk-reisen' );
			$this->seite->frontend_ausgeben( $start, $this->basis() );
		}

		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * Seiten mit den Blöcken nicht cachen (persönliche Daten, Nonces).
	 */
	public function nicht_cachen(): void {
		$post = get_queried_object();
		if ( ! is_singular() || ! $post instanceof WP_Post ) {
			return;
		}

		foreach ( array_keys( self::BLOECKE ) as $name ) {
			if ( has_block( $name, $post ) ) {
				nocache_headers();
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true );
				}
				return;
			}
		}
	}

	/**
	 * Adresse der Seite mit dem Block, ohne rk_-Parameter.
	 *
	 * @return string
	 */
	private function basis(): string {
		$id  = get_queried_object_id();
		$url = $id > 0 ? get_permalink( $id ) : false;

		return remove_query_arg( array_values( ReisenSeite::FRONTEND_PARAMETER ), $url ? $url : home_url( '/' ) );
	}

	/**
	 * Aktuelle Adresse samt Parametern (Rücksprung nach der Anmeldung).
	 *
	 * @return string
	 */
	private function aktuelle_url(): string {
		$basis     = $this->basis();
		$parameter = array();
		foreach ( ReisenSeite::FRONTEND_PARAMETER as $schluessel ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
			if ( isset( $_GET[ $schluessel ] ) && is_scalar( $_GET[ $schluessel ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
				$parameter[ $schluessel ] = sanitize_key( wp_unslash( (string) $_GET[ $schluessel ] ) );
			}
		}

		return add_query_arg( $parameter, $basis );
	}
}
