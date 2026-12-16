<?php
/**
 * Vorlage: ReisenSeite::liste()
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
<h1 class="wp-heading-inline"><?php echo esc_html( $titel ); ?></h1>
<a href="<?php echo esc_url( $this->neu_url() ); ?>" class="page-title-action"><?php esc_html_e( 'Neue Reise', 'hbaes-reisekostenabrechnung' ); ?></a>
<hr class="wp-header-end">

<?php
if ( ! empty( $reisen ) ) {
	$this->tabellen_filter( 'hbaes-rk-meine-reisen', array( 'status' => $this->status_auswahl() ) );
}
?>
<table class="widefat striped hbaes-rk-tabelle" id="hbaes-rk-meine-reisen" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $reisen ) ) : ?>
		<tr><td class="hbaes-rk-leer" colspan="5"><?php esc_html_e( 'Noch keine Reisen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $reisen as $reise ) : ?>
		<tr data-status="<?php echo esc_attr( (string) $reise->status ); ?>">
			<td data-label="<?php esc_attr_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?>"><strong><a href="<?php echo esc_url( $this->seiten_url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
			<td data-label="<?php esc_attr_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $reise->reiseziel ); ?></td>
			<td data-label="<?php esc_attr_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?>"><span><?php $this->status_marke( $reise ); ?></span></td>
			<td class="num" data-label="<?php esc_attr_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->geld( $this->reisen->summen( (int) $reise->id )['gesamt'] ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
