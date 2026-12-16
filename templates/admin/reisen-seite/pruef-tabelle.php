<?php
/**
 * Vorlage: ReisenSeite::pruef_tabelle()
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
<table class="widefat striped">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php echo esc_html( (string) $spalten['datum_titel'] ); ?></th>
			<?php if ( $spalten['status'] ) : ?>
				<th scope="col"><?php esc_html_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?></th>
			<?php endif; ?>
			<?php if ( $spalten['erstattung'] ) : ?>
				<th scope="col"><?php esc_html_e( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ); ?></th>
			<?php endif; ?>
			<th scope="col" style="text-align:right"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $reisen ) ) : ?>
		<tr><td colspan="<?php echo esc_attr( (string) $anzahl_spalten ); ?>"><?php echo esc_html( (string) $spalten['leer'] ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $reisen as $reise ) : ?>
		<?php
		$summe   = $this->reisen->summen( (int) $reise->id )['gesamt'];
		$gesamt += $summe;
		$feld    = (string) $spalten['datum_feld'];
		?>
		<tr>
			<td><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td>
			<td><strong><a href="<?php echo esc_url( $this->seiten_url( array( 'aktion' => 'ansehen', 'reise' => $reise->id, 'von' => $von ) ) ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
			<td><?php echo esc_html( $reise->reiseziel ); ?></td>
			<td><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
			<td><?php echo esc_html( empty( $reise->$feld ) ? '–' : mysql2date( 'd.m.Y H:i', $reise->$feld ) ); ?></td>
			<?php if ( $spalten['status'] ) : ?>
				<td><?php echo esc_html( $bezeichnungen[ $reise->status ] ?? $reise->status ); ?></td>
			<?php endif; ?>
			<?php if ( $spalten['erstattung'] ) : ?>
				<td><?php echo esc_html( '' !== Status::erstattung_text( $reise ) ? Status::erstattung_text( $reise ) : '–' ); ?></td>
			<?php endif; ?>
			<td style="text-align:right"><?php echo esc_html( $this->geld( $summe ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
	<?php if ( count( $reisen ) > 1 ) : ?>
		<tfoot>
			<tr>
				<th colspan="<?php echo esc_attr( (string) ( $anzahl_spalten - 1 ) ); ?>"><?php esc_html_e( 'Gesamt', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th style="text-align:right"><?php echo esc_html( $this->geld( $gesamt ) ); ?></th>
			</tr>
		</tfoot>
	<?php endif; ?>
</table>
