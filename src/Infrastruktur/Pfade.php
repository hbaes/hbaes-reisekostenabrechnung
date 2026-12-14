<?php
/**
 * Ordner für Belege und Backups, Schutzdateien und die Prüfung, ob ein Ordner im Webroot liegt.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Infrastruktur;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ordner für Belege und Backups, Schutzdateien und die Prüfung, ob ein Ordner im Webroot liegt.
 */
final class Pfade {

	/**
	 * Name des geschützten Belegordners unterhalb von uploads.
	 */
	public const BELEGE_ORDNER = 'hbaes-reisekosten-belege';

	/**
	 * Name des Backup-Ordners unterhalb von uploads.
	 */
	public const BACKUP_ORDNER = 'hbaes-reisekosten-backup';

	/**
	 * Absoluter Pfad zum Belegordner (mit abschließendem Slash).
	 *
	 * Empfohlen: Konstante HBAES_REISEKOSTEN_BELEGE_DIR in wp-config.php auf einen Ordner
	 * außerhalb des Webroots setzen. Ohne Konstante: uploads/hbaes-reisekosten-belege/.
	 *
	 * @return string
	 */
	public function belege_verzeichnis(): string {
		$konstante = $this->pfad_aus_konstante( 'HBAES_REISEKOSTEN_BELEGE_DIR' );

		return $konstante ?? trailingslashit( wp_upload_dir( null, false )['basedir'] ) . self::BELEGE_ORDNER . '/';
	}

	/**
	 * Unterordner eines Mandanten im Beleg- bzw. Backup-Ordner, z. B. „m2/“ (relativ, mit abschließendem Slash).
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return string
	 */
	public static function mandanten_ordner( int $mandant ): string {
		return 'm' . $mandant . '/';
	}

	/**
	 * Liest einen Ordner aus einer Konstante (relative Angaben gelten ab ABSPATH).
	 *
	 * @param string $name Name der Konstante.
	 * @return string|null Pfad mit abschließendem Slash oder null, wenn nicht gesetzt.
	 */
	public function pfad_aus_konstante( string $name ): ?string {
		if ( ! defined( $name ) || '' === trim( (string) constant( $name ) ) ) {
			return null;
		}

		$pfad = trim( (string) constant( $name ) );
		if ( ! path_is_absolute( $pfad ) ) {
			$pfad = ABSPATH . ltrim( $pfad, '/\\' );
		}

		return trailingslashit( wp_normalize_path( $pfad ) );
	}

	/**
	 * Legt .htaccess (Zugriff verboten) und index.php in einem Verzeichnis an, falls sie fehlen.
	 *
	 * .htaccess wirkt nur unter Apache/LiteSpeed. Unter nginx muss der Ordner
	 * zusätzlich in der Serverkonfiguration gesperrt werden.
	 *
	 * @param string $verzeichnis Absoluter Pfad mit abschließendem Slash.
	 */
	public function verzeichnis_schuetzen( string $verzeichnis ): void {
		$verzeichnis = trailingslashit( $verzeichnis );

		$dateien = array(
			'.htaccess' => "# Direkter Zugriff verboten – Download nur über das Plugin.\n"
				. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
			'index.php' => "<?php\n// Silence is golden.\n",
		);

		foreach ( $dateien as $name => $inhalt ) {
			if ( ! file_exists( $verzeichnis . $name ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Einmalige Schutzdatei bei der Installation.
				file_put_contents( $verzeichnis . $name, $inhalt );
			}
		}
	}

	/**
	 * Absoluter Pfad zum Backup-Basisordner (mit abschließendem Slash).
	 *
	 * Konstante HBAES_REISEKOSTEN_BACKUP_DIR, sonst neben dem Belegordner – damit Backups
	 * nicht im Webroot landen, wenn die Belege außerhalb liegen.
	 *
	 * @return string
	 */
	public function backup_verzeichnis(): string {
		$konstante = $this->pfad_aus_konstante( 'HBAES_REISEKOSTEN_BACKUP_DIR' );
		if ( null !== $konstante ) {
			return $konstante;
		}

		return trailingslashit( dirname( untrailingslashit( $this->belege_verzeichnis() ) ) ) . self::BACKUP_ORDNER . '/';
	}

	/**
	 * Liegt ein Pfad innerhalb des Webroots (ABSPATH oder DOCUMENT_ROOT)?
	 *
	 * @param string $pfad Pfad.
	 * @return bool
	 */
	public function im_webroot( string $pfad ): bool {
		$wurzeln = array( ABSPATH );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$wurzeln[] = sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) );
		}

		$pfad = $this->normalisieren( $pfad );
		foreach ( $wurzeln as $wurzel ) {
			if ( str_starts_with( $pfad, $this->normalisieren( $wurzel ) ) ) {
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
	public function beschreibbar( string $pfad ): bool {
		return wp_mkdir_p( $pfad ) && wp_is_writable( $pfad );
	}

	/**
	 * Pfad für Vergleiche: realpath falls vorhanden, Schrägstriche, Windows ohne Groß-/Kleinschreibung.
	 *
	 * @param string $pfad Pfad.
	 * @return string Mit abschließendem Slash.
	 */
	public function normalisieren( string $pfad ): string {
		$echt = realpath( $pfad );
		$pfad = trailingslashit( wp_normalize_path( false !== $echt ? $echt : $pfad ) );

		return '\\' === DIRECTORY_SEPARATOR ? strtolower( $pfad ) : $pfad;
	}
}
