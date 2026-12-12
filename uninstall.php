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

require_once __DIR__ . '/includes/class-hbaes-reisekosten-db.php';
require_once __DIR__ . '/includes/class-hbaes-reisekosten-rollen.php';
require_once __DIR__ . '/includes/class-hbaes-reisekosten-log.php';
require_once __DIR__ . '/includes/class-hbaes-reisekosten-installer.php';
require_once __DIR__ . '/includes/class-hbaes-reisekosten-backup.php';
require_once __DIR__ . '/includes/class-hbaes-reisekosten-wartung.php';
require_once __DIR__ . '/includes/class-hbaes-reisekosten-speicherort.php';

Hbaes_Reisekosten_Wartung::planung_entfernen();

// Belege ggf. erst an den aktuellen Speicherort holen, damit das Backup sie vollständig erfasst.
Hbaes_Reisekosten_Speicherort::pruefen();

// Landet noch im Backup und ist nach einer Wiederherstellung im Protokoll sichtbar.
Hbaes_Reisekosten_Log::info( 'plugin', 'Deinstallation: Backup wird erstellt, danach werden alle Daten entfernt.' );

global $wpdb;

// Alte Tabellen bis Schema 8 ({prefix}rk_…) mit Daten bedeuten eine fehlgeschlagene Migration.
// Das Backup enthält sie nicht, deshalb in diesem Fall nichts löschen.
foreach ( Hbaes_Reisekosten_Db::alle_tabellen() as $kurzname ) {
	$alt = Hbaes_Reisekosten_Db::alte_tabelle( $kurzname );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( Hbaes_Reisekosten_Db::existiert( $alt ) && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $alt ) ) > 0 ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( 'Reisekostenabrechnung: Tabelle %s enthält noch nicht migrierte Daten – Daten wurden NICHT gelöscht.', $alt ) );
		return;
	}
}

// Ohne erfolgreiches Backup keine Daten löschen.
if ( ! Hbaes_Reisekosten_Backup::erstellen() ) {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	error_log( 'Reisekostenabrechnung: Backup fehlgeschlagen – Daten wurden NICHT gelöscht.' );
	return;
}

// Tabellen löschen (inkl. Log), außerdem leere Reste der alten Tabellen bis Schema 8.
foreach ( Hbaes_Reisekosten_Db::alle_tabellen() as $kurzname ) {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Hbaes_Reisekosten_Db::tabelle( $kurzname ) ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Hbaes_Reisekosten_Db::alte_tabelle( $kurzname ) ) );
	// phpcs:enable
}

// Optionen, Rollen und Capabilities entfernen. Der Belegordner liegt bereits im Backup.
delete_option( Hbaes_Reisekosten_Installer::OPTION_SCHEMA );
delete_option( Hbaes_Reisekosten_Installer::OPTION_SAETZE );
delete_option( Hbaes_Reisekosten_Installer::OPTION_SPERRE );
delete_option( Hbaes_Reisekosten_Backup::OPTION_WARNUNGEN );
delete_option( Hbaes_Reisekosten_Speicherort::OPTION );
Hbaes_Reisekosten_Rollen::entfernen();
