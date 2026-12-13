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

use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h1 class="wp-heading-inline"><?php esc_html_e( 'Meine Reisen', 'hbaes-reisekostenabrechnung' ); ?></h1>
<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG_NEU ) ); ?>" class="page-title-action"><?php esc_html_e( 'Neue Reise', 'hbaes-reisekostenabrechnung' ); ?></a>
<hr class="wp-header-end">

<table class="widefat striped">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $reisen ) ) : ?>
		<tr><td colspan="5"><?php esc_html_e( 'Noch keine Reisen erfasst.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $reisen as $reise ) : ?>
		<tr>
			<td><strong><a href="<?php echo esc_url( $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
			<td><?php echo esc_html( $reise->reiseziel ); ?></td>
			<td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
			<td><?php echo esc_html( ( $status[ $reise->status ] ?? $reise->status ) . ( Status::ist_archiviert( $reise ) ? ' · ' . __( 'archiviert', 'hbaes-reisekostenabrechnung' ) : '' ) ); ?></td>
			<td style="text-align:right"><?php echo esc_html( $this->geld( $this->reisen->summen( (int) $reise->id )['gesamt'] ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
