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

require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-reisen-seite.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-einstellungen.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-protokoll.php';

/**
 * Registriert das Admin-Menü „Reisekosten“ mit Unterseiten.
 */
final class Hbaes_Reisekosten_Admin {

	/**
	 * Slug der Hauptseite.
	 */
	public const MENU_SLUG = Hbaes_Reisekosten_Reisen_Seite::SLUG;

	/**
	 * Benötigte Berechtigung für das Menü (alle Rechtegruppen haben sie).
	 */
	public const CAPABILITY = Hbaes_Reisekosten_Rollen::CAP_ERFASSEN;

	/**
	 * Erfassung von Reisen.
	 *
	 * @var Hbaes_Reisekosten_Reisen_Seite
	 */
	private Hbaes_Reisekosten_Reisen_Seite $reisen;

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
		$this->reisen        = new Hbaes_Reisekosten_Reisen_Seite();
		$this->einstellungen = new Hbaes_Reisekosten_Einstellungen();
		$this->protokoll     = new Hbaes_Reisekosten_Protokoll();
	}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_menu', array( $this, 'menue_anlegen' ) );
		$this->reisen->registrieren();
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
			array( $this->reisen, 'seite_ausgeben' ),
			'dashicons-car',
			30
		);

		// Erster Unterpunkt mit gleichem Slug benennt den automatischen Eintrag um.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ),
			__( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this->reisen, 'seite_ausgeben' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Neue Reise', 'hbaes-reisekostenabrechnung' ),
			__( 'Neue Reise', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			Hbaes_Reisekosten_Reisen_Seite::SLUG_NEU,
			array( $this->reisen, 'seite_neu' )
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
}
