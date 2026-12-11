<?php
/**
 * Speicherorte für Belege und Backups: Umzug bei Änderung, Prüfung, Hinweise.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Überwacht die Speicherorte und verschiebt Dateien, wenn sich ein Ordner ändert
 * (z. B. nach dem Setzen von HBAES_REISEKOSTEN_BELEGE_DIR).
 */
final class Hbaes_Reisekosten_Speicherort {

	/**
	 * Option mit den zuletzt genutzten Ordnern.
	 */
	public const OPTION = 'hbaes_reisekosten_speicherorte';

	/**
	 * Hooks registrieren.
	 */
	public static function registrieren(): void {
		add_action( 'admin_init', array( self::class, 'pruefen' ) );
		add_action( 'admin_notices', array( self::class, 'hinweise' ) );
	}

	/**
	 * Aktuelle Soll-Ordner.
	 *
	 * @return array{belege: string, backup: string}
	 */
	public static function aktuelle_pfade(): array {
		return array(
			'belege' => Hbaes_Reisekosten_Installer::belege_verzeichnis(),
			'backup' => Hbaes_Reisekosten_Backup::basis_verzeichnis(),
		);
	}

	/**
	 * Vergleicht die Ordner mit den zuletzt genutzten und zieht bei Bedarf um.
	 */
	public static function pruefen(): void {
		$soll = self::aktuelle_pfade();
		$ist  = get_option( self::OPTION );

		// Vor Einführung der Option lagen beide Ordner unter uploads.
		if ( ! is_array( $ist ) ) {
			$uploads = trailingslashit( wp_upload_dir( null, false )['basedir'] );
			$ist     = array(
				'belege' => $uploads . Hbaes_Reisekosten_Installer::BELEGE_ORDNER . '/',
				'backup' => $uploads . Hbaes_Reisekosten_Backup::ORDNER . '/',
			);
		}

		$geaendert = false;
		foreach ( $soll as $art => $neu ) {
			$alt = (string) ( $ist[ $art ] ?? '' );
			if ( '' === $alt || self::normalisieren( $alt ) === self::normalisieren( $neu ) ) {
				if ( ( $ist[ $art ] ?? '' ) !== $neu ) {
					$ist[ $art ] = $neu;
					$geaendert   = true;
				}
				continue;
			}

			if ( self::verschieben( $alt, $neu, $art ) ) {
				$ist[ $art ] = $neu;
				$geaendert   = true;
			}
		}

		if ( $geaendert || ! is_array( get_option( self::OPTION ) ) ) {
			update_option( self::OPTION, $ist, false );
		}
	}

	/**
	 * Liegt ein Pfad innerhalb des Webroots (ABSPATH oder DOCUMENT_ROOT)?
	 *
	 * @param string $pfad Pfad.
	 * @return bool
	 */
	public static function im_webroot( string $pfad ): bool {
		$wurzeln = array( ABSPATH );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$wurzeln[] = sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) );
		}

		$pfad = self::normalisieren( $pfad );
		foreach ( $wurzeln as $wurzel ) {
			if ( str_starts_with( $pfad, self::normalisieren( $wurzel ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Ist der Ordner vorhanden bzw. anlegbar und beschreibbar?
	 *
	 * @param string $pfad Pfad.
	 * @return bool
	 */
	public static function beschreibbar( string $pfad ): bool {
		return wp_mkdir_p( $pfad ) && wp_is_writable( $pfad );
	}

	/**
	 * Admin-Hinweise auf den Plugin-Seiten für Benutzer mit Verwaltungsrecht.
	 */
	public static function hinweise(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! str_contains( (string) $screen->id, 'hbaes-reisekosten' ) || ! current_user_can( Hbaes_Reisekosten_Rollen::CAP_VERWALTEN ) ) {
			return;
		}

		$belege = Hbaes_Reisekosten_Installer::belege_verzeichnis();

		if ( ! self::beschreibbar( $belege ) ) {
			printf(
				'<div class="notice notice-error"><p>%s <code>%s</code></p></div>',
				esc_html__( 'Reisekostenabrechnung: Der Belegordner ist nicht beschreibbar, Belege können nicht hochgeladen werden.', 'hbaes-reisekostenabrechnung' ),
				esc_html( $belege )
			);
		}

		if ( self::im_webroot( $belege ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p><p><code>%s</code></p></div>',
				esc_html__( 'Reisekostenabrechnung: Die Belege liegen innerhalb des Webroots. Je nach Server sind sie über ihre URL erreichbar. Bitte in wp-config.php einen Ordner außerhalb des Webroots festlegen:', 'hbaes-reisekostenabrechnung' ),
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
	private static function verschieben( string $alt, string $neu, string $art ): bool {
		$alt = untrailingslashit( $alt );
		$neu = untrailingslashit( $neu );

		if ( ! is_dir( $alt ) ) {
			return true;
		}

		// Ineinander verschachtelte Ordner würden sich selbst verschieben.
		$a = self::normalisieren( $alt );
		$n = self::normalisieren( $neu );
		if ( str_starts_with( $n, $a ) || str_starts_with( $a, $n ) ) {
			Hbaes_Reisekosten_Log::fehler( 'speicherort', sprintf( 'Umzug %s nicht möglich: Alter und neuer Ordner sind ineinander verschachtelt.', $art ), compact( 'alt', 'neu' ) );
			return false;
		}

		if ( ! wp_mkdir_p( $neu ) ) {
			Hbaes_Reisekosten_Log::fehler( 'speicherort', sprintf( 'Umzug %s nicht möglich: Neuer Ordner kann nicht angelegt werden.', $art ), compact( 'alt', 'neu' ) );
			return false;
		}

		$fehler = array();
		$anzahl = self::inhalt_verschieben( $alt, $neu, $fehler );

		Hbaes_Reisekosten_Installer::verzeichnis_schuetzen( trailingslashit( $neu ) );

		if ( ! empty( $fehler ) ) {
			Hbaes_Reisekosten_Log::fehler(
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

		Hbaes_Reisekosten_Log::info(
			'speicherort',
			sprintf( '%s-Ordner verlegt, %d Dateien verschoben.', 'belege' === $art ? 'Beleg' : 'Backup', $anzahl ),
			compact( 'alt', 'neu' )
		);

		return true;
	}

	/**
	 * Verschiebt rekursiv alle Dateien. Vorhandene Schutzdateien am Ziel haben Vorrang.
	 *
	 * @param string   $von    Quellordner.
	 * @param string   $nach   Zielordner.
	 * @param string[] $fehler Nicht verschiebbare Dateien (Ausgabe).
	 * @return int Anzahl verschobener Dateien (ohne Schutzdateien).
	 */
	private static function inhalt_verschieben( string $von, string $nach, array &$fehler ): int {
		$anzahl = 0;

		foreach ( array_diff( scandir( $von ) ?: array(), array( '.', '..' ) ) as $name ) {
			$quelle = $von . '/' . $name;
			$ziel   = $nach . '/' . $name;
			$schutz = in_array( $name, array( '.htaccess', 'index.php' ), true );

			if ( is_dir( $quelle ) ) {
				if ( ! wp_mkdir_p( $ziel ) ) {
					$fehler[] = $quelle;
					continue;
				}
				$anzahl += self::inhalt_verschieben( $quelle, $ziel, $fehler );
				if ( empty( array_diff( scandir( $quelle ) ?: array(), array( '.', '..' ) ) ) ) {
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

	/**
	 * Pfad für Vergleiche: realpath falls vorhanden, Schrägstriche, Windows ohne Groß-/Kleinschreibung.
	 *
	 * @param string $pfad Pfad.
	 * @return string Mit abschließendem Slash.
	 */
	private static function normalisieren( string $pfad ): string {
		$echt = realpath( $pfad );
		$pfad = trailingslashit( wp_normalize_path( false !== $echt ? $echt : $pfad ) );

		return '\\' === DIRECTORY_SEPARATOR ? strtolower( $pfad ) : $pfad;
	}
}
