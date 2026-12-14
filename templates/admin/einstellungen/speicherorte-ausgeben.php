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

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h2><?php esc_html_e( 'Speicherorte', 'hbaes-reisekostenabrechnung' ); ?></h2>
<p><?php esc_html_e( 'Festgelegt in wp-config.php. Bei einer Änderung werden vorhandene Dateien beim nächsten Aufruf des Backends automatisch verschoben.', 'hbaes-reisekostenabrechnung' ); ?></p>
<table class="widefat striped" style="max-width:900px">
	<tbody>
	<?php foreach ( $orte as $art => $ort ) : ?>
		<?php
		$pfad       = $pfade[ $art ];
		$im_webroot = $this->pfade->im_webroot( $pfad );
		$schreibbar = $this->pfade->beschreibbar( $pfad );
		$aus_konst  = null !== $this->pfade->pfad_aus_konstante( $ort['konstante'] );
		?>
		<tr>
			<th scope="row" style="width:160px"><?php echo esc_html( $ort['titel'] ); ?></th>
			<td>
				<code><?php echo esc_html( $pfad ); ?></code><br>
				<span style="color:<?php echo $im_webroot ? '#d63638' : '#00a32a'; ?>">
					<?php echo esc_html( $im_webroot ? __( '✗ innerhalb des Webroots', 'hbaes-reisekostenabrechnung' ) : __( '✓ außerhalb des Webroots', 'hbaes-reisekostenabrechnung' ) ); ?>
				</span>
				&middot;
				<span style="color:<?php echo $schreibbar ? '#00a32a' : '#d63638'; ?>">
					<?php echo esc_html( $schreibbar ? __( '✓ beschreibbar', 'hbaes-reisekostenabrechnung' ) : __( '✗ nicht beschreibbar', 'hbaes-reisekostenabrechnung' ) ); ?>
				</span>
				&middot;
				<span class="description">
					<?php
					echo esc_html(
						$aus_konst
							? sprintf(
								/* translators: %s: Name der Konstante. */
								__( 'aus %s', 'hbaes-reisekostenabrechnung' ),
								$ort['konstante']
							)
							: ( 'belege' === $art ? __( 'Standard (uploads)', 'hbaes-reisekostenabrechnung' ) : __( 'neben dem Belegordner', 'hbaes-reisekostenabrechnung' ) )
					);
					?>
				</span>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
