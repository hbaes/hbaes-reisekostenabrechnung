<?php
/**
 * Anbindung an das Plugin „Members“ (Rollen- und Rechteverwaltung).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Integration;

use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zeigt die Rechte und Rollen der Reisekostenabrechnung im Rollen-Editor von Members als eigene Gruppe „Reisekosten“.
 *
 * Members ist über „Requires Plugins: members“ Pflicht. Die Hooks feuert nur Members selbst (bei init, Priorität 95),
 * deshalb sind dessen Funktionen beim Aufruf vorhanden. Zur Sicherheit wird trotzdem geprüft.
 */
final class Members {

	/** Name der Rechte- und Rollengruppe in Members. */
	public const GRUPPE = 'hbaes-reisekosten';

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'members_register_cap_groups', array( $this, 'rechtegruppe_registrieren' ) );
		add_action( 'members_register_caps', array( $this, 'rechte_registrieren' ) );
		add_action( 'members_register_role_groups', array( $this, 'rollengruppe_registrieren' ) );
	}

	/**
	 * Gruppe „Reisekosten“ im Reiter-Menü des Rollen-Editors.
	 */
	public function rechtegruppe_registrieren(): void {
		if ( ! function_exists( 'members_register_cap_group' ) ) {
			return;
		}

		members_register_cap_group(
			self::GRUPPE,
			array(
				'label'      => __( 'Reisekosten', 'hbaes-reisekostenabrechnung' ),
				'icon'       => 'dashicons-car',
				'priority'   => 30,
				'diff_added' => true,
				// Ausdrücklich mitgeben: Members registriert Gruppen und Rechte im selben Hook (init, 95).
				'caps'       => array_keys( Rollen::rechte_bezeichnungen() ),
			)
		);
	}

	/**
	 * Rechte mit deutscher Bezeichnung.
	 */
	public function rechte_registrieren(): void {
		if ( ! function_exists( 'members_register_cap' ) ) {
			return;
		}

		foreach ( Rollen::rechte_bezeichnungen() as $cap => $bezeichnung ) {
			members_register_cap(
				$cap,
				array(
					'label' => $bezeichnung,
					'group' => self::GRUPPE,
				)
			);
		}
	}

	/**
	 * Rollengruppe „Reisekosten“ in der Rollenliste von Members.
	 */
	public function rollengruppe_registrieren(): void {
		if ( ! function_exists( 'members_register_role_group' ) ) {
			return;
		}

		members_register_role_group(
			self::GRUPPE,
			array(
				'label'       => __( 'Reisekosten', 'hbaes-reisekostenabrechnung' ),
				/* translators: %s: Anzahl Rollen. */
				'label_count' => _n_noop( 'Reisekosten %s', 'Reisekosten %s', 'hbaes-reisekostenabrechnung' ),
				'roles'       => array_keys( Rollen::rollen() ),
			)
		);
	}
}
