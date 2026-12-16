<?php
/**
 * Einträge je Seite für alle Tabellen (Einstellung unter „Ansicht anpassen“).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use WP_Screen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eine Zahl je Benutzer (User-Meta), gilt für alle Reisekosten-Tabellen im Backend und in den Blöcken. Serverseitig
 * blättern Protokoll, Übersicht und Archiv, die übrigen Tabellen blättern im Browser (`data-pro-seite`,
 * admin/js/tabellenfilter.js).
 */
final class Seitenweise {

	/**
	 * User-Meta und Name der Bildschirm-Option.
	 */
	public const OPTION = 'hbaes_reisekosten_pro_seite';

	/**
	 * Standard, kleinster und größter Wert.
	 */
	public const STANDARD = 20;
	public const MINIMUM  = 5;
	public const MAXIMUM  = 500;

	/**
	 * Einträge je Seite eines Benutzers.
	 *
	 * @param int $benutzer_id Benutzer, 0 = aktueller Benutzer.
	 * @return int
	 */
	public static function pro_seite( int $benutzer_id = 0 ): int {
		$benutzer_id = $benutzer_id > 0 ? $benutzer_id : get_current_user_id();
		$wert        = $benutzer_id > 0 ? (int) get_user_meta( $benutzer_id, self::OPTION, true ) : 0;

		return $wert > 0 ? self::begrenzen( $wert ) : self::STANDARD;
	}

	/**
	 * Begrenzt einen Wert auf MINIMUM bis MAXIMUM.
	 *
	 * @param int $wert Wert.
	 * @return int
	 */
	public static function begrenzen( int $wert ): int {
		return max( self::MINIMUM, min( self::MAXIMUM, $wert ) );
	}

	/**
	 * Hooks registrieren.
	 */
	public static function registrieren(): void {
		add_action( 'current_screen', array( self::class, 'ansicht_option' ) );
		add_filter( 'set_screen_option_' . self::OPTION, array( self::class, 'speichern' ), 10, 3 );
	}

	/**
	 * Feld „Einträge pro Seite“ unter „Ansicht anpassen“ auf allen Reisekosten-Seiten mit Tabellen.
	 *
	 * @param WP_Screen $screen Aktueller Bildschirm.
	 */
	public static function ansicht_option( WP_Screen $screen ): void {
		// Seiten-Slug aus der Bildschirm-ID (toplevel_page_<slug> bzw. <menü>_page_<slug>), exakt vergleichen.
		$position = strpos( $screen->id, '_page_' );
		$seite    = false === $position ? '' : substr( $screen->id, $position + 6 );
		if ( ! str_starts_with( $seite, Admin::MENU_SLUG ) || in_array( $seite, array( Einstellungen::SEITEN_SLUG, UeberSeite::SEITEN_SLUG ), true ) ) {
			return;
		}

		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Einträge pro Seite (alle Reisekosten-Tabellen)', 'hbaes-reisekostenabrechnung' ),
				'default' => self::STANDARD,
				'option'  => self::OPTION,
			)
		);
	}

	/**
	 * Speichert den Wert aus „Ansicht anpassen“ (WordPress übernimmt nur Optionen, die ein Filter freigibt).
	 *
	 * @param mixed  $status Bisheriger Rückgabewert (false = nicht speichern).
	 * @param string $option Name der Option.
	 * @param mixed  $wert   Eingabe.
	 * @return mixed
	 */
	public static function speichern( mixed $status, string $option, mixed $wert ): mixed {
		return self::OPTION === $option ? self::begrenzen( (int) $wert ) : $status;
	}

	/**
	 * Texte der Seitennavigation für das Skript.
	 *
	 * @param string $handle Handle von admin/js/tabellenfilter.js.
	 */
	public static function texte_einbinden( string $handle ): void {
		$texte = array(
			'navigation' => __( 'Seiten der Tabelle', 'hbaes-reisekostenabrechnung' ),
			/* translators: Marker werden per JavaScript ersetzt. */
			'eintraege'  => __( '{anzahl} Einträge', 'hbaes-reisekostenabrechnung' ),
			/* translators: Marker werden per JavaScript ersetzt. */
			'seite'      => __( 'Seite {seite} von {seiten}', 'hbaes-reisekostenabrechnung' ),
			'erste'      => __( 'Erste Seite', 'hbaes-reisekostenabrechnung' ),
			'zurueck'    => __( 'Vorherige Seite', 'hbaes-reisekostenabrechnung' ),
			'weiter'     => __( 'Nächste Seite', 'hbaes-reisekostenabrechnung' ),
			'letzte'     => __( 'Letzte Seite', 'hbaes-reisekostenabrechnung' ),
		);
		wp_add_inline_script( $handle, 'window.hbaesRkTabellenTexte = ' . wp_json_encode( $texte ) . ';', 'before' );
	}
}
