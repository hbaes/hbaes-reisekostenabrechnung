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

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Reisen\Status;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! empty( $reisen ) ) {
	$this->tabellen_filter( 'hbaes-rk-pruefliste', $spalten['status'] ? array( 'status' => $this->status_auswahl() ) : array() );
}
?>
<table class="widefat striped hbaes-rk-tabelle" id="hbaes-rk-pruefliste" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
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
			<th scope="col" class="num"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $reisen ) ) : ?>
		<tr><td class="hbaes-rk-leer" colspan="<?php echo esc_attr( (string) $anzahl_spalten ); ?>"><?php echo esc_html( (string) $spalten['leer'] ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $reisen as $reise ) : ?>
		<?php
		$summe   = $this->reisen->summen( (int) $reise->id )['gesamt'];
		$gesamt += $summe;
		$feld    = (string) $spalten['datum_feld'];
		?>
		<tr data-status="<?php echo esc_attr( (string) $reise->status ); ?>" data-betrag="<?php echo esc_attr( number_format( $summe, 2, '.', '' ) ); ?>">
			<td data-label="<?php esc_attr_e( 'Antragsteller', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->benutzername( (int) $reise->benutzer_id ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?>"><strong><a href="<?php echo esc_url( $this->seiten_url( array( 'aktion' => 'ansehen', 'reise' => $reise->id, 'von' => $von ) ) ); ?>"><?php echo esc_html( $reise->zweck ); ?></a></strong></td>
			<td data-label="<?php esc_attr_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $reise->reiseziel ); ?></td>
			<td data-label="<?php esc_attr_e( 'Zeitraum', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->zeitraum( $reise ) ); ?></td>
			<td data-label="<?php echo esc_attr( (string) $spalten['datum_titel'] ); ?>"><?php echo esc_html( empty( $reise->$feld ) ? '–' : mysql2date( 'd.m.Y H:i', $reise->$feld ) ); ?></td>
			<?php if ( $spalten['status'] ) : ?>
				<td data-label="<?php esc_attr_e( 'Status', 'hbaes-reisekostenabrechnung' ); ?>"><span><?php $this->status_marke( $reise ); ?></span></td>
			<?php endif; ?>
			<?php if ( $spalten['erstattung'] ) : ?>
				<td data-label="<?php esc_attr_e( 'Erstattet auf', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( '' !== Status::erstattung_text( $reise ) ? Status::erstattung_text( $reise ) : '–' ); ?></td>
			<?php endif; ?>
			<td class="num" data-label="<?php esc_attr_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $this->geld( $summe ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
	<?php if ( count( $reisen ) > 1 ) : ?>
		<tfoot>
			<tr>
				<th colspan="<?php echo esc_attr( (string) ( $anzahl_spalten - 1 ) ); ?>"><?php esc_html_e( 'Gesamt', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th class="num" data-summe><?php echo esc_html( $this->geld( $gesamt ) ); ?></th>
			</tr>
		</tfoot>
	<?php endif; ?>
</table>
