<?php
/**
 * Vorlage: ReisenSeite::abschnitt_fahrtkosten()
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
			<?php if ( $bearbeitbar ) : ?>
				<th></th>
			<?php endif; ?>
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
