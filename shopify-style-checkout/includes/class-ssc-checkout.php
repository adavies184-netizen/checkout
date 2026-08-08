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

		// Payment Plugins for PayPal skips classic scripts on block-checkout pages.
		// Ensure the page is treated as shortcode checkout so PPCP card fields load.
		add_action( 'wp', array( $this, 'ensure_classic_checkout_context' ), 0 );

		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_checkout_meta' ), 10, 2 );
	}

	/**
	 * Make Payment Plugins / other gateways load classic checkout assets
	 * even when the WP page still contains a Checkout block.
	 *
	 * Payment Plugins PPCP only enqueues classic card fields when
	 * is_checkout_shortcode() is true — so we inject the shortcode into the
	 * in-memory post content. The filter alone is not enough (PPCP still
	 * early-returns on pure block checkout pages).
	 */
	public function ensure_classic_checkout_context() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
			return;
		}
		if ( ! SSC_Settings::instance()->get( 'enabled', 1 ) ) {
			return;
		}

		global $post;
		if ( $post instanceof \WP_Post && false === strpos( $post->post_content, '[woocommerce_checkout]' ) ) {
			$post->post_content .= "\n\n[woocommerce_checkout]";
		}

		// Force PPCP past its checkout-context gate.
		add_filter( 'wc_ppcp_checkout_scripts', '__return_true', 100 );

		// Some PPCP builds also gate on this.
		add_filter( 'wc_ppcp_is_checkout_page', '__return_true', 100 );

		// Ensure WooCommerce treats this request as classic checkout.
		if ( ! defined( 'WOOCOMMERCE_CHECKOUT' ) ) {
			define( 'WOOCOMMERCE_CHECKOUT', true );
		}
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
		if ( ! empty( $_POST['ssc_custom_notice_ack'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order->update_meta_data( '_ssc_custom_notice_ack', 'yes' );
		}
		if ( ! empty( $_POST['ssc_use_different_billing'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$order->update_meta_data( '_ssc_use_different_billing', 'yes' );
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

		// Critical: gateways (Payment Plugins for PayPal, etc.) enqueue on this hook.
		// Our isolated template never calls wp_head(), so fire it manually first.
		if ( ! did_action( 'wp_enqueue_scripts' ) ) {
			do_action( 'wp_enqueue_scripts' );
		}

		// Default to the cheapest available rate when none chosen yet.
		self::ensure_default_shipping_method();

		// Ensure checkout packages / shipping are calculated.
		if ( WC()->cart ) {
			WC()->cart->calculate_shipping();
			WC()->cart->calculate_totals();
		}

		include SSC_PLUGIN_DIR . 'templates/checkout.php';
		exit;
	}

	/**
	 * Prefer free shipping, otherwise the cheapest rate.
	 *
	 * @param array $rates Package rates.
	 * @return string Rate ID or empty.
	 */
	public static function pick_preferred_shipping_rate( $rates ) {
		if ( empty( $rates ) || ! is_array( $rates ) ) {
			return '';
		}

		$free_id       = '';
		$cheapest_id   = '';
		$cheapest_cost = null;

		foreach ( $rates as $rate_id => $rate ) {
			$cost = (float) $rate->get_cost() + (float) $rate->get_shipping_tax();
			if ( $cost <= 0 && ! $free_id ) {
				$free_id = (string) $rate_id;
			}
			if ( null === $cheapest_cost || $cost < $cheapest_cost ) {
				$cheapest_cost = $cost;
				$cheapest_id   = (string) $rate_id;
			}
		}

		return $free_id ? $free_id : $cheapest_id;
	}

	/**
	 * Pick the cheapest / free shipping rate when the session has no valid choice.
	 *
	 * @param bool $force_preferred When true, overwrite a paid choice if free exists.
	 */
	public static function ensure_default_shipping_method( $force_preferred = false ) {
		if ( ! WC()->cart || ! WC()->cart->needs_shipping() || ! WC()->session ) {
			return;
		}

		$packages = WC()->shipping()->get_packages();
		if ( empty( $packages ) ) {
			WC()->cart->calculate_shipping();
			$packages = WC()->shipping()->get_packages();
		}

		$chosen = WC()->session->get( 'chosen_shipping_methods', array() );
		if ( ! is_array( $chosen ) ) {
			$chosen = array();
		}

		// First visit / empty cart shipping choice → always prefer free/cheapest.
		$explicit = WC()->session->get( 'ssc_shipping_explicit', '' );
		if ( ! $explicit ) {
			$force_preferred = true;
		}

		$changed = false;
		foreach ( $packages as $i => $package ) {
			if ( empty( $package['rates'] ) || ! is_array( $package['rates'] ) ) {
				continue;
			}
			$current = isset( $chosen[ $i ] ) ? (string) $chosen[ $i ] : '';
			if ( $current && isset( $package['rates'][ $current ] ) && ! $force_preferred ) {
				continue;
			}

			$preferred = self::pick_preferred_shipping_rate( $package['rates'] );
			if ( ! $preferred ) {
				continue;
			}

			// If forcing preferred, only change when current is missing/invalid or more expensive.
			if ( $current && isset( $package['rates'][ $current ] ) && $force_preferred ) {
				$current_cost = (float) $package['rates'][ $current ]->get_cost() + (float) $package['rates'][ $current ]->get_shipping_tax();
				$pref_cost    = (float) $package['rates'][ $preferred ]->get_cost() + (float) $package['rates'][ $preferred ]->get_shipping_tax();
				if ( $current_cost <= $pref_cost ) {
					continue;
				}
			}

			if ( $preferred !== $current ) {
				$chosen[ $i ] = $preferred;
				$changed      = true;
			}
		}

		if ( $changed ) {
			WC()->session->set( 'chosen_shipping_methods', $chosen );
		}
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