<?php
/**
 * Quelle „WordPress-Rollen“ bzw. „Azure-Gruppen“ (Rollen `azure_…` aus dem Plugin Azure-Sync).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Mandanten\Quellen;

use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rollen als Quelle, Mitglieder sind die Benutzer mit der Rolle.
 *
 * Azure-Sync legt jede Entra-Gruppe als Rolle `azure_<Objekt-ID>` mit dem Namen „Azure: …“ an. Diese Rollen bilden die
 * Quelle „Azure-Gruppen“, alle übrigen (ohne Administrator und ohne die Reisekosten-Rollen) die Quelle
 * „WordPress-Rollen“. Das Plugin Azure-Sync wird dafür nicht aufgerufen, gelesen werden nur die Rollen.
 */
final class RollenQuelle implements Quelle {

	/** Präfix der Rollen aus Azure-Sync. */
	public const AZURE_PRAEFIX = 'azure_';

	/** Präfix im Anzeigenamen der Azure-Rollen. */
	private const AZURE_NAME = 'Azure: ';

	/**
	 * Konstruktor.
	 *
	 * @param bool $azure true = nur Azure-Gruppen, false = alle anderen Rollen.
	 */
	public function __construct( private readonly bool $azure ) {}

	/**
	 * Kennung der Quelle.
	 *
	 * @return string
	 */
	public function kennung(): string {
		return $this->azure ? 'azure' : 'rollen';
	}

	/**
	 * Anzeigename.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->azure ? __( 'Azure-Gruppen', 'hbaes-reisekostenabrechnung' ) : __( 'WordPress-Rollen', 'hbaes-reisekostenabrechnung' );
	}

	/**
	 * Rollen der Quelle: Slug => Name (bei Azure ohne „Azure: “).
	 *
	 * @return array<string, string>
	 */
	public function eintraege(): array {
		$eintraege = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$slug = (string) $slug;
			if ( ! $this->gehoert_dazu( $slug ) ) {
				continue;
			}
			$name = translate_user_role( (string) $name );
			if ( $this->azure && str_starts_with( $name, self::AZURE_NAME ) ) {
				$name = substr( $name, strlen( self::AZURE_NAME ) );
			}
			$eintraege[ $slug ] = $name;
		}
		natcasesort( $eintraege );

		return $eintraege;
	}

	/**
	 * Rollen haben Mitglieder.
	 *
	 * @return bool
	 */
	public function hat_mitglieder(): bool {
		return true;
	}

	/**
	 * Benutzer mit der Rolle; null, wenn es die Rolle (nicht mehr) gibt.
	 *
	 * @param string $eintrag Rollen-Slug.
	 * @return int[]|null
	 */
	public function mitglieder( string $eintrag ): ?array {
		if ( ! $this->gehoert_dazu( $eintrag ) || null === get_role( $eintrag ) ) {
			return null;
		}

		return array_map(
			'intval',
			get_users(
				array(
					'role'   => $eintrag,
					'fields' => 'ID',
				)
			)
		);
	}

	/**
	 * Gehört die Rolle zu dieser Quelle?
	 *
	 * @param string $slug Rollen-Slug.
	 * @return bool
	 */
	private function gehoert_dazu( string $slug ): bool {
		$azure = str_starts_with( $slug, self::AZURE_PRAEFIX );
		if ( $this->azure ) {
			return $azure;
		}

		return ! $azure && 'administrator' !== $slug && ! str_starts_with( $slug, Rollen::PRAEFIX );
	}
}
