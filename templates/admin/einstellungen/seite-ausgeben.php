<?php
/**
 * Vorlage: Einstellungen::seite_ausgeben()
 *
 * Wird über vorlage() im Kontext der Seite eingebunden: $this ist die Seite,
 * die lokalen Variablen der Methode stehen zur Verfügung.
 *
 * Alle Themen stehen in einem Formular (ein Speichern sichert alles). admin/js/reiter.js blendet sie als
 * Reiter ein; ohne JavaScript stehen sie untereinander.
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
<div class="wrap hbaes-rk-einstellungen hbaes-rk-reiterseite" data-speicher="einstellungen">
	<h1><?php echo esc_html( $titel ); ?></h1>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>
	<p>
		<?php
		/* translators: %s: Name des Mandanten. */
		echo esc_html( sprintf( __( 'Einstellungen des Mandanten „%s“.', 'hbaes-reisekostenabrechnung' ), $name ) );
		?>
	</p>

	<nav class="nav-tab-wrapper hbaes-rk-reiter" aria-label="<?php esc_attr_e( 'Bereiche der Einstellungen', 'hbaes-reisekostenabrechnung' ); ?>" hidden>
		<?php foreach ( $themen as $schluessel => $thema ) : ?>
			<a href="#rk-thema-<?php echo esc_attr( $schluessel ); ?>" class="nav-tab" data-thema="<?php echo esc_attr( $schluessel ); ?>"><?php echo esc_html( $thema['titel'] ); ?></a>
		<?php endforeach; ?>
		<a href="#rk-thema-system" class="nav-tab" data-thema="system"><?php esc_html_e( 'Speicherorte', 'hbaes-reisekostenabrechnung' ); ?></a>
	</nav>

	<form action="options.php" method="post">
		<?php settings_fields( self::GRUPPE ); ?>
		<?php foreach ( $themen as $schluessel => $thema ) : ?>
			<div class="hbaes-rk-thema" id="rk-thema-<?php echo esc_attr( $schluessel ); ?>" data-thema="<?php echo esc_attr( $schluessel ); ?>">
				<p class="description hbaes-rk-thema-text"><?php echo esc_html( $thema['text'] ); ?></p>
				<?php foreach ( $thema['abschnitte'] as $teil ) : ?>
					<section class="hbaes-rk-karte">
						<div class="hbaes-rk-karte-kopf"><h2><?php echo esc_html( $abschnitt[ $teil ] ?? $teil ); ?></h2></div>
						<table class="form-table" role="presentation">
							<?php do_settings_fields( self::SEITEN_SLUG, 'hbaes_rk_' . $teil ); ?>
						</table>
					</section>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
		<div class="hbaes-rk-speichern">
			<?php submit_button(); ?>
		</div>
	</form>

	<div class="hbaes-rk-thema" id="rk-thema-system" data-thema="system">
		<?php $this->speicherorte_ausgeben(); ?>
	</div>
</div>
