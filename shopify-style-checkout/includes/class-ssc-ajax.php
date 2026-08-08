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
			'ssc_remove_item',
		);

		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, str_replace( 'ssc_', 'handle_', $action ) ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, str_replace( 'ssc_', 'handle_', $action ) ) );
		}

		// Also expose fragments through WooCommerce's native update_order_review.
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'add_fragments' ), 20 );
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
	 * Build summary / shipping fragments.
	 *
	 * @return array
	 */
	public function build_fragments() {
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

		return array(
			'#ssc-shipping-methods'      => $shipping_html,
			'.ssc-summary'               => $summary_html,
			'#ssc-mobile-summary-total'  => $mobile_total,
			'ssc_shipping_html'          => $shipping_html,
			'ssc_summary_html'           => $summary_html,
			'ssc_mobile_total'           => $mobile_total,
			'ssc_totals'                 => SSC_Checkout::get_order_summary_data(),
		);
	}

	/**
	 * Append our fragments onto WC update_order_review responses.
	 *
	 * @param array $fragments Existing fragments.
	 * @return array
	 */
	public function add_fragments( $fragments ) {
		return array_merge( $fragments, $this->build_fragments() );
	}

	/**
	 * Apply posted checkout fields to the WC customer/session the same way
	 * WooCommerce's update_order_review does.
	 *
	 * @param array $posted Raw POST data.
	 */
	private function apply_posted_checkout_data( $posted ) {
		$ship_country  = isset( $posted['shipping_country'] ) ? wc_clean( $posted['shipping_country'] ) : ( isset( $posted['s_country'] ) ? wc_clean( $posted['s_country'] ) : '' );
		$ship_state    = isset( $posted['shipping_state'] ) ? wc_clean( $posted['shipping_state'] ) : ( isset( $posted['s_state'] ) ? wc_clean( $posted['s_state'] ) : '' );
		$ship_postcode = isset( $posted['shipping_postcode'] ) ? wc_clean( $posted['shipping_postcode'] ) : ( isset( $posted['s_postcode'] ) ? wc_clean( $posted['s_postcode'] ) : '' );
		$ship_city     = isset( $posted['shipping_city'] ) ? wc_clean( $posted['shipping_city'] ) : ( isset( $posted['s_city'] ) ? wc_clean( $posted['s_city'] ) : '' );
		$ship_address  = isset( $posted['shipping_address_1'] ) ? wc_clean( $posted['shipping_address_1'] ) : ( isset( $posted['s_address'] ) ? wc_clean( $posted['s_address'] ) : '' );
		$ship_address2 = isset( $posted['shipping_address_2'] ) ? wc_clean( $posted['shipping_address_2'] ) : ( isset( $posted['s_address_2'] ) ? wc_clean( $posted['s_address_2'] ) : '' );

		$bill_country  = isset( $posted['billing_country'] ) ? wc_clean( $posted['billing_country'] ) : $ship_country;
		$bill_state    = isset( $posted['billing_state'] ) ? wc_clean( $posted['billing_state'] ) : $ship_state;
		$bill_postcode = isset( $posted['billing_postcode'] ) ? wc_clean( $posted['billing_postcode'] ) : $ship_postcode;
		$bill_city     = isset( $posted['billing_city'] ) ? wc_clean( $posted['billing_city'] ) : $ship_city;
		$bill_address  = isset( $posted['billing_address_1'] ) ? wc_clean( $posted['billing_address_1'] ) : $ship_address;
		$bill_address2 = isset( $posted['billing_address_2'] ) ? wc_clean( $posted['billing_address_2'] ) : $ship_address2;

		// Chosen shipping method(s) — merge like core WC.
		$chosen_shipping_methods = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array();
		if ( ! is_array( $chosen_shipping_methods ) ) {
			$chosen_shipping_methods = array();
		}
		$posted_shipping_methods = array();
		if ( isset( $posted['shipping_method'] ) ) {
			$posted_shipping_methods = wc_clean( $posted['shipping_method'] );
		}
		if ( is_array( $posted_shipping_methods ) ) {
			foreach ( $posted_shipping_methods as $i => $value ) {
				if ( is_string( $value ) && '' !== $value ) {
					$chosen_shipping_methods[ $i ] = $value;
					// Mark that the shopper explicitly picked a rate.
					WC()->session->set( 'ssc_shipping_explicit', '1' );
				}
			}
		}
		WC()->session->set( 'chosen_shipping_methods', $chosen_shipping_methods );

		// If still empty / invalid after post, prefer free / cheapest.
		SSC_Checkout::ensure_default_shipping_method();

		if ( ! empty( $posted['payment_method'] ) ) {
			WC()->session->set( 'chosen_payment_method', wc_clean( $posted['payment_method'] ) );
		}

		if ( WC()->customer ) {
			WC()->customer->set_props(
				array(
					'billing_country'   => $bill_country ? $bill_country : null,
					'billing_state'     => $bill_state,
					'billing_postcode'  => $bill_postcode,
					'billing_city'      => $bill_city,
					'billing_address_1' => $bill_address,
					'billing_address_2' => $bill_address2,
					'shipping_country'   => $ship_country ? $ship_country : null,
					'shipping_state'     => $ship_state,
					'shipping_postcode'  => $ship_postcode,
					'shipping_city'      => $ship_city,
					'shipping_address_1' => $ship_address,
					'shipping_address_2' => $ship_address2,
				)
			);

			$has_full = ( $ship_country && $ship_address && ( $ship_postcode || $ship_city ) );
			WC()->customer->set_calculated_shipping( $has_full );
			WC()->customer->save();
		}

		// Recalculate packages against the newly chosen rates.
		WC()->shipping()->reset_shipping();
		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();
	}

	/**
	 * Update customer address / shipping choice and return fragments.
	 */
	public function handle_update_checkout() {
		$this->verify();

		if ( ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'Cart unavailable.', 'shopify-style-checkout' ) ) );
		}

		wc_maybe_define_constant( 'WOOCOMMERCE_CHECKOUT', true );

		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		/**
		 * Mirror core hook so shipping/tax plugins can react.
		 *
		 * @param string $post_data Serialized-ish payload.
		 */
		do_action( 'woocommerce_checkout_update_order_review', http_build_query( $posted ) );

		$this->apply_posted_checkout_data( $posted );

		$fragments = $this->build_fragments();

		wp_send_json_success(
			array(
				'shipping_html' => $fragments['ssc_shipping_html'],
				'summary_html'  => $fragments['ssc_summary_html'],
				'mobile_total'  => $fragments['ssc_mobile_total'],
				'totals'        => $fragments['ssc_totals'],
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
		$fragments = $this->build_fragments();

		wp_send_json_success(
			array(
				'message'      => __( 'Coupon applied.', 'shopify-style-checkout' ),
				'summary_html' => $fragments['ssc_summary_html'],
				'mobile_total' => $fragments['ssc_mobile_total'],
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

		$fragments = $this->build_fragments();

		wp_send_json_success(
			array(
				'summary_html' => $fragments['ssc_summary_html'],
				'mobile_total' => $fragments['ssc_mobile_total'],
			)
		);
	}

	/**
	 * Remove a cart line item from the order summary.
	 */
	public function handle_remove_item() {
		$this->verify();

		if ( ! SSC_Settings::instance()->get( 'allow_remove_items', 1 ) ) {
			wp_send_json_error( array( 'message' => __( 'Removing items is disabled.', 'shopify-style-checkout' ) ) );
		}

		$key = isset( $_POST['cart_key'] ) ? wc_clean( wp_unslash( $_POST['cart_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $key || ! WC()->cart || ! isset( WC()->cart->get_cart()[ $key ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Item could not be removed.', 'shopify-style-checkout' ) ) );
		}

		WC()->cart->remove_cart_item( $key );
		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();

		if ( WC()->cart->is_empty() ) {
			wp_send_json_success(
				array(
					'empty'    => true,
					'cart_url' => wc_get_cart_url(),
				)
			);
		}

		$fragments = $this->build_fragments();

		wp_send_json_success(
			array(
				'empty'         => false,
				'summary_html'  => $fragments['ssc_summary_html'],
				'shipping_html' => $fragments['ssc_shipping_html'],
				'mobile_total'  => $fragments['ssc_mobile_total'],
			)
		);
	}
}