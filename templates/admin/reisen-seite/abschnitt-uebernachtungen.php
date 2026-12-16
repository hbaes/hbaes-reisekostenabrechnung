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

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="hbaes-rk-karte" aria-labelledby="rk-uebernachtungen">
<div class="hbaes-rk-karte-kopf">
	<h2 id="rk-uebernachtungen"><?php esc_html_e( 'Übernachtungen', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<span class="hbaes-rk-karte-betrag"><?php echo esc_html( $this->geld( $summe ) ); ?></span>
</div>
<table class="widefat striped hbaes-rk-tabelle" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Anreise', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th class="num"><?php esc_html_e( 'Nächte', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Unterkunft', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Frühstück inkl.', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th class="num"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></th>
			<?php if ( $bearbeitbar ) : ?>
				<th></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $naechte ) ) : ?>
		<tr><td class="hbaes-rk-leer" colspan="<?php echo $bearbeitbar ? 7 : 6; ?>"><?php esc_html_e( 'Keine Übernachtungen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $naechte as $nacht ) : ?>
		<tr>
			<td data-label="<?php esc_attr_e( 'Anreise', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( mysql2date( 'd.m.Y', $nacht->datum ) ); ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'Nächte', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( (string) $nacht->naechte ); ?></td>
			<td data-label="<?php esc_attr_e( 'Unterkunft', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $nacht->unterkunft ); ?></td>
			<td data-label="<?php esc_attr_e( 'Frühstück inkl.', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo $nacht->fruehstueck_inklusive ? esc_html__( 'ja', 'hbaes-reisekostenabrechnung' ) : esc_html__( 'nein', 'hbaes-reisekostenabrechnung' ); ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->geld( (float) $nacht->betrag ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?>"><?php $this->beleg_verweis( $nacht->beleg_id, $belege ); ?></td>
			<?php if ( $bearbeitbar ) : ?>
				<td class="num hbaes-rk-zeilenaktionen"><?php $this->positions_aktionen( 'uebernachtungen', $reise, $nacht ); ?></td>
			<?php endif; ?>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php
if ( $bearbeitbar ) {
	$this->positions_formular( 'uebernachtungen', $reise, null, $belege );
}
?>
</section>
