<?php
/**
 * Vorlage: MandantenSeite::seite_ausgeben() – einen Mandanten bearbeiten
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Mandanten\MandantRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1>
		<?php
		/* translators: %s: Name des Mandanten. */
		echo esc_html( sprintf( __( 'Mandant „%s“', 'hbaes-reisekostenabrechnung' ), $mandant->name ) );
		?>
	</h1>
	<?php $this->zurueck_link( $this->url() ); ?>
	<?php $this->meldungen_ausgeben(); ?>

	<h2><?php esc_html_e( 'Name', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_mandant_speichern">
		<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_mandant_speichern_' . $id ); ?>
		<input type="text" name="name" value="<?php echo esc_attr( $mandant->name ); ?>" class="regular-text" maxlength="100" required aria-label="<?php esc_attr_e( 'Name', 'hbaes-reisekostenabrechnung' ); ?>">
		<button type="submit" class="button"><?php esc_html_e( 'Umbenennen', 'hbaes-reisekostenabrechnung' ); ?></button>
		<p class="description"><?php esc_html_e( 'Der Name erscheint in den Rollen, Rechten, Überschriften, E-Mails und im PDF. Die Kennungen der Rechte (z. B. hbaes_rk_m2_erfassen) bleiben gleich.', 'hbaes-reisekostenabrechnung' ); ?></p>
	</form>

	<h2><?php esc_html_e( 'Benutzer und Rollen', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Rollen gelten nur in diesem Mandanten. WordPress-Administratoren und „Reisekosten: Admin (alle Mandanten)“ haben ihre Rechte in allen Mandanten.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_mandant_rollen">
		<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_mandant_rollen_' . $id ); ?>
		<table class="widefat striped" style="max-width:1100px">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Benutzer', 'hbaes-reisekostenabrechnung' ); ?></th>
					<?php foreach ( $arten as $art_name ) : ?>
						<th><?php echo esc_html( $art_name ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $benutzer as $person ) : ?>
					<?php $hat = $mitglieder[ (int) $person->ID ] ?? array(); ?>
					<tr>
						<td>
							<input type="hidden" name="benutzer[]" value="<?php echo esc_attr( (string) $person->ID ); ?>">
							<?php echo esc_html( $person->display_name ); ?> <small>(<?php echo esc_html( $person->user_login ); ?>)</small>
						</td>
						<?php foreach ( array_keys( $arten ) as $art ) : ?>
							<td>
								<input type="checkbox" name="rollen[<?php echo esc_attr( (string) $person->ID ); ?>][<?php echo esc_attr( $art ); ?>]" value="1" <?php checked( in_array( $art, $hat, true ) ); ?> aria-label="<?php echo esc_attr( $person->display_name . ': ' . $arten[ $art ] ); ?>">
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Rollen speichern', 'hbaes-reisekostenabrechnung' ); ?></button></p>
	</form>

	<h2><?php esc_html_e( 'Backups', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Ein Backup enthält Reisen, Positionen, Belege, Protokoll, Einstellungen und Rollen dieses Mandanten. Wiederherstellen geht nur, solange der Mandant keine Reisen hat.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_mandant_backup">
		<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_mandant_backup_' . $id ); ?>
		<p><button type="submit" class="button"><?php esc_html_e( 'Backup erstellen', 'hbaes-reisekostenabrechnung' ); ?></button></p>
	</form>
	<?php if ( empty( $backups ) ) : ?>
		<p><em><?php esc_html_e( 'Noch keine Backups.', 'hbaes-reisekostenabrechnung' ); ?></em></p>
	<?php else : ?>
		<table class="widefat striped" style="max-width:700px">
			<tbody>
				<?php foreach ( $backups as $pfad => $info ) : ?>
					<tr>
						<td><?php echo esc_html( basename( untrailingslashit( $pfad ) ) ); ?></td>
						<td><?php echo esc_html( wp_date( 'd.m.Y H:i', $info['zeit'] ) ); ?></td>
						<td>
							<?php
							if ( $info['wiederhergestellt'] ) {
								esc_html_e( 'wiederhergestellt', 'hbaes-reisekostenabrechnung' );
							} else {
								$this->restore_knopf( $id, $pfad, $leer );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( MandantRepository::STANDARD !== $id ) : ?>
		<h2><?php esc_html_e( 'Mandant löschen', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<?php if ( $leer ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hbaes_rk_mandant_loeschen">
				<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
				<?php wp_nonce_field( 'hbaes_rk_mandant_loeschen_' . $id ); ?>
				<p class="description"><?php esc_html_e( 'Entfernt den Mandanten, seine Rollen und Einstellungen. Backups bleiben erhalten.', 'hbaes-reisekostenabrechnung' ); ?></p>
				<p><button type="submit" class="button button-link-delete" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Mandant wirklich löschen?', 'hbaes-reisekostenabrechnung' ) ) ); ?>)"><?php esc_html_e( 'Mandant löschen', 'hbaes-reisekostenabrechnung' ); ?></button></p>
			</form>
		<?php else : ?>
			<p><?php esc_html_e( 'Ein Mandant mit Reisen (auch im Papierkorb) kann nicht gelöscht werden.', 'hbaes-reisekostenabrechnung' ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</div>
