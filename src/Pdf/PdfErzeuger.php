<?php
/**
 * Erzeugt das PDF einer Reise: Kopfdaten, Positionen, Summen, Verlauf und Belegliste (ohne Rechteprüfung).
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Pdf;

use Hbaes\Reisekosten\Belege\BelegRepository;
use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Reisen\Berechnung;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Saetze;
use Hbaes\Reisekosten\Reisen\Spesenarten;
use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erzeugt das PDF einer Reise: Kopfdaten, Positionen, Summen, Verlauf und Belegliste (ohne Rechteprüfung).
 *
 * FPDF/FPDI kommen präfixiert aus vendor-prefixed/ und werden erst hier geladen (Autoloader).
 */
final class PdfErzeuger {

	/** Zusatz im Verlauf, wenn der Antragsteller selbst entschieden oder erstattet hat (Supervisor). */
	private const OHNE_VIER_AUGEN = ' (eigene Reise, ohne Vier-Augen-Prinzip)';

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log             $log        Protokoll.
	 * @param Berechnung      $berechnung Pauschalen, Kürzungen, km-Geld, Dauer.
	 * @param ReiseRepository $reisen     Lesezugriff auf Reisen und Positionen.
	 * @param BelegRepository $belege     Lesezugriff auf Belege.
	 * @param PdfAnlagen      $anlagen    Belege als Anlage im PDF.
	 * @param Saetze          $saetze     Einstellungen (abgerechnete Kostenarten).
	 * @param MandantRepository $mandanten Name des Mandanten im Kopf.
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Berechnung $berechnung,
		private readonly ReiseRepository $reisen,
		private readonly BelegRepository $belege,
		private readonly PdfAnlagen $anlagen,
		private readonly Saetze $saetze,
		private readonly MandantRepository $mandanten,
	) {}

	/**
	 * Erzeugt das PDF. Prüft keine Rechte – das ist Aufgabe des Aufrufers.
	 *
	 * @param object $reise Reise.
	 * @return array{pdf: string, seiten: int, eingebettet: int[], fehlerhaft: array<int, string>}
	 */
	public function erzeugen( object $reise ): array {
		$id     = (int) $reise->id;
		$belege = $this->belege->fuer_reise( $id );
		$status = Status::bezeichnungen();

		// Belege fortlaufend nummerieren (B1, B2 …), damit Positionen darauf verweisen können.
		$nummern = array();
		foreach ( $belege as $i => $beleg ) {
			$nummern[ (int) $beleg->id ] = 'B' . ( $i + 1 );
		}

		$pdf = new PdfDokument( 'P', 'mm', 'A4' );
		$pdf->SetMargins( 15, 20, 15 );
		$pdf->SetAutoPageBreak( true, 20 );
		$pdf->AliasNbPages();
		$pdf->SetTitle( sprintf( 'Reisekostenabrechnung #%d – %s', $id, $reise->zweck ), true );
		$pdf->SetAuthor( $this->benutzername( (int) $reise->benutzer_id ), true );
		$pdf->SetCreator( 'hbaes Reisekostenabrechnung (WordPress)', true );

		$pdf->kopf_links    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) . ' – ' . $this->mandanten->name( Berechtigungen::mandant_von( $reise ) );
		$pdf->kopf_rechts   = sprintf( 'Reisekostenabrechnung #%d', $id );
		$pdf->fuss_links    = sprintf( 'Erstellt am %s von %s', wp_date( 'd.m.Y H:i' ), $this->benutzername( get_current_user_id() ) );
		$pdf->wasserzeichen = match ( $reise->status ) {
			Status::ENTWURF   => 'ENTWURF',
			Status::ABGELEHNT => 'ABGELEHNT',
			default                             => '',
		};

		$pdf->AddPage();
		$this->kopf( $pdf, $reise, $status );
		$this->fahrtkosten( $pdf, $id, $nummern );
		$this->verpflegung( $pdf, $id );
		$this->uebernachtungen( $pdf, $id, $nummern );
		$this->spesen( $pdf, $id, $nummern );
		$this->summen( $pdf, $id );
		$this->verlauf( $pdf, $reise );
		$this->belegliste( $pdf, $belege, $nummern );

		// Anlagen: ohne Wasserzeichen, damit die Belege lesbar bleiben.
		$pdf->wasserzeichen = '';
		$eingebettet        = array();
		$fehlerhaft         = array();
		foreach ( $belege as $beleg ) {
			$fehler = $this->anlagen->anlage( $pdf, $beleg, $nummern[ (int) $beleg->id ] );
			if ( null === $fehler ) {
				$eingebettet[] = (int) $beleg->id;
			} else {
				$fehlerhaft[ (int) $beleg->id ] = $fehler;
			}
		}

		if ( ! empty( $fehlerhaft ) ) {
			$this->log->warnung(
				'pdf',
				sprintf( 'Im PDF der Reise #%d konnten %d Beleg(e) nicht als Seite eingebettet werden (stattdessen Hinweisseite und, falls vorhanden, Dateianhang).', $id, count( $fehlerhaft ) ),
				array(
					'reise_id' => $id,
					'belege'   => $fehlerhaft,
				)
			);
		}

		return array(
			'pdf'         => $pdf->Output( 'S' ),
			'seiten'      => $pdf->PageNo(),
			'eingebettet' => $eingebettet,
			'fehlerhaft'  => $fehlerhaft,
		);
	}

	/**
	 * Titel, Status und Kopfdaten.
	 *
	 * @param PdfDokument           $pdf    Dokument.
	 * @param object                $reise  Reise.
	 * @param array<string, string> $status Statusbezeichnungen.
	 */
	private function kopf( PdfDokument $pdf, object $reise, array $status ): void {
		$pdf->SetFont( 'Helvetica', 'B', 16 );
		$pdf->Cell( 0, 9, PdfDokument::kodieren( 'Reisekostenabrechnung' ), 0, 1 );
		$pdf->SetFont( 'Helvetica', '', 11 );
		$pdf->MultiCell( 0, 6, PdfDokument::kodieren( (string) $reise->zweck ) );
		$pdf->Ln( 2 );

		// Statuskasten: grün bei genehmigt/erstattet, rot bei abgelehnt, sonst grau.
		$farbe = match ( $reise->status ) {
			Status::GENEHMIGT, Status::ERSTATTET => array( 223, 240, 216 ),
			Status::ABGELEHNT => array( 248, 215, 218 ),
			default                             => array( 238, 238, 238 ),
		};
		$text = sprintf( 'Status: %s', $status[ $reise->status ] ?? $reise->status );
		if ( Status::ENTWURF === $reise->status ) {
			$text .= ' – noch nicht eingereicht, nicht zur Abrechnung geeignet';
		}
		$pdf->SetFont( 'Helvetica', 'B', 10 );
		$pdf->SetFillColor( ...$farbe );
		$pdf->Cell( 0, 8, PdfDokument::kodieren( $text ), 0, 1, 'L', true );
		$pdf->Ln( 3 );

		$felder = array(
			array( 'Antragsteller', $this->benutzername( (int) $reise->benutzer_id ) ),
			array( 'Reiseziel', (string) $reise->reiseziel ),
		);
		if ( '' !== trim( (string) ( $reise->mitreisende ?? '' ) ) ) {
			$felder[] = array( 'Mitreisende', (string) $reise->mitreisende );
		}
		array_push(
			$felder,
			array( 'Beginn', mysql2date( 'd.m.Y, H:i', $reise->beginn ) . ' Uhr' ),
			array( 'Ende', mysql2date( 'd.m.Y, H:i', $reise->ende ) . ' Uhr' ),
			array( 'Dauer', $this->berechnung->dauer_text( $this->reisen->dauer( $reise ) ) ),
			array( 'Reise-Nr.', '#' . (int) $reise->id ),
			array( 'Mandant', $this->mandanten->name( Berechtigungen::mandant_von( $reise ) ) )
		);
		if ( '' !== trim( (string) $reise->bemerkung ) ) {
			$felder[] = array( 'Bemerkung', (string) $reise->bemerkung );
		}
		$pdf->felder( $felder );
	}

	/**
	 * Tabelle Fahrtkosten.
	 *
	 * @param PdfDokument        $pdf     Dokument.
	 * @param int                $id      Reise-ID.
	 * @param array<int, string> $nummern Beleg-ID => Belegnummer.
	 */
	private function fahrtkosten( PdfDokument $pdf, int $id, array $nummern ): void {
		$verkehrsmittel = $this->berechnung->verkehrsmittel();
		$fahrten        = $this->reisen->positionen( 'fahrtkosten', $id );
		$summe          = 0.0;
		$zeilen         = array();

		foreach ( $fahrten as $fahrt ) {
			$summe   += (float) $fahrt->betrag;
			$zeilen[] = array(
				mysql2date( 'd.m.Y', $fahrt->datum ),
				$verkehrsmittel[ $fahrt->verkehrsmittel ] ?? $fahrt->verkehrsmittel,
				(string) $fahrt->strecke,
				null !== $fahrt->kilometer ? $this->zahl( (float) $fahrt->kilometer, 1 ) : '–',
				null !== $fahrt->km_satz ? $this->zahl( (float) $fahrt->km_satz, 2 ) . ' €' : '–',
				$this->geld( (float) $fahrt->betrag ),
				$nummern[ (int) $fahrt->beleg_id ] ?? '–',
			);
		}

		$pdf->ueberschrift( 'Fahrtkosten' );
		$pdf->tabelle(
			array(
				array(
					'titel'  => 'Datum',
					'breite' => 20,
				),
				array(
					'titel'  => 'Verkehrsmittel',
					'breite' => 30,
				),
				array(
					'titel'  => 'Strecke',
					'breite' => 59,
				),
				array(
					'titel'       => 'km',
					'breite'      => 16,
					'ausrichtung' => 'R',
				),
				array(
					'titel'       => 'Satz/km',
					'breite'      => 17,
					'ausrichtung' => 'R',
				),
				array(
					'titel'       => 'Betrag',
					'breite'      => 24,
					'ausrichtung' => 'R',
				),
				array(
					'titel'       => 'Beleg',
					'breite'      => 14,
					'ausrichtung' => 'C',
				),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Fahrtkosten', 5, $this->geld( $summe ) ),
			'Keine Fahrten erfasst.'
		);
	}

	/**
	 * Tabelle Verpflegungsmehraufwand.
	 *
	 * @param PdfDokument $pdf Dokument.
	 * @param int         $id  Reise-ID.
	 */
	private function verpflegung( PdfDokument $pdf, int $id ): void {
		$tagesarten = $this->berechnung->tagesarten();
		$tage       = $this->reisen->positionen( 'verpflegung', $id );
		$summe      = 0.0;
		$zeilen     = array();

		// Nicht abgerechnet und keine Tage: Abschnitt weglassen.
		if ( empty( $tage ) && ! $this->saetze->verpflegung_abrechnen( $this->mandanten->mandant_der_reise( $id ) ) ) {
			return;
		}

		foreach ( $tage as $tag ) {
			$summe   += (float) $tag->betrag;
			$zeilen[] = array(
				mysql2date( 'D, d.m.Y', $tag->datum ),
				( $tagesarten[ $tag->tagesart ] ?? $tag->tagesart ) . ( (float) $tag->pauschale <= 0 ? ' (bis 8 Std.)' : '' ),
				$this->geld( (float) $tag->pauschale ),
				$tag->fruehstueck ? 'x' : '',
				$tag->mittagessen ? 'x' : '',
				$tag->abendessen ? 'x' : '',
				(float) $tag->kuerzung > 0 ? '- ' . $this->geld( (float) $tag->kuerzung ) : '–',
				$this->geld( (float) $tag->betrag ),
			);
		}

		$pdf->ueberschrift( 'Verpflegungsmehraufwand' );
		$pdf->tabelle(
			array(
				array(
					'titel'  => 'Datum',
					'breite' => 27,
				),
				array(
					'titel'  => 'Tagesart',
					'breite' => 37,
				),
				array(
					'titel'       => 'Pauschale',
					'breite'      => 22,
					'ausrichtung' => 'R',
				),
				array(
					'titel'       => 'Frühst.',
					'breite'      => 15,
					'ausrichtung' => 'C',
				),
				array(
					'titel'       => 'Mittag',
					'breite'      => 15,
					'ausrichtung' => 'C',
				),
				array(
					'titel'       => 'Abend',
					'breite'      => 15,
					'ausrichtung' => 'C',
				),
				array(
					'titel'       => 'Kürzung',
					'breite'      => 25,
					'ausrichtung' => 'R',
				),
				array(
					'titel'       => 'Betrag',
					'breite'      => 24,
					'ausrichtung' => 'R',
				),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Verpflegung', 7, $this->geld( $summe ) ),
			'Keine Verpflegungstage.'
		);

		$pdf->SetFont( 'Helvetica', 'I', 8 );
		$pdf->SetTextColor( 110, 110, 110 );
		$pdf->MultiCell( 0, 4, PdfDokument::kodieren( 'x = Mahlzeit wurde gestellt; die Pauschale wird um den gesetzlichen Anteil gekürzt.' ) );
		$pdf->SetTextColor( 0, 0, 0 );
	}

	/**
	 * Tabelle Übernachtungen.
	 *
	 * @param PdfDokument        $pdf     Dokument.
	 * @param int                $id      Reise-ID.
	 * @param array<int, string> $nummern Beleg-ID => Belegnummer.
	 */
	private function uebernachtungen( PdfDokument $pdf, int $id, array $nummern ): void {
		$naechte = $this->reisen->positionen( 'uebernachtungen', $id );
		$summe   = 0.0;
		$zeilen  = array();

		// Nicht abgerechnet und keine Übernachtungen: Abschnitt weglassen.
		if ( empty( $naechte ) && ! $this->saetze->uebernachtungen_abrechnen( $this->mandanten->mandant_der_reise( $id ) ) ) {
			return;
		}

		foreach ( $naechte as $nacht ) {
			$summe   += (float) $nacht->betrag;
			$zeilen[] = array(
				mysql2date( 'd.m.Y', $nacht->datum ),
				(string) (int) $nacht->naechte,
				(string) $nacht->unterkunft,
				$nacht->fruehstueck_inklusive ? 'ja' : 'nein',
				$this->geld( (float) $nacht->betrag ),
				$nummern[ (int) $nacht->beleg_id ] ?? '–',
			);
		}

		$pdf->ueberschrift( 'Übernachtungen' );
		$pdf->tabelle(
			array(
				array(
					'titel'  => 'Anreise',
					'breite' => 22,
				),
				array(
					'titel'       => 'Nächte',
					'breite'      => 16,
					'ausrichtung' => 'R',
				),
				array(
					'titel'  => 'Unterkunft',
					'breite' => 80,
				),
				array(
					'titel'       => 'Frühstück inkl.',
					'breite'      => 24,
					'ausrichtung' => 'C',
				),
				array(
					'titel'       => 'Betrag',
					'breite'      => 24,
					'ausrichtung' => 'R',
				),
				array(
					'titel'       => 'Beleg',
					'breite'      => 14,
					'ausrichtung' => 'C',
				),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Übernachtungen', 4, $this->geld( $summe ) ),
			'Keine Übernachtungen erfasst.'
		);
	}

	/**
	 * Tabelle Spesen (Beleg optional).
	 *
	 * @param PdfDokument        $pdf     Dokument.
	 * @param int                $id      Reise-ID.
	 * @param array<int, string> $nummern Beleg-ID => Belegnummer.
	 */
	private function spesen( PdfDokument $pdf, int $id, array $nummern ): void {
		$summe  = 0.0;
		$zeilen = array();

		foreach ( $this->reisen->positionen( 'spesen', $id ) as $spese ) {
			$summe   += (float) $spese->betrag;
			$zeilen[] = array(
				null !== $spese->datum ? mysql2date( 'd.m.Y', $spese->datum ) : '–',
				Spesenarten::text( $spese ),
				$this->geld( (float) $spese->betrag ),
				$nummern[ (int) $spese->beleg_id ] ?? '–',
			);
		}

		$pdf->ueberschrift( 'Spesen' );
		$pdf->tabelle(
			array(
				array(
					'titel'  => 'Datum',
					'breite' => 20,
				),
				array(
					'titel'  => 'Spesenart',
					'breite' => 122,
				),
				array(
					'titel'       => 'Betrag',
					'breite'      => 24,
					'ausrichtung' => 'R',
				),
				array(
					'titel'       => 'Beleg',
					'breite'      => 14,
					'ausrichtung' => 'C',
				),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Spesen', 2, $this->geld( $summe ) ),
			'Keine Spesen erfasst.'
		);
	}

	/**
	 * Zusammenfassung der Summen.
	 *
	 * @param PdfDokument $pdf Dokument.
	 * @param int         $id  Reise-ID.
	 */
	private function summen( PdfDokument $pdf, int $id ): void {
		$summen = $this->reisen->summen( $id );

		$pdf->ueberschrift( 'Zusammenfassung' );
		$pdf->tabelle(
			array(
				array(
					'titel'  => 'Kostenart',
					'breite' => 80,
				),
				array(
					'titel'       => 'Betrag',
					'breite'      => 30,
					'ausrichtung' => 'R',
				),
			),
			array_values(
				array_filter(
					array(
						array( 'Fahrtkosten', $this->geld( $summen['fahrtkosten'] ) ),
						// Nicht abgerechnete Kostenarten nur, wenn die Reise noch Beträge dazu hat.
						$this->saetze->verpflegung_abrechnen( $this->mandanten->mandant_der_reise( $id ) ) || $summen['verpflegung'] > 0 ? array( 'Verpflegungsmehraufwand', $this->geld( $summen['verpflegung'] ) ) : null,
						$this->saetze->uebernachtungen_abrechnen( $this->mandanten->mandant_der_reise( $id ) ) || $summen['uebernachtungen'] > 0 ? array( 'Übernachtungen', $this->geld( $summen['uebernachtungen'] ) ) : null,
						array( 'Spesen', $this->geld( $summen['spesen'] ) ),
					)
				)
			),
			array( 'Erstattungsbetrag', 1, $this->geld( $summen['gesamt'] ) )
		);
	}

	/**
	 * Verlauf: eingereicht, entschieden, erstattet.
	 *
	 * @param PdfDokument $pdf   Dokument.
	 * @param object      $reise Reise.
	 */
	private function verlauf( PdfDokument $pdf, object $reise ): void {
		$felder = array();

		if ( ! empty( $reise->eingereicht_am ) ) {
			$felder[] = array( 'Eingereicht', sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->eingereicht_am ) . ' Uhr', $this->benutzername( (int) $reise->benutzer_id ) ) );
		}
		if ( ! empty( $reise->entschieden_am ) ) {
			$felder[] = array(
				Status::ABGELEHNT === $reise->status ? 'Abgelehnt' : 'Genehmigt',
				sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->entschieden_am ) . ' Uhr', $this->benutzername( (int) $reise->entschieden_von ) ) . ( Status::selbst_entschieden( $reise ) ? self::OHNE_VIER_AUGEN : '' ),
			);
		}
		if ( ! empty( $reise->ablehnungsgrund ) ) {
			$felder[] = array( 'Begründung', (string) $reise->ablehnungsgrund );
		}
		if ( ! empty( $reise->erstattet_am ) ) {
			$felder[] = array( 'Erstattet', sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->erstattet_am ) . ' Uhr', $this->benutzername( (int) $reise->erstattet_von ) ) . ( Status::selbst_erstattet( $reise ) ? self::OHNE_VIER_AUGEN : '' ) );
			if ( '' !== Status::erstattung_text( $reise ) ) {
				$felder[] = array( 'Erstattet auf', Status::erstattung_text( $reise ) );
			}
		}

		if ( ! empty( $reise->archiviert_am ) ) {
			$felder[] = array( 'Archiviert', sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->archiviert_am ) . ' Uhr', $this->benutzername( (int) $reise->archiviert_von ) ) );
		}

		if ( empty( $felder ) ) {
			return;
		}

		$pdf->ueberschrift( 'Verlauf' );
		$pdf->felder( $felder );
	}

	/**
	 * Liste der Belege (die Dateien folgen als Anlage).
	 *
	 * @param PdfDokument        $pdf     Dokument.
	 * @param object[]           $belege  Belege.
	 * @param array<int, string> $nummern Beleg-ID => Belegnummer.
	 */
	private function belegliste( PdfDokument $pdf, array $belege, array $nummern ): void {
		$zeilen = array();
		foreach ( $belege as $beleg ) {
			$zeilen[] = array(
				$nummern[ (int) $beleg->id ],
				(string) $beleg->dateiname_original,
				(string) $beleg->beschreibung,
				mysql2date( 'd.m.Y', $beleg->hochgeladen_am ),
			);
		}

		$pdf->ueberschrift( 'Belege' );
		$pdf->tabelle(
			array(
				array(
					'titel'  => 'Nr.',
					'breite' => 12,
				),
				array(
					'titel'  => 'Datei',
					'breite' => 70,
				),
				array(
					'titel'  => 'Beschreibung',
					'breite' => 76,
				),
				array(
					'titel'  => 'Hochgeladen',
					'breite' => 22,
				),
			),
			$zeilen,
			null,
			'Keine Belege hochgeladen.'
		);

		if ( ! empty( $zeilen ) ) {
			$pdf->SetFont( 'Helvetica', 'I', 8 );
			$pdf->SetTextColor( 110, 110, 110 );
			$pdf->MultiCell( 0, 4, PdfDokument::kodieren( 'Die Belege folgen als Anlage in dieser Reihenfolge.' ) );
			$pdf->SetTextColor( 0, 0, 0 );
		}
	}

	/**
	 * Betrag im deutschen Format.
	 *
	 * @param float $betrag Betrag.
	 * @return string
	 */
	private function geld( float $betrag ): string {
		return $this->zahl( $betrag, 2 ) . ' €';
	}

	/**
	 * Zahl im deutschen Format (unabhängig von der Sprache der Website).
	 *
	 * @param float $zahl         Zahl.
	 * @param int   $nachkomma    Nachkommastellen.
	 * @return string
	 */
	private function zahl( float $zahl, int $nachkomma ): string {
		return number_format( $zahl, $nachkomma, ',', '.' );
	}

	/**
	 * Anzeigename eines Benutzers.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return string
	 */
	private function benutzername( int $benutzer_id ): string {
		$benutzer = get_userdata( $benutzer_id );

		return $benutzer ? $benutzer->display_name : sprintf( 'Benutzer #%d', $benutzer_id );
	}
}
