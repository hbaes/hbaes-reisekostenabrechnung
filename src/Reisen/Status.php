<?php
/**
 * Status, erlaubte Übergänge und Bearbeitungssperre (reine Regeln ohne Benutzerbezug).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Rechte\Rollen;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status, erlaubte Übergänge und Bearbeitungssperre (reine Regeln ohne Benutzerbezug).
 *
 * Ablauf: entwurf → eingereicht → genehmigt | abgelehnt; genehmigt → erstattet.
 * Zurückziehen: eingereicht → entwurf (nur Ersteller, nur vor der Entscheidung).
 * Bearbeitet werden kann nur im Entwurf; ab „eingereicht“ ist die Reise gesperrt.
 */
final class Status {

	public const ENTWURF = 'entwurf';

	public const EINGEREICHT = 'eingereicht';

	public const GENEHMIGT = 'genehmigt';

	public const ABGELEHNT = 'abgelehnt';

	public const ERSTATTET = 'erstattet';

	/**
	 * Erlaubte Übergänge: alter Status => [ neuer Status => benötigte Capability ].
	 */
	public const UEBERGAENGE = array(
		self::ENTWURF     => array(
			self::EINGEREICHT => Rollen::CAP_ERFASSEN,
		),
		self::EINGEREICHT => array(
			self::ENTWURF   => Rollen::CAP_ERFASSEN, // Zurückziehen.
			self::GENEHMIGT => Rollen::CAP_GENEHMIGEN,
			self::ABGELEHNT => Rollen::CAP_GENEHMIGEN,
		),
		self::GENEHMIGT   => array(
			self::ERSTATTET => Rollen::CAP_ERSTATTEN,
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
	 * Erfolgsmeldung nach einem Statuswechsel (Formular und REST-API).
	 *
	 * @param string $neu   Neuer Status.
	 * @param string $zweck Reisezweck.
	 * @return string
	 */
	public static function wechsel_meldung( string $neu, string $zweck ): string {
		$texte = array(
			self::EINGEREICHT => __( 'Reise eingereicht.', 'hbaes-reisekostenabrechnung' ),
			self::ENTWURF     => __( 'Reise zurückgezogen – sie kann wieder bearbeitet werden.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			self::GENEHMIGT   => __( 'Reise „%s“ genehmigt.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			self::ABGELEHNT   => __( 'Reise „%s“ abgelehnt.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			self::ERSTATTET   => __( 'Reise „%s“ als erstattet markiert.', 'hbaes-reisekostenabrechnung' ),
		);

		return sprintf( $texte[ $neu ] ?? __( 'Status geändert.', 'hbaes-reisekostenabrechnung' ), $zweck );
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
	 * Ist die Reise archiviert (Jahresabschluss)? Archivierte Reisen sind schreibgeschützt.
	 *
	 * @param object $reise Datensatz.
	 * @return bool
	 */
	public static function ist_archiviert( object $reise ): bool {
		return ! empty( $reise->archiviert_am );
	}

	/**
	 * Hat der Antragsteller selbst genehmigt bzw. abgelehnt (ohne Vier-Augen-Prinzip)?
	 *
	 * @param object $reise Datensatz.
	 * @return bool
	 */
	public static function selbst_entschieden( object $reise ): bool {
		return ! empty( $reise->entschieden_von ) && (int) $reise->entschieden_von === (int) $reise->benutzer_id;
	}

	/**
	 * Hat der Antragsteller selbst erstattet (ohne Vier-Augen-Prinzip)?
	 *
	 * @param object $reise Datensatz.
	 * @return bool
	 */
	public static function selbst_erstattet( object $reise ): bool {
		return ! empty( $reise->erstattet_von ) && (int) $reise->erstattet_von === (int) $reise->benutzer_id;
	}

	/** Zahlungsweg „Sonstiges“: Bemerkung ist dann Pflicht. */
	public const ERSTATTET_AUF_SONSTIGES = 'sonstiges';

	/**
	 * Zahlungswege für „Erstattet auf“ (Wert => Anzeige).
	 *
	 * @return array<string, string>
	 */
	public static function erstattungswege(): array {
		return array(
			'ueberweisung'                => __( 'Überweisung (Konto)', 'hbaes-reisekostenabrechnung' ),
			'bar'                         => __( 'Bar', 'hbaes-reisekostenabrechnung' ),
			'verrechnung'                 => __( 'Verrechnung', 'hbaes-reisekostenabrechnung' ),
			self::ERSTATTET_AUF_SONSTIGES => __( 'Sonstiges', 'hbaes-reisekostenabrechnung' ),
		);
	}

	/**
	 * „Erstattet auf“ als Text, z. B. „Bar – Quittung 17“ (leer bei Reisen ohne Angabe).
	 *
	 * @param object $reise Datensatz mit erstattet_auf und erstattung_bemerkung.
	 * @return string
	 */
	public static function erstattung_text( object $reise ): string {
		$weg       = (string) ( $reise->erstattet_auf ?? '' );
		$bemerkung = trim( (string) ( $reise->erstattung_bemerkung ?? '' ) );
		if ( '' === $weg ) {
			return $bemerkung;
		}
		$text = self::erstattungswege()[ $weg ] ?? $weg;

		return '' !== $bemerkung ? $text . ' – ' . $bemerkung : $text;
	}
}
