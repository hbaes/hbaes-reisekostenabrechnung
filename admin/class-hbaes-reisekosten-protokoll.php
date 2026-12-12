<?php
/**
 * Protokollseite (internes Log).
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zeigt die neuesten Einträge aus hbaes_rk_log und den Hinweis nach einer Wiederherstellung.
 */
final class Hbaes_Reisekosten_Protokoll {

	/**
	 * Slug der Protokollseite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-protokoll';

	/**
	 * Anzahl angezeigter Einträge.
	 */
	private const ANZAHL = 200;

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_notices', array( $this, 'hinweis_warnungen' ) );
	}

	/**
	 * Admin-Hinweis, wenn die letzte Wiederherstellung Warnungen erzeugt hat.
	 */
	public function hinweis_warnungen(): void {
		$anzahl = (int) get_option( Hbaes_Reisekosten_Backup::OPTION_WARNUNGEN, 0 );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nur Seitenerkennung.
		$seite = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( $anzahl < 1 || self::SEITEN_SLUG === $seite || ! current_user_can( Hbaes_Reisekosten_Rollen::CAP_VERWALTEN ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: Anzahl Warnungen. */
					_n(
						'Reisekostenabrechnung: Bei der Wiederherstellung des Backups gab es %d Warnung zu Benutzerzuordnungen.',
						'Reisekostenabrechnung: Bei der Wiederherstellung des Backups gab es %d Warnungen zu Benutzerzuordnungen.',
						$anzahl,
						'hbaes-reisekostenabrechnung'
					),
					$anzahl
				)
			),
			esc_url( admin_url( 'admin.php?page=' . self::SEITEN_SLUG ) ),
			esc_html__( 'Protokoll ansehen', 'hbaes-reisekostenabrechnung' )
		);
	}

	/**
	 * Rendert die Protokollseite. Der Aufruf gilt als „Warnungen gesehen“.
	 */
	public function seite_ausgeben(): void {
		if ( ! current_user_can( Hbaes_Reisekosten_Rollen::CAP_VERWALTEN ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'hbaes-reisekostenabrechnung' ) );
		}

		delete_option( Hbaes_Reisekosten_Backup::OPTION_WARNUNGEN );

		$eintraege = Hbaes_Reisekosten_Log::eintraege( self::ANZAHL );
		$stufen    = array(
			Hbaes_Reisekosten_Log::INFO    => __( 'Info', 'hbaes-reisekostenabrechnung' ),
			Hbaes_Reisekosten_Log::WARNUNG => __( 'Warnung', 'hbaes-reisekostenabrechnung' ),
			Hbaes_Reisekosten_Log::FEHLER  => __( 'Fehler', 'hbaes-reisekostenabrechnung' ),
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p>
				<?php
				/* translators: %d: Anzahl Einträge. */
				echo esc_html( sprintf( __( 'Die neuesten %d Einträge.', 'hbaes-reisekostenabrechnung' ), self::ANZAHL ) );
				?>
			</p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Zeitpunkt', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Stufe', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Bereich', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Meldung', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Ausgelöst von', 'hbaes-reisekostenabrechnung' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $eintraege ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Keine Einträge vorhanden.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $eintraege as $eintrag ) : ?>
					<?php
					$benutzer = (int) $eintrag->benutzer_id > 0 ? get_userdata( (int) $eintrag->benutzer_id ) : false;
					$farbe    = array(
						Hbaes_Reisekosten_Log::WARNUNG => '#996800',
						Hbaes_Reisekosten_Log::FEHLER  => '#d63638',
					)[ $eintrag->stufe ] ?? 'inherit';
					?>
					<tr>
						<td><?php echo esc_html( get_date_from_gmt( $eintrag->zeitpunkt, 'd.m.Y H:i:s' ) ); ?></td>
						<td style="color: <?php echo esc_attr( $farbe ); ?>; font-weight: 600;">
							<?php echo esc_html( $stufen[ $eintrag->stufe ] ?? $eintrag->stufe ); ?>
						</td>
						<td><?php echo esc_html( $eintrag->bereich ); ?></td>
						<td>
							<?php echo esc_html( $eintrag->nachricht ); ?>
							<?php if ( ! empty( $eintrag->kontext ) ) : ?>
								<details><summary><?php esc_html_e( 'Details', 'hbaes-reisekostenabrechnung' ); ?></summary>
									<pre style="white-space: pre-wrap;"><?php echo esc_html( (string) wp_json_encode( json_decode( $eintrag->kontext ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
								</details>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $benutzer ? $benutzer->user_login : __( 'System', 'hbaes-reisekostenabrechnung' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
