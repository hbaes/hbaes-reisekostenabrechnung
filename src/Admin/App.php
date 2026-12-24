<?php
/**
 * Neue Oberfläche des Arbeitsbereichs (React-App ohne Build, ab 3.0.0).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Rest\RestApi;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entscheidet, ob die Seiten des Arbeitsbereichs (Dashboard, Meine Reisen, Neue Reise, Detail, Zu genehmigen, Zu
 * erstatten, Übersicht, Archiv) die App statt der klassischen Ausgabe zeigen, und bindet sie ein.
 *
 * Gilt, wenn der Schalter `neue_oberflaeche` im aktiven Mandanten an ist und der Benutzer nicht über „Klassische
 * Ansicht“ zurückgeschaltet hat (User-Meta `hbaes_reisekosten_klassisch`). Die App liest Ansicht und Reise aus der URL,
 * deshalb öffnen alte Links und die Links aus den E-Mails dieselbe Reise. Die Blöcke im Frontend bleiben klassisch.
 */
final class App {

	/**
	 * User-Meta: 1 = klassische Ansicht gewählt.
	 */
	public const META_KLASSISCH = 'hbaes_reisekosten_klassisch';

	/**
	 * Handle des Skripts.
	 */
	public const SKRIPT = 'hbaes-rk-app';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Saetze  $saetze  Schalter je Mandant.
	 * @param Kontext $kontext Aktiver Mandant.
	 */
	public function __construct(
		private readonly Saetze $saetze,
		private readonly Kontext $kontext,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_init', array( $this, 'umschalten' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'skript_laden' ) );
		add_action( 'all_admin_notices', array( $this, 'hinweis_klassisch' ), 20 );
	}

	/**
	 * Auf den klassischen Seiten des Arbeitsbereichs ein Link zurück zur neuen Oberfläche, wenn der Benutzer selbst auf
	 * „Klassische Ansicht“ geschaltet hat und die neue Oberfläche im Mandanten an ist.
	 */
	public function hinweis_klassisch(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$uid   = get_current_user_id();
		if ( ! isset( self::seiten()[ $seite ] ) || '1' !== (string) get_user_meta( $uid, self::META_KLASSISCH, true ) || ! $this->saetze->neue_oberflaeche( $this->kontext->aktiv( $uid ) ) ) {
			return;
		}

		printf(
			'<p class="hbaes-rk-ansicht-wechsel">%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'Du nutzt die klassische Ansicht.', 'hbaes-reisekostenabrechnung' ),
			esc_url( self::umschalt_url( 'neu' ) ),
			esc_html__( 'Zur neuen Oberfläche', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Seiten-Slugs des Arbeitsbereichs → Startansicht der App.
	 *
	 * @return array<string, string>
	 */
	public static function seiten(): array {
		return array(
			ReisenSeite::SLUG            => 'dashboard',
			ReisenSeite::SLUG_MEINE      => 'meine',
			ReisenSeite::SLUG_NEU        => 'neu',
			ReisenSeite::SLUG_GENEHMIGEN => 'genehmigen',
			ReisenSeite::SLUG_ERSTATTEN  => 'erstatten',
			Uebersicht::SLUG             => 'uebersicht',
			Uebersicht::SLUG_ARCHIV      => 'archiv',
		);
	}

	/**
	 * Zeigt der aktuelle Benutzer die neue Oberfläche?
	 *
	 * @return bool
	 */
	public function aktiv(): bool {
		$uid = get_current_user_id();
		if ( $uid <= 0 || '1' === (string) get_user_meta( $uid, self::META_KLASSISCH, true ) ) {
			return false;
		}

		return $this->saetze->neue_oberflaeche( $this->kontext->aktiv( $uid ) );
	}

	/**
	 * Link zum Umschalten (klassisch|neu) auf die aktuelle Seite, mit Nonce (nicht HTML-kodiert).
	 *
	 * @param string $ziel Ziel: klassisch oder neu.
	 * @param string $url  Seite (leer = aktuelle Anfrage).
	 * @return string
	 */
	public static function umschalt_url( string $ziel, string $url = '' ): string {
		if ( '' === $url ) {
			$url = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : admin_url( 'admin.php?page=' . ReisenSeite::SLUG );
		}

		// Ohne HTML-Kodierung (nicht wp_nonce_url()); ausgegeben wird immer über esc_url().
		return add_query_arg(
			array(
				'hbaes_rk_ansicht' => 'neu' === $ziel ? 'neu' : 'klassisch',
				'_wpnonce'         => wp_create_nonce( 'hbaes_rk_ansicht' ),
			),
			remove_query_arg( array( 'hbaes_rk_ansicht', '_wpnonce' ), $url )
		);
	}

	/**
	 * Speichert die Wahl des Benutzers (GET `hbaes_rk_ansicht=klassisch|neu` mit Nonce) und lädt die Seite ohne den
	 * Parameter neu.
	 */
	public function umschalten(): void {
		if ( ! isset( $_GET['hbaes_rk_ansicht'], $_GET['_wpnonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'hbaes_rk_ansicht' ) ) {
			return;
		}
		// Nur Benutzer des Arbeitsbereichs (gespeichert wird nur eine eigene Einstellung im User-Meta).
		if ( ! current_user_can( Rollen::CAP_ERFASSEN ) ) {
			return;
		}

		$klassisch = 'klassisch' === sanitize_key( wp_unslash( $_GET['hbaes_rk_ansicht'] ) );
		if ( $klassisch ) {
			update_user_meta( get_current_user_id(), self::META_KLASSISCH, '1' );
		} else {
			delete_user_meta( get_current_user_id(), self::META_KLASSISCH );
		}

		$ziel = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : admin_url( 'admin.php?page=' . ReisenSeite::SLUG );
		wp_safe_redirect( remove_query_arg( array( 'hbaes_rk_ansicht', '_wpnonce' ), $ziel ) );
		exit;
	}

	/**
	 * Gibt die Hülle der App aus, wenn sie für diese Seite gilt.
	 *
	 * @param string $ansicht Startansicht (siehe seiten()).
	 * @return bool True: App ausgegeben, die klassische Ausgabe entfällt.
	 */
	public function ausgeben( string $ansicht ): bool {
		if ( ! $this->aktiv() ) {
			return false;
		}

		$klassisch = self::umschalt_url( 'klassisch' );
		echo '<div class="wrap hbaes-rk-app-huelle">';
		printf(
			'<div id="hbaes-rk-app" class="hbaes-rk-app" data-ansicht="%1$s"><p class="hbaes-rk-app-laden">%2$s <a href="%3$s">%4$s</a></p></div>',
			esc_attr( $ansicht ),
			esc_html__( 'Die Oberfläche wird geladen …', 'hbaes-reisekostenabrechnung' ),
			esc_url( $klassisch ),
			esc_html__( 'Klassische Ansicht öffnen', 'hbaes-reisekostenabrechnung' )
		);
		printf(
			'<noscript><div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div></noscript>',
			esc_html__( 'Die neue Oberfläche braucht JavaScript.', 'hbaes-reisekostenabrechnung' ),
			esc_url( $klassisch ),
			esc_html__( 'Klassische Ansicht öffnen', 'hbaes-reisekostenabrechnung' )
		);
		echo '</div>';

		return true;
	}

	/**
	 * Bindet die App auf den Seiten des Arbeitsbereichs ein (nur, wenn sie gilt).
	 *
	 * @param string $hook_suffix Kennung der Admin-Seite.
	 */
	public function skript_laden( string $hook_suffix ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! isset( self::seiten()[ $seite ] ) || ! str_contains( $hook_suffix, $seite ) || ! $this->aktiv() ) {
			return;
		}

		wp_enqueue_style( 'wp-components' );
		wp_enqueue_script(
			self::SKRIPT,
			HBAES_REISEKOSTEN_URL . 'admin/js/app/app.js',
			array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-url' ),
			HBAES_REISEKOSTEN_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::SKRIPT, 'hbaes-reisekostenabrechnung', HBAES_REISEKOSTEN_DIR . 'languages' );

		$seiten = array();
		foreach ( self::seiten() as $slug => $ansicht ) {
			$seiten[ $ansicht ] = $slug;
		}
		wp_add_inline_script(
			self::SKRIPT,
			'window.hbaesRkApp = ' . wp_json_encode(
				array(
					'admin'     => admin_url( 'admin.php' ),
					'seiten'    => $seiten,
					'namespace' => RestApi::NAMESPACE,
					'ansichtNonce' => wp_create_nonce( 'hbaes_rk_ansicht' ),
					'sprache'   => str_replace( '_', '-', get_user_locale() ),
				)
			) . ';',
			'before'
		);
	}
}
