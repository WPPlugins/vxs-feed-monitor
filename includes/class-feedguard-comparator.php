<?php
/**
 * Supplier feed comparison engine for FeedGuard.
 *
 * @package FeedGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compares two parsed supplier feeds and detects changes.
 */
class FeedGuard_Comparator {

	/**
	 * Default percentage threshold for flagging unusual price increases.
	 */
	const DEFAULT_SPIKE_PERCENT = 20.0;

	/**
	 * Compares a current feed against a previous feed.
	 *
	 * @param array $current_products  Current feed products keyed by SKU.
	 * @param array $previous_products Previous feed products keyed by SKU.
	 * @param float $spike_threshold   Percentage increase threshold for spike alerts.
	 * @return array Comparison summary and list of detected changes.
	 */
	public function compare( $current_products, $previous_products, $spike_threshold = self::DEFAULT_SPIKE_PERCENT ) {
		$changes = array();
		$summary = array(
			'price_changes' => 0,
			'stock_changes' => 0,
			'price_spikes'  => 0,
			'added'         => 0,
			'removed'       => 0,
		);

		foreach ( $current_products as $sku => $current ) {
			if ( ! isset( $previous_products[ $sku ] ) ) {
				++$summary['added'];
				$changes[] = array(
					'sku'           => $sku,
					'type'          => 'added',
					'old_price'     => null,
					'new_price'     => $current['price'],
					'price_diff'    => null,
					'price_pct'     => null,
					'old_stock'     => null,
					'new_stock'     => $current['stock'],
					'is_price_spike' => false,
				);
				continue;
			}

			$previous      = $previous_products[ $sku ];
			$price_changed = abs( $current['price'] - $previous['price'] ) > 0.001;
			$stock_changed = (int) $current['stock'] !== (int) $previous['stock'];

			if ( ! $price_changed && ! $stock_changed ) {
				continue;
			}

			$price_diff     = round( $current['price'] - $previous['price'], 2 );
			$price_pct      = $previous['price'] > 0 ? round( ( $price_diff / $previous['price'] ) * 100, 1 ) : null;
			$is_price_spike = $price_changed && null !== $price_pct && $price_pct >= $spike_threshold;

			if ( $price_changed ) {
				++$summary['price_changes'];
			}
			if ( $stock_changed ) {
				++$summary['stock_changes'];
			}
			if ( $is_price_spike ) {
				++$summary['price_spikes'];
			}

			$changes[] = array(
				'sku'            => $sku,
				'type'           => 'changed',
				'old_price'      => $previous['price'],
				'new_price'      => $current['price'],
				'price_diff'     => $price_diff,
				'price_pct'      => $price_pct,
				'old_stock'      => $previous['stock'],
				'new_stock'      => $current['stock'],
				'is_price_spike' => $is_price_spike,
			);
		}

		foreach ( $previous_products as $sku => $previous ) {
			if ( ! isset( $current_products[ $sku ] ) ) {
				++$summary['removed'];
				$changes[] = array(
					'sku'            => $sku,
					'type'           => 'removed',
					'old_price'      => $previous['price'],
					'new_price'      => null,
					'price_diff'     => null,
					'price_pct'      => null,
					'old_stock'      => $previous['stock'],
					'new_stock'      => null,
					'is_price_spike' => false,
				);
			}
		}

		return array(
			'summary' => $summary,
			'changes' => $changes,
		);
	}
}
