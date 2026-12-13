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

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<table class="widefat striped">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Nr.', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $ergebnis['reisen'] ) ) : ?>
		<tr><td colspan="7"><?php esc_html_e( 'Keine Reisen gefunden.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $ergebnis['reisen'] as $reise ) : ?>
		<?php $link = add_query_arg( array_merge( array( 'page' => ReisenSeite::SLUG, 'aktion' => 'ansehen', 'reise' => (int) $reise->id, 'von' => $von ), $durchreichen ), admin_url( 'admin.php' ) ); ?>
		<tr>
			<td><?php echo esc_html( '#' . $reise->id ); ?></td>
			<td><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td>
			<td><strong><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
			<td><?php echo esc_html( $reise->reiseziel ); ?></td>
			<td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
			<td><?php echo esc_html( $bezeichnungen[ $reise->status ] ?? $reise->status ); ?></td>
			<td style="text-align:right"><?php echo esc_html( $this->geld( (float) $reise->summe ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php
if ( $seiten > 1 ) {
	$links = paginate_links(
		array(
			'base'      => add_query_arg( array_merge( array( 'page' => $slug ), array_diff_key( $durchreichen, array( 'paged' => 1 ) ), array( 'paged' => '%#%' ) ), admin_url( 'admin.php' ) ),
			'format'    => '',
			'current'   => max( 1, (int) $filter['paged'] ),
			'total'     => $seiten,
			'prev_text' => '&laquo;',
			'next_text' => '&raquo;',
		)
	);
	echo '<div class="tablenav"><div class="tablenav-pages" style="margin:1em 0">' . wp_kses_post( (string) $links ) . '</div></div>';
}
