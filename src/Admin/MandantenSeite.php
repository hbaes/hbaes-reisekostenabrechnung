<?php
/**
 * Seite „Reisekosten → Mandanten“: Mandanten anlegen, umbenennen, löschen, aus Quellen übernehmen, Benutzer zuordnen,
 * Rollen-Mapping, Backups.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Infrastruktur\Pfade;
use Hbaes\Reisekosten\Installation\Backup;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Mandanten\MandantService;
use Hbaes\Reisekosten\Mandanten\Quellen\ListenQuelle;
use Hbaes\Reisekosten\Mandanten\Quellen\Quellen;
use Hbaes\Reisekosten\Mandanten\Zuordnungen;
use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seite „Reisekosten → Mandanten“ (nur mit „Mandanten verwalten“) und ihre admin-post-Handler.
 */
final class MandantenSeite {

	use SeitenHilfen;
	use Vorlagen;

	/**
	 * Slug der Seite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-mandanten';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param MandantRepository $mandanten Mandanten lesen.
	 * @param MandantService    $dienst    Mandanten ändern.
	 * @param Backup            $backup    Backups je Mandant.
	 * @param Zuordnungen       $zuordnung Herkunft und Rollen-Mapping.
	 * @param Quellen           $quellen   Quellen für Mandanten und Rollen-Mapping.
	 * @param Pfade             $pfade     Backup-Ordner.
	 */
	public function __construct(
		private readonly MandantRepository $mandanten,
		private readonly MandantService $dienst,
		private readonly Backup $backup,
		private readonly Zuordnungen $zuordnung,
		private readonly Quellen $quellen,
		private readonly Pfade $pfade,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_post_hbaes_rk_mandant_speichern', array( $this, 'speichern' ) );
		add_action( 'admin_post_hbaes_rk_mandant_loeschen', array( $this, 'loeschen' ) );
		add_action( 'admin_post_hbaes_rk_mandant_rollen', array( $this, 'rollen' ) );
		add_action( 'admin_post_hbaes_rk_mandant_backup', array( $this, 'backup' ) );
		add_action( 'admin_post_hbaes_rk_mandant_restore', array( $this, 'restore' ) );
		add_action( 'admin_post_hbaes_rk_mandanten_uebernehmen', array( $this, 'uebernehmen' ) );
		add_action( 'admin_post_hbaes_rk_mandant_zuordnung', array( $this, 'zuordnung' ) );
		add_action( 'admin_post_hbaes_rk_mandant_abgleichen', array( $this, 'abgleichen' ) );
	}

	/**
	 * URL der Seite (optional mit einem Mandanten in Bearbeitung).
	 *
	 * @param int $mandant Mandanten-ID oder 0.
	 * @return string
	 */
	public function url( int $mandant = 0 ): string {
		$args = array( 'page' => self::SEITEN_SLUG );
		if ( $mandant > 0 ) {
			$args['mandant'] = $mandant;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Gibt die Seite aus: Liste aller Mandanten, oder mit ?mandant=<id> die Bearbeitung eines Mandanten.
	 */
	public function seite_ausgeben(): void {
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$id = isset( $_GET['mandant'] ) ? absint( $_GET['mandant'] ) : 0;

		$mandanten = $this->mandanten->alle();
		$gruppen   = $this->backup->backup_gruppen();
		$reisen    = array();
		foreach ( array_keys( $mandanten ) as $mid ) {
			$reisen[ $mid ] = $this->mandanten->anzahl_reisen( (int) $mid );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		if ( isset( $_GET['uebernehmen'] ) ) {
			$this->uebernehmen_ausgeben( $mandanten );
			return;
		}

		if ( $id > 0 && isset( $mandanten[ $id ] ) ) {
			$mandant    = $mandanten[ $id ];
			$arten      = Rollen::art_namen();
			$mitglieder = $this->dienst->mitglieder( $id );
			$zuordnung  = $this->zuordnung->daten( $id );
			$herkunft   = '' === $zuordnung['quelle'] ? '' : $this->quellen->bezeichnung( $zuordnung['quelle'], $zuordnung['schluessel'] );
			$auswahl    = array();
			foreach ( $this->quellen->mit_mitgliedern() as $kennung => $quelle ) {
				$auswahl[ $quelle->name() ] = array();
				foreach ( $quelle->eintraege() as $schluessel => $name ) {
					$auswahl[ $quelle->name() ][ $kennung . '|' . $schluessel ] = $name;
				}
			}
			// Rollen vom Mapping (markiert) und je Benutzer und Rollenart die Gruppen, aus denen eine Regel sie vergibt.
			$vom_mapping = array();
			foreach ( array_keys( $mitglieder ) as $mitglied ) {
				foreach ( Rollen::ARTEN as $art ) {
					if ( in_array( Rollen::rolle( $art, $id ), $this->zuordnung->markiert( (int) $mitglied ), true ) ) {
						$vom_mapping[ (int) $mitglied ][] = $art;
					}
				}
			}
			$ueber = $this->zuordnung->herleitung( $id );
			// Gruppen für den Filter der Rollentabelle.
			$mapping_gruppen = array();
			foreach ( $ueber as $je_art ) {
				foreach ( $je_art as $namen ) {
					$mapping_gruppen = array_merge( $mapping_gruppen, $namen );
				}
			}
			$mapping_gruppen = array_values( array_unique( $mapping_gruppen ) );
			natcasesort( $mapping_gruppen );
			$benutzer   = get_users(
				array(
					'orderby' => 'display_name',
					'fields'  => array( 'ID', 'display_name', 'user_login' ),
				)
			);
			$backups    = $gruppen[ $id ] ?? array();
			$leer       = 0 === $reisen[ $id ];
			// Absoluter Ordner der Backups dieses Mandanten (Backups vor 2.0.0 des Standard-Mandanten direkt im Backup-Ordner).
			$backup_basis  = $this->pfade->backup_verzeichnis();
			$backup_ordner = $backup_basis . Pfade::mandanten_ordner( $id );

			$this->vorlage( 'mandanten-seite/bearbeiten', get_defined_vars() );
			return;
		}

		// Backups von Mandanten, die es nicht mehr gibt (zum Wiederherstellen).
		$verwaist = array_diff_key( $gruppen, $mandanten );
		$quellen  = $this->quellen->alle();
		$herkunft = array();
		foreach ( array_keys( $mandanten ) as $mid ) {
			$daten            = $this->zuordnung->daten( (int) $mid );
			$herkunft[ $mid ] = array(
				'quelle' => '' === $daten['quelle'] ? '' : $this->quellen->bezeichnung( $daten['quelle'], $daten['schluessel'] ),
				'regeln' => count( $daten['regeln'] ),
			);
		}

		$this->vorlage( 'mandanten-seite/liste', get_defined_vars() );
	}

	/**
	 * Handler: Mandant anlegen oder umbenennen.
	 */
	public function speichern(): void {
		$id = isset( $_POST['mandant_id'] ) ? absint( $_POST['mandant_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_mandant_speichern_' . $id );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$uid  = get_current_user_id();

		$ergebnis = 0 === $id ? $this->dienst->anlegen( $name, $uid ) : $this->dienst->umbenennen( $id, $name, $uid );
		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message(), array( 'name' => $name ) );
			$this->weiter( $this->url( $id ) );
		}

		if ( 0 === $id ) {
			/* translators: %s: Name des Mandanten. */
			$text = sprintf( __( 'Mandant „%s“ angelegt. Ordne jetzt die Benutzer den Rollen zu.', 'hbaes-reisekostenabrechnung' ), $name );
		} else {
			/* translators: %s: Name des Mandanten. */
			$text = sprintf( __( 'Mandant in „%s“ umbenannt.', 'hbaes-reisekostenabrechnung' ), $name );
		}
		$this->merken( 'success', $text );
		$this->weiter( $this->url( 0 === $id ? (int) $ergebnis : $id ) );
	}

	/**
	 * Handler: leeren Mandanten löschen.
	 */
	public function loeschen(): void {
		$id = isset( $_POST['mandant_id'] ) ? absint( $_POST['mandant_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_mandant_loeschen_' . $id );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$name     = $this->mandanten->name( $id );
		$ergebnis = $this->dienst->loeschen( $id, get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message() );
			$this->weiter( $this->url( $id ) );
		}

		/* translators: %s: Name des Mandanten. */
		$this->merken( 'success', sprintf( __( 'Mandant „%s“ gelöscht.', 'hbaes-reisekostenabrechnung' ), $name ) );
		$this->weiter( $this->url() );
	}

	/**
	 * Handler: Rollen der Benutzer im Mandanten speichern (Gruppenpflege).
	 */
	public function rollen(): void {
		$id = isset( $_POST['mandant_id'] ) ? absint( $_POST['mandant_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_mandant_rollen_' . $id );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$uid = get_current_user_id();

		// Erfasst werden nur die angezeigten Benutzer (Liste der IDs im Formular), fehlende Häkchen heißen „keine Rolle“.
		$benutzer = isset( $_POST['benutzer'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['benutzer'] ) ) : array();
		$auswahl  = isset( $_POST['rollen'] ) && is_array( $_POST['rollen'] ) ? wp_unslash( $_POST['rollen'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Werte werden unten über sanitize_key geprüft.

		$fehler = 0;
		foreach ( array_unique( array_filter( $benutzer ) ) as $benutzer_id ) {
			$arten    = array_map( 'sanitize_key', array_keys( (array) ( $auswahl[ $benutzer_id ] ?? array() ) ) );
			$ergebnis = $this->dienst->rollen_setzen( $id, $benutzer_id, $arten, $uid );
			if ( is_wp_error( $ergebnis ) ) {
				++$fehler;
			}
		}

		if ( $fehler > 0 ) {
			/* translators: %d: Anzahl Benutzer. */
			$this->merken( 'error', sprintf( __( 'Die Rollen von %d Benutzern konnten nicht gespeichert werden.', 'hbaes-reisekostenabrechnung' ), $fehler ) );
		} else {
			$this->merken( 'success', __( 'Rollen gespeichert.', 'hbaes-reisekostenabrechnung' ) );
		}
		$this->weiter( $this->url( $id ) );
	}

	/**
	 * Handler: Backup eines Mandanten erstellen.
	 */
	public function backup(): void {
		$id = isset( $_POST['mandant_id'] ) ? absint( $_POST['mandant_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_mandant_backup_' . $id );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$ergebnis = $this->dienst->backup_erstellen( $id, get_current_user_id() );
		$this->merken(
			is_wp_error( $ergebnis ) ? 'error' : 'success',
			/* translators: %s: Name des Backups. */
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : sprintf( __( 'Backup %s erstellt.', 'hbaes-reisekostenabrechnung' ), $ergebnis )
		);
		$this->weiter( $this->url( $id ) );
	}

	/**
	 * Handler: Backup wiederherstellen (nur in einen leeren Mandanten).
	 */
	public function restore(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		$quelle = isset( $_POST['quelle'] ) ? absint( $_POST['quelle'] ) : 0;
		$name   = isset( $_POST['backup'] ) ? sanitize_file_name( wp_unslash( $_POST['backup'] ) ) : '';
		// phpcs:enable
		check_admin_referer( 'hbaes_rk_mandant_restore_' . $quelle . '_' . $name );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$ergebnis = $this->dienst->backup_wiederherstellen( $quelle, $name, get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message() );
			$this->weiter( $this->url( $this->mandanten->existiert( $quelle ) ? $quelle : 0 ) );
		}

		/* translators: 1: Backup, 2: Name des Mandanten. */
		$this->merken( 'success', sprintf( __( 'Backup %1$s in den Mandanten „%2$s“ wiederhergestellt.', 'hbaes-reisekostenabrechnung' ), $name, $this->mandanten->name( (int) $ergebnis ) ) );
		$this->weiter( $this->url( (int) $ergebnis ) );
	}

	/**
	 * Ansicht „Mandanten übernehmen“: Einträge einer Quelle mit Vorschlag je Eintrag.
	 *
	 * GET `uebernehmen=1&quelle=<Kennung>[&vorauswahl=neu]`; die Textliste kommt per POST (Nonce
	 * `hbaes_rk_mandanten_liste`), weil sie für eine URL zu lang sein kann.
	 *
	 * @param array<int, object> $mandanten Alle Mandanten.
	 */
	private function uebernehmen_ausgeben( array $mandanten ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$kennung    = isset( $_GET['quelle'] ) ? sanitize_text_field( wp_unslash( $_GET['quelle'] ) ) : '';
		$vorauswahl = isset( $_GET['vorauswahl'] ) && 'neu' === $_GET['vorauswahl'] ? 'neu' : 'ignorieren';
		// phpcs:enable
		$text = '';
		if ( ListenQuelle::KENNUNG === $kennung && isset( $_POST['liste'] ) ) {
			check_admin_referer( 'hbaes_rk_mandanten_liste' );
			$text = sanitize_textarea_field( wp_unslash( $_POST['liste'] ) );
		}

		$quelle = $this->quellen->holen( $kennung, $text );
		$zeilen = array();
		foreach ( null === $quelle ? array() : $quelle->eintraege() as $schluessel => $name ) {
			$schluessel = (string) $schluessel;
			$verknuepft = ListenQuelle::KENNUNG === $kennung ? 0 : $this->zuordnung->mandant_aus( $kennung, $schluessel );
			$gleich     = 0;
			foreach ( $mandanten as $mid => $eintrag ) {
				if ( 0 === strcasecmp( (string) $eintrag->name, $name ) ) {
					$gleich = (int) $mid;
				}
			}
			$vorschlag = $verknuepft > 0 ? $verknuepft : ( $gleich > 0 ? $gleich : $vorauswahl );
			$zeilen[]  = array(
				'schluessel' => $schluessel,
				'name'       => $name,
				'verknuepft' => $verknuepft,
				'vorschlag'  => (string) $vorschlag,
				// Regel „Mitglieder → Nutzer“ vorschlagen, solange der Eintrag noch keinem Mandanten zugeordnet ist.
				'nutzer'     => 0 === $verknuepft,
			);
		}
		$quellen = $this->quellen->alle();

		$this->vorlage( 'mandanten-seite/uebernehmen', get_defined_vars() );
	}

	/**
	 * Handler: Mandanten aus einer Quelle übernehmen.
	 */
	public function uebernehmen(): void {
		check_admin_referer( 'hbaes_rk_mandanten_uebernehmen' );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$kennung = isset( $_POST['quelle'] ) ? sanitize_text_field( wp_unslash( $_POST['quelle'] ) ) : '';
		$text    = isset( $_POST['liste'] ) ? sanitize_textarea_field( wp_unslash( $_POST['liste'] ) ) : '';
		$zeilen  = isset( $_POST['eintrag'] ) && is_array( $_POST['eintrag'] ) ? wp_unslash( $_POST['eintrag'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Werte werden unten bereinigt.

		$auswahl = array();
		foreach ( $zeilen as $zeile ) {
			if ( ! is_array( $zeile ) || ! isset( $zeile['schluessel'] ) ) {
				continue;
			}
			$aktion = sanitize_key( (string) ( $zeile['aktion'] ?? 'ignorieren' ) );
			$auswahl[ sanitize_text_field( (string) $zeile['schluessel'] ) ] = array(
				'aktion' => in_array( $aktion, array( 'neu', 'ignorieren' ), true ) ? $aktion : (string) absint( $aktion ),
				'name'   => sanitize_text_field( (string) ( $zeile['name'] ?? '' ) ),
				'nutzer' => ! empty( $zeile['nutzer'] ),
			);
		}

		$ergebnis = $this->dienst->uebernehmen( $kennung, $auswahl, get_current_user_id(), $text );
		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message() );
			$this->weiter( $this->url() );
		}

		/* translators: 1: Anzahl neu angelegter Mandanten, 2: Anzahl verknüpfter Mandanten. */
		$text = sprintf( __( '%1$d Mandanten angelegt, %2$d bestehende verknüpft.', 'hbaes-reisekostenabrechnung' ), $ergebnis['angelegt'], $ergebnis['verknuepft'] );
		if ( ! empty( $ergebnis['fehler'] ) ) {
			$this->merken( 'error', $text . ' ' . __( 'Nicht übernommen:', 'hbaes-reisekostenabrechnung' ) . ' ' . implode( '; ', $ergebnis['fehler'] ) );
		} else {
			$this->merken( 'success', $text );
		}
		$this->weiter( $this->url() );
	}

	/**
	 * Handler: Rollen-Mapping eines Mandanten speichern.
	 */
	public function zuordnung(): void {
		$id = isset( $_POST['mandant_id'] ) ? absint( $_POST['mandant_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_mandant_zuordnung_' . $id );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$regeln = array();
		foreach ( isset( $_POST['regeln'] ) && is_array( $_POST['regeln'] ) ? wp_unslash( $_POST['regeln'] ) : array() as $zeile ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Werte werden unten bereinigt.
			if ( is_array( $zeile ) && empty( $zeile['entfernen'] ) ) {
				$regeln[] = array(
					'eintrag' => sanitize_text_field( (string) ( $zeile['eintrag'] ?? '' ) ),
					'art'     => sanitize_key( (string) ( $zeile['art'] ?? '' ) ),
				);
			}
		}

		$ergebnis = $this->dienst->zuordnung_speichern( $id, $regeln, get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message() );
			$this->weiter( $this->url( $id ) );
		}

		$text = __( 'Rollen-Mapping gespeichert.', 'hbaes-reisekostenabrechnung' ) . ' ' . $this->abgleich_text( $ergebnis );
		if ( $ergebnis['verworfen'] > 0 ) {
			/* translators: %d: Anzahl Zeilen. */
			$text .= ' ' . sprintf( __( '%d ungültige Zeilen verworfen.', 'hbaes-reisekostenabrechnung' ), $ergebnis['verworfen'] );
		}
		$this->merken( $ergebnis['verworfen'] > 0 ? 'error' : 'success', $text );
		$this->weiter( $this->url( $id ) . '#zuordnung' );
	}

	/**
	 * Handler: Rollen eines Mandanten jetzt abgleichen.
	 */
	public function abgleichen(): void {
		$id = isset( $_POST['mandant_id'] ) ? absint( $_POST['mandant_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_mandant_abgleichen_' . $id );
		$this->darf_oder_sterben( Rollen::CAP_MANDANTEN );

		$ergebnis = $this->dienst->abgleichen( $id, get_current_user_id() );
		$this->merken(
			is_wp_error( $ergebnis ) ? 'error' : 'success',
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : $this->abgleich_text( $ergebnis )
		);
		$this->weiter( $this->url( $id ) . '#zuordnung' );
	}

	/**
	 * Text zum Ergebnis eines Abgleichs.
	 *
	 * @param array<string, mixed> $ergebnis Ergebnis von Zuordnungen::abgleichen().
	 * @return string
	 */
	private function abgleich_text( array $ergebnis ): string {
		/* translators: 1: Anzahl vergebener Rollen, 2: Anzahl entzogener Rollen. */
		$text = sprintf( __( 'Abgleich: %1$d Rollen vergeben, %2$d entzogen.', 'hbaes-reisekostenabrechnung' ), (int) $ergebnis['vergeben'], (int) $ergebnis['entzogen'] );
		if ( ! empty( $ergebnis['unvollstaendig'] ) ) {
			$text .= ' ' . __( 'Mindestens eine Quelle war nicht lesbar, deshalb wurde nichts entzogen.', 'hbaes-reisekostenabrechnung' );
		}

		return $text;
	}

	/**
	 * Formular für ein Backup (Wiederherstellen).
	 *
	 * @param int    $quelle Mandant, unter dem das Backup liegt.
	 * @param string $pfad   Backup-Ordner.
	 * @param bool   $aktiv  Button aktiv?
	 */
	private function restore_knopf( int $quelle, string $pfad, bool $aktiv ): void {
		$name = basename( untrailingslashit( $pfad ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		echo '<input type="hidden" name="action" value="hbaes_rk_mandant_restore">';
		echo '<input type="hidden" name="quelle" value="' . esc_attr( (string) $quelle ) . '">';
		echo '<input type="hidden" name="backup" value="' . esc_attr( $name ) . '">';
		wp_nonce_field( 'hbaes_rk_mandant_restore_' . $quelle . '_' . $name );
		printf(
			'<button type="submit" class="button button-small"%s onclick="return confirm(%s)">%s</button>',
			$aktiv ? '' : ' disabled',
			esc_attr( wp_json_encode( __( 'Backup wirklich wiederherstellen?', 'hbaes-reisekostenabrechnung' ) ) ),
			esc_html__( 'Wiederherstellen', 'hbaes-reisekostenabrechnung' )
		);
		echo '</form>';
	}
}
