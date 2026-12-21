<?php
/**
 * Plugin Name:       VXS Feed Monitor
 * Description:       Supplier CSV change detection for WooCommerce. Compare supplier feeds to spot price changes, stock updates, and unusual price spikes before they affect your store.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            visinescuandrew
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vxs-feed-monitor
 * Domain Path:       /languages
 *
 * @package FeedGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FEEDGUARD_VERSION', '0.1.0' );
define( 'FEEDGUARD_PLUGIN_FILE', __FILE__ );
define( 'FEEDGUARD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FEEDGUARD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once FEEDGUARD_PLUGIN_DIR . 'includes/class-feedguard.php';

/**
 * Runs on plugin activation.
 *
 * @return void
 */
function feedguard_activate() {
	if ( false === get_option( 'feedguard_version' ) ) {
		add_option( 'feedguard_version', FEEDGUARD_VERSION );
	} else {
		update_option( 'feedguard_version', FEEDGUARD_VERSION );
	}
}
register_activation_hook( __FILE__, 'feedguard_activate' );

/**
 * Runs on plugin deactivation.
 *
 * @return void
 */
function feedguard_deactivate() {
	// Reserved for future cleanup of scheduled tasks.
}
register_deactivation_hook( __FILE__, 'feedguard_deactivate' );

/**
 * Initializes the plugin.
 *
 * @return void
 */
function feedguard_init() {
	$plugin = new FeedGuard();
	$plugin->run();
}
add_action( 'plugins_loaded', 'feedguard_init' );
