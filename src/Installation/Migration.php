<?php
/**
 * Übernimmt die Daten aus den Tabellen bis Schema 8 ({prefix}rk_…) in die neuen Tabellen ({prefix}hbaes_rk_…).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übernimmt die Daten aus den Tabellen bis Schema 8 ({prefix}rk_…) in die neuen Tabellen ({prefix}hbaes_rk_…).
 */
final class Migration {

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
	 * Übernimmt die Daten aus den Tabellen bis Schema 8 ({prefix}rk_…) in die neuen Tabellen ({prefix}hbaes_rk_…).
	 *
	 * Je Tabelle: gemeinsame Spalten per INSERT … SELECT samt IDs kopieren, Zeilenzahl vergleichen und erst dann die
	 * alte Tabelle löschen. Stimmt die Zahl nicht, werden die kopierten Zeilen wieder entfernt und die alte Tabelle bleibt.
	 * Das Protokoll kommt zuerst, damit neue Einträge nicht mit kopierten IDs kollidieren.
	 *
	 * @return bool True, wenn keine alte Tabelle mehr übrig ist.
	 */
	public function tabellen_migrieren(): bool {
		$wpdb = $this->db->wpdb;

		$ok = true;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Platzhalterlisten werden aus festen Spaltennamen gebaut.
		foreach ( array_merge( array( Datenbank::TABELLE_LOG ), Datenbank::TABELLEN ) as $kurzname ) {
			$alt = $this->db->alte_tabelle( $kurzname );
			$neu = $this->db->tabelle( $kurzname );
			if ( ! $this->db->existiert( $alt ) ) {
				continue;
			}

			$alt_anzahl = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $alt ) );
			$vorher     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $neu ) );
			$spalten    = array_values( array_intersect( $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $alt ) ), $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $neu ) ) ) );

			// Die neue Tabelle ist schon befüllt: beim Protokoll (Einträge seit dem Update) ohne IDs kopieren,
			// bei Fachdaten abbrechen statt zu mischen.
			if ( $vorher > 0 ) {
				if ( Datenbank::TABELLE_LOG !== $kurzname ) {
					$this->log->fehler( 'datenbank', sprintf( 'Migration von %s abgebrochen: %s enthält bereits Daten.', $alt, $neu ) );
					$ok = false;
					continue;
				}
				$spalten = array_values( array_diff( $spalten, array( 'id' ) ) );
			}

			$liste = implode( ', ', array_fill( 0, count( $spalten ), '%i' ) );
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO %i ( $liste ) SELECT $liste FROM %i",
					array_merge( array( $neu ), $spalten, $spalten, array( $alt ) )
				)
			);

			$nachher = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $neu ) );
			if ( $nachher !== $vorher + $alt_anzahl ) {
				if ( 0 === $vorher ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $neu ) );
				}
				$this->log->fehler(
					'datenbank',
					sprintf( 'Migration von %s fehlgeschlagen: %d Zeilen erwartet, %d übernommen. Die alte Tabelle bleibt erhalten.', $alt, $alt_anzahl, $nachher - $vorher ),
					array( 'fehler' => $wpdb->last_error )
				);
				$ok = false;
				continue;
			}

			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $alt ) );
			$this->log->info( 'datenbank', sprintf( 'Tabelle %s nach %s migriert (%d Zeilen).', $alt, $neu, $alt_anzahl ) );
		}
		// phpcs:enable

		return $ok;
	}
}
