<?php
/**
 * Überwacht die Speicherorte und verschiebt Dateien, wenn sich ein Ordner ändert
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Überwacht die Speicherorte und verschiebt Dateien, wenn sich ein Ordner ändert
 * (z. B. nach dem Setzen von HBAES_REISEKOSTEN_BELEGE_DIR).
 */
final class Speicherort {

	/**
	 * Option mit den zuletzt genutzten Ordnern.
	 */
	public const OPTION = 'hbaes_reisekosten_speicherorte';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log   $log   Protokoll.
	 * @param Pfade $pfade Beleg- und Backup-Ordner.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Pfade $pfade,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_init', array( $this, 'pruefen' ) );
		add_action( 'admin_notices', array( $this, 'hinweise' ) );
	}

	/**
	 * Aktuelle Soll-Ordner.
	 *
	 * @return array{belege: string, backup: string}
	 */
	public function aktuelle_pfade(): array {
		return array(
			'belege' => $this->pfade->belege_verzeichnis(),
			'backup' => $this->pfade->backup_verzeichnis(),
		);
	}

	/**
	 * Vergleicht die Ordner mit den zuletzt genutzten und zieht bei Bedarf um.
	 */
	public function pruefen(): void {
		$soll = $this->aktuelle_pfade();
		$ist  = get_option( self::OPTION );

		// Vor Einführung der Option lagen beide Ordner unter uploads.
		if ( ! is_array( $ist ) ) {
			$uploads = trailingslashit( wp_upload_dir( null, false )['basedir'] );
			$ist     = array(
				'belege' => $uploads . Pfade::BELEGE_ORDNER . '/',
				'backup' => $uploads . Pfade::BACKUP_ORDNER . '/',
			);
		}

		$geaendert = false;
		foreach ( $soll as $art => $neu ) {
			$alt = (string) ( $ist[ $art ] ?? '' );
			if ( '' === $alt || $this->pfade->normalisieren( $alt ) === $this->pfade->normalisieren( $neu ) ) {
				if ( ( $ist[ $art ] ?? '' ) !== $neu ) {
					$ist[ $art ] = $neu;
					$geaendert   = true;
				}
				continue;
			}

			if ( $this->verschieben( $alt, $neu, $art ) ) {
				$ist[ $art ] = $neu;
				$geaendert   = true;
			}
		}

		if ( $geaendert || ! is_array( get_option( self::OPTION ) ) ) {
			update_option( self::OPTION, $ist, false );
		}
	}

	/**
	 * Admin-Hinweise auf den Plugin-Seiten für Benutzer mit Verwaltungsrecht.
	 */
	public function hinweise(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! str_contains( (string) $screen->id, 'hbaes-reisekosten' ) || ! current_user_can( Rollen::CAP_VERWALTEN ) ) {
			return;
		}

		$belege = $this->pfade->belege_verzeichnis();

		if ( ! $this->pfade->beschreibbar( $belege ) ) {
			printf(
				'<div class="notice notice-error"><p>%s <code>%s</code></p></div>',
				esc_html__( 'hbaes Reisekostenabrechnung: Der Belegordner ist nicht beschreibbar, Belege können nicht hochgeladen werden.', 'hbaes-reisekostenabrechnung' ),
				esc_html( $belege )
			);
		}

		if ( $this->pfade->im_webroot( $belege ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p><p><code>%s</code></p></div>',
				esc_html__( 'hbaes Reisekostenabrechnung: Die Belege liegen innerhalb des Webroots. Je nach Server sind sie über ihre URL erreichbar. Bitte in wp-config.php einen Ordner außerhalb des Webroots festlegen:', 'hbaes-reisekostenabrechnung' ),
				esc_html( "define( 'HBAES_REISEKOSTEN_BELEGE_DIR', '/pfad/ausserhalb/des/webroots/reisekosten-belege' );" )
			);
		}
	}

	/**
	 * Verschiebt den Inhalt eines alten Ordners in den neuen.
	 *
	 * @param string $alt Alter Ordner.
	 * @param string $neu Neuer Ordner.
	 * @param string $art belege oder backup (für das Protokoll).
	 * @return bool True, wenn nichts mehr am alten Ort liegt.
	 */
	private function verschieben( string $alt, string $neu, string $art ): bool {
		$alt = untrailingslashit( $alt );
		$neu = untrailingslashit( $neu );

		if ( ! is_dir( $alt ) ) {
			return true;
		}

		// Ineinander verschachtelte Ordner würden sich selbst verschieben.
		$a = $this->pfade->normalisieren( $alt );
		$n = $this->pfade->normalisieren( $neu );
		if ( str_starts_with( $n, $a ) || str_starts_with( $a, $n ) ) {
			$this->log->fehler( 'speicherort', sprintf( 'Umzug %s nicht möglich: Alter und neuer Ordner sind ineinander verschachtelt.', $art ), compact( 'alt', 'neu' ) );
			return false;
		}

		if ( ! wp_mkdir_p( $neu ) ) {
			$this->log->fehler( 'speicherort', sprintf( 'Umzug %s nicht möglich: Neuer Ordner kann nicht angelegt werden.', $art ), compact( 'alt', 'neu' ) );
			return false;
		}

		$fehler = array();
		$anzahl = $this->inhalt_verschieben( $alt, $neu, $fehler );

		$this->pfade->verzeichnis_schuetzen( trailingslashit( $neu ) );

		if ( ! empty( $fehler ) ) {
			$this->log->fehler(
				'speicherort',
				sprintf( 'Umzug %s unvollständig: %d Dateien verschoben, %d nicht. Der alte Ordner bleibt bestehen.', $art, $anzahl, count( $fehler ) ),
				array(
					'alt'    => $alt,
					'neu'    => $neu,
					'fehler' => array_slice( $fehler, 0, 20 ),
				)
			);
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		rmdir( $alt );

		$this->log->info(
			'speicherort',
			sprintf( '%s-Ordner verlegt, %d Dateien verschoben.', 'belege' === $art ? 'Beleg' : 'Backup', $anzahl ),
			compact( 'alt', 'neu' )
		);

		return true;
	}

	/**
	 * Namen der Einträge eines Ordners ohne . und .. (leer, wenn der Ordner nicht lesbar ist).
	 *
	 * @param string $ordner Ordner.
	 * @return string[]
	 */
	private function eintraege( string $ordner ): array {
		$namen = scandir( $ordner );

		return false === $namen ? array() : array_values( array_diff( $namen, array( '.', '..' ) ) );
	}

	/**
	 * Verschiebt rekursiv alle Dateien. Vorhandene Schutzdateien am Ziel haben Vorrang.
	 *
	 * @param string   $von    Quellordner.
	 * @param string   $nach   Zielordner.
	 * @param string[] $fehler Nicht verschiebbare Dateien (Ausgabe).
	 * @return int Anzahl verschobener Dateien (ohne Schutzdateien).
	 */
	private function inhalt_verschieben( string $von, string $nach, array &$fehler ): int {
		$anzahl = 0;

		foreach ( $this->eintraege( $von ) as $name ) {
			$quelle = $von . '/' . $name;
			$ziel   = $nach . '/' . $name;
			$schutz = in_array( $name, array( '.htaccess', 'index.php' ), true );

			if ( is_dir( $quelle ) ) {
				if ( ! wp_mkdir_p( $ziel ) ) {
					$fehler[] = $quelle;
					continue;
				}
				$anzahl += $this->inhalt_verschieben( $quelle, $ziel, $fehler );
				if ( empty( $this->eintraege( $quelle ) ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
					rmdir( $quelle );
				}
				continue;
			}

			if ( file_exists( $ziel ) ) {
				if ( $schutz ) {
					wp_delete_file( $quelle );
				} else {
					$fehler[] = $quelle;
				}
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( rename( $quelle, $ziel ) ) {
				$anzahl += $schutz ? 0 : 1;
			} else {
				$fehler[] = $quelle;
			}
		}

		return $anzahl;
	}
}
