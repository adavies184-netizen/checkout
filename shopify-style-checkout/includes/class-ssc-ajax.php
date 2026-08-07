<?php
/**
 * AJAX endpoints for live updates (shipping, coupons, fragments).
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SSC_Ajax
 */
class SSC_Ajax {

	/**
	 * Singleton.
	 *
	 * @var SSC_Ajax|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return SSC_Ajax
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	public function init() {
		$actions = array(
			'ssc_update_checkout',
			'ssc_apply_coupon',
			'ssc_remove_coupon',
		);

		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, str_replace( 'ssc_', 'handle_', $action ) ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, str_replace( 'ssc_', 'handle_', $action ) ) );
		}
	}

	/**
	 * Verify nonce.
	 */
	private function verify() {
		$nonce = isset( $_REQUEST['security'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['security'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ssc-checkout' ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Please refresh and try again.', 'shopify-style-checkout' ) ), 403 );
		}
	}

	/**
	 * Update customer address / shipping choice and return fragments.
	 */
	public function handle_update_checkout() {
		$this->verify();

		if ( ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'Cart unavailable.', 'shopify-style-checkout' ) ) );
		}

		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$country  = isset( $posted['billing_country'] ) ? wc_clean( $posted['billing_country'] ) : '';
		$state    = isset( $posted['billing_state'] ) ? wc_clean( $posted['billing_state'] ) : '';
		$postcode = isset( $posted['billing_postcode'] ) ? wc_clean( $posted['billing_postcode'] ) : '';
		$city     = isset( $posted['billing_city'] ) ? wc_clean( $posted['billing_city'] ) : '';
		$address  = isset( $posted['billing_address_1'] ) ? wc_clean( $posted['billing_address_1'] ) : '';

		// Prefer shipping address when ship-to-different is used; this UI ships to delivery fields.
		$ship_country  = isset( $posted['shipping_country'] ) ? wc_clean( $posted['shipping_country'] ) : $country;
		$ship_state    = isset( $posted['shipping_state'] ) ? wc_clean( $posted['shipping_state'] ) : $state;
		$ship_postcode = isset( $posted['shipping_postcode'] ) ? wc_clean( $posted['shipping_postcode'] ) : $postcode;
		$ship_city     = isset( $posted['shipping_city'] ) ? wc_clean( $posted['shipping_city'] ) : $city;
		$ship_address  = isset( $posted['shipping_address_1'] ) ? wc_clean( $posted['shipping_address_1'] ) : $address;

		if ( WC()->customer ) {
			WC()->customer->set_billing_location( $country, $state, $postcode, $city );
			WC()->customer->set_shipping_location( $ship_country, $ship_state, $ship_postcode, $ship_city );
			WC()->customer->set_billing_address_1( $address );
			WC()->customer->set_shipping_address_1( $ship_address );
			WC()->customer->save();
		}

		if ( ! empty( $posted['shipping_method'] ) && is_array( $posted['shipping_method'] ) ) {
			$methods = array_map( 'wc_clean', $posted['shipping_method'] );
			WC()->session->set( 'chosen_shipping_methods', $methods );
		}

		if ( ! empty( $posted['payment_method'] ) ) {
			WC()->session->set( 'chosen_payment_method', wc_clean( $posted['payment_method'] ) );
		}

		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();

		ob_start();
		include SSC_PLUGIN_DIR . 'templates/partials/shipping-methods.php';
		$shipping_html = ob_get_clean();

		$ssc_summary_id = 'ssc-order-summary-ajax';
		ob_start();
		include SSC_PLUGIN_DIR . 'templates/partials/order-summary.php';
		$summary_html = ob_get_clean();

		ob_start();
		include SSC_PLUGIN_DIR . 'templates/partials/order-summary-mobile-total.php';
		$mobile_total = ob_get_clean();

		wp_send_json_success(
			array(
				'shipping_html' => $shipping_html,
				'summary_html'  => $summary_html,
				'mobile_total'  => $mobile_total,
				'totals'        => SSC_Checkout::get_order_summary_data(),
			)
		);
	}

	/**
	 * Apply coupon.
	 */
	public function handle_apply_coupon() {
		$this->verify();

		$code = isset( $_POST['coupon_code'] ) ? wc_format_coupon_code( wp_unslash( $_POST['coupon_code'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $code ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a gift card or coupon code.', 'shopify-style-checkout' ) ) );
		}

		$result = WC()->cart->apply_coupon( $code );
		WC()->cart->calculate_totals();

		if ( ! $result ) {
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$message = ! empty( $notices[0]['notice'] ) ? wp_strip_all_tags( $notices[0]['notice'] ) : __( 'Coupon could not be applied.', 'shopify-style-checkout' );
			wp_send_json_error( array( 'message' => $message ) );
		}

		wc_clear_notices();

		$ssc_summary_id = 'ssc-order-summary-ajax';
		ob_start();
		include SSC_PLUGIN_DIR . 'templates/partials/order-summary.php';
		$summary_html = ob_get_clean();

		ob_start();
		include SSC_PLUGIN_DIR . 'templates/partials/order-summary-mobile-total.php';
		$mobile_total = ob_get_clean();

		wp_send_json_success(
			array(
				'message'      => __( 'Coupon applied.', 'shopify-style-checkout' ),
				'summary_html' => $summary_html,
				'mobile_total' => $mobile_total,
			)
		);
	}

	/**
	 * Remove coupon.
	 */
	public function handle_remove_coupon() {
		$this->verify();

		$code = isset( $_POST['coupon_code'] ) ? wc_format_coupon_code( wp_unslash( $_POST['coupon_code'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( $code ) {
			WC()->cart->remove_coupon( $code );
			WC()->cart->calculate_totals();
		}

		$ssc_summary_id = 'ssc-order-summary-ajax';
		ob_start();
		include SSC_PLUGIN_DIR . 'templates/partials/order-summary.php';
		$summary_html = ob_get_clean();

		ob_start();
		include SSC_PLUGIN_DIR . 'templates/partials/order-summary-mobile-total.php';
		$mobile_total = ob_get_clean();

		wp_send_json_success(
			array(
				'summary_html' => $summary_html,
				'mobile_total' => $mobile_total,
			)
		);
	}
}