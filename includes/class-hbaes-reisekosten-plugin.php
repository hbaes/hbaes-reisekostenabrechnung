<?php
/**
 * Zentrale Plugin-Klasse: registriert alle Hooks.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bootstrap des Plugins (Singleton).
 */
final class Hbaes_Reisekosten_Plugin {

	/**
	 * Einzige Instanz.
	 *
	 * @var Hbaes_Reisekosten_Plugin|null
	 */
	private static ?Hbaes_Reisekosten_Plugin $instanz = null;

	/**
	 * Liefert die einzige Instanz.
	 *
	 * @return Hbaes_Reisekosten_Plugin
	 */
	public static function instanz(): Hbaes_Reisekosten_Plugin {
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
		add_action( 'plugins_loaded', array( 'Hbaes_Reisekosten_Installer', 'schema_pruefen' ) );

		// Tägliche Wartung: alte Backups und alte Protokolleinträge löschen.
		add_action( Hbaes_Reisekosten_Wartung::CRON_HOOK, array( 'Hbaes_Reisekosten_Wartung', 'ausfuehren' ) );
		add_action( 'init', array( 'Hbaes_Reisekosten_Wartung', 'planen' ) );

		// Ereignisse außerhalb der Datenschicht protokollieren (Einstellungen, Rollen, Benutzer).
		Hbaes_Reisekosten_Ereignisse::registrieren();

		// Speicherorte überwachen (Umzug bei geänderter Konstante, Hinweise).
		Hbaes_Reisekosten_Speicherort::registrieren();

		if ( is_admin() ) {
			require_once HBAES_REISEKOSTEN_DIR . 'admin/class-hbaes-reisekosten-admin.php';
			( new Hbaes_Reisekosten_Admin() )->registrieren();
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
