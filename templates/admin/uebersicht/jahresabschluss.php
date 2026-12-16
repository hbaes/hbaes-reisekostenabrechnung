<?php
/**
 * Vorlage: Uebersicht::jahresabschluss()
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
<table class="widefat striped" style="max-width:820px" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Jahr', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Abgeschlossen', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Noch offen', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"></th>
		</tr>
	</thead>
	<tbody>
	<?php foreach ( $kandidaten as $jahr => $werte ) : ?>
		<?php
		/* translators: 1: Anzahl Reisen, 2: Jahr. */
		$rueckfrage = sprintf( __( '%1$d abgeschlossene Reise(n) des Jahres %2$d archivieren? Sie sind danach schreibgeschützt und erscheinen nur noch im Archiv.', 'hbaes-reisekostenabrechnung' ), $werte['archivierbar'], $jahr );
		if ( $werte['offen'] > 0 ) {
			/* translators: %d: Anzahl offener Reisen. */
			$rueckfrage .= ' ' . sprintf( __( '%d Reise(n) dieses Jahres sind noch offen und werden nicht archiviert.', 'hbaes-reisekostenabrechnung' ), $werte['offen'] );
		}
		if ( $jahr >= $aktuell ) {
			$rueckfrage .= ' ' . __( 'Achtung: Das Jahr ist noch nicht zu Ende.', 'hbaes-reisekostenabrechnung' );
		}
		?>
		<tr>
			<td><strong><?php echo esc_html( (string) $jahr ); ?></strong></td>
			<td class="num"><?php echo esc_html( number_format_i18n( $werte['archivierbar'] ) ); ?></td>
			<td class="num"><?php echo esc_html( $this->geld( $werte['summe'] ) ); ?></td>
			<td class="num"><?php echo $werte['offen'] > 0 ? '<span style="color:#b32d2e">' . esc_html( number_format_i18n( $werte['offen'] ) ) . '</span>' : '0'; ?></td>
			<td class="num">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
					<input type="hidden" name="action" value="hbaes_rk_archivieren">
					<input type="hidden" name="jahr" value="<?php echo esc_attr( (string) $jahr ); ?>">
					<?php wp_nonce_field( 'hbaes_rk_archivieren_' . $jahr ); ?>
					<?php $this->formular_mandant_ziel(); ?>
					<?php /* translators: %d: Jahr. */ ?>
					<button type="submit" class="button <?php echo $jahr < $aktuell ? 'button-primary' : ''; ?>"><?php echo esc_html( sprintf( __( 'Jahr %d archivieren', 'hbaes-reisekostenabrechnung' ), $jahr ) ); ?></button>
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
