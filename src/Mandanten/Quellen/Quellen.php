<?php
/**
 * Verzeichnis der Quellen für Mandanten und Rollen-Mapping.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten\Quellen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Liefert alle Quellen: Azure-Gruppen, WordPress-Rollen, je Taxonomie eine Quelle, die Textliste und die Quellen
 * anderer Plugins (Filter `hbaes_reisekosten_mandanten_quellen`).
 */
final class Quellen {

	/** Filter für eigene Quellen: Array Kennung => Quelle. */
	public const FILTER = 'hbaes_reisekosten_mandanten_quellen';

	/** Taxonomien, die als Quelle keinen Sinn ergeben. */
	private const OHNE_TAXONOMIEN = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category' );

	/**
	 * Alle Quellen, Kennung => Quelle. Die Textliste ist leer, ihre Einträge kommen mit dem Formular (holen()).
	 *
	 * @return array<string, Quelle>
	 */
	public function alle(): array {
		$quellen = array();
		$liste   = array( new RollenQuelle( true ), new RollenQuelle( false ) );
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'names' ) as $taxonomie ) {
			if ( ! in_array( $taxonomie, self::OHNE_TAXONOMIEN, true ) ) {
				$liste[] = new TaxonomieQuelle( (string) $taxonomie );
			}
		}
		$liste[] = new ListenQuelle();
		foreach ( $liste as $quelle ) {
			$quellen[ $quelle->kennung() ] = $quelle;
		}

		/**
		 * Eigene Quellen für Mandanten und Rollen-Mapping ergänzen oder entfernen.
		 *
		 * @param array<string, Quelle> $quellen Kennung => Quelle.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER ist „hbaes_reisekosten_mandanten_quellen“.
		$gefiltert = apply_filters( self::FILTER, $quellen );

		$quellen = array();
		foreach ( is_array( $gefiltert ) ? $gefiltert : array() as $quelle ) {
			if ( $quelle instanceof Quelle && self::kennung_gueltig( $quelle->kennung() ) ) {
				$quellen[ $quelle->kennung() ] = $quelle;
			}
		}

		return $quellen;
	}

	/**
	 * Eine Quelle; die Textliste mit den Zeilen aus $text.
	 *
	 * @param string $kennung Kennung.
	 * @param string $text    Zeilen der Textliste.
	 * @return Quelle|null
	 */
	public function holen( string $kennung, string $text = '' ): ?Quelle {
		if ( ListenQuelle::KENNUNG === $kennung ) {
			return new ListenQuelle( $text );
		}

		return $this->alle()[ $kennung ] ?? null;
	}

	/**
	 * Quellen mit Mitgliedern (für das Rollen-Mapping).
	 *
	 * @return array<string, Quelle>
	 */
	public function mit_mitgliedern(): array {
		return array_filter( $this->alle(), static fn( Quelle $quelle ): bool => $quelle->hat_mitglieder() );
	}

	/**
	 * Name eines Eintrags („Quelle: Eintrag“) für die Anzeige, auch wenn es ihn nicht mehr gibt.
	 *
	 * @param string $kennung    Kennung der Quelle.
	 * @param string $schluessel Schlüssel des Eintrags.
	 * @return string
	 */
	public function bezeichnung( string $kennung, string $schluessel ): string {
		$quelle = $this->holen( $kennung );
		if ( null === $quelle ) {
			return $kennung . ': ' . $schluessel;
		}
		$eintraege = ListenQuelle::KENNUNG === $kennung ? array() : $quelle->eintraege();

		return $quelle->name() . ': ' . ( $eintraege[ $schluessel ] ?? $schluessel );
	}

	/**
	 * Ist die Kennung gültig?
	 *
	 * @param string $kennung Kennung.
	 * @return bool
	 */
	public static function kennung_gueltig( string $kennung ): bool {
		return (bool) preg_match( '/^[a-z0-9_:-]{1,64}$/', $kennung );
	}
}
