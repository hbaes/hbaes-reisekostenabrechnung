<?php
/**
 * Seite „Papierkorb“: gelöschte Reisen ansehen und wiederherstellen.
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Papierkorb für den Reisekosten-Admin. Endgültig gelöscht wird nach der Frist vom täglichen Cron.
 */
final class Hbaes_Reisekosten_Papierkorb {

	use Hbaes_Reisekosten_Seiten_Hilfen;

	/**
	 * Slug der Seite.
	 */
	public const SEITEN_SLUG = 'hbaes-reisekosten-papierkorb';

	/**
	 * Hooks registrieren.
	 */
	public function registrieren(): void {
		add_action( 'admin_post_hbaes_rk_wiederherstellen', array( $this, 'wiederherstellen' ) );
	}

	/**
	 * Gibt die Seite aus.
	 */
	public function seite_ausgeben(): void {
		$this->darf_oder_sterben( Hbaes_Reisekosten_Rollen::CAP_VERWALTEN );

		$reisen = Hbaes_Reisekosten_Reisen::papierkorb();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Papierkorb', 'hbaes-reisekostenabrechnung' ); ?></h1>
			<?php $this->meldungen_ausgeben(); ?>
			<p>
				<?php
				printf(
					/* translators: %d: Anzahl Tage. */
					esc_html__( 'Gelöschte Reisen bleiben %d Tage im Papierkorb und werden danach samt Positionen und Belegdateien endgültig gelöscht.', 'hbaes-reisekostenabrechnung' ),
					(int) Hbaes_Reisekosten_Reisen::PAPIERKORB_TAGE
				);
				?>
			</p>

			<?php if ( empty( $reisen ) ) : ?>
				<p><em><?php esc_html_e( 'Der Papierkorb ist leer.', 'hbaes-reisekostenabrechnung' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Nr.', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th class="num"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th><?php esc_html_e( 'Gelöscht', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th><?php esc_html_e( 'Endgültig ab', 'hbaes-reisekostenabrechnung' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $reisen as $reise ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $reise->id ); ?></td>
								<td><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td>
								<td><?php echo esc_html( $reise->zweck ); ?></td>
								<td><?php echo esc_html( $reise->reiseziel ); ?></td>
								<td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
								<td class="num"><?php echo esc_html( $this->geld( (float) $reise->summe ) ); ?></td>
								<td>
									<?php
									echo esc_html( mysql2date( 'd.m.Y H:i', $reise->geloescht_am ) );
									if ( (int) $reise->geloescht_von > 0 ) {
										echo '<br><small>' . esc_html( $this->benutzername( (int) $reise->geloescht_von ) ) . '</small>';
									}
									?>
								</td>
								<td><?php echo esc_html( mysql2date( 'd.m.Y', gmdate( 'Y-m-d H:i:s', strtotime( $reise->geloescht_am ) + Hbaes_Reisekosten_Reisen::PAPIERKORB_TAGE * DAY_IN_SECONDS ) ) ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="hbaes_rk_wiederherstellen">
										<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise->id ); ?>">
										<?php wp_nonce_field( 'hbaes_rk_wiederherstellen_' . $reise->id ); ?>
										<button type="submit" class="button"><?php esc_html_e( 'Wiederherstellen', 'hbaes-reisekostenabrechnung' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handler: Reise aus dem Papierkorb wiederherstellen.
	 */
	public function wiederherstellen(): void {
		$id = isset( $_POST['reise_id'] ) ? absint( $_POST['reise_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce folgt.
		check_admin_referer( 'hbaes_rk_wiederherstellen_' . $id );

		$ergebnis = Hbaes_Reisekosten_Reisen::wiederherstellen( $id, get_current_user_id() );
		$this->merken(
			is_wp_error( $ergebnis ) ? 'error' : 'success',
			/* translators: %d: Reise-Nr. */
			is_wp_error( $ergebnis ) ? $ergebnis->get_error_message() : sprintf( __( 'Reise #%d wurde wiederhergestellt. Sie ist wieder ein Entwurf des Antragstellers.', 'hbaes-reisekostenabrechnung' ), $id )
		);
		$this->weiter( add_query_arg( 'page', self::SEITEN_SLUG, admin_url( 'admin.php' ) ) );
	}
}
