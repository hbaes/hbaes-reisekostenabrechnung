<?php
/**
 * Zentrale Plugin-Klasse: registriert alle Hooks.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten;

use Hbaes\Reisekosten\Admin\Admin;
use Hbaes\Reisekosten\Infrastruktur\Ereignisse;
use Hbaes\Reisekosten\Installation\Installer;
use Hbaes\Reisekosten\Installation\Speicherort;
use Hbaes\Reisekosten\Installation\Wartung;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bootstrap des Plugins (Singleton).
 */
final class Plugin {

	/**
	 * Einzige Instanz.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instanz = null;

	/**
	 * Liefert die einzige Instanz.
	 *
	 * @return Plugin
	 */
	public static function instanz(): Plugin {
		if ( null === self::$instanz ) {
			self::$instanz = new self();
		}

		return self::$instanz;
	}

	/**
	 * Privater Konstruktor – Instanz nur über instanz().
	 */
	private function __construct() {}

	/**
	 * Hängt das Plugin in WordPress ein.
	 */
	public function starten(): void {
		add_action( 'init', array( $this, 'textdomain_laden' ) );

		// Schema nach Plugin-Updates nachziehen (Aktivierungs-Hook läuft bei Updates nicht).
		add_action( 'plugins_loaded', array( Installer::class, 'schema_pruefen' ) );

		// Tägliche Wartung: alte Backups und alte Protokolleinträge löschen.
		add_action( Wartung::CRON_HOOK, array( Wartung::class, 'ausfuehren' ) );
		add_action( 'init', array( Wartung::class, 'planen' ) );

		// Ereignisse außerhalb der Datenschicht protokollieren (Einstellungen, Rollen, Benutzer).
		Ereignisse::registrieren();

		// Speicherorte überwachen (Umzug bei geänderter Konstante, Hinweise).
		Speicherort::registrieren();

		if ( is_admin() ) {
			( new Admin() )->registrieren();
		}
	}

	/**
	 * Lädt die Übersetzungen aus /languages.
	 */
	public function textdomain_laden(): void {
		load_plugin_textdomain(
			'hbaes-reisekostenabrechnung',
			false,
			dirname( plugin_basename( HBAES_REISEKOSTEN_FILE ) ) . '/languages'
		);
	}
}
