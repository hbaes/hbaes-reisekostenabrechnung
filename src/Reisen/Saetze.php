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
		);
	}

	/**
	 * Kürzungsbetrag einer gestellten Mahlzeit (ohne Deckelung auf die Tagespauschale).
	 *
	 * @param string $mahlzeit fruehstueck, mittagessen oder abendessen.
	 * @return float Euro.
	 */
	public function kuerzung( string $mahlzeit ): float {
		$saetze = $this->alle();

		if ( ( $saetze[ 'kuerzung_' . $mahlzeit . '_in_euro' ] ?? 0.0 ) > 0 ) {
			return $saetze[ 'kuerzung_' . $mahlzeit . '_eur' ] ?? 0.0;
		}

		return $saetze['verpflegung_24h'] * ( $saetze[ 'kuerzung_' . $mahlzeit . '_pct' ] ?? 0.0 ) / 100;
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
	 * Verpflegungsmehraufwand wird abgerechnet (Verpflegungstage werden erzeugt).
	 *
	 * @return bool
	 */
	public function verpflegung_abrechnen(): bool {
		return $this->alle()['verpflegung_abrechnen'] > 0;
	}

	/**
	 * Übernachtungskosten werden abgerechnet (Übernachtungen erfassbar).
	 *
	 * @return bool
	 */
	public function uebernachtungen_abrechnen(): bool {
		return $this->alle()['uebernachtungen_abrechnen'] > 0;
	}

	/**
	 * Ist die E-Mail-Benachrichtigung für ein Ereignis eingeschaltet (Hauptschalter und Einzelschalter)?
	 *
	 * @param string $ereignis eingereicht, genehmigt, entschieden oder erstattet.
	 * @return bool
	 */
	public function benachrichtigung( string $ereignis ): bool {
		$saetze = $this->alle();

		return $saetze['mail_aktiv'] > 0 && ( $saetze[ 'mail_' . $ereignis ] ?? 0.0 ) > 0;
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
