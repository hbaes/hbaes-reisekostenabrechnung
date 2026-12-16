<?php
/**
 * Datenmigrationen: alte Tabellen bis Schema 8, Übernahme in den Mandanten „Standard“ (Schema 14).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Mandanten\MandantRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datenmigrationen: alte Tabellen bis Schema 8, Übernahme in den Mandanten „Standard“ (Schema 14).
 */
final class Migration {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank $db    Datenbankzugriff.
	 * @param Log       $log   Protokoll.
	 * @param Pfade     $pfade Beleg-Ordner.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Pfade $pfade,
	) {}

	/**
	 * Verschiebt Belegdateien aus der Zeit vor den Mandanten (<Jahr>/<Name>) in den Unterordner ihres Mandanten
	 * (m<id>/<Jahr>/<Name>) und passt dateipfad an. Läuft bei jeder Schema-Prüfung, betrifft aber nur Belege, deren Pfad
	 * noch nicht mit m<id>/ beginnt.
	 *
	 * Eine vorhandene Datei am Ziel wird nie überschrieben: Dann bleibt der Beleg am alten Ort (der Pfad bleibt gültig)
	 * und es gibt einen Fehler im Protokoll. Fehlt die Quelldatei, bleibt der Datensatz unverändert.
	 *
	 * @return int Anzahl verschobener Belege.
	 */
	public function belege_in_mandanten_ordner(): int {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$belege = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.id, b.dateipfad, COALESCE(r.mandant_id, %d) AS mandant_id FROM %i b LEFT JOIN %i r ON r.id = b.reise_id WHERE b.dateipfad NOT LIKE %s',
				MandantRepository::STANDARD,
				$this->db->tabelle( 'belege' ),
				$this->db->tabelle( 'reisen' ),
				'm%'
			)
		);

		$basis       = $this->pfade->belege_verzeichnis();
		$verschoben  = 0;
		$konflikte   = array();
		$ohne_datei  = 0;

		foreach ( (array) $belege as $beleg ) {
			$alt = (string) $beleg->dateipfad;
			if ( '' === $alt || str_contains( $alt, '..' ) ) {
				continue;
			}

			$neu = Pfade::mandanten_ordner( (int) $beleg->mandant_id ) . $alt;
			if ( ! is_file( $basis . $alt ) ) {
				++$ohne_datei;
				continue;
			}
			if ( file_exists( $basis . $neu ) || ! wp_mkdir_p( dirname( $basis . $neu ) ) ) {
				$konflikte[] = (int) $beleg->id;
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! rename( $basis . $alt, $basis . $neu ) ) {
				$konflikte[] = (int) $beleg->id;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $this->db->tabelle( 'belege' ), array( 'dateipfad' => $neu ), array( 'id' => (int) $beleg->id ) );
			++$verschoben;
		}

		if ( $verschoben > 0 ) {
			$this->log->info( 'speicherort', sprintf( '%d Beleg(e) in die Unterordner ihrer Mandanten verschoben.', $verschoben ) );
		}
		if ( ! empty( $konflikte ) ) {
			$this->log->fehler(
				'speicherort',
				sprintf( '%d Beleg(e) konnten nicht in den Mandanten-Ordner verschoben werden (Ziel vorhanden oder nicht beschreibbar). Sie bleiben am alten Ort.', count( $konflikte ) ),
				array( 'beleg_ids' => $konflikte )
			);
		}
		if ( $ohne_datei > 0 && $verschoben + count( $konflikte ) > 0 ) {
			$this->log->warnung( 'speicherort', sprintf( '%d Beleg(e) ohne Datei im Belegordner wurden nicht verschoben.', $ohne_datei ) );
		}

		return $verschoben;
	}

	/**
	 * Ordnet alle Protokolleinträge aus der Zeit vor den Mandanten dem Standard-Mandanten zu (einmalig bei Schema 14).
	 */
	public function protokoll_dem_standard_zuordnen(): void {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET mandant_id = %d WHERE mandant_id = 0', $this->db->tabelle( Datenbank::TABELLE_LOG ), MandantRepository::STANDARD ) );
	}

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

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Platzhalterlisten werden aus festen Spaltennamen gebaut.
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
