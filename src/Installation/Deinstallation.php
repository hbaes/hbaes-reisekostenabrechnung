<?php
/**
 * Entfernt alle Plugin-Daten beim Löschen über das Backend – erst nach einem erfolgreichen Backup.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\Zuordnungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ablauf: Cron entfernen, Belege an den aktuellen Speicherort holen, Backup erstellen
 * (Tabellen inkl. Log, Sätze, Benutzerzuordnung, Belege), danach Tabellen, Optionen und Rollen löschen.
 * Bei erneuter Installation wird das Backup automatisch wiederhergestellt.
 *
 * Schlägt das Backup fehl oder gibt es noch nicht migrierte Daten in den alten Tabellen, wird nichts gelöscht.
 */
final class Deinstallation {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank   $db          Datenbankzugriff.
	 * @param Log         $log         Protokoll.
	 * @param Rollen      $rollen      Rollen und Capabilities.
	 * @param Backup      $backup      Backup und Wiederherstellung.
	 * @param Speicherort $speicherort Umzug der Ordner.
	 * @param Wartung     $wartung     Täglicher Cron.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Rollen $rollen,
		private readonly Backup $backup,
		private readonly Speicherort $speicherort,
		private readonly Wartung $wartung,
	) {}

	/**
	 * Führt die Deinstallation aus.
	 *
	 * @return bool True, wenn die Daten entfernt wurden.
	 */
	public function ausfuehren(): bool {
		$wpdb = $this->db->wpdb;

		$this->wartung->planung_entfernen();

		// Belege ggf. erst an den aktuellen Speicherort holen, damit das Backup sie vollständig erfasst.
		$this->speicherort->pruefen();

		// Landet noch im Backup und ist nach einer Wiederherstellung im Protokoll sichtbar.
		$this->log->info( 'plugin', 'Deinstallation: Backup wird erstellt, danach werden alle Daten entfernt.' );

		// Alte Tabellen bis Schema 8 ({prefix}rk_…) mit Daten bedeuten eine fehlgeschlagene Migration.
		// Das Backup enthält sie nicht, deshalb in diesem Fall nichts löschen.
		foreach ( $this->db->alle_tabellen() as $kurzname ) {
			$alt = $this->db->alte_tabelle( $kurzname );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $this->db->existiert( $alt ) && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $alt ) ) > 0 ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( 'hbaes Reisekostenabrechnung: Tabelle %s enthält noch nicht migrierte Daten – Daten wurden NICHT gelöscht.', $alt ) );
				return false;
			}
		}

		// Ohne erfolgreiches Backup keine Daten löschen.
		if ( ! $this->backup->erstellen() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'hbaes Reisekostenabrechnung: Backup fehlgeschlagen – Daten wurden NICHT gelöscht.' );
			return false;
		}

		// Tabellen löschen (inkl. Log), außerdem leere Reste der alten Tabellen bis Schema 8.
		foreach ( $this->db->alle_tabellen() as $kurzname ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->db->tabelle( $kurzname ) ) );
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->db->alte_tabelle( $kurzname ) ) );
			// phpcs:enable
		}

		// Optionen, Rollen und Capabilities entfernen. Der Belegordner liegt bereits im Backup.
		delete_option( Schema::OPTION_SCHEMA );
		// Sätze, Spesenarten und Zuordnungen aller Mandanten (…_saetze, …_saetze_m2 …).
		foreach ( array( Saetze::OPTION, Spesenarten::OPTION, Zuordnungen::OPTION ) as $option ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$namen = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name = %s OR option_name LIKE %s', $wpdb->options, $option, $wpdb->esc_like( $option . '_m' ) . '%' ) );
			foreach ( $namen as $name ) {
				delete_option( $name );
			}
		}
		delete_metadata( 'user', 0, Kontext::META, '', true );
		delete_metadata( 'user', 0, Zuordnungen::META, '', true );
		delete_option( Schema::OPTION_SPERRE );
		delete_option( Backup::OPTION_WARNUNGEN );
		delete_option( Speicherort::OPTION );
		$this->rollen->entfernen();

		return true;
	}
}
