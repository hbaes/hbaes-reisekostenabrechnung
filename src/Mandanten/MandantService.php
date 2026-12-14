<?php
/**
 * Schreibende Aktionen auf Mandanten: anlegen, umbenennen, löschen, Benutzer zuordnen, Backup und Wiederherstellung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Installation\Backup;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schreibende Aktionen auf Mandanten. Alle Methoden verlangen das Recht „Mandanten verwalten“ (globaler Reisekosten-Admin
 * oder WordPress-Administrator), protokollieren und liefern bei Fehlern ein WP_Error.
 */
final class MandantService {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param MandantRepository $mandanten Mandanten lesen und speichern.
	 * @param Rollen            $rollen    Rollen der Mandanten.
	 * @param Log               $log       Protokoll.
	 * @param Backup            $backup    Backups je Mandant.
	 */
	public function __construct(
		private readonly MandantRepository $mandanten,
		private readonly Rollen $rollen,
		private readonly Log $log,
		private readonly Backup $backup,
	) {}

	/**
	 * Darf der Benutzer Mandanten verwalten?
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public function darf_verwalten( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Rollen::CAP_MANDANTEN );
	}

	/**
	 * Legt einen Mandanten samt Rollen an.
	 *
	 * @param string $name        Name.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return int|WP_Error Neue ID.
	 */
	public function anlegen( string $name, int $benutzer_id ) {
		$pruefung = $this->pruefen( $benutzer_id, $name );
		if ( is_wp_error( $pruefung ) ) {
			return $pruefung;
		}
		$name = $pruefung;

		$id = $this->mandanten->anlegen( $name );
		if ( 0 === $id ) {
			$this->log->fehler( 'mandant', 'Mandant konnte nicht angelegt werden.', array( 'name' => $name ) );
			return new WP_Error( 'rk_datenbank', __( 'Der Mandant konnte nicht angelegt werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$this->rollen->mandant_einrichten( $id, $name );
		$this->log->info( 'mandant', sprintf( 'Mandant „%s“ angelegt.', $name ), array( 'mandant_id' => $id ) );

		return $id;
	}

	/**
	 * Benennt einen Mandanten um; Rollennamen und Rechtebezeichnungen folgen.
	 *
	 * @param int    $id          Mandanten-ID.
	 * @param string $name        Neuer Name.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public function umbenennen( int $id, string $name, int $benutzer_id ) {
		$alt = $this->mandanten->holen( $id );
		if ( null === $alt ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Diesen Mandanten gibt es nicht.', 'hbaes-reisekostenabrechnung' ) );
		}

		$pruefung = $this->pruefen( $benutzer_id, $name, $id );
		if ( is_wp_error( $pruefung ) ) {
			return $pruefung;
		}
		$name = $pruefung;

		if ( $name === $alt->name ) {
			return true;
		}

		if ( ! $this->mandanten->umbenennen( $id, $name ) ) {
			return new WP_Error( 'rk_datenbank', __( 'Der Mandant konnte nicht umbenannt werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$this->rollen->mandant_einrichten( $id, $name );
		$this->log->info(
			'mandant',
			sprintf( 'Mandant „%s“ umbenannt in „%s“.', $alt->name, $name ),
			array(
				'mandant_id'  => $id,
				'aenderungen' => array(
					'name' => array(
						'alt' => $alt->name,
						'neu' => $name,
					),
				),
			)
		);

		return true;
	}

	/**
	 * Löscht einen Mandanten ohne Reisen (auch keine im Papierkorb). Der Standard-Mandant bleibt immer.
	 * Rollen, Einstellungen und die Auswahl der Benutzer werden entfernt.
	 *
	 * @param int $id          Mandanten-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public function loeschen( int $id, int $benutzer_id ) {
		if ( ! $this->darf_verwalten( $benutzer_id ) ) {
			return $this->verweigert( 'loeschen', $benutzer_id, $id );
		}

		$mandant = $this->mandanten->holen( $id );
		if ( null === $mandant ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Diesen Mandanten gibt es nicht.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( MandantRepository::STANDARD === $id ) {
			return new WP_Error( 'rk_eingabe', __( 'Der Standard-Mandant kann nicht gelöscht werden, nur umbenannt.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( $this->mandanten->anzahl_reisen( $id ) > 0 ) {
			return new WP_Error( 'rk_eingabe', __( 'Der Mandant hat noch Reisen (auch im Papierkorb) und kann nicht gelöscht werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		if ( ! $this->mandanten->loeschen( $id ) ) {
			return new WP_Error( 'rk_datenbank', __( 'Der Mandant konnte nicht gelöscht werden.', 'hbaes-reisekostenabrechnung' ) );
		}

		$this->rollen->mandant_entfernen( $id );
		delete_option( Saetze::option( $id ) );
		delete_option( Spesenarten::option( $id ) );
		foreach ( get_users(
			array(
				'meta_key'   => Kontext::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- Nur beim Löschen eines Mandanten.
				'meta_value' => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
				'fields'     => 'ID',
			)
		) as $uid ) {
			delete_user_meta( (int) $uid, Kontext::META );
		}

		$this->log->info( 'mandant', sprintf( 'Mandant „%s“ gelöscht.', $mandant->name ), array( 'mandant_id' => $id ) );

		return true;
	}

	/**
	 * Setzt die Rollen eines Benutzers im Mandanten (Gruppenpflege). Rollen anderer Mandanten bleiben unverändert.
	 *
	 * @param int      $id          Mandanten-ID.
	 * @param int      $benutzer    Benutzer, dessen Rollen geändert werden.
	 * @param string[] $arten       Gewünschte Rollenarten (Rollen::ARTEN).
	 * @param int      $benutzer_id Handelnder Benutzer.
	 * @return true|WP_Error
	 */
	public function rollen_setzen( int $id, int $benutzer, array $arten, int $benutzer_id ) {
		if ( ! $this->darf_verwalten( $benutzer_id ) ) {
			return $this->verweigert( 'rollen_setzen', $benutzer_id, $id );
		}
		if ( ! $this->mandanten->existiert( $id ) ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Diesen Mandanten gibt es nicht.', 'hbaes-reisekostenabrechnung' ) );
		}

		$user = get_userdata( $benutzer );
		if ( ! $user ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Diesen Benutzer gibt es nicht.', 'hbaes-reisekostenabrechnung' ) );
		}

		$arten = array_values( array_intersect( Rollen::ARTEN, $arten ) );

		// Rollen müssen existieren (z. B. nach einer Deinstallation ohne erneutes Einrichten).
		$this->rollen->mandant_einrichten( $id, $this->mandanten->name( $id ) );

		// Die Rollenänderungen protokolliert Ereignisse (add_user_role/remove_user_role).
		foreach ( Rollen::ARTEN as $art ) {
			$rolle = Rollen::rolle( $art, $id );
			$soll  = in_array( $art, $arten, true );
			$hat   = in_array( $rolle, $user->roles, true );
			if ( $soll && ! $hat ) {
				$user->add_role( $rolle );
			} elseif ( ! $soll && $hat ) {
				$user->remove_role( $rolle );
			}
		}

		return true;
	}

	/**
	 * Benutzer mit Rollen im Mandanten: Benutzer-ID => Rollenarten.
	 *
	 * @param int $id Mandanten-ID.
	 * @return array<int, string[]>
	 */
	public function mitglieder( int $id ): array {
		$slugs = array();
		foreach ( Rollen::ARTEN as $art ) {
			$slugs[ Rollen::rolle( $art, $id ) ] = $art;
		}

		$mitglieder = array();
		foreach ( get_users( array( 'role__in' => array_keys( $slugs ) ) ) as $user ) {
			$mitglieder[ (int) $user->ID ] = array_values( array_intersect_key( $slugs, array_flip( $user->roles ) ) );
		}

		return $mitglieder;
	}

	/**
	 * Backup eines Mandanten erstellen (Belege werden kopiert, nicht verschoben).
	 *
	 * @param int $id          Mandanten-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 * @return string|WP_Error Name des Backups.
	 */
	public function backup_erstellen( int $id, int $benutzer_id ) {
		if ( ! $this->darf_verwalten( $benutzer_id ) ) {
			return $this->verweigert( 'backup', $benutzer_id, $id );
		}
		if ( ! $this->mandanten->existiert( $id ) ) {
			return new WP_Error( 'rk_nicht_gefunden', __( 'Diesen Mandanten gibt es nicht.', 'hbaes-reisekostenabrechnung' ) );
		}

		$ergebnis = $this->backup->mandant_sichern( $id );

		return is_wp_error( $ergebnis ) ? $ergebnis : basename( untrailingslashit( $ergebnis['pfad'] ) );
	}

	/**
	 * Backup wiederherstellen (nur in einen Mandanten ohne Reisen).
	 *
	 * @param int    $quelle      Mandant, unter dem das Backup liegt.
	 * @param string $name        Name des Backup-Ordners (Zeitstempel).
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return int|WP_Error ID des Mandanten.
	 */
	public function backup_wiederherstellen( int $quelle, string $name, int $benutzer_id ) {
		if ( ! $this->darf_verwalten( $benutzer_id ) ) {
			return $this->verweigert( 'wiederherstellen', $benutzer_id, $quelle );
		}

		foreach ( $this->backup->backup_gruppen()[ $quelle ] ?? array() as $pfad => $info ) {
			if ( basename( untrailingslashit( $pfad ) ) === $name && ! $info['wiederhergestellt'] ) {
				$ergebnis = $this->backup->mandant_wiederherstellen( $pfad );
				$this->mandanten->cache_leeren();
				return $ergebnis;
			}
		}

		return new WP_Error( 'rk_nicht_gefunden', __( 'Dieses Backup gibt es nicht.', 'hbaes-reisekostenabrechnung' ) );
	}

	/**
	 * Recht und Namen prüfen.
	 *
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @param string $name        Name (roh).
	 * @param int    $ausser      Mandant, der beim Duplikat-Test nicht zählt.
	 * @return string|WP_Error Bereinigter Name.
	 */
	private function pruefen( int $benutzer_id, string $name, int $ausser = 0 ) {
		if ( ! $this->darf_verwalten( $benutzer_id ) ) {
			return $this->verweigert( 0 === $ausser ? 'anlegen' : 'umbenennen', $benutzer_id, $ausser );
		}

		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name ) {
			return new WP_Error( 'rk_eingabe', __( 'Bitte einen Namen angeben.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( mb_strlen( $name ) > MandantRepository::NAME_LAENGE ) {
			/* translators: %d: Höchstlänge. */
			return new WP_Error( 'rk_eingabe', sprintf( __( 'Der Name darf höchstens %d Zeichen lang sein.', 'hbaes-reisekostenabrechnung' ), MandantRepository::NAME_LAENGE ) );
		}
		if ( $this->mandanten->name_vergeben( $name, $ausser ) ) {
			return new WP_Error( 'rk_eingabe', __( 'Diesen Namen hat schon ein anderer Mandant.', 'hbaes-reisekostenabrechnung' ) );
		}

		return $name;
	}

	/**
	 * Verweigerter Zugriff: Warnung ins Protokoll, WP_Error zurück.
	 *
	 * @param string $aktion      Aktion.
	 * @param int    $benutzer_id Benutzer.
	 * @param int    $mandant     Mandant.
	 * @return WP_Error
	 */
	private function verweigert( string $aktion, int $benutzer_id, int $mandant ): WP_Error {
		$this->log->warnung(
			'zugriff',
			sprintf( 'Mandanten: Aktion „%s“ verweigert.', $aktion ),
			array(
				'benutzer_id' => $benutzer_id,
				'mandant_id'  => $mandant,
			)
		);

		return new WP_Error( 'rk_zugriff', __( 'Dafür fehlt dir die Berechtigung.', 'hbaes-reisekostenabrechnung' ) );
	}
}
