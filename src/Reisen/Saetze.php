<?php
/**
 * Pauschalen und Kilometersätze (Option hbaes_reisekosten_saetze, ergänzt um Standardwerte).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Mandanten\MandantRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pauschalen und Kilometersätze (Option hbaes_reisekosten_saetze, ergänzt um Standardwerte).
 */
final class Saetze {

	/**
	 * Option mit den Pauschalen und Kilometersätzen.
	 */
	public const OPTION = 'hbaes_reisekosten_saetze';

	/**
	 * Name der Option eines Mandanten: der Standard-Mandant behält OPTION, alle anderen OPTION_m<id>.
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return string
	 */
	public static function option( int $mandant ): string {
		return MandantRepository::STANDARD === $mandant ? self::OPTION : self::OPTION . '_m' . $mandant;
	}

	/**
	 * Mandant zu einem Optionsnamen oder null, wenn es keine Sätze-Option ist.
	 *
	 * @param string $option Optionsname.
	 * @return int|null
	 */
	public static function mandant_aus_option( string $option ): ?int {
		if ( self::OPTION === $option ) {
			return MandantRepository::STANDARD;
		}

		return preg_match( '/^' . self::OPTION . '_m(\d+)$/', $option, $treffer ) ? (int) $treffer[1] : null;
	}

	/**
	 * Standard-Sätze nach deutschem Steuerrecht (Inland). Werte vor Produktivbetrieb prüfen.
	 *
	 * @return array<string, float>
	 */
	public function standard(): array {
		return array(
			'verpflegung_ab_8h'            => 14.00, // Eintägig > 8 Std. sowie An- und Abreisetag.
			'verpflegung_24h'              => 28.00, // Volle Kalendertage.
			// Kürzung je gestellter Mahlzeit: Prozent der 24-Std.-Pauschale oder fester Betrag (…_in_euro: 1 = Betrag).
			'kuerzung_fruehstueck_pct'     => 20.0,
			'kuerzung_fruehstueck_eur'     => 5.60,
			'kuerzung_fruehstueck_in_euro' => 0.0,
			'kuerzung_mittagessen_pct'     => 40.0,
			'kuerzung_mittagessen_eur'     => 11.20,
			'kuerzung_mittagessen_in_euro' => 0.0,
			'kuerzung_abendessen_pct'      => 40.0,
			'kuerzung_abendessen_eur'      => 11.20,
			'kuerzung_abendessen_in_euro'  => 0.0,
			'km_pkw'                       => 0.30,
			'km_motorrad'                  => 0.20,
			'spesen_nur_im_reisezeitraum'  => 1.0,   // Schalter (1 = an, 0 = aus): Spesendatum im Reisezeitraum.
			// Schalter: Kostenarten, die abgerechnet werden (aus = in Entwürfen entfernt, nicht mehr erfassbar).
			'verpflegung_abrechnen'        => 1.0,
			'uebernachtungen_abrechnen'    => 1.0,
			// Schalter: E-Mail-Benachrichtigungen (Hauptschalter und je Ereignis, siehe Benachrichtigungen).
			'mail_aktiv'                   => 1.0,
			'mail_eingereicht'             => 1.0,
			'mail_genehmigt'               => 1.0,
			'mail_entschieden'             => 1.0,
			'mail_erstattet'               => 1.0,
			'mail_pdf_antragsteller'       => 0.0,
			'mail_pdf_abrechner'           => 0.0,
			// Schalter: Name des Mandanten in den Überschriften anzeigen.
			'mandant_in_ueberschrift'      => 1.0,
			'neue_oberflaeche'             => 1.0,
		);
	}

	/**
	 * Kürzungsbetrag einer gestellten Mahlzeit (ohne Deckelung auf die Tagespauschale).
	 *
	 * @param string $mahlzeit fruehstueck, mittagessen oder abendessen.
	 * @param int    $mandant  Mandanten-ID.
	 * @return float Euro.
	 */
	public function kuerzung( string $mahlzeit, int $mandant = MandantRepository::STANDARD ): float {
		$saetze = $this->alle( $mandant );

		if ( ( $saetze[ 'kuerzung_' . $mahlzeit . '_in_euro' ] ?? 0.0 ) > 0 ) {
			return $saetze[ 'kuerzung_' . $mahlzeit . '_eur' ] ?? 0.0;
		}

		return $saetze['verpflegung_24h'] * ( $saetze[ 'kuerzung_' . $mahlzeit . '_pct' ] ?? 0.0 ) / 100;
	}

	/**
	 * Muss das Datum von Spesen innerhalb des Reisezeitraums liegen? (Einstellung, Standard: ja)
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return bool
	 */
	public function spesen_nur_im_reisezeitraum( int $mandant = MandantRepository::STANDARD ): bool {
		return $this->alle( $mandant )['spesen_nur_im_reisezeitraum'] > 0;
	}

	/**
	 * Verpflegungsmehraufwand wird abgerechnet (Verpflegungstage werden erzeugt).
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return bool
	 */
	public function verpflegung_abrechnen( int $mandant = MandantRepository::STANDARD ): bool {
		return $this->alle( $mandant )['verpflegung_abrechnen'] > 0;
	}

	/**
	 * Übernachtungskosten werden abgerechnet (Übernachtungen erfassbar).
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return bool
	 */
	public function uebernachtungen_abrechnen( int $mandant = MandantRepository::STANDARD ): bool {
		return $this->alle( $mandant )['uebernachtungen_abrechnen'] > 0;
	}

	/**
	 * Ist die E-Mail-Benachrichtigung für ein Ereignis eingeschaltet (Hauptschalter und Einzelschalter)?
	 *
	 * @param string $ereignis eingereicht, genehmigt, entschieden oder erstattet.
	 * @param int    $mandant  Mandanten-ID.
	 * @return bool
	 */
	public function benachrichtigung( string $ereignis, int $mandant = MandantRepository::STANDARD ): bool {
		$saetze = $this->alle( $mandant );

		return $saetze['mail_aktiv'] > 0 && ( $saetze[ 'mail_' . $ereignis ] ?? 0.0 ) > 0;
	}

	/**
	 * Name des Mandanten in den Überschriften anzeigen?
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return bool
	 */
	public function mandant_in_ueberschrift( int $mandant ): bool {
		return $this->alle( $mandant )['mandant_in_ueberschrift'] > 0;
	}

	/**
	 * Schalter: Arbeitsbereich im Backend als neue Oberfläche (React-App, ab 3.0.0) statt der klassischen Seiten.
	 *
	 * @param int $mandant Mandant.
	 * @return bool
	 */
	public function neue_oberflaeche( int $mandant ): bool {
		return $this->alle( $mandant )['neue_oberflaeche'] > 0;
	}

	/**
	 * Aktuelle Sätze eines Mandanten (Einstellungen, ergänzt um Standardwerte).
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return array<string, float>
	 */
	public function alle( int $mandant = MandantRepository::STANDARD ): array {
		$gespeichert = get_option( self::option( $mandant ), array() );

		return array_map(
			'floatval',
			array_merge( $this->standard(), is_array( $gespeichert ) ? $gespeichert : array() )
		);
	}
}
