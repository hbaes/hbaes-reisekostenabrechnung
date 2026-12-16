<?php
/**
 * Zentrale Plugin-Klasse: baut den Container und registriert alle Hooks.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten;

use Hbaes\Reisekosten\Admin\Admin;
use Hbaes\Reisekosten\Admin\App;
use Hbaes\Reisekosten\Frontend\Bloecke;
use Hbaes\Reisekosten\Infrastruktur\Ereignisse;
use Hbaes\Reisekosten\Installation\Deinstallation;
use Hbaes\Reisekosten\Installation\Installer;
use Hbaes\Reisekosten\Installation\Schema;
use Hbaes\Reisekosten\Installation\Speicherort;
use Hbaes\Reisekosten\Installation\Wartung;
use Hbaes\Reisekosten\Integration\Members;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\Zuordnungen;
use Hbaes\Reisekosten\Reisen\Benachrichtigungen;
use Hbaes\Reisekosten\Reisen\ReiseService;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Rest\AppApi;
use Hbaes\Reisekosten\Rest\RestApi;
use wpdb;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einstiegspunkt des Plugins (Singleton). Alle übrigen Objekte kommen aus dem Container.
 */
final class Plugin {

	/**
	 * Einzige Instanz.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instanz = null;

	/**
	 * Container mit allen Diensten.
	 *
	 * @var Container
	 */
	private Container $container;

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
	private function __construct() {
		$this->container = new Container();
		$this->container->fabrik(
			wpdb::class,
			static function (): wpdb {
				global $wpdb;
				return $wpdb;
			}
		);
	}

	/**
	 * Container mit allen Diensten (z. B. für Tests oder Erweiterungen).
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Kurzform für $this->container()->holen().
	 *
	 * @template T of object
	 * @param class-string<T> $klasse Klasse.
	 * @return T
	 */
	public function holen( string $klasse ): object {
		return $this->container->holen( $klasse );
	}

	/**
	 * Hängt das Plugin in WordPress ein.
	 */
	public function starten(): void {
		add_action( 'init', array( $this, 'textdomain_laden' ) );

		// Schema nach Plugin-Updates nachziehen (Aktivierungs-Hook läuft bei Updates nicht).
		add_action( 'plugins_loaded', fn() => $this->holen( Schema::class )->schema_pruefen() );

		// Tägliche Wartung: alte Backups, alte Protokolleinträge und abgelaufene Einträge im Papierkorb löschen.
		add_action( Wartung::CRON_HOOK, fn() => $this->holen( Wartung::class )->ausfuehren() );
		add_action( 'init', fn() => $this->holen( Wartung::class )->planen() );

		// Ereignisse außerhalb der Datenschicht protokollieren (Einstellungen, Rollen, Benutzer).
		$this->holen( Ereignisse::class )->registrieren();

		// E-Mail-Benachrichtigungen bei Statuswechseln (Action aus ReiseService::status_wechseln()).
		$this->holen( Benachrichtigungen::class )->registrieren();

		// Abgerechnete Kostenarten geändert: Entwürfe angleichen. Über add_option läuft das Speichern, wenn die alten Sätze
		// den Standardwerten entsprachen (register_setting 'default').
		// Gilt für die Sätze jedes Mandanten (Optionsname mit Mandant), nur dessen Entwürfe werden angeglichen.
		$angleichen = function ( $option, $alt, $neu ): void {
			$mandant = Saetze::mandant_aus_option( (string) $option );
			if ( null === $mandant ) {
				return;
			}
			$schalter = array( 'verpflegung_abrechnen', 'uebernachtungen_abrechnen' );
			$standard = $this->holen( Saetze::class )->standard();
			foreach ( $schalter as $schluessel ) {
				$vorher  = (float) ( is_array( $alt ) && isset( $alt[ $schluessel ] ) ? $alt[ $schluessel ] : $standard[ $schluessel ] );
				$nachher = (float) ( is_array( $neu ) && isset( $neu[ $schluessel ] ) ? $neu[ $schluessel ] : $standard[ $schluessel ] );
				if ( $vorher !== $nachher ) {
					$this->holen( ReiseService::class )->entwuerfe_angleichen( null, $mandant );
					return;
				}
			}
		};
		add_action( 'updated_option', $angleichen, 20, 3 );
		add_action( 'added_option', fn( $option, $neu ) => $angleichen( $option, null, $neu ), 20, 2 );

		// Rollen-Mapping: nach jedem Abgleich von Azure-Sync die Rollen aller Mandanten an die Gruppen angleichen.
		add_action( 'hbaes_azuresync_abgeschlossen', fn() => $this->holen( Zuordnungen::class )->abgleichen( null, 'azuresync' ), 20, 0 );

		// Aktiver Mandant: Rechte des aktiven Mandanten als Rechte ohne Kennung (Menüs, current_user_can()).
		$this->holen( Kontext::class )->registrieren();

		// Speicherorte überwachen (Umzug bei geänderter Konstante, Hinweise).
		$this->holen( Speicherort::class )->registrieren();

		// Rechte und Rollen im Rollen-Editor von Members als Gruppe „Reisekosten“ (Members ist Pflicht).
		$this->holen( Members::class )->registrieren();

		// Gutenberg-Blöcke „Erfassung“ und „Meine Reisen“ (Frontend, Formulare laufen über admin-post.php).
		$this->holen( Bloecke::class )->registrieren();

		// REST-API für die Detailseite ohne Neuladen (Backend und Blöcke).
		$this->holen( RestApi::class )->registrieren();
		$this->holen( AppApi::class )->registrieren();

		if ( is_admin() ) {
			$this->holen( Admin::class )->registrieren();
			$this->holen( App::class )->registrieren();
		}
	}

	/**
	 * Aktivierungs-Hook.
	 */
	public function aktivieren(): void {
		$this->holen( Installer::class )->aktivieren();
	}

	/**
	 * Deaktivierungs-Hook.
	 */
	public function deaktivieren(): void {
		$this->holen( Installer::class )->deaktivieren();
	}

	/**
	 * Deinstallation (aus uninstall.php): Backup, danach alle Daten entfernen.
	 */
	public function deinstallieren(): void {
		$this->holen( Deinstallation::class )->ausfuehren();
	}

	/**
	 * Lädt die Übersetzungen aus /languages.
	 */
	public function textdomain_laden(): void {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Das Plugin läuft auch außerhalb von wordpress.org mit Übersetzungen im eigenen Ordner languages/.
		load_plugin_textdomain(
			'hbaes-reisekostenabrechnung',
			false,
			dirname( plugin_basename( HBAES_REISEKOSTEN_FILE ) ) . '/languages'
		);
	}
}
