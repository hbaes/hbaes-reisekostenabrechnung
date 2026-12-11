<?php
/**
 * Entfernt Plugin-Daten beim Löschen über das Backend.
 *
 * @package HbaesReisekosten
 */

// Nur über den WordPress-Deinstallationsprozess ausführen.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'hbaes_reisekosten_schema_version' );

// Eigene Tabellen hier per DROP TABLE entfernen, sobald es welche gibt.
