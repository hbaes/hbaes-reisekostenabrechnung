<?php
/**
 * Aktivierung, Deaktivierung und Datenbankschema.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verwaltet Installation, Schema-Version, Rollen, Standard-Sätze und Belegordner.
 */
final class Hbaes_Reisekosten_Installer {

	/**
	 * Aktuelle Schema-Version. Bei jeder Schemaänderung erhöhen.
	 */
	public const SCHEMA_VERSION = '9';

	/**
	 * Option, in der die installierte Schema-Version gespeichert wird.
	 */
	public const OPTION_SCHEMA = 'hbaes_reisekosten_schema_version';

	/**
	 * Option mit den Pauschalen und Kilometersätzen.
	 */
	public const OPTION_SAETZE = 'hbaes_reisekosten_saetze';

	/**
	 * Option als Sperre, damit nur eine Anfrage das Schema aktualisiert (Wert: Zeitstempel).
	 */
	public const OPTION_SPERRE = 'hbaes_reisekosten_schema_sperre';

	/**
	 * Nach so vielen Sekunden gilt eine Sperre als verwaist (z. B. nach einem Abbruch).
	 */
	private const SPERRE_SEKUNDEN = 300;

	/**
	 * Name des geschützten Belegordners unterhalb von uploads.
	 */
	public const BELEGE_ORDNER = 'hbaes-reisekosten-belege';

	/**
	 * Aktivierungs-Hook.
	 */
	public static function aktivieren(): void {
		self::schema_installieren();

		// Belege/Backups an einen geänderten Speicherort umziehen, bevor ein Backup gesucht wird.
		Hbaes_Reisekosten_Speicherort::pruefen();

		// Backup aus einer früheren Deinstallation einspielen (nur bei leerer Installation).
		if ( Hbaes_Reisekosten_Backup::wiederherstellen() ) {
			self::verzeichnis_schuetzen( self::belege_verzeichnis() );
		}

		Hbaes_Reisekosten_Log::info( 'plugin', sprintf( 'Plugin aktiviert (Version %s).', HBAES_REISEKOSTEN_VERSION ) );
	}

	/**
	 * Deaktivierungs-Hook. Daten bleiben erhalten (Löschen erst in uninstall.php).
	 */
	public static function deaktivieren(): void {
		Hbaes_Reisekosten_Wartung::planung_entfernen();
		Hbaes_Reisekosten_Log::info( 'plugin', 'Plugin deaktiviert.' );
	}

	/**
	 * Installiert das Schema, falls die gespeicherte Version veraltet ist.
	 */
	public static function schema_pruefen(): void {
		if ( get_option( self::OPTION_SCHEMA ) !== self::SCHEMA_VERSION ) {
			self::schema_installieren();
		}
	}

	/**
	 * Standard-Sätze nach deutschem Steuerrecht (Inland). Werte vor Produktivbetrieb prüfen.
	 *
	 * @return array<string, float>
	 */
	public static function standard_saetze(): array {
		return array(
			'verpflegung_ab_8h'        => 14.00, // Eintägig > 8 Std. sowie An- und Abreisetag.
			'verpflegung_24h'          => 28.00, // Volle Kalendertage.
			'kuerzung_fruehstueck_pct' => 20.0,  // Prozent der 24-Std.-Pauschale.
			'kuerzung_mittagessen_pct' => 40.0,
			'kuerzung_abendessen_pct'  => 40.0,
			'km_pkw'                   => 0.30,
			'km_motorrad'              => 0.20,
		);
	}

	/**
	 * Absoluter Pfad zum Belegordner (mit abschließendem Slash).
	 *
	 * Empfohlen: Konstante HBAES_REISEKOSTEN_BELEGE_DIR in wp-config.php auf einen Ordner
	 * außerhalb des Webroots setzen. Ohne Konstante: uploads/hbaes-reisekosten-belege/.
	 *
	 * @return string
	 */
	public static function belege_verzeichnis(): string {
		$konstante = self::pfad_aus_konstante( 'HBAES_REISEKOSTEN_BELEGE_DIR' );

		return $konstante ?? trailingslashit( wp_upload_dir( null, false )['basedir'] ) . self::BELEGE_ORDNER . '/';
	}

	/**
	 * Liest einen Ordner aus einer Konstante (relative Angaben gelten ab ABSPATH).
	 *
	 * @param string $name Name der Konstante.
	 * @return string|null Pfad mit abschließendem Slash oder null, wenn nicht gesetzt.
	 */
	public static function pfad_aus_konstante( string $name ): ?string {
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
	 * Tabellen, Rollen, Standard-Sätze und Belegordner einrichten.
	 *
	 * Hinweis: Lokal läuft SQLite (Studio), live MariaDB – nur portables SQL verwenden.
	 */
	private static function schema_installieren(): void {
		// Läuft bereits eine Aktualisierung (paralleler Seitenaufruf), nichts tun.
		if ( ! self::sperren() ) {
			return;
		}

		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( self::tabellen_sql() );

			// Daten aus den Tabellen bis Schema 8 (Präfix rk_) übernehmen. Bei einem Fehler bleibt die
			// Schema-Version stehen, die alten Tabellen bleiben erhalten und es folgt ein neuer Versuch.
			if ( ! self::tabellen_migrieren() ) {
				return;
			}

			// Gespeicherte Dauer für Reisen aus älteren Versionen nachtragen (ab Schema 7).
			Hbaes_Reisekosten_Reisen::dauer_nachtragen();

			Hbaes_Reisekosten_Rollen::einrichten();

			// add_option überschreibt keine bereits angepassten Sätze.
			add_option( self::OPTION_SAETZE, self::standard_saetze(), '', false );

			self::belege_ordner_anlegen();

			update_option( self::OPTION_SCHEMA, self::SCHEMA_VERSION, false );
		} finally {
			delete_option( self::OPTION_SPERRE );
		}
	}

	/**
	 * Setzt die Sperre für die Schema-Aktualisierung. Eine verwaiste Sperre wird übernommen.
	 *
	 * @return bool True, wenn diese Anfrage aktualisieren darf.
	 */
	private static function sperren(): bool {
		if ( add_option( self::OPTION_SPERRE, time(), '', false ) ) {
			return true;
		}

		if ( (int) get_option( self::OPTION_SPERRE ) < time() - self::SPERRE_SEKUNDEN ) {
			update_option( self::OPTION_SPERRE, time(), false );
			return true;
		}

		return false;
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
	private static function tabellen_migrieren(): bool {
		global $wpdb;

		$ok = true;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Platzhalterlisten werden aus festen Spaltennamen gebaut.
		foreach ( array_merge( array( Hbaes_Reisekosten_Db::TABELLE_LOG ), Hbaes_Reisekosten_Db::TABELLEN ) as $kurzname ) {
			$alt = Hbaes_Reisekosten_Db::alte_tabelle( $kurzname );
			$neu = Hbaes_Reisekosten_Db::tabelle( $kurzname );
			if ( ! Hbaes_Reisekosten_Db::existiert( $alt ) ) {
				continue;
			}

			$alt_anzahl = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $alt ) );
			$vorher     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $neu ) );
			$spalten    = array_values( array_intersect( $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $alt ) ), $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $neu ) ) ) );

			// Die neue Tabelle ist schon befüllt: beim Protokoll (Einträge seit dem Update) ohne IDs kopieren,
			// bei Fachdaten abbrechen statt zu mischen.
			if ( $vorher > 0 ) {
				if ( Hbaes_Reisekosten_Db::TABELLE_LOG !== $kurzname ) {
					Hbaes_Reisekosten_Log::fehler( 'datenbank', sprintf( 'Migration von %s abgebrochen: %s enthält bereits Daten.', $alt, $neu ) );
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
				Hbaes_Reisekosten_Log::fehler(
					'datenbank',
					sprintf( 'Migration von %s fehlgeschlagen: %d Zeilen erwartet, %d übernommen. Die alte Tabelle bleibt erhalten.', $alt, $alt_anzahl, $nachher - $vorher ),
					array( 'fehler' => $wpdb->last_error )
				);
				$ok = false;
				continue;
			}

			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $alt ) );
			Hbaes_Reisekosten_Log::info( 'datenbank', sprintf( 'Tabelle %s nach %s migriert (%d Zeilen).', $alt, $neu, $alt_anzahl ) );
		}
		// phpcs:enable

		return $ok;
	}

	/**
	 * Legt den Belegordner an und sperrt den direkten Zugriff.
	 */
	private static function belege_ordner_anlegen(): void {
		$verzeichnis = self::belege_verzeichnis();

		if ( wp_mkdir_p( $verzeichnis ) ) {
			self::verzeichnis_schuetzen( $verzeichnis );
		}
	}

	/**
	 * Legt .htaccess (Zugriff verboten) und index.php in einem Verzeichnis an, falls sie fehlen.
	 *
	 * .htaccess wirkt nur unter Apache/LiteSpeed. Unter nginx muss der Ordner
	 * zusätzlich in der Serverkonfiguration gesperrt werden.
	 *
	 * @param string $verzeichnis Absoluter Pfad mit abschließendem Slash.
	 */
	public static function verzeichnis_schuetzen( string $verzeichnis ): void {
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
	 * Liefert die CREATE-TABLE-Anweisungen für dbDelta().
	 *
	 * dbDelta-Regeln: jedes Feld in eigener Zeile, zwei Leerzeichen nach PRIMARY KEY,
	 * KEY statt INDEX. Beträge als DECIMAL. IDs als vorzeichenbehaftetes INT (Access über ODBC),
	 * Soft-Delete über geloescht_am in allen Fachtabellen.
	 *
	 * @return string[]
	 */
	private static function tabellen_sql(): array {
		global $wpdb;

		$collate         = $wpdb->get_charset_collate();
		$reisen          = Hbaes_Reisekosten_Db::tabelle( 'reisen' );
		$fahrtkosten     = Hbaes_Reisekosten_Db::tabelle( 'fahrtkosten' );
		$verpflegung     = Hbaes_Reisekosten_Db::tabelle( 'verpflegung' );
		$uebernachtungen = Hbaes_Reisekosten_Db::tabelle( 'uebernachtungen' );
		$spesen          = Hbaes_Reisekosten_Db::tabelle( 'spesen' );
		$belege          = Hbaes_Reisekosten_Db::tabelle( 'belege' );
		$log             = Hbaes_Reisekosten_Db::tabelle( Hbaes_Reisekosten_Db::TABELLE_LOG );

		return array(
			"CREATE TABLE {$reisen} (
				id int(11) NOT NULL AUTO_INCREMENT,
				benutzer_id int(11) NOT NULL,
				zweck varchar(255) NOT NULL DEFAULT '',
				reiseziel varchar(255) NOT NULL DEFAULT '',
				mitreisende varchar(255) NOT NULL DEFAULT '',
				beginn datetime NOT NULL,
				ende datetime NOT NULL,
				dauer_minuten int(11) NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'entwurf',
				bemerkung text,
				eingereicht_am datetime DEFAULT NULL,
				entschieden_von int(11) DEFAULT NULL,
				entschieden_am datetime DEFAULT NULL,
				ablehnungsgrund text,
				erstattet_von int(11) DEFAULT NULL,
				erstattet_am datetime DEFAULT NULL,
				archiviert_von int(11) DEFAULT NULL,
				archiviert_am datetime DEFAULT NULL,
				erstellt_am datetime NOT NULL,
				geaendert_am datetime NOT NULL,
				geloescht_von int(11) DEFAULT NULL,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY benutzer_id (benutzer_id),
				KEY status (status),
				KEY beginn (beginn),
				KEY archiviert_am (archiviert_am),
				KEY geloescht_am (geloescht_am)
			) {$collate};",

			"CREATE TABLE {$fahrtkosten} (
				id int(11) NOT NULL AUTO_INCREMENT,
				reise_id int(11) NOT NULL,
				datum date NOT NULL,
				verkehrsmittel varchar(20) NOT NULL DEFAULT 'pkw_privat',
				strecke varchar(255) NOT NULL DEFAULT '',
				kilometer decimal(8,1) DEFAULT NULL,
				km_satz decimal(5,2) DEFAULT NULL,
				betrag decimal(10,2) NOT NULL DEFAULT 0.00,
				beleg_id int(11) DEFAULT NULL,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY reise_id (reise_id),
				KEY geloescht_am (geloescht_am)
			) {$collate};",

			"CREATE TABLE {$verpflegung} (
				id int(11) NOT NULL AUTO_INCREMENT,
				reise_id int(11) NOT NULL,
				datum date NOT NULL,
				tagesart varchar(20) NOT NULL DEFAULT 'voller_tag',
				fruehstueck tinyint(1) NOT NULL DEFAULT 0,
				mittagessen tinyint(1) NOT NULL DEFAULT 0,
				abendessen tinyint(1) NOT NULL DEFAULT 0,
				pauschale decimal(10,2) NOT NULL DEFAULT 0.00,
				kuerzung decimal(10,2) NOT NULL DEFAULT 0.00,
				betrag decimal(10,2) NOT NULL DEFAULT 0.00,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY reise_datum (reise_id,datum),
				KEY geloescht_am (geloescht_am)
			) {$collate};",

			"CREATE TABLE {$uebernachtungen} (
				id int(11) NOT NULL AUTO_INCREMENT,
				reise_id int(11) NOT NULL,
				datum date NOT NULL,
				naechte smallint(6) NOT NULL DEFAULT 1,
				unterkunft varchar(255) NOT NULL DEFAULT '',
				betrag decimal(10,2) NOT NULL DEFAULT 0.00,
				fruehstueck_inklusive tinyint(1) NOT NULL DEFAULT 0,
				beleg_id int(11) DEFAULT NULL,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY reise_id (reise_id),
				KEY geloescht_am (geloescht_am)
			) {$collate};",

			"CREATE TABLE {$spesen} (
				id int(11) NOT NULL AUTO_INCREMENT,
				reise_id int(11) NOT NULL,
				spesenart varchar(255) NOT NULL DEFAULT '',
				betrag decimal(10,2) NOT NULL DEFAULT 0.00,
				beleg_id int(11) DEFAULT NULL,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY reise_id (reise_id),
				KEY geloescht_am (geloescht_am)
			) {$collate};",

			"CREATE TABLE {$belege} (
				id int(11) NOT NULL AUTO_INCREMENT,
				reise_id int(11) NOT NULL,
				benutzer_id int(11) NOT NULL,
				dateiname_original varchar(255) NOT NULL DEFAULT '',
				dateipfad varchar(255) NOT NULL DEFAULT '',
				mime_typ varchar(100) NOT NULL DEFAULT '',
				groesse int(11) NOT NULL DEFAULT 0,
				beschreibung varchar(255) NOT NULL DEFAULT '',
				hochgeladen_am datetime NOT NULL,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY reise_id (reise_id),
				KEY geloescht_am (geloescht_am)
			) {$collate};",

			"CREATE TABLE {$log} (
				id int(11) NOT NULL AUTO_INCREMENT,
				zeitpunkt datetime NOT NULL,
				stufe varchar(10) NOT NULL DEFAULT 'info',
				bereich varchar(50) NOT NULL DEFAULT '',
				nachricht text NOT NULL,
				kontext longtext,
				benutzer_id int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY zeitpunkt (zeitpunkt),
				KEY stufe (stufe)
			) {$collate};",
		);
	}
}
