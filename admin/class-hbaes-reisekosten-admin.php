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

require_once HBAES_REISEKOSTEN_DIR . 'admin/trait-hbaes-reisekosten-seiten-hilfen.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-reisen-seite.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-uebersicht.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-einstellungen.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-protokoll.php';
require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-papierkorb.php';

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
	 * Übersicht und Archiv.
	 *
	 * @var Hbaes_Reisekosten_Uebersicht
	 */
	private Hbaes_Reisekosten_Uebersicht $uebersicht;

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
	 * Papierkorb.
	 *
	 * @var Hbaes_Reisekosten_Papierkorb
	 */
	private Hbaes_Reisekosten_Papierkorb $papierkorb;

	/**
	 * Konstruktor.
	 */
	public function __construct() {
		$this->reisen        = new Hbaes_Reisekosten_Reisen_Seite();
		$this->uebersicht    = new Hbaes_Reisekosten_Uebersicht();
		$this->einstellungen = new Hbaes_Reisekosten_Einstellungen();
		$this->protokoll     = new Hbaes_Reisekosten_Protokoll();
		$this->papierkorb    = new Hbaes_Reisekosten_Papierkorb();
	}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_menu', array( $this, 'menue_anlegen' ) );
		$this->reisen->registrieren();
		$this->uebersicht->registrieren();
		$this->einstellungen->registrieren();
		$this->protokoll->registrieren();
		$this->papierkorb->registrieren();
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

		$uid = get_current_user_id();

		if ( current_user_can( Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Reisen genehmigen', 'hbaes-reisekostenabrechnung' ),
				__( 'Zu genehmigen', 'hbaes-reisekostenabrechnung' ) . $this->zaehler( Hbaes_Reisekosten_Reisen::anzahl_nach_status( Hbaes_Reisekosten_Status::EINGEREICHT, $uid ) ),
				Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN,
				Hbaes_Reisekosten_Reisen_Seite::SLUG_GENEHMIGEN,
				array( $this->reisen, 'seite_genehmigen' )
			);
		}

		if ( current_user_can( Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Reisen erstatten', 'hbaes-reisekostenabrechnung' ),
				__( 'Zu erstatten', 'hbaes-reisekostenabrechnung' ) . $this->zaehler( Hbaes_Reisekosten_Reisen::anzahl_nach_status( Hbaes_Reisekosten_Status::GENEHMIGT, $uid ) ),
				Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN,
				Hbaes_Reisekosten_Reisen_Seite::SLUG_ERSTATTEN,
				array( $this->reisen, 'seite_erstatten' )
			);
		}

		// Übersicht und Archiv: für Genehmiger, Abrechnung und Reisekosten-Admin (Menü braucht genau eine Capability).
		$cap = Hbaes_Reisekosten_Uebersicht::menue_capability();
		if ( null !== $cap ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Übersicht aller Reisen', 'hbaes-reisekostenabrechnung' ),
				__( 'Übersicht', 'hbaes-reisekostenabrechnung' ),
				$cap,
				Hbaes_Reisekosten_Uebersicht::SLUG,
				array( $this->uebersicht, 'seite_uebersicht' )
			);
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Reisekosten – Archiv', 'hbaes-reisekostenabrechnung' ),
				__( 'Archiv', 'hbaes-reisekostenabrechnung' ),
				$cap,
				Hbaes_Reisekosten_Uebersicht::SLUG_ARCHIV,
				array( $this->uebersicht, 'seite_archiv' )
			);
		}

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
			__( 'Reisekosten – Papierkorb', 'hbaes-reisekostenabrechnung' ),
			__( 'Papierkorb', 'hbaes-reisekostenabrechnung' ),
			Hbaes_Reisekosten_Rollen::CAP_VERWALTEN,
			Hbaes_Reisekosten_Papierkorb::SEITEN_SLUG,
			array( $this->papierkorb, 'seite_ausgeben' )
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
	 * Zähler-Blase für einen Menüpunkt (WordPress-Stil), leer bei 0.
	 *
	 * @param int $anzahl Anzahl offener Vorgänge.
	 * @return string HTML.
	 */
	private function zaehler( int $anzahl ): string {
		if ( $anzahl < 1 ) {
			return '';
		}

		return sprintf(
			' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>',
			$anzahl,
			/* translators: %d: Anzahl. */
			esc_html( sprintf( _n( '%d offen', '%d offen', $anzahl, 'hbaes-reisekostenabrechnung' ), $anzahl ) )
		);
	}
}
