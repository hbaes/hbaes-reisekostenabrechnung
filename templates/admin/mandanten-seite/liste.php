<?php
/**
 * Vorlage: MandantenSeite::seite_ausgeben() – Liste aller Mandanten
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
<div class="wrap">
	<h1><?php esc_html_e( 'Mandanten', 'hbaes-reisekostenabrechnung' ); ?></h1>
	<?php $this->meldungen_ausgeben(); ?>
	<p class="description"><?php esc_html_e( 'Jeder Mandant hat eigene Reisen, Einstellungen, Rollen, Belege und Backups. Benutzer können mehreren Mandanten angehören und wählen oben auf den Reisekosten-Seiten, in welchem sie arbeiten.', 'hbaes-reisekostenabrechnung' ); ?></p>

	<table class="widefat striped" style="max-width:900px">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Nr.', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th><?php esc_html_e( 'Name', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th class="num"><?php esc_html_e( 'Reisen', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th class="num"><?php esc_html_e( 'Backups', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $mandanten as $mid => $eintrag ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $mid ); ?></td>
					<td><a href="<?php echo esc_url( $this->url( (int) $mid ) ); ?>"><strong><?php echo esc_html( $eintrag->name ); ?></strong></a></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $reisen[ $mid ] ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( count( $gruppen[ $mid ] ?? array() ) ) ); ?></td>
					<td><a class="button button-small" href="<?php echo esc_url( $this->url( (int) $mid ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'hbaes-reisekostenabrechnung' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Neuer Mandant', 'hbaes-reisekostenabrechnung' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="hbaes_rk_mandant_speichern">
		<input type="hidden" name="mandant_id" value="0">
		<?php wp_nonce_field( 'hbaes_rk_mandant_speichern_0' ); ?>
		<label for="hbaes-rk-mandant-name"><?php esc_html_e( 'Name', 'hbaes-reisekostenabrechnung' ); ?></label>
		<input type="text" id="hbaes-rk-mandant-name" name="name" class="regular-text" maxlength="100" required>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Mandant anlegen', 'hbaes-reisekostenabrechnung' ); ?></button>
	</form>

	<?php if ( ! empty( $verwaist ) ) : ?>
		<h2><?php esc_html_e( 'Backups gelöschter Mandanten', 'hbaes-reisekostenabrechnung' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Beim Wiederherstellen wird der Mandant neu angelegt.', 'hbaes-reisekostenabrechnung' ); ?></p>
		<table class="widefat striped" style="max-width:900px">
			<tbody>
				<?php foreach ( $verwaist as $quelle => $liste ) : ?>
					<?php foreach ( $liste as $pfad => $info ) : ?>
						<tr>
							<td><?php echo esc_html( 'm' . $quelle ); ?></td>
							<td><?php echo esc_html( basename( untrailingslashit( $pfad ) ) ); ?></td>
							<td><?php echo esc_html( wp_date( 'd.m.Y H:i', $info['zeit'] ) ); ?></td>
							<td>
								<?php
								if ( $info['wiederhergestellt'] ) {
									esc_html_e( 'wiederhergestellt', 'hbaes-reisekostenabrechnung' );
								} else {
									$this->restore_knopf( (int) $quelle, $pfad, true );
								}
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
