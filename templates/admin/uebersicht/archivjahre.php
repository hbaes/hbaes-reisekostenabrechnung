<?php
/**
 * Vorlage: Uebersicht::archivjahre()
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
			<th scope="col" class="num"><?php esc_html_e( 'Reisen', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Summe', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Zuletzt archiviert', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"></th>
		</tr>
	</thead>
	<tbody>
	<?php foreach ( $jahre as $jahr => $werte ) : ?>
		<tr>
			<td><strong><a href="<?php echo esc_url( $this->liste_url( self::SLUG_ARCHIV, array( 'jahr' => $jahr ) ) ); ?>"><?php echo esc_html( (string) $jahr ); ?></a></strong></td>
			<td class="num"><?php echo esc_html( number_format_i18n( $werte['anzahl'] ) ); ?></td>
			<td class="num"><?php echo esc_html( $this->geld( $werte['summe'] ) ); ?></td>
			<td><?php echo esc_html( sprintf( '%s, %s', mysql2date( 'd.m.Y H:i', $werte['zuletzt_am'] ), $this->benutzername( $werte['zuletzt_von'] ) ) ); ?></td>
			<td class="num">
				<?php if ( $oeffnen ) : ?>
					<?php
					/* translators: 1: Jahr, 2: Anzahl Reisen. */
					$rueckfrage = sprintf( __( 'Archivjahr %1$d wieder öffnen? %2$d Reise(n) erscheinen dann wieder in der Übersicht und den Arbeitslisten.', 'hbaes-reisekostenabrechnung' ), $jahr, $werte['anzahl'] );
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm(<?php echo esc_attr( (string) wp_json_encode( $rueckfrage ) ); ?>);">
						<input type="hidden" name="action" value="hbaes_rk_archiv_oeffnen">
						<input type="hidden" name="jahr" value="<?php echo esc_attr( (string) $jahr ); ?>">
						<?php wp_nonce_field( 'hbaes_rk_archiv_oeffnen_' . $jahr ); ?>
						<?php $this->formular_mandant_ziel(); ?>
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Wieder öffnen', 'hbaes-reisekostenabrechnung' ); ?></button>
					</form>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
