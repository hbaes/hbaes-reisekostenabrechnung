<?php
/**
 * Aktivierung, Deaktivierung und Datenbankschema.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verwaltet Installation und Schema-Version.
 */
final class Hbaes_Reisekosten_Installer {

	/**
	 * Aktuelle Schema-Version. Bei jeder Schemaänderung erhöhen.
	 */
	public const SCHEMA_VERSION = '1';

	/**
	 * Option, in der die installierte Schema-Version gespeichert wird.
	 */
	public const OPTION_SCHEMA = 'hbaes_reisekosten_schema_version';

	/**
	 * Aktivierungs-Hook.
	 */
	public static function aktivieren(): void {
		self::schema_installieren();
	}

	/**
	 * Deaktivierungs-Hook. Daten bleiben erhalten (Löschen erst in uninstall.php).
	 */
	public static function deaktivieren(): void {
		// Derzeit nichts zu tun.
	}

	/**
	 * Installiert das Schema, falls die gespeicherte Version veraltet ist.
	 */
	public static function schema_pruefen(): void {
		if ( get_option( self::OPTION_SCHEMA ) !== self::SCHEMA_VERSION ) {
			self::schema_installieren();
		}
	}

	/**
	 * Legt Tabellen per dbDelta() an bzw. aktualisiert sie.
	 *
	 * Hinweis: Lokal läuft SQLite (Studio), live MariaDB – nur portables SQL verwenden.
	 */
	private static function schema_installieren(): void {
		$tabellen = self::tabellen_sql();

		if ( ! empty( $tabellen ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $tabellen );
		}

		update_option( self::OPTION_SCHEMA, self::SCHEMA_VERSION, false );
	}

	/**
	 * Liefert die CREATE-TABLE-Anweisungen für dbDelta().
	 *
	 * @return string[]
	 */
	private static function tabellen_sql(): array {
		// Tabellen folgen, sobald das Datenmodell feststeht.
		return array();
	}
}
