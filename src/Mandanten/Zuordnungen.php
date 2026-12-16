<?php
/**
 * Herkunft der Mandanten und Rollen-Mapping (Mitglieder einer Quelle → Rolle im Mandanten), Abgleich der Rollen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\Quellen\Quellen;
use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Je Mandant eine Option `hbaes_reisekosten_zuordnung_m<id>`:
 *
 *     array(
 *         'quelle'     => 'azure',                 // Herkunft ('' = von Hand angelegt)
 *         'schluessel' => 'azure_0ca7…',
 *         'regeln'     => array( array( 'quelle' => 'azure', 'schluessel' => 'azure_…', 'art' => 'nutzer' ), … ),
 *         'abgleich'   => array( 'zeit' => '…', 'vergeben' => 2, 'entzogen' => 0 ),
 *     )
 *
 * Der Abgleich vergibt die Rollen der Regeln an die Mitglieder und merkt sich die so vergebenen Rollen im User-Meta
 * `hbaes_reisekosten_zugeordnet`. Entzogen werden nur diese Rollen, von Hand vergebene bleiben immer. Ist eine Quelle
 * nicht lesbar (Mitglieder unbekannt), wird in diesem Mandanten nichts entzogen.
 *
 * Ohne Rechteprüfung: Schreibende Aktionen aus der Oberfläche laufen über MandantService, der Abgleich aus Cron und
 * Azure-Sync als System.
 */
final class Zuordnungen {

	/** Präfix der Option je Mandant (`…_m<id>`). */
	public const OPTION = 'hbaes_reisekosten_zuordnung';

	/** User-Meta: vom Mapping vergebene Rollen (Liste von Rollen-Slugs). */
	public const META = 'hbaes_reisekosten_zugeordnet';

	/** Höchstzahl der Regeln je Mandant. */
	public const MAX_REGELN = 50;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Quellen           $quellen   Quellen.
	 * @param MandantRepository $mandanten Mandanten.
	 * @param Rollen            $rollen    Rollen der Mandanten.
	 * @param Log               $log       Protokoll.
	 */
	public function __construct(
		private readonly Quellen $quellen,
		private readonly MandantRepository $mandanten,
		private readonly Rollen $rollen,
		private readonly Log $log,
	) {}

	/**
	 * Optionsname eines Mandanten.
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return string
	 */
	public static function option( int $mandant ): string {
		return self::OPTION . '_m' . $mandant;
	}

	/**
	 * Gespeicherte Zuordnung eines Mandanten (immer mit allen Schlüsseln).
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return array{quelle: string, schluessel: string, regeln: array<int, array{quelle: string, schluessel: string, art: string}>, abgleich: array<string, mixed>}
	 */
	public function daten( int $mandant ): array {
		$daten  = get_option( self::option( $mandant ), array() );
		$daten  = is_array( $daten ) ? $daten : array();
		$regeln = array();
		foreach ( (array) ( $daten['regeln'] ?? array() ) as $regel ) {
			if ( is_array( $regel ) && isset( $regel['quelle'], $regel['schluessel'], $regel['art'] ) ) {
				$regeln[] = array(
					'quelle'     => (string) $regel['quelle'],
					'schluessel' => (string) $regel['schluessel'],
					'art'        => (string) $regel['art'],
				);
			}
		}

		return array(
			'quelle'     => (string) ( $daten['quelle'] ?? '' ),
			'schluessel' => (string) ( $daten['schluessel'] ?? '' ),
			'regeln'     => $regeln,
			'abgleich'   => is_array( $daten['abgleich'] ?? null ) ? $daten['abgleich'] : array(),
		);
	}

	/**
	 * Speichert die Zuordnung eines Mandanten (ohne Prüfung, die macht MandantService).
	 *
	 * @param int                  $mandant Mandanten-ID.
	 * @param array<string, mixed> $daten   Daten wie daten().
	 */
	public function speichern( int $mandant, array $daten ): void {
		update_option( self::option( $mandant ), $daten, false );
	}

	/**
	 * Mandant, der aus diesem Eintrag einer Quelle übernommen wurde, oder 0.
	 *
	 * @param string $quelle     Kennung der Quelle.
	 * @param string $schluessel Schlüssel des Eintrags.
	 * @return int
	 */
	public function mandant_aus( string $quelle, string $schluessel ): int {
		foreach ( $this->mandanten->ids() as $id ) {
			$daten = $this->daten( (int) $id );
			if ( $daten['quelle'] === $quelle && $daten['schluessel'] === $schluessel ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Gleicht die Rollen ab: alle Mandanten (Cron, Azure-Sync) oder nur einen.
	 *
	 * @param int|null $nur       Nur dieser Mandant oder null für alle.
	 * @param string   $ausloeser Auslöser für das Protokoll (cron, azuresync, speichern, button …).
	 * @return array{vergeben: int, entzogen: int, unvollstaendig: bool}
	 */
	public function abgleichen( ?int $nur = null, string $ausloeser = 'cron' ): array {
		$summe = array(
			'vergeben'       => 0,
			'entzogen'       => 0,
			'unvollstaendig' => false,
		);
		foreach ( null === $nur ? $this->mandanten->ids() : array( $nur ) as $mandant ) {
			if ( ! $this->mandanten->existiert( (int) $mandant ) ) {
				continue;
			}
			$ergebnis                = $this->mandant_abgleichen( (int) $mandant, $ausloeser );
			$summe['vergeben']      += $ergebnis['vergeben'];
			$summe['entzogen']      += $ergebnis['entzogen'];
			$summe['unvollstaendig'] = $summe['unvollstaendig'] || $ergebnis['unvollstaendig'];
		}

		return $summe;
	}

	/**
	 * Woher die Regeln eines Mandanten Rollen vergeben: Benutzer-ID => Rollenart => Namen der Einträge (z. B. Gruppen).
	 * Nur zur Anzeige; nicht lesbare Quellen fehlen.
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return array<int, array<string, string[]>>
	 */
	public function herleitung( int $mandant ): array {
		$ergebnis  = array();
		$eintraege = array();
		foreach ( $this->daten( $mandant )['regeln'] as $regel ) {
			$quelle = $this->quellen->holen( $regel['quelle'] );
			if ( null === $quelle || ! $quelle->hat_mitglieder() ) {
				continue;
			}
			$eintraege[ $regel['quelle'] ] ??= $quelle->eintraege();
			$name                            = $eintraege[ $regel['quelle'] ][ $regel['schluessel'] ] ?? $regel['schluessel'];
			foreach ( (array) $quelle->mitglieder( $regel['schluessel'] ) as $uid ) {
				$ergebnis[ (int) $uid ][ $regel['art'] ][] = $name;
			}
		}

		return $ergebnis;
	}

	/**
	 * Entfernt eine Rolle aus der Liste der vom Mapping vergebenen Rollen (z. B. nach einer Änderung von Hand).
	 *
	 * @param int    $benutzer Benutzer.
	 * @param string $rolle    Rollen-Slug.
	 */
	public function markierung_entfernen( int $benutzer, string $rolle ): void {
		$liste = $this->markiert( $benutzer );
		if ( in_array( $rolle, $liste, true ) ) {
			$this->markieren( $benutzer, array_values( array_diff( $liste, array( $rolle ) ) ) );
		}
	}

	/**
	 * Vom Mapping vergebene Rollen eines Benutzers.
	 *
	 * @param int $benutzer Benutzer.
	 * @return string[]
	 */
	public function markiert( int $benutzer ): array {
		$liste = get_user_meta( $benutzer, self::META, true );

		return is_array( $liste ) ? array_values( array_map( 'strval', $liste ) ) : array();
	}

	/**
	 * Abgleich eines Mandanten.
	 *
	 * @param int    $mandant   Mandanten-ID.
	 * @param string $ausloeser Auslöser.
	 * @return array{vergeben: int, entzogen: int, unvollstaendig: bool}
	 */
	private function mandant_abgleichen( int $mandant, string $ausloeser ): array {
		$daten  = $this->daten( $mandant );
		$soll   = array();
		$ganz   = true;
		$rollen = array();
		foreach ( Rollen::ARTEN as $art ) {
			$rollen[] = Rollen::rolle( $art, $mandant );
		}

		if ( ! empty( $daten['regeln'] ) ) {
			// Rollen müssen existieren (z. B. nach einer Wiederherstellung).
			$this->rollen->mandant_einrichten( $mandant, $this->mandanten->name( $mandant ) );
		}

		foreach ( $daten['regeln'] as $regel ) {
			$quelle     = $this->quellen->holen( $regel['quelle'] );
			$mitglieder = ( null !== $quelle && $quelle->hat_mitglieder() && in_array( $regel['art'], Rollen::ARTEN, true ) )
				? $quelle->mitglieder( $regel['schluessel'] )
				: null;
			if ( null === $mitglieder ) {
				$ganz = false;
				continue;
			}
			foreach ( $mitglieder as $uid ) {
				$soll[ (int) $uid ][ Rollen::rolle( $regel['art'], $mandant ) ] = true;
			}
		}

		$vergeben = 0;
		$entzogen = 0;

		// Vergeben: fehlende Rollen hinzufügen und als „vom Mapping“ markieren. Schon vorhandene Rollen bleiben, wie sie
		// sind (von Hand vergeben = nie entziehen).
		foreach ( $soll as $uid => $slugs ) {
			$benutzer = get_userdata( (int) $uid );
			if ( ! $benutzer ) {
				continue;
			}
			$liste = $this->markiert( (int) $uid );
			foreach ( array_keys( $slugs ) as $slug ) {
				if ( ! in_array( $slug, $benutzer->roles, true ) ) {
					$benutzer->add_role( $slug );
					$liste[] = $slug;
					++$vergeben;
				}
			}
			$this->markieren( (int) $uid, $liste );
		}

		// Entziehen: nur markierte Rollen dieses Mandanten, die nicht mehr gelten. Nur bei vollständigen Daten.
		if ( $ganz ) {
			foreach ( get_users(
				array(
					'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Nur Benutzer mit vergebenen Rollen.
					'fields'   => 'all',
				)
			) as $benutzer ) {
				$uid   = (int) $benutzer->ID;
				$liste = $this->markiert( $uid );
				$neu   = $liste;
				foreach ( $liste as $slug ) {
					if ( ! in_array( $slug, $rollen, true ) || isset( $soll[ $uid ][ $slug ] ) ) {
						continue;
					}
					if ( in_array( $slug, $benutzer->roles, true ) ) {
						$benutzer->remove_role( $slug );
						++$entzogen;
					}
					$neu = array_values( array_diff( $neu, array( $slug ) ) );
				}
				if ( $neu !== $liste ) {
					$this->markieren( $uid, $neu );
				}
			}
		}

		if ( ! empty( $daten['regeln'] ) || $vergeben > 0 || $entzogen > 0 ) {
			$daten['abgleich'] = array(
				'zeit'           => current_time( 'mysql' ),
				'ausloeser'      => $ausloeser,
				'vergeben'       => $vergeben,
				'entzogen'       => $entzogen,
				'unvollstaendig' => ! $ganz,
			);
			$this->speichern( $mandant, $daten );
		}

		if ( $vergeben > 0 || $entzogen > 0 || ! $ganz ) {
			$text = sprintf( 'Rollen-Abgleich (%s): %d Rollen vergeben, %d entzogen.', $ausloeser, $vergeben, $entzogen );
			$kontext = array(
				'mandant_id' => $mandant,
				'vergeben'   => $vergeben,
				'entzogen'   => $entzogen,
			);
			if ( $ganz ) {
				$this->log->info( 'mandant', $text, $kontext );
			} else {
				$this->log->warnung( 'mandant', $text . ' Mindestens eine Quelle war nicht lesbar, deshalb wurde nichts entzogen.', $kontext );
			}
		}

		return array(
			'vergeben'       => $vergeben,
			'entzogen'       => $entzogen,
			'unvollstaendig' => ! $ganz,
		);
	}

	/**
	 * Speichert die Liste der vom Mapping vergebenen Rollen (leer = Meta löschen).
	 *
	 * @param int      $benutzer Benutzer.
	 * @param string[] $liste    Rollen-Slugs.
	 */
	private function markieren( int $benutzer, array $liste ): void {
		$liste = array_values( array_unique( $liste ) );
		if ( empty( $liste ) ) {
			delete_user_meta( $benutzer, self::META );
		} else {
			update_user_meta( $benutzer, self::META, $liste );
		}
	}
}
