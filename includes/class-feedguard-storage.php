<?php
/**
 * Feed storage helper for FeedGuard.
 *
 * @package FeedGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and retrieves parsed supplier feed snapshots.
 */
class FeedGuard_Storage {

	/**
	 * Option name used to store uploaded feed snapshots.
	 */
	const OPTION_KEY = 'feedguard_feeds';

	/**
	 * Returns all stored feeds, newest first.
	 *
	 * @return array
	 */
	public function get_feeds() {
		$feeds = get_option( self::OPTION_KEY, array() );
		return is_array( $feeds ) ? $feeds : array();
	}

	/**
	 * Saves a new parsed feed snapshot.
	 *
	 * @param string $filename Original uploaded filename.
	 * @param array  $products Parsed products keyed by SKU.
	 * @param array  $warnings Any non-fatal warnings from parsing.
	 * @return array The saved feed record.
	 */
	public function save_feed( $filename, $products, $warnings = array() ) {
		$feeds = $this->get_feeds();

		$record = array(
			'id'            => wp_generate_uuid4(),
			'filename'      => sanitize_file_name( $filename ),
			'uploaded_at'   => current_time( 'mysql' ),
			'product_count' => count( $products ),
			'warnings'      => array_map( 'sanitize_text_field', $warnings ),
			'products'      => $products,
		);

		// Prepend newest feed first and keep up to 20 snapshots.
		array_unshift( $feeds, $record );
		$feeds = array_slice( $feeds, 0, 20 );

		update_option( self::OPTION_KEY, $feeds, false );

		return $record;
	}

	/**
	 * Deletes a single feed by its ID.
	 *
	 * @param string $feed_id Feed UUID.
	 * @return bool True if deleted, false if not found.
	 */
	public function delete_feed( $feed_id ) {
		$feeds    = $this->get_feeds();
		$filtered = array_values(
			array_filter(
				$feeds,
				function ( $feed ) use ( $feed_id ) {
					return isset( $feed['id'] ) && $feed['id'] !== $feed_id;
				}
			)
		);

		if ( count( $filtered ) === count( $feeds ) ) {
			return false;
		}

		update_option( self::OPTION_KEY, $filtered, false );
		return true;
	}

	/**
	 * Finds a feed by its ID.
	 *
	 * @param string $feed_id Feed UUID.
	 * @return array|null
	 */
	public function get_feed_by_id( $feed_id ) {
		foreach ( $this->get_feeds() as $feed ) {
			if ( isset( $feed['id'] ) && $feed['id'] === $feed_id ) {
				return $feed;
			}
		}
		return null;
	}
}
