<?php
/**
 * Plugin Name:       Reisekostenabrechnung
 * Plugin URI:        https://github.com/hbaes/hbaes_reisekostenabrechnung
 * Description:       Erfassung und Abrechnung von Reisekosten im WordPress-Backend.
 * Version:           0.10.0
 * Requires at least: 6.7
 * Requires PHP:      8.2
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

define( 'HBAES_REISEKOSTEN_VERSION', '0.10.0' );
define( 'HBAES_REISEKOSTEN_FILE', __FILE__ );
define( 'HBAES_REISEKOSTEN_DIR', plugin_dir_path( __FILE__ ) );
define( 'HBAES_REISEKOSTEN_URL', plugin_dir_url( __FILE__ ) );

require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-db.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-rollen.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-status.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-log.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-installer.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-backup.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-wartung.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-speicherort.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-berechnung.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-reisen.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-belege.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-pdf.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-ereignisse.php';
require_once HBAES_REISEKOSTEN_DIR . 'includes/class-hbaes-reisekosten-plugin.php';

register_activation_hook( __FILE__, array( 'Hbaes_Reisekosten_Installer', 'aktivieren' ) );
register_deactivation_hook( __FILE__, array( 'Hbaes_Reisekosten_Installer', 'deaktivieren' ) );

Hbaes_Reisekosten_Plugin::instanz()->starten();
