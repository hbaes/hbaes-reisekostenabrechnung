<?php
/**
 * Aktiver Mandant je Benutzer und Rechte im aktiven Mandanten.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten;

use Hbaes\Reisekosten\Rechte\Rollen;
use WP_User;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aktiver Mandant je Benutzer und Rechte im aktiven Mandanten.
 *
 * Der aktive Mandant steht in den Benutzer-Metadaten (META). Fehlt er oder hat der Benutzer dort keine Rechte mehr, gilt
 * der erste Mandant, in dem er Rechte hat. Ein Block setzt für die Dauer der Ausgabe eine Vorgabe (vorgabe_setzen()).
 *
 * Der Filter user_has_cap gibt das Recht ohne Kennung (z. B. hbaes_rk_genehmigen), wenn der Benutzer es im aktiven
 * Mandanten hat (hbaes_rk_m2_genehmigen). Dadurch arbeiten Menüs und current_user_can() wie bisher, immer bezogen auf den
 * aktiven Mandanten. Rechte an einer bestimmten Reise prüft Berechtigungen::kann() gegen deren Mandanten.
 */
final class Kontext {

	/** Benutzer-Metadaten mit der ID des aktiven Mandanten. */
	public const META = 'hbaes_reisekosten_mandant';

	/**
	 * Vorgabe für die laufende Anfrage (Block mit fest eingestelltem Mandanten) oder null.
	 *
	 * @var int|null
	 */
	private ?int $vorgabe = null;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param MandantRepository $mandanten Mandanten.
	 */
	public function __construct(
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_filter( 'user_has_cap', array( $this, 'rechte_im_mandanten' ), 10, 4 );
	}

	/**
	 * Filter user_has_cap: Rechte des aktiven Mandanten als Rechte ohne Kennung.
	 *
	 * @param array<string, bool> $allcaps Rechte des Benutzers.
	 * @param string[]            $caps    Geprüfte Rechte.
	 * @param array<int, mixed>   $args    Argumente von has_cap().
	 * @param WP_User             $user    Benutzer.
	 * @return array<string, bool>
	 */
	public function rechte_im_mandanten( $allcaps, $caps, $args, $user ): array {
		$allcaps = is_array( $allcaps ) ? $allcaps : array();
		if ( ! $user instanceof WP_User || 0 === (int) $user->ID ) {
			return $allcaps;
		}

		$mandant = $this->aktiv_aus( (int) $user->ID, $allcaps );
		foreach ( Rollen::MANDANTEN_CAPS as $cap ) {
			if ( empty( $allcaps[ $cap ] ) && ! empty( $allcaps[ Rollen::cap( $cap, $mandant ) ] ) ) {
				$allcaps[ $cap ] = true;
			}
		}

		return $allcaps;
	}

	/**
	 * Aktiver Mandant eines Benutzers.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return int Mandanten-ID (für Benutzer ohne Rechte der Standard-Mandant).
	 */
	public function aktiv( int $benutzer_id ): int {
		$benutzer = get_userdata( $benutzer_id );

		return $this->aktiv_aus( $benutzer_id, $benutzer ? (array) $benutzer->allcaps : array() );
	}

	/**
	 * Mandanten, in denen der Benutzer irgendein Reisekosten-Recht hat (Rechte ohne Kennung: alle Mandanten).
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return int[]
	 */
	public function mandanten_fuer( int $benutzer_id ): array {
		$benutzer = get_userdata( $benutzer_id );

		return $this->mandanten_aus( $benutzer ? (array) $benutzer->allcaps : array() );
	}

	/**
	 * Setzt den aktiven Mandanten (nur einen, in dem der Benutzer Rechte hat).
	 *
	 * @param int $benutzer_id Benutzer.
	 * @param int $mandant     Mandanten-ID.
	 * @return bool
	 */
	public function setzen( int $benutzer_id, int $mandant ): bool {
		if ( ! in_array( $mandant, $this->mandanten_fuer( $benutzer_id ), true ) ) {
			return false;
		}

		update_user_meta( $benutzer_id, self::META, $mandant );
		return true;
	}

	/**
	 * Vorgabe für die laufende Anfrage setzen (null = wieder der gespeicherte Mandant).
	 *
	 * @param int|null $mandant Mandanten-ID oder null.
	 */
	public function vorgabe_setzen( ?int $mandant ): void {
		$this->vorgabe = ( null !== $mandant && $mandant > 0 ) ? $mandant : null;
	}

	/**
	 * Aktiver Mandant aus den gespeicherten Rechten (ohne has_cap, das würde den Filter erneut auslösen).
	 *
	 * @param int                 $benutzer_id Benutzer.
	 * @param array<string, bool> $allcaps     Rechte.
	 * @return int
	 */
	private function aktiv_aus( int $benutzer_id, array $allcaps ): int {
		if ( null !== $this->vorgabe ) {
			return $this->vorgabe;
		}

		$moeglich = $this->mandanten_aus( $allcaps );
		$gewaehlt = (int) get_user_meta( $benutzer_id, self::META, true );

		if ( in_array( $gewaehlt, $moeglich, true ) ) {
			return $gewaehlt;
		}

		return $moeglich[0] ?? MandantRepository::STANDARD;
	}

	/**
	 * Mandanten-IDs aus den Rechten.
	 *
	 * @param array<string, bool> $allcaps Rechte.
	 * @return int[]
	 */
	private function mandanten_aus( array $allcaps ): array {
		$alle = $this->mandanten->ids();

		foreach ( array_merge( Rollen::MANDANTEN_CAPS, array( Rollen::CAP_MANDANTEN ) ) as $cap ) {
			if ( ! empty( $allcaps[ $cap ] ) ) {
				return $alle;
			}
		}

		$ids = array();
		foreach ( $allcaps as $cap => $erlaubt ) {
			if ( $erlaubt && preg_match( '/^' . Rollen::PRAEFIX . 'm(\d+)_/', (string) $cap, $treffer ) ) {
				$ids[ (int) $treffer[1] ] = true;
			}
		}

		return array_values( array_intersect( $alle, array_keys( $ids ) ) );
	}
}
