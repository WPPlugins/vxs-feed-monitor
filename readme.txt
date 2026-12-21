=== VXS Feed Monitor ===
Contributors: visinescuandrew
Tags: woocommerce, supplier, csv, price monitoring, stock monitoring
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Supplier CSV change detection for WooCommerce. Spot price changes, stock updates, and unusual price spikes before they affect your store.

== Description ==

FeedGuard helps WooCommerce store owners inspect supplier CSV feeds and compare them against previous feeds to detect:

* Price increases and decreases (with exact difference and percentage)
* Stock quantity changes
* Unusually large price increases (20%+ spike alerts)
* Newly added and missing products

**Safe by design:** FeedGuard never automatically modifies your WooCommerce product prices or stock.

== Installation ==

1. Upload the `feedguard` folder to the `/wp-content/plugins/` directory, or install the plugin zip via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Navigate to **FeedGuard** in your WordPress admin sidebar.

== Frequently Asked Questions ==

= Does FeedGuard automatically change my WooCommerce prices or stock? =

No. FeedGuard is strictly a monitoring and comparison tool. It never modifies your WooCommerce products automatically.

= What CSV columns are required? =

Your CSV file should include columns for `sku`, `price`, and `stock` (common aliases like `qty`, `quantity`, `unit_price`, and `regular_price` are also supported).

= Can I export the comparison results? =

Yes. Click **Download CSV Report** on the FeedGuard dashboard to download an Excel-ready CSV report of all detected changes.

== Screenshots ==

1. FeedGuard dashboard showing summary cards, CSV upload, and feed comparison table.
2. Filtering and searching detected price spikes, stock changes, and added/removed products.

== Changelog ==

= 0.1.0 =
* Initial release: secure CSV importing, feed comparison engine, price spike alerts, search/status filters, and Excel-ready CSV report export.

== Upgrade Notice ==

= 0.1.0 =
Initial release of FeedGuard.
