<?php
/**
 * Admin-Bereich: Menü und Seiten.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registriert das Admin-Menü „Reisekosten“.
 */
final class Hbaes_Reisekosten_Admin {

	/**
	 * Slug der Hauptseite.
	 */
	public const MENU_SLUG = 'hbaes-reisekosten';

	/**
	 * Benötigte Berechtigung (später ggf. eigene Capability).
	 */
	public const CAPABILITY = 'manage_options';

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_menu', array( $this, 'menue_anlegen' ) );
	}

	/**
	 * Legt den Menüpunkt an.
	 */
	public function menue_anlegen(): void {
		add_menu_page(
			__( 'Reisekostenabrechnung', 'hbaes-reisekostenabrechnung' ),
			__( 'Reisekosten', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'seite_uebersicht' ),
			'dashicons-car',
			30
		);
	}

	/**
	 * Rendert die Übersichtsseite.
	 */
	public function seite_uebersicht(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p><?php esc_html_e( 'Hier entsteht die Reisekostenabrechnung.', 'hbaes-reisekostenabrechnung' ); ?></p>
		</div>
		<?php
	}
}
