<?php
/**
 * Zugriff auf $wpdb und die Namen der eigenen Tabellen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Infrastruktur;

use InvalidArgumentException;
use wpdb;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zugriff auf $wpdb und die Namen der eigenen Tabellen.
 */
final class Datenbank {

	/**
	 * Präfix der eigenen Tabellen nach dem WP-Präfix (ab Schema 9).
	 */
	public const PRAEFIX = 'hbaes_rk_';

	/**
	 * Präfix bis Schema 8 (nur noch für die Migration und den Uninstall).
	 */
	public const ALTES_PRAEFIX = 'rk_';

	/**
	 * Kurznamen der Fachtabellen (ohne Präfix). Alle haben die Spalte geloescht_am (Soft-Delete).
	 */
	public const TABELLEN = array( 'reisen', 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen', 'belege' );

	/**
	 * Kurzname der internen Log-Tabelle (zählt nicht als Fachdaten).
	 */
	public const TABELLE_LOG = 'log';

	/**
	 * Kurzname der Mandanten-Tabelle (ab Schema 14, gehört zu keinem Mandanten-Backup als Fachtabelle).
	 */
	public const TABELLE_MANDANTEN = 'mandanten';

	/**
	 * Spalten, die auf WordPress-Benutzer-IDs verweisen (für die Prüfung beim Restore).
	 */
	public const BENUTZER_SPALTEN = array(
		'reisen' => array( 'benutzer_id', 'entschieden_von', 'erstattet_von', 'archiviert_von', 'geloescht_von' ),
		'belege' => array( 'benutzer_id' ),
	);

	/**
	 * Konstruktor.
	 *
	 * @param wpdb $wpdb WordPress-Datenbankobjekt.
	 */
	public function __construct( public readonly wpdb $wpdb ) {}

	/**
	 * Alle eigenen Tabellen inkl. Log und Mandanten (für die Deinstallation).
	 *
	 * @return string[]
	 */
	public function alle_tabellen(): array {
		return array_merge( self::TABELLEN, array( self::TABELLE_LOG, self::TABELLE_MANDANTEN ) );
	}

	/**
	 * Liefert den vollständigen Tabellennamen inkl. WP-Präfix, z. B. wp_hbaes_rk_reisen.
	 *
	 * @param string $kurzname Einer der Werte aus alle_tabellen().
	 * @return string
	 * @throws InvalidArgumentException Bei unbekanntem Kurznamen.
	 */
	public function tabelle( string $kurzname ): string {
		$wpdb = $this->wpdb;

		if ( ! in_array( $kurzname, $this->alle_tabellen(), true ) ) {
			throw new InvalidArgumentException( 'Unbekannte Tabelle: ' . esc_html( $kurzname ) );
		}

		return $wpdb->prefix . self::PRAEFIX . $kurzname;
	}

	/**
	 * Tabellenname bis Schema 8, z. B. wp_rk_reisen (für Migration und Uninstall).
	 *
	 * @param string $kurzname Einer der Werte aus alle_tabellen().
	 * @return string
	 * @throws InvalidArgumentException Bei unbekanntem Kurznamen.
	 */
	public function alte_tabelle( string $kurzname ): string {
		$wpdb = $this->wpdb;

		if ( ! in_array( $kurzname, $this->alle_tabellen(), true ) ) {
			throw new InvalidArgumentException( 'Unbekannte Tabelle: ' . esc_html( $kurzname ) );
		}

		return $wpdb->prefix . self::ALTES_PRAEFIX . $kurzname;
	}

	/**
	 * Gibt es die Tabelle in der Datenbank?
	 *
	 * @param string $tabelle Vollständiger Tabellenname.
	 * @return bool
	 */
	public function existiert( string $tabelle ): bool {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $tabelle === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tabelle ) ) );
	}
}
