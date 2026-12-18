<?php
/**
 * Plugin Name:       OrderTrust
 * Plugin URI:        https://webdev151.com/en/ordertrust.html
 * Description:       Stop fake and refused cash-on-delivery orders: blocklist, phone checks, order limits, a "Refused delivery" status and a trust badge for every customer.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            WebDev151
 * Author URI:        https://webdev151.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ordertrust
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

define( 'ORDERTRUST_VERSION', '1.0.0' );
define( 'ORDERTRUST_FILE', __FILE__ );
define( 'ORDERTRUST_DIR', plugin_dir_path( __FILE__ ) );
define( 'ORDERTRUST_URL', plugin_dir_url( __FILE__ ) );

require_once ORDERTRUST_DIR . 'includes/class-ordertrust-settings.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-customer.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-rules.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-checkout.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-admin.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-stats.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-blocklist.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-users.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-page.php';
require_once ORDERTRUST_DIR . 'includes/class-ordertrust-backfill.php';

// Declare compatibility with HPOS and the block checkout.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ORDERTRUST_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ORDERTRUST_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		OrderTrust_Settings::init();
		OrderTrust_Customer::init();
		OrderTrust_Checkout::init();
		OrderTrust_Admin::init();
		OrderTrust_Stats::init();
		OrderTrust_Page::init();
		OrderTrust_Users::init();
		OrderTrust_Backfill::init();
	}
);

/**
 * Settings link on the Plugins screen.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=ordertrust' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ordertrust' ) . '</a>' );
		return $links;
	}
);
