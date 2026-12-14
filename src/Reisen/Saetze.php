<?php
/**
 * Pauschalen und Kilometersätze (Option hbaes_reisekosten_saetze, ergänzt um Standardwerte).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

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
	 * Standard-Sätze nach deutschem Steuerrecht (Inland). Werte vor Produktivbetrieb prüfen.
	 *
	 * @return array<string, float>
	 */
	public function standard(): array {
		return array(
			'verpflegung_ab_8h'           => 14.00, // Eintägig > 8 Std. sowie An- und Abreisetag.
			'verpflegung_24h'             => 28.00, // Volle Kalendertage.
			'kuerzung_fruehstueck_pct'    => 20.0,  // Prozent der 24-Std.-Pauschale.
			'kuerzung_mittagessen_pct'    => 40.0,
			'kuerzung_abendessen_pct'     => 40.0,
			'km_pkw'                      => 0.30,
			'km_motorrad'                 => 0.20,
			'spesen_nur_im_reisezeitraum' => 1.0,   // Schalter (1 = an, 0 = aus): Spesendatum im Reisezeitraum.
		);
	}

	/**
	 * Muss das Datum von Spesen innerhalb des Reisezeitraums liegen? (Einstellung, Standard: ja)
	 *
	 * @return bool
	 */
	public function spesen_nur_im_reisezeitraum(): bool {
		return $this->alle()['spesen_nur_im_reisezeitraum'] > 0;
	}

	/**
	 * Aktuelle Sätze (Einstellungen, ergänzt um Standardwerte).
	 *
	 * @return array<string, float>
	 */
	public function alle(): array {
		$gespeichert = get_option( self::OPTION, array() );

		return array_map(
			'floatval',
			array_merge( $this->standard(), is_array( $gespeichert ) ? $gespeichert : array() )
		);
	}
}
