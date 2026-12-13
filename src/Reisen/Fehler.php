<?php
/**
 * Einheitliche Fehler (WP_Error) der Fachlogik; verweigerte Zugriffe und Datenbankfehler werden protokolliert.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einheitliche Fehler (WP_Error) der Fachlogik; verweigerte Zugriffe und Datenbankfehler werden protokolliert.
 */
final class Fehler {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank $db  Datenbankzugriff.
	 * @param Log       $log Protokoll.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
	) {}

	/**
	 * Protokolliert einen verweigerten Zugriff und liefert den passenden Fehler.
	 *
	 * @param string               $aktion      Beschreibung der versuchten Aktion.
	 * @param int                  $reise_id    Betroffene Reise (0 = keine).
	 * @param int                  $benutzer_id Handelnder Benutzer.
	 * @param array<string, mixed> $kontext     Zusätzliche Angaben.
	 * @return WP_Error
	 */
	public function zugriff_verweigert( string $aktion, int $reise_id, int $benutzer_id, array $kontext = array() ): WP_Error {
		$this->log->warnung(
			'zugriff',
			sprintf( 'Zugriff verweigert: %s%s.', $aktion, $reise_id > 0 ? sprintf( ' (Reise #%d)', $reise_id ) : '' ),
			array(
				'reise_id'    => $reise_id,
				'benutzer_id' => $benutzer_id,
			) + $kontext
		);

		return new WP_Error(
			'rk_zugriff',
			__( 'Diese Aktion ist nicht erlaubt. Eingereichte und entschiedene Reisen können nicht mehr bearbeitet werden.', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Fehler „nicht gefunden“.
	 *
	 * @return WP_Error
	 */
	public function nicht_gefunden(): WP_Error {
		return new WP_Error( 'rk_nicht_gefunden', __( 'Die Reise oder Position wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * Fehler bei gleichzeitiger Änderung.
	 *
	 * @return WP_Error
	 */
	public function konflikt(): WP_Error {
		return new WP_Error( 'rk_konflikt', __( 'Die Reise wurde inzwischen geändert. Bitte die Seite neu laden.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * Datenbankfehler protokollieren.
	 *
	 * @param string $text Meldung.
	 * @return WP_Error
	 */
	public function db_fehler( string $text ): WP_Error {
		$wpdb = $this->db->wpdb;

		$this->log->fehler( 'datenbank', $text, array( 'fehler' => $wpdb->last_error ) );

		return new WP_Error( 'rk_datenbank', $text );
	}
}
