<?php
/**
 * Verpflegungspauschalen, Mahlzeitenkürzung, Kilometergeld und Reisedauer (Regeln für Deutschland).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use DateTimeImmutable;
use Hbaes\Reisekosten\Mandanten\MandantRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verpflegungspauschalen, Mahlzeitenkürzung, Kilometergeld und Reisedauer (Regeln für Deutschland).
 */
final class Berechnung {

	public const TAGESART_EINTAEGIG = 'eintaegig';

	public const TAGESART_ANREISE = 'anreise';

	public const TAGESART_ABREISE = 'abreise';

	public const TAGESART_VOLL = 'voller_tag';

	/**
	 * Verkehrsmittel mit Kilometerabrechnung => Schlüssel des Satzes in den Einstellungen.
	 */
	public const KM_VERKEHRSMITTEL = array(
		'pkw_privat'      => 'km_pkw',
		'motorrad_privat' => 'km_motorrad',
	);

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Saetze $saetze Pauschalen und km-Sätze.
	 */
	public function __construct(
		private readonly Saetze $saetze,
	) {}

	/**
	 * Anzeigenamen der Verkehrsmittel.
	 *
	 * @return array<string, string>
	 */
	public function verkehrsmittel(): array {
		return array(
			'pkw_privat'      => __( 'Privat-Pkw', 'hbaes-reisekostenabrechnung' ),
			'motorrad_privat' => __( 'Privat-Motorrad/-Roller', 'hbaes-reisekostenabrechnung' ),
			'bahn'            => __( 'Bahn', 'hbaes-reisekostenabrechnung' ),
			'flug'            => __( 'Flug', 'hbaes-reisekostenabrechnung' ),
			'oepnv'           => __( 'ÖPNV', 'hbaes-reisekostenabrechnung' ),
			'taxi'            => __( 'Taxi', 'hbaes-reisekostenabrechnung' ),
			'mietwagen'       => __( 'Mietwagen', 'hbaes-reisekostenabrechnung' ),
			'sonstige'        => __( 'Sonstiges', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * Anzeigenamen der Tagesarten.
	 *
	 * @return array<string, string>
	 */
	public function tagesarten(): array {
		return array(
			self::TAGESART_EINTAEGIG => __( 'Eintägig', 'hbaes-reisekostenabrechnung' ),
			self::TAGESART_ANREISE   => __( 'Anreisetag', 'hbaes-reisekostenabrechnung' ),
			self::TAGESART_ABREISE   => __( 'Abreisetag', 'hbaes-reisekostenabrechnung' ),
			self::TAGESART_VOLL      => __( 'Voller Tag', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * Wird für dieses Verkehrsmittel nach Kilometern abgerechnet?
	 *
	 * @param string $verkehrsmittel Schlüssel.
	 * @return bool
	 */
	public function ist_km_abrechnung( string $verkehrsmittel ): bool {
		return isset( self::KM_VERKEHRSMITTEL[ $verkehrsmittel ] );
	}

	/**
	 * Kilometergeld.
	 *
	 * @param string $verkehrsmittel Schlüssel aus KM_VERKEHRSMITTEL.
	 * @param float  $kilometer      Gefahrene Kilometer.
	 * @param int    $mandant        Mandant (Sätze des Mandanten).
	 * @return array{km_satz: float, betrag: float}
	 */
	public function kilometergeld( string $verkehrsmittel, float $kilometer, int $mandant = MandantRepository::STANDARD ): array {
		$satz = $this->saetze->alle( $mandant )[ self::KM_VERKEHRSMITTEL[ $verkehrsmittel ] ] ?? 0.0;

		return array(
			'km_satz' => round( $satz, 2 ),
			'betrag'  => round( $kilometer * $satz, 2 ),
		);
	}

	/**
	 * Dauer einer Reise in Minuten (echte Zeitspanne in der WP-Zeitzone, Sommerzeit berücksichtigt).
	 *
	 * @param string $beginn Lokale Zeit „Y-m-d H:i:s“.
	 * @param string $ende   Lokale Zeit „Y-m-d H:i:s“.
	 * @return int Minuten (0, wenn das Ende nicht nach dem Beginn liegt).
	 */
	public function dauer_minuten( string $beginn, string $ende ): int {
		$zeitzone = wp_timezone();
		$start    = new DateTimeImmutable( $beginn, $zeitzone );
		$schluss  = new DateTimeImmutable( $ende, $zeitzone );

		return max( 0, intdiv( $schluss->getTimestamp() - $start->getTimestamp(), MINUTE_IN_SECONDS ) );
	}

	/**
	 * Dauer als Text, z. B. „10 Std. 30 Min.“ oder „52 Std.“.
	 *
	 * @param int $minuten Minuten.
	 * @return string
	 */
	public function dauer_text( int $minuten ): string {
		$stunden = intdiv( $minuten, 60 );
		$rest    = $minuten % 60;

		return 0 === $rest ? sprintf( '%d Std.', $stunden ) : sprintf( '%d Std. %d Min.', $stunden, $rest );
	}

	/**
	 * Verpflegungstage für einen Reisezeitraum.
	 *
	 * Eintägig: Pauschale nur bei mehr als 8 Stunden Abwesenheit.
	 * Mehrtägig: An- und Abreisetag kleine Pauschale, Zwischentage volle Pauschale.
	 *
	 * @param string $beginn Lokale Zeit „Y-m-d H:i:s“.
	 * @param string $ende    Lokale Zeit „Y-m-d H:i:s“.
	 * @param int    $mandant Mandant (Sätze des Mandanten).
	 * @return array<string, array{tagesart: string, pauschale: float}> Datum (Y-m-d) => Tag.
	 */
	public function verpflegungstage( string $beginn, string $ende, int $mandant = MandantRepository::STANDARD ): array {
		$zeitzone = wp_timezone();
		$start    = new DateTimeImmutable( $beginn, $zeitzone );
		$schluss  = new DateTimeImmutable( $ende, $zeitzone );
		$saetze   = $this->saetze->alle( $mandant );

		if ( $schluss <= $start ) {
			return array();
		}

		if ( $start->format( 'Y-m-d' ) === $schluss->format( 'Y-m-d' ) ) {
			$stunden = ( $schluss->getTimestamp() - $start->getTimestamp() ) / HOUR_IN_SECONDS;

			return array(
				$start->format( 'Y-m-d' ) => array(
					'tagesart'  => self::TAGESART_EINTAEGIG,
					'pauschale' => $stunden > 8 ? $saetze['verpflegung_ab_8h'] : 0.0,
				),
			);
		}

		$tage    = array();
		$letzter = $schluss->format( 'Y-m-d' );
		$tag     = $start->setTime( 0, 0 );

		while ( $tag->format( 'Y-m-d' ) <= $letzter ) {
			$datum = $tag->format( 'Y-m-d' );

			if ( $datum === $start->format( 'Y-m-d' ) ) {
				$tage[ $datum ] = array(
					'tagesart'  => self::TAGESART_ANREISE,
					'pauschale' => $saetze['verpflegung_ab_8h'],
				);
			} elseif ( $datum === $letzter ) {
				$tage[ $datum ] = array(
					'tagesart'  => self::TAGESART_ABREISE,
					'pauschale' => $saetze['verpflegung_ab_8h'],
				);
			} else {
				$tage[ $datum ] = array(
					'tagesart'  => self::TAGESART_VOLL,
					'pauschale' => $saetze['verpflegung_24h'],
				);
			}

			$tag = $tag->modify( '+1 day' );
		}

		return $tage;
	}

	/**
	 * Kürzung für gestellte Mahlzeiten: je Mahlzeit Prozent der 24-Std.-Pauschale oder ein fester Betrag (Einstellung),
	 * zusammen höchstens bis zur Tagespauschale.
	 *
	 * @param bool  $fruehstueck Frühstück gestellt.
	 * @param bool  $mittagessen Mittagessen gestellt.
	 * @param bool  $abendessen  Abendessen gestellt.
	 * @param float $pauschale   Tagespauschale.
	 * @param int   $mandant     Mandant (Sätze des Mandanten).
	 * @return float
	 */
	public function kuerzung( bool $fruehstueck, bool $mittagessen, bool $abendessen, float $pauschale, int $mandant = MandantRepository::STANDARD ): float {
		$kuerzung = ( $fruehstueck ? $this->saetze->kuerzung( 'fruehstueck', $mandant ) : 0 )
			+ ( $mittagessen ? $this->saetze->kuerzung( 'mittagessen', $mandant ) : 0 )
			+ ( $abendessen ? $this->saetze->kuerzung( 'abendessen', $mandant ) : 0 );

		return round( min( $kuerzung, $pauschale ), 2 );
	}
}
