<?php
/**
 * Full-page Shopify-style checkout document.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

$settings     = SSC_Settings::instance();
$logo_url     = $settings->get_logo_url();
$logo_width   = absint( $settings->get( 'logo_max_width', 235 ) );
$store_name   = $settings->get_store_name();
$accent       = $settings->get( 'accent_color', '#005BD1' );
$checkout     = WC()->checkout();
$cart_url     = wc_get_cart_url();
$countries    = SSC_Checkout::get_countries();
$default_cc   = SSC_Checkout::get_value( 'shipping_country' );
if ( ! $default_cc ) {
	$default_cc = SSC_Checkout::get_value( 'billing_country' );
}
if ( ! $default_cc ) {
	$default_cc = WC()->countries->get_base_country();
}

$footer_links = SSC_Checkout::get_footer_links();
$summary_data = SSC_Checkout::get_order_summary_data();

$css_url      = SSC_PLUGIN_URL . 'assets/css/checkout.css';
$js_url       = SSC_PLUGIN_URL . 'assets/js/checkout.js';
$ssc_css_path = SSC_PLUGIN_DIR . 'assets/css/checkout.css';
$ssc_js_path  = SSC_PLUGIN_DIR . 'assets/js/checkout.js';

// Payment gateway scripts (Stripe, PayPal, etc.).
$gateways = WC()->payment_gateways()->get_available_payment_gateways();
foreach ( $gateways as $gateway ) {
	if ( is_callable( array( $gateway, 'payment_scripts' ) ) ) {
		$gateway->payment_scripts();
	}
}

wp_enqueue_script( 'jquery' );
wp_enqueue_script( 'wc-checkout' );
wp_enqueue_script( 'woocommerce' );
wp_enqueue_script( 'wc-country-select' );
wp_enqueue_script( 'wc-address-i18n' );

// Admin bar for logged-in users (store owners debugging checkout).
$ssc_show_admin_bar = is_user_logged_in() && is_admin_bar_showing();
if ( $ssc_show_admin_bar ) {
	wp_enqueue_style( 'admin-bar' );
	wp_enqueue_script( 'admin-bar' );
	if ( function_exists( '_wp_admin_bar_init' ) ) {
		_wp_admin_bar_init();
	}
}

$body_classes = array( 'ssc-checkout-body', 'woocommerce-checkout' );
if ( $ssc_show_admin_bar ) {
	$body_classes[] = 'admin-bar';
}

// Print queued scripts into our isolated document later via do_action fragments.
?><!DOCTYPE html>
<html <?php language_attributes(); ?> class="ssc-html<?php echo $ssc_show_admin_bar ? ' admin-bar' : ''; ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0, height=device-height" />
	<meta name="robots" content="noindex, nofollow" />
	<title><?php echo esc_html( sprintf( /* translators: %s store name */ __( 'Checkout - %s', 'shopify-style-checkout' ), $store_name ) ); ?></title>
	<style id="ssc-vars">
		:root {
			--ssc-accent: <?php echo esc_html( $accent ? $accent : '#005BD1' ); ?>;
			--ssc-accent-hover: #004db3;
			--ssc-bg: #ffffff;
			--ssc-bg-summary: #fafafa;
			--ssc-bg-subdued: #f5f5f5;
			--ssc-border: #dedede;
			--ssc-border-strong: #d0d0d0;
			--ssc-text: #000000;
			--ssc-text-subdued: rgba(0, 0, 0, 0.56);
			--ssc-radius: 5px;
			--ssc-radius-lg: 8px;
			--ssc-font: "Helvetica Neue", Helvetica, Arial, sans-serif;
			--ssc-logo-max: <?php echo esc_html( (string) $logo_width ); ?>px;
		}
	</style>
	<?php
	// Do NOT load woocommerce-general / layout — they break floating labels and the grid.
	// Print gateway styles (PayPal Payment Plugins, Stripe, etc.) then our CSS on top.
	$ssc_style_handles = array( 'select2', 'admin-bar', 'dashicons', 'wc-ppcp-style', 'wc-ppcp-checkout-css', 'wc-ppcp-advanced-card-css', 'ppcp-checkout', 'ppcp-advanced-card' );
	$wp_styles         = wp_styles();
	foreach ( $wp_styles->queue as $handle ) {
		if ( preg_match( '/ppcp|paypal|stripe|payment|admin-bar|dashicons/i', $handle ) ) {
			$ssc_style_handles[] = $handle;
		}
	}
	$ssc_style_handles = array_unique( $ssc_style_handles );
	foreach ( $ssc_style_handles as $handle ) {
		if ( wp_style_is( $handle, 'registered' ) || wp_style_is( $handle, 'enqueued' ) ) {
			wp_print_styles( $handle );
		}
	}

	// Inline checkout CSS (once) so it cannot 404. Avoid reprinting after PPCP mounts iframes.
	if ( is_readable( $ssc_css_path ) ) {
		echo '<style id="ssc-checkout-css">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo file_get_contents( $ssc_css_path ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		echo "\n</style>\n";
	} else {
		echo '<link rel="stylesheet" href="' . esc_url( $css_url ) . '?ver=' . esc_attr( SSC_VERSION ) . '" />';
	}

	if ( $ssc_show_admin_bar ) {
		echo '<style id="ssc-admin-bar-offset">html.admin-bar{margin-top:32px !important}@media screen and (max-width:782px){html.admin-bar{margin-top:46px !important}}</style>';
	}
	?>
	<?php do_action( 'ssc_checkout_head' ); ?>
</head>
<body class="<?php echo esc_attr( implode( ' ', $body_classes ) ); ?>">
<?php
if ( $ssc_show_admin_bar && function_exists( 'wp_admin_bar_render' ) ) {
	wp_admin_bar_render();
}
?>
<div class="ssc-shell" id="ssc-shell">
	<header class="ssc-header">
		<div class="ssc-header-inner">
			<a class="ssc-logo-link" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php if ( $logo_url ) : ?>
					<img class="ssc-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $store_name ); ?>" />
				<?php else : ?>
					<span class="ssc-logo-text"><?php echo esc_html( $store_name ); ?></span>
				<?php endif; ?>
			</a>
			<a class="ssc-cart-link" href="<?php echo esc_url( $cart_url ); ?>" aria-label="<?php esc_attr_e( 'Cart', 'shopify-style-checkout' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
					<path d="M6 7h15l-1.5 9h-12z" />
					<path d="M6 7 5 3H2" />
					<circle cx="9" cy="20" r="1.25" />
					<circle cx="18" cy="20" r="1.25" />
				</svg>
			</a>
		</div>
	</header>

	<button type="button" class="ssc-mobile-summary-toggle" id="ssc-mobile-summary-toggle" aria-expanded="false" aria-controls="ssc-mobile-summary">
		<span class="ssc-mobile-summary-toggle-left">
			<span class="ssc-mobile-summary-label"><?php esc_html_e( 'Order summary', 'shopify-style-checkout' ); ?></span>
			<svg class="ssc-chevron" width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.4"/></svg>
		</span>
		<span class="ssc-mobile-summary-total" id="ssc-mobile-summary-total"><?php echo wp_kses_post( $summary_data['total_html'] ); ?></span>
	</button>
	<div class="ssc-mobile-summary" id="ssc-mobile-summary" hidden>
		<div class="ssc-mobile-summary-inner">
			<?php
			$ssc_summary_id = 'ssc-order-summary-mobile';
			include SSC_PLUGIN_DIR . 'templates/partials/order-summary.php';
			?>
		</div>
	</div>

	<div class="ssc-content">
		<main class="ssc-main">
			<div class="ssc-main-inner">
				<div id="ssc-notices" class="ssc-notices" aria-live="polite"></div>

				<?php if ( $settings->get( 'show_custom_notice' ) && $settings->get( 'custom_notice_text' ) ) : ?>
					<section class="ssc-notice-box">
						<div class="ssc-notice-title">
							<svg class="ssc-warning-icon" width="18" height="18" viewBox="0 0 20 20" aria-hidden="true"><path fill="#B98900" d="M10 1.5 18.5 17h-17L10 1.5Zm0 5.2c-.5 0-.8.4-.8.9v4.1c0 .5.3.9.8.9s.8-.4.8-.9V7.6c0-.5-.3-.9-.8-.9Zm0 8.3a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z"/></svg>
							<?php echo esc_html( $settings->get( 'custom_notice_title' ) ); ?>
						</div>
						<label class="ssc-checkbox">
							<input type="checkbox" name="ssc_custom_notice_ack" id="ssc_custom_notice_ack" value="1" />
							<span><?php echo wp_kses_post( $settings->get( 'custom_notice_text' ) ); ?></span>
						</label>
					</section>
				<?php endif; ?>

				<?php if ( $settings->get( 'show_express' ) ) : ?>
					<?php
					/**
					 * Express wallets (PayPal, Apple Pay via Stripe, etc.).
					 */
					ob_start();
					do_action( 'ssc_express_checkout' );
					$express = trim( ob_get_clean() );

					// Prefer dedicated express hooks from popular gateways when present.
					if ( ! $express ) {
						ob_start();
						do_action( 'woocommerce_review_order_before_payment' );
						$express = trim( ob_get_clean() );
					}
					?>
					<section class="ssc-express<?php echo $express ? '' : ' ssc-express-empty'; ?>" id="ssc-express" <?php echo $express ? '' : 'hidden'; ?>>
						<h2 class="ssc-express-title"><?php esc_html_e( 'Express checkout', 'shopify-style-checkout' ); ?></h2>
						<div class="ssc-express-buttons" id="ssc-express-buttons">
							<?php echo $express; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
						<div class="ssc-or"><span><?php esc_html_e( 'OR', 'shopify-style-checkout' ); ?></span></div>
					</section>
				<?php endif; ?>

				<form name="checkout" method="post" class="checkout woocommerce-checkout ssc-form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" id="ssc-checkout-form">

					<section class="ssc-section ssc-contact">
						<div class="ssc-section-head">
							<h2 class="ssc-section-title"><?php esc_html_e( 'Contact', 'shopify-style-checkout' ); ?></h2>
							<?php if ( ! is_user_logged_in() ) : ?>
								<a class="ssc-link" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php esc_html_e( 'Sign in', 'shopify-style-checkout' ); ?></a>
							<?php endif; ?>
						</div>
						<div class="ssc-field">
							<div class="ssc-floating">
								<input type="email" class="ssc-input" name="billing_email" id="billing_email" autocomplete="email" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_email' ) ); ?>" placeholder=" " required />
								<span class="ssc-field-icon ssc-help" title="<?php esc_attr_e( 'Order updates will be sent to this email.', 'shopify-style-checkout' ); ?>">?</span>
								<label for="billing_email"><?php esc_html_e( 'Email', 'shopify-style-checkout' ); ?></label>
							</div>
						</div>
						<?php if ( $settings->get( 'show_marketing_optin' ) ) : ?>
							<label class="ssc-checkbox">
								<input type="checkbox" name="ssc_marketing_optin" value="1" checked />
								<span><?php esc_html_e( 'Email me with news and offers', 'shopify-style-checkout' ); ?></span>
							</label>
						<?php endif; ?>
					</section>

					<section class="ssc-section ssc-delivery">
						<h2 class="ssc-section-title"><?php esc_html_e( 'Delivery', 'shopify-style-checkout' ); ?></h2>

						<div class="ssc-field">
							<div class="ssc-floating ssc-select-wrap">
								<select class="ssc-input ssc-select" name="shipping_country" id="shipping_country" autocomplete="shipping country" required>
									<?php foreach ( $countries as $code => $label ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $default_cc, $code ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<label for="shipping_country"><?php esc_html_e( 'Country/Region', 'shopify-style-checkout' ); ?></label>
							</div>
						</div>

						<div class="ssc-field-row">
							<div class="ssc-field">
								<div class="ssc-floating">
									<input type="text" class="ssc-input" name="shipping_first_name" id="shipping_first_name" autocomplete="shipping given-name" value="<?php echo esc_attr( SSC_Checkout::get_value( 'shipping_first_name' ) ?: SSC_Checkout::get_value( 'billing_first_name' ) ); ?>" placeholder=" " required />
									<label for="shipping_first_name"><?php esc_html_e( 'First name', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>
							<div class="ssc-field">
								<div class="ssc-floating">
									<input type="text" class="ssc-input" name="shipping_last_name" id="shipping_last_name" autocomplete="shipping family-name" value="<?php echo esc_attr( SSC_Checkout::get_value( 'shipping_last_name' ) ?: SSC_Checkout::get_value( 'billing_last_name' ) ); ?>" placeholder=" " required />
									<label for="shipping_last_name"><?php esc_html_e( 'Last name', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>
						</div>

						<div class="ssc-field">
							<div class="ssc-floating">
								<input type="text" class="ssc-input" name="shipping_company" id="shipping_company" autocomplete="shipping organization" value="<?php echo esc_attr( SSC_Checkout::get_value( 'shipping_company' ) ); ?>" placeholder=" " />
								<label for="shipping_company"><?php esc_html_e( 'Company (optional)', 'shopify-style-checkout' ); ?></label>
							</div>
						</div>

						<div class="ssc-field">
							<div class="ssc-floating">
								<input type="text" class="ssc-input" name="shipping_address_1" id="shipping_address_1" autocomplete="shipping address-line1" value="<?php echo esc_attr( SSC_Checkout::get_value( 'shipping_address_1' ) ?: SSC_Checkout::get_value( 'billing_address_1' ) ); ?>" placeholder=" " required />
								<span class="ssc-field-icon" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="7" cy="7" r="4.25" stroke="currentColor" stroke-width="1.4"/><path d="M10.2 10.2 13 13" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
								</span>
								<label for="shipping_address_1"><?php esc_html_e( 'Address', 'shopify-style-checkout' ); ?></label>
							</div>
						</div>

						<div class="ssc-field">
							<div class="ssc-floating">
								<input type="text" class="ssc-input" name="shipping_address_2" id="shipping_address_2" autocomplete="shipping address-line2" value="<?php echo esc_attr( SSC_Checkout::get_value( 'shipping_address_2' ) ); ?>" placeholder=" " />
								<label for="shipping_address_2"><?php esc_html_e( 'Apartment, suite, etc. (optional)', 'shopify-style-checkout' ); ?></label>
							</div>
						</div>

						<?php
						$states    = WC()->countries->get_states( $default_cc );
						$state_val = SSC_Checkout::get_value( 'shipping_state' ) ?: SSC_Checkout::get_value( 'billing_state' );
						$has_states = is_array( $states ) && ! empty( $states );
						?>
						<div class="ssc-field-row ssc-city-row <?php echo $has_states ? 'has-state' : 'no-state'; ?>" id="ssc-city-row">
							<div class="ssc-field">
								<div class="ssc-floating">
									<input type="text" class="ssc-input" name="shipping_city" id="shipping_city" autocomplete="shipping address-level2" value="<?php echo esc_attr( SSC_Checkout::get_value( 'shipping_city' ) ?: SSC_Checkout::get_value( 'billing_city' ) ); ?>" placeholder=" " required />
									<label for="shipping_city"><?php esc_html_e( 'City', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>
							<div class="ssc-field ssc-field-state" id="ssc-shipping-state-field" <?php echo $has_states ? '' : 'hidden'; ?>>
								<div class="ssc-floating ssc-select-wrap" id="ssc-shipping-state-wrap">
									<?php if ( $has_states ) : ?>
										<select class="ssc-input ssc-select" name="shipping_state" id="shipping_state" autocomplete="shipping address-level1">
											<option value=""><?php esc_html_e( 'State / Province', 'shopify-style-checkout' ); ?></option>
											<?php foreach ( $states as $code => $label ) : ?>
												<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $state_val, $code ); ?>><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
										<label for="shipping_state"><?php esc_html_e( 'State / Province', 'shopify-style-checkout' ); ?></label>
									<?php else : ?>
										<input type="hidden" name="shipping_state" id="shipping_state" value="" />
									<?php endif; ?>
								</div>
							</div>
							<div class="ssc-field">
								<div class="ssc-floating">
									<input type="text" class="ssc-input" name="shipping_postcode" id="shipping_postcode" autocomplete="shipping postal-code" value="<?php echo esc_attr( SSC_Checkout::get_value( 'shipping_postcode' ) ?: SSC_Checkout::get_value( 'billing_postcode' ) ); ?>" placeholder=" " required />
									<label for="shipping_postcode"><?php esc_html_e( 'Postcode', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>
						</div>

						<div class="ssc-field">
							<div class="ssc-floating">
								<input type="tel" class="ssc-input" name="billing_phone" id="billing_phone" autocomplete="tel" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_phone' ) ); ?>" placeholder=" " />
								<span class="ssc-field-icon ssc-help" title="<?php esc_attr_e( 'In case we need to contact you about your order.', 'shopify-style-checkout' ); ?>">?</span>
								<label for="billing_phone"><?php esc_html_e( 'Phone', 'shopify-style-checkout' ); ?></label>
							</div>
						</div>

						<label class="ssc-checkbox" for="ssc_use_different_billing">
							<input type="checkbox" name="ssc_use_different_billing" id="ssc_use_different_billing" value="1" />
							<span><?php esc_html_e( 'Use different billing address', 'shopify-style-checkout' ); ?></span>
						</label>

						<!-- WC expects ship_to_different_address when shipping fields are used. -->
						<input type="hidden" name="ship_to_different_address" id="ship_to_different_address" value="1" />

						<div class="ssc-billing-fields" id="ssc-billing-fields" hidden>
							<h3 class="ssc-subsection-title"><?php esc_html_e( 'Billing address', 'shopify-style-checkout' ); ?></h3>

							<div class="ssc-field">
								<div class="ssc-floating ssc-select-wrap">
									<select class="ssc-input ssc-select" name="billing_country" id="billing_country" autocomplete="billing country">
										<?php foreach ( $countries as $code => $label ) : ?>
											<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $default_cc, $code ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
									<label for="billing_country"><?php esc_html_e( 'Country/Region', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>

							<div class="ssc-field-row">
								<div class="ssc-field">
									<div class="ssc-floating">
										<input type="text" class="ssc-input" name="billing_first_name" id="billing_first_name" autocomplete="billing given-name" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_first_name' ) ); ?>" placeholder=" " />
										<label for="billing_first_name"><?php esc_html_e( 'First name', 'shopify-style-checkout' ); ?></label>
									</div>
								</div>
								<div class="ssc-field">
									<div class="ssc-floating">
										<input type="text" class="ssc-input" name="billing_last_name" id="billing_last_name" autocomplete="billing family-name" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_last_name' ) ); ?>" placeholder=" " />
										<label for="billing_last_name"><?php esc_html_e( 'Last name', 'shopify-style-checkout' ); ?></label>
									</div>
								</div>
							</div>

							<div class="ssc-field">
								<div class="ssc-floating">
									<input type="text" class="ssc-input" name="billing_company" id="billing_company" autocomplete="billing organization" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_company' ) ); ?>" placeholder=" " />
									<label for="billing_company"><?php esc_html_e( 'Company (optional)', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>

							<div class="ssc-field">
								<div class="ssc-floating">
									<input type="text" class="ssc-input" name="billing_address_1" id="billing_address_1" autocomplete="billing address-line1" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_address_1' ) ); ?>" placeholder=" " />
									<span class="ssc-field-icon" aria-hidden="true">
										<svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="7" cy="7" r="4.25" stroke="currentColor" stroke-width="1.4"/><path d="M10.2 10.2 13 13" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
									</span>
									<label for="billing_address_1"><?php esc_html_e( 'Address', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>

							<div class="ssc-field">
								<div class="ssc-floating">
									<input type="text" class="ssc-input" name="billing_address_2" id="billing_address_2" autocomplete="billing address-line2" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_address_2' ) ); ?>" placeholder=" " />
									<label for="billing_address_2"><?php esc_html_e( 'Apartment, suite, etc. (optional)', 'shopify-style-checkout' ); ?></label>
								</div>
							</div>

							<div class="ssc-field-row ssc-city-row <?php echo $has_states ? 'has-state' : 'no-state'; ?>" id="ssc-billing-city-row">
								<div class="ssc-field">
									<div class="ssc-floating">
										<input type="text" class="ssc-input" name="billing_city" id="billing_city" autocomplete="billing address-level2" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_city' ) ); ?>" placeholder=" " />
										<label for="billing_city"><?php esc_html_e( 'City', 'shopify-style-checkout' ); ?></label>
									</div>
								</div>
								<div class="ssc-field ssc-field-state" id="ssc-billing-state-field" <?php echo $has_states ? '' : 'hidden'; ?>>
									<div class="ssc-floating ssc-select-wrap" id="ssc-billing-state-wrap">
										<?php if ( $has_states ) : ?>
											<select class="ssc-input ssc-select" name="billing_state" id="billing_state" autocomplete="billing address-level1">
												<option value=""><?php esc_html_e( 'State / Province', 'shopify-style-checkout' ); ?></option>
												<?php foreach ( $states as $code => $label ) : ?>
													<option value="<?php echo esc_attr( $code ); ?>" <?php selected( SSC_Checkout::get_value( 'billing_state' ), $code ); ?>><?php echo esc_html( $label ); ?></option>
												<?php endforeach; ?>
											</select>
											<label for="billing_state"><?php esc_html_e( 'State / Province', 'shopify-style-checkout' ); ?></label>
										<?php else : ?>
											<input type="hidden" name="billing_state" id="billing_state" value="" />
										<?php endif; ?>
									</div>
								</div>
								<div class="ssc-field">
									<div class="ssc-floating">
										<input type="text" class="ssc-input" name="billing_postcode" id="billing_postcode" autocomplete="billing postal-code" value="<?php echo esc_attr( SSC_Checkout::get_value( 'billing_postcode' ) ); ?>" placeholder=" " />
										<label for="billing_postcode"><?php esc_html_e( 'Postcode', 'shopify-style-checkout' ); ?></label>
									</div>
								</div>
							</div>
						</div>
					</section>

					<section class="ssc-section ssc-shipping-method-section">
						<h2 class="ssc-section-title"><?php esc_html_e( 'Shipping method', 'shopify-style-checkout' ); ?></h2>
						<?php include SSC_PLUGIN_DIR . 'templates/partials/shipping-methods.php'; ?>
					</section>

					<section class="ssc-section ssc-payment-section">
						<h2 class="ssc-section-title"><?php esc_html_e( 'Payment', 'shopify-style-checkout' ); ?></h2>
						<p class="ssc-section-sub"><?php esc_html_e( 'All transactions are secure and encrypted.', 'shopify-style-checkout' ); ?></p>
						<?php
						/**
						 * Payment plugin mount point.
						 * Gateways (Stripe, PayPal, etc.) render their own fields / iframes here.
						 */
						include SSC_PLUGIN_DIR . 'templates/partials/payment-methods.php';
						?>
					</section>

					<?php wp_nonce_field( 'woocommerce-process_checkout', 'woocommerce-process-checkout-nonce' ); ?>
					<input type="hidden" name="woocommerce_checkout_place_order" value="1" />

					<button type="submit" class="ssc-btn ssc-btn-primary ssc-pay-btn" id="ssc-place-order" name="woocommerce_checkout_place_order" value="<?php esc_attr_e( 'Pay now', 'shopify-style-checkout' ); ?>">
						<?php esc_html_e( 'Pay now', 'shopify-style-checkout' ); ?>
					</button>
				</form>

				<footer class="ssc-footer">
					<ul class="ssc-footer-links">
						<?php foreach ( $footer_links as $link ) : ?>
							<li><a href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</footer>
			</div>
		</main>

		<aside class="ssc-sidebar" aria-label="<?php esc_attr_e( 'Order summary', 'shopify-style-checkout' ); ?>">
			<div class="ssc-sidebar-inner">
				<?php
				$ssc_summary_id = 'ssc-order-summary-desktop';
				include SSC_PLUGIN_DIR . 'templates/partials/order-summary.php';
				?>
			</div>
		</aside>
	</div>
</div>

<script>
window.sscCheckout = <?php
$states_map = array();
foreach ( array_keys( $countries ) as $cc ) {
	$st = WC()->countries->get_states( $cc );
	$states_map[ $cc ] = ( is_array( $st ) && ! empty( $st ) ) ? $st : new stdClass();
}
echo wp_json_encode(
	array(
		'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
		'wcAjaxUrl'            => WC_AJAX::get_endpoint( '%%endpoint%%' ),
		'security'             => wp_create_nonce( 'ssc-checkout' ),
		'updateOrderReviewNonce' => wp_create_nonce( 'update-order-review' ),
		'checkoutUrl'          => wc_get_checkout_url(),
		'states'               => $states_map,
		'i18n'                 => array(
			'processing'   => __( 'Processing…', 'shopify-style-checkout' ),
			'payNow'       => __( 'Pay now', 'shopify-style-checkout' ),
			'couponEmpty'  => __( 'Please enter a gift card or coupon code.', 'shopify-style-checkout' ),
			'genericError' => __( 'Something went wrong. Please try again.', 'shopify-style-checkout' ),
			'stateLabel'   => __( 'State / Province', 'shopify-style-checkout' ),
		),
	)
);
?>;
</script>
<script src="<?php echo esc_url( includes_url( 'js/jquery/jquery.min.js' ) ); ?>"></script>
<?php
// Print ALL enqueued scripts (WC + Payment Plugins PPCP + admin-bar, etc.).
$wp_scripts = wp_scripts();
$printed    = array();
$priority   = array( 'jquery', 'underscore', 'jquery-blockui', 'js-cookie', 'woocommerce', 'wc-country-select', 'wc-address-i18n', 'wc-checkout', 'selectWoo', 'select2' );
foreach ( array_merge( $priority, $wp_scripts->queue ) as $handle ) {
	if ( isset( $printed[ $handle ] ) || ! isset( $wp_scripts->registered[ $handle ] ) ) {
		continue;
	}
	wp_print_scripts( $handle );
	$printed[ $handle ] = true;
}

// Prints localized PPCP asset data (wcPPCP / ppcp_card_data) and remaining footers.
do_action( 'wp_print_footer_scripts' );

if ( is_readable( $ssc_js_path ) ) {
	echo '<script id="ssc-checkout-js">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo file_get_contents( $ssc_js_path ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	echo "\n</script>\n";
} else {
	echo '<script src="' . esc_url( $js_url ) . '?ver=' . esc_attr( SSC_VERSION ) . '"></script>';
}
?>
</body>
</html>