<?php
/**
 * Plugin Name:       Shopify Style Checkout
 * Plugin URI:        https://github.com/adavies184-netizen/checkout
 * Description:       Replaces the WooCommerce checkout (classic shortcode and FSE/block) with a Shopify-style one-page checkout.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Andrew Davies
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shopify-style-checkout
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

define( 'SSC_VERSION', '1.0.2' );
define( 'SSC_PLUGIN_FILE', __FILE__ );
define( 'SSC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SSC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SSC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Declare HPOS / Cart & Checkout Blocks compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Bootstrap after plugins load so WooCommerce is available.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( 'Shopify Style Checkout requires WooCommerce to be installed and active.', 'shopify-style-checkout' );
					echo '</p></div>';
				}
			);
			return;
		}

		require_once SSC_PLUGIN_DIR . 'includes/class-ssc-settings.php';
		require_once SSC_PLUGIN_DIR . 'includes/class-ssc-checkout.php';
		require_once SSC_PLUGIN_DIR . 'includes/class-ssc-ajax.php';
		require_once SSC_PLUGIN_DIR . 'includes/class-ssc-admin.php';
		require_once SSC_PLUGIN_DIR . 'includes/class-ssc-plugin.php';

		SSC_Plugin::instance()->init();
	},
	20
);