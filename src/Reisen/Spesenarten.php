<?php
/**
 * Vordefinierte Spesenarten mit Einzelpreis (Option hbaes_reisekosten_spesenarten), z. B. Druckkosten 0,10 €.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vordefinierte Spesenarten mit Einzelpreis.
 *
 * Gespeichert als Liste von array( 'name' => string, 'preis' => float ). Dazu kommt immer die fest eingebaute Art
 * „Sonstige“ (SONSTIGE): Bezeichnung frei, Betrag direkt eingegeben (Faktor 1). Bei einer vordefinierten Art ist der
 * Betrag Menge × Einzelpreis; Name und Preis werden beim Speichern in die Spesenposition übernommen.
 */
final class Spesenarten {

	/**
	 * Option mit der Liste der Spesenarten.
	 */
	public const OPTION = 'hbaes_reisekosten_spesenarten';

	/**
	 * Auswahlwert der fest eingebauten Art „Sonstige“.
	 */
	public const SONSTIGE = 'sonstige';

	/**
	 * Höchstlänge des Namens.
	 */
	public const NAME_LAENGE = 100;

	/**
	 * Alle vordefinierten Spesenarten (ohne „Sonstige“), in der eingestellten Reihenfolge.
	 *
	 * @return array<int, array{name: string, preis: float}>
	 */
	public function alle(): array {
		$liste = get_option( self::OPTION, array() );
		$arten = array();

		foreach ( is_array( $liste ) ? $liste : array() as $art ) {
			if ( is_array( $art ) && isset( $art['name'], $art['preis'] ) && '' !== (string) $art['name'] ) {
				$arten[] = array(
					'name'  => (string) $art['name'],
					'preis' => (float) $art['preis'],
				);
			}
		}

		return $arten;
	}

	/**
	 * Eine vordefinierte Spesenart nach Namen (Groß-/Kleinschreibung egal) oder null.
	 *
	 * @param string $name Name.
	 * @return array{name: string, preis: float}|null
	 */
	public function finden( string $name ): ?array {
		foreach ( $this->alle() as $art ) {
			if ( 0 === strcasecmp( $art['name'], trim( $name ) ) ) {
				return $art;
			}
		}

		return null;
	}

	/**
	 * Anzeigetext einer Spesenposition, z. B. „Druckkosten (120 × 0,10 €)“ oder nur „Startgeld“.
	 *
	 * @param object $spese Zeile aus hbaes_rk_spesen.
	 * @return string
	 */
	public static function text( object $spese ): string {
		$text = (string) $spese->spesenart;

		if ( isset( $spese->menge, $spese->einzelpreis ) && null !== $spese->menge && null !== $spese->einzelpreis ) {
			$text .= sprintf( ' (%s × %s €)', self::menge_text( (float) $spese->menge ), number_format( (float) $spese->einzelpreis, 2, ',', '.' ) );
		}

		return $text;
	}

	/**
	 * Menge ohne überflüssige Nachkommastellen („120“, „1,5“).
	 *
	 * @param float $menge Menge.
	 * @return string
	 */
	public static function menge_text( float $menge ): string {
		return rtrim( rtrim( number_format( $menge, 2, ',', '.' ), '0' ), ',' );
	}
}
