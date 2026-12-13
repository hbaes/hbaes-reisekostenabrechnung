<?php
/**
 * Lesezugriffe auf die Tabelle hbaes_rk_belege.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Belege;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lesezugriffe auf die Tabelle hbaes_rk_belege.
 */
final class BelegRepository {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank $db Datenbankzugriff.
	 */
	public function __construct(
		private readonly Datenbank $db,
	) {}

	/**
	 * Belege einer Reise.
	 *
	 * @param int $reise_id Reise-ID.
	 * @return object[]
	 */
	public function fuer_reise( int $reise_id ): array {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE reise_id = %d AND geloescht_am IS NULL ORDER BY hochgeladen_am, id', $this->db->tabelle( 'belege' ), $reise_id )
		);
	}

	/**
	 * Ein Beleg oder null.
	 *
	 * @param int $id Beleg-ID.
	 * @return object|null
	 */
	public function holen( int $id ): ?object {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$beleg = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND geloescht_am IS NULL', $this->db->tabelle( 'belege' ), $id ) );

		return $beleg ? $beleg : null;
	}
}
