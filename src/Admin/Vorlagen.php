<?php
/**
 * Einbinden von HTML-Vorlagen aus templates/admin/.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use RuntimeException;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bindet eine Vorlage im Kontext der Seite ein: $this ist die Seite (Hilfsmethoden wie url(), geld()),
 * die übergebenen Daten stehen als lokale Variablen zur Verfügung.
 */
trait Vorlagen {

	/**
	 * Gibt eine Vorlage aus.
	 *
	 * @param string               $__vorlage Name relativ zu templates/admin/, ohne .php (z. B. 'reisen-seite/detail').
	 * @param array<string, mixed> $__daten   Variablen für die Vorlage (meist get_defined_vars()).
	 * @throws RuntimeException Wenn die Vorlage fehlt.
	 */
	protected function vorlage( string $__vorlage, array $__daten = array() ): void {
		$__datei = HBAES_REISEKOSTEN_DIR . 'templates/admin/' . $__vorlage . '.php';
		if ( ! preg_match( '#^[a-z0-9\-/]+$#', $__vorlage ) || ! is_file( $__datei ) ) {
			throw new RuntimeException( 'Vorlage nicht gefunden: ' . $__vorlage ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Bewusst: Vorlagen arbeiten mit lokalen Variablen.
		extract( $__daten, EXTR_SKIP );
		unset( $__daten );

		include $__datei;
	}
}
