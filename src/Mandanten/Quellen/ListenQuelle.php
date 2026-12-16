<?php
/**
 * Quelle „Textliste“: Namen, eine Zeile je Mandant (eingefügt oder aus einer CSV-Datei).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten\Quellen;

use Hbaes\Reisekosten\Mandanten\MandantRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die Liste wird nicht gespeichert: Sie kommt mit dem Formular und dient nur dem Übernehmen. Je Zeile zählt der Text
 * bis zum ersten Semikolon oder Tabulator (erste Spalte einer CSV-Datei), leere und doppelte Zeilen entfallen.
 */
final class ListenQuelle implements Quelle {

	/** Kennung der Quelle. */
	public const KENNUNG = 'liste';

	/** Höchstzahl der Zeilen. */
	public const MAX_ZEILEN = 500;

	/**
	 * Einträge (Schlüssel = Name).
	 *
	 * @var array<string, string>
	 */
	private array $eintraege = array();

	/**
	 * Konstruktor.
	 *
	 * @param string $text Liste, eine Zeile je Mandant.
	 */
	public function __construct( string $text = '' ) {
		foreach ( preg_split( '/\R/u', $text ) as $zeile ) {
			$name = trim( sanitize_text_field( (string) preg_split( '/[;\t]/', (string) $zeile )[0] ), " \"'" );
			if ( '' === $name || mb_strlen( $name ) > MandantRepository::NAME_LAENGE ) {
				continue;
			}
			$doppelt = false;
			foreach ( $this->eintraege as $vorhanden ) {
				$doppelt = $doppelt || 0 === strcasecmp( $vorhanden, $name );
			}
			if ( ! $doppelt ) {
				$this->eintraege[ $name ] = $name;
			}
			if ( count( $this->eintraege ) >= self::MAX_ZEILEN ) {
				break;
			}
		}
	}

	/**
	 * Kennung der Quelle.
	 *
	 * @return string
	 */
	public function kennung(): string {
		return self::KENNUNG;
	}

	/**
	 * Anzeigename.
	 *
	 * @return string
	 */
	public function name(): string {
		return __( 'Textliste (CSV)', 'hbaes-reisekostenabrechnung' );
	}

	/**
	 * Namen aus der Liste in der eingegebenen Reihenfolge.
	 *
	 * @return array<string, string>
	 */
	public function eintraege(): array {
		return $this->eintraege;
	}

	/**
	 * Keine Mitglieder.
	 *
	 * @return bool
	 */
	public function hat_mitglieder(): bool {
		return false;
	}

	/**
	 * Keine Mitglieder.
	 *
	 * @param string $eintrag Name.
	 * @return null
	 */
	public function mitglieder( string $eintrag ): ?array {
		return null;
	}
}
