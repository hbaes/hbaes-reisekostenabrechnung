<?php
/**
 * Vorlage: ReisenSeite::formular()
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
<h1><?php echo esc_html( $reise ? __( 'Reise bearbeiten', 'hbaes-reisekostenabrechnung' ) : __( 'Neue Reise', 'hbaes-reisekostenabrechnung' ) ); ?></h1>
<p><?php esc_html_e( 'Die Verpflegungstage werden aus Beginn und Ende automatisch erzeugt. Fahrten, Übernachtungen und Belege erfasst du nach dem Speichern.', 'hbaes-reisekostenabrechnung' ); ?></p>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="hbaes_rk_reise_speichern">
	<input type="hidden" name="reise_id" value="<?php echo esc_attr( (string) ( $reise->id ?? 0 ) ); ?>">
	<?php wp_nonce_field( 'hbaes_rk_reise_speichern' ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="rk-zweck"><?php esc_html_e( 'Reisezweck', 'hbaes-reisekostenabrechnung' ); ?></label></th>
			<td><input type="text" id="rk-zweck" name="zweck" class="regular-text" maxlength="255" required placeholder="<?php esc_attr_e( 'z. B. Wettkampf, Lehrgang, Tagung', 'hbaes-reisekostenabrechnung' ); ?>" value="<?php echo esc_attr( (string) $werte['zweck'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="rk-reiseziel"><?php esc_html_e( 'Reiseziel', 'hbaes-reisekostenabrechnung' ); ?></label></th>
			<td><input type="text" id="rk-reiseziel" name="reiseziel" class="regular-text" maxlength="255" required value="<?php echo esc_attr( (string) $werte['reiseziel'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="rk-mitreisende"><?php esc_html_e( 'Mitreisende', 'hbaes-reisekostenabrechnung' ); ?></label></th>
			<td><input type="text" id="rk-mitreisende" name="mitreisende" class="regular-text" maxlength="255" value="<?php echo esc_attr( (string) ( $werte['mitreisende'] ?? '' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Optional. Mehrere Namen durch Komma trennen.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="rk-beginn"><?php esc_html_e( 'Beginn', 'hbaes-reisekostenabrechnung' ); ?></label></th>
			<td><input type="datetime-local" id="rk-beginn" name="beginn" required value="<?php echo esc_attr( (string) $werte['beginn'] ); ?>">
				<p class="description"><?php esc_html_e( 'Abfahrt von Wohnung oder erster Tätigkeitsstätte.', 'hbaes-reisekostenabrechnung' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="rk-ende"><?php esc_html_e( 'Ende', 'hbaes-reisekostenabrechnung' ); ?></label></th>
			<td><input type="datetime-local" id="rk-ende" name="ende" required value="<?php echo esc_attr( (string) $werte['ende'] ); ?>">
				<p class="description hbaes-rk-dauer" aria-live="polite"></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="rk-bemerkung"><?php esc_html_e( 'Bemerkung', 'hbaes-reisekostenabrechnung' ); ?></label></th>
			<td><textarea id="rk-bemerkung" name="bemerkung" rows="4" class="large-text"><?php echo esc_textarea( (string) $werte['bemerkung'] ); ?></textarea></td>
		</tr>
	</table>
	<?php submit_button( $reise ? __( 'Änderungen speichern', 'hbaes-reisekostenabrechnung' ) : __( 'Reise anlegen', 'hbaes-reisekostenabrechnung' ) ); ?>
</form>
<?php
$this->zurueck_link( $reise ? $this->url( array( 'aktion' => 'ansehen', 'reise' => $reise->id ) ) : $this->url() );
