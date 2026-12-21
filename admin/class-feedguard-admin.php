<?php
/**
 * Admin area functionality for FeedGuard.
 *
 * @package FeedGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the WordPress admin menu, assets, and dashboard page.
 */
class FeedGuard_Admin {

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_post_feedguard_upload_csv', array( $this, 'handle_csv_upload' ) );
		add_action( 'admin_post_feedguard_export_csv', array( $this, 'handle_csv_export' ) );
		add_action( 'admin_post_feedguard_delete_feed', array( $this, 'handle_delete_feed' ) );
		add_action( 'admin_post_feedguard_download_sample', array( $this, 'handle_download_sample' ) );
	}

	/**
	 * Adds the FeedGuard menu item to the WordPress admin sidebar.
	 *
	 * @return void
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'FeedGuard', 'vxs-feed-monitor' ),
			__( 'FeedGuard', 'vxs-feed-monitor' ),
			'manage_options',
			'vxs-feed-monitor',
			array( $this, 'render_dashboard_page' ),
			'dashicons-shield',
			56
		);
	}

	/**
	 * Enqueues admin stylesheets on FeedGuard pages only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_styles( $hook_suffix ) {
		if ( 'toplevel_page_feedguard' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'feedguard-admin',
			FEEDGUARD_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			FEEDGUARD_VERSION
		);
	}

	/**
	 * Handles secure supplier CSV upload and parsing.
	 *
	 * @return void
	 */
	public function handle_csv_upload() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to upload feeds.', 'vxs-feed-monitor' ) );
		}

		check_admin_referer( 'feedguard_upload_csv', 'feedguard_nonce' );

		if ( empty( $_FILES['feedguard_csv'] ) || ! isset( $_FILES['feedguard_csv']['error'] ) ) {
			$this->redirect_with_notice( 'error', __( 'No CSV file was selected.', 'vxs-feed-monitor' ) );
		}

		$file = $_FILES['feedguard_csv'];

		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			$this->redirect_with_notice( 'error', __( 'File upload failed. Please try again.', 'vxs-feed-monitor' ) );
		}

		if ( (int) $file['size'] > 5 * MB_IN_BYTES ) {
			$this->redirect_with_notice( 'error', __( 'File is too large. Maximum allowed size is 5 MB.', 'vxs-feed-monitor' ) );
		}

		$filename  = sanitize_file_name( wp_unslash( $file['name'] ) );
		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( 'csv' !== $extension ) {
			$this->redirect_with_notice( 'error', __( 'Invalid file type. Please upload a .csv file.', 'vxs-feed-monitor' ) );
		}

		$parser = new FeedGuard_CSV_Parser();
		$result = $parser->parse_file( $file['tmp_name'] );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_notice( 'error', $result->get_error_message() );
		}

		$storage = new FeedGuard_Storage();
		$record  = $storage->save_feed( $filename, $result['products'], $result['warnings'] );

		$message = sprintf(
			/* translators: 1: filename, 2: number of products */
			__( 'Imported "%1$s" (%2$d products).', 'vxs-feed-monitor' ),
			$record['filename'],
			$record['product_count']
		);

		$this->redirect_with_notice( 'success', $message, $result['warnings'] );
	}

	/**
	 * Deletes a stored feed snapshot.
	 *
	 * @return void
	 */
	public function handle_delete_feed() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to delete feeds.', 'vxs-feed-monitor' ) );
		}

		check_admin_referer( 'feedguard_delete_feed', 'feedguard_nonce' );

		$feed_id = isset( $_GET['feed_id'] ) ? sanitize_text_field( wp_unslash( $_GET['feed_id'] ) ) : '';
		$storage = new FeedGuard_Storage();

		if ( '' !== $feed_id && $storage->delete_feed( $feed_id ) ) {
			$this->redirect_with_notice( 'success', __( 'Feed deleted.', 'vxs-feed-monitor' ) );
		}

		$this->redirect_with_notice( 'error', __( 'Feed could not be found.', 'vxs-feed-monitor' ) );
	}

	/**
	 * Downloads a sample supplier CSV file for quick testing.
	 *
	 * @return void
	 */
	public function handle_download_sample() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to download sample files.', 'vxs-feed-monitor' ) );
		}

		check_admin_referer( 'feedguard_download_sample', 'feedguard_nonce' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="feedguard-sample.csv"' );

		$this->output_csv_row( array( 'sku', 'price', 'stock' ) );
		$this->output_csv_row( array( 'WIDGET-001', '19.99', '50' ) );
		$this->output_csv_row( array( 'GADGET-002', '45.00', '12' ) );
		$this->output_csv_row( array( 'CABLE-003', '7.50', '100' ) );
		$this->output_csv_row( array( 'ADAPTER-004', '14.25', '0' ) );
		exit;
	}

	/**
	 * Exports a feed comparison as a formatted, Excel-ready CSV report.
	 *
	 * @return void
	 */
	public function handle_csv_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export reports.', 'vxs-feed-monitor' ) );
		}

		check_admin_referer( 'feedguard_export_csv', 'feedguard_nonce' );

		$storage = new FeedGuard_Storage();
		$feeds   = $storage->get_feeds();

		if ( count( $feeds ) < 2 ) {
			$this->redirect_with_notice( 'error', __( 'At least two uploaded feeds are required to export a comparison report.', 'vxs-feed-monitor' ) );
		}

		$current_id  = isset( $_GET['current_id'] ) ? sanitize_text_field( wp_unslash( $_GET['current_id'] ) ) : '';
		$previous_id = isset( $_GET['previous_id'] ) ? sanitize_text_field( wp_unslash( $_GET['previous_id'] ) ) : '';

		$current_feed  = $current_id ? $storage->get_feed_by_id( $current_id ) : $feeds[0];
		$previous_feed = $previous_id ? $storage->get_feed_by_id( $previous_id ) : $feeds[1];

		if ( ! $current_feed || ! $previous_feed ) {
			$current_feed  = $feeds[0];
			$previous_feed = $feeds[1];
		}

		$comparator = new FeedGuard_Comparator();
		$comparison = $comparator->compare( $current_feed['products'], $previous_feed['products'] );

		$filename = 'feedguard-report-' . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// Write UTF-8 BOM so Microsoft Excel opens special characters cleanly.
		echo "\xEF\xBB\xBF";

		$this->output_csv_row(
			array(
				'SKU',
				'Status',
				'Old Price',
				'New Price',
				'Price Diff',
				'Price Change %',
				'Old Stock',
				'New Stock',
				'Stock Diff',
			)
		);

		foreach ( $comparison['changes'] as $change ) {
			$status     = $this->format_status_label( $change );
			$stock_diff = ( null !== $change['old_stock'] && null !== $change['new_stock'] )
				? ( (int) $change['new_stock'] - (int) $change['old_stock'] )
				: '';

			$this->output_csv_row(
				array(
					$this->escape_csv_cell( $change['sku'] ),
					$status,
					null !== $change['old_price'] ? number_format( (float) $change['old_price'], 2, '.', '' ) : '',
					null !== $change['new_price'] ? number_format( (float) $change['new_price'], 2, '.', '' ) : '',
					null !== $change['price_diff'] ? number_format( (float) $change['price_diff'], 2, '.', '' ) : '',
					null !== $change['price_pct'] ? $change['price_pct'] . '%' : '',
					null !== $change['old_stock'] ? (int) $change['old_stock'] : '',
					null !== $change['new_stock'] ? (int) $change['new_stock'] : '',
					$stock_diff,
				)
			);
		}

		exit;
	}

	/**
	 * Renders the main FeedGuard dashboard page.
	 *
	 * @return void
	 */
	public function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'vxs-feed-monitor' ) );
		}

		$storage       = new FeedGuard_Storage();
		$feeds         = $storage->get_feeds();
		$comparison    = null;
		$current_feed  = null;
		$previous_feed = null;

		if ( count( $feeds ) >= 2 ) {
			$selected_current  = isset( $_GET['fg_current'] ) ? sanitize_text_field( wp_unslash( $_GET['fg_current'] ) ) : $feeds[0]['id'];
			$selected_previous = isset( $_GET['fg_previous'] ) ? sanitize_text_field( wp_unslash( $_GET['fg_previous'] ) ) : $feeds[1]['id'];

			$current_feed  = $storage->get_feed_by_id( $selected_current );
			$previous_feed = $storage->get_feed_by_id( $selected_previous );

			if ( ! $current_feed || ! $previous_feed ) {
				$current_feed  = $feeds[0];
				$previous_feed = $feeds[1];
			}

			$comparator = new FeedGuard_Comparator();
			$comparison = $comparator->compare( $current_feed['products'], $previous_feed['products'] );
		}

		$notice = get_transient( 'feedguard_admin_notice_' . get_current_user_id() );
		if ( false !== $notice ) {
			delete_transient( 'feedguard_admin_notice_' . get_current_user_id() );
		}

		$sample_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=feedguard_download_sample' ),
			'feedguard_download_sample',
			'feedguard_nonce'
		);

		$spike_count = $comparison ? (int) $comparison['summary']['price_spikes'] : 0;
		?>
		<div class="wrap feedguard-wrap">
			<div class="feedguard-header">
				<div>
					<h1><?php esc_html_e( 'FeedGuard', 'vxs-feed-monitor' ); ?></h1>
					<p class="feedguard-subtitle">
						<?php esc_html_e( 'Supplier CSV change detection for WooCommerce. Your store prices and stock are never modified automatically.', 'vxs-feed-monitor' ); ?>
					</p>
				</div>
				<div class="feedguard-header-actions">
					<?php if ( class_exists( 'VXS_Pro_Monitor' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=vxs-feed-monitor-pro' ) ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Pro Automation', 'vxs-feed-monitor' ); ?>
						</a>
					<?php endif; ?>
					<span class="feedguard-version">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: plugin version */
								__( 'Version %s', 'vxs-feed-monitor' ),
								FEEDGUARD_VERSION
							)
						);
						?>
					</span>
				</div>
			</div>

			<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
					<?php if ( ! empty( $notice['warnings'] ) ) : ?>
						<ul class="feedguard-warning-list">
							<?php foreach ( array_slice( $notice['warnings'], 0, 5 ) as $warning ) : ?>
								<li><?php echo esc_html( $warning ); ?></li>
							<?php endforeach; ?>
							<?php if ( count( $notice['warnings'] ) > 5 ) : ?>
								<li>
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: remaining warning count */
											__( '...and %d more warnings.', 'vxs-feed-monitor' ),
											count( $notice['warnings'] ) - 5
										)
									);
									?>
								</li>
							<?php endif; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="feedguard-cards">
				<div class="feedguard-card">
					<span class="feedguard-card-label"><?php esc_html_e( 'Uploaded Feeds', 'vxs-feed-monitor' ); ?></span>
					<strong class="feedguard-card-value"><?php echo esc_html( (string) count( $feeds ) ); ?></strong>
				</div>
				<div class="feedguard-card">
					<span class="feedguard-card-label"><?php esc_html_e( 'Price Changes', 'vxs-feed-monitor' ); ?></span>
					<strong class="feedguard-card-value">
						<?php echo esc_html( (string) ( $comparison ? $comparison['summary']['price_changes'] : 0 ) ); ?>
					</strong>
				</div>
				<div class="feedguard-card">
					<span class="feedguard-card-label"><?php esc_html_e( 'Stock Changes', 'vxs-feed-monitor' ); ?></span>
					<strong class="feedguard-card-value">
						<?php echo esc_html( (string) ( $comparison ? $comparison['summary']['stock_changes'] : 0 ) ); ?>
					</strong>
				</div>
				<div class="feedguard-card <?php echo $spike_count > 0 ? 'feedguard-card-alert' : ''; ?>">
					<span class="feedguard-card-label"><?php esc_html_e( 'Price Spike Alerts', 'vxs-feed-monitor' ); ?></span>
					<strong class="feedguard-card-value"><?php echo esc_html( (string) $spike_count ); ?></strong>
				</div>
			</div>

			<div class="feedguard-panel">
				<div class="feedguard-panel-header">
					<h2><?php esc_html_e( 'Import Supplier CSV', 'vxs-feed-monitor' ); ?></h2>
					<a href="<?php echo esc_url( $sample_url ); ?>" class="button-link">
						<?php esc_html_e( 'Download Sample CSV', 'vxs-feed-monitor' ); ?>
					</a>
				</div>
				<p class="description">
					<?php esc_html_e( 'Upload a CSV file containing columns:', 'vxs-feed-monitor' ); ?>
					<code>sku</code>, <code>price</code>, <code>stock</code>
					<?php esc_html_e( '(max 5 MB).', 'vxs-feed-monitor' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="feedguard-upload-form">
					<input type="hidden" name="action" value="feedguard_upload_csv" />
					<?php wp_nonce_field( 'feedguard_upload_csv', 'feedguard_nonce' ); ?>
					<input type="file" name="feedguard_csv" accept=".csv,text/csv" required />
					<button type="submit" class="button button-primary">
						<?php esc_html_e( 'Upload & Parse CSV', 'vxs-feed-monitor' ); ?>
					</button>
				</form>
			</div>

			<?php if ( $comparison && $current_feed && $previous_feed ) : ?>
				<?php
				$filter_status = isset( $_GET['fg_status'] ) ? sanitize_key( wp_unslash( $_GET['fg_status'] ) ) : 'all';
				$search_sku    = isset( $_GET['fg_search'] ) ? sanitize_text_field( wp_unslash( $_GET['fg_search'] ) ) : '';

				$filtered_changes = array_filter(
					$comparison['changes'],
					function ( $change ) use ( $filter_status, $search_sku ) {
						if ( '' !== $search_sku && false === stripos( $change['sku'], $search_sku ) ) {
							return false;
						}
						if ( 'spike' === $filter_status ) {
							return ! empty( $change['is_price_spike'] );
						}
						if ( 'all' !== $filter_status ) {
							return $change['type'] === $filter_status && empty( $change['is_price_spike'] );
						}
						return true;
					}
				);

				$export_url = wp_nonce_url(
					add_query_arg(
						array(
							'action'      => 'feedguard_export_csv',
							'current_id'  => $current_feed['id'],
							'previous_id' => $previous_feed['id'],
						),
						admin_url( 'admin-post.php' )
					),
					'feedguard_export_csv',
					'feedguard_nonce'
				);
				?>
				<div class="feedguard-panel">
					<div class="feedguard-panel-header">
						<div>
							<h2><?php esc_html_e( 'Feed Comparison', 'vxs-feed-monitor' ); ?></h2>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: added count, 2: removed count */
										__( 'Added: %1$d | Removed: %2$d | Price spike threshold: 20%%', 'vxs-feed-monitor' ),
										$comparison['summary']['added'],
										$comparison['summary']['removed']
									)
								);
								?>
							</p>
						</div>
						<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">
							<?php esc_html_e( 'Download CSV Report', 'vxs-feed-monitor' ); ?>
						</a>
					</div>

					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="feedguard-filter-bar">
						<input type="hidden" name="page" value="feedguard" />
						<label class="feedguard-inline-label">
							<span><?php esc_html_e( 'New:', 'vxs-feed-monitor' ); ?></span>
							<select name="fg_current">
								<?php foreach ( $feeds as $feed ) : ?>
									<option value="<?php echo esc_attr( $feed['id'] ); ?>" <?php selected( $current_feed['id'], $feed['id'] ); ?>>
										<?php echo esc_html( $feed['filename'] . ' (' . $feed['uploaded_at'] . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
						<label class="feedguard-inline-label">
							<span><?php esc_html_e( 'Previous:', 'vxs-feed-monitor' ); ?></span>
							<select name="fg_previous">
								<?php foreach ( $feeds as $feed ) : ?>
									<option value="<?php echo esc_attr( $feed['id'] ); ?>" <?php selected( $previous_feed['id'], $feed['id'] ); ?>>
										<?php echo esc_html( $feed['filename'] . ' (' . $feed['uploaded_at'] . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
						<input type="search" name="fg_search" value="<?php echo esc_attr( $search_sku ); ?>" placeholder="<?php esc_attr_e( 'Search SKU...', 'vxs-feed-monitor' ); ?>" />
						<select name="fg_status">
							<option value="all" <?php selected( $filter_status, 'all' ); ?>><?php esc_html_e( 'All Statuses', 'vxs-feed-monitor' ); ?></option>
							<option value="spike" <?php selected( $filter_status, 'spike' ); ?>><?php esc_html_e( 'Price Spike', 'vxs-feed-monitor' ); ?></option>
							<option value="changed" <?php selected( $filter_status, 'changed' ); ?>><?php esc_html_e( 'Changed', 'vxs-feed-monitor' ); ?></option>
							<option value="added" <?php selected( $filter_status, 'added' ); ?>><?php esc_html_e( 'Added', 'vxs-feed-monitor' ); ?></option>
							<option value="removed" <?php selected( $filter_status, 'removed' ); ?>><?php esc_html_e( 'Removed', 'vxs-feed-monitor' ); ?></option>
						</select>
						<button type="submit" class="button"><?php esc_html_e( 'Apply', 'vxs-feed-monitor' ); ?></button>
						<?php if ( '' !== $search_sku || 'all' !== $filter_status ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=feedguard' ) ); ?>" class="button-link">
								<?php esc_html_e( 'Reset', 'vxs-feed-monitor' ); ?>
							</a>
						<?php endif; ?>
					</form>

					<?php if ( empty( $filtered_changes ) ) : ?>
						<p class="description"><?php esc_html_e( 'No matching changes found.', 'vxs-feed-monitor' ); ?></p>
					<?php else : ?>
						<table class="widefat striped feedguard-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'SKU', 'vxs-feed-monitor' ); ?></th>
									<th><?php esc_html_e( 'Status', 'vxs-feed-monitor' ); ?></th>
									<th class="feedguard-num"><?php esc_html_e( 'Old Price', 'vxs-feed-monitor' ); ?></th>
									<th class="feedguard-num"><?php esc_html_e( 'New Price', 'vxs-feed-monitor' ); ?></th>
									<th class="feedguard-num"><?php esc_html_e( 'Old Stock', 'vxs-feed-monitor' ); ?></th>
									<th class="feedguard-num"><?php esc_html_e( 'New Stock', 'vxs-feed-monitor' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $filtered_changes as $change ) : ?>
									<tr>
										<td><code><?php echo esc_html( $change['sku'] ); ?></code></td>
										<td>
											<?php if ( $change['is_price_spike'] ) : ?>
												<span class="feedguard-badge feedguard-badge-spike"><?php esc_html_e( 'Price Spike', 'vxs-feed-monitor' ); ?></span>
											<?php elseif ( 'added' === $change['type'] ) : ?>
												<span class="feedguard-badge feedguard-badge-added"><?php esc_html_e( 'Added', 'vxs-feed-monitor' ); ?></span>
											<?php elseif ( 'removed' === $change['type'] ) : ?>
												<span class="feedguard-badge feedguard-badge-removed"><?php esc_html_e( 'Removed', 'vxs-feed-monitor' ); ?></span>
											<?php else : ?>
												<span class="feedguard-badge feedguard-badge-changed"><?php esc_html_e( 'Changed', 'vxs-feed-monitor' ); ?></span>
											<?php endif; ?>
										</td>
										<td class="feedguard-num">
											<?php echo null !== $change['old_price'] ? esc_html( number_format( (float) $change['old_price'], 2 ) ) : '&mdash;'; ?>
										</td>
										<td class="feedguard-num">
											<?php
											if ( null !== $change['new_price'] ) {
												echo esc_html( number_format( (float) $change['new_price'], 2 ) );
												if ( null !== $change['price_pct'] && 0.0 !== (float) $change['price_pct'] ) {
													$is_up = $change['price_pct'] > 0;
													$class = $is_up ? 'feedguard-delta-up' : 'feedguard-delta-down';
													$arrow = $is_up ? '+' : '';
													echo ' <span class="' . esc_attr( $class ) . '">(' . esc_html( $arrow . $change['price_pct'] . '%' ) . ')</span>';
												}
											} else {
												echo '&mdash;';
											}
											?>
										</td>
										<td class="feedguard-num">
											<?php echo null !== $change['old_stock'] ? esc_html( (string) $change['old_stock'] ) : '&mdash;'; ?>
										</td>
										<td class="feedguard-num">
											<?php
											if ( null !== $change['new_stock'] ) {
												echo esc_html( (string) $change['new_stock'] );
												if ( null !== $change['old_stock'] && (int) $change['new_stock'] !== (int) $change['old_stock'] ) {
													$sdiff = (int) $change['new_stock'] - (int) $change['old_stock'];
													$sstr  = ( $sdiff > 0 ? '+' : '' ) . $sdiff;
													echo ' <span class="feedguard-delta-neutral">(' . esc_html( $sstr ) . ')</span>';
												}
											} else {
												echo '&mdash;';
											}
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="feedguard-panel">
				<h2><?php esc_html_e( 'Uploaded Feeds', 'vxs-feed-monitor' ); ?></h2>
				<?php if ( empty( $feeds ) ) : ?>
					<p class="description"><?php esc_html_e( 'No supplier feeds uploaded yet. Upload your first CSV above.', 'vxs-feed-monitor' ); ?></p>
				<?php else : ?>
					<table class="widefat striped feedguard-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Filename', 'vxs-feed-monitor' ); ?></th>
								<th><?php esc_html_e( 'Uploaded At', 'vxs-feed-monitor' ); ?></th>
								<th class="feedguard-num"><?php esc_html_e( 'Products', 'vxs-feed-monitor' ); ?></th>
								<th class="feedguard-num"><?php esc_html_e( 'Warnings', 'vxs-feed-monitor' ); ?></th>
								<th class="feedguard-num"><?php esc_html_e( 'Action', 'vxs-feed-monitor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $feeds as $feed ) : ?>
								<?php
								$delete_url = wp_nonce_url(
									add_query_arg(
										array(
											'action'  => 'feedguard_delete_feed',
											'feed_id' => $feed['id'],
										),
										admin_url( 'admin-post.php' )
									),
									'feedguard_delete_feed',
									'feedguard_nonce'
								);
								?>
								<tr>
									<td><strong><?php echo esc_html( $feed['filename'] ); ?></strong></td>
									<td><?php echo esc_html( $feed['uploaded_at'] ); ?></td>
									<td class="feedguard-num"><?php echo esc_html( (string) $feed['product_count'] ); ?></td>
									<td class="feedguard-num"><?php echo esc_html( (string) count( $feed['warnings'] ) ); ?></td>
									<td class="feedguard-num">
										<a href="<?php echo esc_url( $delete_url ); ?>" class="feedguard-delete-link">
											<?php esc_html_e( 'Delete', 'vxs-feed-monitor' ); ?>
										</a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Formats a human-readable status label for CSV export.
	 *
	 * @param array $change Change record.
	 * @return string
	 */
	private function format_status_label( $change ) {
		if ( ! empty( $change['is_price_spike'] ) ) {
			return 'Price Spike';
		}
		if ( 'added' === $change['type'] ) {
			return 'New Product';
		}
		if ( 'removed' === $change['type'] ) {
			return 'Removed Product';
		}
		return 'Changed';
	}

	/**
	 * Prevents CSV formula injection in spreadsheet applications.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private function escape_csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Formats and outputs a single RFC-4180 CSV row directly to the response.
	 *
	 * @param array $fields Row values.
	 * @return void
	 */
	private function output_csv_row( $fields ) {
		$escaped = array();
		foreach ( $fields as $field ) {
			$str = (string) $field;
			if ( false !== strpos( $str, '"' ) || false !== strpos( $str, ',' ) || false !== strpos( $str, "\n" ) || false !== strpos( $str, "\r" ) ) {
				$str = '"' . str_replace( '"', '""', $str ) . '"';
			}
			$escaped[] = $str;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download stream.
		echo implode( ',', $escaped ) . "\r\n";
	}

	/**
	 * Stores a short-lived admin notice and redirects back to the FeedGuard page.
	 *
	 * @param string $type     Notice type ('success' or 'error').
	 * @param string $message  Main notice message.
	 * @param array  $warnings Optional list of row warnings.
	 * @return void
	 */
	private function redirect_with_notice( $type, $message, $warnings = array() ) {
		set_transient(
			'feedguard_admin_notice_' . get_current_user_id(),
			array(
				'type'     => $type,
				'message'  => $message,
				'warnings' => $warnings,
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=feedguard' ) );
		exit;
	}
}
