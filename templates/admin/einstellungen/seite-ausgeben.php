<?php
/**
 * Vorlage: Einstellungen::seite_ausgeben()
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
	<h1><?php echo esc_html( $titel ); ?></h1>
	<?php settings_errors(); ?>
	<p>
		<?php
		/* translators: %s: Name des Mandanten. */
		echo esc_html( sprintf( __( 'Einstellungen des Mandanten „%s“. Die Sätze gelten für neu erfasste Positionen. Bereits gespeicherte Positionen behalten ihre Werte.', 'hbaes-reisekostenabrechnung' ), $name ) );
		?>
	</p>
	<form action="options.php" method="post">
		<?php
		settings_fields( self::GRUPPE );
		do_settings_sections( self::SEITEN_SLUG );
		submit_button();
		?>
	</form>
	<?php $this->speicherorte_ausgeben(); ?>
</div>
