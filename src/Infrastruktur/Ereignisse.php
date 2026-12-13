<?php
/**
 * Protokolliert WordPress-Ereignisse außerhalb der Datenschicht (Sätze, Rollen, gelöschte Benutzer).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Infrastruktur;

use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Saetze;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Protokolliert WordPress-Ereignisse außerhalb der Datenschicht (Sätze, Rollen, gelöschte Benutzer).
 */
final class Ereignisse {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log             $log    Protokoll.
	 * @param ReiseRepository $reisen Lesezugriff auf Reisen und Positionen.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly ReiseRepository $reisen,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'update_option_' . Saetze::OPTION, array( $this, 'saetze_geaendert' ), 10, 2 );
		// set_role() löst add_user_role/remove_user_role selbst aus – set_user_role nicht zusätzlich protokollieren.
		add_action( 'add_user_role', array( $this, 'rolle_hinzugefuegt' ), 10, 2 );
		add_action( 'remove_user_role', array( $this, 'rolle_entfernt' ), 10, 2 );
		add_action( 'delete_user', array( $this, 'benutzer_wird_geloescht' ) );
	}

	/**
	 * Sätze (Pauschalen/km) wurden geändert.
	 *
	 * @param mixed $alt Alter Wert.
	 * @param mixed $neu Neuer Wert.
	 */
	public function saetze_geaendert( $alt, $neu ): void {
		$alt         = is_array( $alt ) ? $alt : array();
		$neu         = is_array( $neu ) ? $neu : array();
		$aenderungen = array();

		foreach ( array_unique( array_merge( array_keys( $alt ), array_keys( $neu ) ) ) as $schluessel ) {
			$vorher  = isset( $alt[ $schluessel ] ) ? (float) $alt[ $schluessel ] : null;
			$nachher = isset( $neu[ $schluessel ] ) ? (float) $neu[ $schluessel ] : null;
			if ( $vorher !== $nachher ) {
				$aenderungen[ $schluessel ] = array(
					'alt' => $vorher,
					'neu' => $nachher,
				);
			}
		}

		if ( ! empty( $aenderungen ) ) {
			$this->log->info(
				'einstellungen',
				sprintf( 'Sätze geändert: %s.', implode( ', ', array_keys( $aenderungen ) ) ),
				array( 'aenderungen' => $aenderungen )
			);
		}
	}

	/**
	 * Rolle hinzugefügt (auch über set_role(), z. B. im Benutzerprofil).
	 *
	 * @param int    $benutzer_id Benutzer.
	 * @param string $rolle       Rolle.
	 */
	public function rolle_hinzugefuegt( int $benutzer_id, string $rolle ): void {
		if ( array_key_exists( $rolle, Rollen::rollen() ) ) {
			$this->log->info(
				'rollen',
				sprintf( 'Rolle „%s“ an „%s“ vergeben.', $this->rollennamen( array( $rolle ) )[0], $this->login( $benutzer_id ) ),
				array(
					'benutzer_id' => $benutzer_id,
					'rolle'       => $rolle,
				)
			);
		}
	}

	/**
	 * Rolle entzogen.
	 *
	 * @param int    $benutzer_id Benutzer.
	 * @param string $rolle       Rolle.
	 */
	public function rolle_entfernt( int $benutzer_id, string $rolle ): void {
		if ( array_key_exists( $rolle, Rollen::rollen() ) ) {
			$this->log->info(
				'rollen',
				sprintf( 'Rolle „%s“ von „%s“ entfernt.', $this->rollennamen( array( $rolle ) )[0], $this->login( $benutzer_id ) ),
				array(
					'benutzer_id' => $benutzer_id,
					'rolle'       => $rolle,
				)
			);
		}
	}

	/**
	 * Warnung, wenn ein Benutzer mit Reisen gelöscht wird (die Reisen bleiben mit der alten ID bestehen).
	 *
	 * @param int $benutzer_id Benutzer.
	 */
	public function benutzer_wird_geloescht( int $benutzer_id ): void {
		$anzahl = count( $this->reisen->fuer_benutzer( $benutzer_id ) );

		if ( $anzahl > 0 ) {
			$this->log->warnung(
				'benutzer',
				sprintf( 'Benutzer „%s“ (ID %d) wird gelöscht, hat aber %d Reisen. Die Reisen bleiben mit der alten ID bestehen.', $this->login( $benutzer_id ), $benutzer_id, $anzahl ),
				array(
					'benutzer_id' => $benutzer_id,
					'reisen'      => $anzahl,
				)
			);
		}
	}

	/**
	 * Login eines Benutzers oder „#ID“.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return string
	 */
	private function login( int $benutzer_id ): string {
		$benutzer = get_userdata( $benutzer_id );

		return $benutzer ? $benutzer->user_login : '#' . $benutzer_id;
	}

	/**
	 * Anzeigenamen von Rollen.
	 *
	 * @param string[] $rollen Rollen-Slugs.
	 * @return string[]
	 */
	private function rollennamen( array $rollen ): array {
		$namen = wp_roles()->get_names();

		return array_map( static fn( string $rolle ): string => $namen[ $rolle ] ?? $rolle, array_values( $rollen ) );
	}
}
