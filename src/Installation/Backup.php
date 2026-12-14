<?php
/**
 * Sichert Tabellen, Einstellungen und Belege vor dem Uninstall und spielt sie bei der Aktivierung wieder ein.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use DateTimeImmutable;
use DateTimeZone;
use FilesystemIterator;
use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sichert Tabellen, Einstellungen und Belege vor dem Uninstall und spielt sie bei der Aktivierung wieder ein.
 *
 * Aufbau eines Backups:
 *   daten.json – Tabelleninhalte, Sätze, Benutzerzuordnung (ID => Login), Versionen
 *   belege/    – der verschobene Belegordner
 */
final class Backup {

	/**
	 * Dateiname der Datenbanksicherung.
	 */
	public const DATEI_DATEN = 'daten.json';

	/**
	 * Suffix für bereits wiederhergestellte Backups.
	 */
	public const SUFFIX_WIEDERHERGESTELLT = '-wiederhergestellt';

	/**
	 * Format des Zeitstempels im Ordnernamen (UTC).
	 */
	private const ZEITFORMAT = 'Ymd-His';

	/**
	 * Gültige Backup-Ordnernamen. Andere Ordner werden nie angefasst.
	 */
	private const MUSTER_ORDNER = '/^(\d{8}-\d{6})(' . self::SUFFIX_WIEDERHERGESTELLT . ')?$/';

	/**
	 * Backups, die älter sind, werden gelöscht (außer dem neuesten).
	 */
	public const AUFBEWAHRUNG = 30 * DAY_IN_SECONDS;

	/**
	 * Option: Anzahl Warnungen der letzten Wiederherstellung (für den Admin-Hinweis).
	 */
	public const OPTION_WARNUNGEN = 'hbaes_reisekosten_restore_warnungen';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank       $db     Datenbankzugriff.
	 * @param Log             $log    Protokoll.
	 * @param Pfade           $pfade  Beleg- und Backup-Ordner.
	 * @param Saetze          $saetze Pauschalen und km-Sätze.
	 * @param ReiseRepository $reisen Lesezugriff auf Reisen und Positionen.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Pfade $pfade,
		private readonly Saetze $saetze,
		private readonly ReiseRepository $reisen,
	) {}

	/**
	 * Erstellt ein Backup. Nur bei Erfolg darf anschließend gelöscht werden.
	 *
	 * @return bool
	 */
	public function erstellen(): bool {
		$wpdb = $this->db->wpdb;

		$basis = $this->pfade->backup_verzeichnis();
		if ( ! wp_mkdir_p( $basis ) ) {
			return false;
		}
		$this->pfade->verzeichnis_schuetzen( $basis );

		$ziel = $basis . gmdate( self::ZEITFORMAT ) . '/';
		if ( ! wp_mkdir_p( $ziel ) ) {
			return false;
		}

		// 1. Datenbank als JSON sichern.
		$daten = array(
			'plugin_version' => defined( 'HBAES_REISEKOSTEN_VERSION' ) ? HBAES_REISEKOSTEN_VERSION : '',
			'schema_version' => (string) get_option( Schema::OPTION_SCHEMA, '' ),
			'erstellt_am'    => gmdate( 'c' ),
			'saetze'         => get_option( Saetze::OPTION, array() ),
			'spesenarten'    => get_option( Spesenarten::OPTION, array() ),
			'tabellen'       => array(),
			'benutzer'       => array(),
		);

		foreach ( $this->db->alle_tabellen() as $kurzname ) {
			$tabelle = $this->db->tabelle( $kurzname );

			// Fehlende Tabelle (z. B. nie installiert) ist kein Fehler.
			if ( ! $this->tabelle_existiert( $tabelle ) ) {
				$daten['tabellen'][ $kurzname ] = array();
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$zeilen = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $tabelle ), ARRAY_A );
			if ( '' !== $wpdb->last_error ) {
				return false;
			}
			$daten['tabellen'][ $kurzname ] = $zeilen;
		}

		// Benutzerzuordnung ID => Login, damit beim Restore Abweichungen erkannt werden.
		foreach ( array_keys( $this->benutzer_referenzen( $daten['tabellen'] ) ) as $id ) {
			$benutzer                          = get_userdata( $id );
			$daten['benutzer'][ (string) $id ] = $benutzer ? $benutzer->user_login : null;
		}

		$json = wp_json_encode( $daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $json || false === file_put_contents( $ziel . self::DATEI_DATEN, $json ) ) {
			return false;
		}

		// 2. Belegordner verschieben (falls vorhanden).
		$belege = untrailingslashit( $this->pfade->belege_verzeichnis() );
		if ( is_dir( $belege ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! rename( $belege, $ziel . 'belege' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Pfad zum neuesten, noch nicht wiederhergestellten Backup oder null.
	 *
	 * @return string|null
	 */
	public function neuestes_backup(): ?string {
		foreach ( $this->backups() as $pfad => $info ) {
			if ( ! $info['wiederhergestellt'] && is_file( $pfad . self::DATEI_DATEN ) ) {
				return $pfad;
			}
		}

		return null;
	}

	/**
	 * Stellt das neueste Backup wieder her – nur wenn die Installation noch leer ist.
	 *
	 * @return bool True, wenn ein Backup eingespielt wurde.
	 */
	public function wiederherstellen(): bool {
		$wpdb = $this->db->wpdb;

		$backup = $this->neuestes_backup();
		if ( null === $backup || ! $this->installation_ist_leer() ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$daten = json_decode( (string) file_get_contents( $backup . self::DATEI_DATEN ), true );
		if ( ! is_array( $daten ) || ! isset( $daten['tabellen'] ) || ! is_array( $daten['tabellen'] ) ) {
			$this->log->fehler( 'wiederherstellung', 'Backup ist unlesbar und wurde nicht eingespielt.', array( 'backup' => basename( $backup ) ) );
			return false;
		}

		// 1. Tabellen in einer Transaktion einspielen (inkl. früherer Log-Einträge).
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $this->db->alle_tabellen() as $kurzname ) {
			$zeilen = $daten['tabellen'][ $kurzname ] ?? array();
			if ( empty( $zeilen ) || ! is_array( $zeilen ) ) {
				continue;
			}

			$tabelle = $this->db->tabelle( $kurzname );
			// Nur Spalten übernehmen, die es im aktuellen Schema gibt.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$spalten = array_flip( $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $tabelle ) ) );

			foreach ( $zeilen as $zeile ) {
				$zeile = array_intersect_key( (array) $zeile, $spalten );

				// Log-Einträge neu nummerieren: Die neue Installation hat evtl. schon eigene Einträge.
				if ( Datenbank::TABELLE_LOG === $kurzname ) {
					unset( $zeile['id'] );
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( empty( $zeile ) || false === $wpdb->insert( $tabelle, $zeile ) ) {
					$fehler = $wpdb->last_error;
					$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$this->log->fehler(
						'wiederherstellung',
						'Wiederherstellung abgebrochen, keine Daten übernommen.',
						array(
							'backup'  => basename( $backup ),
							'tabelle' => $kurzname,
							'fehler'  => $fehler,
						)
					);
					return false;
				}
			}
		}

		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Backups vor Schema 7 haben keine gespeicherte Dauer.
		$this->reisen->dauer_nachtragen();

		// 2. Sätze übernehmen.
		if ( ! empty( $daten['saetze'] ) && is_array( $daten['saetze'] ) ) {
			update_option(
				Saetze::OPTION,
				array_merge( $this->saetze->standard(), $daten['saetze'] ),
				false
			);
		}

		// Vordefinierte Spesenarten (Backups vor 1.5.0 haben keine).
		if ( ! empty( $daten['spesenarten'] ) && is_array( $daten['spesenarten'] ) ) {
			update_option( Spesenarten::OPTION, array_values( $daten['spesenarten'] ), false );
		}

		// 3. Belegordner zurückverschieben (leeren Neuordner vorher entfernen).
		if ( is_dir( $backup . 'belege' ) ) {
			$belege = untrailingslashit( $this->pfade->belege_verzeichnis() );
			if ( is_dir( $belege ) ) {
				$this->verzeichnis_loeschen( $belege );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! rename( $backup . 'belege', $belege ) ) {
				$this->log->fehler( 'wiederherstellung', 'Belegordner konnte nicht zurückverschoben werden.', array( 'backup' => basename( $backup ) ) );
			}
		}

		// 4. Benutzer-IDs gegen Benutzernamen prüfen.
		$warnungen = $this->benutzer_pruefen( $daten );

		// 5. Backup als wiederhergestellt markieren (bleibt bis zum Aufräumen erhalten).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		rename( untrailingslashit( $backup ), untrailingslashit( $backup ) . self::SUFFIX_WIEDERHERGESTELLT );

		$anzahl = array();
		foreach ( Datenbank::TABELLEN as $kurzname ) {
			$anzahl[ $kurzname ] = count( $daten['tabellen'][ $kurzname ] ?? array() );
		}
		$this->log->info(
			'wiederherstellung',
			sprintf( 'Backup %s wiederhergestellt (%d Warnungen).', basename( $backup ), $warnungen ),
			array(
				'datensaetze'    => $anzahl,
				'schema_version' => $daten['schema_version'] ?? '',
			)
		);

		if ( $warnungen > 0 ) {
			update_option( self::OPTION_WARNUNGEN, $warnungen, false );
		}

		return true;
	}

	/**
	 * Vergleicht die Benutzer-IDs im Backup mit den aktuellen Benutzernamen und protokolliert Abweichungen.
	 *
	 * @param array<string, mixed> $daten Dekodierte daten.json.
	 * @return int Anzahl der Warnungen.
	 */
	private function benutzer_pruefen( array $daten ): int {
		$referenzen = $this->benutzer_referenzen( $daten['tabellen'] );
		if ( empty( $referenzen ) ) {
			return 0;
		}

		// Backups vor Einführung der Zuordnung haben keinen Schlüssel „benutzer“.
		if ( ! isset( $daten['benutzer'] ) || ! is_array( $daten['benutzer'] ) ) {
			$this->log->warnung(
				'wiederherstellung',
				'Das Backup enthält keine Benutzerzuordnung, die Benutzer-IDs konnten nicht geprüft werden.',
				array( 'benutzer_ids' => array_keys( $referenzen ) )
			);
			return 1;
		}

		$warnungen = 0;

		foreach ( $referenzen as $id => $anzahl ) {
			$betrifft      = 1 === $anzahl ? '1 Datensatz' : $anzahl . ' Datensätze';
			$login_backup  = $daten['benutzer'][ $id ] ?? null;
			$benutzer      = get_userdata( $id );
			$login_aktuell = $benutzer ? $benutzer->user_login : null;
			$kontext       = array(
				'benutzer_id'   => $id,
				'login_backup'  => $login_backup,
				'login_aktuell' => $login_aktuell,
				'datensaetze'   => $anzahl,
			);

			if ( null === $login_backup ) {
				$this->log->warnung(
					'wiederherstellung',
					sprintf( 'Zur Benutzer-ID %d ist im Backup kein Benutzername hinterlegt (%s), Zuordnung ungeprüft.', $id, $betrifft ),
					$kontext
				);
				++$warnungen;
				continue;
			}

			if ( $login_aktuell === $login_backup ) {
				continue;
			}

			// Gibt es den Benutzernamen noch unter einer anderen ID?
			$gleicher_name = get_user_by( 'login', $login_backup );
			$hinweis       = '';
			if ( $gleicher_name ) {
				$kontext['id_fuer_login_backup'] = $gleicher_name->ID;
				$hinweis                         = sprintf( ' Der Benutzername „%s“ gehört jetzt zur ID %d.', $login_backup, $gleicher_name->ID );
			}

			$nachricht = null === $login_aktuell
				? sprintf( 'Benutzer-ID %d („%s“) existiert nicht mehr, betrifft %s.', $id, $login_backup, $betrifft )
				: sprintf( 'Benutzer-ID %d gehört jetzt „%s“ statt „%s“, betrifft %s.', $id, $login_aktuell, $login_backup, $betrifft );

			$this->log->warnung( 'wiederherstellung', $nachricht . $hinweis, $kontext );
			++$warnungen;
		}

		return $warnungen;
	}

	/**
	 * Zählt, wie oft jede Benutzer-ID in den Fachtabellen vorkommt.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $tabellen Tabelleninhalte.
	 * @return array<int, int> Benutzer-ID => Anzahl Datensätze.
	 */
	private function benutzer_referenzen( array $tabellen ): array {
		$referenzen = array();

		foreach ( Datenbank::BENUTZER_SPALTEN as $kurzname => $spalten ) {
			foreach ( $tabellen[ $kurzname ] ?? array() as $zeile ) {
				foreach ( $spalten as $spalte ) {
					$id = (int) ( $zeile[ $spalte ] ?? 0 );
					if ( $id > 0 ) {
						$referenzen[ $id ] = ( $referenzen[ $id ] ?? 0 ) + 1;
					}
				}
			}
		}

		ksort( $referenzen );
		return $referenzen;
	}

	/**
	 * Sind alle Fachtabellen leer und enthält der Belegordner keine Belege? (Log zählt nicht.)
	 *
	 * @return bool
	 */
	private function installation_ist_leer(): bool {
		$wpdb = $this->db->wpdb;

		foreach ( Datenbank::TABELLEN as $kurzname ) {
			$tabelle = $this->db->tabelle( $kurzname );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $tabelle ) ) > 0 ) {
				return false;
			}
		}

		$belege = $this->pfade->belege_verzeichnis();
		if ( ! is_dir( $belege ) ) {
			return true;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $belege, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $datei ) {
			if ( ! in_array( $datei->getFilename(), array( '.htaccess', 'index.php' ), true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Löscht Backups, die älter als AUFBEWAHRUNG sind. Das neueste bleibt immer erhalten.
	 *
	 * @param int|null $jetzt Zeitpunkt für den Vergleich (für Tests), Standard: time().
	 * @return int Anzahl gelöschter Backups.
	 */
	public function aufraeumen( ?int $jetzt = null ): int {
		$jetzt     = $jetzt ?? time();
		$backups   = $this->backups();
		$geloescht = 0;

		// Das erste Element ist das neueste – überspringen.
		foreach ( array_slice( $backups, 1, null, true ) as $pfad => $info ) {
			if ( $jetzt - $info['zeit'] <= self::AUFBEWAHRUNG ) {
				continue;
			}

			$this->verzeichnis_loeschen( untrailingslashit( $pfad ) );

			if ( is_dir( $pfad ) ) {
				$this->log->fehler( 'backup', sprintf( 'Altes Backup %s konnte nicht gelöscht werden.', basename( $pfad ) ) );
				continue;
			}

			$this->log->info(
				'backup',
				sprintf( 'Altes Backup %s gelöscht (älter als %d Tage).', basename( $pfad ), (int) ( self::AUFBEWAHRUNG / DAY_IN_SECONDS ) )
			);
			++$geloescht;
		}

		return $geloescht;
	}

	/**
	 * Alle gültigen Backup-Ordner, neueste zuerst.
	 *
	 * @return array<string, array{zeit: int, wiederhergestellt: bool}> Pfad (mit Slash) => Infos.
	 */
	private function backups(): array {
		$backups = array();

		$ordner = glob( $this->pfade->backup_verzeichnis() . '*', GLOB_ONLYDIR );
		foreach ( false !== $ordner ? $ordner : array() as $pfad ) {
			if ( ! preg_match( self::MUSTER_ORDNER, basename( $pfad ), $treffer ) ) {
				continue;
			}

			$zeit = DateTimeImmutable::createFromFormat( '!' . self::ZEITFORMAT, $treffer[1], new DateTimeZone( 'UTC' ) );

			$backups[ trailingslashit( $pfad ) ] = array(
				'zeit'              => $zeit ? $zeit->getTimestamp() : (int) filemtime( $pfad ),
				'wiederhergestellt' => ! empty( $treffer[2] ),
			);
		}

		uasort( $backups, static fn( array $a, array $b ): int => $b['zeit'] <=> $a['zeit'] );

		return $backups;
	}

	/**
	 * Prüft, ob eine Tabelle existiert.
	 *
	 * @param string $tabelle Vollständiger Tabellenname.
	 * @return bool
	 */
	private function tabelle_existiert( string $tabelle ): bool {
		$wpdb = $this->db->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $tabelle === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tabelle ) ) );
	}

	/**
	 * Löscht ein Verzeichnis rekursiv über WP_Filesystem.
	 *
	 * @param string $pfad Verzeichnis.
	 */
	private function verzeichnis_loeschen( string $pfad ): void {
		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			$wp_filesystem->rmdir( $pfad, true );
		}
	}
}
