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

Hbaes_Reisekosten_Backup::planung_entfernen();

// Ohne erfolgreiches Backup keine Daten löschen.
if ( ! Hbaes_Reisekosten_Backup::erstellen() ) {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	error_log( 'Reisekostenabrechnung: Backup fehlgeschlagen – Daten wurden NICHT gelöscht.' );
	return;
}

global $wpdb;

// Tabellen löschen (inkl. Log).
foreach ( Hbaes_Reisekosten_Db::alle_tabellen() as $kurzname ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Hbaes_Reisekosten_Db::tabelle( $kurzname ) ) );
}

// Optionen, Rollen und Capabilities entfernen. Der Belegordner liegt bereits im Backup.
delete_option( Hbaes_Reisekosten_Installer::OPTION_SCHEMA );
delete_option( Hbaes_Reisekosten_Installer::OPTION_SAETZE );
delete_option( Hbaes_Reisekosten_Backup::OPTION_WARNUNGEN );
Hbaes_Reisekosten_Rollen::entfernen();
