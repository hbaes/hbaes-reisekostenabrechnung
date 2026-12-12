<?php
/**
 * PDF-Ausgabe einer Reisekostenabrechnung samt Belegen.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erzeugt das PDF (Abrechnung + Belege als Anlage) und liefert es aus.
 *
 * Die Bibliotheken FPDF und FPDI (lib/) werden erst hier geladen, nicht bei jedem Seitenaufruf.
 */
final class Hbaes_Reisekosten_Pdf {

	/**
	 * Liefert das PDF nach Rechteprüfung als Download aus und beendet die Anfrage.
	 *
	 * @param int $reise_id    Reise-ID.
	 * @param int $benutzer_id Handelnder Benutzer.
	 */
	public static function ausliefern( int $reise_id, int $benutzer_id ): void {
		$reise = Hbaes_Reisekosten_Reisen::holen( $reise_id );
		if ( null === $reise ) {
			wp_die( esc_html__( 'Die Reise wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 404 ) );
		}

		if ( ! Hbaes_Reisekosten_Status::darf_ansehen( $reise, $benutzer_id ) ) {
			Hbaes_Reisekosten_Reisen::zugriff_verweigert( 'PDF herunterladen', $reise_id, $benutzer_id );
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}

		wp_raise_memory_limit( 'admin' );

		try {
			$ergebnis = self::erzeugen( $reise );
		} catch ( \Throwable $fehler ) {
			Hbaes_Reisekosten_Log::fehler(
				'pdf',
				sprintf( 'PDF der Reise #%d konnte nicht erzeugt werden.', $reise_id ),
				array( 'fehler' => $fehler->getMessage() )
			);
			wp_die( esc_html__( 'Das PDF konnte nicht erzeugt werden. Details stehen im Protokoll.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 500 ) );
		}

		Hbaes_Reisekosten_Log::info(
			'pdf',
			sprintf( 'PDF der Reise #%d „%s“ heruntergeladen (%d Seiten, %s).', $reise_id, $reise->zweck, $ergebnis['seiten'], size_format( strlen( $ergebnis['pdf'] ) ) ),
			array(
				'reise_id'          => $reise_id,
				'status'            => $reise->status,
				'belege_eingebettet' => $ergebnis['eingebettet'],
				'belege_fehlerhaft'  => $ergebnis['fehlerhaft'],
			)
		);

		$dateiname = self::dateiname( $reise );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $dateiname . '"' );
		header( 'Content-Length: ' . (string) strlen( $ergebnis['pdf'] ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $ergebnis['pdf']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binärdaten (PDF).
		exit;
	}

	/**
	 * Erzeugt das PDF. Prüft keine Rechte – das ist Aufgabe des Aufrufers.
	 *
	 * @param object $reise Reise.
	 * @return array{pdf: string, seiten: int, eingebettet: int[], fehlerhaft: array<int, string>}
	 */
	public static function erzeugen( object $reise ): array {
		self::bibliotheken_laden();

		$id     = (int) $reise->id;
		$belege = Hbaes_Reisekosten_Belege::fuer_reise( $id );
		$status = Hbaes_Reisekosten_Status::bezeichnungen();

		// Belege fortlaufend nummerieren (B1, B2 …), damit Positionen darauf verweisen können.
		$nummern = array();
		foreach ( $belege as $i => $beleg ) {
			$nummern[ (int) $beleg->id ] = 'B' . ( $i + 1 );
		}

		$pdf = new Hbaes_Reisekosten_Pdf_Dokument( 'P', 'mm', 'A4' );
		$pdf->SetMargins( 15, 20, 15 );
		$pdf->SetAutoPageBreak( true, 20 );
		$pdf->AliasNbPages();
		$pdf->SetTitle( sprintf( 'Reisekostenabrechnung #%d – %s', $id, $reise->zweck ), true );
		$pdf->SetAuthor( self::benutzername( (int) $reise->benutzer_id ), true );
		$pdf->SetCreator( 'Reisekostenabrechnung (WordPress)', true );

		$pdf->kopf_links    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$pdf->kopf_rechts   = sprintf( 'Reisekostenabrechnung #%d', $id );
		$pdf->fuss_links    = sprintf( 'Erstellt am %s von %s', wp_date( 'd.m.Y H:i' ), self::benutzername( get_current_user_id() ) );
		$pdf->wasserzeichen = match ( $reise->status ) {
			Hbaes_Reisekosten_Status::ENTWURF   => 'ENTWURF',
			Hbaes_Reisekosten_Status::ABGELEHNT => 'ABGELEHNT',
			default                             => '',
		};

		$pdf->AddPage();
		self::kopf( $pdf, $reise, $status );
		self::fahrtkosten( $pdf, $id, $nummern );
		self::verpflegung( $pdf, $id );
		self::uebernachtungen( $pdf, $id, $nummern );
		self::spesen( $pdf, $id, $nummern );
		self::summen( $pdf, $id );
		self::verlauf( $pdf, $reise );
		self::belegliste( $pdf, $belege, $nummern );

		// Anlagen: ohne Wasserzeichen, damit die Belege lesbar bleiben.
		$pdf->wasserzeichen = '';
		$eingebettet        = array();
		$fehlerhaft         = array();
		foreach ( $belege as $beleg ) {
			$fehler = self::anlage( $pdf, $beleg, $nummern[ (int) $beleg->id ] );
			if ( null === $fehler ) {
				$eingebettet[] = (int) $beleg->id;
			} else {
				$fehlerhaft[ (int) $beleg->id ] = $fehler;
			}
		}

		if ( ! empty( $fehlerhaft ) ) {
			Hbaes_Reisekosten_Log::warnung(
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
	 * Dateiname für den Download (nur ASCII, ohne Anführungszeichen).
	 *
	 * @param object $reise Reise.
	 * @return string
	 */
	public static function dateiname( object $reise ): string {
		$teil = sanitize_title( remove_accents( (string) $reise->zweck ) );
		$teil = substr( preg_replace( '/[^a-z0-9-]/', '', $teil ) ?? '', 0, 60 );

		return sprintf( 'Reisekostenabrechnung-%d%s.pdf', (int) $reise->id, '' !== $teil ? '-' . $teil : '' );
	}

	/**
	 * Lädt FPDF und FPDI (einmalig).
	 */
	private static function bibliotheken_laden(): void {
		if ( ! class_exists( 'FPDF', false ) ) {
			if ( ! defined( 'FPDF_FONTPATH' ) ) {
				define( 'FPDF_FONTPATH', HBAES_REISEKOSTEN_DIR . 'lib/fpdf/font/' );
			}
			require_once HBAES_REISEKOSTEN_DIR . 'lib/fpdf/fpdf.php';
		}
		require_once HBAES_REISEKOSTEN_DIR . 'lib/fpdi/src/autoload.php';
		require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-pdf-dokument.php';
	}

	/* =====================================================================
	 * Abschnitte
	 * ================================================================== */

	/**
	 * Titel, Status und Kopfdaten.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf    Dokument.
	 * @param object                         $reise  Reise.
	 * @param array<string, string>          $status Statusbezeichnungen.
	 */
	private static function kopf( Hbaes_Reisekosten_Pdf_Dokument $pdf, object $reise, array $status ): void {
		$pdf->SetFont( 'Helvetica', 'B', 16 );
		$pdf->Cell( 0, 9, Hbaes_Reisekosten_Pdf_Dokument::kodieren( 'Reisekostenabrechnung' ), 0, 1 );
		$pdf->SetFont( 'Helvetica', '', 11 );
		$pdf->MultiCell( 0, 6, Hbaes_Reisekosten_Pdf_Dokument::kodieren( (string) $reise->zweck ) );
		$pdf->Ln( 2 );

		// Statuskasten: grün bei genehmigt/erstattet, rot bei abgelehnt, sonst grau.
		$farbe = match ( $reise->status ) {
			Hbaes_Reisekosten_Status::GENEHMIGT, Hbaes_Reisekosten_Status::ERSTATTET => array( 223, 240, 216 ),
			Hbaes_Reisekosten_Status::ABGELEHNT => array( 248, 215, 218 ),
			default                             => array( 238, 238, 238 ),
		};
		$text = sprintf( 'Status: %s', $status[ $reise->status ] ?? $reise->status );
		if ( Hbaes_Reisekosten_Status::ENTWURF === $reise->status ) {
			$text .= ' – noch nicht eingereicht, nicht zur Abrechnung geeignet';
		}
		$pdf->SetFont( 'Helvetica', 'B', 10 );
		$pdf->SetFillColor( ...$farbe );
		$pdf->Cell( 0, 8, Hbaes_Reisekosten_Pdf_Dokument::kodieren( $text ), 0, 1, 'L', true );
		$pdf->Ln( 3 );

		$felder = array(
			array( 'Antragsteller', self::benutzername( (int) $reise->benutzer_id ) ),
			array( 'Reiseziel', (string) $reise->reiseziel ),
		);
		if ( '' !== trim( (string) ( $reise->mitreisende ?? '' ) ) ) {
			$felder[] = array( 'Mitreisende', (string) $reise->mitreisende );
		}
		array_push(
			$felder,
			array( 'Beginn', mysql2date( 'd.m.Y, H:i', $reise->beginn ) . ' Uhr' ),
			array( 'Ende', mysql2date( 'd.m.Y, H:i', $reise->ende ) . ' Uhr' ),
			array( 'Dauer', Hbaes_Reisekosten_Berechnung::dauer_text( Hbaes_Reisekosten_Reisen::dauer( $reise ) ) ),
			array( 'Reise-Nr.', '#' . (int) $reise->id )
		);
		if ( '' !== trim( (string) $reise->bemerkung ) ) {
			$felder[] = array( 'Bemerkung', (string) $reise->bemerkung );
		}
		$pdf->felder( $felder );
	}

	/**
	 * Tabelle Fahrtkosten.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf     Dokument.
	 * @param int                            $id      Reise-ID.
	 * @param array<int, string>             $nummern Beleg-ID => Belegnummer.
	 */
	private static function fahrtkosten( Hbaes_Reisekosten_Pdf_Dokument $pdf, int $id, array $nummern ): void {
		$verkehrsmittel = Hbaes_Reisekosten_Berechnung::verkehrsmittel();
		$fahrten        = Hbaes_Reisekosten_Reisen::positionen( 'fahrtkosten', $id );
		$summe          = 0.0;
		$zeilen         = array();

		foreach ( $fahrten as $fahrt ) {
			$summe   += (float) $fahrt->betrag;
			$zeilen[] = array(
				mysql2date( 'd.m.Y', $fahrt->datum ),
				$verkehrsmittel[ $fahrt->verkehrsmittel ] ?? $fahrt->verkehrsmittel,
				(string) $fahrt->strecke,
				null !== $fahrt->kilometer ? self::zahl( (float) $fahrt->kilometer, 1 ) : '–',
				null !== $fahrt->km_satz ? self::zahl( (float) $fahrt->km_satz, 2 ) . ' €' : '–',
				self::geld( (float) $fahrt->betrag ),
				$nummern[ (int) $fahrt->beleg_id ] ?? '–',
			);
		}

		$pdf->ueberschrift( 'Fahrtkosten' );
		$pdf->tabelle(
			array(
				array( 'titel' => 'Datum', 'breite' => 20 ),
				array( 'titel' => 'Verkehrsmittel', 'breite' => 30 ),
				array( 'titel' => 'Strecke', 'breite' => 59 ),
				array( 'titel' => 'km', 'breite' => 16, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Satz/km', 'breite' => 17, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Betrag', 'breite' => 24, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Beleg', 'breite' => 14, 'ausrichtung' => 'C' ),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Fahrtkosten', 5, self::geld( $summe ) ),
			'Keine Fahrten erfasst.'
		);
	}

	/**
	 * Tabelle Verpflegungsmehraufwand.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf Dokument.
	 * @param int                            $id  Reise-ID.
	 */
	private static function verpflegung( Hbaes_Reisekosten_Pdf_Dokument $pdf, int $id ): void {
		$tagesarten = Hbaes_Reisekosten_Berechnung::tagesarten();
		$tage       = Hbaes_Reisekosten_Reisen::positionen( 'verpflegung', $id );
		$summe      = 0.0;
		$zeilen     = array();

		foreach ( $tage as $tag ) {
			$summe   += (float) $tag->betrag;
			$zeilen[] = array(
				mysql2date( 'D, d.m.Y', $tag->datum ),
				( $tagesarten[ $tag->tagesart ] ?? $tag->tagesart ) . ( (float) $tag->pauschale <= 0 ? ' (bis 8 Std.)' : '' ),
				self::geld( (float) $tag->pauschale ),
				$tag->fruehstueck ? 'x' : '',
				$tag->mittagessen ? 'x' : '',
				$tag->abendessen ? 'x' : '',
				(float) $tag->kuerzung > 0 ? '- ' . self::geld( (float) $tag->kuerzung ) : '–',
				self::geld( (float) $tag->betrag ),
			);
		}

		$pdf->ueberschrift( 'Verpflegungsmehraufwand' );
		$pdf->tabelle(
			array(
				array( 'titel' => 'Datum', 'breite' => 27 ),
				array( 'titel' => 'Tagesart', 'breite' => 37 ),
				array( 'titel' => 'Pauschale', 'breite' => 22, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Frühst.', 'breite' => 15, 'ausrichtung' => 'C' ),
				array( 'titel' => 'Mittag', 'breite' => 15, 'ausrichtung' => 'C' ),
				array( 'titel' => 'Abend', 'breite' => 15, 'ausrichtung' => 'C' ),
				array( 'titel' => 'Kürzung', 'breite' => 25, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Betrag', 'breite' => 24, 'ausrichtung' => 'R' ),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Verpflegung', 7, self::geld( $summe ) ),
			'Keine Verpflegungstage.'
		);

		$pdf->SetFont( 'Helvetica', 'I', 8 );
		$pdf->SetTextColor( 110, 110, 110 );
		$pdf->MultiCell( 0, 4, Hbaes_Reisekosten_Pdf_Dokument::kodieren( 'x = Mahlzeit wurde gestellt; die Pauschale wird um den gesetzlichen Anteil gekürzt.' ) );
		$pdf->SetTextColor( 0, 0, 0 );
	}

	/**
	 * Tabelle Übernachtungen.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf     Dokument.
	 * @param int                            $id      Reise-ID.
	 * @param array<int, string>             $nummern Beleg-ID => Belegnummer.
	 */
	private static function uebernachtungen( Hbaes_Reisekosten_Pdf_Dokument $pdf, int $id, array $nummern ): void {
		$naechte = Hbaes_Reisekosten_Reisen::positionen( 'uebernachtungen', $id );
		$summe   = 0.0;
		$zeilen  = array();

		foreach ( $naechte as $nacht ) {
			$summe   += (float) $nacht->betrag;
			$zeilen[] = array(
				mysql2date( 'd.m.Y', $nacht->datum ),
				(string) (int) $nacht->naechte,
				(string) $nacht->unterkunft,
				$nacht->fruehstueck_inklusive ? 'ja' : 'nein',
				self::geld( (float) $nacht->betrag ),
				$nummern[ (int) $nacht->beleg_id ] ?? '–',
			);
		}

		$pdf->ueberschrift( 'Übernachtungen' );
		$pdf->tabelle(
			array(
				array( 'titel' => 'Anreise', 'breite' => 22 ),
				array( 'titel' => 'Nächte', 'breite' => 16, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Unterkunft', 'breite' => 80 ),
				array( 'titel' => 'Frühstück inkl.', 'breite' => 24, 'ausrichtung' => 'C' ),
				array( 'titel' => 'Betrag', 'breite' => 24, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Beleg', 'breite' => 14, 'ausrichtung' => 'C' ),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Übernachtungen', 4, self::geld( $summe ) ),
			'Keine Übernachtungen erfasst.'
		);
	}

	/**
	 * Tabelle Spesen (Beleg optional).
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf     Dokument.
	 * @param int                            $id      Reise-ID.
	 * @param array<int, string>             $nummern Beleg-ID => Belegnummer.
	 */
	private static function spesen( Hbaes_Reisekosten_Pdf_Dokument $pdf, int $id, array $nummern ): void {
		$summe  = 0.0;
		$zeilen = array();

		foreach ( Hbaes_Reisekosten_Reisen::positionen( 'spesen', $id ) as $spese ) {
			$summe   += (float) $spese->betrag;
			$zeilen[] = array(
				(string) $spese->spesenart,
				self::geld( (float) $spese->betrag ),
				$nummern[ (int) $spese->beleg_id ] ?? '–',
			);
		}

		$pdf->ueberschrift( 'Spesen' );
		$pdf->tabelle(
			array(
				array( 'titel' => 'Spesenart', 'breite' => 142 ),
				array( 'titel' => 'Betrag', 'breite' => 24, 'ausrichtung' => 'R' ),
				array( 'titel' => 'Beleg', 'breite' => 14, 'ausrichtung' => 'C' ),
			),
			$zeilen,
			empty( $zeilen ) ? null : array( 'Summe Spesen', 1, self::geld( $summe ) ),
			'Keine Spesen erfasst.'
		);
	}

	/**
	 * Zusammenfassung der Summen.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf Dokument.
	 * @param int                            $id  Reise-ID.
	 */
	private static function summen( Hbaes_Reisekosten_Pdf_Dokument $pdf, int $id ): void {
		$summen = Hbaes_Reisekosten_Reisen::summen( $id );

		$pdf->ueberschrift( 'Zusammenfassung' );
		$pdf->tabelle(
			array(
				array( 'titel' => 'Kostenart', 'breite' => 80 ),
				array( 'titel' => 'Betrag', 'breite' => 30, 'ausrichtung' => 'R' ),
			),
			array(
				array( 'Fahrtkosten', self::geld( $summen['fahrtkosten'] ) ),
				array( 'Verpflegungsmehraufwand', self::geld( $summen['verpflegung'] ) ),
				array( 'Übernachtungen', self::geld( $summen['uebernachtungen'] ) ),
				array( 'Spesen', self::geld( $summen['spesen'] ) ),
			),
			array( 'Erstattungsbetrag', 1, self::geld( $summen['gesamt'] ) )
		);
	}

	/**
	 * Verlauf: eingereicht, entschieden, erstattet.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf   Dokument.
	 * @param object                         $reise Reise.
	 */
	private static function verlauf( Hbaes_Reisekosten_Pdf_Dokument $pdf, object $reise ): void {
		$felder = array();

		if ( ! empty( $reise->eingereicht_am ) ) {
			$felder[] = array( 'Eingereicht', sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->eingereicht_am ) . ' Uhr', self::benutzername( (int) $reise->benutzer_id ) ) );
		}
		if ( ! empty( $reise->entschieden_am ) ) {
			$felder[] = array(
				Hbaes_Reisekosten_Status::ABGELEHNT === $reise->status ? 'Abgelehnt' : 'Genehmigt',
				sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->entschieden_am ) . ' Uhr', self::benutzername( (int) $reise->entschieden_von ) ),
			);
		}
		if ( ! empty( $reise->ablehnungsgrund ) ) {
			$felder[] = array( 'Begründung', (string) $reise->ablehnungsgrund );
		}
		if ( ! empty( $reise->erstattet_am ) ) {
			$felder[] = array( 'Erstattet', sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->erstattet_am ) . ' Uhr', self::benutzername( (int) $reise->erstattet_von ) ) );
		}

		if ( ! empty( $reise->archiviert_am ) ) {
			$felder[] = array( 'Archiviert', sprintf( '%s von %s', mysql2date( 'd.m.Y, H:i', $reise->archiviert_am ) . ' Uhr', self::benutzername( (int) $reise->archiviert_von ) ) );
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
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf     Dokument.
	 * @param object[]                       $belege  Belege.
	 * @param array<int, string>             $nummern Beleg-ID => Belegnummer.
	 */
	private static function belegliste( Hbaes_Reisekosten_Pdf_Dokument $pdf, array $belege, array $nummern ): void {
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
				array( 'titel' => 'Nr.', 'breite' => 12 ),
				array( 'titel' => 'Datei', 'breite' => 70 ),
				array( 'titel' => 'Beschreibung', 'breite' => 76 ),
				array( 'titel' => 'Hochgeladen', 'breite' => 22 ),
			),
			$zeilen,
			null,
			'Keine Belege hochgeladen.'
		);

		if ( ! empty( $zeilen ) ) {
			$pdf->SetFont( 'Helvetica', 'I', 8 );
			$pdf->SetTextColor( 110, 110, 110 );
			$pdf->MultiCell( 0, 4, Hbaes_Reisekosten_Pdf_Dokument::kodieren( 'Die Belege folgen als Anlage in dieser Reihenfolge.' ) );
			$pdf->SetTextColor( 0, 0, 0 );
		}
	}

	/* =====================================================================
	 * Anlagen
	 * ================================================================== */

	/**
	 * Hängt einen Beleg an. Liefert null bei Erfolg, sonst den Fehlergrund (dann steht eine Hinweisseite im PDF).
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf    Dokument.
	 * @param object                         $beleg  Beleg.
	 * @param string                         $nummer Belegnummer (B1 …).
	 * @return string|null
	 */
	private static function anlage( Hbaes_Reisekosten_Pdf_Dokument $pdf, object $beleg, string $nummer ): ?string {
		$titel = sprintf( 'Anlage %s: %s', $nummer, $beleg->dateiname_original );
		if ( '' !== (string) $beleg->beschreibung ) {
			$titel .= ' – ' . $beleg->beschreibung;
		}

		$pfad = Hbaes_Reisekosten_Belege::pfad( $beleg );
		if ( null === $pfad ) {
			self::hinweisseite( $pdf, $titel, 'Die Belegdatei ist nicht vorhanden.' );
			return 'Datei fehlt';
		}

		try {
			if ( 'application/pdf' === $beleg->mime_typ ) {
				self::pdf_anhaengen( $pdf, $pfad, $titel );
			} else {
				self::bild_anhaengen( $pdf, $pfad, (string) $beleg->mime_typ, $titel );
			}
		} catch ( \Throwable $fehler ) {
			// Z. B. PDF mit komprimierter Querverweistabelle (kann das freie FPDI nicht) oder verschlüsselt:
			// Originaldatei als Dateianhang einbetten, damit nichts verloren geht.
			$pdf->naechste_ohne_rahmen = false;
			$anhang                    = self::anhang_name( $beleg, $nummer );
			$pdf->anhang_hinzufuegen( $pfad, $anhang, $titel, (string) $beleg->mime_typ );
			self::hinweisseite(
				$pdf,
				$titel,
				sprintf(
					"Dieser Beleg kann nicht als Seite dargestellt werden. Die Originaldatei ist als Dateianhang „%s“ in diesem PDF enthalten.\nÖffnen über die Büroklammer bzw. die Anhänge-Leiste des PDF-Readers (z. B. Adobe Acrobat Reader, Firefox). Alternativ kann der Beleg in der Reisekostenabrechnung einzeln heruntergeladen werden.",
					$anhang
				)
			);
			return $fehler->getMessage();
		}

		return null;
	}

	/**
	 * Dateiname eines Belegs als Anhang, mit Belegnummer davor (z. B. „B3-Rechnung.pdf“).
	 *
	 * @param object $beleg  Beleg.
	 * @param string $nummer Belegnummer.
	 * @return string
	 */
	private static function anhang_name( object $beleg, string $nummer ): string {
		$name = str_replace( array( '/', '\\', '"', "\r", "\n" ), '', (string) $beleg->dateiname_original );

		return $nummer . '-' . ( '' !== $name ? $name : 'beleg' );
	}

	/**
	 * Bild (JPG/PNG) auf eine eigene Seite, eingepasst unter der Überschrift.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf   Dokument.
	 * @param string                         $pfad  Absoluter Pfad.
	 * @param string                         $mime  MIME-Typ.
	 * @param string                         $titel Überschrift.
	 */
	private static function bild_anhaengen( Hbaes_Reisekosten_Pdf_Dokument $pdf, string $pfad, string $mime, string $titel ): void {
		$groesse = getimagesize( $pfad );
		if ( false === $groesse || $groesse[0] <= 0 || $groesse[1] <= 0 ) {
			throw new RuntimeException( 'Bildgröße nicht lesbar' );
		}

		// FPDF kann keine Interlaced- und 16-Bit-PNGs: vorher über GD in ein einfaches PNG umwandeln.
		$temp = null;
		if ( 'image/png' === $mime && self::png_braucht_umwandlung( $pfad ) ) {
			$temp = self::png_umwandeln( $pfad );
			$pfad = $temp;
		}

		try {
			self::bild_seite( $pdf, $pfad, $mime, $titel, $groesse );
		} finally {
			if ( null !== $temp ) {
				wp_delete_file( $temp );
			}
		}
	}

	/**
	 * Seite mit eingepasstem Bild.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf     Dokument.
	 * @param string                         $pfad    Absoluter Pfad.
	 * @param string                         $mime    MIME-Typ.
	 * @param string                         $titel   Überschrift.
	 * @param array<int|string, mixed>       $groesse Ergebnis von getimagesize().
	 */
	private static function bild_seite( Hbaes_Reisekosten_Pdf_Dokument $pdf, string $pfad, string $mime, string $titel, array $groesse ): void {
		// Querformat für breite Bilder.
		$quer = $groesse[0] > $groesse[1] * 1.15;
		$pdf->AddPage( $quer ? 'L' : 'P' );
		self::anlagen_titel( $pdf, $titel );

		$max_b = $pdf->GetPageWidth() - 30;
		$max_h = $pdf->unterkante() - $pdf->GetY() - 2;
		$faktor = min( $max_b / $groesse[0], $max_h / $groesse[1] );

		// Kleine Bilder nicht über ihre natürliche Größe (96 dpi) hinaus aufblasen.
		$faktor = min( $faktor, 25.4 / 96 * 2 );

		$breite = $groesse[0] * $faktor;
		$hoehe  = $groesse[1] * $faktor;
		$x      = ( $pdf->GetPageWidth() - $breite ) / 2;

		$pdf->Image( $pfad, $x, $pdf->GetY() + 1, $breite, $hoehe, 'image/png' === $mime ? 'PNG' : 'JPG' );
	}

	/**
	 * Prüft im PNG-Kopf (IHDR) auf 16 Bit Farbtiefe oder Interlacing.
	 *
	 * @param string $pfad Absoluter Pfad.
	 * @return bool
	 */
	private static function png_braucht_umwandlung( string $pfad ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Lokale Datei, nur die ersten Bytes.
		$kopf = file_get_contents( $pfad, false, null, 0, 29 );
		if ( false === $kopf || strlen( $kopf ) < 29 ) {
			return false;
		}

		return ord( $kopf[24] ) > 8 || 0 !== ord( $kopf[28] );
	}

	/**
	 * Schreibt ein PNG über GD neu (8 Bit, ohne Interlacing) in eine temporäre Datei.
	 *
	 * @param string $pfad Absoluter Pfad.
	 * @return string Pfad der temporären Datei.
	 */
	private static function png_umwandeln( string $pfad ): string {
		if ( ! function_exists( 'imagecreatefrompng' ) ) {
			throw new RuntimeException( 'PNG-Format wird ohne GD nicht unterstützt' );
		}

		$bild = imagecreatefrompng( $pfad );
		if ( false === $bild ) {
			throw new RuntimeException( 'PNG nicht lesbar' );
		}
		imageinterlace( $bild, false );
		imagesavealpha( $bild, true );

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$temp = wp_tempnam( 'hbaes-rk-beleg.png' );
		$ok   = imagepng( $bild, $temp ); // GdImage wird automatisch freigegeben (imagedestroy ist ab PHP 8.5 veraltet).

		if ( ! $ok ) {
			wp_delete_file( $temp );
			throw new RuntimeException( 'PNG konnte nicht umgewandelt werden' );
		}

		return $temp;
	}

	/**
	 * Alle Seiten eines PDF-Belegs übernehmen, jeweils in Originalgröße mit kleinem Stempel.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf   Dokument.
	 * @param string                         $pfad  Absoluter Pfad.
	 * @param string                         $titel Überschrift.
	 */
	private static function pdf_anhaengen( Hbaes_Reisekosten_Pdf_Dokument $pdf, string $pfad, string $titel ): void {
		// Erst vollständig einlesen, damit bei einem defekten Beleg keine halbe Anlage entsteht.
		$anzahl = $pdf->setSourceFile( $pfad );
		$seiten = array();
		for ( $nr = 1; $nr <= $anzahl; $nr++ ) {
			$seiten[ $nr ] = $pdf->importPage( $nr );
		}

		foreach ( $seiten as $nr => $vorlage ) {
			$format                    = $pdf->getTemplateSize( $vorlage );
			$pdf->naechste_ohne_rahmen = true;
			$pdf->AddPage( $format['orientation'], array( $format['width'], $format['height'] ) );
			$pdf->useTemplate( $vorlage, 0, 0, $format['width'], $format['height'] );

			// Stempel oben links, damit die Seite der Abrechnung zugeordnet werden kann.
			$stempel = $titel . ( $anzahl > 1 ? sprintf( ' (Seite %d/%d)', $nr, $anzahl ) : '' );
			$pdf->SetFont( 'Helvetica', '', 7 );
			$text   = Hbaes_Reisekosten_Pdf_Dokument::kodieren( $stempel );
			$breite = min( $pdf->GetStringWidth( $text ) + 4, $format['width'] - 10 );
			$pdf->SetFillColor( 255, 255, 255 );
			$pdf->SetDrawColor( 150, 150, 150 );
			$pdf->SetXY( 5, 4 );
			$pdf->Cell( $breite, 5, $text, 1, 0, 'L', true );
		}
	}

	/**
	 * Überschrift einer Anlagenseite.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf   Dokument.
	 * @param string                         $titel Text.
	 */
	private static function anlagen_titel( Hbaes_Reisekosten_Pdf_Dokument $pdf, string $titel ): void {
		$pdf->SetFont( 'Helvetica', 'B', 11 );
		$pdf->MultiCell( 0, 6, Hbaes_Reisekosten_Pdf_Dokument::kodieren( $titel ) );
		$pdf->Ln( 2 );
	}

	/**
	 * Hinweisseite statt eines Belegs, der nicht eingebettet werden konnte.
	 *
	 * @param Hbaes_Reisekosten_Pdf_Dokument $pdf     Dokument.
	 * @param string                         $titel   Überschrift.
	 * @param string                         $hinweis Hinweistext.
	 */
	private static function hinweisseite( Hbaes_Reisekosten_Pdf_Dokument $pdf, string $titel, string $hinweis ): void {
		$pdf->AddPage( 'P' );
		self::anlagen_titel( $pdf, $titel );
		$pdf->SetFont( 'Helvetica', '', 10 );
		$pdf->SetFillColor( 252, 240, 216 );
		$pdf->MultiCell( 0, 5.5, Hbaes_Reisekosten_Pdf_Dokument::kodieren( $hinweis ), 0, 'L', true );
	}

	/* =====================================================================
	 * Formatierung
	 * ================================================================== */

	/**
	 * Betrag im deutschen Format.
	 *
	 * @param float $betrag Betrag.
	 * @return string
	 */
	private static function geld( float $betrag ): string {
		return self::zahl( $betrag, 2 ) . ' €';
	}

	/**
	 * Zahl im deutschen Format (unabhängig von der Sprache der Website).
	 *
	 * @param float $zahl         Zahl.
	 * @param int   $nachkomma    Nachkommastellen.
	 * @return string
	 */
	private static function zahl( float $zahl, int $nachkomma ): string {
		return number_format( $zahl, $nachkomma, ',', '.' );
	}

	/**
	 * Anzeigename eines Benutzers.
	 *
	 * @param int $benutzer_id Benutzer.
	 * @return string
	 */
	private static function benutzername( int $benutzer_id ): string {
		$benutzer = get_userdata( $benutzer_id );

		return $benutzer ? $benutzer->display_name : sprintf( 'Benutzer #%d', $benutzer_id );
	}
}
