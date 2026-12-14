<?php
/**
 * Vorlage: ReisenSeite::abschnitt_verpflegung()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2 id="rk-verpflegung"><?php esc_html_e( 'Verpflegungsmehraufwand', 'hbaes-reisekostenabrechnung' ); ?></h2>
<p class="description"><?php esc_html_e( 'Die Tage ergeben sich aus dem Reisezeitraum. Bitte markieren, welche Mahlzeiten gestellt wurden (z. B. Frühstück im Hotelpreis, Essen beim Kunden).', 'hbaes-reisekostenabrechnung' ); ?></p>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="hbaes_rk_mahlzeiten_speichern">
	<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise->id ); ?>">
	<?php wp_nonce_field( 'hbaes_rk_mahlzeiten_' . $reise->id ); ?>
	<?php $this->ziel_feld(); ?>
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
		<?php $this->knopf_absenden( __( 'Mahlzeiten speichern', 'hbaes-reisekostenabrechnung' ), false ); ?>
	<?php endif; ?>
</form>
