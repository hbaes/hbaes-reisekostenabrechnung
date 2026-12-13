<?php
/**
 * Entfernt alle Plugin-Daten beim Löschen über das Backend.
 *
 * Vorher wird ein Backup (Tabellen inkl. Log, Sätze, Benutzerzuordnung, Belege) unter
 * uploads/hbaes-reisekosten-backup/<Zeitstempel>/ angelegt. Bei erneuter
 * Installation wird es automatisch wiederhergestellt. Schlägt das Backup
 * fehl, wird nichts gelöscht.
 *
 * @package HbaesReisekosten
 */

// Nur über den WordPress-Deinstallationsprozess ausführen.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/vendor/autoload.php';

\Hbaes\Reisekosten\Installation\Wartung::planung_entfernen();

// Belege ggf. erst an den aktuellen Speicherort holen, damit das Backup sie vollständig erfasst.
\Hbaes\Reisekosten\Installation\Speicherort::pruefen();

// Landet noch im Backup und ist nach einer Wiederherstellung im Protokoll sichtbar.
\Hbaes\Reisekosten\Infrastruktur\Log::info( 'plugin', 'Deinstallation: Backup wird erstellt, danach werden alle Daten entfernt.' );

global $wpdb;

// Alte Tabellen bis Schema 8 ({prefix}rk_…) mit Daten bedeuten eine fehlgeschlagene Migration.
// Das Backup enthält sie nicht, deshalb in diesem Fall nichts löschen.
foreach ( \Hbaes\Reisekosten\Infrastruktur\Db::alle_tabellen() as $kurzname ) {
	$alt = \Hbaes\Reisekosten\Infrastruktur\Db::alte_tabelle( $kurzname );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( \Hbaes\Reisekosten\Infrastruktur\Db::existiert( $alt ) && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $alt ) ) > 0 ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( 'Reisekostenabrechnung: Tabelle %s enthält noch nicht migrierte Daten – Daten wurden NICHT gelöscht.', $alt ) );
		return;
	}
}

// Ohne erfolgreiches Backup keine Daten löschen.
if ( ! \Hbaes\Reisekosten\Installation\Backup::erstellen() ) {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	error_log( 'Reisekostenabrechnung: Backup fehlgeschlagen – Daten wurden NICHT gelöscht.' );
	return;
}

// Tabellen löschen (inkl. Log), außerdem leere Reste der alten Tabellen bis Schema 8.
foreach ( \Hbaes\Reisekosten\Infrastruktur\Db::alle_tabellen() as $kurzname ) {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', \Hbaes\Reisekosten\Infrastruktur\Db::tabelle( $kurzname ) ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', \Hbaes\Reisekosten\Infrastruktur\Db::alte_tabelle( $kurzname ) ) );
	// phpcs:enable
}

// Optionen, Rollen und Capabilities entfernen. Der Belegordner liegt bereits im Backup.
delete_option( \Hbaes\Reisekosten\Installation\Installer::OPTION_SCHEMA );
delete_option( \Hbaes\Reisekosten\Installation\Installer::OPTION_SAETZE );
delete_option( \Hbaes\Reisekosten\Installation\Installer::OPTION_SPERRE );
delete_option( \Hbaes\Reisekosten\Installation\Backup::OPTION_WARNUNGEN );
delete_option( \Hbaes\Reisekosten\Installation\Speicherort::OPTION );
\Hbaes\Reisekosten\Rechte\Rollen::entfernen();
