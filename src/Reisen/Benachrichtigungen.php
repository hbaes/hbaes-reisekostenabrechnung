<?php
/**
 * E-Mail-Benachrichtigungen bei Statuswechseln: Die nächste Stufe wird mit einem Link zur Reise informiert.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Reisen;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Pdf\PdfErzeuger;
use Hbaes\Reisekosten\Pdf\PdfExport;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use WP_User;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * E-Mail-Benachrichtigungen bei Statuswechseln.
 *
 * Reagiert auf die Action hbaes_reisekosten_status_geaendert (ReiseService::status_wechseln()):
 * - eingereicht → alle Genehmiger (Ereignis „eingereicht“)
 * - genehmigt   → alle Benutzer der Abrechnung (Ereignis „genehmigt“) und der Antragsteller (Ereignis „entschieden“)
 * - abgelehnt   → Antragsteller (Ereignis „entschieden“)
 * - erstattet   → Antragsteller (Ereignis „erstattet“), auf Wunsch mit dem PDF der Abrechnung (Ereignis
 *                 „pdf_antragsteller“), und der Abrechner selbst mit dem PDF (Ereignis „pdf_abrechner“)
 *
 * Jedes Ereignis lässt sich in den Einstellungen einzeln ausschalten, dazu gibt es einen Hauptschalter
 * (Saetze::benachrichtigung()). Empfänger sind nur Benutzer, die die Reise ansehen dürfen, mit E-Mail-Adresse und nicht
 * der Handelnde selbst. Den Antragsteller erreicht die Mail der nächsten Stufe nur, wenn er die eigene Reise bearbeiten
 * darf (Supervisor). Jede Mail geht einzeln an einen Empfänger. Versand und Fehler stehen im Protokoll.
 */
final class Benachrichtigungen {

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Saetze          $saetze Einstellungen (Schalter).
	 * @param ReiseRepository $reisen Lesezugriff auf Reisen.
	 * @param Berechtigungen  $rechte Rechteprüfung.
	 * @param Log               $log       Protokoll.
	 * @param MandantRepository $mandanten Mandanten (Name in der E-Mail).
	 * @param PdfErzeuger       $pdf       PDF der Abrechnung als Anhang.
	 * @param PdfExport         $export    Dateiname des PDFs.
	 */
	public function __construct(
		private readonly Saetze $saetze,
		private readonly ReiseRepository $reisen,
		private readonly Berechtigungen $rechte,
		private readonly Log $log,
		private readonly MandantRepository $mandanten,
		private readonly PdfErzeuger $pdf,
		private readonly PdfExport $export,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'hbaes_reisekosten_status_geaendert', array( $this, 'status_geaendert' ), 10, 4 );
	}

	/**
	 * Verschickt die Benachrichtigungen zu einem Statuswechsel.
	 *
	 * @param int    $id          Reise-ID.
	 * @param string $alt         Bisheriger Status.
	 * @param string $neu         Neuer Status.
	 * @param int    $benutzer_id Handelnder Benutzer.
	 */
	public function status_geaendert( $id, $alt, $neu, $benutzer_id ): void {
		$reise = $this->reisen->holen( (int) $id );
		if ( null === $reise ) {
			return;
		}
		$benutzer_id = (int) $benutzer_id;
		$mandant     = Berechtigungen::mandant_von( $reise );

		switch ( (string) $neu ) {
			case Status::EINGEREICHT:
				if ( $this->saetze->benachrichtigung( 'eingereicht', $mandant ) ) {
					$this->senden( 'eingereicht', $reise, $this->mit_recht( Rollen::CAP_GENEHMIGEN, $reise, $benutzer_id ), 'genehmigen' );
				}
				break;
			case Status::GENEHMIGT:
				if ( $this->saetze->benachrichtigung( 'genehmigt', $mandant ) ) {
					$this->senden( 'genehmigt', $reise, $this->mit_recht( Rollen::CAP_ERSTATTEN, $reise, $benutzer_id ), 'erstatten' );
				}
				if ( $this->saetze->benachrichtigung( 'entschieden', $mandant ) ) {
					$this->senden( 'genehmigt_antragsteller', $reise, $this->antragsteller( $reise, $benutzer_id ), '' );
				}
				break;
			case Status::ABGELEHNT:
				if ( $this->saetze->benachrichtigung( 'entschieden', $mandant ) ) {
					$this->senden( 'abgelehnt', $reise, $this->antragsteller( $reise, $benutzer_id ), '' );
				}
				break;
			case Status::ERSTATTET:
				$pdf_antrag = $this->saetze->benachrichtigung( 'pdf_antragsteller', $mandant );
				$pdf_abr    = $this->saetze->benachrichtigung( 'pdf_abrechner', $mandant );
				$anhang     = $pdf_antrag || $pdf_abr ? $this->pdf_ablegen( $reise ) : null;
				if ( $pdf_antrag || $this->saetze->benachrichtigung( 'erstattet', $mandant ) ) {
					$this->senden( 'erstattet', $reise, $this->antragsteller( $reise, $benutzer_id ), '', $pdf_antrag ? $anhang : null );
				}
				if ( $pdf_abr ) {
					$abrechner = get_userdata( $benutzer_id );
					$this->senden( 'erstattet_abrechner', $reise, $abrechner ? array( $abrechner ) : array(), 'erstatten', $anhang );
				}
				if ( null !== $anhang ) {
					wp_delete_file( $anhang );
					@rmdir( dirname( $anhang ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Leerer Ordner, Fehler egal.
				}
				break;
		}
	}

	/**
	 * Alle Benutzer mit einem Recht, die die Reise ansehen dürfen. WordPress-Administratoren nur, wenn das Recht nicht
	 * allein aus der Rolle „administrator“ stammt. Der Antragsteller nur, wenn er die eigene Reise bearbeiten darf
	 * (Supervisor). Der Handelnde nie.
	 *
	 * @param string $cap         Capability.
	 * @param object $reise       Reise.
	 * @param int    $handelnder  Benutzer, der den Status geändert hat.
	 * @return WP_User[]
	 */
	private function mit_recht( string $cap, object $reise, int $handelnder ): array {
		$empfaenger = array();
		$mandant    = Berechtigungen::mandant_von( $reise );
		$caps       = array( $cap, Rollen::cap( $cap, $mandant ) );

		// Recht ohne Kennung (alle Mandanten) oder im Mandanten der Reise.
		foreach ( get_users( array( 'capability__in' => $caps ) ) as $benutzer ) {
			$id = (int) $benutzer->ID;

			if ( $id === $handelnder || ! $this->recht_ohne_admin_rolle( $benutzer, $caps ) ) {
				continue;
			}
			if ( (int) $reise->benutzer_id === $id && ! $this->rechte->darf_vier_augen_aufheben( $id, $mandant ) ) {
				continue;
			}
			if ( ! $this->rechte->darf_ansehen( $reise, $id ) ) {
				continue;
			}

			$empfaenger[] = $benutzer;
		}

		return $empfaenger;
	}

	/**
	 * Hat der Benutzer das Recht über eine andere Rolle als „administrator“ oder direkt zugewiesen?
	 *
	 * @param WP_User  $benutzer Benutzer.
	 * @param string[] $caps     Rechte (eines davon genügt).
	 * @return bool
	 */
	private function recht_ohne_admin_rolle( WP_User $benutzer, array $caps ): bool {
		foreach ( $caps as $cap ) {
			if ( ! empty( $benutzer->caps[ $cap ] ) ) {
				return true;
			}

			foreach ( $benutzer->roles as $rolle ) {
				$objekt = get_role( $rolle );
				if ( 'administrator' !== $rolle && $objekt && $objekt->has_cap( $cap ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Der Antragsteller, außer er hat den Status selbst geändert (Supervisor).
	 *
	 * @param object $reise      Reise.
	 * @param int    $handelnder Benutzer, der den Status geändert hat.
	 * @return WP_User[]
	 */
	private function antragsteller( object $reise, int $handelnder ): array {
		$benutzer = get_userdata( (int) $reise->benutzer_id );

		return $benutzer && (int) $benutzer->ID !== $handelnder ? array( $benutzer ) : array();
	}

	/**
	 * Erzeugt das PDF der Abrechnung als temporäre Datei (eigener Ordner, damit der Anhang den richtigen Namen trägt).
	 * Der Aufrufer löscht sie nach dem Versand. Schlägt das fehl, gehen die E-Mails ohne Anhang raus.
	 *
	 * @param object $reise Reise.
	 * @return string|null Pfad der Datei.
	 */
	private function pdf_ablegen( object $reise ): ?string {
		try {
			$inhalt = $this->pdf->erzeugen( $reise )['pdf'];
			$ordner = trailingslashit( get_temp_dir() ) . 'hbaes-rk-' . wp_generate_password( 16, false ) . '/';
			if ( ! wp_mkdir_p( $ordner ) ) {
				throw new \RuntimeException( 'Temporärer Ordner nicht anlegbar.' );
			}
			$datei = $ordner . $this->export->dateiname( $reise );
			if ( false === file_put_contents( $datei, $inhalt ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporäre Datei.
				throw new \RuntimeException( 'Temporäre Datei nicht schreibbar.' );
			}
			return $datei;
		} catch ( \Throwable $e ) {
			$this->log->warnung(
				'benachrichtigung',
				sprintf( 'PDF zu Reise #%d für die E-Mail konnte nicht erzeugt werden, Versand ohne Anhang.', (int) $reise->id ),
				array(
					'reise_id' => (int) $reise->id,
					'fehler'   => $e->getMessage(),
				)
			);
			return null;
		}
	}

	/**
	 * Baut die E-Mail und verschickt sie einzeln an jeden Empfänger mit E-Mail-Adresse.
	 *
	 * @param string      $art        eingereicht, genehmigt, genehmigt_antragsteller, abgelehnt, erstattet oder
	 *                                erstattet_abrechner.
	 * @param object      $reise      Reise (nach dem Statuswechsel).
	 * @param WP_User[]   $empfaenger Empfänger.
	 * @param string      $von        Zurück-Link der Detailseite (genehmigen, erstatten oder leer).
	 * @param string|null $anhang     Pfad einer Datei als Anhang (PDF der Abrechnung).
	 */
	private function senden( string $art, object $reise, array $empfaenger, string $von, ?string $anhang = null ): void {
		$empfaenger = array_filter( $empfaenger, static fn( WP_User $b ) => is_email( $b->user_email ) );
		if ( empty( $empfaenger ) ) {
			return;
		}

		$inhalt   = $this->inhalt( $art, $reise );
		$link     = add_query_arg(
			array_filter(
				array(
					'page'   => 'hbaes-reisekosten',
					'aktion' => 'ansehen',
					'reise'  => (int) $reise->id,
					'von'    => $von,
				)
			),
			admin_url( 'admin.php' )
		);
		$absender = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( count( $this->mandanten->ids() ) > 1 ) {
			$absender .= ' – ' . $this->mandanten->name( Berechtigungen::mandant_von( $reise ) );
		}
		$betreff  = sprintf( '[%s] %s', $absender, $inhalt['betreff'] );
		$gesendet = array();
		$fehler   = array();

		$anhaenge = null !== $anhang && is_file( $anhang ) ? array( $anhang ) : array();
		if ( ! empty( $anhaenge ) ) {
			$inhalt['zusatz'] = trim( $inhalt['zusatz'] . "\n" . __( 'Die Abrechnung liegt als PDF bei.', 'hbaes-reisekostenabrechnung' ) );
		}

		foreach ( $empfaenger as $benutzer ) {
			$html = $this->html( $inhalt, $reise, $link, $benutzer );
			if ( wp_mail( $benutzer->user_email, $betreff, $html, array( 'Content-Type: text/html; charset=UTF-8' ), $anhaenge ) ) {
				$gesendet[] = (int) $benutzer->ID;
			} else {
				$fehler[] = (int) $benutzer->ID;
			}
		}

		$kontext = array_filter(
			array(
				'reise_id'       => (int) $reise->id,
				'art'            => $art,
				'empfaenger'     => $gesendet,
				'fehlgeschlagen' => $fehler,
				'pdf'            => ! empty( $anhaenge ),
			)
		);
		if ( ! empty( $gesendet ) ) {
			$this->log->info( 'benachrichtigung', sprintf( 'E-Mail „%s“ zu Reise #%d an %d Empfänger versendet.', $inhalt['betreff'], (int) $reise->id, count( $gesendet ) ), $kontext );
		}
		if ( ! empty( $fehler ) ) {
			$this->log->warnung( 'benachrichtigung', sprintf( 'E-Mail „%s“ zu Reise #%d an %d Empfänger konnte nicht versendet werden.', $inhalt['betreff'], (int) $reise->id, count( $fehler ) ), $kontext );
		}
	}

	/**
	 * Betreff, Einleitung, Zusatzzeile und Button-Text je Art.
	 *
	 * @param string $art   Art der Benachrichtigung.
	 * @param object $reise Reise.
	 * @return array{betreff: string, text: string, zusatz: string, knopf: string}
	 */
	private function inhalt( string $art, object $reise ): array {
		$nr          = (int) $reise->id;
		$antrag      = get_userdata( (int) $reise->benutzer_id );
		$name        = $antrag ? $antrag->display_name : '#' . (int) $reise->benutzer_id;
		$entscheider = get_userdata( (int) $reise->entschieden_von );
		$entscheider = $entscheider ? $entscheider->display_name : '';

		switch ( $art ) {
			case 'eingereicht':
				return array(
					/* translators: %d: Reise-Nr. */
					'betreff' => sprintf( __( 'Reise #%d wartet auf Genehmigung', 'hbaes-reisekostenabrechnung' ), $nr ),
					/* translators: %s: Antragsteller. */
					'text'    => sprintf( __( '%s hat eine Reisekostenabrechnung eingereicht. Bitte prüfe sie und genehmige oder lehne sie ab.', 'hbaes-reisekostenabrechnung' ), $name ),
					'zusatz'  => '',
					'knopf'   => __( 'Reise prüfen', 'hbaes-reisekostenabrechnung' ),
				);
			case 'genehmigt':
				return array(
					/* translators: %d: Reise-Nr. */
					'betreff' => sprintf( __( 'Reise #%d wartet auf Erstattung', 'hbaes-reisekostenabrechnung' ), $nr ),
					/* translators: 1: Antragsteller, 2: Genehmiger. */
					'text'    => sprintf( __( 'Die Reisekostenabrechnung von %1$s wurde von %2$s genehmigt und kann erstattet werden.', 'hbaes-reisekostenabrechnung' ), $name, $entscheider ),
					'zusatz'  => '',
					'knopf'   => __( 'Reise abrechnen', 'hbaes-reisekostenabrechnung' ),
				);
			case 'genehmigt_antragsteller':
				return array(
					/* translators: %d: Reise-Nr. */
					'betreff' => sprintf( __( 'Reise #%d wurde genehmigt', 'hbaes-reisekostenabrechnung' ), $nr ),
					/* translators: %s: Genehmiger. */
					'text'    => sprintf( __( 'Deine Reisekostenabrechnung wurde von %s genehmigt. Sie wird jetzt von der Abrechnung erstattet.', 'hbaes-reisekostenabrechnung' ), $entscheider ),
					'zusatz'  => '',
					'knopf'   => __( 'Reise ansehen', 'hbaes-reisekostenabrechnung' ),
				);
			case 'abgelehnt':
				return array(
					/* translators: %d: Reise-Nr. */
					'betreff' => sprintf( __( 'Reise #%d wurde abgelehnt', 'hbaes-reisekostenabrechnung' ), $nr ),
					/* translators: %s: Genehmiger. */
					'text'    => sprintf( __( 'Deine Reisekostenabrechnung wurde von %s abgelehnt.', 'hbaes-reisekostenabrechnung' ), $entscheider ),
					/* translators: %s: Ablehnungsgrund. */
					'zusatz'  => sprintf( __( 'Begründung: %s', 'hbaes-reisekostenabrechnung' ), (string) $reise->ablehnungsgrund ),
					'knopf'   => __( 'Reise ansehen', 'hbaes-reisekostenabrechnung' ),
				);
			case 'erstattet_abrechner':
				return array(
					/* translators: %d: Reise-Nr. */
					'betreff' => sprintf( __( 'Abrechnung der Reise #%d', 'hbaes-reisekostenabrechnung' ), $nr ),
					/* translators: %s: Antragsteller. */
					'text'    => sprintf( __( 'Du hast die Reisekostenabrechnung von %s erstattet.', 'hbaes-reisekostenabrechnung' ), $name ),
					/* translators: %s: Zahlungsweg, ggf. mit Bemerkung. */
					'zusatz'  => sprintf( __( 'Erstattet auf: %s', 'hbaes-reisekostenabrechnung' ), Status::erstattung_text( $reise ) ),
					'knopf'   => __( 'Reise ansehen', 'hbaes-reisekostenabrechnung' ),
				);
			default:
				return array(
					/* translators: %d: Reise-Nr. */
					'betreff' => sprintf( __( 'Reise #%d wurde erstattet', 'hbaes-reisekostenabrechnung' ), $nr ),
					'text'    => __( 'Deine Reisekostenabrechnung wurde erstattet.', 'hbaes-reisekostenabrechnung' ),
					/* translators: %s: Zahlungsweg, ggf. mit Bemerkung. */
					'zusatz'  => sprintf( __( 'Erstattet auf: %s', 'hbaes-reisekostenabrechnung' ), Status::erstattung_text( $reise ) ),
					'knopf'   => __( 'Reise ansehen', 'hbaes-reisekostenabrechnung' ),
				);
		}
	}

	/**
	 * HTML der E-Mail aus der Vorlage templates/mail/status.php.
	 *
	 * @param array{betreff: string, text: string, zusatz: string, knopf: string} $inhalt   Texte.
	 * @param object                                                               $reise    Reise.
	 * @param string                                                               $link     Link zur Reise.
	 * @param WP_User                                                              $benutzer Empfänger.
	 * @return string
	 */
	private function html( array $inhalt, object $reise, string $link, WP_User $benutzer ): string {
		$summe   = $this->reisen->summen( (int) $reise->id )['gesamt'];
		$antrag  = get_userdata( (int) $reise->benutzer_id );
		$zeilen  = array(
			__( 'Mandant', 'hbaes-reisekostenabrechnung' )       => $this->mandanten->name( Berechtigungen::mandant_von( $reise ) ),
			__( 'Reise', 'hbaes-reisekostenabrechnung' )        => sprintf( '#%d – %s (%s)', (int) $reise->id, (string) $reise->zweck, (string) $reise->reiseziel ),
			__( 'Antragsteller', 'hbaes-reisekostenabrechnung' ) => $antrag ? $antrag->display_name : '',
			__( 'Zeitraum', 'hbaes-reisekostenabrechnung' )      => mysql2date( 'd.m.Y H:i', $reise->beginn ) . ' – ' . mysql2date( 'd.m.Y H:i', $reise->ende ),
			__( 'Summe', 'hbaes-reisekostenabrechnung' )         => number_format( $summe, 2, ',', '.' ) . ' €',
		);
		$website = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		ob_start();
		include HBAES_REISEKOSTEN_DIR . 'templates/mail/status.php';

		return (string) ob_get_clean();
	}
}
