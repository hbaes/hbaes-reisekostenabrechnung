<?php
/**
 * Ablage, Prüfung und Löschen von Belegdateien im geschützten Belegordner.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Belege;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Reisen\Fehler;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ablage, Prüfung und Löschen von Belegdateien im geschützten Belegordner.
 */
final class BelegService {

	/**
	 * Maximale Dateigröße.
	 */
	public const MAX_GROESSE = 10 * MB_IN_BYTES;

	/**
	 * Erlaubte Dateitypen (Endungen => MIME-Typ) für wp_check_filetype_and_ext().
	 */
	public const MIME_TYPEN = array(
		'pdf'          => 'application/pdf',
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
	);

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank       $db     Datenbankzugriff.
	 * @param Log             $log    Protokoll.
	 * @param Pfade           $pfade  Beleg- und Backup-Ordner.
	 * @param Berechtigungen  $rechte Rechteprüfung.
	 * @param ReiseRepository $reisen Lesezugriff auf Reisen und Positionen.
	 * @param Fehler          $fehler Fehlermeldungen der Fachlogik.
	 * @param BelegRepository $belege Lesezugriff auf Belege.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Pfade $pfade,
		private readonly Berechtigungen $rechte,
		private readonly ReiseRepository $reisen,
		private readonly Fehler $fehler,
		private readonly BelegRepository $belege,
	) {}

	/**
	 * Verarbeitet einen Upload aus $_FILES.
	 *
	 * @param int                  $reise_id     Reise-ID.
	 * @param array<string, mixed> $datei        Eintrag aus $_FILES.
	 * @param string               $beschreibung Beschreibung.
	 * @param int                  $benutzer_id  Handelnder Benutzer.
	 * @return int|WP_Error Beleg-ID.
	 */
	public function hochladen( int $reise_id, array $datei, string $beschreibung, int $benutzer_id ) {
		$fehler = (int) ( $datei['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $fehler ) {
			return new WP_Error( 'rk_upload', $this->upload_fehlertext( $fehler ) );
		}

		$tmp = (string) ( $datei['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'rk_upload', __( 'Ungültiger Upload.', 'hbaes-reisekostenabrechnung' ) );
		}

		return $this->ablegen( $reise_id, $tmp, (string) ( $datei['name'] ?? '' ), $beschreibung, $benutzer_id, true );
	}

	/**
	 * Prüft eine Datei und legt sie als Beleg ab (Upload oder vorhandene Datei, z. B. Import).
	 *
	 * @param int    $reise_id     Reise-ID.
	 * @param string $quelle       Pfad zur Quelldatei.
	 * @param string $originalname Ursprünglicher Dateiname.
	 * @param string $beschreibung Beschreibung.
	 * @param int    $benutzer_id  Handelnder Benutzer.
	 * @param bool   $ist_upload   True: hochgeladene Datei über wp_handle_upload() verschieben, sonst copy().
	 * @return int|WP_Error Beleg-ID.
	 */
	public function ablegen( int $reise_id, string $quelle, string $originalname, string $beschreibung, int $benutzer_id, bool $ist_upload = false ) {
		$wpdb = $this->db->wpdb;

		$reise = $this->reisen->holen( $reise_id );
		if ( null === $reise ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Die Reise wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( ! $this->rechte->darf_bearbeiten( $reise, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( 'Beleg hochladen', $reise_id, $benutzer_id );
		}

		$groesse = is_file( $quelle ) ? (int) filesize( $quelle ) : 0;
		if ( $groesse <= 0 || $groesse > self::MAX_GROESSE ) {
			return new WP_Error( 'rk_upload', __( 'Die Datei ist leer oder größer als 10 MB.', 'hbaes-reisekostenabrechnung' ) );
		}

		// Lesbarer Name nur zur Anzeige – auf der Platte liegt die Datei unter einem Zufallsnamen.
		$name = sanitize_text_field( wp_basename( $originalname ) );
		$typ  = wp_check_filetype_and_ext( $quelle, sanitize_file_name( $name ), self::MIME_TYPEN );
		if ( empty( $typ['ext'] ) || empty( $typ['type'] ) ) {
			return new WP_Error( 'rk_upload', __( 'Nur PDF-, JPG- und PNG-Dateien sind als Beleg erlaubt.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( ! empty( $typ['proper_filename'] ) ) {
			$name = $typ['proper_filename'];
		}
		if ( '' === $name ) {
			$name = 'beleg.' . $typ['ext'];
		}

		// Ablage unter m<Mandant>/<Jahr>/<Zufallsname>.<Endung> – nie unter dem Originalnamen.
		$unterordner = Pfade::mandanten_ordner( Berechtigungen::mandant_von( $reise ) ) . gmdate( 'Y' );
		$verzeichnis = $this->pfade->belege_verzeichnis() . $unterordner . '/';
		if ( ! wp_mkdir_p( $verzeichnis ) ) {
			return new WP_Error( 'rk_upload', __( 'Der Belegordner konnte nicht angelegt werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$dateiname = wp_generate_password( 32, false, false ) . '.' . $typ['ext'];
		$ziel      = $verzeichnis . $dateiname;
		if ( $ist_upload ) {
			$ok = $this->upload_ablegen( $quelle, $verzeichnis, $dateiname, $typ['type'], $groesse );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Vorhandene Datei (Import, Restore) bleibt an der Quelle erhalten; Ziel ist der geschützte Belegordner außerhalb der Mediathek.
			$ok = copy( $quelle, $ziel );
		}
		if ( ! $ok ) {
			return new WP_Error( 'rk_upload', __( 'Die Datei konnte nicht gespeichert werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$daten = array(
			'reise_id'           => $reise_id,
			'benutzer_id'        => $benutzer_id,
			'dateiname_original' => mb_substr( $name, 0, 255 ),
			'dateipfad'          => $unterordner . '/' . $dateiname,
			'mime_typ'           => $typ['type'],
			'groesse'            => $groesse,
			'beschreibung'       => mb_substr( sanitize_text_field( $beschreibung ), 0, 255 ),
			'hochgeladen_am'     => current_time( 'mysql' ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $wpdb->insert( $this->db->tabelle( 'belege' ), $daten ) ) {
			wp_delete_file( $ziel );
			$this->log->fehler( 'datenbank', 'Beleg konnte nicht gespeichert werden.', array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Der Beleg konnte nicht gespeichert werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$id = (int) $wpdb->insert_id;
		$this->reisen->beruehren( $reise_id );

		$this->log->info(
			'beleg',
			sprintf( 'Beleg #%d „%s“ zu Reise #%d hochgeladen (%s).', $id, $name, $reise_id, size_format( $groesse ) ),
			array( 'beleg_id' => $id ) + $daten
		);

		return $id;
	}

	/**
	 * Verschiebt eine hochgeladene Datei über wp_handle_upload() in den Belegordner (statt move_uploaded_file()).
	 *
	 * Der Zielordner kommt über einen kurzzeitigen Filter auf `upload_dir`, der Dateiname bleibt der Zufallsname. Typ
	 * und Größe sind zu diesem Zeitpunkt schon geprüft, WordPress prüft beides noch einmal mit derselben Liste.
	 *
	 * @param string $quelle      Temporäre Datei des Uploads.
	 * @param string $verzeichnis Zielordner mit abschließendem Schrägstrich.
	 * @param string $dateiname   Zufallsname mit Endung.
	 * @param string $mime        Geprüfter MIME-Typ.
	 * @param int    $groesse     Größe in Bytes.
	 * @return bool True, wenn die Datei unter $verzeichnis . $dateiname liegt.
	 */
	private function upload_ablegen( string $quelle, string $verzeichnis, string $dateiname, string $mime, int $groesse ): bool {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$ordner = untrailingslashit( $verzeichnis );
		$ziel   = static function ( array $uploads ) use ( $ordner ): array {
			return array_merge(
				$uploads,
				array(
					'path'   => $ordner,
					'url'    => '', // Belege haben keine öffentliche Adresse.
					'subdir' => '',
					'error'  => false,
				)
			);
		};

		// wp_handle_upload() erwartet die Datei als Referenz, deshalb eine Variable.
		$datei = array(
			'name'     => $dateiname,
			'type'     => $mime,
			'tmp_name' => $quelle,
			'error'    => UPLOAD_ERR_OK,
			'size'     => $groesse,
		);
		add_filter( 'upload_dir', $ziel, PHP_INT_MAX );
		$ergebnis = wp_handle_upload(
			$datei,
			array(
				'test_form'                => false,
				'mimes'                    => self::MIME_TYPEN,
				'unique_filename_callback' => static fn() => $dateiname,
			)
		);
		remove_filter( 'upload_dir', $ziel, PHP_INT_MAX );

		if ( ! is_array( $ergebnis ) || isset( $ergebnis['error'] ) || empty( $ergebnis['file'] ) ) {
			$this->log->fehler( 'beleg', 'Upload konnte nicht abgelegt werden.', array( 'fehler' => is_array( $ergebnis ) ? ( $ergebnis['error'] ?? '' ) : '' ) );
			return false;
		}

		// Ein fremder Filter (wp_handle_upload) könnte die Datei umbenannt oder verschoben haben: nur den erwarteten Ort akzeptieren.
		$erwartet = realpath( $verzeichnis . $dateiname );
		if ( false === $erwartet || realpath( (string) $ergebnis['file'] ) !== $erwartet ) {
			if ( is_file( (string) $ergebnis['file'] ) ) {
				wp_delete_file( (string) $ergebnis['file'] );
			}
			$this->log->fehler( 'beleg', 'Upload liegt nicht am erwarteten Ort.', array( 'datei' => wp_basename( (string) $ergebnis['file'] ) ) );
			return false;
		}
		return true;
	}

	/**
	 * Absoluter Pfad zur Belegdatei – nur wenn sie wirklich im Belegordner liegt.
	 *
	 * @param object $beleg Beleg.
	 * @return string|null
	 */
	public function pfad( object $beleg ): ?string {
		$basis = realpath( $this->pfade->belege_verzeichnis() );
		$pfad  = realpath( $this->pfade->belege_verzeichnis() . $beleg->dateipfad );

		if ( false === $basis || false === $pfad || ! str_starts_with( $pfad, $basis . DIRECTORY_SEPARATOR ) || ! is_file( $pfad ) ) {
			return null;
		}

		return $pfad;
	}

	/**
	 * Löscht einen Beleg (nur im Entwurf, nur Ersteller der Reise). Soft-Delete: Die Datei bleibt bis zum
	 * endgültigen Löschen nach der Frist im Papierkorb liegen, ist aber nicht mehr abrufbar.
	 *
	 * @param int $reise_id    Reise-ID.
	 * @param int $id          Beleg-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public function loeschen( int $reise_id, int $id, int $benutzer_id ) {
		$reise = $this->reisen->holen( $reise_id );
		$beleg = $this->belege->holen( $id );

		if ( null === $reise || null === $beleg || (int) $beleg->reise_id !== $reise_id ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Beleg nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( ! $this->rechte->darf_bearbeiten( $reise, $benutzer_id ) ) {
			return $this->fehler->zugriff_verweigert( 'Beleg löschen', $reise_id, $benutzer_id, array( 'beleg_id' => $id ) );
		}

		$this->entfernen( $beleg );
		$this->reisen->beruehren( $reise_id );

		$this->log->info(
			'beleg',
			sprintf( 'Beleg #%d „%s“ der Reise #%d gelöscht.', $id, $beleg->dateiname_original, $reise_id ),
			array(
				'reise_id' => $reise_id,
				'beleg'    => (array) $beleg,
			)
		);

		return true;
	}

	/**
	 * Markiert einen Beleg als gelöscht und entfernt die Verweise aus den Positionen.
	 *
	 * @param object $beleg Beleg.
	 */
	private function entfernen( object $beleg ): void {
		$wpdb = $this->db->wpdb;

		foreach ( ReiseRepository::POSITIONEN as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $this->db->tabelle( $typ ), array( 'beleg_id' => null ), array( 'beleg_id' => (int) $beleg->id ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $this->db->tabelle( 'belege' ), array( 'geloescht_am' => current_time( 'mysql' ) ), array( 'id' => (int) $beleg->id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Löscht Belege endgültig (Datei und Datensatz). Nur für Papierkorb::papierkorb_leeren(), ohne Rechteprüfung.
	 *
	 * @param string            $bedingung Feste WHERE-Bedingung mit Platzhaltern, z. B. 'reise_id = %d'.
	 * @param array<int, mixed> $werte     Werte für die Platzhalter.
	 * @return int Anzahl gelöschter Datensätze.
	 */
	public function endgueltig_loeschen( string $bedingung, array $werte ): int {
		$wpdb = $this->db->wpdb;

		$tabelle = $this->db->tabelle( 'belege' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bedingung ist fest im Code.
		$belege = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE $bedingung", array_merge( array( $tabelle ), $werte ) ) );
		$anzahl = 0;

		foreach ( $belege as $beleg ) {
			$pfad = $this->pfad( $beleg );
			if ( null !== $pfad ) {
				wp_delete_file( $pfad );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$anzahl += (int) $wpdb->delete( $tabelle, array( 'id' => (int) $beleg->id ), array( '%d' ) );
		}

		return $anzahl;
	}

	/**
	 * Lesbare Meldung zu einem Upload-Fehlercode.
	 *
	 * @param int $code UPLOAD_ERR_*.
	 * @return string
	 */
	private function upload_fehlertext( int $code ): string {
		return match ( $code ) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __( 'Die Datei ist zu groß.', 'hbaes-reisekostenabrechnung' ),
			UPLOAD_ERR_PARTIAL                        => __( 'Die Datei wurde nur teilweise hochgeladen.', 'hbaes-reisekostenabrechnung' ),
			UPLOAD_ERR_NO_FILE                        => __( 'Bitte eine Datei auswählen.', 'hbaes-reisekostenabrechnung' ),
			default                                   => __( 'Der Upload ist fehlgeschlagen.', 'hbaes-reisekostenabrechnung' ),
		};
	}
}
