<?php
/**
 * Rechtegruppen Nutzer, Genehmiger, Abrechnung, Reisekosten-Admin und Supervisor.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Rechte;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rechtegruppen Nutzer, Genehmiger, Abrechnung, Reisekosten-Admin und Supervisor.
 */
final class Rollen {

	/** Eigene Reisekostenabrechnungen erfassen und einreichen. */
	public const CAP_ERFASSEN = 'hbaes_rk_erfassen';

	/** Eingereichte Abrechnungen anderer genehmigen oder ablehnen. */
	public const CAP_GENEHMIGEN = 'hbaes_rk_genehmigen';

	/** Genehmigte Abrechnungen als erstattet markieren. */
	public const CAP_ERSTATTEN = 'hbaes_rk_erstatten';

	/** Plugin-Einstellungen (z. B. Pauschalen) verwalten. */
	public const CAP_VERWALTEN = 'hbaes_rk_verwalten';

	/**
	 * Vier-Augen-Prinzip aufheben: eigene Reisen genehmigen, ablehnen und erstatten.
	 *
	 * Gehört nicht zu den Rechten, die WordPress-Administratoren automatisch bekommen.
	 */
	public const CAP_VIER_AUGEN_AUFHEBEN = 'hbaes_rk_vier_augen_aufheben';

	public const ROLLE_NUTZER = 'hbaes_rk_nutzer';

	public const ROLLE_GENEHMIGER = 'hbaes_rk_genehmiger';

	public const ROLLE_ABRECHNUNG = 'hbaes_rk_abrechnung';

	public const ROLLE_ADMIN = 'hbaes_rk_admin';

	public const ROLLE_SUPERVISOR = 'hbaes_rk_supervisor';

	/**
	 * Rollendefinitionen: Slug => Anzeigename und Capabilities.
	 *
	 * @return array<string, array{name: string, caps: array<string, bool>}>
	 */
	public static function rollen(): array {
		return array(
			self::ROLLE_NUTZER     => array(
				'name' => 'Reisekosten: Nutzer',
				'caps' => array(
					'read'             => true,
					self::CAP_ERFASSEN => true,
				),
			),
			self::ROLLE_GENEHMIGER => array(
				'name' => 'Reisekosten: Genehmiger',
				'caps' => array(
					'read'               => true,
					self::CAP_ERFASSEN   => true,
					self::CAP_GENEHMIGEN => true,
				),
			),
			self::ROLLE_ABRECHNUNG => array(
				'name' => 'Reisekosten: Abrechnung',
				'caps' => array(
					'read'              => true,
					self::CAP_ERFASSEN  => true,
					self::CAP_ERSTATTEN => true,
				),
			),
			// Pflegt die Grundeinstellungen; bewusst ohne Genehmigen/Erstatten (Funktionstrennung).
			self::ROLLE_ADMIN      => array(
				'name' => 'Reisekosten: Admin',
				'caps' => array(
					'read'              => true,
					self::CAP_ERFASSEN  => true,
					self::CAP_VERWALTEN => true,
				),
			),
			// Darf den ganzen Ablauf allein erledigen, auch bei eigenen Reisen (ohne Vier-Augen-Prinzip).
			self::ROLLE_SUPERVISOR => array(
				'name' => 'Reisekosten: Supervisor',
				'caps' => array(
					'read'                        => true,
					self::CAP_ERFASSEN            => true,
					self::CAP_GENEHMIGEN          => true,
					self::CAP_ERSTATTEN           => true,
					self::CAP_VIER_AUGEN_AUFHEBEN => true,
				),
			),
		);
	}

	/**
	 * Alle Capabilities des Plugins mit deutscher Bezeichnung (z. B. für den Rollen-Editor von Members).
	 *
	 * @return array<string, string> Capability => Bezeichnung.
	 */
	public static function rechte_bezeichnungen(): array {
		return array(
			self::CAP_ERFASSEN            => 'Reisekosten erfassen und einreichen',
			self::CAP_GENEHMIGEN          => 'Reisekosten genehmigen oder ablehnen',
			self::CAP_ERSTATTEN           => 'Reisekosten als erstattet markieren',
			self::CAP_VERWALTEN           => 'Reisekosten verwalten (Einstellungen, Papierkorb, Archiv öffnen)',
			self::CAP_VIER_AUGEN_AUFHEBEN => 'Vier-Augen-Prinzip aufheben (eigene Reisen freigeben)',
		);
	}

	/**
	 * Plugin-Capabilities, die WordPress-Administratoren automatisch bekommen (ohne Vier-Augen-Ausnahme).
	 *
	 * @return string[]
	 */
	public static function alle_caps(): array {
		return array( self::CAP_ERFASSEN, self::CAP_GENEHMIGEN, self::CAP_ERSTATTEN, self::CAP_VERWALTEN );
	}

	/**
	 * Legt Rollen an bzw. ergänzt fehlende Capabilities. Bestehende Anpassungen bleiben erhalten.
	 */
	public function einrichten(): void {
		foreach ( self::rollen() as $slug => $definition ) {
			$rolle = get_role( $slug );

			if ( null === $rolle ) {
				add_role( $slug, $definition['name'], $definition['caps'] );
				continue;
			}

			foreach ( $definition['caps'] as $cap => $erlaubt ) {
				if ( $erlaubt && ! $rolle->has_cap( $cap ) ) {
					$rolle->add_cap( $cap );
				}
			}
		}

		// Administratoren dürfen alles.
		$admin = get_role( 'administrator' );
		if ( null !== $admin ) {
			foreach ( self::alle_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Entfernt Rollen und Capabilities (nur bei Deinstallation).
	 */
	public function entfernen(): void {
		foreach ( array_keys( self::rollen() ) as $slug ) {
			remove_role( $slug );
		}

		$admin = get_role( 'administrator' );
		if ( null !== $admin ) {
			foreach ( array_merge( self::alle_caps(), array( self::CAP_VIER_AUGEN_AUFHEBEN ) ) as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
	}
}
