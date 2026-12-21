<?php
/**
 * CSV parser and validator for FeedGuard.
 *
 * @package FeedGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses and validates supplier CSV files.
 */
class FeedGuard_CSV_Parser {

	/**
	 * Parses a CSV file and returns validated product rows plus any warnings.
	 *
	 * @param string $file_path Absolute path to the uploaded CSV file.
	 * @return array|WP_Error Parsed result array or WP_Error on failure.
	 */
	public function parse_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new WP_Error( 'feedguard_file_unreadable', __( 'The uploaded CSV file could not be read.', 'vxs-feed-monitor' ) );
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		global $wp_filesystem;
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return new WP_Error( 'feedguard_file_open_failed', __( 'Could not initialize WordPress filesystem.', 'vxs-feed-monitor' ) );
		}

		$contents = $wp_filesystem->get_contents( $file_path );
		if ( false === $contents || '' === trim( $contents ) ) {
			return new WP_Error( 'feedguard_empty_csv', __( 'The CSV file is empty or missing a header row.', 'vxs-feed-monitor' ) );
		}

		$lines  = preg_split( '/\r\n|\r|\n/', $contents );
		$header = ! empty( $lines ) ? str_getcsv( array_shift( $lines ) ) : array();
		if ( ! is_array( $header ) || empty( $header ) || ( 1 === count( $header ) && null === $header[0] ) ) {
			return new WP_Error( 'feedguard_empty_csv', __( 'The CSV file is empty or missing a header row.', 'vxs-feed-monitor' ) );
		}

		$column_map = $this->map_columns( $header );
		if ( is_wp_error( $column_map ) ) {
			return $column_map;
		}

		$products   = array();
		$warnings   = array();
		$row_number = 1;

		foreach ( $lines as $line ) {
			++$row_number;

			if ( '' === trim( $line ) ) {
				continue;
			}

			$row = str_getcsv( $line );
			if ( array( null ) === $row || empty( $row ) ) {
				continue;
			}

			$sku   = isset( $row[ $column_map['sku'] ] ) ? sanitize_text_field( trim( (string) $row[ $column_map['sku'] ] ) ) : '';
			$price = isset( $row[ $column_map['price'] ] ) ? trim( (string) $row[ $column_map['price'] ] ) : '';
			$stock = isset( $row[ $column_map['stock'] ] ) ? trim( (string) $row[ $column_map['stock'] ] ) : '';

			if ( '' === $sku ) {
				$warnings[] = sprintf(
					/* translators: %d: CSV row number */
					__( 'Row %d skipped: missing SKU.', 'vxs-feed-monitor' ),
					$row_number
				);
				continue;
			}

			$normalized_price = $this->parse_price( $price );
			if ( false === $normalized_price ) {
				$warnings[] = sprintf(
					/* translators: 1: CSV row number, 2: SKU */
					__( 'Row %1$d (SKU: %2$s) skipped: invalid price.', 'vxs-feed-monitor' ),
					$row_number,
					$sku
				);
				continue;
			}

			$normalized_stock = $this->parse_stock( $stock );
			if ( false === $normalized_stock ) {
				$warnings[] = sprintf(
					/* translators: 1: CSV row number, 2: SKU */
					__( 'Row %1$d (SKU: %2$s) skipped: invalid stock quantity.', 'vxs-feed-monitor' ),
					$row_number,
					$sku
				);
				continue;
			}

			if ( isset( $products[ $sku ] ) ) {
				$warnings[] = sprintf(
					/* translators: 1: CSV row number, 2: SKU */
					__( 'Row %1$d: duplicate SKU "%2$s" found. Keeping the latest value.', 'vxs-feed-monitor' ),
					$row_number,
					$sku
				);
			}

			$products[ $sku ] = array(
				'sku'   => $sku,
				'price' => $normalized_price,
				'stock' => $normalized_stock,
			);
		}

		if ( empty( $products ) ) {
			return new WP_Error( 'feedguard_no_valid_rows', __( 'No valid product rows were found in the CSV file.', 'vxs-feed-monitor' ) );
		}

		return array(
			'products' => $products,
			'warnings' => $warnings,
		);
	}

	/**
	 * Maps CSV header columns to required fields (sku, price, stock).
	 *
	 * @param array $header First row of the CSV.
	 * @return array|WP_Error Column index map or WP_Error if required columns are missing.
	 */
	private function map_columns( $header ) {
		$map = array();

		foreach ( $header as $index => $column_name ) {
			// Remove UTF-8 BOM if present on the first column.
			$clean = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $column_name );
			$clean = strtolower( trim( $clean ) );

			if ( in_array( $clean, array( 'sku', 'product_sku', 'item_sku' ), true ) ) {
				$map['sku'] = $index;
			} elseif ( in_array( $clean, array( 'price', 'unit_price', 'regular_price', 'cost' ), true ) ) {
				$map['price'] = $index;
			} elseif ( in_array( $clean, array( 'stock', 'qty', 'quantity', 'stock_quantity', 'inventory' ), true ) ) {
				$map['stock'] = $index;
			}
		}

		$missing = array();
		foreach ( array( 'sku', 'price', 'stock' ) as $required ) {
			if ( ! isset( $map[ $required ] ) ) {
				$missing[] = $required;
			}
		}

		if ( ! empty( $missing ) ) {
			return new WP_Error(
				'feedguard_missing_columns',
				sprintf(
					/* translators: %s: comma-separated list of missing column names */
					__( 'CSV is missing required columns: %s. Expected columns: sku, price, stock.', 'vxs-feed-monitor' ),
					implode( ', ', $missing )
				)
			);
		}

		return $map;
	}

	/**
	 * Parses and validates a price string into a non-negative float.
	 *
	 * @param string $raw_price Raw price value from CSV.
	 * @return float|false Normalized price or false if invalid.
	 */
	private function parse_price( $raw_price ) {
		$cleaned = preg_replace( '/[^0-9.\-]/', '', $raw_price );
		if ( '' === $cleaned || ! is_numeric( $cleaned ) ) {
			return false;
		}

		$value = (float) $cleaned;
		if ( $value < 0 ) {
			return false;
		}

		return round( $value, 2 );
	}

	/**
	 * Parses and validates a stock quantity string into a non-negative integer.
	 *
	 * @param string $raw_stock Raw stock value from CSV.
	 * @return int|false Normalized stock or false if invalid.
	 */
	private function parse_stock( $raw_stock ) {
		if ( '' === $raw_stock || ! is_numeric( $raw_stock ) ) {
			return false;
		}

		$value = (int) $raw_stock;
		if ( $value < 0 ) {
			return false;
		}

		return $value;
	}
}
