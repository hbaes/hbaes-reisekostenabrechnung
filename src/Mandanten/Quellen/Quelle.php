<?php
/**
 * Schnittstelle einer Quelle, aus der Mandanten übernommen und Rollen zugeordnet werden.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten\Quellen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eine Quelle liefert Einträge (z. B. Azure-Gruppen, Rollen, Begriffe einer Taxonomie). Hat sie Mitglieder, kann das
 * Rollen-Mapping deren Benutzer den Rollen eines Mandanten zuordnen.
 *
 * Eigene Quellen meldet ein anderes Plugin über den Filter `hbaes_reisekosten_mandanten_quellen` an (Array Kennung =>
 * Quelle).
 */
interface Quelle {

	/**
	 * Eindeutige Kennung der Quelle (Kleinbuchstaben, Ziffern, `_`, `-`, `:`), z. B. `azure` oder `taxonomie:category`.
	 *
	 * @return string
	 */
	public function kennung(): string;

	/**
	 * Anzeigename, z. B. „Azure-Gruppen“.
	 *
	 * @return string
	 */
	public function name(): string;

	/**
	 * Einträge der Quelle: Schlüssel => Anzeigename, nach Namen sortiert.
	 *
	 * @return array<string, string>
	 */
	public function eintraege(): array;

	/**
	 * Hat die Quelle Mitglieder (nur dann taugt sie für das Rollen-Mapping)?
	 *
	 * @return bool
	 */
	public function hat_mitglieder(): bool;

	/**
	 * Benutzer-IDs der Mitglieder eines Eintrags. null heißt „unbekannt“ (Quelle ohne Mitglieder, Eintrag fehlt,
	 * Fehler): Dann entzieht der Abgleich in diesem Mandanten nichts.
	 *
	 * @param string $eintrag Schlüssel des Eintrags.
	 * @return int[]|null
	 */
	public function mitglieder( string $eintrag ): ?array;
}
