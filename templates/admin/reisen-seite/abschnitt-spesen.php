<?php
/**
 * Vorlage: ReisenSeite::abschnitt_spesen()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Reisen\Spesenarten;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2 id="rk-spesen"><?php esc_html_e( 'Spesen', 'hbaes-reisekostenabrechnung' ); ?></h2>
<table class="widefat striped">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Datum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th style="text-align:right"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></th>
			<?php if ( $bearbeitbar ) : ?>
				<th></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $spesen ) ) : ?>
		<tr><td colspan="<?php echo $bearbeitbar ? 5 : 4; ?>"><?php esc_html_e( 'Keine Spesen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $spesen as $spese ) : ?>
		<tr>
			<td><?php echo esc_html( null !== $spese->datum ? mysql2date( 'd.m.Y', $spese->datum ) : '–' ); ?></td>
			<td><?php echo esc_html( Spesenarten::text( $spese ) ); ?></td>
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
