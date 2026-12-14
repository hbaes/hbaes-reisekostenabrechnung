<?php
/**
 * Rollen und Rechte je Mandant sowie die globale Rolle „Reisekosten: Admin (alle Mandanten)“.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Rechte;

use Hbaes\Reisekosten\Mandanten\MandantRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rollen und Rechte je Mandant sowie die globale Rolle „Reisekosten: Admin (alle Mandanten)“.
 *
 * Jedes fachliche Recht gibt es zweimal:
 *  - je Mandant mit fester Kennung, z. B. hbaes_rk_m2_erfassen (cap()). Die Kennung bleibt beim Umbenennen gleich,
 *    der Name des Mandanten steht nur in den Bezeichnungen.
 *  - ohne Kennung (CAP_*), gültig in **allen** Mandanten. Gespeichert haben es nur WordPress-Administratoren und die
 *    globale Admin-Rolle. Zur Laufzeit gibt Kontext::rechte_im_mandanten() es zusätzlich jedem, der das Recht im
 *    aktiven Mandanten hat – deshalb funktionieren current_user_can( CAP_* ) und Menüs ohne Mandantenkennung.
 * Rechte zu einer bestimmten Reise prüft Berechtigungen::kann() gegen den Mandanten der Reise.
 */
final class Rollen {

	/** Eigene Reisekostenabrechnungen erfassen und einreichen. */
	public const CAP_ERFASSEN = 'hbaes_rk_erfassen';

	/** Eingereichte Abrechnungen anderer genehmigen oder ablehnen. */
	public const CAP_GENEHMIGEN = 'hbaes_rk_genehmigen';

	/** Genehmigte Abrechnungen als erstattet markieren. */
	public const CAP_ERSTATTEN = 'hbaes_rk_erstatten';

	/** Einstellungen, Papierkorb, Protokoll und Archivjahr öffnen. */
	public const CAP_VERWALTEN = 'hbaes_rk_verwalten';

	/**
	 * Vier-Augen-Prinzip aufheben: eigene Reisen genehmigen, ablehnen und erstatten.
	 *
	 * Gehört nicht zu den Rechten, die WordPress-Administratoren automatisch bekommen.
	 */
	public const CAP_VIER_AUGEN_AUFHEBEN = 'hbaes_rk_vier_augen_aufheben';

	/** Mandanten anlegen, umbenennen, löschen und Benutzer den Mandanten-Rollen zuordnen (nur global). */
	public const CAP_MANDANTEN = 'hbaes_rk_mandanten_verwalten';

	/** Rechte, die es je Mandant gibt. */
	public const MANDANTEN_CAPS = array( self::CAP_ERFASSEN, self::CAP_GENEHMIGEN, self::CAP_ERSTATTEN, self::CAP_VERWALTEN, self::CAP_VIER_AUGEN_AUFHEBEN );

	/** Präfix aller Rollen und Rechte des Plugins. */
	public const PRAEFIX = 'hbaes_rk_';

	/** Globale Rolle: Admin über alle Mandanten. */
	public const ROLLE_ADMIN = 'hbaes_rk_admin';

	/** Rollen des Mandanten „Standard“ (Kennungen aus der Zeit vor den Mandanten, siehe rolle()). */
	public const ROLLE_NUTZER = 'hbaes_rk_nutzer';

	public const ROLLE_GENEHMIGER = 'hbaes_rk_genehmiger';

	public const ROLLE_ABRECHNUNG = 'hbaes_rk_abrechnung';

	public const ROLLE_SUPERVISOR = 'hbaes_rk_supervisor';

	/** Rollenarten je Mandant. */
	public const ARTEN = array( 'nutzer', 'genehmiger', 'abrechnung', 'admin', 'supervisor' );

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param MandantRepository $mandanten Mandanten.
	 */
	public function __construct(
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Recht in einem Mandanten, z. B. cap( CAP_ERFASSEN, 2 ) = hbaes_rk_m2_erfassen.
	 *
	 * @param string $cap     Recht ohne Kennung (CAP_*).
	 * @param int    $mandant Mandanten-ID.
	 * @return string
	 */
	public static function cap( string $cap, int $mandant ): string {
		return self::PRAEFIX . 'm' . $mandant . '_' . substr( $cap, strlen( self::PRAEFIX ) );
	}

	/**
	 * Rolle einer Art in einem Mandanten. Der Mandant „Standard“ (1) behält die Kennungen von vor 2.0
	 * (hbaes_rk_nutzer …), nur sein Admin heißt hbaes_rk_m1_admin, weil hbaes_rk_admin die globale Rolle ist.
	 *
	 * @param string $art     nutzer, genehmiger, abrechnung, admin oder supervisor.
	 * @param int    $mandant Mandanten-ID.
	 * @return string
	 */
	public static function rolle( string $art, int $mandant ): string {
		if ( MandantRepository::STANDARD === $mandant && 'admin' !== $art ) {
			return self::PRAEFIX . $art;
		}

		return self::PRAEFIX . 'm' . $mandant . '_' . $art;
	}

	/**
	 * Bezeichnungen der Rollenarten.
	 *
	 * @return array<string, string>
	 */
	public static function art_namen(): array {
		return array(
			'nutzer'     => __( 'Nutzer', 'hbaes-reisekostenabrechnung' ),
			'genehmiger' => __( 'Genehmiger', 'hbaes-reisekostenabrechnung' ),
			'abrechnung' => __( 'Abrechnung', 'hbaes-reisekostenabrechnung' ),
			'admin'      => __( 'Admin', 'hbaes-reisekostenabrechnung' ),
			'supervisor' => __( 'Supervisor', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * Rechte (ohne Kennung) je Rollenart.
	 *
	 * @param string $art Rollenart.
	 * @return string[]
	 */
	public static function art_rechte( string $art ): array {
		return array(
			'nutzer'     => array( self::CAP_ERFASSEN ),
			'genehmiger' => array( self::CAP_ERFASSEN, self::CAP_GENEHMIGEN ),
			'abrechnung' => array( self::CAP_ERFASSEN, self::CAP_ERSTATTEN ),
			// Pflegt die Einstellungen des Mandanten; bewusst ohne Genehmigen/Erstatten (Funktionstrennung).
			'admin'      => array( self::CAP_ERFASSEN, self::CAP_VERWALTEN ),
			// Darf den ganzen Ablauf allein erledigen, auch bei eigenen Reisen (ohne Vier-Augen-Prinzip).
			'supervisor' => array( self::CAP_ERFASSEN, self::CAP_GENEHMIGEN, self::CAP_ERSTATTEN, self::CAP_VIER_AUGEN_AUFHEBEN ),
		)[ $art ] ?? array();
	}

	/**
	 * Rollendefinitionen eines Mandanten: Kennung => Name und Rechte.
	 *
	 * @param int    $mandant Mandanten-ID.
	 * @param string $name    Name des Mandanten.
	 * @return array<string, array{name: string, art: string, caps: array<string, bool>}>
	 */
	public static function mandanten_rollen( int $mandant, string $name ): array {
		$rollen = array();

		foreach ( self::art_namen() as $art => $art_name ) {
			$caps = array( 'read' => true );
			foreach ( self::art_rechte( $art ) as $cap ) {
				$caps[ self::cap( $cap, $mandant ) ] = true;
			}

			$rollen[ self::rolle( $art, $mandant ) ] = array(
				'name' => sprintf( 'Reisekosten %s: %s', $name, $art_name ),
				'art'  => $art,
				'caps' => $caps,
			);
		}

		return $rollen;
	}

	/**
	 * Globale Rollen (unabhängig von Mandanten).
	 *
	 * @return array<string, array{name: string, caps: array<string, bool>}>
	 */
	public static function rollen(): array {
		return array(
			self::ROLLE_ADMIN => array(
				'name' => 'Reisekosten: Admin (alle Mandanten)',
				'caps' => array(
					'read'              => true,
					self::CAP_ERFASSEN  => true,
					self::CAP_VERWALTEN => true,
					self::CAP_MANDANTEN => true,
				),
			),
		);
	}

	/**
	 * Gehört die Rolle zum Plugin (global oder Mandant)?
	 *
	 * @param string $rolle Rollen-Kennung.
	 * @return bool
	 */
	public static function ist_eigene_rolle( string $rolle ): bool {
		return str_starts_with( $rolle, self::PRAEFIX );
	}

	/**
	 * Bezeichnungen der Rechte ohne Kennung (gelten in allen Mandanten).
	 *
	 * @return array<string, string> Capability => Bezeichnung.
	 */
	public static function rechte_bezeichnungen(): array {
		return array(
			self::CAP_ERFASSEN            => 'Reisekosten erfassen und einreichen (alle Mandanten)',
			self::CAP_GENEHMIGEN          => 'Reisekosten genehmigen oder ablehnen (alle Mandanten)',
			self::CAP_ERSTATTEN           => 'Reisekosten als erstattet markieren (alle Mandanten)',
			self::CAP_VERWALTEN           => 'Reisekosten verwalten: Einstellungen, Papierkorb, Archiv öffnen (alle Mandanten)',
			self::CAP_VIER_AUGEN_AUFHEBEN => 'Vier-Augen-Prinzip aufheben (alle Mandanten)',
			self::CAP_MANDANTEN           => 'Mandanten verwalten und Benutzer zuordnen',
		);
	}

	/**
	 * Bezeichnungen der Rechte eines Mandanten.
	 *
	 * @param int    $mandant Mandanten-ID.
	 * @param string $name    Name des Mandanten.
	 * @return array<string, string> Capability => Bezeichnung.
	 */
	public static function mandanten_rechte( int $mandant, string $name ): array {
		$texte = array(
			self::CAP_ERFASSEN            => 'erfassen und einreichen',
			self::CAP_GENEHMIGEN          => 'genehmigen oder ablehnen',
			self::CAP_ERSTATTEN           => 'als erstattet markieren',
			self::CAP_VERWALTEN           => 'verwalten (Einstellungen, Papierkorb, Archiv öffnen)',
			self::CAP_VIER_AUGEN_AUFHEBEN => 'Vier-Augen-Prinzip aufheben',
		);

		$rechte = array();
		foreach ( $texte as $cap => $text ) {
			$rechte[ self::cap( $cap, $mandant ) ] = sprintf( 'Reisekosten %s: %s', $name, $text );
		}

		return $rechte;
	}

	/**
	 * Rechte, die WordPress-Administratoren automatisch bekommen (in allen Mandanten, ohne Vier-Augen-Ausnahme).
	 *
	 * @return string[]
	 */
	public static function alle_caps(): array {
		return array( self::CAP_ERFASSEN, self::CAP_GENEHMIGEN, self::CAP_ERSTATTEN, self::CAP_VERWALTEN, self::CAP_MANDANTEN );
	}

	/**
	 * Legt die globale Rolle und die Rollen aller Mandanten an, gleicht Namen und Rechte an.
	 *
	 * Fehlende Rechte werden ergänzt, Rechte ohne Kennung aus Mandanten-Rollen entfernt (Rollen von vor 2.0 hatten sie).
	 * Weitere Anpassungen (z. B. per Members) bleiben erhalten.
	 */
	public function einrichten(): void {
		foreach ( self::rollen() as $slug => $definition ) {
			$this->rolle_angleichen( $slug, $definition['name'], $definition['caps'], array() );
		}

		foreach ( $this->mandanten->alle() as $mandant ) {
			$this->mandant_einrichten( (int) $mandant->id, (string) $mandant->name );
		}

		// Administratoren dürfen alles in allen Mandanten.
		$admin = get_role( 'administrator' );
		if ( null !== $admin ) {
			foreach ( self::alle_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Rollen eines Mandanten anlegen bzw. Name und Rechte angleichen (auch nach dem Umbenennen).
	 *
	 * @param int    $mandant Mandanten-ID.
	 * @param string $name    Name des Mandanten.
	 */
	public function mandant_einrichten( int $mandant, string $name ): void {
		foreach ( self::mandanten_rollen( $mandant, $name ) as $slug => $definition ) {
			$this->rolle_angleichen( $slug, $definition['name'], $definition['caps'], self::MANDANTEN_CAPS );
		}
	}

	/**
	 * Entfernt die Rollen eines Mandanten (beim Löschen des Mandanten).
	 *
	 * @param int $mandant Mandanten-ID.
	 */
	public function mandant_entfernen( int $mandant ): void {
		foreach ( self::ARTEN as $art ) {
			remove_role( self::rolle( $art, $mandant ) );
		}
	}

	/**
	 * Entfernt alle Rollen und Rechte des Plugins (nur bei Deinstallation).
	 */
	public function entfernen(): void {
		foreach ( array_keys( wp_roles()->roles ) as $slug ) {
			if ( self::ist_eigene_rolle( (string) $slug ) ) {
				remove_role( (string) $slug );
			}
		}

		$admin = get_role( 'administrator' );
		if ( null !== $admin ) {
			foreach ( array_merge( self::alle_caps(), array( self::CAP_VIER_AUGEN_AUFHEBEN ) ) as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
	}

	/**
	 * Legt eine Rolle an oder gleicht Namen und Rechte an.
	 *
	 * @param string               $slug        Rollen-Kennung.
	 * @param string               $name        Anzeigename.
	 * @param array<string, bool>  $caps        Benötigte Rechte.
	 * @param string[]             $verboten    Rechte, die die Rolle nicht haben darf (Rechte ohne Kennung).
	 */
	private function rolle_angleichen( string $slug, string $name, array $caps, array $verboten ): void {
		$rolle = get_role( $slug );

		if ( null === $rolle ) {
			add_role( $slug, $name, $caps );
			return;
		}

		foreach ( $caps as $cap => $erlaubt ) {
			if ( $erlaubt && ! $rolle->has_cap( $cap ) ) {
				$rolle->add_cap( $cap );
			}
		}
		foreach ( $verboten as $cap ) {
			if ( isset( $rolle->capabilities[ $cap ] ) ) {
				$rolle->remove_cap( $cap );
			}
		}

		$rollen = wp_roles();
		if ( isset( $rollen->roles[ $slug ] ) && $rollen->roles[ $slug ]['name'] !== $name ) {
			$rollen->roles[ $slug ]['name'] = $name;
			$rollen->role_names[ $slug ]    = $name;
			if ( $rollen->use_db ) {
				update_option( $rollen->role_key, $rollen->roles );
			}
		}
	}
}
