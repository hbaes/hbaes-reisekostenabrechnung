<?php
/**
 * Admin-Seiten „Übersicht“ (alle Reisen mit Filtern) und „Archiv“ (Jahresabschluss).
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Übersicht aller sichtbaren Reisen, Archiv und die Handler für Jahresabschluss und Wieder-Öffnen.
 */
final class Hbaes_Reisekosten_Uebersicht {

	use Hbaes_Reisekosten_Seiten_Hilfen;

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
	private const PRO_SEITE = 50;

	/**
	 * GET-Parameter der Filter (werden auch an die Detailseite durchgereicht).
	 */
	public const FILTER = array( 'status', 'jahr', 'antragsteller', 'paged' );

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
	public static function menue_capability(): ?string {
		foreach ( array( Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN, Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN, Hbaes_Reisekosten_Rollen::CAP_VERWALTEN ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return $cap;
			}
		}

		return null;
	}

	/* =====================================================================
	 * Seiten
	 * ================================================================== */

	/**
	 * Seite „Übersicht“: alle Reisen, die der Benutzer sehen darf (ohne archivierte).
	 */
	public function seite_uebersicht(): void {
		$this->darf_uebersicht_oder_sterben();

		$uid    = get_current_user_id();
		$filter = $this->filter();

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		printf( '<h1>%s</h1>', esc_html__( 'Übersicht aller Reisen', 'hbaes-reisekostenabrechnung' ) );
		echo '<p class="description">' . esc_html__( 'Alle Reisen, die du einsehen darfst. Archivierte Reisen findest du im Archiv.', 'hbaes-reisekostenabrechnung' ) . '</p>';

		$this->filterformular( self::SLUG, $filter, Hbaes_Reisekosten_Reisen::filter_werte( $uid, false ), array_keys( Hbaes_Reisekosten_Status::bezeichnungen() ) );
		$this->ergebnis( Hbaes_Reisekosten_Reisen::suchen( $filter, $uid, false, (int) $filter['paged'], self::PRO_SEITE ), 'uebersicht', $filter, self::SLUG );
		echo '</div>';
	}

	/**
	 * Seite „Archiv“: Jahresabschluss, archivierte Jahre und archivierte Reisen mit Filtern.
	 */
	public function seite_archiv(): void {
		$this->darf_uebersicht_oder_sterben();

		$uid    = get_current_user_id();
		$filter = $this->filter();

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		printf( '<h1>%s</h1>', esc_html__( 'Archiv', 'hbaes-reisekostenabrechnung' ) );

		if ( Hbaes_Reisekosten_Status::darf_archivieren( $uid ) ) {
			$this->jahresabschluss();
		}
		$this->archivjahre( $uid );

		printf( '<h2>%s</h2>', esc_html__( 'Archivierte Reisen', 'hbaes-reisekostenabrechnung' ) );
		$this->filterformular( self::SLUG_ARCHIV, $filter, Hbaes_Reisekosten_Reisen::filter_werte( $uid, true ), Hbaes_Reisekosten_Reisen::ARCHIV_STATUS );
		$this->ergebnis( Hbaes_Reisekosten_Reisen::suchen( $filter, $uid, true, (int) $filter['paged'], self::PRO_SEITE ), 'archiv', $filter, self::SLUG_ARCHIV );
		echo '</div>';
	}

	/**
	 * Abschnitt Jahresabschluss: archivierbare Jahre mit Vorschau und Button.
	 */
	private function jahresabschluss(): void {
		$kandidaten = array_filter( Hbaes_Reisekosten_Reisen::archiv_kandidaten(), static fn( array $werte ): bool => $werte['archivierbar'] > 0 );
		$aktuell    = (int) wp_date( 'Y' );

		printf( '<h2>%s</h2>', esc_html__( 'Jahresabschluss', 'hbaes-reisekostenabrechnung' ) );
		echo '<p class="description">' . esc_html__( 'Archiviert werden alle erstatteten und abgelehnten Reisen mit Reisebeginn im gewählten Jahr. Sie verschwinden aus der Übersicht und den Arbeitslisten und sind danach schreibgeschützt. Noch offene Reisen bleiben und können später mit einem weiteren Abschluss nachgeholt werden.', 'hbaes-reisekostenabrechnung' ) . '</p>';

		if ( empty( $kandidaten ) ) {
			$this->hinweis( 'info', __( 'Zurzeit gibt es keine abgeschlossenen Reisen, die archiviert werden können.', 'hbaes-reisekostenabrechnung' ) );
			return;
		}
		?>
		<table class="widefat striped" style="max-width:820px">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Jahr', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Abgeschlossen', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Noch offen', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $kandidaten as $jahr => $werte ) : ?>
				<?php
				/* translators: 1: Anzahl Reisen, 2: Jahr. */
				$rueckfrage = sprintf( __( '%1$d abgeschlossene Reise(n) des Jahres %2$d archivieren? Sie sind danach schreibgeschützt und erscheinen nur noch im Archiv.', 'hbaes-reisekostenabrechnung' ), $werte['archivierbar'], $jahr );
				if ( $werte['offen'] > 0 ) {
					/* translators: %d: Anzahl offener Reisen. */
					$rueckfrage .= ' ' . sprintf( __( '%d Reise(n) dieses Jahres sind noch offen und werden nicht archiviert.', 'hbaes-reisekostenabrechnung' ), $werte['offen'] );
				}
				if ( $jahr >= $aktuell ) {
					$rueckfrage .= ' ' . __( 'Achtung: Das Jahr ist noch nicht zu Ende.', 'hbaes-reisekostenabrechnung' );
				}
				?>
				<tr>
					<td><strong><?php echo esc_html( (string) $jahr ); ?></strong></td>
					<td style="text-align:right"><?php echo esc_html( number_format_i18n( $werte['archivierbar'] ) ); ?></td>
					<td style="text-align:right"><?php echo esc_html( $this->geld( $werte['summe'] ) ); ?></td>
					<td style="text-align:right"><?php echo $werte['offen'] > 0 ? '<span style="color:#b32d2e">' . esc_html( number_format_i18n( $werte['offen'] ) ) . '</span>' : '0'; ?></td>
					<td style="text-align:right">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
							<input type="hidden" name="action" value="hbaes_rk_archivieren">
							<input type="hidden" name="jahr" value="<?php echo esc_attr( (string) $jahr ); ?>">
							<?php wp_nonce_field( 'hbaes_rk_archivieren_' . $jahr ); ?>
							<?php /* translators: %d: Jahr. */ ?>
							<button type="submit" class="button <?php echo $jahr < $aktuell ? 'button-primary' : ''; ?>"><?php echo esc_html( sprintf( __( 'Jahr %d archivieren', 'hbaes-reisekostenabrechnung' ), $jahr ) ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Abschnitt archivierte Jahre (mit „Wieder öffnen“ für den Reisekosten-Admin).
	 *
	 * @param int $uid Benutzer.
	 */
	private function archivjahre( int $uid ): void {
		$jahre  = Hbaes_Reisekosten_Reisen::archivjahre();
		$oeffnen = Hbaes_Reisekosten_Status::darf_archiv_oeffnen( $uid );

		printf( '<h2>%s</h2>', esc_html__( 'Archivierte Jahre', 'hbaes-reisekostenabrechnung' ) );
		if ( empty( $jahre ) ) {
			echo '<p>' . esc_html__( 'Noch kein Jahr archiviert.', 'hbaes-reisekostenabrechnung' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped" style="max-width:820px">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Jahr', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Reisen', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Zuletzt archiviert', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $jahre as $jahr => $werte ) : ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG_ARCHIV, 'jahr' => $jahr ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( (string) $jahr ); ?></a></strong></td>
					<td style="text-align:right"><?php echo esc_html( number_format_i18n( $werte['anzahl'] ) ); ?></td>
					<td style="text-align:right"><?php echo esc_html( $this->geld( $werte['summe'] ) ); ?></td>
					<td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $werte['zuletzt_am'] ), $this->benutzername( $werte['zuletzt_von'] ) ) ); ?></td>
					<td style="text-align:right">
						<?php if ( $oeffnen ) : ?>
							<?php
							/* translators: 1: Jahr, 2: Anzahl Reisen. */
							$rueckfrage = sprintf( __( 'Archivjahr %1$d wieder öffnen? %2$d Reise(n) erscheinen dann wieder in der Übersicht und den Arbeitslisten.', 'hbaes-reisekostenabrechnung' ), $jahr, $werte['anzahl'] );
							?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
								<input type="hidden" name="action" value="hbaes_rk_archiv_oeffnen">
								<input type="hidden" name="jahr" value="<?php echo esc_attr( (string) $jahr ); ?>">
								<?php wp_nonce_field( 'hbaes_rk_archiv_oeffnen_' . $jahr ); ?>
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Wieder öffnen', 'hbaes-reisekostenabrechnung' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Filterformular (GET).
	 *
	 * @param string                                     $slug     Seiten-Slug.
	 * @param array<string, mixed>                       $filter   Aktuelle Filter.
	 * @param array{jahre: int[], antragsteller: int[]}  $optionen Verfügbare Werte.
	 * @param string[]                                   $status   Wählbare Status.
	 */
	private function filterformular( string $slug, array $filter, array $optionen, array $status ): void {
		$bezeichnungen = Hbaes_Reisekosten_Status::bezeichnungen();

		// Antragsteller nach Namen sortiert.
		$personen = array();
		foreach ( $optionen['antragsteller'] as $id ) {
			$personen[ $id ] = $this->benutzername( $id );
		}
		asort( $personen, SORT_NATURAL | SORT_FLAG_CASE );
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="hbaes-rk-filter" style="margin:1em 0">
			<input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">

			<label for="rk-filter-status" class="screen-reader-text"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></label>
			<select id="rk-filter-status" name="status">
				<option value=""><?php esc_html_e( 'Alle Status', 'hbaes-reisekostenabrechnung' ); ?></option>
				<?php foreach ( $status as $wert ) : ?>
					<option value="<?php echo esc_attr( $wert ); ?>" <?php selected( $filter['status'], $wert ); ?>><?php echo esc_html( $bezeichnungen[ $wert ] ?? $wert ); ?></option>
				<?php endforeach; ?>
			</select>

			<label for="rk-filter-jahr" class="screen-reader-text"><?php esc_html_e( 'Jahr', 'hbaes-reisekostenabrechnung' ); ?></label>
			<select id="rk-filter-jahr" name="jahr">
				<option value=""><?php esc_html_e( 'Alle Jahre', 'hbaes-reisekostenabrechnung' ); ?></option>
				<?php foreach ( $optionen['jahre'] as $jahr ) : ?>
					<option value="<?php echo esc_attr( (string) $jahr ); ?>" <?php selected( (int) $filter['jahr'], $jahr ); ?>><?php echo esc_html( (string) $jahr ); ?></option>
				<?php endforeach; ?>
			</select>

			<label for="rk-filter-antragsteller" class="screen-reader-text"><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></label>
			<select id="rk-filter-antragsteller" name="antragsteller">
				<option value=""><?php esc_html_e( 'Alle Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></option>
				<?php foreach ( $personen as $id => $name ) : ?>
					<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( (int) $filter['antragsteller'], $id ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>

			<button type="submit" class="button"><?php esc_html_e( 'Filtern', 'hbaes-reisekostenabrechnung' ); ?></button>
			<?php if ( '' !== $filter['status'] || $filter['jahr'] > 0 || $filter['antragsteller'] > 0 ) : ?>
				<a class="button-link" style="margin-left:.5em" href="<?php echo esc_url( add_query_arg( 'page', $slug, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Filter zurücksetzen', 'hbaes-reisekostenabrechnung' ); ?></a>
			<?php endif; ?>
		</form>
		<?php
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
		$bezeichnungen = Hbaes_Reisekosten_Status::bezeichnungen();
		$seiten        = (int) ceil( $ergebnis['anzahl'] / self::PRO_SEITE );
		$durchreichen  = array_filter( $filter );

		/* translators: 1: Anzahl Reisen, 2: Gesamtsumme. */
		echo '<p><strong>' . esc_html( sprintf( _n( '%1$s Reise, Summe %2$s', '%1$s Reisen, Summe %2$s', $ergebnis['anzahl'], 'hbaes-reisekostenabrechnung' ), number_format_i18n( $ergebnis['anzahl'] ), $this->geld( $ergebnis['summe'] ) ) ) . '</strong>';
		if ( $ergebnis['anzahl'] > 0 ) {
			$csv = wp_nonce_url(
				add_query_arg( array_merge( array( 'action' => 'hbaes_rk_csv', 'bereich' => $von ), array_diff_key( $durchreichen, array( 'paged' => 1 ) ) ), admin_url( 'admin-post.php' ) ),
				'hbaes_rk_csv'
			);
			echo ' <a class="button button-small" style="margin-left:1em" href="' . esc_url( $csv ) . '">' . esc_html__( 'CSV exportieren', 'hbaes-reisekostenabrechnung' ) . '</a>';
		}
		echo '</p>';
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Nr.', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $ergebnis['reisen'] ) ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'Keine Reisen gefunden.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $ergebnis['reisen'] as $reise ) : ?>
				<?php $link = add_query_arg( array_merge( array( 'page' => Hbaes_Reisekosten_Reisen_Seite::SLUG, 'aktion' => 'ansehen', 'reise' => (int) $reise->id, 'von' => $von ), $durchreichen ), admin_url( 'admin.php' ) ); ?>
				<tr>
					<td><?php echo esc_html( '#' . $reise->id ); ?></td>
					<td><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td>
					<td><strong><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
					<td><?php echo esc_html( $reise->reiseziel ); ?></td>
					<td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
					<td><?php echo esc_html( $bezeichnungen[ $reise->status ] ?? $reise->status ); ?></td>
					<td style="text-align:right"><?php echo esc_html( $this->geld( (float) $reise->summe ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $seiten > 1 ) {
			$links = paginate_links(
				array(
					'base'      => add_query_arg( array_merge( array( 'page' => $slug ), array_diff_key( $durchreichen, array( 'paged' => 1 ) ), array( 'paged' => '%#%' ) ), admin_url( 'admin.php' ) ),
					'format'    => '',
					'current'   => max( 1, (int) $filter['paged'] ),
					'total'     => $seiten,
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
				)
			);
			echo '<div class="tablenav"><div class="tablenav-pages" style="margin:1em 0">' . wp_kses_post( (string) $links ) . '</div></div>';
		}
	}

	/* =====================================================================
	 * Handler (admin-post.php)
	 * ================================================================== */

	/**
	 * Jahresabschluss auslösen.
	 */
	public function archivieren(): void {
		$jahr = isset( $_POST['jahr'] ) ? absint( $_POST['jahr'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_archivieren_' . $jahr );

		$ergebnis = Hbaes_Reisekosten_Reisen::archivieren( $jahr, get_current_user_id() );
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

		$ergebnis = Hbaes_Reisekosten_Reisen::archiv_oeffnen( $jahr, get_current_user_id() );
		$this->merken(
			is_wp_error( $ergebnis ) ? 'error' : 'success',
			/* translators: 1: Jahr, 2: Anzahl. */
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : sprintf( __( 'Archivjahr %1$d wieder geöffnet (%2$d Reisen).', 'hbaes-reisekostenabrechnung' ), $jahr, $ergebnis )
		);
		$this->weiter( add_query_arg( 'page', self::SLUG_ARCHIV, admin_url( 'admin.php' ) ) );
	}

	/**
	 * CSV-Export aller Treffer der aktuellen Filter (Übersicht oder Archiv).
	 *
	 * Format für deutsches Excel: UTF-8 mit BOM, Semikolon, Dezimalkomma.
	 */
	public function csv_export(): void {
		check_admin_referer( 'hbaes_rk_csv' );
		$this->darf_uebersicht_oder_sterben();

		$bereich = isset( $_GET['bereich'] ) && 'archiv' === $_GET['bereich'] ? 'archiv' : 'uebersicht';
		$filter  = $this->filter();
		$uid     = get_current_user_id();

		$dateiname = 'reisekosten-' . $bereich;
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
				__( 'Archiviert am', 'hbaes-reisekostenabrechnung' ),
				__( 'Fahrtkosten (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Verpflegung (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Übernachtung (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Spesen (EUR)', 'hbaes-reisekostenabrechnung' ),
				__( 'Summe (EUR)', 'hbaes-reisekostenabrechnung' ),
			)
		);

		$bezeichnungen = Hbaes_Reisekosten_Status::bezeichnungen();
		$anzahl        = 0;
		$summe         = 0.0;
		foreach ( Hbaes_Reisekosten_Reisen::export_zeilen( $filter, $uid, 'archiv' === $bereich ) as $reise ) {
			$this->csv_zeile(
				$ausgabe,
				array(
					(int) $reise->id,
					$this->csv_text( $this->benutzername( (int) $reise->benutzer_id ) ),
					$this->csv_text( (string) $reise->zweck ),
					$this->csv_text( (string) $reise->reiseziel ),
					$this->csv_text( (string) $reise->mitreisende ),
					$this->csv_datum( $reise->beginn ),
					$this->csv_datum( $reise->ende ),
					$this->csv_betrag( Hbaes_Reisekosten_Reisen::dauer( $reise ) / 60 ),
					$bezeichnungen[ $reise->status ] ?? $reise->status,
					$this->csv_datum( $reise->eingereicht_am ),
					$this->csv_datum( $reise->entschieden_am ),
					$reise->entschieden_von ? $this->csv_text( $this->benutzername( (int) $reise->entschieden_von ) ) : '',
					$this->csv_datum( $reise->erstattet_am ),
					$reise->erstattet_von ? $this->csv_text( $this->benutzername( (int) $reise->erstattet_von ) ) : '',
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
		Hbaes_Reisekosten_Log::info(
			'export',
			sprintf( 'CSV-Export %s: %d Reise(n), Summe %s €.', 'archiv' === $bereich ? 'Archiv' : 'Übersicht', $anzahl, number_format( $summe, 2, ',', '.' ) ),
			array_filter( array_diff_key( $filter, array( 'paged' => 1 ) ) )
		);
		exit;
	}

	/* =====================================================================
	 * Hilfen
	 * ================================================================== */

	/**
	 * Eine CSV-Zeile schreiben (Semikolon, ohne Escape-Zeichen, Anführungszeichen werden verdoppelt).
	 *
	 * @param resource              $ausgabe Ziel.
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
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

		return array(
			'status'        => Hbaes_Reisekosten_Status::ist_gueltig( $status ) ? $status : '',
			'jahr'          => isset( $_GET['jahr'] ) ? absint( $_GET['jahr'] ) : 0,
			'antragsteller' => isset( $_GET['antragsteller'] ) ? absint( $_GET['antragsteller'] ) : 0,
			'paged'         => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
	}

	/**
	 * Bricht ab, wenn der Benutzer weder genehmigen, erstatten noch verwalten darf.
	 */
	private function darf_uebersicht_oder_sterben(): void {
		if ( ! Hbaes_Reisekosten_Status::darf_uebersicht( get_current_user_id() ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ), '', array( 'response' => 403 ) );
		}
	}
}
