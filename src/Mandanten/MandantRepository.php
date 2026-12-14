<?php
/**
 * Lesen und Schreiben der Mandanten (Tabelle hbaes_rk_mandanten), ohne Rechteprüfung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lesen und Schreiben der Mandanten (Tabelle hbaes_rk_mandanten), ohne Rechteprüfung.
 *
 * Rechte, Protokoll, Rollen und Optionen beim Anlegen, Umbenennen und Löschen übernimmt MandantService.
 */
final class MandantRepository {

	/** ID des Mandanten „Standard“ (alle Daten aus der Zeit vor 2.0.0). */
	public const STANDARD = 1;

	/** Höchstlänge des Namens. */
	public const NAME_LAENGE = 100;

	/**
	 * Zwischenspeicher der Mandanten (je Anfrage).
	 *
	 * @var array<int, object>|null
	 */
	private ?array $cache = null;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank $db Datenbankzugriff.
	 */
	public function __construct(
		private readonly Datenbank $db,
	) {}

	/**
	 * Alle nicht gelöschten Mandanten, nach ID.
	 *
	 * @return array<int, object> ID => Zeile.
	 */
	public function alle(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$wpdb    = $this->db->wpdb;
		$tabelle = $this->db->tabelle( Datenbank::TABELLE_MANDANTEN );

		// Vor der Installation (Schema < 14) gibt es die Tabelle noch nicht: dann nur der Standard-Mandant.
		$wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeilen = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE geloescht_am IS NULL ORDER BY id', $tabelle ) );
		$wpdb->suppress_errors( false );

		$this->cache = array();
		foreach ( is_array( $zeilen ) ? $zeilen : array() as $zeile ) {
			$this->cache[ (int) $zeile->id ] = $zeile;
		}

		if ( empty( $this->cache ) ) {
			// Kein Cache, sonst bliebe der Ersatz nach dem Anlegen der Tabelle in derselben Anfrage stehen.
			$this->cache = null;
			return array(
				self::STANDARD => (object) array(
					'id'   => self::STANDARD,
					'name' => 'Standard',
				),
			);
		}

		return $this->cache;
	}

	/**
	 * IDs aller nicht gelöschten Mandanten.
	 *
	 * @return int[]
	 */
	public function ids(): array {
		return array_keys( $this->alle() );
	}

	/**
	 * Ein Mandant oder null.
	 *
	 * @param int  $id             Mandanten-ID.
	 * @param bool $auch_geloescht Auch gelöschte Mandanten liefern.
	 * @return object|null
	 */
	public function holen( int $id, bool $auch_geloescht = false ): ?object {
		$alle = $this->alle();
		if ( isset( $alle[ $id ] ) ) {
			return $alle[ $id ];
		}
		if ( ! $auch_geloescht ) {
			return null;
		}

		$wpdb = $this->db->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$zeile = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->db->tabelle( Datenbank::TABELLE_MANDANTEN ), $id ) );

		return $zeile ? $zeile : null;
	}

	/**
	 * Gibt es den Mandanten (nicht gelöscht)?
	 *
	 * @param int $id Mandanten-ID.
	 * @return bool
	 */
	public function existiert( int $id ): bool {
		return isset( $this->alle()[ $id ] );
	}

	/**
	 * Name eines Mandanten, für gelöschte oder unbekannte „Mandant #ID“.
	 *
	 * @param int $id Mandanten-ID.
	 * @return string
	 */
	public function name( int $id ): string {
		$mandant = $this->holen( $id, true );

		return $mandant ? (string) $mandant->name : sprintf( 'Mandant #%d', $id );
	}

	/**
	 * Ist der Name schon an einen anderen (nicht gelöschten) Mandanten vergeben? Groß-/Kleinschreibung egal.
	 *
	 * @param string $name   Name.
	 * @param int    $ausser Diesen Mandanten nicht berücksichtigen.
	 * @return bool
	 */
	public function name_vergeben( string $name, int $ausser = 0 ): bool {
		foreach ( $this->alle() as $id => $mandant ) {
			if ( $id !== $ausser && 0 === strcasecmp( (string) $mandant->name, trim( $name ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Legt einen Mandanten an. Mit $id wird genau diese ID verwendet (Standard-Mandant, Wiederherstellung).
	 *
	 * @param string   $name Name.
	 * @param int|null $id   Gewünschte ID oder null.
	 * @return int Neue ID oder 0 bei einem Fehler.
	 */
	public function anlegen( string $name, ?int $id = null ): int {
		$wpdb  = $this->db->wpdb;
		$jetzt = current_time( 'mysql' );
		$daten = array(
			'name'         => $name,
			'erstellt_am'  => $jetzt,
			'geaendert_am' => $jetzt,
		);
		if ( null !== $id ) {
			$daten = array( 'id' => $id ) + $daten;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok          = $wpdb->insert( $this->db->tabelle( Datenbank::TABELLE_MANDANTEN ), $daten );
		$this->cache = null;

		return false === $ok ? 0 : (int) ( $id ?? $wpdb->insert_id );
	}

	/**
	 * Ändert den Namen.
	 *
	 * @param int    $id   Mandanten-ID.
	 * @param string $name Neuer Name.
	 * @return bool
	 */
	public function umbenennen( int $id, string $name ): bool {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok          = $wpdb->update(
			$this->db->tabelle( Datenbank::TABELLE_MANDANTEN ),
			array(
				'name'         => $name,
				'geaendert_am' => current_time( 'mysql' ),
			),
			array( 'id' => $id )
		);
		$this->cache = null;

		return false !== $ok;
	}

	/**
	 * Markiert einen Mandanten als gelöscht.
	 *
	 * @param int $id Mandanten-ID.
	 * @return bool
	 */
	public function loeschen( int $id ): bool {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok          = $wpdb->update(
			$this->db->tabelle( Datenbank::TABELLE_MANDANTEN ),
			array( 'geloescht_am' => current_time( 'mysql' ) ),
			array( 'id' => $id )
		);
		$this->cache = null;

		return false !== $ok && $ok > 0;
	}

	/**
	 * Anzahl der Reisen eines Mandanten, auch der gelöschten (Papierkorb).
	 *
	 * @param int $id Mandanten-ID.
	 * @return int
	 */
	public function anzahl_reisen( int $id ): int {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE mandant_id = %d', $this->db->tabelle( 'reisen' ), $id ) );
	}

	/**
	 * Mandant einer Reise (auch gelöschter Reisen), 0 wenn unbekannt.
	 *
	 * @param int $reise_id Reise-ID.
	 * @return int
	 */
	public function mandant_der_reise( int $reise_id ): int {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT mandant_id FROM %i WHERE id = %d', $this->db->tabelle( 'reisen' ), $reise_id ) );
	}

	/**
	 * Legt den Standard-Mandanten an, falls es ihn noch nicht gibt (Schema 14).
	 */
	public function standard_sicherstellen(): void {
		$wpdb = $this->db->wpdb;

		// Direkt in der Tabelle nachsehen: alle() liefert ohne Tabelle einen Ersatz-Eintrag, und der Cache kann aus der
		// Zeit vor dem Anlegen der Tabelle stammen.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$vorhanden = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $this->db->tabelle( Datenbank::TABELLE_MANDANTEN ), self::STANDARD ) );
		if ( 0 === $vorhanden ) {
			$this->anlegen( 'Standard', self::STANDARD );
		}
		$this->cache = null;
	}

	/**
	 * Zwischenspeicher verwerfen (z. B. nach einer Wiederherstellung oder in Tests).
	 */
	public function cache_leeren(): void {
		$this->cache = null;
	}
}
