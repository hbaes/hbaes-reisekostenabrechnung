<?php
/**
 * Vorlage: Einstellungen::spesenarten_ausgeben()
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
<input type="hidden" name="<?php echo esc_attr( $option ); ?>[gesendet]" value="1">
<table class="widefat striped hbaes-rk-spesenarten">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Einzelpreis (€)', 'hbaes-reisekostenabrechnung' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<tr>
			<td><?php esc_html_e( 'Sonstige', 'hbaes-reisekostenabrechnung' ); ?></td>
			<td><?php esc_html_e( 'ohne Einzelpreis: Bezeichnung und Betrag werden frei eingegeben (Faktor 1)', 'hbaes-reisekostenabrechnung' ); ?></td>
		</tr>
		<?php foreach ( $arten as $i => $art ) : ?>
			<tr>
				<td><input type="text" name="<?php echo esc_attr( $option . '[zeilen][' . $i . '][name]' ); ?>" value="<?php echo esc_attr( $art['name'] ); ?>" maxlength="<?php echo esc_attr( (string) Spesenarten::NAME_LAENGE ); ?>" class="regular-text" aria-label="<?php esc_attr_e( 'Spesenart', 'hbaes-reisekostenabrechnung' ); ?>"<?php echo '' === $art['name'] ? ' placeholder="' . esc_attr__( 'neue Spesenart, z. B. Druckkosten', 'hbaes-reisekostenabrechnung' ) . '"' : ''; ?>></td>
				<td><input type="number" name="<?php echo esc_attr( $option . '[zeilen][' . $i . '][preis]' ); ?>" value="<?php echo esc_attr( null === $art['preis'] ? '' : number_format( (float) $art['preis'], 2, '.', '' ) ); ?>" min="0.01" step="0.01" class="small-text" aria-label="<?php esc_attr_e( 'Einzelpreis (€)', 'hbaes-reisekostenabrechnung' ); ?>"></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<p class="description">
	<?php esc_html_e( 'Bei den Spesen wählbar. Der Betrag ist Menge × Einzelpreis (z. B. 120 Seiten × 0,10 €). Zum Entfernen den Namen leeren. Für weitere Einträge speichern, danach erscheinen neue leere Zeilen. Preisänderungen wirken nicht auf bereits gespeicherte Spesen.', 'hbaes-reisekostenabrechnung' ); ?>
</p>
