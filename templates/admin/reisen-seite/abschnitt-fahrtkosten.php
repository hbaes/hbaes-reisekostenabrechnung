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

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="hbaes-rk-karte" aria-labelledby="rk-fahrtkosten">
<div class="hbaes-rk-karte-kopf">
	<h2 id="rk-fahrtkosten"><?php esc_html_e( 'Fahrtkosten', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<span class="hbaes-rk-karte-betrag"><?php echo esc_html( $this->geld( $summe ) ); ?></span>
</div>
<table class="widefat striped hbaes-rk-tabelle" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Datum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Verkehrsmittel', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Strecke', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th class="num"><?php esc_html_e( 'km', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th class="num"><?php esc_html_e( 'Satz', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th class="num"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></th>
			<?php if ( $bearbeitbar ) : ?>
				<th></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $fahrten ) ) : ?>
		<tr><td class="hbaes-rk-leer" colspan="<?php echo $bearbeitbar ? 8 : 7; ?>"><?php esc_html_e( 'Keine Fahrten erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $fahrten as $fahrt ) : ?>
		<tr>
			<td data-label="<?php esc_attr_e( 'Datum', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( mysql2date( 'd.m.Y', $fahrt->datum ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Verkehrsmittel', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $verkehrsmittel[ $fahrt->verkehrsmittel ] ?? $fahrt->verkehrsmittel ); ?></td>
			<td data-label="<?php esc_attr_e( 'Strecke', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $fahrt->strecke ); ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'km', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo null !== $fahrt->kilometer ? esc_html( number_format_i18n( (float) $fahrt->kilometer, 1 ) ) : '–'; ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'Satz', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo null !== $fahrt->km_satz ? esc_html( number_format_i18n( (float) $fahrt->km_satz, 2 ) . ' €/km' ) : '–'; ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->geld( (float) $fahrt->betrag ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?>"><?php $this->beleg_verweis( $fahrt->beleg_id, $belege ); ?></td>
			<?php if ( $bearbeitbar ) : ?>
				<td class="num hbaes-rk-zeilenaktionen"><?php $this->positions_aktionen( 'fahrtkosten', $reise, $fahrt ); ?></td>
			<?php endif; ?>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php
if ( $bearbeitbar ) {
	$this->positions_formular( 'fahrtkosten', $reise, null, $belege );
}
?>
</section>
