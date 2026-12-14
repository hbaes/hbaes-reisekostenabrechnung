<?php
/**
 * Protokolliert WordPress-Ereignisse außerhalb der Datenschicht (Sätze, Rollen, gelöschte Benutzer).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Infrastruktur;

use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;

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
	 * @param Saetze          $saetze Standardwerte der Sätze.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly ReiseRepository $reisen,
		private readonly Saetze $saetze,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		// Optionen aller Mandanten (hbaes_reisekosten_saetze, …_saetze_m2 …): allgemeine Hooks mit dem Optionsnamen.
		// update_option() nimmt den Weg über add_option(), wenn der alte Wert dem registrierten Standard entspricht
		// (register_setting 'default'). Dann feuert nur added_option; alter Wert sind die Standardwerte.
		add_action( 'updated_option', array( $this, 'option_geaendert' ), 10, 3 );
		add_action( 'added_option', array( $this, 'option_angelegt' ), 10, 2 );
		// set_role() löst add_user_role/remove_user_role selbst aus – set_user_role nicht zusätzlich protokollieren.
		add_action( 'add_user_role', array( $this, 'rolle_hinzugefuegt' ), 10, 2 );
		add_action( 'remove_user_role', array( $this, 'rolle_entfernt' ), 10, 2 );
		add_action( 'delete_user', array( $this, 'benutzer_wird_geloescht' ) );
	}

	/**
	 * Eine Option wurde geändert: Sätze oder Spesenarten eines Mandanten protokollieren.
	 *
	 * @param string $option Name der Option.
	 * @param mixed  $alt    Alter Wert.
	 * @param mixed  $neu    Neuer Wert.
	 */
	public function option_geaendert( $option, $alt, $neu ): void {
		$mandant = Saetze::mandant_aus_option( (string) $option );
		if ( null !== $mandant ) {
			$this->saetze_geaendert( $alt, $neu, $mandant );
			return;
		}

		$mandant = Spesenarten::mandant_aus_option( (string) $option );
		if ( null !== $mandant ) {
			$this->spesenarten_geaendert( $alt, $neu, $mandant );
		}
	}

	/**
	 * Eine Option wurde angelegt (erstmals oder ausgehend vom registrierten Standard, siehe registrieren()).
	 *
	 * @param string $option Name der Option.
	 * @param mixed  $neu    Neuer Wert.
	 */
	public function option_angelegt( $option, $neu ): void {
		$mandant = Saetze::mandant_aus_option( (string) $option );
		if ( null !== $mandant ) {
			$this->saetze_geaendert( $this->saetze->standard(), $neu, $mandant );
			return;
		}

		$mandant = Spesenarten::mandant_aus_option( (string) $option );
		if ( null !== $mandant ) {
			$this->spesenarten_geaendert( array(), $neu, $mandant );
		}
	}

	/**
	 * Sätze (Pauschalen/km) wurden geändert.
	 *
	 * @param mixed $alt     Alter Wert.
	 * @param mixed $neu     Neuer Wert.
	 * @param int   $mandant Mandant.
	 */
	public function saetze_geaendert( $alt, $neu, int $mandant = MandantRepository::STANDARD ): void {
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
				array(
					'aenderungen' => $aenderungen,
					'mandant_id'  => $mandant,
				)
			);
		}
	}

	/**
	 * Liste der vordefinierten Spesenarten geändert: neue, entfernte und im Preis geänderte Einträge mit Alt/Neu.
	 *
	 * @param mixed $alt     Bisherige Liste.
	 * @param mixed $neu     Neue Liste.
	 * @param int   $mandant Mandant.
	 */
	public function spesenarten_geaendert( $alt, $neu, int $mandant = MandantRepository::STANDARD ): void {
		$preise = static function ( $liste ): array {
			$ergebnis = array();
			foreach ( is_array( $liste ) ? $liste : array() as $art ) {
				if ( is_array( $art ) && isset( $art['name'], $art['preis'] ) ) {
					$ergebnis[ (string) $art['name'] ] = (float) $art['preis'];
				}
			}
			return $ergebnis;
		};
		$vorher      = $preise( $alt );
		$nachher     = $preise( $neu );
		$aenderungen = array();

		foreach ( array_unique( array_merge( array_keys( $vorher ), array_keys( $nachher ) ) ) as $name ) {
			if ( ( $vorher[ $name ] ?? null ) !== ( $nachher[ $name ] ?? null ) ) {
				$aenderungen[ $name ] = array(
					'alt' => $vorher[ $name ] ?? null,
					'neu' => $nachher[ $name ] ?? null,
				);
			}
		}

		// Nur die Reihenfolge geändert: kein Eintrag.
		if ( ! empty( $aenderungen ) ) {
			$this->log->info(
				'einstellungen',
				sprintf( 'Spesenarten geändert: %s.', implode( ', ', array_keys( $aenderungen ) ) ),
				array(
					'spesenarten' => $aenderungen,
					'mandant_id'  => $mandant,
				)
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
		if ( Rollen::ist_eigene_rolle( $rolle ) ) {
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
		if ( Rollen::ist_eigene_rolle( $rolle ) ) {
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
