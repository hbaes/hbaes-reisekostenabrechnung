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

// Die Logik steht in Installation\Deinstallation (Backup zuerst, ohne Backup wird nichts gelöscht).
\Hbaes\Reisekosten\Plugin::instanz()->deinstallieren();
