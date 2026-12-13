<?php
/**
 * Vorlage: ReisenSeite::abschnitt_uebernachtungen()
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
			<?php if ( $bearbeitbar ) : ?>
				<th></th>
			<?php endif; ?>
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
