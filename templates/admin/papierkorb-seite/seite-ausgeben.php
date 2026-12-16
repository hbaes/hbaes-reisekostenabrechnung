<?php
/**
 * Vorlage: PapierkorbSeite::seite_ausgeben()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Reisen\Papierkorb;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php echo esc_html( $titel ); ?></h1>
	<?php $this->meldungen_ausgeben(); ?>
	<p>
		<?php
		printf(
			/* translators: %d: Anzahl Tage. */
			esc_html__( 'Gelöschte Reisen bleiben %d Tage im Papierkorb und werden danach samt Positionen und Belegdateien endgültig gelöscht.', 'hbaes-reisekostenabrechnung' ),
			(int) Papierkorb::PAPIERKORB_TAGE
		);
		?>
	</p>

	<?php if ( empty( $reisen ) ) : ?>
		<p><em><?php esc_html_e( 'Der Papierkorb ist leer.', 'hbaes-reisekostenabrechnung' ); ?></em></p>
	<?php else : ?>
		<?php $this->tabellen_filter( 'hbaes-rk-papierkorb' ); ?>
		<table class="widefat striped" id="hbaes-rk-papierkorb" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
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
						<td><?php echo esc_html( mysql2date( 'd.m.Y', gmdate( 'Y-m-d H:i:s', strtotime( $reise->geloescht_am ) + Papierkorb::PAPIERKORB_TAGE * DAY_IN_SECONDS ) ) ); ?></td>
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
