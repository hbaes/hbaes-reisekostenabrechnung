<?php
/**
 * Vorlage: Protokoll::seite_ausgeben()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten\Admin;

use Hbaes\Reisekosten\Infrastruktur\Log;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php echo esc_html( $titel ); ?></h1>
	<p>
		<?php
		/* translators: %d: Anzahl Einträge. */
		echo esc_html( sprintf( __( 'Die neuesten %d Einträge.', 'hbaes-reisekostenabrechnung' ), self::ANZAHL ) );
		?>
	</p>
	<?php
	if ( ! empty( $eintraege ) ) {
		$this->tabellen_filter(
			'hbaes-rk-protokoll',
			array(
				'stufe'   => array(
					'alle'  => __( 'Alle Stufen', 'hbaes-reisekostenabrechnung' ),
					'werte' => $stufen,
				),
				'bereich' => array(
					'alle'  => __( 'Alle Bereiche', 'hbaes-reisekostenabrechnung' ),
					'werte' => array_combine( $bereiche, $bereiche ),
				),
			)
		);
	}
	?>
	<table class="widefat striped" id="hbaes-rk-protokoll">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Zeitpunkt', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Stufe', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Bereich', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Meldung', 'hbaes-reisekostenabrechnung' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ausgelöst von', 'hbaes-reisekostenabrechnung' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $eintraege ) ) : ?>
			<tr><td colspan="5"><?php esc_html_e( 'Keine Einträge vorhanden.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $eintraege as $eintrag ) : ?>
			<?php
			$benutzer = (int) $eintrag->benutzer_id > 0 ? get_userdata( (int) $eintrag->benutzer_id ) : false;
			$farbe    = array(
				Log::WARNUNG => '#996800',
				Log::FEHLER  => '#d63638',
			)[ $eintrag->stufe ] ?? 'inherit';
			?>
			<tr data-stufe="<?php echo esc_attr( (string) $eintrag->stufe ); ?>" data-bereich="<?php echo esc_attr( (string) $eintrag->bereich ); ?>">
				<td><?php echo esc_html( get_date_from_gmt( $eintrag->zeitpunkt, 'd.m.Y H:i:s' ) ); ?></td>
				<td style="color: <?php echo esc_attr( $farbe ); ?>; font-weight: 600;">
					<?php echo esc_html( $stufen[ $eintrag->stufe ] ?? $eintrag->stufe ); ?>
				</td>
				<td><?php echo esc_html( $eintrag->bereich ); ?></td>
				<td>
					<?php echo esc_html( $eintrag->nachricht ); ?>
					<?php if ( ! empty( $eintrag->kontext ) ) : ?>
						<details><summary><?php esc_html_e( 'Details', 'hbaes-reisekostenabrechnung' ); ?></summary>
							<pre style="white-space: pre-wrap;"><?php echo esc_html( (string) wp_json_encode( json_decode( $eintrag->kontext ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
						</details>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( $benutzer ? $benutzer->user_login : __( 'System', 'hbaes-reisekostenabrechnung' ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
