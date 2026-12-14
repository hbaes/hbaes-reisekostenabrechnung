<?php
/**
 * Prüft und normalisiert Formulareingaben für Reisen und Positionen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use DateTimeImmutable;
use Hbaes\Reisekosten\Belege\BelegRepository;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use WP_Error;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüft und normalisiert Formulareingaben für Reisen und Positionen.
 */
final class Validierung {

	/**
	 * Maximale Reisedauer in Tagen.
	 */
	public const MAX_TAGE = 90;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Berechnung      $berechnung  Pauschalen, Kürzungen, km-Geld, Dauer.
	 * @param BelegRepository $belege      Lesezugriff auf Belege.
	 * @param Saetze          $saetze      Sätze und Einstellungen.
	 * @param Spesenarten     $spesenarten Vordefinierte Spesenarten.
	 */
	public function __construct(
		private readonly Berechnung $berechnung,
		private readonly BelegRepository $belege,
		private readonly Saetze $saetze,
		private readonly Spesenarten $spesenarten,
	) {}

	/**
	 * Validiert und normalisiert die Kopfdaten.
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @return array<string, string>|WP_Error
	 */
	public function kopf_validieren( array $eingabe ) {
		$kopf = array(
			'zweck'       => mb_substr( sanitize_text_field( (string) ( $eingabe['zweck'] ?? '' ) ), 0, 255 ),
			'reiseziel'   => mb_substr( sanitize_text_field( (string) ( $eingabe['reiseziel'] ?? '' ) ), 0, 255 ),
			'mitreisende' => mb_substr( sanitize_text_field( (string) ( $eingabe['mitreisende'] ?? '' ) ), 0, 255 ),
			'beginn'      => $this->zeitpunkt( (string) ( $eingabe['beginn'] ?? '' ) ),
			'ende'        => $this->zeitpunkt( (string) ( $eingabe['ende'] ?? '' ) ),
			'bemerkung'   => sanitize_textarea_field( (string) ( $eingabe['bemerkung'] ?? '' ) ),
		);

		$fehler = array();
		if ( '' === $kopf['zweck'] ) {
			$fehler[] = __( 'Bitte den Reisezweck angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( '' === $kopf['reiseziel'] ) {
			$fehler[] = __( 'Bitte das Reiseziel angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( null === $kopf['beginn'] || null === $kopf['ende'] ) {
			$fehler[] = __( 'Bitte Beginn und Ende mit Datum und Uhrzeit angeben.', 'hbaes-reisekostenabrechnung' );
		} elseif ( $kopf['ende'] <= $kopf['beginn'] ) {
			$fehler[] = __( 'Das Ende muss nach dem Beginn liegen.', 'hbaes-reisekostenabrechnung' );
		} elseif ( strtotime( $kopf['ende'] ) - strtotime( $kopf['beginn'] ) > self::MAX_TAGE * DAY_IN_SECONDS ) {
			/* translators: %d: Anzahl Tage. */
			$fehler[] = sprintf( __( 'Eine Reise darf höchstens %d Tage dauern.', 'hbaes-reisekostenabrechnung' ), self::MAX_TAGE );
		}

		if ( ! empty( $fehler ) ) {
			return new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
		}

		// Dauer wird mitgespeichert, damit sie in der Datenbank auswertbar ist.
		$kopf['dauer_minuten'] = $this->berechnung->dauer_minuten( $kopf['beginn'], $kopf['ende'] );

		return $kopf;
	}

	/**
	 * Validiert eine Fahrtkostenposition.
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @param object                $reise   Reise.
	 * @return array<string, mixed>|WP_Error
	 */
	public function fahrt_validieren( array $eingabe, object $reise ) {
		$fehler         = array();
		$datum          = $this->datum_im_zeitraum( (string) ( $eingabe['datum'] ?? '' ), $reise );
		$verkehrsmittel = sanitize_key( (string) ( $eingabe['verkehrsmittel'] ?? '' ) );
		$strecke        = mb_substr( sanitize_text_field( (string) ( $eingabe['strecke'] ?? '' ) ), 0, 255 );
		$beleg_id       = $this->beleg_pruefen( $eingabe['beleg_id'] ?? 0, (int) $reise->id );

		if ( null === $datum ) {
			$fehler[] = __( 'Das Datum muss innerhalb des Reisezeitraums liegen.', 'hbaes-reisekostenabrechnung' );
		}
		if ( ! array_key_exists( $verkehrsmittel, $this->berechnung->verkehrsmittel() ) ) {
			$fehler[] = __( 'Bitte ein Verkehrsmittel wählen.', 'hbaes-reisekostenabrechnung' );
		}
		if ( '' === $strecke ) {
			$fehler[] = __( 'Bitte die Strecke angeben (z. B. „Linz – München“).', 'hbaes-reisekostenabrechnung' );
		}
		if ( is_wp_error( $beleg_id ) ) {
			$fehler[] = $beleg_id->get_error_message();
		}

		$daten = array(
			'datum'          => $datum,
			'verkehrsmittel' => $verkehrsmittel,
			'strecke'        => $strecke,
			'kilometer'      => null,
			'km_satz'        => null,
			'betrag'         => 0.0,
			'beleg_id'       => is_wp_error( $beleg_id ) ? null : $beleg_id,
		);

		if ( $this->berechnung->ist_km_abrechnung( $verkehrsmittel ) ) {
			$km = $this->zahl( $eingabe['kilometer'] ?? '' );
			if ( null === $km || $km <= 0 || $km > 100000 ) {
				$fehler[] = __( 'Bitte die gefahrenen Kilometer angeben.', 'hbaes-reisekostenabrechnung' );
			} else {
				$daten['kilometer'] = round( $km, 1 );
				$daten              = array_merge( $daten, $this->berechnung->kilometergeld( $verkehrsmittel, $daten['kilometer'], Berechtigungen::mandant_von( $reise ) ) );
			}
		} else {
			$betrag = $this->zahl( $eingabe['betrag'] ?? '' );
			if ( null === $betrag || $betrag <= 0 || $betrag > 1000000 ) {
				$fehler[] = __( 'Bitte den Betrag laut Beleg angeben.', 'hbaes-reisekostenabrechnung' );
			} else {
				$daten['betrag'] = round( $betrag, 2 );
			}
		}

		return empty( $fehler ) ? $daten : new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
	}

	/**
	 * Validiert eine Übernachtungsposition.
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @param object                $reise   Reise.
	 * @return array<string, mixed>|WP_Error
	 */
	public function uebernachtung_validieren( array $eingabe, object $reise ) {
		$fehler     = array();
		$datum      = $this->datum_im_zeitraum( (string) ( $eingabe['datum'] ?? '' ), $reise );
		$naechte    = absint( $eingabe['naechte'] ?? 0 );
		$unterkunft = mb_substr( sanitize_text_field( (string) ( $eingabe['unterkunft'] ?? '' ) ), 0, 255 );
		$betrag     = $this->zahl( $eingabe['betrag'] ?? '' );
		$beleg_id   = $this->beleg_pruefen( $eingabe['beleg_id'] ?? 0, (int) $reise->id );

		if ( null === $datum ) {
			$fehler[] = __( 'Das Anreisedatum muss innerhalb des Reisezeitraums liegen.', 'hbaes-reisekostenabrechnung' );
		}
		if ( $naechte < 1 ) {
			$fehler[] = __( 'Bitte die Anzahl der Nächte angeben.', 'hbaes-reisekostenabrechnung' );
		} elseif ( null !== $datum && gmdate( 'Y-m-d', strtotime( $datum . ' UTC' ) + $naechte * DAY_IN_SECONDS ) > substr( $reise->ende, 0, 10 ) ) {
			$fehler[] = __( 'Die Übernachtung reicht über das Reiseende hinaus.', 'hbaes-reisekostenabrechnung' );
		}
		if ( '' === $unterkunft ) {
			$fehler[] = __( 'Bitte die Unterkunft angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( null === $betrag || $betrag < 0 || $betrag > 1000000 ) {
			$fehler[] = __( 'Bitte den Betrag laut Rechnung angeben.', 'hbaes-reisekostenabrechnung' );
		}
		if ( is_wp_error( $beleg_id ) ) {
			$fehler[] = $beleg_id->get_error_message();
		}

		if ( ! empty( $fehler ) ) {
			return new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
		}

		return array(
			'datum'                 => $datum,
			'naechte'               => $naechte,
			'unterkunft'            => $unterkunft,
			'betrag'                => round( (float) $betrag, 2 ),
			'fruehstueck_inklusive' => empty( $eingabe['fruehstueck_inklusive'] ) ? 0 : 1,
			'beleg_id'              => $beleg_id,
		);
	}

	/**
	 * Validiert eine Spesenposition (Datum Pflicht, Beleg optional). Das Datum muss im Reisezeitraum liegen, außer die
	 * Einstellung „Spesen nur innerhalb des Reisezeitraums“ ist aus.
	 *
	 * Spesenart: `spesenart_wahl` ist eine vordefinierte Art (Spesenarten) oder „sonstige“ (Standard, auch wenn das Feld
	 * fehlt). Vordefiniert: Menge eingeben, Betrag = Menge × Einzelpreis (serverseitig), Name und Preis werden übernommen.
	 * Sonstige: Bezeichnung als Freitext (`spesenart`, z. B. Startgeld) und Betrag direkt.
	 *
	 * @param array<string, string> $eingabe Formularwerte.
	 * @param object                $reise   Reise.
	 * @return array<string, mixed>|WP_Error
	 */
	public function spesen_validieren( array $eingabe, object $reise ) {
		$fehler      = array();
		$im_zeitraum = $this->saetze->spesen_nur_im_reisezeitraum( Berechtigungen::mandant_von( $reise ) );
		$datum_roh   = (string) ( $eingabe['datum'] ?? '' );
		$datum       = $im_zeitraum ? $this->datum_im_zeitraum( $datum_roh, $reise ) : $this->datum( $datum_roh );
		$wahl        = trim( sanitize_text_field( (string) ( $eingabe['spesenart_wahl'] ?? '' ) ) );
		$beleg_id    = $this->beleg_pruefen( $eingabe['beleg_id'] ?? 0, (int) $reise->id );
		$daten       = array(
			'datum'       => $datum,
			'spesenart'   => '',
			'menge'       => null,
			'einzelpreis' => null,
			'betrag'      => 0.0,
			'beleg_id'    => is_wp_error( $beleg_id ) ? null : $beleg_id,
		);

		if ( null === $datum ) {
			$fehler[] = $im_zeitraum
				? __( 'Das Datum muss innerhalb des Reisezeitraums liegen.', 'hbaes-reisekostenabrechnung' )
				: __( 'Bitte ein gültiges Datum angeben.', 'hbaes-reisekostenabrechnung' );
		}

		if ( '' === $wahl || Spesenarten::SONSTIGE === $wahl ) {
			$daten['spesenart'] = mb_substr( sanitize_text_field( (string) ( $eingabe['spesenart'] ?? '' ) ), 0, 255 );
			$betrag             = $this->zahl( $eingabe['betrag'] ?? '' );

			if ( '' === $daten['spesenart'] ) {
				$fehler[] = __( 'Bitte die Spesenart angeben (z. B. Startgeld).', 'hbaes-reisekostenabrechnung' );
			}
			if ( null === $betrag || $betrag <= 0 || $betrag > 1000000 ) {
				$fehler[] = __( 'Bitte den Betrag der Spesen angeben.', 'hbaes-reisekostenabrechnung' );
			} else {
				$daten['betrag'] = round( $betrag, 2 );
			}
		} else {
			$art   = $this->spesenarten->finden( $wahl, Berechtigungen::mandant_von( $reise ) );
			$menge = $this->zahl( $eingabe['menge'] ?? '' );

			if ( null === $art ) {
				$fehler[] = __( 'Diese Spesenart gibt es nicht (mehr). Bitte eine andere wählen.', 'hbaes-reisekostenabrechnung' );
			} elseif ( null === $menge || $menge <= 0 || $menge > 100000 ) {
				$fehler[] = __( 'Bitte die Menge angeben.', 'hbaes-reisekostenabrechnung' );
			} else {
				$daten['spesenart']   = $art['name'];
				$daten['menge']       = round( $menge, 2 );
				$daten['einzelpreis'] = round( $art['preis'], 2 );
				$daten['betrag']      = round( $daten['menge'] * $daten['einzelpreis'], 2 );
				if ( $daten['betrag'] <= 0 || $daten['betrag'] > 1000000 ) {
					$fehler[] = __( 'Der Betrag (Menge × Einzelpreis) muss größer als 0 sein.', 'hbaes-reisekostenabrechnung' );
				}
			}
		}

		if ( is_wp_error( $beleg_id ) ) {
			$fehler[] = $beleg_id->get_error_message();
		}

		return empty( $fehler ) ? $daten : new WP_Error( 'rk_eingabe', implode( ' ', $fehler ) );
	}

	/**
	 * Wandelt eine Benutzereingabe (Komma oder Punkt) in eine Zahl um.
	 *
	 * @param mixed $wert Eingabe.
	 * @return float|null Null bei ungültiger Eingabe.
	 */
	public function zahl( $wert ): ?float {
		$wert = str_replace( ',', '.', trim( (string) $wert ) );

		return is_numeric( $wert ) ? (float) $wert : null;
	}

	/**
	 * Wandelt eine Zeitangabe (datetime-local oder MySQL) in „Y-m-d H:i:s“ um.
	 *
	 * @param string $wert Eingabe.
	 * @return string|null
	 */
	private function zeitpunkt( string $wert ): ?string {
		foreach ( array( 'Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $format ) {
			$zeit = DateTimeImmutable::createFromFormat( '!' . $format, trim( $wert ), wp_timezone() );
			if ( $zeit && $zeit->format( $format ) === trim( $wert ) ) {
				return $zeit->format( 'Y-m-d H:i:s' );
			}
		}

		return null;
	}

	/**
	 * Prüft ein Datum (Y-m-d) gegen den Reisezeitraum.
	 *
	 * @param string $wert  Eingabe.
	 * @param object $reise Reise.
	 * @return string|null Datum oder null.
	 */
	private function datum_im_zeitraum( string $wert, object $reise ): ?string {
		$wert = $this->datum( $wert );
		if ( null === $wert ) {
			return null;
		}

		return ( $wert >= substr( $reise->beginn, 0, 10 ) && $wert <= substr( $reise->ende, 0, 10 ) ) ? $wert : null;
	}

	/**
	 * Prüft ein Datum im Format Y-m-d (ohne Bezug zum Reisezeitraum).
	 *
	 * @param string $wert Eingabe.
	 * @return string|null Datum oder null.
	 */
	private function datum( string $wert ): ?string {
		$datum = DateTimeImmutable::createFromFormat( '!Y-m-d', trim( $wert ) );
		if ( ! $datum || $datum->format( 'Y-m-d' ) !== trim( $wert ) ) {
			return null;
		}

		// Spaltentyp DATE: vierstellige Jahre (MariaDB 1000–9999).
		return ( $datum->format( 'Y' ) >= '1000' && $datum->format( 'Y' ) <= '9999' ) ? $datum->format( 'Y-m-d' ) : null;
	}

	/**
	 * Prüft, ob ein Beleg zur Reise gehört.
	 *
	 * @param mixed $wert     Beleg-ID aus dem Formular (0/leer = kein Beleg).
	 * @param int   $reise_id Reise-ID.
	 * @return int|null|WP_Error
	 */
	private function beleg_pruefen( $wert, int $reise_id ) {
		$beleg_id = absint( $wert );
		if ( 0 === $beleg_id ) {
			return null;
		}

		$beleg = $this->belege->holen( $beleg_id );
		if ( null === $beleg || (int) $beleg->reise_id !== $reise_id ) {
			return new WP_Error( 'rk_beleg', __( 'Der gewählte Beleg gehört nicht zu dieser Reise.', 'hbaes-reisekostenabrechnung' ) );
		}

		return $beleg_id;
	}

	/**
	 * Vergleicht gespeicherte und neue Werte.
	 *
	 * @param object               $alt    Gespeicherter Datensatz.
	 * @param array<string, mixed> $neu    Neue Werte.
	 * @param string[]             $felder Zu vergleichende Felder.
	 * @return array<string, array{alt: mixed, neu: mixed}>
	 */
	public function unterschiede( object $alt, array $neu, array $felder ): array {
		$unterschiede = array();

		foreach ( $felder as $feld ) {
			$vorher  = $alt->$feld ?? null;
			$nachher = $neu[ $feld ] ?? null;

			// Zahlen numerisch vergleichen („78.00“ aus der DB entspricht 78.0).
			$gleich = ( is_numeric( $vorher ) && is_numeric( $nachher ) )
				? abs( (float) $vorher - (float) $nachher ) < 0.001
				: (string) $vorher === (string) $nachher;

			if ( ! $gleich ) {
				$unterschiede[ $feld ] = array(
					'alt' => $vorher,
					'neu' => $nachher,
				);
			}
		}

		return $unterschiede;
	}

	/**
	 * Angaben zur Erstattung: Zahlungsweg (Pflicht) und Bemerkung (Pflicht bei „Sonstiges“).
	 *
	 * @param array<string, mixed> $eingabe erstattet_auf, erstattung_bemerkung.
	 * @return array{erstattet_auf: string, erstattung_bemerkung: string}|WP_Error
	 */
	public function erstattung_validieren( array $eingabe ) {
		$weg       = sanitize_key( (string) ( $eingabe['erstattet_auf'] ?? '' ) );
		$bemerkung = sanitize_text_field( (string) ( $eingabe['erstattung_bemerkung'] ?? '' ) );

		if ( ! array_key_exists( $weg, Status::erstattungswege() ) ) {
			return new WP_Error( 'rk_eingabe', __( 'Bitte angeben, worauf erstattet wurde (Überweisung, Bar, Verrechnung oder Sonstiges).', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( Status::ERSTATTET_AUF_SONSTIGES === $weg && '' === $bemerkung ) {
			return new WP_Error( 'rk_eingabe', __( 'Bei „Sonstiges“ bitte in der Bemerkung angeben, wie erstattet wurde.', 'hbaes-reisekostenabrechnung' ) );
		}
		if ( mb_strlen( $bemerkung ) > 255 ) {
			return new WP_Error( 'rk_eingabe', __( 'Die Bemerkung zur Erstattung darf höchstens 255 Zeichen lang sein.', 'hbaes-reisekostenabrechnung' ) );
		}

		return array(
			'erstattet_auf'        => $weg,
			'erstattung_bemerkung' => $bemerkung,
		);
	}
}
