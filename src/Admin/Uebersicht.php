<?php
/**
 * Übersicht aller sichtbaren Reisen, Archiv und die Handler für Jahresabschluss und Wieder-Öffnen.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Infrastruktur\Log;
use Hbaes\Reisekosten\Mandanten\Anzeige;
use Hbaes\Reisekosten\Mandanten\Kontext;
use Hbaes\Reisekosten\Mandanten\MandantRepository;
use Hbaes\Reisekosten\Rechte\Berechtigungen;
use Hbaes\Reisekosten\Rechte\Rollen;
use Hbaes\Reisekosten\Reisen\Archiv;
use Hbaes\Reisekosten\Reisen\ReiseRepository;
use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übersicht aller sichtbaren Reisen, Archiv und die Handler für Jahresabschluss und Wieder-Öffnen.
 */
final class Uebersicht {

	use SeitenHilfen;
	use Vorlagen;

	/**
	 * Slug der Übersicht.
	 */
	public const SLUG = 'hbaes-reisekosten-uebersicht';

	/**
	 * Slug des Archivs.
	 */
	public const SLUG_ARCHIV = 'hbaes-reisekosten-archiv';

	/**
	 * Einträge je Seite.
	 */

	/**
	 * GET-Parameter der Filter (werden auch an die Detailseite durchgereicht).
	 */
	public const FILTER = array( 'status', 'jahr', 'antragsteller', 'paged' );

	/**
	 * Adresse der Seite mit dem Block „Übersicht“ bzw. „Archiv“, solange er ausgegeben wird (null = Backend). Im Frontend heißen die
	 * Filter wie in ReisenSeite::FRONTEND_PARAMETER (rk_status, rk_jahr, rk_antragsteller, rk_seite).
	 */
	private ?string $frontend = null;

	/**
	 * Abhängigkeiten kommen über den Container.
	 *
	 * @param Log             $log    Protokoll.
	 * @param Berechtigungen  $rechte Rechteprüfung.
	 * @param ReiseRepository $reisen Lesezugriff auf Reisen und Positionen.
	 * @param Archiv          $archiv Jahresabschluss.
	 * @param Anzeige         $anzeige Aktiver Mandant und Überschriften.
	 * @param MandantRepository $mandanten Mandanten (Name im CSV).
	 * @param Kontext         $kontext Mandant des CSV-Exports (aus dem Link).
	 * @param App             $app     Neue Oberfläche (React-App).
	 */
	public function __construct(
		private readonly Log $log,
		private readonly Berechtigungen $rechte,
		private readonly ReiseRepository $reisen,
		private readonly Archiv $archiv,
		private readonly Anzeige $anzeige,
		private readonly MandantRepository $mandanten,
		private readonly Kontext $kontext,
		private readonly App $app,
	) {}

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_post_hbaes_rk_archivieren', array( $this, 'archivieren' ) );
		add_action( 'admin_post_hbaes_rk_archiv_oeffnen', array( $this, 'archiv_oeffnen' ) );
		add_action( 'admin_post_hbaes_rk_csv', array( $this, 'csv_export' ) );
	}

	/**
	 * Capability für den Menüeintrag: das erste der berechtigenden Rechte, das der Benutzer hat (oder null).
	 *
	 * @return string|null
	 */
	public function menue_capability(): ?string {
		foreach ( array( Rollen::CAP_GENEHMIGEN, Rollen::CAP_ERSTATTEN, Rollen::CAP_VERWALTEN ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return $cap;
			}
		}

		return null;
	}

	/**
	 * Seite „Übersicht“: alle Reisen, die der Benutzer sehen darf (ohne archivierte).
	 */
	public function seite_uebersicht(): void {
		$this->darf_uebersicht_oder_sterben();
		if ( $this->app->ausgeben( 'uebersicht' ) ) {
			return;
		}

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		$this->uebersicht_inhalt();
		echo '</div>';
	}

	/**
	 * Ausgabe im Block „Übersicht“ bzw. „Archiv“: derselbe Inhalt wie die Backend-Seite, Links, Filter und Formulare auf
	 * der Seite des Blocks. Rechte (darf_uebersicht() im Mandanten des Blocks) und Mandant (Vorgabe im Kontext) setzt der
	 * Aufrufer (ReisenSeite::frontend_ausgeben()).
	 *
	 * @param string $basis  Adresse der Seite mit dem Block (ohne rk_-Parameter).
	 * @param bool   $archiv Archiv statt Übersicht.
	 */
	public function frontend_ausgeben( string $basis, bool $archiv = false ): void {
		$this->frontend = $basis;
		try {
			if ( $archiv ) {
				$this->archiv_inhalt();
			} else {
				$this->uebersicht_inhalt();
			}
		} finally {
			$this->frontend = null;
		}
	}

	/**
	 * Inhalt der Übersicht (Backend-Seite und Block): Überschrift, Filter, Ergebnis.
	 */
	private function uebersicht_inhalt(): void {
		$uid    = get_current_user_id();
		$filter = $this->filter();

		printf( '<h1>%s</h1>', esc_html( $this->anzeige->ueberschrift( __( 'Übersicht aller Reisen', 'hbaes-reisekostenabrechnung' ) ) ) );
		echo '<p class="description">' . esc_html__( 'Alle Reisen, die du einsehen darfst. Archivierte Reisen findest du im Archiv.', 'hbaes-reisekostenabrechnung' ) . '</p>';

		$this->filterformular( self::SLUG, $filter, $this->reisen->filter_werte( $uid, false ), array_keys( Status::bezeichnungen() ) );
		$this->ergebnis( $this->reisen->suchen( $filter, $uid, false, (int) $filter['paged'], $this->pro_seite() ), 'uebersicht', $filter, self::SLUG );
	}

	/**
	 * Seite „Archiv“: Jahresabschluss, archivierte Jahre und archivierte Reisen mit Filtern.
	 */
	public function seite_archiv(): void {
		$this->darf_uebersicht_oder_sterben();
		if ( $this->app->ausgeben( 'archiv' ) ) {
			return;
		}

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		$this->archiv_inhalt();
		echo '</div>';
	}

	/**
	 * Inhalt des Archivs (Backend-Seite und Block): Jahresabschluss, archivierte Jahre, archivierte Reisen mit Filtern.
	 */
	private function archiv_inhalt(): void {
		$uid    = get_current_user_id();
		$filter = $this->filter();

		printf( '<h1>%s</h1>', esc_html( $this->anzeige->ueberschrift( __( 'Archiv', 'hbaes-reisekostenabrechnung' ) ) ) );

		if ( $this->rechte->darf_archivieren( $uid ) ) {
			$this->jahresabschluss();
		}
		$this->archivjahre( $uid );

		printf( '<h2>%s</h2>', esc_html__( 'Archivierte Reisen', 'hbaes-reisekostenabrechnung' ) );
		$this->filterformular( self::SLUG_ARCHIV, $filter, $this->reisen->filter_werte( $uid, true ), Archiv::ARCHIV_STATUS );
		$this->ergebnis( $this->reisen->suchen( $filter, $uid, true, (int) $filter['paged'], $this->pro_seite() ), 'archiv', $filter, self::SLUG_ARCHIV );
	}

	/**
	 * Abschnitt Jahresabschluss: archivierbare Jahre mit Vorschau und Button.
	 */
	private function jahresabschluss(): void {
		$kandidaten = array_filter( $this->archiv->archiv_kandidaten( $this->anzeige->aktiv() ), static fn( array $werte ): bool => $werte['archivierbar'] > 0 );
		$aktuell    = (int) wp_date( 'Y' );

		printf( '<h2>%s</h2>', esc_html__( 'Jahresabschluss', 'hbaes-reisekostenabrechnung' ) );
		echo '<p class="description">' . esc_html__( 'Archiviert werden alle erstatteten und abgelehnten Reisen mit Reisebeginn im gewählten Jahr. Sie verschwinden aus der Übersicht und den Arbeitslisten und sind danach schreibgeschützt. Noch offene Reisen bleiben und können später mit einem weiteren Abschluss nachgeholt werden.', 'hbaes-reisekostenabrechnung' ) . '</p>';

		if ( empty( $kandidaten ) ) {
			$this->hinweis( 'info', __( 'Zurzeit gibt es keine abgeschlossenen Reisen, die archiviert werden können.', 'hbaes-reisekostenabrechnung' ) );
			return;
		}

		$this->vorlage( 'uebersicht/jahresabschluss', get_defined_vars() );
	}

	/**
	 * Abschnitt archivierte Jahre (mit „Wieder öffnen“ für den Reisekosten-Admin).
	 *
	 * @param int $uid Benutzer.
	 */
	private function archivjahre( int $uid ): void {
		$jahre   = $this->archiv->archivjahre( $this->anzeige->aktiv() );
		$oeffnen = $this->rechte->darf_archiv_oeffnen( $uid );

		printf( '<h2>%s</h2>', esc_html__( 'Archivierte Jahre', 'hbaes-reisekostenabrechnung' ) );
		if ( empty( $jahre ) ) {
			echo '<p>' . esc_html__( 'Noch kein Jahr archiviert.', 'hbaes-reisekostenabrechnung' ) . '</p>';
			return;
		}

		$this->vorlage( 'uebersicht/archivjahre', get_defined_vars() );
	}

	/**
	 * Filterformular (GET).
	 *
	 * @param string                                    $slug     Seiten-Slug.
	 * @param array<string, mixed>                      $filter   Aktuelle Filter.
	 * @param array{jahre: int[], antragsteller: int[]} $optionen Verfügbare Werte.
	 * @param string[]                                  $status   Wählbare Status.
	 */
	private function filterformular( string $slug, array $filter, array $optionen, array $status ): void {
		$bezeichnungen = Status::bezeichnungen();

		// Antragsteller nach Namen sortiert.
		$personen = array();
		foreach ( $optionen['antragsteller'] as $id ) {
			$personen[ $id ] = $this->benutzername( $id );
		}
		asort( $personen, SORT_NATURAL | SORT_FLAG_CASE );

		$this->vorlage( 'uebersicht/filterformular', get_defined_vars() );
	}

	/**
	 * Ergebnistabelle mit Gesamtsumme und Seitennavigation.
	 *
	 * @param array{reisen: object[], anzahl: int, summe: float} $ergebnis Suchergebnis.
	 * @param string                                             $von      Herkunft für den Zurück-Link (uebersicht|archiv).
	 * @param array<string, mixed>                               $filter   Aktuelle Filter.
	 * @param string                                             $slug     Seiten-Slug.
	 */
	private function ergebnis( array $ergebnis, string $von, array $filter, string $slug ): void {
		$seiten       = (int) ceil( $ergebnis['anzahl'] / $this->pro_seite() );
		$durchreichen = array_filter( $filter );

		/* translators: 1: Anzahl Reisen, 2: Gesamtsumme. */
		echo '<p class="hbaes-rk-ergebnis-kopf"><strong>' . esc_html( sprintf( _n( '%1$s Reise, Summe %2$s', '%1$s Reisen, Summe %2$s', $ergebnis['anzahl'], 'hbaes-reisekostenabrechnung' ), number_format_i18n( $ergebnis['anzahl'] ), $this->geld( $ergebnis['summe'] ) ) ) . '</strong>';
		if ( $ergebnis['anzahl'] > 0 ) {
			$csv = wp_nonce_url(
				add_query_arg(
					array_merge(
						array(
							'action'  => 'hbaes_rk_csv',
							'bereich' => $von,
							'mandant' => $this->anzeige->aktiv(),
						),
						array_diff_key( $durchreichen, array( 'paged' => 1 ) )
					),
					admin_url( 'admin-post.php' )
				),
				'hbaes_rk_csv'
			);
			echo ' <a class="button button-small" href="' . esc_url( $csv ) . '">' . esc_html__( 'CSV exportieren', 'hbaes-reisekostenabrechnung' ) . '</a>';
		}
		echo '</p>';

		$this->vorlage( 'uebersicht/ergebnis', get_defined_vars() );
	}

	/**
	 * Jahresabschluss auslösen.
	 */
	public function archivieren(): void {
		$jahr = isset( $_POST['jahr'] ) ? absint( $_POST['jahr'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_archivieren_' . $jahr );
		$mandant = $this->post_mandant();
		// Grundrecht im Mandanten des Formulars; ob Jahresabschluss erlaubt ist, prüft und protokolliert Archiv.
		$this->darf_oder_sterben_wenn( $this->rechte->darf_uebersicht( get_current_user_id(), $mandant ) );

		$ergebnis = $this->archiv->archivieren( $jahr, get_current_user_id(), $mandant );
		$this->merken(
			is_wp_error( $ergebnis ) ? 'error' : 'success',
			/* translators: 1: Anzahl, 2: Jahr. */
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : sprintf( _n( '%1$d Reise des Jahres %2$d archiviert.', '%1$d Reisen des Jahres %2$d archiviert.', $ergebnis, 'hbaes-reisekostenabrechnung' ), $ergebnis, $jahr )
		);
		$this->weiter( add_query_arg( 'page', self::SLUG_ARCHIV, admin_url( 'admin.php' ) ) );
	}

	/**
	 * Archivjahr wieder öffnen (nur Reisekosten-Admin, Prüfung in der Datenschicht).
	 */
	public function archiv_oeffnen(): void {
		$jahr = isset( $_POST['jahr'] ) ? absint( $_POST['jahr'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_archiv_oeffnen_' . $jahr );
		$mandant = $this->post_mandant();
		// Grundrecht im Mandanten des Formulars; ob Wieder öffnen erlaubt ist, prüft und protokolliert Archiv.
		$this->darf_oder_sterben_wenn( $this->rechte->darf_uebersicht( get_current_user_id(), $mandant ) );

		$ergebnis = $this->archiv->archiv_oeffnen( $jahr, get_current_user_id(), $mandant );
		$this->merken(
			is_wp_error( $ergebnis ) ? 'error' : 'success',
			/* translators: 1: Jahr, 2: Anzahl. */
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : sprintf( __( 'Archivjahr %1$d wieder geöffnet (%2$d Reisen).', 'hbaes-reisekostenabrechnung' ), $jahr, $ergebnis )
		);
		$this->weiter( add_query_arg( 'page', self::SLUG_ARCHIV, admin_url( 'admin.php' ) ) );
	}

	/**
	 * Mandant eines Archiv-Formulars (Feld mandant, ein Block kann einen anderen Mandanten zeigen als den aktiven), sonst
	 * der aktive. Das Recht im Mandanten prüft der Dienst Archiv. Nur nach check_admin_referer() aufrufen.
	 *
	 * @return int
	 */
	private function post_mandant(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce prüft der Handler vorher.
		$mandant = isset( $_POST['mandant'] ) ? absint( $_POST['mandant'] ) : 0;

		return $mandant > 0 && $this->mandanten->existiert( $mandant ) ? $mandant : $this->anzeige->aktiv();
	}

	/**
	 * Weiterleiten und beenden. Kam das Formular aus dem Block „Archiv“ (Feld rk_ziel), geht es zurück auf dessen Seite
	 * (überschreibt SeitenHilfen::weiter()).
	 *
	 * @param string $url Ziel im Backend.
	 * @return never
	 */
	protected function weiter( string $url ): never {
		$basis = ReisenSeite::ziel_aus_anfrage();

		wp_safe_redirect( '' !== $basis ? $basis : $url );
		exit;
	}

	/**
	 * Versteckte Felder der Archiv-Formulare nach dem Nonce-Feld: Mandant der Anzeige und im Block die Rücksprungadresse.
	 */
	public function formular_mandant_ziel(): void {
		printf( '<input type="hidden" name="mandant" value="%d">', (int) $this->anzeige->aktiv() );
		if ( null !== $this->frontend ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( ReisenSeite::ZIEL_FELD ), esc_url( $this->frontend ) );
		}
	}

	/**
	 * CSV-Export aller Treffer der aktuellen Filter (Übersicht oder Archiv).
	 *
	 * Format für deutsches Excel: UTF-8 mit BOM, Semikolon, Dezimalkomma.
	 */
	public function csv_export(): void {
		check_admin_referer( 'hbaes_rk_csv' );

		// Mandant aus dem Link (ein Block kann einen anderen Mandanten zeigen als den aktiven), Recht in diesem Mandanten.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce oben geprüft.
		$link_mandant = isset( $_GET['mandant'] ) ? absint( $_GET['mandant'] ) : 0;
		if ( $link_mandant > 0 && $this->mandanten->existiert( $link_mandant ) ) {
			$this->kontext->vorgabe_setzen( $link_mandant );
		}
		$this->darf_uebersicht_oder_sterben();

		$bereich = isset( $_GET['bereich'] ) && 'archiv' === $_GET['bereich'] ? 'archiv' : 'uebersicht';
		$filter  = $this->filter();
		$uid     = get_current_user_id();

		$mandant   = $this->anzeige->aktiv();
		$dateiname = 'reisekosten-' . sanitize_title( $this->mandanten->name( $mandant ) ) . '-' . $bereich;
		foreach ( array( 'jahr', 'status' ) as $feld ) {
			if ( ! empty( $filter[ $feld ] ) ) {
				$dateiname .= '-' . $filter[ $feld ];
			}
		}
		$dateiname .= '-' . wp_date( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $dateiname ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		$ausgabe = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Direkte Ausgabe an den Browser.
		fwrite( $ausgabe, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM, damit Excel UTF-8 erkennt.
		$this->csv_zeile(
			$ausgabe,
			array(
				__( 'Nr.', 'hbaes-reisekostenabrechnung' ),
				__( 'Mandant', 'hbaes-reisekostenabrechnung' ),
				__( 'Antragsteller', 'hbaes-reisekostenabrechnung' ),
				__( 'Reisezweck', 'hbaes-reisekostenabrechnung' ),
				__( 'Reiseziel', 'hbaes-reisekostenabrechnung' ),
				__( 'Mitreisende', 'hbaes-reisekostenabrechnung' ),
				__( 'Beginn', 'hbaes-reisekostenabrechnung' ),
				__( 'Ende', 'hbaes-reisekostenabrechnung' ),
				__( 'Dauer (Std.)', 'hbaes-reisekostenabrechnung' ),
				__( 'Status', 'hbaes-reisekostenabrechnung' ),
				__( 'Eingereicht am', 'hbaes-reisekostenabrechnung' ),
				__( 'Entschieden am', 'hbaes-reisekostenabrechnung' ),
				__( 'Entschieden von', 'hbaes-reisekostenabrechnung' ),
				__( 'Erstattet am', 'hbaes-reisekostenabrechnung' ),
				__( 'Erstattet von', 'hbaes-reisekostenabrechnung' ),
				__( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ),
				__( 'Erstattung Bemerkung', 'hbaes-reisekostenabrechnung' ),
				__( 'Archiviert am', 'hbaes-reisekostenabrechnung' ),
				__( 'Fahrtkosten (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Verpflegung (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Übernachtung (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Spesen (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Summe (EUR)', 'hbaes-reisekostenabrechnung' ),
			)
		);

		$bezeichnungen = Status::bezeichnungen();
		$mandant_name  = $this->csv_text( $this->mandanten->name( $mandant ) );
		$anzahl        = 0;
		$summe         = 0.0;
		foreach ( $this->reisen->export_zeilen( $filter, $uid, 'archiv' === $bereich ) as $reise ) {
			$this->csv_zeile(
				$ausgabe,
				array(
					(int) $reise->id,
					$mandant_name,
					$this->csv_text( $this->benutzername( (int) $reise->benutzer_id ) ),
					$this->csv_text( (string) $reise->zweck ),
					$this->csv_text( (string) $reise->reiseziel ),
					$this->csv_text( (string) $reise->mitreisende ),
					$this->csv_datum( $reise->beginn ),
					$this->csv_datum( $reise->ende ),
					$this->csv_betrag( $this->reisen->dauer( $reise ) / 60 ),
					$bezeichnungen[ $reise->status ] ?? $reise->status,
					$this->csv_datum( $reise->eingereicht_am ),
					$this->csv_datum( $reise->entschieden_am ),
					$reise->entschieden_von ? $this->csv_text( $this->benutzername( (int) $reise->entschieden_von ) ) : '',
					$this->csv_datum( $reise->erstattet_am ),
					$reise->erstattet_von ? $this->csv_text( $this->benutzername( (int) $reise->erstattet_von ) ) : '',
					$this->csv_text( Status::erstattungswege()[ (string) $reise->erstattet_auf ] ?? (string) $reise->erstattet_auf ),
					$this->csv_text( (string) $reise->erstattung_bemerkung ),
					$this->csv_datum( $reise->archiviert_am ),
					$this->csv_betrag( (float) $reise->fahrtkosten ),
					$this->csv_betrag( (float) $reise->verpflegung ),
					$this->csv_betrag( (float) $reise->uebernachtungen ),
					$this->csv_betrag( (float) $reise->spesen ),
					$this->csv_betrag( (float) $reise->summe ),
				)
			);
			++$anzahl;
			$summe += (float) $reise->summe;
		}
		fclose( $ausgabe ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		// Die Datei enthält personenbezogene Daten, deshalb jeden Export protokollieren.
		$this->log->info(
			'export',
			sprintf( 'CSV-Export %s: %d Reise(n), Summe %s €.', 'archiv' === $bereich ? 'Archiv' : 'Übersicht', $anzahl, number_format( $summe, 2, ',', '.' ) ),
			array_filter( array_diff_key( $filter, array( 'paged' => 1 ) ) ) + array( 'mandant_id' => $mandant )
		);
		exit;
	}

	/**
	 * Eine CSV-Zeile schreiben (Semikolon, ohne Escape-Zeichen, Anführungszeichen werden verdoppelt).
	 *
	 * @param resource               $ausgabe Ziel.
	 * @param array<int, int|string> $felder  Werte.
	 */
	private function csv_zeile( $ausgabe, array $felder ): void {
		fputcsv( $ausgabe, $felder, ';', '"', '' );
	}

	/**
	 * Freitext für CSV: verhindert, dass Tabellenprogramme ihn als Formel ausführen (CSV-Injection).
	 *
	 * @param string $wert Text.
	 * @return string
	 */
	private function csv_text( string $wert ): string {
		return '' !== $wert && str_contains( "=+-@\t\r", $wert[0] ) ? "'" . $wert : $wert;
	}

	/**
	 * Datum für CSV (leer, wenn nicht gesetzt).
	 *
	 * @param string|null $wert Datum aus der DB.
	 * @return string
	 */
	private function csv_datum( ?string $wert ): string {
		return empty( $wert ) ? '' : mysql2date( 'd.m.Y H:i', $wert );
	}

	/**
	 * Betrag für CSV mit Dezimalkomma und ohne Tausenderpunkt (so liest Excel ihn als Zahl).
	 *
	 * @param float $betrag Betrag.
	 * @return string
	 */
	private function csv_betrag( float $betrag ): string {
		return number_format( $betrag, 2, ',', '' );
	}

	/**
	 * Filter aus der URL.
	 *
	 * @return array{status: string, jahr: int, antragsteller: int, paged: int}
	 */
	private function filter(): array {
		$status = sanitize_key( $this->parameter( 'status' ) );

		return array(
			'status'        => Status::ist_gueltig( $status ) ? $status : '',
			'jahr'          => absint( $this->parameter( 'jahr' ) ),
			'antragsteller' => absint( $this->parameter( 'antragsteller' ) ),
			'paged'         => max( 1, absint( $this->parameter( 'paged' ) ) ),
		);
	}

	/**
	 * Wert eines Filterparameters aus der URL (im Block mit Präfix rk_).
	 *
	 * @param string $name Backend-Name (status, jahr, antragsteller, paged).
	 * @return string
	 */
	private function parameter( string $name ): string {
		$schluessel = $this->feldname( $name );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		return isset( $_GET[ $schluessel ] ) && is_scalar( $_GET[ $schluessel ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $schluessel ] ) ) : '';
	}

	/**
	 * Name eines Filterfelds bzw. -parameters: im Backend der Backend-Name, im Block der Name mit Präfix rk_.
	 *
	 * @param string $name Backend-Name.
	 * @return string
	 */
	public function feldname( string $name ): string {
		return null !== $this->frontend ? ( ReisenSeite::FRONTEND_PARAMETER[ $name ] ?? $name ) : $name;
	}

	/**
	 * URL der Liste mit Parametern: im Backend die Seite $slug, im Block die Seite des Blocks.
	 *
	 * @param string               $slug      Seiten-Slug (Backend).
	 * @param array<string, mixed> $parameter Filter (Backend-Namen).
	 * @return string
	 */
	public function liste_url( string $slug, array $parameter = array() ): string {
		if ( null !== $this->frontend ) {
			return ReisenSeite::frontend_url( $this->frontend, $parameter );
		}

		return add_query_arg( array_merge( array( 'page' => $slug ), $parameter ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL der Detailseite einer Reise mit den Filtern der Liste (für den Zurück-Link).
	 *
	 * @param int                  $reise_id Reise-ID.
	 * @param string               $von      Herkunft (uebersicht|archiv), nur im Backend.
	 * @param array<string, mixed> $filter   Filter (Backend-Namen).
	 * @return string
	 */
	public function detail_url( int $reise_id, string $von, array $filter ): string {
		$parameter = array_merge(
			array(
				'aktion' => 'ansehen',
				'reise'  => $reise_id,
			),
			$filter
		);
		if ( null !== $this->frontend ) {
			return ReisenSeite::frontend_url( $this->frontend, $parameter );
		}

		return ReisenSeite::url( array_merge( $parameter, array( 'von' => $von ) ) );
	}

	/**
	 * Ziel des Filterformulars (GET). Im Block die Seite ohne Query (ein GET-Formular verwirft die Query der Adresse).
	 *
	 * @return string
	 */
	public function formular_ziel(): string {
		return null !== $this->frontend ? strtok( $this->frontend, '?' ) : admin_url( 'admin.php' );
	}

	/**
	 * Versteckte Felder des Filterformulars: im Backend die Seite, im Block die Query der Seite (z. B. page_id).
	 *
	 * @param string $slug Seiten-Slug (Backend).
	 */
	public function formular_felder( string $slug ): void {
		$felder = array( 'page' => $slug );
		if ( null !== $this->frontend ) {
			parse_str( (string) wp_parse_url( $this->frontend, PHP_URL_QUERY ), $felder );
		}

		foreach ( $felder as $name => $wert ) {
			if ( is_scalar( $wert ) ) {
				printf( '<input type="hidden" name="%s" value="%s">', esc_attr( (string) $name ), esc_attr( (string) $wert ) );
			}
		}
	}

	/**
	 * Bricht ab, wenn der Benutzer weder genehmigen, erstatten noch verwalten darf.
	 */
	private function darf_uebersicht_oder_sterben(): void {
		if ( ! $this->rechte->darf_uebersicht( get_current_user_id() ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Bricht mit 403 ab, wenn eine Rechteprüfung fehlgeschlagen ist (Handler prüfen das Recht direkt nach der Nonce,
	 * der Dienst prüft es zusätzlich).
	 *
	 * @param bool $erlaubt Ergebnis der Rechteprüfung.
	 */
	private function darf_oder_sterben_wenn( bool $erlaubt ): void {
		if ( ! $erlaubt ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}
	}
}
