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
		return (int) $reise->benutzer_id === $benutzer_id
			&& self::ist_bearbeitbar( (string) $reise->status )
			&& user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_ERFASSEN );
	}

	/**
	 * Darf der Benutzer die Reise (inkl. Belege) ansehen?
	 *
	 * Ersteller: immer. Genehmiger: alles außer Entwürfen. Abrechnung: genehmigt und erstattet.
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

		if ( self::ENTWURF !== $status && user_can( $benutzer_id, Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN ) ) {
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

		if ( ! isset( self::UEBERGAENGE[ $alt ][ $neu ] ) ) {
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

		// Vier-Augen-Prinzip: eigene Reisen nicht selbst genehmigen/ablehnen.
		if ( in_array( $neu, array( self::GENEHMIGT, self::ABGELEHNT ), true ) ) {
			return ! $ist_ersteller;
		}

		return true;
	}
}
