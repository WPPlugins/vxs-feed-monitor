<?php
/**
 * Core plugin class.
 *
 * @package FeedGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main FeedGuard class.
 */
class FeedGuard {

	/**
	 * Loads dependencies and registers hooks.
	 *
	 * @return void
	 */
	public function run() {
		require_once FEEDGUARD_PLUGIN_DIR . 'includes/class-feedguard-csv-parser.php';
		require_once FEEDGUARD_PLUGIN_DIR . 'includes/class-feedguard-storage.php';
		require_once FEEDGUARD_PLUGIN_DIR . 'includes/class-feedguard-comparator.php';

		if ( is_admin() ) {
			require_once FEEDGUARD_PLUGIN_DIR . 'admin/class-feedguard-admin.php';
			$admin = new FeedGuard_Admin();
			$admin->register_hooks();
		}
	}
}
