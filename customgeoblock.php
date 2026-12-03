<?php
/**
 * Plugin Name:       CustomGeoBlock
 * Plugin URI:        https://github.com/maxhayim/wp-customgeoblock
 * Description:       Global access control. Custom pages. Your rules. Show, redirect, restrict or replace WordPress pages by country, browser language, IP, VPN/proxy/Tor classification and more, with independent search-engine visibility for every custom page.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Max Hayim
 * Author URI:        https://github.com/maxhayim
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       customgeoblock
 * Domain Path:       /languages
 *
 * @package CustomGeoBlock
 */

defined( 'ABSPATH' ) || exit;

define( 'CUSTOMGEOBLOCK_VERSION', '0.1.0' );
define( 'CUSTOMGEOBLOCK_DB_VERSION', 1 );
define( 'CUSTOMGEOBLOCK_FILE', __FILE__ );
define( 'CUSTOMGEOBLOCK_DIR', plugin_dir_path( __FILE__ ) );
define( 'CUSTOMGEOBLOCK_URL', plugin_dir_url( __FILE__ ) );
define( 'CUSTOMGEOBLOCK_MIN_PHP', '7.4' );

if ( version_compare( PHP_VERSION, CUSTOMGEOBLOCK_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'CustomGeoBlock requires PHP 7.4 or newer. The plugin is inactive.', 'customgeoblock' ) . '</p></div>';
		}
	);
	return;
}

require_once CUSTOMGEOBLOCK_DIR . 'includes/Autoloader.php';
\CustomGeoBlock\Autoloader::register();
require_once CUSTOMGEOBLOCK_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( '\CustomGeoBlock\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\CustomGeoBlock\Lifecycle', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\CustomGeoBlock\Plugin', 'boot' ), 5 );
