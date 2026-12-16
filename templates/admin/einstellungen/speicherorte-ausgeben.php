<?php
/**
 * Vorlage: Einstellungen::speicherorte_ausgeben()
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
<section class="hbaes-rk-karte">
<div class="hbaes-rk-karte-kopf">
	<h2>
		<?php
		/* translators: %s: Name des Mandanten. */
		echo esc_html( sprintf( __( 'Ordner des Mandanten „%s“', 'hbaes-reisekostenabrechnung' ), $mandant_name ) );
		?>
	</h2>
</div>
<p class="description"><?php esc_html_e( 'Jeder Mandant hat unterhalb der Grundordner einen eigenen Ordner. Er wird beim ersten Beleg bzw. Backup angelegt.', 'hbaes-reisekostenabrechnung' ); ?></p>
<table class="form-table" role="presentation">
	<tbody>
	<?php foreach ( $im_mandanten as $eintrag ) : ?>
		<tr>
			<th scope="row"><?php echo esc_html( $eintrag['titel'] ); ?></th>
			<td>
				<code class="hbaes-rk-pfad"><?php echo esc_html( wp_normalize_path( $eintrag['pfad'] ) ); ?></code><br>
				<?php if ( is_dir( $eintrag['pfad'] ) ) : ?>
					<span class="hbaes-rk-gut"><?php esc_html_e( '✓ vorhanden', 'hbaes-reisekostenabrechnung' ); ?></span>
				<?php else : ?>
					<span class="description"><?php esc_html_e( 'noch nicht angelegt', 'hbaes-reisekostenabrechnung' ); ?></span>
				<?php endif; ?>
				&middot; <span class="description"><?php echo esc_html( $eintrag['text'] ); ?></span>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php if ( 1 === $mandant ) : ?>
	<p class="description"><?php esc_html_e( 'Backups von vor Version 2.0.0 liegen direkt im Backup-Grundordner und gehören zu diesem Mandanten.', 'hbaes-reisekostenabrechnung' ); ?></p>
<?php endif; ?>
</section>

<section class="hbaes-rk-karte">
<div class="hbaes-rk-karte-kopf"><h2><?php esc_html_e( 'Grundordner (alle Mandanten)', 'hbaes-reisekostenabrechnung' ); ?></h2></div>
<p class="description"><?php esc_html_e( 'Gelten für alle Mandanten und werden nicht hier, sondern in der wp-config.php festgelegt. Bei einer Änderung werden vorhandene Dateien beim nächsten Aufruf des Backends automatisch verschoben.', 'hbaes-reisekostenabrechnung' ); ?></p>
<table class="form-table" role="presentation">
	<tbody>
	<?php foreach ( $orte as $art => $ort ) : ?>
		<?php
		$pfad       = $pfade[ $art ];
		$im_webroot = $this->pfade->im_webroot( $pfad );
		$schreibbar = $this->pfade->beschreibbar( $pfad );
		$aus_konst  = null !== $this->pfade->pfad_aus_konstante( $ort['konstante'] );
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $ort['titel'] ); ?></th>
			<td>
				<code class="hbaes-rk-pfad"><?php echo esc_html( wp_normalize_path( $pfad ) ); ?></code><br>
				<span class="<?php echo $im_webroot ? 'hbaes-rk-schlecht' : 'hbaes-rk-gut'; ?>">
					<?php echo esc_html( $im_webroot ? __( '✗ innerhalb des Webroots', 'hbaes-reisekostenabrechnung' ) : __( '✓ außerhalb des Webroots', 'hbaes-reisekostenabrechnung' ) ); ?>
				</span>
				&middot;
				<span class="<?php echo $schreibbar ? 'hbaes-rk-gut' : 'hbaes-rk-schlecht'; ?>">
					<?php echo esc_html( $schreibbar ? __( '✓ beschreibbar', 'hbaes-reisekostenabrechnung' ) : __( '✗ nicht beschreibbar', 'hbaes-reisekostenabrechnung' ) ); ?>
				</span>
				<br>
				<span class="description">
					<?php
					if ( $aus_konst ) {
						/* translators: %s: Name der Konstante. */
						echo esc_html( sprintf( __( 'Festgelegt über die Konstante %s.', 'hbaes-reisekostenabrechnung' ), $ort['konstante'] ) );
					} elseif ( 'belege' === $art ) {
						/* translators: %s: Name der Konstante. */
						echo esc_html( sprintf( __( 'Konstante %s nicht gesetzt: Standard im Uploads-Ordner (nur durch .htaccess geschützt, nicht unter nginx).', 'hbaes-reisekostenabrechnung' ), $ort['konstante'] ) );
					} else {
						/* translators: %s: Name der Konstante. */
						echo esc_html( sprintf( __( 'Konstante %s nicht gesetzt: Standard neben dem Belegordner.', 'hbaes-reisekostenabrechnung' ), $ort['konstante'] ) );
					}
					?>
				</span>
				<?php if ( ! $aus_konst ) : ?>
					<br><code class="hbaes-rk-pfad">define( '<?php echo esc_html( $ort['konstante'] ); ?>', '/pfad/ausserhalb/des/webroots/<?php echo esc_html( 'belege' === $art ? 'belege' : 'backup' ); ?>' );</code>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</section>
