<?php
/**
 * Backups je Mandant: vor dem Uninstall und auf Wunsch, Wiederherstellung bei der Aktivierung oder einzeln je Mandant.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Installation;

use DateTimeImmutable;
use DateTimeZone;
use Hbaes\Reisekosten\Infrastruktur\Datenbank;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Mandanten\Zuordnungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backups je Mandant: vor dem Uninstall und auf Wunsch, Wiederherstellung bei der Aktivierung oder einzeln je Mandant.
 *
 * Aufbau: <Backup-Ordner>/m<Mandant>/<JJJJMMTT-HHMMSS>-<24 Zufallszeichen>/
 *   daten.json – Mandant, Sätze, Spesenarten, Reisen samt Positionen und Belegen, Protokoll des Mandanten,
 *                Benutzerzuordnung (ID => Login) und Rollen der Benutzer im Mandanten
 *   belege/    – die Belegdateien des Mandanten (Pfade wie in hbaes_rk_belege.dateipfad)
 *
 * Backups aus der Zeit vor 2.0.0 liegen direkt unter <Backup-Ordner>/<Zeitstempel>/ und gehören zum Mandanten „Standard“.
 *
 * Wiederherstellen geht nur in einen Mandanten ohne Reisen. IDs bleiben erhalten, wenn sie frei sind; sonst bekommen
 * Reisen, Positionen und Belege neue IDs (die Zuordnungen untereinander werden mitgeführt, im Protokoll steht eine Warnung).
 */
final class Backup {

	/** Dateiname der Datenbanksicherung. */
	public const DATEI_DATEN = 'daten.json';

	/** Suffix für bereits wiederhergestellte Backups. */
	public const SUFFIX_WIEDERHERGESTELLT = '-wiederhergestellt';

	/** Format des Zeitstempels im Ordnernamen (UTC). */
	private const ZEITFORMAT = 'Ymd-His';

	/** Länge des zufälligen Namensteils (Ordnername nicht erratbar, zusätzlich zu .htaccess/index.php). */
	private const ZUFALL_LAENGE = 24;

	/**
	 * Gültige Backup-Ordnernamen: Zeitstempel, zufälliger Teil (ab 3.0.2, ältere Backups haben keinen) und ggf. das
	 * Suffix für wiederhergestellte Backups. Andere Ordner werden nie angefasst.
	 */
	private const MUSTER_ORDNER = '/^(\d{8}-\d{6})(?:-[a-z0-9]{24})?(' . self::SUFFIX_WIEDERHERGESTELLT . ')?$/';

	/** Ordner eines Mandanten im Backup-Ordner. */
	private const MUSTER_MANDANT = '/^m(\d+)$/';

	/** Backups, die älter sind, werden gelöscht (außer dem neuesten je Mandant). */
	public const AUFBEWAHRUNG = 30 * DAY_IN_SECONDS;

	/** Option: Anzahl Warnungen der letzten Wiederherstellung (für den Admin-Hinweis). */
	public const OPTION_WARNUNGEN = 'hbaes_reisekosten_restore_warnungen';

	/** Positionstabellen (hängen über reise_id an der Reise, Belege über beleg_id). */
	private const POSITIONEN = array( 'fahrtkosten', 'verpflegung', 'uebernachtungen', 'spesen' );

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Datenbank         $db        Datenbankzugriff.
	 * @param Log               $log       Protokoll.
	 * @param Pfade             $pfade     Beleg- und Backup-Ordner.
	 * @param Saetze            $saetze    Pauschalen und km-Sätze.
	 * @param ReiseRepository   $reisen    Lesezugriff auf Reisen (Dauer nachtragen).
	 * @param MandantRepository $mandanten Mandanten.
	 * @param Rollen            $rollen    Rollen der Mandanten.
	 */
	public function __construct(
		private readonly Datenbank $db,
		private readonly Log $log,
		private readonly Pfade $pfade,
		private readonly Saetze $saetze,
		private readonly ReiseRepository $reisen,
		private readonly MandantRepository $mandanten,
		private readonly Rollen $rollen,
	) {}

	/**
	 * Backup aller Mandanten vor dem Uninstall. Die Belegdateien werden erst kopiert und nur dann aus dem Belegordner
	 * entfernt, wenn alle Mandanten erfolgreich gesichert sind. Nur bei Erfolg darf anschließend gelöscht werden.
	 *
	 * @return bool
	 */
	public function erstellen(): bool {
		$kopiert = array();

		foreach ( $this->mandanten->ids() as $mandant ) {
			$ergebnis = $this->mandant_sichern( $mandant );
			if ( is_wp_error( $ergebnis ) ) {
				return false;
			}
			$kopiert = array_merge( $kopiert, $ergebnis['dateien'] );
		}

		foreach ( $kopiert as $datei ) {
			wp_delete_file( $datei );
		}

		return true;
	}

	/**
	 * Sichert einen Mandanten nach <Backup-Ordner>/m<id>/<Zeitstempel>/ (Belege werden kopiert).
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return array{pfad: string, dateien: string[]}|WP_Error Backup-Ordner und kopierte Quelldateien.
	 */
	public function mandant_sichern( int $mandant ) {
		$daten = $this->mandant_daten( $mandant );
		if ( is_wp_error( $daten ) ) {
			return $daten;
		}

		$basis = $this->pfade->backup_verzeichnis();
		if ( ! wp_mkdir_p( $basis ) ) {
			return new WP_Error( 'rk_backup', __( 'Der Backup-Ordner konnte nicht angelegt werden.', 'hbaes-reisekostenabrechnung' ) );
		}
		$this->pfade->verzeichnis_schuetzen( $basis );

		// Zeitstempel plus zufälliger Teil, damit der Ordner (und damit daten.json) nicht erratbar ist.
		// Zwei Backups desselben Mandanten in derselben Sekunde: eine Sekunde weiterzählen (Sortierung bleibt eindeutig).
		$zeit = time();
		do {
			$ziel = $basis . Pfade::mandanten_ordner( $mandant ) . gmdate( self::ZEITFORMAT, $zeit ) . '-'
				. strtolower( wp_generate_password( self::ZUFALL_LAENGE, false, false ) ) . '/';
			++$zeit;
		} while ( file_exists( $ziel ) );

		if ( ! wp_mkdir_p( $ziel ) ) {
			return new WP_Error( 'rk_backup', __( 'Der Backup-Ordner konnte nicht angelegt werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		// Belegdateien kopieren (Pfade relativ zum Belegordner bleiben gleich).
		$quelle  = $this->pfade->belege_verzeichnis();
		$dateien = array();
		foreach ( $daten['tabellen']['belege'] as $beleg ) {
			$relativ = (string) $beleg['dateipfad'];
			if ( '' === $relativ || str_contains( $relativ, '..' ) || ! is_file( $quelle . $relativ ) ) {
				continue;
			}
			$nach = $ziel . 'belege/' . $relativ;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Geschützter Ordner außerhalb der Mediathek.
			if ( ! wp_mkdir_p( dirname( $nach ) ) || ! copy( $quelle . $relativ, $nach ) ) {
				$this->log->fehler( 'backup', sprintf( 'Backup von Mandant #%d abgebrochen: Beleg %s konnte nicht kopiert werden.', $mandant, $relativ ), array( 'mandant_id' => $mandant ) );
				return new WP_Error( 'rk_backup', __( 'Eine Belegdatei konnte nicht gesichert werden.', 'hbaes-reisekostenabrechnung' ) );
			}
			$dateien[] = $quelle . $relativ;
		}

		$json = wp_json_encode( $daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $json || false === file_put_contents( $ziel . self::DATEI_DATEN, $json ) ) {
			return new WP_Error( 'rk_backup', __( 'Die Sicherungsdatei konnte nicht geschrieben werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$this->log->info(
			'backup',
			sprintf( 'Backup von Mandant „%s“ erstellt: %s (%d Reisen, %d Belege).', $daten['mandant']['name'], basename( $ziel ), count( $daten['tabellen']['reisen'] ), count( $dateien ) ),
			array( 'mandant_id' => $mandant )
		);

		return array(
			'pfad'    => $ziel,
			'dateien' => $dateien,
		);
	}

	/**
	 * Inhalt der daten.json eines Mandanten.
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private function mandant_daten( int $mandant ) {
		$wpdb = $this->db->wpdb;

		$zeile = $this->mandanten->holen( $mandant, true );
		$daten = array(
			'format'         => 2,
			'plugin_version' => defined( 'HBAES_REISEKOSTEN_VERSION' ) ? HBAES_REISEKOSTEN_VERSION : '',
			'schema_version' => (string) get_option( Schema::OPTION_SCHEMA, '' ),
			'erstellt_am'    => gmdate( 'c' ),
			'mandant'        => array(
				'id'   => $mandant,
				'name' => $zeile ? (string) $zeile->name : 'Standard',
			),
			'saetze'         => get_option( Saetze::option( $mandant ), array() ),
			'spesenarten'    => get_option( Spesenarten::option( $mandant ), array() ),
			'zuordnung'      => get_option( Zuordnungen::option( $mandant ), array() ),
			'tabellen'       => array(),
			'log_global'     => array(),
			'benutzer'       => array(),
			'rollen'         => array(),
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Platzhalterlisten werden fest gebaut.
		$daten['tabellen']['reisen'] = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE mandant_id = %d ORDER BY id', $this->db->tabelle( 'reisen' ), $mandant ), ARRAY_A );
		$ids                         = array_map( 'intval', wp_list_pluck( $daten['tabellen']['reisen'], 'id' ) );

		foreach ( array_merge( self::POSITIONEN, array( 'belege' ) ) as $kurzname ) {
			$daten['tabellen'][ $kurzname ] = array();
			if ( empty( $ids ) ) {
				continue;
			}
			$liste                          = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			$daten['tabellen'][ $kurzname ] = (array) $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM %i WHERE reise_id IN ( $liste ) ORDER BY id", array_merge( array( $this->db->tabelle( $kurzname ) ), $ids ) ),
				ARRAY_A
			);
		}

		$log                                         = $this->db->tabelle( Datenbank::TABELLE_LOG );
		$daten['tabellen'][ Datenbank::TABELLE_LOG ] = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE mandant_id = %d ORDER BY id', $log, $mandant ), ARRAY_A );
		// Übergreifende Einträge (Plugin, Rollen …) gehören zum Backup des Standard-Mandanten.
		if ( MandantRepository::STANDARD === $mandant ) {
			$daten['log_global'] = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE mandant_id = 0 ORDER BY id', $log ), ARRAY_A );
		}
		// phpcs:enable

		if ( '' !== $wpdb->last_error ) {
			return new WP_Error( 'rk_backup', $wpdb->last_error );
		}

		// Benutzerzuordnung ID => Login, damit beim Restore Abweichungen erkannt werden.
		foreach ( array_keys( $this->benutzer_referenzen( $daten['tabellen'] ) ) as $id ) {
			$benutzer                          = get_userdata( $id );
			$daten['benutzer'][ (string) $id ] = $benutzer ? $benutzer->user_login : null;
		}

		// Rollen der Benutzer in diesem Mandanten (Login => Rollenarten), damit sie wiederhergestellt werden können.
		$slugs = array();
		foreach ( Rollen::ARTEN as $art ) {
			$slugs[ Rollen::rolle( $art, $mandant ) ] = $art;
		}
		foreach ( get_users( array( 'role__in' => array_keys( $slugs ) ) ) as $benutzer ) {
			$daten['rollen'][ $benutzer->user_login ] = array_values( array_intersect_key( $slugs, array_flip( $benutzer->roles ) ) );
		}

		return $daten;
	}

	/**
	 * Stellt bei der Aktivierung je Mandant das neueste, noch nicht wiederhergestellte Backup her – aber nur für
	 * Mandanten ohne Reisen.
	 *
	 * @return bool True, wenn mindestens ein Backup eingespielt wurde.
	 */
	public function wiederherstellen(): bool {
		$eingespielt = false;

		foreach ( $this->backup_gruppen() as $mandant => $backups ) {
			foreach ( $backups as $pfad => $info ) {
				if ( $info['wiederhergestellt'] || ! is_file( $pfad . self::DATEI_DATEN ) ) {
					continue;
				}
				if ( $this->mandanten->anzahl_reisen( $mandant ) === 0 ) {
					$eingespielt = ! is_wp_error( $this->mandant_wiederherstellen( $pfad ) ) || $eingespielt;
				}
				break;
			}
		}

		return $eingespielt;
	}

	/**
	 * Pfad zum neuesten, noch nicht wiederhergestellten Backup (beliebiger Mandant) oder null.
	 *
	 * @return string|null
	 */
	public function neuestes_backup(): ?string {
		$neuestes = null;
		$zeit     = 0;

		foreach ( $this->backup_gruppen() as $backups ) {
			foreach ( $backups as $pfad => $info ) {
				if ( ! $info['wiederhergestellt'] && is_file( $pfad . self::DATEI_DATEN ) && $info['zeit'] > $zeit ) {
					$neuestes = $pfad;
					$zeit     = $info['zeit'];
				}
			}
		}

		return $neuestes;
	}

	/**
	 * Spielt ein Backup in seinen Mandanten ein. Gibt es den Mandanten nicht (mehr), wird er angelegt, möglichst mit der
	 * ID aus dem Backup. Hat der Mandant schon Reisen, wird abgebrochen.
	 *
	 * @param string $backup Backup-Ordner (aus backup_gruppen()).
	 * @return int|WP_Error ID des Mandanten.
	 */
	public function mandant_wiederherstellen( string $backup ) {
		$wpdb   = $this->db->wpdb;
		$backup = trailingslashit( $backup );

		if ( ! $this->ist_backup( $backup ) ) {
			return new WP_Error( 'rk_backup', __( 'Dieses Backup gibt es nicht.', 'hbaes-reisekostenabrechnung' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$daten = json_decode( (string) file_get_contents( $backup . self::DATEI_DATEN ), true );
		if ( ! is_array( $daten ) || ! isset( $daten['tabellen'] ) || ! is_array( $daten['tabellen'] ) ) {
			$this->log->fehler( 'wiederherstellung', 'Backup ist unlesbar und wurde nicht eingespielt.', array( 'backup' => basename( $backup ) ) );
			return new WP_Error( 'rk_backup', __( 'Das Backup ist unlesbar.', 'hbaes-reisekostenabrechnung' ) );
		}

		$quelle  = (int) ( $daten['mandant']['id'] ?? MandantRepository::STANDARD );
		$name    = (string) ( $daten['mandant']['name'] ?? 'Standard' );
		$mandant = $this->ziel_mandant( $quelle, $name );
		if ( is_wp_error( $mandant ) ) {
			return $mandant;
		}

		$karten  = array(
			'reisen' => array(),
			'belege' => array(),
		);
		$neu_ids = 0;
		$dateien = array();

		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$ok = true;

		// 1. Reisen.
		foreach ( (array) ( $daten['tabellen']['reisen'] ?? array() ) as $zeile ) {
			$zeile               = (array) $zeile;
			$zeile['mandant_id'] = $mandant;
			$alt                 = (int) ( $zeile['id'] ?? 0 );
			$neu                 = $this->einfuegen( 'reisen', $zeile, $neu_ids );
			if ( 0 === $neu ) {
				$ok = false;
				break;
			}
			$karten['reisen'][ $alt ] = $neu;
		}

		// 2. Belege (Datei zurück in den Belegordner des Mandanten).
		foreach ( $ok ? (array) ( $daten['tabellen']['belege'] ?? array() ) : array() as $zeile ) {
			$zeile = (array) $zeile;
			$alt   = (int) ( $zeile['id'] ?? 0 );
			if ( ! isset( $karten['reisen'][ (int) $zeile['reise_id'] ] ) ) {
				continue;
			}
			$zeile['reise_id'] = $karten['reisen'][ (int) $zeile['reise_id'] ];

			$datei = $this->beleg_zurueck( $backup, (string) $zeile['dateipfad'], $mandant );
			if ( null !== $datei ) {
				$zeile['dateipfad'] = $datei['relativ'];
				$dateien[]          = $datei['absolut'];
			}

			$neu = $this->einfuegen( 'belege', $zeile, $neu_ids );
			if ( 0 === $neu ) {
				$ok = false;
				break;
			}
			$karten['belege'][ $alt ] = $neu;
		}

		// 3. Positionen.
		foreach ( $ok ? self::POSITIONEN : array() as $kurzname ) {
			foreach ( (array) ( $daten['tabellen'][ $kurzname ] ?? array() ) as $zeile ) {
				$zeile = (array) $zeile;
				if ( ! isset( $karten['reisen'][ (int) $zeile['reise_id'] ] ) ) {
					continue;
				}
				$zeile['reise_id'] = $karten['reisen'][ (int) $zeile['reise_id'] ];
				if ( array_key_exists( 'beleg_id', $zeile ) && null !== $zeile['beleg_id'] ) {
					$zeile['beleg_id'] = $karten['belege'][ (int) $zeile['beleg_id'] ] ?? null;
				}
				if ( 0 === $this->einfuegen( $kurzname, $zeile, $neu_ids ) ) {
					$ok = false;
					break 2;
				}
			}
		}

		// 4. Protokoll (neu nummeriert: die Installation hat evtl. schon eigene Einträge).
		$log_zeilen = array();
		foreach ( (array) ( $daten['tabellen'][ Datenbank::TABELLE_LOG ] ?? array() ) as $zeile ) {
			$log_zeilen[] = array( 'mandant_id' => $mandant ) + (array) $zeile;
		}
		foreach ( (array) ( $daten['log_global'] ?? array() ) as $zeile ) {
			$log_zeilen[] = array( 'mandant_id' => 0 ) + (array) $zeile;
		}
		foreach ( $ok ? $log_zeilen : array() as $zeile ) {
			$mandant_log = $zeile['mandant_id'];
			unset( $zeile['id'] );
			$zeile['mandant_id'] = $mandant_log;
			if ( 0 === $this->einfuegen( Datenbank::TABELLE_LOG, $zeile, $neu_ids, false ) ) {
				$ok = false;
				break;
			}
		}

		if ( ! $ok ) {
			$fehler = $wpdb->last_error;
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $dateien as $datei ) {
				wp_delete_file( $datei );
			}
			$this->log->fehler(
				'wiederherstellung',
				'Wiederherstellung abgebrochen, keine Daten übernommen.',
				array(
					'backup'     => basename( $backup ),
					'fehler'     => $fehler,
					'mandant_id' => $mandant,
				)
			);
			return new WP_Error( 'rk_datenbank', __( 'Die Wiederherstellung ist fehlgeschlagen, es wurden keine Daten übernommen.', 'hbaes-reisekostenabrechnung' ) );
		}

		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Backups vor Schema 7 haben keine gespeicherte Dauer.
		$this->reisen->dauer_nachtragen();

		// Sätze und Spesenarten des Mandanten.
		if ( ! empty( $daten['saetze'] ) && is_array( $daten['saetze'] ) ) {
			update_option( Saetze::option( $mandant ), array_merge( $this->saetze->standard(), $daten['saetze'] ), false );
		}
		if ( ! empty( $daten['spesenarten'] ) && is_array( $daten['spesenarten'] ) ) {
			update_option( Spesenarten::option( $mandant ), array_values( $daten['spesenarten'] ), false );
		}
		// Herkunft und Rollen-Mapping (ab 2.5.0). Den Abgleich übernimmt der nächste Cron bzw. Azure-Sync.
		if ( ! empty( $daten['zuordnung'] ) && is_array( $daten['zuordnung'] ) ) {
			update_option( Zuordnungen::option( $mandant ), $daten['zuordnung'], false );
		}

		// Rollen des Mandanten anlegen und den Benutzern (nach Login) wieder zuordnen.
		$this->rollen->mandant_einrichten( $mandant, $this->mandanten->name( $mandant ) );
		foreach ( (array) ( $daten['rollen'] ?? array() ) as $login => $arten ) {
			$benutzer = get_user_by( 'login', (string) $login );
			foreach ( $benutzer ? (array) $arten : array() as $art ) {
				if ( in_array( $art, Rollen::ARTEN, true ) ) {
					$benutzer->add_role( Rollen::rolle( (string) $art, $mandant ) );
				}
			}
		}

		$warnungen = $this->benutzer_pruefen( $daten, $mandant );
		if ( $neu_ids > 0 ) {
			$this->log->warnung(
				'wiederherstellung',
				sprintf( '%d Datensätze haben beim Wiederherstellen neue IDs bekommen, weil die alten schon vergeben waren.', $neu_ids ),
				array(
					'mandant_id' => $mandant,
					'reisen'     => array_filter( $karten['reisen'], static fn( $neu, $alt ) => $neu !== $alt, ARRAY_FILTER_USE_BOTH ),
				)
			);
			++$warnungen;
		}

		// Backup als wiederhergestellt markieren (bleibt bis zum Aufräumen erhalten).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		rename( untrailingslashit( $backup ), untrailingslashit( $backup ) . self::SUFFIX_WIEDERHERGESTELLT );

		$anzahl = array();
		foreach ( Datenbank::TABELLEN as $kurzname ) {
			$anzahl[ $kurzname ] = count( $daten['tabellen'][ $kurzname ] ?? array() );
		}
		$this->log->info(
			'wiederherstellung',
			sprintf( 'Backup %s in den Mandanten „%s“ wiederhergestellt (%d Warnungen).', basename( $backup ), $this->mandanten->name( $mandant ), $warnungen ),
			array(
				'datensaetze'    => $anzahl,
				'schema_version' => $daten['schema_version'] ?? '',
				'mandant_id'     => $mandant,
			)
		);

		if ( $warnungen > 0 ) {
			update_option( self::OPTION_WARNUNGEN, (int) get_option( self::OPTION_WARNUNGEN, 0 ) + $warnungen, false );
		}

		return $mandant;
	}

	/**
	 * Zielmandant einer Wiederherstellung: der Mandant aus dem Backup, wenn er leer ist; ein gelöschter wird wieder
	 * aktiviert, ein fehlender angelegt (mit der alten ID, wenn sie frei ist).
	 *
	 * @param int    $quelle Mandanten-ID im Backup.
	 * @param string $name   Name im Backup.
	 * @return int|WP_Error
	 */
	private function ziel_mandant( int $quelle, string $name ) {
		$wpdb = $this->db->wpdb;

		$vorhanden = $this->mandanten->holen( $quelle, true );

		if ( $vorhanden && null === $vorhanden->geloescht_am ) {
			if ( $this->mandanten->anzahl_reisen( $quelle ) > 0 ) {
				return new WP_Error( 'rk_backup', __( 'Der Mandant hat bereits Reisen. Ein Backup lässt sich nur in einen leeren Mandanten einspielen.', 'hbaes-reisekostenabrechnung' ) );
			}
			return $quelle;
		}

		// Name muss unter den aktiven Mandanten eindeutig bleiben.
		$basis = '' !== trim( $name ) ? $name : 'Mandant';
		$name  = $basis;
		for ( $i = 2; $this->mandanten->name_vergeben( $name ); $i++ ) {
			$name = sprintf( '%s (%d)', $basis, $i );
		}

		if ( $vorhanden ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$this->db->tabelle( Datenbank::TABELLE_MANDANTEN ),
				array(
					'name'         => $name,
					'geloescht_am' => null,
					'geaendert_am' => current_time( 'mysql' ),
				),
				array( 'id' => $quelle )
			);
			$this->mandanten->cache_leeren();
			if ( $this->mandanten->anzahl_reisen( $quelle ) > 0 ) {
				return new WP_Error( 'rk_backup', __( 'Der Mandant hat bereits Reisen. Ein Backup lässt sich nur in einen leeren Mandanten einspielen.', 'hbaes-reisekostenabrechnung' ) );
			}
			return $quelle;
		}

		$id = $this->mandanten->anlegen( $name, $quelle );
		if ( 0 === $id ) {
			$id = $this->mandanten->anlegen( $name );
		}

		return $id > 0 ? $id : new WP_Error( 'rk_datenbank', __( 'Der Mandant konnte nicht angelegt werden.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * Fügt eine Zeile ein (nur Spalten des aktuellen Schemas). Die ID bleibt, wenn sie frei ist.
	 *
	 * @param string               $kurzname   Tabelle.
	 * @param array<string, mixed> $zeile      Daten.
	 * @param int                  $neu_ids    Zähler neu vergebener IDs (wird erhöht).
	 * @param bool                 $id_behalten Vorhandene ID versuchen.
	 * @return int Neue ID oder 0 bei einem Fehler.
	 */
	private function einfuegen( string $kurzname, array $zeile, int &$neu_ids, bool $id_behalten = true ): int {
		$wpdb = $this->db->wpdb;

		static $spalten_cache = array();
		$tabelle              = $this->db->tabelle( $kurzname );
		if ( ! isset( $spalten_cache[ $tabelle ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$spalten_cache[ $tabelle ] = array_flip( $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $tabelle ) ) );
		}
		$zeile = array_intersect_key( $zeile, $spalten_cache[ $tabelle ] );

		$alt = (int) ( $zeile['id'] ?? 0 );
		if ( $id_behalten && $alt > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$belegt = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $tabelle, $alt ) );
			if ( $belegt > 0 ) {
				unset( $zeile['id'] );
				++$neu_ids;
			}
		} else {
			unset( $zeile['id'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( empty( $zeile ) || false === $wpdb->insert( $tabelle, $zeile ) ) {
			return 0;
		}

		return isset( $zeile['id'] ) ? (int) $zeile['id'] : (int) $wpdb->insert_id;
	}

	/**
	 * Kopiert eine Belegdatei aus dem Backup in den Ordner des Mandanten. Eine vorhandene Datei wird nie überschrieben
	 * (dann neuer Zufallsname).
	 *
	 * @param string $backup  Backup-Ordner.
	 * @param string $relativ Pfad im Backup (wie dateipfad).
	 * @param int    $mandant Zielmandant.
	 * @return array{relativ: string, absolut: string}|null Neuer Pfad oder null, wenn die Datei fehlt.
	 */
	private function beleg_zurueck( string $backup, string $relativ, int $mandant ): ?array {
		if ( '' === $relativ || str_contains( $relativ, '..' ) || ! is_file( $backup . 'belege/' . $relativ ) ) {
			return null;
		}

		$ohne_mandant = (string) preg_replace( '#^m\d+/#', '', $relativ );
		$neu          = Pfade::mandanten_ordner( $mandant ) . $ohne_mandant;
		$basis        = $this->pfade->belege_verzeichnis();

		if ( file_exists( $basis . $neu ) ) {
			$endung = pathinfo( $neu, PATHINFO_EXTENSION );
			$neu    = dirname( $neu ) . '/' . wp_generate_password( 32, false, false ) . ( '' !== $endung ? '.' . $endung : '' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Geschützter Ordner außerhalb der Mediathek.
		if ( ! wp_mkdir_p( dirname( $basis . $neu ) ) || ! copy( $backup . 'belege/' . $relativ, $basis . $neu ) ) {
			return null;
		}

		return array(
			'relativ' => $neu,
			'absolut' => $basis . $neu,
		);
	}

	/**
	 * Vergleicht die Benutzer-IDs im Backup mit den aktuellen Benutzernamen und protokolliert Abweichungen.
	 *
	 * @param array<string, mixed> $daten   Dekodierte daten.json.
	 * @param int                  $mandant Mandant (für das Protokoll).
	 * @return int Anzahl der Warnungen.
	 */
	private function benutzer_pruefen( array $daten, int $mandant ): int {
		$referenzen = $this->benutzer_referenzen( $daten['tabellen'] );
		if ( empty( $referenzen ) ) {
			return 0;
		}

		// Backups vor Einführung der Zuordnung haben keinen Schlüssel „benutzer“.
		if ( ! isset( $daten['benutzer'] ) || ! is_array( $daten['benutzer'] ) ) {
			$this->log->warnung(
				'wiederherstellung',
				'Das Backup enthält keine Benutzerzuordnung, die Benutzer-IDs konnten nicht geprüft werden.',
				array(
					'benutzer_ids' => array_keys( $referenzen ),
					'mandant_id'   => $mandant,
				)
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
				'mandant_id'    => $mandant,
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
	 * Löscht Backups, die älter als AUFBEWAHRUNG sind. Das neueste je Mandant bleibt immer erhalten.
	 *
	 * @param int|null $jetzt Zeitpunkt für den Vergleich (für Tests), Standard: time().
	 * @return int Anzahl gelöschter Backups.
	 */
	public function aufraeumen( ?int $jetzt = null ): int {
		$jetzt     = $jetzt ?? time();
		$geloescht = 0;

		foreach ( $this->backup_gruppen() as $backups ) {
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
		}

		return $geloescht;
	}

	/**
	 * Alle gültigen Backups je Mandant, neueste zuerst. Backups vor 2.0.0 (direkt im Backup-Ordner) zählen zum Standard.
	 *
	 * @return array<int, array<string, array{zeit: int, wiederhergestellt: bool}>> Mandant => Pfad (mit Slash) => Infos.
	 */
	public function backup_gruppen(): array {
		$basis   = $this->pfade->backup_verzeichnis();
		$gruppen = array();

		$alt = $this->backups_in( $basis );
		if ( ! empty( $alt ) ) {
			$gruppen[ MandantRepository::STANDARD ] = $alt;
		}

		$ordner = glob( $basis . 'm*', GLOB_ONLYDIR );
		foreach ( false !== $ordner ? $ordner : array() as $pfad ) {
			if ( ! preg_match( self::MUSTER_MANDANT, basename( $pfad ), $treffer ) ) {
				continue;
			}
			$mandant             = (int) $treffer[1];
			$gruppen[ $mandant ] = ( $gruppen[ $mandant ] ?? array() ) + $this->backups_in( trailingslashit( $pfad ) );
			uasort( $gruppen[ $mandant ], static fn( array $a, array $b ): int => $b['zeit'] <=> $a['zeit'] );
		}

		ksort( $gruppen );
		return $gruppen;
	}

	/**
	 * Gültige Backup-Ordner in einem Verzeichnis, neueste zuerst.
	 *
	 * @param string $verzeichnis Verzeichnis mit Slash.
	 * @return array<string, array{zeit: int, wiederhergestellt: bool}>
	 */
	private function backups_in( string $verzeichnis ): array {
		$backups = array();

		$ordner = glob( $verzeichnis . '*', GLOB_ONLYDIR );
		foreach ( false !== $ordner ? $ordner : array() as $pfad ) {
			if ( ! preg_match( self::MUSTER_ORDNER, basename( $pfad ), $treffer ) ) {
				continue;
			}

			$zeit = DateTimeImmutable::createFromFormat( '!' . self::ZEITFORMAT, $treffer[1], new DateTimeZone( 'UTC' ) );

			$backups[ trailingslashit( wp_normalize_path( $pfad ) ) ] = array(
				'zeit'              => $zeit ? $zeit->getTimestamp() : (int) filemtime( $pfad ),
				'wiederhergestellt' => ! empty( $treffer[2] ),
			);
		}

		uasort( $backups, static fn( array $a, array $b ): int => $b['zeit'] <=> $a['zeit'] );

		return $backups;
	}

	/**
	 * Ist der Pfad ein bekanntes, noch nicht wiederhergestelltes Backup? (Schutz vor beliebigen Pfaden aus Formularen)
	 *
	 * @param string $pfad Pfad mit Slash.
	 * @return bool
	 */
	private function ist_backup( string $pfad ): bool {
		$pfad = trailingslashit( wp_normalize_path( $pfad ) );

		foreach ( $this->backup_gruppen() as $backups ) {
			if ( isset( $backups[ $pfad ] ) && ! $backups[ $pfad ]['wiederhergestellt'] && is_file( $pfad . self::DATEI_DATEN ) ) {
				return true;
			}
		}

		return false;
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
