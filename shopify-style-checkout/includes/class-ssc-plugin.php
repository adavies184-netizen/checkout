<?php
/**
 * Main plugin orchestrator.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SSC_Plugin
 */
class SSC_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var SSC_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return SSC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire up components.
	 */
	public function init() {
		SSC_Settings::instance();
		SSC_Admin::instance()->init();
		SSC_Checkout::instance()->init();
		SSC_Ajax::instance()->init();
	}
}