<?php
/**
 * Vorlage: ReisenSeite::abschnitt_belege()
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
<section class="hbaes-rk-karte" aria-labelledby="rk-belege">
<div class="hbaes-rk-karte-kopf">
	<h2 id="rk-belege"><?php esc_html_e( 'Belege', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<span class="hbaes-rk-karte-betrag"><?php echo esc_html( number_format_i18n( count( $belege ) ) ); ?></span>
</div>
<table class="widefat striped hbaes-rk-tabelle" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Datei', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Beschreibung', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th class="num"><?php esc_html_e( 'Größe', 'hbaes-reisekostenabrechnung' ); ?></th>
			<th><?php esc_html_e( 'Hochgeladen', 'hbaes-reisekostenabrechnung' ); ?></th>
			<?php if ( $bearbeitbar ) : ?>
				<th></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $belege ) ) : ?>
		<tr><td class="hbaes-rk-leer" colspan="<?php echo $bearbeitbar ? 5 : 4; ?>"><?php esc_html_e( 'Keine Belege hochgeladen.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $belege as $beleg ) : ?>
		<tr>
			<td data-label="<?php esc_attr_e( 'Datei', 'hbaes-reisekostenabrechnung' ); ?>"><a href="<?php echo esc_url( $this->download_url( (int) $beleg->id ) ); ?>"><?php echo esc_html( $beleg->dateiname_original ); ?></a></td>
			<td data-label="<?php esc_attr_e( 'Beschreibung', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( $beleg->beschreibung ); ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'Größe', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( size_format( (int) $beleg->groesse ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Hochgeladen', 'hbaes-reisekostenabrechnung' ); ?>"><?php echo esc_html( mysql2date( 'd.m.Y H:i', $beleg->hochgeladen_am ) ); ?></td>
			<?php if ( $bearbeitbar ) : ?>
				<td class="num hbaes-rk-zeilenaktionen">
					<?php
					$this->loesch_button(
						'hbaes_rk_beleg_loeschen',
						'hbaes_rk_beleg_loeschen_' . $beleg->id,
						array(
							'reise_id' => $reise->id,
							'beleg_id' => $beleg->id,
						),
						__( 'Löschen', 'hbaes-reisekostenabrechnung' ),
						__( 'Beleg löschen? Verweise in Positionen werden entfernt.', 'hbaes-reisekostenabrechnung' )
					);
					?>
				</td>
			<?php endif; ?>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<?php if ( $bearbeitbar ) : ?>
	<h3><?php esc_html_e( 'Beleg hochladen', 'hbaes-reisekostenabrechnung' ); ?></h3>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_beleg_hochladen">
		<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) $reise->id ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_beleg_hochladen_' . $reise->id ); ?>
		<?php $this->ziel_feld(); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="rk-beleg"><?php esc_html_e( 'Datei', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="file" id="rk-beleg" name="beleg" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
					<p class="description"><?php esc_html_e( 'PDF, JPG oder PNG, höchstens 10 MB.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="rk-beleg-beschreibung"><?php esc_html_e( 'Beschreibung', 'hbaes-reisekostenabrechnung' ); ?></label></th>
				<td><input type="text" id="rk-beleg-beschreibung" name="beschreibung" class="regular-text" maxlength="255" placeholder="<?php esc_attr_e( 'z. B. Hotelrechnung, Bahnticket', 'hbaes-reisekostenabrechnung' ); ?>"></td>
			</tr>
		</table>
		<?php $this->knopf_absenden( __( 'Hochladen', 'hbaes-reisekostenabrechnung' ), false ); ?>
	</form>
<?php endif; ?>
</section>
