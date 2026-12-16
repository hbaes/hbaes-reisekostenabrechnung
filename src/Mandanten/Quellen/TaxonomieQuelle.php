<?php
/**
 * Quelle „Taxonomie“: Begriffe einer registrierten Taxonomie (z. B. Kategorien).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten\Quellen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Begriffe einer Taxonomie als Einträge (Schlüssel = Term-ID). Begriffe haben keine Benutzer als Mitglieder, die
 * Quelle taugt deshalb nur zum Übernehmen von Mandanten, nicht für das Rollen-Mapping.
 */
final class TaxonomieQuelle implements Quelle {

	/** Präfix der Kennung. */
	public const PRAEFIX = 'taxonomie:';

	/**
	 * Konstruktor.
	 *
	 * @param string $taxonomie Name der Taxonomie.
	 */
	public function __construct( private readonly string $taxonomie ) {}

	/**
	 * Kennung der Quelle.
	 *
	 * @return string
	 */
	public function kennung(): string {
		return self::PRAEFIX . $this->taxonomie;
	}

	/**
	 * Anzeigename: „Taxonomie: <Name> (<Inhaltstyp>)“.
	 *
	 * @return string
	 */
	public function name(): string {
		$objekt = get_taxonomy( $this->taxonomie );
		$name   = $objekt ? (string) $objekt->labels->name : $this->taxonomie;

		/* translators: 1: Name der Taxonomie, 2: technischer Name. */
		return sprintf( __( 'Taxonomie: %1$s (%2$s)', 'hbaes-reisekostenabrechnung' ), $name, $this->taxonomie );
	}

	/**
	 * Begriffe: Term-ID => Name (auch leere Begriffe).
	 *
	 * @return array<string, string>
	 */
	public function eintraege(): array {
		$begriffe = get_terms(
			array(
				'taxonomy'   => $this->taxonomie,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);

		$eintraege = array();
		foreach ( is_array( $begriffe ) ? $begriffe : array() as $begriff ) {
			$eintraege[ (string) $begriff->term_id ] = html_entity_decode( (string) $begriff->name, ENT_QUOTES, 'UTF-8' );
		}

		return $eintraege;
	}

	/**
	 * Begriffe haben keine Mitglieder.
	 *
	 * @return bool
	 */
	public function hat_mitglieder(): bool {
		return false;
	}

	/**
	 * Keine Mitglieder.
	 *
	 * @param string $eintrag Term-ID.
	 * @return null
	 */
	public function mitglieder( string $eintrag ): ?array {
		return null;
	}
}
