<?php
/**
 * Anbindung an das Plugin „Members“ (Rollen- und Rechteverwaltung).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Integration;

use Hbaes\Reisekosten\Mandanten\MandantRepository;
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

	/** Name der Rechte- und Rollengruppe in Members (Rechte für alle Mandanten). */
	public const GRUPPE = 'hbaes-reisekosten';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param MandantRepository $mandanten Mandanten (je Mandant eine Rechtegruppe).
	 */
	public function __construct(
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Name der Rechtegruppe eines Mandanten.
	 *
	 * @param int $mandant Mandanten-ID.
	 * @return string
	 */
	public static function gruppe( int $mandant ): string {
		return self::GRUPPE . '-m' . $mandant;
	}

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
				'label'      => __( 'Reisekosten (alle Mandanten)', 'hbaes-reisekostenabrechnung' ),
				'icon'       => 'dashicons-car',
				'priority'   => 30,
				'diff_added' => true,
				// Ausdrücklich mitgeben: Members registriert Gruppen und Rechte im selben Hook (init, 95).
				'caps'       => array_keys( Rollen::rechte_bezeichnungen() ),
			)
		);

		foreach ( $this->mandanten->alle() as $id => $mandant ) {
			members_register_cap_group(
				self::gruppe( (int) $id ),
				array(
					/* translators: %s: Name des Mandanten. */
					'label'      => sprintf( __( 'Reisekosten-Rechte %s', 'hbaes-reisekostenabrechnung' ), (string) $mandant->name ),
					'icon'       => 'dashicons-car',
					'priority'   => 31,
					'diff_added' => true,
					'caps'       => array_keys( Rollen::mandanten_rechte( (int) $id, (string) $mandant->name ) ),
				)
			);
		}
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

		foreach ( $this->mandanten->alle() as $id => $mandant ) {
			foreach ( Rollen::mandanten_rechte( (int) $id, (string) $mandant->name ) as $cap => $bezeichnung ) {
				members_register_cap(
					$cap,
					array(
						'label' => $bezeichnung,
						'group' => self::gruppe( (int) $id ),
					)
				);
			}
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
				'roles'       => $this->rollen(),
			)
		);
	}

	/**
	 * Alle Rollen des Plugins: global und je Mandant.
	 *
	 * @return string[]
	 */
	private function rollen(): array {
		$rollen = array_keys( Rollen::rollen() );
		foreach ( array_keys( $this->mandanten->alle() ) as $id ) {
			foreach ( Rollen::ARTEN as $art ) {
				$rollen[] = Rollen::rolle( $art, (int) $id );
			}
		}

		return $rollen;
	}
}
