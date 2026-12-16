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

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Vorlage wird in einer Methode eingebunden, die Variablen sind lokal.

use Hbaes\Reisekosten\Infrastruktur\Log;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php echo esc_html( $titel ); ?></h1>
	<form method="get" class="hbaes-rk-filter" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( self::SEITEN_SLUG ); ?>">
		<label class="screen-reader-text" for="hbaes-rk-protokoll-suche"><?php esc_html_e( 'Meldungen durchsuchen', 'hbaes-reisekostenabrechnung' ); ?></label>
		<input type="search" id="hbaes-rk-protokoll-suche" class="regular-text" name="s" value="<?php echo esc_attr( $filter['text'] ); ?>" placeholder="<?php esc_attr_e( 'Meldung suchen …', 'hbaes-reisekostenabrechnung' ); ?>">
		<label class="screen-reader-text" for="hbaes-rk-protokoll-stufe"><?php esc_html_e( 'Stufe: alle', 'hbaes-reisekostenabrechnung' ); ?></label>
		<select id="hbaes-rk-protokoll-stufe" name="stufe">
			<option value=""><?php esc_html_e( 'Stufe: alle', 'hbaes-reisekostenabrechnung' ); ?></option>
			<?php foreach ( $stufen as $wert => $text ) : ?>
				<option value="<?php echo esc_attr( $wert ); ?>" <?php selected( $filter['stufe'], $wert ); ?>><?php echo esc_html( $text ); ?></option>
			<?php endforeach; ?>
		</select>
		<label class="screen-reader-text" for="hbaes-rk-protokoll-bereich"><?php esc_html_e( 'Bereich: alle', 'hbaes-reisekostenabrechnung' ); ?></label>
		<select id="hbaes-rk-protokoll-bereich" name="bereich">
			<option value=""><?php esc_html_e( 'Bereich: alle', 'hbaes-reisekostenabrechnung' ); ?></option>
			<?php foreach ( $bereiche as $bereich ) : ?>
				<option value="<?php echo esc_attr( $bereich ); ?>" <?php selected( $filter['bereich'], $bereich ); ?>><?php echo esc_html( $bereich ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Filtern', 'hbaes-reisekostenabrechnung' ); ?></button>
		<?php if ( $gefiltert ) : ?>
			<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SEITEN_SLUG ) ); ?>"><?php esc_html_e( 'Filter zurücksetzen', 'hbaes-reisekostenabrechnung' ); ?></a>
		<?php endif; ?>
		<span class="description hbaes-rk-treffer">
			<?php
			/* translators: %s: Anzahl Einträge. */
			echo esc_html( sprintf( _n( '%s Eintrag', '%s Einträge', $ergebnis['anzahl'], 'hbaes-reisekostenabrechnung' ), number_format_i18n( $ergebnis['anzahl'] ) ) );
			?>
		</span>
	</form>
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
			<tr><td colspan="5"><?php $gefiltert ? esc_html_e( 'Keine Einträge zu diesem Filter.', 'hbaes-reisekostenabrechnung' ) : esc_html_e( 'Keine Einträge vorhanden.', 'hbaes-reisekostenabrechnung' ); ?></td></tr>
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
	<?php
	if ( $seiten > 1 ) {
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', admin_url( 'admin.php?page=' . self::SEITEN_SLUG ) ),
				'format'    => '',
				'current'   => $seite,
				'total'     => $seiten,
				'add_args'  => array_filter(
					array(
						's'       => $filter['text'],
						'stufe'   => $filter['stufe'],
						'bereich' => $filter['bereich'],
					)
				),
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		);
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
	}
	?>
</div>
