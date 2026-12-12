<?php
/**
 * Tabellennamen und Datenbank-Hilfen.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zentrale Stelle für die Namen der eigenen Tabellen.
 */
final class Hbaes_Reisekosten_Db {

	/**
	 * Kurznamen der Fachtabellen (ohne Präfix).
	 */
	public const TABELLEN = array( 'reisen', 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen', 'belege' );

	/**
	 * Kurzname der internen Log-Tabelle (zählt nicht als Fachdaten).
	 */
	public const TABELLE_LOG = 'log';

	/**
	 * Spalten, die auf WordPress-Benutzer-IDs verweisen (für die Prüfung beim Restore).
	 */
	public const BENUTZER_SPALTEN = array(
		'reisen' => array( 'benutzer_id', 'entschieden_von', 'erstattet_von', 'archiviert_von' ),
		'belege' => array( 'benutzer_id' ),
	);

	/**
	 * Alle eigenen Tabellen inkl. Log (für Backup und Deinstallation).
	 *
	 * @return string[]
	 */
	public static function alle_tabellen(): array {
		return array_merge( self::TABELLEN, array( self::TABELLE_LOG ) );
	}

	/**
	 * Liefert den vollständigen Tabellennamen inkl. WP-Präfix, z. B. wp_rk_reisen.
	 *
	 * @param string $kurzname Einer der Werte aus alle_tabellen().
	 * @return string
	 * @throws InvalidArgumentException Bei unbekanntem Kurznamen.
	 */
	public static function tabelle( string $kurzname ): string {
		global $wpdb;

		if ( ! in_array( $kurzname, self::alle_tabellen(), true ) ) {
			throw new InvalidArgumentException( 'Unbekannte Tabelle: ' . esc_html( $kurzname ) );
		}

		return $wpdb->prefix . 'rk_' . $kurzname;
	}
}
