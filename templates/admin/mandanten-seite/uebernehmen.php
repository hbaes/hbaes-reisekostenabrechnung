<?php
/**
 * Vorlage: MandantenSeite::uebernehmen_ausgeben() – Einträge einer Quelle als Mandanten übernehmen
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
<div class="wrap">
	<h1><?php esc_html_e( 'Mandanten übernehmen', 'hbaes-reisekostenabrechnung' ); ?></h1>
	<?php $this->zurueck_link( $this->url() ); ?>
	<?php $this->meldungen_ausgeben(); ?>

	<?php if ( null === $quelle ) : ?>
		<p><?php esc_html_e( 'Diese Quelle gibt es nicht.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<?php elseif ( empty( $zeilen ) ) : ?>
		<p>
			<?php
			/* translators: %s: Name der Quelle. */
			echo esc_html( sprintf( __( '„%s“ hat keine Einträge.', 'hbaes-reisekostenabrechnung' ), $quelle->name() ) );
			?>
		</p>
	<?php else : ?>
		<p>
			<?php
			/* translators: 1: Name der Quelle, 2: Anzahl Einträge. */
			echo esc_html( sprintf( __( 'Quelle „%1$s“ mit %2$d Einträgen.', 'hbaes-reisekostenabrechnung' ), $quelle->name(), count( $zeilen ) ) );
			?>
		</p>
		<p class="description">
			<?php esc_html_e( 'Je Eintrag: neuer Mandant (Name änderbar), einem bestehenden Mandanten zuordnen oder ignorieren. Bereits übernommene Einträge und gleichnamige Mandanten sind vorausgewählt.', 'hbaes-reisekostenabrechnung' ); ?>
			<?php if ( $quelle->hat_mitglieder() ) : ?>
				<?php esc_html_e( 'Mit „Mitglieder als Nutzer“ bekommt der Mandant die Regel, dass alle Mitglieder des Eintrags die Rolle Nutzer erhalten. Weitere Regeln (z. B. Genehmiger) legst du danach beim Mandanten fest.', 'hbaes-reisekostenabrechnung' ); ?>
			<?php endif; ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hbaes_rk_mandanten_uebernehmen">
			<input type="hidden" name="quelle" value="<?php echo esc_attr( $kennung ); ?>">
			<input type="hidden" name="liste" value="<?php echo esc_attr( $text ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_mandanten_uebernehmen' ); ?>
			<table class="widefat striped" style="max-width:1100px" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Eintrag', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th><?php esc_html_e( 'Aktion', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th><?php esc_html_e( 'Name des neuen Mandanten', 'hbaes-reisekostenabrechnung' ); ?></th>
						<?php if ( $quelle->hat_mitglieder() ) : ?>
							<th><?php esc_html_e( 'Mitglieder als Nutzer', 'hbaes-reisekostenabrechnung' ); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $zeilen as $i => $zeile ) : ?>
						<tr>
							<td>
								<input type="hidden" name="eintrag[<?php echo esc_attr( (string) $i ); ?>][schluessel]" value="<?php echo esc_attr( $zeile['schluessel'] ); ?>">
								<?php echo esc_html( $zeile['name'] ); ?>
								<?php if ( $zeile['verknuepft'] > 0 ) : ?>
									<br><small><?php esc_html_e( 'bereits übernommen', 'hbaes-reisekostenabrechnung' ); ?></small>
								<?php endif; ?>
							</td>
							<td>
								<select name="eintrag[<?php echo esc_attr( (string) $i ); ?>][aktion]" aria-label="<?php echo esc_attr( $zeile['name'] . ': ' . __( 'Aktion', 'hbaes-reisekostenabrechnung' ) ); ?>">
									<option value="ignorieren" <?php selected( $zeile['vorschlag'], 'ignorieren' ); ?>><?php esc_html_e( 'ignorieren', 'hbaes-reisekostenabrechnung' ); ?></option>
									<option value="neu" <?php selected( $zeile['vorschlag'], 'neu' ); ?>><?php esc_html_e( 'neuer Mandant', 'hbaes-reisekostenabrechnung' ); ?></option>
									<optgroup label="<?php esc_attr_e( 'Bestehender Mandant', 'hbaes-reisekostenabrechnung' ); ?>">
										<?php foreach ( $mandanten as $mid => $eintrag ) : ?>
											<option value="<?php echo esc_attr( (string) $mid ); ?>" <?php selected( $zeile['vorschlag'], (string) $mid ); ?>><?php echo esc_html( $eintrag->name ); ?></option>
										<?php endforeach; ?>
									</optgroup>
								</select>
							</td>
							<td>
								<input type="text" name="eintrag[<?php echo esc_attr( (string) $i ); ?>][name]" value="<?php echo esc_attr( $zeile['name'] ); ?>" maxlength="100" style="width:100%;max-width:18em" aria-label="<?php echo esc_attr( $zeile['name'] . ': ' . __( 'Name des neuen Mandanten', 'hbaes-reisekostenabrechnung' ) ); ?>">
							</td>
							<?php if ( $quelle->hat_mitglieder() ) : ?>
								<td>
									<input type="checkbox" name="eintrag[<?php echo esc_attr( (string) $i ); ?>][nutzer]" value="1" <?php checked( $zeile['nutzer'] ); ?> aria-label="<?php echo esc_attr( $zeile['name'] . ': ' . __( 'Mitglieder als Nutzer', 'hbaes-reisekostenabrechnung' ) ); ?>">
								</td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Übernehmen', 'hbaes-reisekostenabrechnung' ); ?></button></p>
		</form>
	<?php endif; ?>
</div>
