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

require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-einstellungen.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-protokoll.php';

/**
 * Registriert das Admin-Menü „Reisekosten“ mit Unterseiten.
 */
final class Hbaes_Reisekosten_Admin {

	/**
	 * Slug der Hauptseite.
	 */
	public const MENU_SLUG = 'hbaes-reisekosten';

	/**
	 * Benötigte Berechtigung für das Menü (alle Rechtegruppen haben sie).
	 */
	public const CAPABILITY = Hbaes_Reisekosten_Rollen::CAP_ERFASSEN;

	/**
	 * Einstellungsseite.
	 *
	 * @var Hbaes_Reisekosten_Einstellungen
	 */
	private Hbaes_Reisekosten_Einstellungen $einstellungen;

	/**
	 * Protokollseite.
	 *
	 * @var Hbaes_Reisekosten_Protokoll
	 */
	private Hbaes_Reisekosten_Protokoll $protokoll;

	/**
	 * Konstruktor.
	 */
	public function __construct() {
		$this->einstellungen = new Hbaes_Reisekosten_Einstellungen();
		$this->protokoll     = new Hbaes_Reisekosten_Protokoll();
	}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_menu', array( $this, 'menue_anlegen' ) );
		$this->einstellungen->registrieren();
		$this->protokoll->registrieren();
	}

	/**
	 * Legt Hauptmenü und Unterpunkte an.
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

		// Erster Unterpunkt mit gleichem Slug benennt den automatischen Eintrag um.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekostenabrechnung', 'hbaes-reisekostenabrechnung' ),
			__( 'Übersicht', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'seite_uebersicht' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Einstellungen', 'hbaes-reisekostenabrechnung' ),
			__( 'Einstellungen', 'hbaes-reisekostenabrechnung' ),
			Hbaes_Reisekosten_Rollen::CAP_VERWALTEN,
			Hbaes_Reisekosten_Einstellungen::SEITEN_SLUG,
			array( $this->einstellungen, 'seite_ausgeben' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Protokoll', 'hbaes-reisekostenabrechnung' ),
			__( 'Protokoll', 'hbaes-reisekostenabrechnung' ),
			Hbaes_Reisekosten_Rollen::CAP_VERWALTEN,
			Hbaes_Reisekosten_Protokoll::SEITEN_SLUG,
			array( $this->protokoll, 'seite_ausgeben' )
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
