<?php
/**
 * Admin-Bereich: Menü und Seiten.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registriert das Admin-Menü „Reisekosten“ mit Unterseiten.
 */
final class Admin {

	/**
	 * Slug der Hauptseite.
	 */
	public const MENU_SLUG = ReisenSeite::SLUG;

	/**
	 * Handle des gemeinsamen Stylesheets (Backend und Blöcke).
	 */
	public const STIL = 'hbaes-rk-basis';

	/**
	 * Benötigte Berechtigung für das Menü (alle Rechtegruppen haben sie).
	 */
	public const CAPABILITY = Rollen::CAP_ERFASSEN;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param ReisenSeite     $reisen_seite  Erfassung, Genehmigen, Erstatten.
	 * @param ReisenAktionen  $aktionen      Formular-Handler (admin-post.php).
	 * @param Uebersicht      $uebersicht    Übersicht und Archiv.
	 * @param Einstellungen   $einstellungen Einstellungsseite.
	 * @param Protokoll       $protokoll     Protokollseite.
	 * @param PapierkorbSeite $papierkorb    Papierkorb.
	 * @param ReiseRepository $reisen        Lesezugriff auf Reisen (Zähler im Menü).
	 * @param Berechtigungen  $rechte        Rechte (eigene Reisen in den Zählern beim Supervisor).
	 * @param MandantenSeite  $mandanten     Mandanten verwalten (nur globaler Admin).
	 * @param Kontext         $kontext       Aktiver Mandant (Zähler im Menü).
	 * @param Anzeige         $anzeige       Umschalter des aktiven Mandanten.
	 * @param UeberSeite      $ueber         Seite „Über“.
	 */
	public function __construct(
		private readonly ReisenSeite $reisen_seite,
		private readonly ReisenAktionen $aktionen,
		private readonly Uebersicht $uebersicht,
		private readonly Einstellungen $einstellungen,
		private readonly Protokoll $protokoll,
		private readonly PapierkorbSeite $papierkorb,
		private readonly ReiseRepository $reisen,
		private readonly Berechtigungen $rechte,
		private readonly MandantenSeite $mandanten,
		private readonly Kontext $kontext,
		private readonly Anzeige $anzeige,
		private readonly UeberSeite $ueber,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_menu', array( $this, 'menue_anlegen' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'stile_laden' ) );
		Seitenweise::registrieren();
		$this->reisen_seite->registrieren();
		$this->aktionen->registrieren();
		$this->uebersicht->registrieren();
		$this->einstellungen->registrieren();
		$this->protokoll->registrieren();
		$this->papierkorb->registrieren();
		$this->mandanten->registrieren();
		$this->anzeige->registrieren();
	}

	/**
	 * Lädt das gemeinsame Stylesheet (Status-Badges, Karten, mobile Tabellen) und das Reiter-Skript auf allen
	 * Reisekosten-Seiten.
	 *
	 * @param string $hook_suffix Kennung der Admin-Seite.
	 */
	public function stile_laden( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, self::MENU_SLUG ) ) {
			return;
		}

		wp_enqueue_style( self::STIL, HBAES_REISEKOSTEN_URL . 'admin/css/reisekosten.css', array(), HBAES_REISEKOSTEN_VERSION );

		// Blättern und Filter über Listen-Tabellen; ohne data-pro-seite bzw. Filterleiste tut das Skript nichts.
		wp_enqueue_script(
			'hbaes-rk-tabellenfilter',
			HBAES_REISEKOSTEN_URL . 'admin/js/tabellenfilter.js',
			array(),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		Seitenweise::texte_einbinden( 'hbaes-rk-tabellenfilter' );

		// Filter der Rollentabelle (Mandanten); ohne die Tabelle tut das Skript nichts.
		wp_enqueue_script(
			'hbaes-rk-rollenfilter',
			HBAES_REISEKOSTEN_URL . 'admin/js/rollenfilter.js',
			array( 'hbaes-rk-tabellenfilter' ),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Reiter (Einstellungen, Mandanten); ohne passenden Container tut das Skript nichts.
		wp_enqueue_script(
			'hbaes-rk-reiter',
			HBAES_REISEKOSTEN_URL . 'admin/js/reiter.js',
			array(),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Legt Hauptmenü und Unterpunkte an.
	 */
	public function menue_anlegen(): void {
		add_menu_page(
			__( 'hbaes Reisekostenabrechnung', 'hbaes-reisekostenabrechnung' ),
			__( 'Reisekosten', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this->reisen_seite, 'seite_ausgeben' ),
			'dashicons-car',
			30
		);

		// Erster Unterpunkt mit gleichem Slug benennt den automatischen Eintrag um.
		// Erster Untermenüpunkt = Hauptseite: das Dashboard.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Dashboard', 'hbaes-reisekostenabrechnung' ),
			__( 'Dashboard', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this->reisen_seite, 'seite_ausgeben' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ),
			__( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			ReisenSeite::SLUG_MEINE,
			array( $this->reisen_seite, 'seite_meine' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Neue Reise', 'hbaes-reisekostenabrechnung' ),
			__( 'Neue Reise', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			ReisenSeite::SLUG_NEU,
			array( $this->reisen_seite, 'seite_neu' )
		);

		$uid     = get_current_user_id();
		$mandant = $this->kontext->aktiv( $uid );

		if ( current_user_can( Rollen::CAP_GENEHMIGEN ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Reisen genehmigen', 'hbaes-reisekostenabrechnung' ),
				__( 'Zu genehmigen', 'hbaes-reisekostenabrechnung' ) . $this->zaehler( $this->reisen->anzahl_nach_status( Status::EINGEREICHT, $this->rechte->listen_ausschluss( $uid, $mandant ), $mandant ) ),
				Rollen::CAP_GENEHMIGEN,
				ReisenSeite::SLUG_GENEHMIGEN,
				array( $this->reisen_seite, 'seite_genehmigen' )
			);
		}

		if ( current_user_can( Rollen::CAP_ERSTATTEN ) ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Reisen erstatten', 'hbaes-reisekostenabrechnung' ),
				__( 'Zu erstatten', 'hbaes-reisekostenabrechnung' ) . $this->zaehler( $this->reisen->anzahl_nach_status( Status::GENEHMIGT, $this->rechte->listen_ausschluss( $uid, $mandant ), $mandant ) ),
				Rollen::CAP_ERSTATTEN,
				ReisenSeite::SLUG_ERSTATTEN,
				array( $this->reisen_seite, 'seite_erstatten' )
			);
		}

		// Übersicht und Archiv: für Genehmiger, Abrechnung und Reisekosten-Admin (Menü braucht genau eine Capability).
		$cap = $this->uebersicht->menue_capability();
		if ( null !== $cap ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Übersicht aller Reisen', 'hbaes-reisekostenabrechnung' ),
				__( 'Übersicht', 'hbaes-reisekostenabrechnung' ),
				$cap,
				Uebersicht::SLUG,
				array( $this->uebersicht, 'seite_uebersicht' )
			);
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Reisekosten – Archiv', 'hbaes-reisekostenabrechnung' ),
				__( 'Archiv', 'hbaes-reisekostenabrechnung' ),
				$cap,
				Uebersicht::SLUG_ARCHIV,
				array( $this->uebersicht, 'seite_archiv' )
			);
		}

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Einstellungen', 'hbaes-reisekostenabrechnung' ),
			__( 'Einstellungen', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_VERWALTEN,
			Einstellungen::SEITEN_SLUG,
			array( $this->einstellungen, 'seite_ausgeben' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Papierkorb', 'hbaes-reisekostenabrechnung' ),
			__( 'Papierkorb', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_VERWALTEN,
			PapierkorbSeite::SEITEN_SLUG,
			array( $this->papierkorb, 'seite_ausgeben' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Mandanten', 'hbaes-reisekostenabrechnung' ),
			__( 'Mandanten', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_MANDANTEN,
			MandantenSeite::SEITEN_SLUG,
			array( $this->mandanten, 'seite_ausgeben' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Protokoll', 'hbaes-reisekostenabrechnung' ),
			__( 'Protokoll', 'hbaes-reisekostenabrechnung' ),
			Rollen::CAP_VERWALTEN,
			Protokoll::SEITEN_SLUG,
			array( $this->protokoll, 'seite_ausgeben' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reisekosten – Über', 'hbaes-reisekostenabrechnung' ),
			__( 'Über', 'hbaes-reisekostenabrechnung' ),
			self::CAPABILITY,
			UeberSeite::SEITEN_SLUG,
			array( $this->ueber, 'seite_ausgeben' )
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
