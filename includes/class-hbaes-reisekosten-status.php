<?php
/**
 * Status-Workflow einer Reisekostenabrechnung.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status, erlaubte Übergänge und Bearbeitungssperre.
 *
 * Ablauf: entwurf → eingereicht → genehmigt | abgelehnt; genehmigt → erstattet.
 * Zurückziehen: eingereicht → entwurf (nur Ersteller, nur vor der Entscheidung).
 * Bearbeitet werden kann nur im Entwurf; ab „eingereicht“ ist die Reise gesperrt.
 */
final class Hbaes_Reisekosten_Status {

	public const ENTWURF     = 'entwurf';
	public const EINGEREICHT = 'eingereicht';
	public const GENEHMIGT   = 'genehmigt';
	public const ABGELEHNT   = 'abgelehnt';
	public const ERSTATTET   = 'erstattet';

	/**
	 * Erlaubte Übergänge: alter Status => [ neuer Status => benötigte Capability ].
	 */
	private const UEBERGAENGE = array(
		self::ENTWURF     => array(
			self::EINGEREICHT => Hbaes_Reisekosten_Rollen::CAP_ERFASSEN,
		),
		self::EINGEREICHT => array(
			self::ENTWURF   => Hbaes_Reisekosten_Rollen::CAP_ERFASSEN, // Zurückziehen.
			self::GENEHMIGT => Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN,
			self::ABGELEHNT => Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN,
		),
		self::GENEHMIGT   => array(
			self::ERSTATTET => Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN,
		),
	);

	/**
	 * Status, in denen die Reise (und ihre Positionen) noch geändert werden darf.
	 */
	private const BEARBEITBAR = array( self::ENTWURF );

	/**
	 * Anzeigenamen der Status.
	 *
	 * @return array<string, string>
	 */
	public static function bezeichnungen(): array {
		return array(
			self::ENTWURF     => __( 'Entwurf', 'hbaes-reisekostenabrechnung' ),
			self::EINGEREICHT => __( 'Eingereicht', 'hbaes-reisekostenabrechnung' ),
			self::GENEHMIGT   => __( 'Genehmigt', 'hbaes-reisekostenabrechnung' ),
			self::ABGELEHNT   => __( 'Abgelehnt', 'hbaes-reisekostenabrechnung' ),
			self::ERSTATTET   => __( 'Erstattet', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * Prüft, ob ein Status-Wert gültig ist.
	 *
	 * @param string $status Status-Wert.
	 * @return bool
	 */
	public static function ist_gueltig( string $status ): bool {
		return array_key_exists( $status, self::bezeichnungen() );
	}

	/**
	 * Darf eine Reise in diesem Status noch bearbeitet werden?
	 *
	 * @param string $status Status-Wert.
	 * @return bool
	 */
	public static function ist_bearbeitbar( string $status ): bool {
		return in_array( $status, self::BEARBEITBAR, true );
	}

	/**
	 * Darf der Benutzer die Reise bearbeiten? Nur der Ersteller und nur vor der Entscheidung.
	 *
	 * @param object $reise       Datensatz mit benutzer_id und status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return bool
	 */
	public static function darf_bearbeiten( object $reise, int $benutzer_id ): bool {
		return ! self::ist_archiviert( $reise )
			&& (int) $reise->benutzer_id === $benutzer_id
			&& self::ist_bearbeitbar( (string) $reise->status )
			&& user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERFASSEN );
	}

	/**
	 * Darf der Benutzer die Reise (inkl. Belege) ansehen?
	 *
	 * Ersteller: immer. Genehmiger und Reisekosten-Admin: alles außer Entwürfen. Abrechnung: genehmigt und erstattet.
	 * Hbaes_Reisekosten_Reisen::sichtbarkeit_sql() bildet dieselbe Regel in SQL ab – bei Änderungen beide anpassen.
	 *
	 * @param object $reise       Datensatz mit benutzer_id und status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return bool
	 */
	public static function darf_ansehen( object $reise, int $benutzer_id ): bool {
		$status = (string) $reise->status;

		if ( (int) $reise->benutzer_id === $benutzer_id ) {
			return user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERFASSEN );
		}

		if ( self::ENTWURF !== $status && ( user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN ) || user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_VERWALTEN ) ) ) {
			return true;
		}

		return in_array( $status, array( self::GENEHMIGT, self::ERSTATTET ), true )
			&& user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN );
	}

	/**
	 * Darf der Benutzer die Reise in den neuen Status versetzen?
	 *
	 * @param object $reise       Datensatz mit benutzer_id und status.
	 * @param string $neu         Ziel-Status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 * @return bool
	 */
	public static function darf_wechseln( object $reise, string $neu, int $benutzer_id ): bool {
		$alt = (string) $reise->status;

		if ( self::ist_archiviert( $reise ) || ! isset( self::UEBERGAENGE[ $alt ][ $neu ] ) ) {
			return false;
		}

		if ( ! user_can( $benutzer_id, self::UEBERGAENGE[ $alt ][ $neu ] ) ) {
			return false;
		}

		$ist_ersteller = (int) $reise->benutzer_id === $benutzer_id;

		// Einreichen und Zurückziehen darf nur der Ersteller.
		if ( in_array( $neu, array( self::EINGEREICHT, self::ENTWURF ), true ) ) {
			return $ist_ersteller;
		}

		// Vier-Augen-Prinzip: eigene Reisen nicht selbst genehmigen, ablehnen oder erstatten.
		return ! $ist_ersteller;
	}

	/**
	 * Ist die Reise archiviert (Jahresabschluss)? Archivierte Reisen sind schreibgeschützt.
	 *
	 * @param object $reise Datensatz.
	 * @return bool
	 */
	public static function ist_archiviert( object $reise ): bool {
		return ! empty( $reise->archiviert_am );
	}

	/**
	 * Darf der Benutzer die Übersicht aller Reisen und das Archiv sehen?
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public static function darf_uebersicht( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN )
			|| user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN )
			|| user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_VERWALTEN );
	}

	/**
	 * Darf der Benutzer einen Jahresabschluss (Archivierung) auslösen? Abrechnung und Reisekosten-Admin.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public static function darf_archivieren( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN )
			|| user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_VERWALTEN );
	}

	/**
	 * Darf der Benutzer ein Archivjahr wieder öffnen? Nur der Reisekosten-Admin (und WP-Administratoren).
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public static function darf_archiv_oeffnen( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_VERWALTEN );
	}

	/**
	 * Darf der Benutzer den Papierkorb sehen und gelöschte Reisen wiederherstellen? (nur Reisekosten-Admin)
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return bool
	 */
	public static function darf_papierkorb( int $benutzer_id ): bool {
		return user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_VERWALTEN );
	}
}
