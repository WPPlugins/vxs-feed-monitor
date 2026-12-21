<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package FeedGuard
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'feedguard_version' );
delete_option( 'feedguard_feeds' );
