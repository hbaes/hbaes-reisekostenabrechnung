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

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Mandanten\MandantRepository;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap hbaes-rk-reiterseite" data-speicher="mandant">
	<h1>
		<?php
		/* translators: %s: Name des Mandanten. */
		echo esc_html( sprintf( __( 'Mandant „%s“', 'hbaes-reisekostenabrechnung' ), $mandant->name ) );
		?>
	</h1>
	<hr class="wp-header-end">
	<?php $this->zurueck_link( $this->url() ); ?>
	<?php $this->meldungen_ausgeben(); ?>

	<nav class="nav-tab-wrapper hbaes-rk-reiter" aria-label="<?php esc_attr_e( 'Bereiche des Mandanten', 'hbaes-reisekostenabrechnung' ); ?>" hidden>
		<a href="#rk-thema-allgemein" class="nav-tab" data-thema="allgemein"><?php esc_html_e( 'Allgemein', 'hbaes-reisekostenabrechnung' ); ?></a>
		<a href="#rk-thema-rollen" class="nav-tab" data-thema="rollen"><?php esc_html_e( 'Benutzer & Rollen', 'hbaes-reisekostenabrechnung' ); ?></a>
		<a href="#rk-thema-zuordnung" class="nav-tab" data-thema="zuordnung"><?php esc_html_e( 'Rollen-Mapping', 'hbaes-reisekostenabrechnung' ); ?></a>
		<a href="#rk-thema-backups" class="nav-tab" data-thema="backups"><?php esc_html_e( 'Backups', 'hbaes-reisekostenabrechnung' ); ?></a>
	</nav>

	<div class="hbaes-rk-thema" id="rk-thema-allgemein" data-thema="allgemein">
	<section class="hbaes-rk-karte">
		<div class="hbaes-rk-karte-kopf"><h2><?php esc_html_e( 'Name', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_mandant_speichern">
		<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_mandant_speichern_' . $id ); ?>
		<div class="hbaes-rk-zeile">
			<input type="text" name="name" value="<?php echo esc_attr( $mandant->name ); ?>" class="regular-text" maxlength="100" required aria-label="<?php esc_attr_e( 'Name', 'hbaes-reisekostenabrechnung' ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Umbenennen', 'hbaes-reisekostenabrechnung' ); ?></button>
		</div>
		<p class="description"><?php esc_html_e( 'Der Name erscheint in den Rollen, Rechten, Überschriften, E-Mails und im PDF. Die Kennungen der Rechte (z. B. hbaes_rk_m2_erfassen) bleiben gleich.', 'hbaes-reisekostenabrechnung' ); ?></p>
	</form>
	<p>
		<?php esc_html_e( 'Herkunft:', 'hbaes-reisekostenabrechnung' ); ?>
		<strong><?php echo esc_html( '' === $herkunft ? __( 'von Hand angelegt', 'hbaes-reisekostenabrechnung' ) : $herkunft ); ?></strong>
	</p>
	</section>
	<?php if ( MandantRepository::STANDARD !== $id ) : ?>
		<section class="hbaes-rk-karte hbaes-rk-gefahr">
		<div class="hbaes-rk-karte-kopf"><h2><?php esc_html_e( 'Mandant löschen', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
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
		</section>
	<?php endif; ?>
	</div>

	<div class="hbaes-rk-thema" id="rk-thema-rollen" data-thema="rollen">
	<section class="hbaes-rk-karte">
		<div class="hbaes-rk-karte-kopf"><h2><?php esc_html_e( 'Benutzer und Rollen', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
	<p class="description"><?php esc_html_e( 'Rollen gelten nur in diesem Mandanten. WordPress-Administratoren und „Reisekosten: Admin (alle Mandanten)“ haben ihre Rechte in allen Mandanten. „über …“ = die Rolle folgt aus einer Regel des Rollen-Mappings („von Hand, auch über …“: zusätzlich von Hand vergeben, bleibt auch ohne Regel). Entfernst du ein solches Häkchen, vergibt der nächste Abgleich die Rolle wieder, solange die Regel gilt.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_mandant_rollen">
		<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_mandant_rollen_' . $id ); ?>
		<div class="hbaes-rk-filter hbaes-rk-rollenfilter" hidden>
			<label class="screen-reader-text" for="hbaes-rk-filter-text"><?php esc_html_e( 'Benutzer suchen', 'hbaes-reisekostenabrechnung' ); ?></label>
			<input type="search" id="hbaes-rk-filter-text" class="regular-text" data-filter="text" placeholder="<?php esc_attr_e( 'Name oder Login suchen …', 'hbaes-reisekostenabrechnung' ); ?>">
			<label class="screen-reader-text" for="hbaes-rk-filter-rolle"><?php esc_html_e( 'Nach Rolle filtern', 'hbaes-reisekostenabrechnung' ); ?></label>
			<select id="hbaes-rk-filter-rolle" data-filter="rolle">
				<option value=""><?php esc_html_e( 'Rolle: alle', 'hbaes-reisekostenabrechnung' ); ?></option>
				<option value="_mit"><?php esc_html_e( 'mit Rolle in diesem Mandanten', 'hbaes-reisekostenabrechnung' ); ?></option>
				<option value="_ohne"><?php esc_html_e( 'ohne Rolle in diesem Mandanten', 'hbaes-reisekostenabrechnung' ); ?></option>
				<option value="_mapping"><?php esc_html_e( 'Rolle vom Mapping vergeben', 'hbaes-reisekostenabrechnung' ); ?></option>
				<optgroup label="<?php esc_attr_e( 'mit der Rolle', 'hbaes-reisekostenabrechnung' ); ?>">
					<?php foreach ( $arten as $art => $art_name ) : ?>
						<option value="<?php echo esc_attr( $art ); ?>"><?php echo esc_html( $art_name ); ?></option>
					<?php endforeach; ?>
				</optgroup>
			</select>
			<?php if ( ! empty( $mapping_gruppen ) ) : ?>
				<label class="screen-reader-text" for="hbaes-rk-filter-gruppe"><?php esc_html_e( 'Nach Gruppe filtern', 'hbaes-reisekostenabrechnung' ); ?></label>
				<select id="hbaes-rk-filter-gruppe" data-filter="gruppe">
					<option value=""><?php esc_html_e( 'Gruppe: alle', 'hbaes-reisekostenabrechnung' ); ?></option>
					<?php foreach ( $mapping_gruppen as $gruppe_name ) : ?>
						<option value="<?php echo esc_attr( $gruppe_name ); ?>"><?php echo esc_html( $gruppe_name ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<span class="description hbaes-rk-treffer" aria-live="polite" data-vorlage="<?php /* translators: 1: sichtbare Benutzer, 2: alle Benutzer. Marker werden per JavaScript ersetzt. */ esc_attr_e( '{sichtbar} von {gesamt} Benutzern', 'hbaes-reisekostenabrechnung' ); ?>"></span>
		</div>
		<table class="widefat striped hbaes-rk-rollentabelle" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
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
					<?php
					$hat          = $mitglieder[ (int) $person->ID ] ?? array();
					$zeile_gruppe = array();
					foreach ( $ueber[ (int) $person->ID ] ?? array() as $namen ) {
						$zeile_gruppe = array_merge( $zeile_gruppe, $namen );
					}
					?>
					<tr data-suche="<?php echo esc_attr( mb_strtolower( $person->display_name . ' ' . $person->user_login ) ); ?>" data-rollen="<?php echo esc_attr( implode( ' ', $hat ) ); ?>" data-mapping="<?php echo empty( $vom_mapping[ (int) $person->ID ] ) ? '0' : '1'; ?>" data-gruppen="<?php echo esc_attr( implode( '|', array_unique( $zeile_gruppe ) ) ); ?>">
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
	</section>
	</div>

	<div class="hbaes-rk-thema" id="rk-thema-zuordnung" data-thema="zuordnung">
	<section class="hbaes-rk-karte">
		<div class="hbaes-rk-karte-kopf"><h2 id="zuordnung"><?php esc_html_e( 'Rollen-Mapping', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
	<p class="description"><?php esc_html_e( 'Mitglieder einer Gruppe oder Rolle bekommen automatisch die gewählte Rolle in diesem Mandanten (nach jedem Azure-Sync, täglich und mit „Jetzt abgleichen“). Fällt jemand aus der Gruppe, wird nur die vom Mapping vergebene Rolle entzogen, von Hand vergebene Rollen bleiben.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<?php if ( empty( $auswahl ) ) : ?>
		<p><em><?php esc_html_e( 'Es gibt keine Quelle mit Mitgliedern.', 'hbaes-reisekostenabrechnung' ); ?></em></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hbaes_rk_mandant_zuordnung">
			<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
			<?php wp_nonce_field( 'hbaes_rk_mandant_zuordnung_' . $id ); ?>
			<table class="widefat striped">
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
	</section>
	</div>

	<div class="hbaes-rk-thema" id="rk-thema-backups" data-thema="backups">
	<section class="hbaes-rk-karte">
		<div class="hbaes-rk-karte-kopf"><h2><?php esc_html_e( 'Backups', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
	<p class="description"><?php esc_html_e( 'Ein Backup enthält Reisen, Positionen, Belege, Protokoll, Einstellungen und Rollen dieses Mandanten. Wiederherstellen geht nur, solange der Mandant keine Reisen hat.', 'hbaes-reisekostenabrechnung' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_mandant_backup">
		<input type="hidden" name="mandant_id" value="<?php echo esc_attr( (string) $id ); ?>">
		<?php wp_nonce_field( 'hbaes_rk_mandant_backup_' . $id ); ?>
		<p><button type="submit" class="button"><?php esc_html_e( 'Backup erstellen', 'hbaes-reisekostenabrechnung' ); ?></button></p>
	</form>
	<p>
		<?php esc_html_e( 'Backup-Ordner des Mandanten:', 'hbaes-reisekostenabrechnung' ); ?>
		<code class="hbaes-rk-pfad"><?php echo esc_html( wp_normalize_path( $backup_ordner ) ); ?></code>
		<?php if ( ! is_dir( $backup_ordner ) ) : ?>
			<span class="description"><?php esc_html_e( '(wird beim ersten Backup angelegt)', 'hbaes-reisekostenabrechnung' ); ?></span>
		<?php endif; ?>
	</p>
	<?php if ( MandantRepository::STANDARD === $id ) : ?>
		<p class="description">
			<?php
			/* translators: %s: Backup-Ordner. */
			echo esc_html( sprintf( __( 'Backups von vor Version 2.0.0 liegen direkt in %s und zählen zu diesem Mandanten.', 'hbaes-reisekostenabrechnung' ), wp_normalize_path( $backup_basis ) ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( empty( $backups ) ) : ?>
		<p><em><?php esc_html_e( 'Noch keine Backups.', 'hbaes-reisekostenabrechnung' ); ?></em></p>
	<?php else : ?>
		<table class="widefat striped" data-pro-seite="<?php echo (int) $this->pro_seite(); ?>">
			<tbody>
				<?php foreach ( $backups as $pfad => $info ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'd.m.Y H:i', $info['zeit'] ) ); ?></td>
						<td><code class="hbaes-rk-pfad"><?php echo esc_html( wp_normalize_path( untrailingslashit( $pfad ) ) ); ?></code></td>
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
	</section>
	</div>

</div>
