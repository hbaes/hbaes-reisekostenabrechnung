<?php
/**
 * Plugin Name:       hbaes Reisekostenabrechnung
 * Plugin URI:        https://github.com/hbaes/hbaes-reisekostenabrechnung
 * Description:       Erfassung und Abrechnung von Reisekosten im WordPress-Backend.
 * Version:           3.0.2
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * Requires Plugins:  members
 * Author:            Harald Bäs-Fischlmair
 * Author URI:        https://cdata.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hbaes-reisekostenabrechnung
 * Domain Path:       /languages
 *
 * @package HbaesReisekosten
 */

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HBAES_REISEKOSTEN_VERSION', '3.0.2' );
define( 'HBAES_REISEKOSTEN_FILE', __FILE__ );
define( 'HBAES_REISEKOSTEN_DIR', plugin_dir_path( __FILE__ ) );
define( 'HBAES_REISEKOSTEN_URL', plugin_dir_url( __FILE__ ) );

// Composer-Autoloader (PSR-4 für src/, präfixierte FPDF/FPDI aus vendor-prefixed/).
require_once HBAES_REISEKOSTEN_DIR . 'vendor/autoload.php';

register_activation_hook( __FILE__, array( \Hbaes\Reisekosten\Plugin::instanz(), 'aktivieren' ) );
register_deactivation_hook( __FILE__, array( \Hbaes\Reisekosten\Plugin::instanz(), 'deaktivieren' ) );

\Hbaes\Reisekosten\Plugin::instanz()->starten();
