<?php
/**
 * Belege: Upload, geschützte Ablage, Download, Löschen.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verwaltet Belegdateien im geschützten Ordner und die Tabelle hbaes_rk_belege.
 */
final class Hbaes_Reisekosten_Belege {

	/**
	 * Maximale Dateigröße.
	 */
	public const MAX_GROESSE = 10 * MB_IN_BYTES;

	/**
	 * Erlaubte Dateitypen (Endungen => MIME-Typ) für wp_check_filetype_and_ext().
	 */
	private const MIME_TYPEN = array(
		'pdf'          => 'application/pdf',
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
	);

	/**
	 * Belege einer Reise.
	 *
	 * @param int $reise_id Reise-ID.
	 * @return object[]
	 */
	public static function fuer_reise( int $reise_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE reise_id = %d AND geloescht_am IS NULL ORDER BY hochgeladen_am, id', Hbaes_Reisekosten_Db::tabelle( 'belege' ), $reise_id )
		);
	}

	/**
	 * Ein Beleg oder null.
	 *
	 * @param int $id Beleg-ID.
	 * @return object|null
	 */
	public static function holen( int $id ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$beleg = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND geloescht_am IS NULL', Hbaes_Reisekosten_Db::tabelle( 'belege' ), $id ) );

		return $beleg ?: null;
	}

	/**
	 * Verarbeitet einen Upload aus $_FILES.
	 *
	 * @param int                  $reise_id     Reise-ID.
	 * @param array<string, mixed> $datei        Eintrag aus $_FILES.
	 * @param string               $beschreibung Beschreibung.
	 * @param int                  $benutzer_id  Handelnder Benutzer.
	 * @return int|WP_Error Beleg-ID.
	 */
	public static function hochladen( int $reise_id, array $datei, string $beschreibung, int $benutzer_id ) {
		$fehler = (int) ( $datei['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $fehler ) {
			return new WP_Error( 'rk_upload', self::upload_fehlertext( $fehler ) );
		}

		$tmp = (string) ( $datei['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'rk_upload', __( 'Ungültiger Upload.', 'hbaes-reisekostenabrechnung' ) );
		}

		return self::ablegen( $reise_id, $tmp, (string) ( $datei['name'] ?? '' ), $beschreibung, $benutzer_id, true );
	}

	/**
	 * Prüft eine Datei und legt sie als Beleg ab (Upload oder vorhandene Datei, z. B. Import).
	 *
	 * @param int    $reise_id     Reise-ID.
	 * @param string $quelle       Pfad zur Quelldatei.
	 * @param string $originalname Ursprünglicher Dateiname.
	 * @param string $beschreibung Beschreibung.
	 * @param int    $benutzer_id  Handelnder Benutzer.
	 * @param bool   $ist_upload   True: move_uploaded_file(), sonst copy().
	 * @return int|WP_Error Beleg-ID.
	 */
	public static function ablegen( int $reise_id, string $quelle, string $originalname, string $beschreibung, int $benutzer_id, bool $ist_upload = false ) {
		global $wpdb;

		$reise = Hbaes_Reisekosten_Reisen::holen( $reise_id );
		if ( null === $reise ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Die Reise wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( ! Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $benutzer_id ) ) {
			return Hbaes_Reisekosten_Reisen::zugriff_verweigert( 'Beleg hochladen', $reise_id, $benutzer_id );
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

		// Ablage unter <Jahr>/<Zufallsname>.<Endung> – nie unter dem Originalnamen.
		$unterordner = gmdate( 'Y' );
		$verzeichnis = Hbaes_Reisekosten_Installer::belege_verzeichnis() . $unterordner . '/';
		if ( ! wp_mkdir_p( $verzeichnis ) ) {
			return new WP_Error( 'rk_upload', __( 'Der Belegordner konnte nicht angelegt werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$dateiname = wp_generate_password( 32, false, false ) . '.' . $typ['ext'];
		$ziel      = $verzeichnis . $dateiname;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Geschützter Ordner außerhalb der Mediathek.
		$ok = $ist_upload ? move_uploaded_file( $quelle, $ziel ) : copy( $quelle, $ziel );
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
		if ( false === $wpdb->insert( Hbaes_Reisekosten_Db::tabelle( 'belege' ), $daten ) ) {
			wp_delete_file( $ziel );
			Hbaes_Reisekosten_Log::fehler( 'datenbank', 'Beleg konnte nicht gespeichert werden.', array( 'fehler' => $wpdb->last_error ) );
			return new WP_Error( 'rk_datenbank', __( 'Der Beleg konnte nicht gespeichert werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$id = (int) $wpdb->insert_id;
		Hbaes_Reisekosten_Reisen::beruehren( $reise_id );

		Hbaes_Reisekosten_Log::info(
			'beleg',
			sprintf( 'Beleg #%d „%s“ zu Reise #%d hochgeladen (%s).', $id, $name, $reise_id, size_format( $groesse ) ),
			array( 'beleg_id' => $id ) + $daten
		);

		return $id;
	}

	/**
	 * Absoluter Pfad zur Belegdatei – nur wenn sie wirklich im Belegordner liegt.
	 *
	 * @param object $beleg Beleg.
	 * @return string|null
	 */
	public static function pfad( object $beleg ): ?string {
		$basis = realpath( Hbaes_Reisekosten_Installer::belege_verzeichnis() );
		$pfad  = realpath( Hbaes_Reisekosten_Installer::belege_verzeichnis() . $beleg->dateipfad );

		if ( false === $basis || false === $pfad || ! str_starts_with( $pfad, $basis . DIRECTORY_SEPARATOR ) || ! is_file( $pfad ) ) {
			return null;
		}

		return $pfad;
	}

	/**
	 * Liefert einen Beleg nach Rechteprüfung als Download aus und beendet die Anfrage.
	 *
	 * @param int $id          Beleg-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 */
	public static function ausliefern( int $id, int $benutzer_id ): void {
		$beleg = self::holen( $id );
		$reise = $beleg ? Hbaes_Reisekosten_Reisen::holen( (int) $beleg->reise_id ) : null;

		if ( null === $beleg || null === $reise ) {
			wp_die( esc_html__( 'Beleg nicht gefunden.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 404 ) );
		}

		if ( ! Hbaes_Reisekosten_Status::darf_ansehen( $reise, $benutzer_id ) ) {
			Hbaes_Reisekosten_Reisen::zugriff_verweigert( 'Beleg herunterladen', (int) $reise->id, $benutzer_id, array( 'beleg_id' => $id ) );
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}

		$pfad = self::pfad( $beleg );
		if ( null === $pfad ) {
			Hbaes_Reisekosten_Log::fehler(
				'beleg',
				sprintf( 'Belegdatei zu Beleg #%d fehlt.', $id ),
				array(
					'reise_id'  => (int) $reise->id,
					'dateipfad' => $beleg->dateipfad,
				)
			);
			wp_die( esc_html__( 'Die Belegdatei ist nicht vorhanden.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 404 ) );
		}

		Hbaes_Reisekosten_Log::info(
			'beleg',
			sprintf( 'Beleg #%d „%s“ der Reise #%d heruntergeladen.', $id, $beleg->dateiname_original, (int) $reise->id ),
			array(
				'reise_id' => (int) $reise->id,
				'beleg_id' => $id,
			)
		);

		$dateiname = str_replace( array( '"', "\r", "\n", '\\' ), '', $beleg->dateiname_original );

		nocache_headers();
		header( 'Content-Type: ' . ( in_array( $beleg->mime_typ, self::MIME_TYPEN, true ) ? $beleg->mime_typ : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . $dateiname . '"; filename*=UTF-8\'\'' . rawurlencode( $dateiname ) );
		header( 'Content-Length: ' . (string) filesize( $pfad ) );
		header( 'X-Content-Type-Options: nosniff' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $pfad );
		exit;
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
	public static function loeschen( int $reise_id, int $id, int $benutzer_id ) {
		$reise = Hbaes_Reisekosten_Reisen::holen( $reise_id );
		$beleg = self::holen( $id );

		if ( null === $reise || null === $beleg || (int) $beleg->reise_id !== $reise_id ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Beleg nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( ! Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $benutzer_id ) ) {
			return Hbaes_Reisekosten_Reisen::zugriff_verweigert( 'Beleg löschen', $reise_id, $benutzer_id, array( 'beleg_id' => $id ) );
		}

		self::entfernen( $beleg );
		Hbaes_Reisekosten_Reisen::beruehren( $reise_id );

		Hbaes_Reisekosten_Log::info(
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
	private static function entfernen( object $beleg ): void {
		global $wpdb;

		foreach ( Hbaes_Reisekosten_Reisen::POSITIONEN as $typ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( Hbaes_Reisekosten_Db::tabelle( $typ ), array( 'beleg_id' => null ), array( 'beleg_id' => (int) $beleg->id ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Hbaes_Reisekosten_Db::tabelle( 'belege' ), array( 'geloescht_am' => current_time( 'mysql' ) ), array( 'id' => (int) $beleg->id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Löscht Belege endgültig (Datei und Datensatz). Nur für Reisen::papierkorb_leeren(), ohne Rechteprüfung.
	 *
	 * @param string            $bedingung Feste WHERE-Bedingung mit Platzhaltern, z. B. 'reise_id = %d'.
	 * @param array<int, mixed> $werte     Werte für die Platzhalter.
	 * @return int Anzahl gelöschter Datensätze.
	 */
	public static function endgueltig_loeschen( string $bedingung, array $werte ): int {
		global $wpdb;

		$tabelle = Hbaes_Reisekosten_Db::tabelle( 'belege' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bedingung ist fest im Code.
		$belege = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE $bedingung", array_merge( array( $tabelle ), $werte ) ) );
		$anzahl = 0;

		foreach ( $belege as $beleg ) {
			$pfad = self::pfad( $beleg );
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
	private static function upload_fehlertext( int $code ): string {
		return match ( $code ) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __( 'Die Datei ist zu groß.', 'hbaes-reisekostenabrechnung' ),
			UPLOAD_ERR_PARTIAL                        => __( 'Die Datei wurde nur teilweise hochgeladen.', 'hbaes-reisekostenabrechnung' ),
			UPLOAD_ERR_NO_FILE                        => __( 'Bitte eine Datei auswählen.', 'hbaes-reisekostenabrechnung' ),
			default                                   => __( 'Der Upload ist fehlgeschlagen.', 'hbaes-reisekostenabrechnung' ),
		};
	}
}
