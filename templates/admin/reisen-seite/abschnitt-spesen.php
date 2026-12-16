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

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Reisen\Spesenarten;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="hbaes-rk-karte" aria-labelledby="rk-spesen">
<div class="hbaes-rk-karte-kopf">
	<h2 id="rk-spesen"><?php esc_html_e( 'Spesen', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<span class="hbaes-rk-karte-betrag"><?php echo esc_html( $this->geld( $summe ) ); ?></span>
</div>
<table class="widefat striped hbaes-rk-tabelle" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Datum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th class="num"><?php esc_html_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?></th>
			<?php if ( $bearbeitbar ) : ?>
				<th></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $spesen ) ) : ?>
		<tr><td class="hbaes-rk-leer" colspan="<?php echo $bearbeitbar ? 5 : 4; ?>"><?php esc_html_e( 'Keine Spesen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $spesen as $spese ) : ?>
		<tr>
			<td data-label="<?php esc_attr_e( 'Datum', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( null !== $spese->datum ? mysql2date( 'd.m.Y', $spese->datum ) : '–' ); ?></td>
			<td data-label="<?php esc_attr_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( Spesenarten::text( $spese ) ); ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'Betrag', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->geld( (float) $spese->betrag ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Beleg', 'hbaes-reisekostenabrechnung' ); ?>"><?php $this->beleg_verweis( $spese->beleg_id, $belege ); ?></td>
			<?php if ( $bearbeitbar ) : ?>
				<td class="num hbaes-rk-zeilenaktionen"><?php $this->positions_aktionen( 'spesen', $reise, $spese ); ?></td>
			<?php endif; ?>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php
if ( $bearbeitbar ) {
	$this->positions_formular( 'spesen', $reise, null, $belege );
}
?>
</section>
