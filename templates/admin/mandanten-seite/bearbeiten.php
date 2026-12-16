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

	<h2 id="zuordnung"><?php esc_html_e( 'Herkunft und Rollen-Mapping', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<p>
		<?php esc_html_e( 'Herkunft:', 'hbaes-reisekostenabrechnung' ); ?>
		<strong><?php echo esc_html( '' === $herkunft ? __( 'von Hand angelegt', 'hbaes-reisekostenabrechnung' ) : $herkunft ); ?></strong>
	</p>
	<p class="description"><?php esc_html_e( 'Mitglieder einer Gruppe oder Rolle bekommen automatisch die gewählte Rolle in diesem Mandanten (nach jedem Azure-Sync, täglich und mit „Jetzt abgleichen“). Fällt jemand aus der Gruppe, wird nur die vom Mapping vergebene Rolle entzogen, von Hand vergebene Rollen bleiben.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<?php if ( empty( $auswahl ) ) : ?>
		<p><em><?php esc_html_e( 'Es gibt keine Quelle mit Mitgliedern.', 'hbaes-reisekostenabrechnung' ); ?></em></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hbaes_rk_mandant_zuordnung">
			<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_mandant_zuordnung_' . $id ); ?>
			<table class="widefat striped" style="max-width:900px">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Mitglieder von', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th><?php esc_html_e( 'bekommen die Rolle', 'hbaes-reisekostenabrechnung' ); ?></th>
						<th><?php esc_html_e( 'Entfernen', 'hbaes-reisekostenabrechnung' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_merge( $zuordnung['regeln'], array_fill( 0, 3, null ) ) as $i => $regel ) : ?>
						<?php $wert = null === $regel ? '' : $regel['quelle'] . '|' . $regel['schluessel']; ?>
						<tr>
							<td>
								<select name="regeln[<?php echo esc_attr( (string) $i ); ?>][eintrag]" aria-label="<?php esc_attr_e( 'Mitglieder von', 'hbaes-reisekostenabrechnung' ); ?>">
									<option value=""><?php esc_html_e( '– auswählen –', 'hbaes-reisekostenabrechnung' ); ?></option>
									<?php foreach ( $auswahl as $gruppe => $eintraege ) : ?>
										<optgroup label="<?php echo esc_attr( $gruppe ); ?>">
											<?php foreach ( $eintraege as $schluessel => $name ) : ?>
												<option value="<?php echo esc_attr( $schluessel ); ?>" <?php selected( $wert, $schluessel ); ?>><?php echo esc_html( $name ); ?></option>
											<?php endforeach; ?>
										</optgroup>
									<?php endforeach; ?>
								</select>
								<?php if ( null !== $regel && '' !== $wert && ! array_filter( $auswahl, static fn( array $e ): bool => isset( $e[ $wert ] ) ) ) : ?>
									<br><small class="hbaes-rk-fehler"><?php echo esc_html( sprintf( /* translators: %s: Schlüssel des Eintrags. */ __( 'Eintrag „%s“ gibt es nicht mehr.', 'hbaes-reisekostenabrechnung' ), $regel['schluessel'] ) ); ?></small>
								<?php endif; ?>
							</td>
							<td>
								<select name="regeln[<?php echo esc_attr( (string) $i ); ?>][art]" aria-label="<?php esc_attr_e( 'bekommen die Rolle', 'hbaes-reisekostenabrechnung' ); ?>">
									<?php foreach ( $arten as $art => $art_name ) : ?>
										<option value="<?php echo esc_attr( $art ); ?>" <?php selected( null === $regel ? 'nutzer' : $regel['art'], $art ); ?>><?php echo esc_html( $art_name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<?php if ( null !== $regel ) : ?>
									<input type="checkbox" name="regeln[<?php echo esc_attr( (string) $i ); ?>][entfernen]" value="1" aria-label="<?php esc_attr_e( 'Entfernen', 'hbaes-reisekostenabrechnung' ); ?>">
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Mapping speichern und abgleichen', 'hbaes-reisekostenabrechnung' ); ?></button></p>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hbaes_rk_mandant_abgleichen">
			<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_mandant_abgleichen_' . $id ); ?>
			<p>
				<button type="submit" class="button"><?php esc_html_e( 'Jetzt abgleichen', 'hbaes-reisekostenabrechnung' ); ?></button>
				<?php if ( ! empty( $zuordnung['abgleich']['zeit'] ) ) : ?>
					<span class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: Zeitpunkt, 2: vergebene Rollen, 3: entzogene Rollen. */
								__( 'Letzter Abgleich: %1$s, %2$d vergeben, %3$d entzogen.', 'hbaes-reisekostenabrechnung' ),
								mysql2date( 'd.m.Y H:i', (string) $zuordnung['abgleich']['zeit'] ),
								(int) ( $zuordnung['abgleich']['vergeben'] ?? 0 ),
								(int) ( $zuordnung['abgleich']['entzogen'] ?? 0 )
							)
						);
						?>
					</span>
				<?php endif; ?>
			</p>
		</form>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Benutzer und Rollen', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Rollen gelten nur in diesem Mandanten. WordPress-Administratoren und „Reisekosten: Admin (alle Mandanten)“ haben ihre Rechte in allen Mandanten. „über …“ = die Rolle folgt aus einer Regel des Rollen-Mappings („von Hand, auch über …“: zusätzlich von Hand vergeben, bleibt auch ohne Regel). Entfernst du ein solches Häkchen, vergibt der nächste Abgleich die Rolle wieder, solange die Regel gilt.', 'hbaes-reisekostenabrechnung' ); ?></p>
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
					<?php if ( ! empty( $zuordnung['regeln'] ) ) : ?>
						<th><?php esc_html_e( 'Gruppen im Mapping', 'hbaes-reisekostenabrechnung' ); ?></th>
					<?php endif; ?>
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
								<?php $quellen_art = array_unique( $ueber[ (int) $person->ID ][ $art ] ?? array() ); ?>
								<?php if ( ! empty( $quellen_art ) ) : ?>
									<br><small class="hbaes-rk-mapping" title="<?php esc_attr_e( 'Rolle aus dem Rollen-Mapping', 'hbaes-reisekostenabrechnung' ); ?>">
										<?php
										if ( ! in_array( $art, $hat, true ) ) {
											/* translators: %s: Gruppen bzw. Rollen, kommagetrennt. */
											$text = __( 'folgt aus %s (beim nächsten Abgleich)', 'hbaes-reisekostenabrechnung' );
										} elseif ( in_array( $art, $vom_mapping[ (int) $person->ID ] ?? array(), true ) ) {
											/* translators: %s: Gruppen bzw. Rollen, kommagetrennt. */
											$text = __( 'über %s', 'hbaes-reisekostenabrechnung' );
										} else {
											/* translators: %s: Gruppen bzw. Rollen, kommagetrennt. */
											$text = __( 'von Hand, auch über %s', 'hbaes-reisekostenabrechnung' );
										}
										echo esc_html( sprintf( $text, implode( ', ', $quellen_art ) ) );
										?>
									</small>
								<?php elseif ( in_array( $art, $vom_mapping[ (int) $person->ID ] ?? array(), true ) ) : ?>
									<br><small class="hbaes-rk-mapping"><?php esc_html_e( 'vom Mapping, wird beim nächsten Abgleich entzogen', 'hbaes-reisekostenabrechnung' ); ?></small>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
						<?php if ( ! empty( $zuordnung['regeln'] ) ) : ?>
							<td>
								<?php
								$gruppen = array();
								foreach ( $ueber[ (int) $person->ID ] ?? array() as $namen ) {
									$gruppen = array_merge( $gruppen, $namen );
								}
								echo esc_html( implode( ', ', array_unique( $gruppen ) ) );
								?>
							</td>
						<?php endif; ?>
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
