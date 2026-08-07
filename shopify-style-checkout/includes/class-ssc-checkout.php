<?php
/**
 * Front-end checkout takeover (classic + block/FSE).
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SSC_Checkout
 */
class SSC_Checkout {

	/**
	 * Singleton.
	 *
	 * @var SSC_Checkout|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return SSC_Checkout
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
		if ( ! SSC_Settings::instance()->get( 'enabled', 1 ) ) {
			return;
		}

		// Full-page takeover works for shortcode pages and block/FSE checkout.
		add_action( 'template_redirect', array( $this, 'maybe_render_checkout' ), 1 );

		// Prefer classic checkout shortcode under the hood when themes use blocks.
		add_action( 'wp', array( $this, 'disable_block_checkout_preferences' ), 1 );

		// Hide theme chrome if something still renders inside the theme.
		add_filter( 'show_admin_bar', array( $this, 'maybe_hide_admin_bar' ) );

		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_checkout_meta' ), 10, 2 );
	}

	/**
	 * Persist marketing / notice acknowledgements on the order.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $data     Posted data.
	 */
	public function save_checkout_meta( $order_id, $data = array() ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order ) {
			return;
		}

		if ( ! empty( $_POST['ssc_marketing_optin'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order->update_meta_data( '_ssc_marketing_optin', 'yes' );
		}
		if ( ! empty( $_POST['ssc_sms_optin'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order->update_meta_data( '_ssc_sms_optin', 'yes' );
		}
		if ( ! empty( $_POST['ssc_custom_notice_ack'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order->update_meta_data( '_ssc_custom_notice_ack', 'yes' );
		}

		$order->save();
	}

	/**
	 * Whether we should take over this request.
	 *
	 * @return bool
	 */
	public function should_takeover() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		// Never hijack WooCommerce AJAX (checkout submit, update_order_review, etc.).
		if ( isset( $_GET['wc-ajax'] ) || isset( $_REQUEST['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		if ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT && wp_doing_cron() ) {
			return false;
		}

		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return false;
		}

		if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) ) {
			return false;
		}

		if ( ! SSC_Settings::instance()->get( 'enabled', 1 ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Softly discourage block checkout so WC uses classic field APIs.
	 */
	public function disable_block_checkout_preferences() {
		if ( ! $this->should_takeover() ) {
			return;
		}

		// Some WC versions expose cart/checkout block preference helpers.
		add_filter( 'woocommerce_checkout_block_enabled', '__return_false', 100 );
		add_filter( 'woocommerce_cart_block_enabled', '__return_false', 100 );
	}

	/**
	 * Hide WP admin bar on the isolated checkout page.
	 *
	 * @param bool $show Current.
	 * @return bool
	 */
	public function maybe_hide_admin_bar( $show ) {
		if ( $this->should_takeover() ) {
			return false;
		}
		return $show;
	}

	/**
	 * Render the full Shopify-style checkout document and exit.
	 */
	public function maybe_render_checkout() {
		if ( ! $this->should_takeover() ) {
			return;
		}

		// Empty cart → let WooCommerce redirect / show empty message via standard flow.
		if ( WC()->cart && WC()->cart->is_empty() && ! is_customize_preview() ) {
			return;
		}

		nocache_headers();
		status_header( 200 );

		// Ensure checkout packages / shipping are calculated.
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}

		include SSC_PLUGIN_DIR . 'templates/checkout.php';
		exit;
	}

	/**
	 * Checkout field values helper.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	public static function get_value( $key ) {
		$checkout = WC()->checkout();
		$value    = $checkout->get_value( $key );
		return null === $value ? '' : (string) $value;
	}

	/**
	 * Country options for select.
	 *
	 * @return array
	 */
	public static function get_countries() {
		$countries = WC()->countries->get_shipping_countries();
		if ( empty( $countries ) ) {
			$countries = WC()->countries->get_allowed_countries();
		}
		return $countries;
	}

	/**
	 * Available shipping packages / rates.
	 *
	 * @return array
	 */
	public static function get_shipping_packages() {
		$packages = WC()->shipping()->get_packages();
		return is_array( $packages ) ? $packages : array();
	}

	/**
	 * Order summary fragments.
	 *
	 * @return array
	 */
	public static function get_order_summary_data() {
		$cart = WC()->cart;
		$tax_total = $cart->get_taxes_total( true, true );

		return array(
			'subtotal_html'  => $cart->get_cart_subtotal(),
			'shipping_html'  => self::get_shipping_total_html(),
			'discount_html'  => $cart->get_discount_total() > 0 ? wc_price( $cart->get_discount_total() ) : '',
			'tax_html'       => $tax_total > 0 ? wc_price( $tax_total ) : '',
			'total_html'     => $cart->get_total(),
			'total_raw'      => (float) $cart->get_total( 'edit' ),
			'currency'       => get_woocommerce_currency(),
			'item_count'     => $cart->get_cart_contents_count(),
		);
	}

	/**
	 * Shipping line display.
	 *
	 * @return string
	 */
	public static function get_shipping_total_html() {
		$cart = WC()->cart;
		if ( ! $cart->needs_shipping() ) {
			return esc_html__( 'Free', 'shopify-style-checkout' );
		}

		$packages = WC()->shipping()->get_packages();
		$chosen   = WC()->session ? WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		$has_rate = false;
		$rate_cost = null;

		foreach ( $packages as $i => $package ) {
			if ( empty( $package['rates'] ) || ! is_array( $package['rates'] ) ) {
				continue;
			}
			$has_rate = true;
			$rate_id  = isset( $chosen[ $i ] ) ? $chosen[ $i ] : '';
			if ( $rate_id && isset( $package['rates'][ $rate_id ] ) ) {
				$rate = $package['rates'][ $rate_id ];
				$rate_cost = (float) $rate->get_cost() + (float) $rate->get_shipping_tax();
				break;
			}
			// Fall back to first available rate cost if none chosen yet.
			if ( null === $rate_cost ) {
				$rate = reset( $package['rates'] );
				if ( $rate ) {
					$rate_cost = (float) $rate->get_cost() + (float) $rate->get_shipping_tax();
				}
			}
		}

		if ( ! $has_rate ) {
			return '<span class="ssc-shipping-pending">' . esc_html__( 'Enter shipping address', 'shopify-style-checkout' ) . '</span>';
		}

		// Prefer cart totals after calculate_totals(); fall back to chosen rate cost.
		$shipping_total = (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
		if ( $shipping_total <= 0 && null !== $rate_cost ) {
			$shipping_total = $rate_cost;
		}

		if ( $shipping_total <= 0 ) {
			return esc_html__( 'Free', 'shopify-style-checkout' );
		}

		return wc_price( $shipping_total );
	}

	/**
	 * Policy / footer links.
	 *
	 * @return array
	 */
	public static function get_footer_links() {
		$links = array();

		$candidates = array(
			array(
				'label' => __( 'Refund policy', 'shopify-style-checkout' ),
				'slugs' => array( 'refund-policy', 'refunds', 'returns', 'return-policy' ),
			),
			array(
				'label' => __( 'Shipping', 'shopify-style-checkout' ),
				'slugs' => array( 'shipping', 'shipping-policy', 'delivery' ),
			),
			array(
				'label'  => __( 'Privacy policy', 'shopify-style-checkout' ),
				'option' => 'wp_page_for_privacy_policy',
				'slugs'  => array( 'privacy-policy', 'privacy' ),
			),
			array(
				'label'  => __( 'Terms of service', 'shopify-style-checkout' ),
				'option' => 'woocommerce_terms_page_id',
				'slugs'  => array( 'terms', 'terms-of-service', 'terms-and-conditions' ),
			),
			array(
				'label' => __( 'Contact', 'shopify-style-checkout' ),
				'slugs' => array( 'contact', 'contact-us' ),
			),
		);

		foreach ( $candidates as $item ) {
			$url = '';
			if ( ! empty( $item['option'] ) ) {
				$page_id = (int) get_option( $item['option'] );
				if ( $page_id ) {
					$url = get_permalink( $page_id );
				}
			}
			if ( ! $url && ! empty( $item['slugs'] ) ) {
				foreach ( $item['slugs'] as $slug ) {
					$page = get_page_by_path( $slug );
					if ( $page ) {
						$url = get_permalink( $page );
						break;
					}
				}
			}
			if ( $url ) {
				$links[] = array(
					'label' => $item['label'],
					'url'   => $url,
				);
			}
		}

		/**
		 * Filter footer policy links.
		 *
		 * @param array $links Links.
		 */
		return apply_filters( 'ssc_footer_links', $links );
	}
}