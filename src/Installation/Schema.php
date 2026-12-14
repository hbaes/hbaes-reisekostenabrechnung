<?php
/**
 * Datenbankschema per dbDelta(), Schema-Version und Sperre gegen parallele Aktualisierungen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Saetze;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datenbankschema per dbDelta(), Schema-Version und Sperre gegen parallele Aktualisierungen.
 *
 * Hinweis: Lokal läuft SQLite (Studio), live MariaDB – nur portables SQL verwenden.
 */
final class Schema {

	/**
	 * Aktuelle Schema-Version. Bei jeder Schemaänderung erhöhen.
	 */
	public const SCHEMA_VERSION = '14';

	/**
	 * Option, in der die installierte Schema-Version gespeichert wird.
	 */
	public const OPTION_SCHEMA = 'hbaes_reisekosten_schema_version';

	/**
	 * Option als Sperre, damit nur eine Anfrage das Schema aktualisiert (Wert: Zeitstempel).
	 */
	public const OPTION_SPERRE = 'hbaes_reisekosten_schema_sperre';

	/**
	 * Nach so vielen Sekunden gilt eine Sperre als verwaist (z. B. nach einem Abbruch).
	 */
	private const SPERRE_SEKUNDEN = 300;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank       $db        Datenbankzugriff.
	 * @param Pfade           $pfade     Beleg- und Backup-Ordner.
	 * @param Rollen          $rollen    Rollen und Capabilities.
	 * @param Saetze          $saetze    Pauschalen und km-Sätze.
	 * @param ReiseRepository $reisen    Lesezugriff auf Reisen und Positionen.
	 * @param Migration         $migration Migration der alten Tabellen und Übernahme in den Mandanten „Standard“.
	 * @param MandantRepository $mandanten Mandanten.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Pfade $pfade,
		private readonly Rollen $rollen,
		private readonly Saetze $saetze,
		private readonly ReiseRepository $reisen,
		private readonly Migration $migration,
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Installiert das Schema, falls die gespeicherte Version veraltet ist.
	 */
	public function schema_pruefen(): void {
		if ( get_option( self::OPTION_SCHEMA ) !== self::SCHEMA_VERSION ) {
			$this->schema_installieren();
		}
	}

	/**
	 * Tabellen, Rollen, Standard-Sätze und Belegordner einrichten.
	 *
	 * Hinweis: Lokal läuft SQLite (Studio), live MariaDB – nur portables SQL verwenden.
	 */
	public function schema_installieren(): void {
		// Läuft bereits eine Aktualisierung (paralleler Seitenaufruf), nichts tun.
		if ( ! $this->sperren() ) {
			return;
		}

		try {
			$vorher = (int) get_option( self::OPTION_SCHEMA, 0 );

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $this->tabellen_sql() );

			// Daten aus den Tabellen bis Schema 8 (Präfix rk_) übernehmen. Bei einem Fehler bleibt die
			// Schema-Version stehen, die alten Tabellen bleiben erhalten und es folgt ein neuer Versuch.
			if ( ! $this->migration->tabellen_migrieren() ) {
				return;
			}

			// Gespeicherte Dauer für Reisen aus älteren Versionen nachtragen (ab Schema 7).
			$this->reisen->dauer_nachtragen();

			// Mandanten (ab Schema 14): Standard-Mandant anlegen, bisherige Belege in seinen Unterordner verschieben.
			$this->mandanten->standard_sicherstellen();
			$this->migration->belege_in_mandanten_ordner();
			if ( $vorher > 0 && $vorher < 14 ) {
				$this->migration->protokoll_dem_standard_zuordnen();
			}

			$this->rollen->einrichten();

			// add_option überschreibt keine bereits angepassten Sätze.
			add_option( Saetze::OPTION, $this->saetze->standard(), '', false );

			$this->belege_ordner_anlegen();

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
	private function sperren(): bool {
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
	 * Legt den Belegordner an und sperrt den direkten Zugriff.
	 */
	private function belege_ordner_anlegen(): void {
		$verzeichnis = $this->pfade->belege_verzeichnis();

		if ( wp_mkdir_p( $verzeichnis ) ) {
			$this->pfade->verzeichnis_schuetzen( $verzeichnis );
		}
	}

	/**
	 * Liefert die CREATE-TABLE-Anweisungen für dbDelta().
	 *
	 * Regeln für dbDelta: jedes Feld in eigener Zeile, zwei Leerzeichen nach PRIMARY KEY,
	 * KEY statt INDEX. Beträge als DECIMAL. IDs als vorzeichenbehaftetes INT (Access über ODBC),
	 * Soft-Delete über geloescht_am in allen Fachtabellen.
	 *
	 * @return string[]
	 */
	private function tabellen_sql(): array {
		$wpdb = $this->db->wpdb;

		$collate         = $wpdb->get_charset_collate();
		$reisen          = $this->db->tabelle( 'reisen' );
		$fahrtkosten     = $this->db->tabelle( 'fahrtkosten' );
		$verpflegung     = $this->db->tabelle( 'verpflegung' );
		$uebernachtungen = $this->db->tabelle( 'uebernachtungen' );
		$spesen          = $this->db->tabelle( 'spesen' );
		$belege          = $this->db->tabelle( 'belege' );
		$log             = $this->db->tabelle( Datenbank::TABELLE_LOG );
		$mandanten       = $this->db->tabelle( Datenbank::TABELLE_MANDANTEN );

		return array(
			"CREATE TABLE {$mandanten} (
				id int(11) NOT NULL AUTO_INCREMENT,
				name varchar(100) NOT NULL DEFAULT '',
				erstellt_am datetime NOT NULL,
				geaendert_am datetime NOT NULL,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY geloescht_am (geloescht_am)
			) {$collate};",

			"CREATE TABLE {$reisen} (
				id int(11) NOT NULL AUTO_INCREMENT,
				mandant_id int(11) NOT NULL DEFAULT 1,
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
				erstattet_auf varchar(20) DEFAULT NULL,
				erstattung_bemerkung varchar(255) DEFAULT NULL,
				archiviert_von int(11) DEFAULT NULL,
				archiviert_am datetime DEFAULT NULL,
				erstellt_am datetime NOT NULL,
				geaendert_am datetime NOT NULL,
				geloescht_von int(11) DEFAULT NULL,
				geloescht_am datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY mandant_id (mandant_id),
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
				datum date DEFAULT NULL,
				spesenart varchar(255) NOT NULL DEFAULT '',
				menge decimal(10,2) DEFAULT NULL,
				einzelpreis decimal(10,2) DEFAULT NULL,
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
				mandant_id int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY zeitpunkt (zeitpunkt),
				KEY stufe (stufe),
				KEY mandant_id (mandant_id)
			) {$collate};",
		);
	}
}
