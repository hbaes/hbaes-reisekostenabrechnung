<?php
/**
 * Vorlage: Uebersicht::ergebnis()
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
<table class="widefat striped hbaes-rk-tabelle">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Nr.', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $ergebnis['reisen'] ) ) : ?>
		<tr><td class="hbaes-rk-leer" colspan="7"><?php esc_html_e( 'Keine Reisen gefunden.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $ergebnis['reisen'] as $reise ) : ?>
		<?php $link = $this->detail_url( (int) $reise->id, $von, $durchreichen ); ?>
		<tr>
			<td data-label="<?php esc_attr_e( 'Nr.', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( '#' . $reise->id ); ?></td>
			<td data-label="<?php esc_attr_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?>"><strong><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
			<td data-label="<?php esc_attr_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $reise->reiseziel ); ?></td>
			<td data-label="<?php esc_attr_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?>"><span><?php $this->status_marke( $reise ); ?></span></td>
			<td class="num" data-label="<?php esc_attr_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->geld( (float) $reise->summe ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php
if ( $seiten > 1 ) {
	$links = paginate_links(
		array(
			'base'      => $this->liste_url( $slug, array_merge( array_diff_key( $durchreichen, array( 'paged' => 1 ) ), array( 'paged' => '%#%' ) ) ),
			'format'    => '',
			'current'   => max( 1, (int) $filter['paged'] ),
			'total'     => $seiten,
			'prev_text' => '&laquo;',
			'next_text' => '&raquo;',
		)
	);
	echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
}
