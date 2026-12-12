<?php
/**
 * Admin-Seiten zur Erfassung von Reisen und Positionen.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Liste „Meine Reisen“, Reiseformular, Detailseite mit Positionen und alle Formular-Handler (admin-post.php).
 */
final class Hbaes_Reisekosten_Reisen_Seite {

	use Hbaes_Reisekosten_Seiten_Hilfen;

	/**
	 * Slug der Hauptseite (Liste/Detail).
	 */
	public const SLUG = 'hbaes-reisekosten';

	/**
	 * Slug der Seite „Neue Reise“.
	 */
	public const SLUG_NEU = 'hbaes-reisekosten-neu';

	/**
	 * Slug der Seite „Zu genehmigen“ (Genehmiger).
	 */
	public const SLUG_GENEHMIGEN = 'hbaes-reisekosten-genehmigen';

	/**
	 * Slug der Seite „Zu erstatten“ (Abrechnung).
	 */
	public const SLUG_ERSTATTEN = 'hbaes-reisekosten-erstatten';

	/**
	 * admin-post-Aktionen => Handler-Methode.
	 */
	private const AKTIONEN = array(
		'hbaes_rk_reise_speichern'      => 'reise_speichern',
		'hbaes_rk_reise_loeschen'       => 'reise_loeschen',
		'hbaes_rk_status'               => 'status_aendern',
		'hbaes_rk_position_speichern'   => 'position_speichern',
		'hbaes_rk_position_loeschen'    => 'position_loeschen',
		'hbaes_rk_mahlzeiten_speichern' => 'mahlzeiten_speichern',
		'hbaes_rk_beleg_hochladen'      => 'beleg_hochladen',
		'hbaes_rk_beleg_loeschen'       => 'beleg_loeschen',
		'hbaes_rk_beleg_herunterladen'  => 'beleg_herunterladen',
		'hbaes_rk_pdf'                  => 'pdf_herunterladen',
	);

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		foreach ( self::AKTIONEN as $aktion => $methode ) {
			add_action( 'admin_post_' . $aktion, array( $this, $methode ) );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'skripte_laden' ) );
	}

	/**
	 * Lädt das Skript (Betragsberechnung, Dauer-Vorschau) nur auf der Hauptseite und auf „Neue Reise“.
	 *
	 * @param string $hook_suffix Kennung der Admin-Seite.
	 */
	public function skripte_laden( string $hook_suffix ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook_suffix && ! str_ends_with( $hook_suffix, '_page_' . self::SLUG_NEU ) ) {
			return;
		}

		wp_enqueue_script(
			'hbaes-rk-reisen',
			HBAES_REISEKOSTEN_URL . 'admin/js/reisen.js',
			array(),
			HBAES_REISEKOSTEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/* =====================================================================
	 * Seiten
	 * ================================================================== */

	/**
	 * Hauptseite: Liste, Detail, Bearbeiten oder Position bearbeiten.
	 */
	public function seite_ausgeben(): void {
		$this->darf_erfassen_oder_sterben();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nur Anzeige, keine Änderung.
		$aktion   = isset( $_GET['aktion'] ) ? sanitize_key( wp_unslash( $_GET['aktion'] ) ) : '';
		$reise_id = isset( $_GET['reise'] ) ? absint( $_GET['reise'] ) : 0;
		$typ      = isset( $_GET['typ'] ) ? sanitize_key( wp_unslash( $_GET['typ'] ) ) : '';
		$pos_id   = isset( $_GET['pos'] ) ? absint( $_GET['pos'] ) : 0;
		// phpcs:enable

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();

		if ( '' === $aktion ) {
			$this->liste();
			echo '</div>';
			return;
		}

		$reise = $this->reise_fuer_anzeige( $reise_id );
		if ( null !== $reise ) {
			$uid = get_current_user_id();

			if ( 'ansehen' === $aktion ) {
				$this->detail( $reise );
			} elseif ( 'bearbeiten' === $aktion && Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $uid ) ) {
				$this->formular( $reise );
			} elseif ( 'position' === $aktion && in_array( $typ, Hbaes_Reisekosten_Reisen::POSITIONEN, true ) && Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $uid ) ) {
				$this->position_seite( $typ, $reise, $pos_id );
			} else {
				$this->hinweis( 'error', __( 'Diese Reise kann nicht mehr bearbeitet werden.', 'hbaes-reisekostenabrechnung' ) );
				$this->zurueck_link( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) );
			}
		}

		echo '</div>';
	}

	/**
	 * Seite „Neue Reise“.
	 */
	public function seite_neu(): void {
		$this->darf_erfassen_oder_sterben();

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		$this->formular( null );
		echo '</div>';
	}

	/**
	 * Seite „Zu genehmigen“: eingereichte Reisen anderer (Reiter „Offen“) und entschiedene (Reiter „Erledigt“).
	 */
	public function seite_genehmigen(): void {
		$this->darf_oder_sterben( Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN );

		$erledigt = 'erledigt' === $this->reiter();
		$uid      = get_current_user_id();
		$reisen   = $erledigt
			? Hbaes_Reisekosten_Reisen::nach_status( array( Hbaes_Reisekosten_Status::GENEHMIGT, Hbaes_Reisekosten_Status::ABGELEHNT, Hbaes_Reisekosten_Status::ERSTATTET ), $uid, 'entschieden_am', true )
			: Hbaes_Reisekosten_Reisen::nach_status( array( Hbaes_Reisekosten_Status::EINGEREICHT ), $uid, 'eingereicht_am' );

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		printf( '<h1>%s</h1>', esc_html__( 'Reisen genehmigen', 'hbaes-reisekostenabrechnung' ) );
		$this->reiter_ausgeben(
			self::SLUG_GENEHMIGEN,
			array(
				''         => __( 'Offen', 'hbaes-reisekostenabrechnung' ) . ' (' . number_format_i18n( Hbaes_Reisekosten_Reisen::anzahl_nach_status( Hbaes_Reisekosten_Status::EINGEREICHT, $uid ) ) . ')',
				'erledigt' => __( 'Erledigt', 'hbaes-reisekostenabrechnung' ),
			)
		);
		echo '<p class="description">' . esc_html__( 'Eigene Reisen erscheinen hier nicht – sie muss jemand anderes genehmigen.', 'hbaes-reisekostenabrechnung' ) . '</p>';

		$this->pruef_tabelle(
			$reisen,
			'genehmigen',
			$erledigt
				? array( 'datum_titel' => __( 'Entschieden am', 'hbaes-reisekostenabrechnung' ), 'datum_feld' => 'entschieden_am', 'leer' => __( 'Noch keine entschiedenen Reisen.', 'hbaes-reisekostenabrechnung' ), 'status' => true )
				: array( 'datum_titel' => __( 'Eingereicht am', 'hbaes-reisekostenabrechnung' ), 'datum_feld' => 'eingereicht_am', 'leer' => __( 'Keine Reisen zu genehmigen.', 'hbaes-reisekostenabrechnung' ), 'status' => false )
		);
		echo '</div>';
	}

	/**
	 * Seite „Zu erstatten“: genehmigte Reisen anderer (Reiter „Offen“) und erstattete (Reiter „Erstattet“).
	 */
	public function seite_erstatten(): void {
		$this->darf_oder_sterben( Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN );

		$erstattet = 'erstattet' === $this->reiter();
		$uid       = get_current_user_id();
		$reisen    = $erstattet
			? Hbaes_Reisekosten_Reisen::nach_status( array( Hbaes_Reisekosten_Status::ERSTATTET ), $uid, 'erstattet_am', true )
			: Hbaes_Reisekosten_Reisen::nach_status( array( Hbaes_Reisekosten_Status::GENEHMIGT ), $uid, 'entschieden_am' );

		echo '<div class="wrap">';
		$this->meldungen_ausgeben();
		printf( '<h1>%s</h1>', esc_html__( 'Reisen erstatten', 'hbaes-reisekostenabrechnung' ) );
		$this->reiter_ausgeben(
			self::SLUG_ERSTATTEN,
			array(
				''          => __( 'Offen', 'hbaes-reisekostenabrechnung' ) . ' (' . number_format_i18n( Hbaes_Reisekosten_Reisen::anzahl_nach_status( Hbaes_Reisekosten_Status::GENEHMIGT, $uid ) ) . ')',
				'erstattet' => __( 'Erstattet', 'hbaes-reisekostenabrechnung' ),
			)
		);
		echo '<p class="description">' . esc_html__( 'Eigene Reisen erscheinen hier nicht – sie muss jemand anderes erstatten.', 'hbaes-reisekostenabrechnung' ) . '</p>';

		$this->pruef_tabelle(
			$reisen,
			'erstatten',
			$erstattet
				? array( 'datum_titel' => __( 'Erstattet am', 'hbaes-reisekostenabrechnung' ), 'datum_feld' => 'erstattet_am', 'leer' => __( 'Noch keine erstatteten Reisen.', 'hbaes-reisekostenabrechnung' ), 'status' => false )
				: array( 'datum_titel' => __( 'Genehmigt am', 'hbaes-reisekostenabrechnung' ), 'datum_feld' => 'entschieden_am', 'leer' => __( 'Keine Reisen zu erstatten.', 'hbaes-reisekostenabrechnung' ), 'status' => false )
		);
		echo '</div>';
	}

	/**
	 * Tabelle für Genehmiger/Abrechnung mit Antragsteller und Gesamtsumme.
	 *
	 * @param object[]             $reisen  Reisen.
	 * @param string               $von     Herkunft für den Zurück-Link (genehmigen|erstatten).
	 * @param array<string, mixed> $spalten datum_titel, datum_feld, leer, status.
	 */
	private function pruef_tabelle( array $reisen, string $von, array $spalten ): void {
		$bezeichnungen  = Hbaes_Reisekosten_Status::bezeichnungen();
		$gesamt         = 0.0;
		$anzahl_spalten = $spalten['status'] ? 7 : 6;
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php echo esc_html( (string) $spalten['datum_titel'] ); ?></th>
					<?php if ( $spalten['status'] ) : ?>
						<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
					<?php endif; ?>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $reisen ) ) : ?>
				<tr><td colspan="<?php echo esc_attr( (string) $anzahl_spalten ); ?>"><?php echo esc_html( (string) $spalten['leer'] ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $reisen as $reise ) : ?>
				<?php
				$summe   = Hbaes_Reisekosten_Reisen::summen( (int) $reise->id )['gesamt'];
				$gesamt += $summe;
				$feld    = (string) $spalten['datum_feld'];
				?>
				<tr>
					<td><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td>
					<td><strong><a href="<?php echo esc_url( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id, 'von' => $von ) ) ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
					<td><?php echo esc_html( $reise->reiseziel ); ?></td>
					<td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
					<td><?php echo esc_html( empty( $reise->$feld ) ? '–' : mysql2date( 'd.m.Y H:i', $reise->$feld ) ); ?></td>
					<?php if ( $spalten['status'] ) : ?>
						<td><?php echo esc_html( $bezeichnungen[ $reise->status ] ?? $reise->status ); ?></td>
					<?php endif; ?>
					<td style="text-align:right"><?php echo esc_html( $this->geld( $summe ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
			<?php if ( count( $reisen ) > 1 ) : ?>
				<tfoot>
					<tr>
						<th colspan="<?php echo esc_attr( (string) ( $anzahl_spalten - 1 ) ); ?>"><?php esc_html_e( 'Gesamt', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th style="text-align:right"><?php echo esc_html( $this->geld( $gesamt ) ); ?></th>
					</tr>
				</tfoot>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Reiter (Unter-Navigation) einer Listenseite.
	 *
	 * @param string                $slug   Seiten-Slug.
	 * @param array<string, string> $reiter Wert des Parameters „reiter“ => Beschriftung ('' = Standard).
	 */
	private function reiter_ausgeben( string $slug, array $reiter ): void {
		$aktuell = $this->reiter();

		echo '<ul class="subsubsub">';
		$teile = array();
		foreach ( $reiter as $wert => $text ) {
			$url     = add_query_arg( array_filter( array( 'page' => $slug, 'reiter' => $wert ) ), admin_url( 'admin.php' ) );
			$teile[] = sprintf(
				'<li><a href="%s"%s>%s</a>',
				esc_url( $url ),
				$aktuell === $wert ? ' class="current" aria-current="page"' : '',
				esc_html( $text )
			);
		}
		echo implode( ' | </li>', $teile ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile oben escaped.
		echo '</ul><br class="clear">';
	}

	/**
	 * Aktueller Reiter aus der URL.
	 *
	 * @return string
	 */
	private function reiter(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Anzeige.
		return isset( $_GET['reiter'] ) ? sanitize_key( wp_unslash( $_GET['reiter'] ) ) : '';
	}

	/**
	 * Liste der eigenen Reisen.
	 */
	private function liste(): void {
		$reisen = Hbaes_Reisekosten_Reisen::fuer_benutzer( get_current_user_id() );
		$status = Hbaes_Reisekosten_Status::bezeichnungen();
		?>
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ); ?></h1>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG_NEU ) ); ?>" class="page-title-action"><?php esc_html_e( 'Neue Reise', 'hbaes-reisekostenabrechnung' ); ?></a>
		<hr class="wp-header-end">

		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $reisen ) ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'Noch keine Reisen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $reisen as $reise ) : ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
					<td><?php echo esc_html( $reise->reiseziel ); ?></td>
					<td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
					<td><?php echo esc_html( ( $status[ $reise->status ] ?? $reise->status ) . ( Hbaes_Reisekosten_Status::ist_archiviert( $reise ) ? ' · ' . __( 'archiviert', 'hbaes-reisekostenabrechnung' ) : '' ) ); ?></td>
					<td style="text-align:right"><?php echo esc_html( $this->geld( Hbaes_Reisekosten_Reisen::summen( (int) $reise->id )['gesamt'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Formular für neue bzw. bestehende Reise.
	 *
	 * @param object|null $reise Reise oder null für neu.
	 */
	private function formular( ?object $reise ): void {
		$werte = ! empty( $this->alte_eingabe ) ? $this->alte_eingabe : array(
			'zweck'       => $reise->zweck ?? '',
			'reiseziel'   => $reise->reiseziel ?? '',
			'mitreisende' => $reise->mitreisende ?? '',
			'beginn'      => $reise ? mysql2date( 'Y-m-d\TH:i', $reise->beginn ) : '',
			'ende'        => $reise ? mysql2date( 'Y-m-d\TH:i', $reise->ende ) : '',
			'bemerkung'   => $reise->bemerkung ?? '',
		);
		?>
		<h1><?php echo esc_html( $reise ? __( 'Reise bearbeiten', 'hbaes-reisekostenabrechnung' ) : __( 'Neue Reise', 'hbaes-reisekostenabrechnung' ) ); ?></h1>
		<p><?php esc_html_e( 'Die Verpflegungstage werden aus Beginn und Ende automatisch erzeugt. Fahrten, Übernachtungen und Belege erfasst du nach dem Speichern.', 'hbaes-reisekostenabrechnung' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hbaes_rk_reise_speichern">
			<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) ( $reise->id ?? 0 ) ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_reise_speichern' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="rk-zweck"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></label></th>
					<td><input type="text" id="rk-zweck" name="zweck" class="regular-text" maxlength="255" required placeholder="<?php esc_attr_e( 'z. B. Wettkampf, Lehrgang, Tagung', 'hbaes-reisekostenabrechnung' ); ?>" value="<?php echo esc_attr( (string) $werte['zweck'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="rk-reiseziel"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></label></th>
					<td><input type="text" id="rk-reiseziel" name="reiseziel" class="regular-text" maxlength="255" required value="<?php echo esc_attr( (string) $werte['reiseziel'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="rk-mitreisende"><?php esc_html_e( 'Mitreisende', 'hbaes-reisekostenabrechnung' ); ?></label></th>
					<td><input type="text" id="rk-mitreisende" name="mitreisende" class="regular-text" maxlength="255" value="<?php echo esc_attr( (string) ( $werte['mitreisende'] ?? '' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Optional. Mehrere Namen durch Komma trennen.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="rk-beginn"><?php esc_html_e( 'Beginn', 'hbaes-reisekostenabrechnung' ); ?></label></th>
					<td><input type="datetime-local" id="rk-beginn" name="beginn" required value="<?php echo esc_attr( (string) $werte['beginn'] ); ?>">
						<p class="description"><?php esc_html_e( 'Abfahrt von Wohnung oder erster Tätigkeitsstätte.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="rk-ende"><?php esc_html_e( 'Ende', 'hbaes-reisekostenabrechnung' ); ?></label></th>
					<td><input type="datetime-local" id="rk-ende" name="ende" required value="<?php echo esc_attr( (string) $werte['ende'] ); ?>">
						<p class="description hbaes-rk-dauer" aria-live="polite"></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="rk-bemerkung"><?php esc_html_e( 'Bemerkung', 'hbaes-reisekostenabrechnung' ); ?></label></th>
					<td><textarea id="rk-bemerkung" name="bemerkung" rows="4" class="large-text"><?php echo esc_textarea( (string) $werte['bemerkung'] ); ?></textarea></td>
				</tr>
			</table>
			<?php submit_button( $reise ? __( 'Änderungen speichern', 'hbaes-reisekostenabrechnung' ) : __( 'Reise anlegen', 'hbaes-reisekostenabrechnung' ) ); ?>
		</form>
		<?php
		$this->zurueck_link( $reise ? $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) : $this->url() );
	}

	/**
	 * Detailseite einer Reise mit allen Positionen.
	 *
	 * @param object $reise Reise.
	 */
	private function detail( object $reise ): void {
		$uid         = get_current_user_id();
		$id          = (int) $reise->id;
		$bearbeitbar = Hbaes_Reisekosten_Status::darf_bearbeiten( $reise, $uid );
		$status      = Hbaes_Reisekosten_Status::bezeichnungen();
		$belege      = Hbaes_Reisekosten_Belege::fuer_reise( $id );
		$summen      = Hbaes_Reisekosten_Reisen::summen( $id );
		?>
		<h1><?php echo esc_html( $reise->zweck ); ?></h1>

		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $reise->reiseziel ); ?></td></tr>
			<?php if ( '' !== (string) ( $reise->mitreisende ?? '' ) ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Mitreisende', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $reise->mitreisende ); ?></td></tr>
			<?php endif; ?>
			<tr><th scope="row"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Dauer', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( Hbaes_Reisekosten_Berechnung::dauer_text( Hbaes_Reisekosten_Reisen::dauer( $reise ) ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th><td><strong><?php echo esc_html( $status[ $reise->status ] ?? $reise->status ); ?></strong></td></tr>
			<?php if ( (int) $reise->benutzer_id !== $uid ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Erfasst von', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( ! empty( $reise->eingereicht_am ) ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Eingereicht am', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( mysql2date( 'd.m.Y H:i', $reise->eingereicht_am ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( ! empty( $reise->entschieden_am ) ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Entschieden', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $reise->entschieden_am ), $this->benutzername( (int) $reise->entschieden_von ) ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( ! empty( $reise->ablehnungsgrund ) ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Ablehnungsgrund', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo nl2br( esc_html( $reise->ablehnungsgrund ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( ! empty( $reise->erstattet_am ) ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Erstattet', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $reise->erstattet_am ), $this->benutzername( (int) $reise->erstattet_von ) ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( Hbaes_Reisekosten_Status::ist_archiviert( $reise ) ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Archiviert', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $reise->archiviert_am ), $this->benutzername( (int) $reise->archiviert_von ) ) ); ?></td></tr>
			<?php endif; ?>
			<?php if ( '' !== (string) $reise->bemerkung ) : ?>
				<tr><th scope="row"><?php esc_html_e( 'Bemerkung', 'hbaes-reisekostenabrechnung' ); ?></th><td><?php echo nl2br( esc_html( $reise->bemerkung ) ); ?></td></tr>
			<?php endif; ?>
		</table>

		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hbaes_rk_pdf&reise=' . $id ), 'hbaes_rk_pdf_' . $id ) ); ?>"><?php esc_html_e( 'PDF herunterladen', 'hbaes-reisekostenabrechnung' ); ?></a>
			<?php if ( $bearbeitbar ) : ?>
				<a class="button" href="<?php echo esc_url( $this->url( array( 'aktion' => 'bearbeiten', 'reise' => $id ) ) ); ?>"><?php esc_html_e( 'Kopfdaten bearbeiten', 'hbaes-reisekostenabrechnung' ); ?></a>
			<?php endif; ?>
			<?php
			if ( Hbaes_Reisekosten_Status::darf_wechseln( $reise, Hbaes_Reisekosten_Status::EINGEREICHT, $uid ) ) {
				$this->status_button( $id, Hbaes_Reisekosten_Status::EINGEREICHT, __( 'Einreichen', 'hbaes-reisekostenabrechnung' ), true, __( 'Reise jetzt einreichen? Danach ist keine Bearbeitung mehr möglich, bis du sie zurückziehst.', 'hbaes-reisekostenabrechnung' ) );
			}
			if ( Hbaes_Reisekosten_Status::darf_wechseln( $reise, Hbaes_Reisekosten_Status::ENTWURF, $uid ) ) {
				$this->status_button( $id, Hbaes_Reisekosten_Status::ENTWURF, __( 'Zurückziehen', 'hbaes-reisekostenabrechnung' ), false, __( 'Reise zurückziehen und wieder als Entwurf bearbeiten?', 'hbaes-reisekostenabrechnung' ) );
			}
			if ( $bearbeitbar ) {
				$this->loesch_button( 'hbaes_rk_reise_loeschen', 'hbaes_rk_reise_loeschen_' . $id, array( 'reise_id' => $id ), __( 'Reise löschen', 'hbaes-reisekostenabrechnung' ), __( 'Reise samt allen Positionen und Belegen löschen? Ein Reisekosten-Admin kann sie 30 Tage lang aus dem Papierkorb wiederherstellen.', 'hbaes-reisekostenabrechnung' ) );
			}
			if ( Hbaes_Reisekosten_Status::darf_wechseln( $reise, Hbaes_Reisekosten_Status::GENEHMIGT, $uid ) ) {
				$this->status_button(
					$id,
					Hbaes_Reisekosten_Status::GENEHMIGT,
					/* translators: %s: Gesamtbetrag. */
					sprintf( __( 'Genehmigen (%s)', 'hbaes-reisekostenabrechnung' ), $this->geld( $summen['gesamt'] ) ),
					true,
					__( 'Reise genehmigen? Danach kann sie nicht mehr geändert werden.', 'hbaes-reisekostenabrechnung' )
				);
			}
			if ( Hbaes_Reisekosten_Status::darf_wechseln( $reise, Hbaes_Reisekosten_Status::ERSTATTET, $uid ) ) {
				$this->status_button(
					$id,
					Hbaes_Reisekosten_Status::ERSTATTET,
					/* translators: %s: Gesamtbetrag. */
					sprintf( __( 'Als erstattet markieren (%s)', 'hbaes-reisekostenabrechnung' ), $this->geld( $summen['gesamt'] ) ),
					true,
					/* translators: %s: Gesamtbetrag. */
					sprintf( __( 'Wurden %s an den Antragsteller ausgezahlt? Die Reise wird damit abgeschlossen.', 'hbaes-reisekostenabrechnung' ), $this->geld( $summen['gesamt'] ) )
				);
			}
			?>
		</p>

		<?php if ( Hbaes_Reisekosten_Status::darf_wechseln( $reise, Hbaes_Reisekosten_Status::ABGELEHNT, $uid ) ) : ?>
			<details class="hbaes-rk-ablehnen" style="margin:0 0 1em"<?php echo Hbaes_Reisekosten_Status::ABGELEHNT === ( $this->alte_eingabe['_neu'] ?? '' ) ? ' open' : ''; ?>>
				<summary class="button"><?php esc_html_e( 'Ablehnen …', 'hbaes-reisekostenabrechnung' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:.75em;max-width:640px">
					<input type="hidden" name="action" value="hbaes_rk_status">
					<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $id ); ?>">
					<input type="hidden" name="neu" value="<?php echo esc_attr( Hbaes_Reisekosten_Status::ABGELEHNT ); ?>">
					<?php wp_nonce_field( 'hbaes_rk_status_' . $id ); ?>
					<label for="rk-grund"><strong><?php esc_html_e( 'Begründung (wird dem Antragsteller angezeigt)', 'hbaes-reisekostenabrechnung' ); ?></strong></label>
					<textarea id="rk-grund" name="grund" rows="4" class="large-text" required></textarea>
					<p class="description"><?php esc_html_e( 'Eine Ablehnung ist endgültig. Soll nur etwas korrigiert werden, besser mit dem Antragsteller sprechen – er kann die Reise zurückziehen und neu einreichen.', 'hbaes-reisekostenabrechnung' ); ?></p>
					<button type="submit" class="button button-link-delete" style="margin-top:.5em" onclick="return confirm(<?php echo esc_attr( (string) wp_json_encode( __( 'Reise endgültig ablehnen?', 'hbaes-reisekostenabrechnung' ) ) ); ?>);"><?php esc_html_e( 'Endgültig ablehnen', 'hbaes-reisekostenabrechnung' ); ?></button>
				</form>
			</details>
		<?php endif; ?>

		<?php if ( (int) $reise->benutzer_id === $uid && in_array( $reise->status, array( Hbaes_Reisekosten_Status::EINGEREICHT, Hbaes_Reisekosten_Status::GENEHMIGT ), true ) && ( current_user_can( Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN ) || current_user_can( Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN ) ) ) : ?>
			<?php $this->hinweis( 'info', __( 'Das ist deine eigene Reise. Genehmigen bzw. Erstatten muss jemand anderes (Vier-Augen-Prinzip).', 'hbaes-reisekostenabrechnung' ) ); ?>
		<?php endif; ?>

		<?php if ( Hbaes_Reisekosten_Status::ist_archiviert( $reise ) ) : ?>
			<?php $this->hinweis( 'info', __( 'Diese Reise ist archiviert (Jahresabschluss) und kann nicht mehr geändert werden.', 'hbaes-reisekostenabrechnung' ) ); ?>
		<?php endif; ?>

		<?php if ( ! $bearbeitbar && (int) $reise->benutzer_id === $uid && Hbaes_Reisekosten_Status::EINGEREICHT === $reise->status ) : ?>
			<?php $this->hinweis( 'info', __( 'Die Reise ist eingereicht und gesperrt. Zum Ändern zuerst zurückziehen.', 'hbaes-reisekostenabrechnung' ) ); ?>
		<?php endif; ?>

		<?php
		$this->abschnitt_fahrtkosten( $reise, $bearbeitbar, $belege );
		$this->abschnitt_verpflegung( $reise, $bearbeitbar );
		$this->abschnitt_uebernachtungen( $reise, $bearbeitbar, $belege );
		$this->abschnitt_spesen( $reise, $bearbeitbar, $belege );
		$this->abschnitt_belege( $reise, $bearbeitbar, $belege );
		?>

		<h2 id="rk-summe"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<table class="widefat" style="max-width:420px">
			<tbody>
				<tr><td><?php esc_html_e( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ); ?></td><td style="text-align:right"><?php echo esc_html( $this->geld( $summen['fahrtkosten'] ) ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Verpflegungsmehraufwand', 'hbaes-reisekostenabrechnung' ); ?></td><td style="text-align:right"><?php echo esc_html( $this->geld( $summen['verpflegung'] ) ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Übernachtungen', 'hbaes-reisekostenabrechnung' ); ?></td><td style="text-align:right"><?php echo esc_html( $this->geld( $summen['uebernachtungen'] ) ); ?></td></tr>
				<tr><td><?php esc_html_e( 'Spesen', 'hbaes-reisekostenabrechnung' ); ?></td><td style="text-align:right"><?php echo esc_html( $this->geld( $summen['spesen'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Gesamt', 'hbaes-reisekostenabrechnung' ); ?></th><th style="text-align:right"><?php echo esc_html( $this->geld( $summen['gesamt'] ) ); ?></th></tr>
			</tbody>
		</table>
		<?php
		$this->zurueck_link( $this->zurueck_url() );
	}

	/**
	 * Zurück zur Liste, von der aus die Reise geöffnet wurde (Parameter „von“).
	 *
	 * @return string
	 */
	private function zurueck_url(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
		$von = isset( $_GET['von'] ) ? sanitize_key( wp_unslash( $_GET['von'] ) ) : '';

		if ( 'genehmigen' === $von && current_user_can( Hbaes_Reisekosten_Rollen::CAP_GENEHMIGEN ) ) {
			return admin_url( 'admin.php?page=' . self::SLUG_GENEHMIGEN );
		}
		if ( 'erstatten' === $von && current_user_can( Hbaes_Reisekosten_Rollen::CAP_ERSTATTEN ) ) {
			return admin_url( 'admin.php?page=' . self::SLUG_ERSTATTEN );
		}
		if ( in_array( $von, array( 'uebersicht', 'archiv' ), true ) && Hbaes_Reisekosten_Status::darf_uebersicht( get_current_user_id() ) ) {
			// Filter der Liste wiederherstellen.
			$parameter = array( 'page' => 'archiv' === $von ? Hbaes_Reisekosten_Uebersicht::SLUG_ARCHIV : Hbaes_Reisekosten_Uebersicht::SLUG );
			foreach ( Hbaes_Reisekosten_Uebersicht::FILTER as $name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Navigation.
				$wert = isset( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
				if ( '' !== $wert ) {
					$parameter[ $name ] = $wert;
				}
			}
			return add_query_arg( $parameter, admin_url( 'admin.php' ) );
		}

		return $this->url();
	}

	/**
	 * Abschnitt Fahrtkosten.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_fahrtkosten( object $reise, bool $bearbeitbar, array $belege ): void {
		$fahrten        = Hbaes_Reisekosten_Reisen::positionen( 'fahrtkosten', (int) $reise->id );
		$verkehrsmittel = Hbaes_Reisekosten_Berechnung::verkehrsmittel();
		?>
		<h2 id="rk-fahrtkosten"><?php esc_html_e( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Datum', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Verkehrsmittel', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Strecke', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'km', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Satz', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></th>
					<?php if ( $bearbeitbar ) : ?><th></th><?php endif; ?>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $fahrten ) ) : ?>
				<tr><td colspan="<?php echo $bearbeitbar ? 8 : 7; ?>"><?php esc_html_e( 'Keine Fahrten erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $fahrten as $fahrt ) : ?>
				<tr>
					<td><?php echo esc_html( mysql2date( 'd.m.Y', $fahrt->datum ) ); ?></td>
					<td><?php echo esc_html( $verkehrsmittel[ $fahrt->verkehrsmittel ] ?? $fahrt->verkehrsmittel ); ?></td>
					<td><?php echo esc_html( $fahrt->strecke ); ?></td>
					<td style="text-align:right"><?php echo null !== $fahrt->kilometer ? esc_html( number_format_i18n( (float) $fahrt->kilometer, 1 ) ) : '–'; ?></td>
					<td style="text-align:right"><?php echo null !== $fahrt->km_satz ? esc_html( number_format_i18n( (float) $fahrt->km_satz, 2 ) . ' €/km' ) : '–'; ?></td>
					<td style="text-align:right"><?php echo esc_html( $this->geld( (float) $fahrt->betrag ) ); ?></td>
					<td><?php $this->beleg_verweis( $fahrt->beleg_id, $belege ); ?></td>
					<?php if ( $bearbeitbar ) : ?>
						<td style="text-align:right"><?php $this->positions_aktionen( 'fahrtkosten', $reise, $fahrt ); ?></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $bearbeitbar ) {
			$this->positions_formular( 'fahrtkosten', $reise, null, $belege );
		}
	}

	/**
	 * Abschnitt Verpflegungsmehraufwand.
	 *
	 * @param object $reise       Reise.
	 * @param bool   $bearbeitbar Bearbeitung erlaubt.
	 */
	private function abschnitt_verpflegung( object $reise, bool $bearbeitbar ): void {
		$tage       = Hbaes_Reisekosten_Reisen::positionen( 'verpflegung', (int) $reise->id );
		$tagesarten = Hbaes_Reisekosten_Berechnung::tagesarten();
		$mahlzeiten = array(
			'fruehstueck' => __( 'Frühstück', 'hbaes-reisekostenabrechnung' ),
			'mittagessen' => __( 'Mittagessen', 'hbaes-reisekostenabrechnung' ),
			'abendessen'  => __( 'Abendessen', 'hbaes-reisekostenabrechnung' ),
		);
		?>
		<h2 id="rk-verpflegung"><?php esc_html_e( 'Verpflegungsmehraufwand', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Die Tage ergeben sich aus dem Reisezeitraum. Bitte markieren, welche Mahlzeiten gestellt wurden (z. B. Frühstück im Hotelpreis, Essen beim Kunden).', 'hbaes-reisekostenabrechnung' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hbaes_rk_mahlzeiten_speichern">
			<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise->id ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_mahlzeiten_' . $reise->id ); ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Datum', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th><?php esc_html_e( 'Tagesart', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th style="text-align:right"><?php esc_html_e( 'Pauschale', 'hbaes-reisekostenabrechnung' ); ?></th>
						<?php foreach ( $mahlzeiten as $name ) : ?>
							<th style="text-align:center"><?php echo esc_html( $name ); ?></th>
						<?php endforeach; ?>
						<th style="text-align:right"><?php esc_html_e( 'Kürzung', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th style="text-align:right"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $tage as $tag ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'D, d.m.Y', $tag->datum ) ); ?></td>
						<td>
							<?php echo esc_html( $tagesarten[ $tag->tagesart ] ?? $tag->tagesart ); ?>
							<?php if ( (float) $tag->pauschale <= 0 ) : ?>
								<br><span class="description"><?php esc_html_e( 'nicht mehr als 8 Stunden – keine Pauschale', 'hbaes-reisekostenabrechnung' ); ?></span>
							<?php endif; ?>
						</td>
						<td style="text-align:right"><?php echo esc_html( $this->geld( (float) $tag->pauschale ) ); ?></td>
						<?php foreach ( array_keys( $mahlzeiten ) as $mahlzeit ) : ?>
							<td style="text-align:center">
								<input type="checkbox" value="1"
									name="mahlzeiten[<?php echo esc_attr( $tag->datum ); ?>][<?php echo esc_attr( $mahlzeit ); ?>]"
									aria-label="<?php echo esc_attr( $mahlzeiten[ $mahlzeit ] . ' ' . mysql2date( 'd.m.Y', $tag->datum ) ); ?>"
									<?php checked( (bool) $tag->$mahlzeit ); ?>
									<?php disabled( ! $bearbeitbar || (float) $tag->pauschale <= 0 ); ?>>
							</td>
						<?php endforeach; ?>
						<td style="text-align:right"><?php echo (float) $tag->kuerzung > 0 ? esc_html( '− ' . $this->geld( (float) $tag->kuerzung ) ) : '–'; ?></td>
						<td style="text-align:right"><?php echo esc_html( $this->geld( (float) $tag->betrag ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $bearbeitbar ) : ?>
				<?php submit_button( __( 'Mahlzeiten speichern', 'hbaes-reisekostenabrechnung' ), 'secondary' ); ?>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Abschnitt Übernachtungen.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_uebernachtungen( object $reise, bool $bearbeitbar, array $belege ): void {
		$naechte = Hbaes_Reisekosten_Reisen::positionen( 'uebernachtungen', (int) $reise->id );
		?>
		<h2 id="rk-uebernachtungen"><?php esc_html_e( 'Übernachtungen', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Anreise', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Nächte', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Unterkunft', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Frühstück inkl.', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></th>
					<?php if ( $bearbeitbar ) : ?><th></th><?php endif; ?>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $naechte ) ) : ?>
				<tr><td colspan="<?php echo $bearbeitbar ? 7 : 6; ?>"><?php esc_html_e( 'Keine Übernachtungen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $naechte as $nacht ) : ?>
				<tr>
					<td><?php echo esc_html( mysql2date( 'd.m.Y', $nacht->datum ) ); ?></td>
					<td style="text-align:right"><?php echo esc_html( (string) $nacht->naechte ); ?></td>
					<td><?php echo esc_html( $nacht->unterkunft ); ?></td>
					<td><?php echo $nacht->fruehstueck_inklusive ? esc_html__( 'ja', 'hbaes-reisekostenabrechnung' ) : esc_html__( 'nein', 'hbaes-reisekostenabrechnung' ); ?></td>
					<td style="text-align:right"><?php echo esc_html( $this->geld( (float) $nacht->betrag ) ); ?></td>
					<td><?php $this->beleg_verweis( $nacht->beleg_id, $belege ); ?></td>
					<?php if ( $bearbeitbar ) : ?>
						<td style="text-align:right"><?php $this->positions_aktionen( 'uebernachtungen', $reise, $nacht ); ?></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $bearbeitbar ) {
			$this->positions_formular( 'uebernachtungen', $reise, null, $belege );
		}
	}

	/**
	 * Abschnitt Spesen (z. B. Startgeld), Beleg optional.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_spesen( object $reise, bool $bearbeitbar, array $belege ): void {
		$spesen = Hbaes_Reisekosten_Reisen::positionen( 'spesen', (int) $reise->id );
		?>
		<h2 id="rk-spesen"><?php esc_html_e( 'Spesen', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></th>
					<?php if ( $bearbeitbar ) : ?><th></th><?php endif; ?>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $spesen ) ) : ?>
				<tr><td colspan="<?php echo $bearbeitbar ? 4 : 3; ?>"><?php esc_html_e( 'Keine Spesen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $spesen as $spese ) : ?>
				<tr>
					<td><?php echo esc_html( $spese->spesenart ); ?></td>
					<td style="text-align:right"><?php echo esc_html( $this->geld( (float) $spese->betrag ) ); ?></td>
					<td><?php $this->beleg_verweis( $spese->beleg_id, $belege ); ?></td>
					<?php if ( $bearbeitbar ) : ?>
						<td style="text-align:right"><?php $this->positions_aktionen( 'spesen', $reise, $spese ); ?></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		if ( $bearbeitbar ) {
			$this->positions_formular( 'spesen', $reise, null, $belege );
		}
	}

	/**
	 * Abschnitt Belege.
	 *
	 * @param object   $reise       Reise.
	 * @param bool     $bearbeitbar Bearbeitung erlaubt.
	 * @param object[] $belege      Belege der Reise.
	 */
	private function abschnitt_belege( object $reise, bool $bearbeitbar, array $belege ): void {
		?>
		<h2 id="rk-belege"><?php esc_html_e( 'Belege', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Datei', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Beschreibung', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Größe', 'hbaes-reisekostenabrechnung' ); ?></th>
					<th><?php esc_html_e( 'Hochgeladen', 'hbaes-reisekostenabrechnung' ); ?></th>
					<?php if ( $bearbeitbar ) : ?><th></th><?php endif; ?>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $belege ) ) : ?>
				<tr><td colspan="<?php echo $bearbeitbar ? 5 : 4; ?>"><?php esc_html_e( 'Keine Belege hochgeladen.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $belege as $beleg ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( $this->download_url( (int) $beleg->id ) ); ?>"><?php echo esc_html( $beleg->dateiname_original ); ?></a></td>
					<td><?php echo esc_html( $beleg->beschreibung ); ?></td>
					<td style="text-align:right"><?php echo esc_html( size_format( (int) $beleg->groesse ) ); ?></td>
					<td><?php echo esc_html( mysql2date( 'd.m.Y H:i', $beleg->hochgeladen_am ) ); ?></td>
					<?php if ( $bearbeitbar ) : ?>
						<td style="text-align:right">
							<?php
							$this->loesch_button(
								'hbaes_rk_beleg_loeschen',
								'hbaes_rk_beleg_loeschen_' . $beleg->id,
								array(
									'reise_id' => $reise->id,
									'beleg_id' => $beleg->id,
								),
								__( 'Löschen', 'hbaes-reisekostenabrechnung' ),
								__( 'Beleg löschen? Verweise in Positionen werden entfernt.', 'hbaes-reisekostenabrechnung' )
							);
							?>
						</td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $bearbeitbar ) : ?>
			<h3><?php esc_html_e( 'Beleg hochladen', 'hbaes-reisekostenabrechnung' ); ?></h3>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hbaes_rk_beleg_hochladen">
				<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise->id ); ?>">
				<?php wp_nonce_field( 'hbaes_rk_beleg_hochladen_' . $reise->id ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="rk-beleg"><?php esc_html_e( 'Datei', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="file" id="rk-beleg" name="beleg" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
							<p class="description"><?php esc_html_e( 'PDF, JPG oder PNG, höchstens 10 MB.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="rk-beleg-beschreibung"><?php esc_html_e( 'Beschreibung', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="text" id="rk-beleg-beschreibung" name="beschreibung" class="regular-text" maxlength="255" placeholder="<?php esc_attr_e( 'z. B. Hotelrechnung, Bahnticket', 'hbaes-reisekostenabrechnung' ); ?>"></td>
					</tr>
				</table>
				<?php submit_button( __( 'Hochladen', 'hbaes-reisekostenabrechnung' ), 'secondary' ); ?>
			</form>
		<?php endif; ?>
		<?php
	}

	/**
	 * Eigene Seite zum Bearbeiten einer Position.
	 *
	 * @param string $typ    Positionstyp.
	 * @param object $reise  Reise.
	 * @param int    $pos_id Positions-ID.
	 */
	private function position_seite( string $typ, object $reise, int $pos_id ): void {
		$position = Hbaes_Reisekosten_Reisen::position_holen( $typ, $pos_id );
		if ( null === $position || (int) $position->reise_id !== (int) $reise->id ) {
			$this->hinweis( 'error', __( 'Die Position wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
			$this->zurueck_link( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) );
			return;
		}

		/* translators: %s: Positionstyp. */
		echo '<h1>' . esc_html( sprintf( __( '%s bearbeiten', 'hbaes-reisekostenabrechnung' ), Hbaes_Reisekosten_Reisen::positionsname( $typ ) ) ) . '</h1>';
		echo '<p>' . esc_html( $reise->zweck . ' · ' . $this->zeitraum( $reise ) ) . '</p>';

		$this->positions_formular( $typ, $reise, $position, Hbaes_Reisekosten_Belege::fuer_reise( (int) $reise->id ) );
		$this->zurueck_link( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) . '#rk-' . $typ );
	}

	/**
	 * Formular für eine Fahrt-, Übernachtungs- oder Spesenposition (neu oder bearbeiten).
	 *
	 * @param string      $typ      Positionstyp.
	 * @param object      $reise    Reise.
	 * @param object|null $position Bestehende Position oder null.
	 * @param object[]    $belege   Belege der Reise.
	 */
	private function positions_formular( string $typ, object $reise, ?object $position, array $belege ): void {
		$von   = substr( $reise->beginn, 0, 10 );
		$bis   = substr( $reise->ende, 0, 10 );
		$werte = (array) ( $position ?? array() );

		// Nach einem Fehler die eingegebenen Werte wieder anzeigen – nur im betroffenen Formular.
		if ( ! empty( $this->alte_eingabe ) && ( $this->alte_eingabe['_typ'] ?? '' ) === $typ && (int) ( $this->alte_eingabe['_pos'] ?? 0 ) === (int) ( $position->id ?? 0 ) ) {
			$werte = $this->alte_eingabe;
		}

		$feld_id = static fn( string $name ): string => 'rk-' . $typ . '-' . $name . ( $position ? '-' . $position->id : '' );
		$saetze  = Hbaes_Reisekosten_Berechnung::saetze();

		if ( null === $position ) {
			$titel = array(
				'fahrtkosten'     => __( 'Fahrt hinzufügen', 'hbaes-reisekostenabrechnung' ),
				'uebernachtungen' => __( 'Übernachtung hinzufügen', 'hbaes-reisekostenabrechnung' ),
				'spesen'          => __( 'Spesen hinzufügen', 'hbaes-reisekostenabrechnung' ),
			);
			echo '<h3>' . esc_html( $titel[ $typ ] ?? '' ) . '</h3>';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo 'fahrtkosten' === $typ ? ' class="hbaes-rk-fahrt"' : ''; ?>>
			<input type="hidden" name="action" value="hbaes_rk_position_speichern">
			<input type="hidden" name="typ" value="<?php echo esc_attr( $typ ); ?>">
			<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise->id ); ?>">
			<input type="hidden" name="pos_id" value="<?php echo esc_attr( (string) ( $position->id ?? 0 ) ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_position_speichern_' . $reise->id ); ?>
			<table class="form-table" role="presentation">
				<?php if ( 'spesen' === $typ ) : ?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'spesenart' ) ); ?>"><?php esc_html_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="text" id="<?php echo esc_attr( $feld_id( 'spesenart' ) ); ?>" name="spesenart" class="regular-text" maxlength="255" required placeholder="<?php esc_attr_e( 'z. B. Startgeld', 'hbaes-reisekostenabrechnung' ); ?>" value="<?php echo esc_attr( (string) ( $werte['spesenart'] ?? '' ) ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>"><?php esc_html_e( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="number" id="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>" name="betrag" min="0.01" step="0.01" class="small-text" required value="<?php echo esc_attr( (string) ( $werte['betrag'] ?? '' ) ); ?>"></td>
					</tr>
				<?php else : ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'datum' ) ); ?>"><?php echo esc_html( 'fahrtkosten' === $typ ? __( 'Datum', 'hbaes-reisekostenabrechnung' ) : __( 'Anreisedatum', 'hbaes-reisekostenabrechnung' ) ); ?></label></th>
					<td><input type="date" id="<?php echo esc_attr( $feld_id( 'datum' ) ); ?>" name="datum" required min="<?php echo esc_attr( $von ); ?>" max="<?php echo esc_attr( $bis ); ?>" value="<?php echo esc_attr( (string) ( $werte['datum'] ?? $von ) ); ?>"></td>
				</tr>
				<?php if ( 'fahrtkosten' === $typ ) : ?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'verkehrsmittel' ) ); ?>"><?php esc_html_e( 'Verkehrsmittel', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td>
							<select id="<?php echo esc_attr( $feld_id( 'verkehrsmittel' ) ); ?>" name="verkehrsmittel">
								<?php foreach ( Hbaes_Reisekosten_Berechnung::verkehrsmittel() as $schluessel => $name ) : ?>
									<?php $km_satz = Hbaes_Reisekosten_Berechnung::ist_km_abrechnung( $schluessel ) ? Hbaes_Reisekosten_Berechnung::kilometergeld( $schluessel, 1 )['km_satz'] : null; ?>
									<option value="<?php echo esc_attr( $schluessel ); ?>"<?php echo null !== $km_satz ? ' data-km-satz="' . esc_attr( number_format( $km_satz, 2, '.', '' ) ) . '"' : ''; ?> <?php selected( (string) ( $werte['verkehrsmittel'] ?? 'pkw_privat' ), $schluessel ); ?>><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'strecke' ) ); ?>"><?php esc_html_e( 'Strecke', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="text" id="<?php echo esc_attr( $feld_id( 'strecke' ) ); ?>" name="strecke" class="regular-text" maxlength="255" required placeholder="<?php esc_attr_e( 'z. B. Linz – München', 'hbaes-reisekostenabrechnung' ); ?>" value="<?php echo esc_attr( (string) ( $werte['strecke'] ?? '' ) ); ?>"></td>
					</tr>
					<tr class="hbaes-rk-km-zeile">
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'kilometer' ) ); ?>"><?php esc_html_e( 'Kilometer', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="number" id="<?php echo esc_attr( $feld_id( 'kilometer' ) ); ?>" name="kilometer" min="0" step="0.1" class="small-text" value="<?php echo esc_attr( (string) ( $werte['kilometer'] ?? '' ) ); ?>">
							<button type="button" class="button hbaes-rk-berechnen" hidden
								data-vorlage="<?php /* translators: Platzhalter %km, %satz, %betrag – bitte unverändert lassen. */ esc_attr_e( '%km km × %satz €/km = %betrag €', 'hbaes-reisekostenabrechnung' ); ?>"><?php esc_html_e( 'Betrag berechnen', 'hbaes-reisekostenabrechnung' ); ?></button>
							<span class="hbaes-rk-berechnung" aria-live="polite" style="margin-left:.5em;font-weight:600"></span>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: Satz Pkw, 2: Satz Motorrad. */
										__( 'Nur bei Privatfahrzeug: Betrag = Kilometer × Satz (Pkw %1$s €/km, Motorrad %2$s €/km).', 'hbaes-reisekostenabrechnung' ),
										number_format_i18n( $saetze['km_pkw'], 2 ),
										number_format_i18n( $saetze['km_motorrad'], 2 )
									)
								);
								?>
							</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>"><?php esc_html_e( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="number" id="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>" name="betrag" min="0" step="0.01" class="small-text" value="<?php echo esc_attr( (string) ( $werte['betrag'] ?? '' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Bei Bahn, Flug, Taxi usw.: Betrag laut Beleg. Bei Privatfahrzeug wird der Betrag beim Speichern immer aus Kilometern × Satz berechnet.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
					</tr>
				<?php else : ?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'naechte' ) ); ?>"><?php esc_html_e( 'Nächte', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="number" id="<?php echo esc_attr( $feld_id( 'naechte' ) ); ?>" name="naechte" min="1" step="1" class="small-text" required value="<?php echo esc_attr( (string) ( $werte['naechte'] ?? 1 ) ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'unterkunft' ) ); ?>"><?php esc_html_e( 'Unterkunft', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="text" id="<?php echo esc_attr( $feld_id( 'unterkunft' ) ); ?>" name="unterkunft" class="regular-text" maxlength="255" required value="<?php echo esc_attr( (string) ( $werte['unterkunft'] ?? '' ) ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>"><?php esc_html_e( 'Betrag (€)', 'hbaes-reisekostenabrechnung' ); ?></label></th>
						<td><input type="number" id="<?php echo esc_attr( $feld_id( 'betrag' ) ); ?>" name="betrag" min="0" step="0.01" class="small-text" required value="<?php echo esc_attr( (string) ( $werte['betrag'] ?? '' ) ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Frühstück', 'hbaes-reisekostenabrechnung' ); ?></th>
						<td><label><input type="checkbox" name="fruehstueck_inklusive" value="1" <?php checked( ! empty( $werte['fruehstueck_inklusive'] ) ); ?>> <?php esc_html_e( 'im Preis enthalten', 'hbaes-reisekostenabrechnung' ); ?></label>
							<p class="description"><?php esc_html_e( 'Dann bitte das Frühstück zusätzlich im Abschnitt Verpflegung als gestellt markieren.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
					</tr>
				<?php endif; ?>
				<?php endif; ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $feld_id( 'beleg' ) ); ?>"><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></label></th>
					<td>
						<select id="<?php echo esc_attr( $feld_id( 'beleg' ) ); ?>" name="beleg_id">
							<option value="0"><?php esc_html_e( '– kein Beleg –', 'hbaes-reisekostenabrechnung' ); ?></option>
							<?php foreach ( $belege as $beleg ) : ?>
								<option value="<?php echo esc_attr( (string) $beleg->id ); ?>" <?php selected( (int) ( $werte['beleg_id'] ?? 0 ), (int) $beleg->id ); ?>>
									<?php echo esc_html( $beleg->dateiname_original . ( '' !== $beleg->beschreibung ? ' – ' . $beleg->beschreibung : '' ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php if ( 'spesen' === $typ ) : ?>
							<p class="description"><?php esc_html_e( 'Optional – Spesen brauchen keinen Beleg.', 'hbaes-reisekostenabrechnung' ); ?></p>
						<?php endif; ?>
						<?php if ( empty( $belege ) ) : ?>
							<p class="description"><?php esc_html_e( 'Belege zuerst unten im Abschnitt „Belege“ hochladen.', 'hbaes-reisekostenabrechnung' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
			<?php submit_button( $position ? __( 'Position speichern', 'hbaes-reisekostenabrechnung' ) : __( 'Hinzufügen', 'hbaes-reisekostenabrechnung' ), $position ? 'primary' : 'secondary' ); ?>
		</form>
		<?php
	}

	/* =====================================================================
	 * Handler (admin-post.php)
	 * ================================================================== */

	/**
	 * Reise anlegen oder Kopfdaten speichern.
	 */
	public function reise_speichern(): void {
		$this->anfrage_pruefen( 'hbaes_rk_reise_speichern' );

		$id      = $this->post_int( 'reise_id' );
		$uid     = get_current_user_id();
		$eingabe = array(
			'zweck'       => $this->post_text( 'zweck' ),
			'reiseziel'   => $this->post_text( 'reiseziel' ),
			'mitreisende' => $this->post_text( 'mitreisende' ),
			'beginn'      => $this->post_text( 'beginn' ),
			'ende'        => $this->post_text( 'ende' ),
			'bemerkung'   => isset( $_POST['bemerkung'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bemerkung'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- In anfrage_pruefen() geprüft.
		);

		$ergebnis = $id > 0
			? Hbaes_Reisekosten_Reisen::aktualisieren( $id, $eingabe, $uid )
			: Hbaes_Reisekosten_Reisen::anlegen( $eingabe, $uid );

		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message(), $eingabe );
			$this->weiter( $id > 0 ? $this->url( array( 'aktion' => 'bearbeiten', 'reise' => $id ) ) : admin_url( 'admin.php?page=' . self::SLUG_NEU ) );
		}

		$this->merken( 'success', $id > 0 ? __( 'Reise gespeichert.', 'hbaes-reisekostenabrechnung' ) : __( 'Reise angelegt. Jetzt Fahrten, Übernachtungen und Belege erfassen.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $id > 0 ? $id : (int) $ergebnis ) ) );
	}

	/**
	 * Reise löschen.
	 */
	public function reise_loeschen(): void {
		$id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_reise_loeschen_' . $id );

		$ergebnis = Hbaes_Reisekosten_Reisen::loeschen( $id, get_current_user_id() );
		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message() );
			$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $id ) ) );
		}

		$this->merken( 'success', __( 'Reise gelöscht.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( $this->url() );
	}

	/**
	 * Status ändern (Einreichen, Zurückziehen, Genehmigen, Ablehnen, Erstatten).
	 */
	public function status_aendern(): void {
		$id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_status_' . $id );

		$neu   = sanitize_key( $this->post_text( 'neu' ) );
		$reise = Hbaes_Reisekosten_Reisen::holen( $id );
		$zweck = $reise ? $reise->zweck : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce oben geprüft.
		$grund = isset( $_POST['grund'] ) && is_scalar( $_POST['grund'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['grund'] ) ) : '';

		// Genehmiger und Abrechnung kehren nach der Entscheidung zu ihrer Liste zurück.
		$von = array(
			Hbaes_Reisekosten_Status::GENEHMIGT => 'genehmigen',
			Hbaes_Reisekosten_Status::ABGELEHNT => 'genehmigen',
			Hbaes_Reisekosten_Status::ERSTATTET => 'erstatten',
		)[ $neu ] ?? '';

		$ergebnis = Hbaes_Reisekosten_Reisen::status_wechseln( $id, $neu, get_current_user_id(), $grund );

		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message(), array( '_neu' => $neu ) );
			$this->weiter( $this->url( array_filter( array( 'aktion' => 'ansehen', 'reise' => $id, 'von' => $von ) ) ) );
		}

		$texte = array(
			Hbaes_Reisekosten_Status::EINGEREICHT => __( 'Reise eingereicht.', 'hbaes-reisekostenabrechnung' ),
			Hbaes_Reisekosten_Status::ENTWURF     => __( 'Reise zurückgezogen – sie kann wieder bearbeitet werden.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			Hbaes_Reisekosten_Status::GENEHMIGT   => __( 'Reise „%s“ genehmigt.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			Hbaes_Reisekosten_Status::ABGELEHNT   => __( 'Reise „%s“ abgelehnt.', 'hbaes-reisekostenabrechnung' ),
			/* translators: %s: Reisezweck. */
			Hbaes_Reisekosten_Status::ERSTATTET   => __( 'Reise „%s“ als erstattet markiert.', 'hbaes-reisekostenabrechnung' ),
		);
		$this->merken( 'success', sprintf( $texte[ $neu ] ?? __( 'Status geändert.', 'hbaes-reisekostenabrechnung' ), $zweck ) );

		if ( 'genehmigen' === $von ) {
			$this->weiter( admin_url( 'admin.php?page=' . self::SLUG_GENEHMIGEN ) );
		}
		if ( 'erstatten' === $von ) {
			$this->weiter( admin_url( 'admin.php?page=' . self::SLUG_ERSTATTEN ) );
		}
		$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $id ) ) );
	}

	/**
	 * Fahrt- oder Übernachtungsposition speichern.
	 */
	public function position_speichern(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_position_speichern_' . $reise_id );

		$typ     = sanitize_key( $this->post_text( 'typ' ) );
		$pos_id  = $this->post_int( 'pos_id' );
		$eingabe = array(
			'datum'                 => $this->post_text( 'datum' ),
			'verkehrsmittel'        => $this->post_text( 'verkehrsmittel' ),
			'strecke'               => $this->post_text( 'strecke' ),
			'kilometer'             => $this->post_text( 'kilometer' ),
			'betrag'                => $this->post_text( 'betrag' ),
			'naechte'               => $this->post_text( 'naechte' ),
			'unterkunft'            => $this->post_text( 'unterkunft' ),
			'fruehstueck_inklusive' => $this->post_text( 'fruehstueck_inklusive' ),
			'spesenart'             => $this->post_text( 'spesenart' ),
			'beleg_id'              => $this->post_text( 'beleg_id' ),
		);

		$ergebnis = Hbaes_Reisekosten_Reisen::position_speichern( $typ, $reise_id, $eingabe, get_current_user_id(), $pos_id );

		if ( is_wp_error( $ergebnis ) ) {
			$this->merken( 'error', $ergebnis->get_error_message(), $eingabe + array( '_typ' => $typ, '_pos' => $pos_id ) );
			$this->weiter(
				$pos_id > 0
					? $this->url( array( 'aktion' => 'position', 'reise' => $reise_id, 'typ' => $typ, 'pos' => $pos_id ) )
					: $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise_id ) ) . '#rk-' . $typ
			);
		}

		$this->merken( 'success', __( 'Position gespeichert.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise_id ) ) . '#rk-' . $typ );
	}

	/**
	 * Fahrt- oder Übernachtungsposition löschen.
	 */
	public function position_loeschen(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$typ      = sanitize_key( $this->post_text( 'typ' ) );
		$pos_id   = $this->post_int( 'pos_id' );
		$this->anfrage_pruefen( 'hbaes_rk_position_loeschen_' . $typ . '_' . $pos_id );

		$ergebnis = Hbaes_Reisekosten_Reisen::position_loeschen( $typ, $reise_id, $pos_id, get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Position gelöscht.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise_id ) ) . '#rk-' . $typ );
	}

	/**
	 * Gestellte Mahlzeiten speichern.
	 */
	public function mahlzeiten_speichern(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_mahlzeiten_' . $reise_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce oben geprüft; es wird nur das Vorhandensein der Schlüssel ausgewertet.
		$roh     = isset( $_POST['mahlzeiten'] ) && is_array( $_POST['mahlzeiten'] ) ? wp_unslash( $_POST['mahlzeiten'] ) : array();
		$auswahl = array();
		foreach ( Hbaes_Reisekosten_Reisen::positionen( 'verpflegung', $reise_id ) as $tag ) {
			foreach ( array( 'fruehstueck', 'mittagessen', 'abendessen' ) as $mahlzeit ) {
				$auswahl[ $tag->datum ][ $mahlzeit ] = ! empty( $roh[ $tag->datum ][ $mahlzeit ] );
			}
		}

		$ergebnis = Hbaes_Reisekosten_Reisen::mahlzeiten_speichern( $reise_id, $auswahl, get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Mahlzeiten gespeichert, Verpflegung neu berechnet.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise_id ) ) . '#rk-verpflegung' );
	}

	/**
	 * Beleg hochladen.
	 */
	public function beleg_hochladen(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$this->anfrage_pruefen( 'hbaes_rk_beleg_hochladen_' . $reise_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce geprüft; Datei wird in Belege::ablegen() validiert.
		$datei = isset( $_FILES['beleg'] ) && is_array( $_FILES['beleg'] ) ? $_FILES['beleg'] : array();

		$ergebnis = Hbaes_Reisekosten_Belege::hochladen( $reise_id, $datei, $this->post_text( 'beschreibung' ), get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Beleg hochgeladen.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise_id ) ) . '#rk-belege' );
	}

	/**
	 * Beleg löschen.
	 */
	public function beleg_loeschen(): void {
		$reise_id = $this->post_int( 'reise_id' );
		$beleg_id = $this->post_int( 'beleg_id' );
		$this->anfrage_pruefen( 'hbaes_rk_beleg_loeschen_' . $beleg_id );

		$ergebnis = Hbaes_Reisekosten_Belege::loeschen( $reise_id, $beleg_id, get_current_user_id() );
		$this->merken( is_wp_error( $ergebnis ) ? 'error' : 'success', is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : __( 'Beleg gelöscht.', 'hbaes-reisekostenabrechnung' ) );
		$this->weiter( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise_id ) ) . '#rk-belege' );
	}

	/**
	 * Beleg herunterladen (GET mit Nonce).
	 */
	public function beleg_herunterladen(): void {
		$beleg_id = isset( $_GET['beleg'] ) ? absint( $_GET['beleg'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce folgt.
		$this->anfrage_pruefen( 'hbaes_rk_beleg_' . $beleg_id );

		Hbaes_Reisekosten_Belege::ausliefern( $beleg_id, get_current_user_id() );
	}

	/**
	 * Abrechnung als PDF herunterladen (GET mit Nonce).
	 */
	public function pdf_herunterladen(): void {
		$reise_id = isset( $_GET['reise'] ) ? absint( $_GET['reise'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce folgt.
		$this->anfrage_pruefen( 'hbaes_rk_pdf_' . $reise_id );

		Hbaes_Reisekosten_Pdf::ausliefern( $reise_id, get_current_user_id() );
	}

	/* =====================================================================
	 * Bausteine und Hilfen
	 * ================================================================== */

	/**
	 * Lädt eine Reise für die Anzeige und prüft das Leserecht (mit Hinweis bei Fehler).
	 *
	 * @param int $reise_id Reise-ID.
	 * @return object|null
	 */
	private function reise_fuer_anzeige( int $reise_id ): ?object {
		$reise = Hbaes_Reisekosten_Reisen::holen( $reise_id );
		$uid   = get_current_user_id();

		if ( null === $reise ) {
			$this->hinweis( 'error', __( 'Die Reise wurde nicht gefunden.', 'hbaes-reisekostenabrechnung' ) );
			$this->zurueck_link( $this->url() );
			return null;
		}

		if ( ! Hbaes_Reisekosten_Status::darf_ansehen( $reise, $uid ) ) {
			Hbaes_Reisekosten_Reisen::zugriff_verweigert( 'Reise ansehen', $reise_id, $uid );
			$this->hinweis( 'error', __( 'Du hast keine Berechtigung, diese Reise anzusehen.', 'hbaes-reisekostenabrechnung' ) );
			$this->zurueck_link( $this->url() );
			return null;
		}

		return $reise;
	}

	/**
	 * Button für einen Statuswechsel.
	 *
	 * @param int    $reise_id  Reise-ID.
	 * @param string $neu       Ziel-Status.
	 * @param string $text      Beschriftung.
	 * @param bool   $primaer   Primärer Button.
	 * @param string $rueckfrage Bestätigungstext.
	 */
	private function status_button( int $reise_id, string $neu, string $text, bool $primaer, string $rueckfrage ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
			<input type="hidden" name="action" value="hbaes_rk_status">
			<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise_id ); ?>">
			<input type="hidden" name="neu" value="<?php echo esc_attr( $neu ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_status_' . $reise_id ); ?>
			<button type="submit" class="button <?php echo $primaer ? 'button-primary' : ''; ?>"><?php echo esc_html( $text ); ?></button>
		</form>
		<?php
	}

	/**
	 * Lösch-Button mit Rückfrage.
	 *
	 * @param string               $aktion       admin-post-Aktion.
	 * @param string               $nonce_aktion Nonce-Aktion.
	 * @param array<string, mixed> $felder       Versteckte Felder.
	 * @param string               $text         Beschriftung.
	 * @param string               $rueckfrage   Bestätigungstext.
	 */
	private function loesch_button( string $aktion, string $nonce_aktion, array $felder, string $text, string $rueckfrage ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
			<input type="hidden" name="action" value="<?php echo esc_attr( $aktion ); ?>">
			<?php foreach ( $felder as $name => $wert ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $wert ); ?>">
			<?php endforeach; ?>
			<?php wp_nonce_field( $nonce_aktion ); ?>
			<button type="submit" class="button-link button-link-delete"><?php echo esc_html( $text ); ?></button>
		</form>
		<?php
	}

	/**
	 * Bearbeiten/Löschen einer Position.
	 *
	 * @param string $typ      Positionstyp.
	 * @param object $reise    Reise.
	 * @param object $position Position.
	 */
	private function positions_aktionen( string $typ, object $reise, object $position ): void {
		printf(
			'<a href="%s">%s</a> | ',
			esc_url( $this->url( array( 'aktion' => 'position', 'reise' => $reise->id, 'typ' => $typ, 'pos' => $position->id ) ) ),
			esc_html__( 'Bearbeiten', 'hbaes-reisekostenabrechnung' )
		);
		$this->loesch_button(
			'hbaes_rk_position_loeschen',
			'hbaes_rk_position_loeschen_' . $typ . '_' . $position->id,
			array(
				'reise_id' => $reise->id,
				'typ'      => $typ,
				'pos_id'   => $position->id,
			),
			__( 'Löschen', 'hbaes-reisekostenabrechnung' ),
			__( 'Position löschen?', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Verweis auf einen Beleg in einer Positionszeile.
	 *
	 * @param mixed    $beleg_id Beleg-ID oder null.
	 * @param object[] $belege   Belege der Reise.
	 */
	private function beleg_verweis( $beleg_id, array $belege ): void {
		foreach ( $belege as $beleg ) {
			if ( (int) $beleg->id === (int) $beleg_id ) {
				printf( '<a href="%s">%s</a>', esc_url( $this->download_url( (int) $beleg->id ) ), esc_html( $beleg->dateiname_original ) );
				return;
			}
		}
		echo '–';
	}

	/**
	 * Download-URL eines Belegs (mit Nonce).
	 *
	 * @param int $beleg_id Beleg-ID.
	 * @return string
	 */
	private function download_url( int $beleg_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=hbaes_rk_beleg_herunterladen&beleg=' . $beleg_id ), 'hbaes_rk_beleg_' . $beleg_id );
	}

	/**
	 * Prüft Nonce und Grundrecht einer schreibenden Anfrage.
	 *
	 * @param string $nonce_aktion Nonce-Aktion.
	 */
	private function anfrage_pruefen( string $nonce_aktion ): void {
		check_admin_referer( $nonce_aktion );
		$this->darf_erfassen_oder_sterben();
	}

	/**
	 * Bricht ab, wenn der Benutzer keine Reisekosten erfassen darf.
	 */
	private function darf_erfassen_oder_sterben(): void {
		$this->darf_oder_sterben( Hbaes_Reisekosten_Rollen::CAP_ERFASSEN );
	}

	/**
	 * URL zur Hauptseite mit Parametern.
	 *
	 * @param array<string, mixed> $parameter Query-Parameter.
	 * @return string
	 */
	private function url( array $parameter = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $parameter ), admin_url( 'admin.php' ) );
	}

	/**
	 * Textfeld aus $_POST (Nonce wird vorher in anfrage_pruefen() geprüft).
	 *
	 * @param string $name Feldname.
	 * @return string
	 */
	private function post_text( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) ) : '';
	}

	/**
	 * Ganzzahl aus $_POST.
	 *
	 * @param string $name Feldname.
	 * @return int
	 */
	private function post_int( string $name ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ? absint( $_POST[ $name ] ) : 0;
	}

}
