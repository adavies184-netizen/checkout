<?php
/**
 * Shipping method chooser.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

$packages = WC()->shipping()->get_packages();
$chosen   = WC()->session ? WC()->session->get( 'chosen_shipping_methods', array() ) : array();
$has_any  = false;

foreach ( $packages as $package ) {
	if ( ! empty( $package['rates'] ) ) {
		$has_any = true;
		break;
	}
}

$customer = WC()->customer;
if ( $customer && $customer->get_shipping_country() && ( $customer->get_shipping_postcode() || $customer->get_shipping_city() ) ) {
	$address_ready = true;
} else {
	$address_ready = false;
}
?>
<div class="ssc-shipping-methods" id="ssc-shipping-methods">
	<?php if ( ! WC()->cart->needs_shipping() ) : ?>
		<div class="ssc-shipping-placeholder">
			<?php esc_html_e( 'No shipping required for this order.', 'shopify-style-checkout' ); ?>
		</div>
	<?php elseif ( ! $has_any ) : ?>
		<div class="ssc-shipping-placeholder">
			<?php
			if ( $address_ready ) {
				esc_html_e( 'No shipping methods available for your address.', 'shopify-style-checkout' );
			} else {
				esc_html_e( 'Enter your shipping address to view available shipping methods.', 'shopify-style-checkout' );
			}
			?>
		</div>
	<?php else : ?>
		<div class="ssc-choice-list" role="radiogroup" aria-label="<?php esc_attr_e( 'Shipping method', 'shopify-style-checkout' ); ?>">
			<?php
			foreach ( $packages as $i => $package ) :
				$rates     = $package['rates'];
				$chosen_id = isset( $chosen[ $i ] ) ? $chosen[ $i ] : '';
				if ( ! $chosen_id || ! isset( $rates[ $chosen_id ] ) ) {
					// Default to cheapest (usually Free Shipping).
					$cheapest_id   = '';
					$cheapest_cost = null;
					foreach ( $rates as $rate_id => $rate ) {
						$cost = (float) $rate->get_cost() + (float) $rate->get_shipping_tax();
						if ( null === $cheapest_cost || $cost < $cheapest_cost ) {
							$cheapest_cost = $cost;
							$cheapest_id   = $rate_id;
						}
					}
					$chosen_id = $cheapest_id;
				}
				foreach ( $rates as $rate_id => $rate ) :
					$checked = checked( $chosen_id, $rate_id, false );
					$cost    = (float) $rate->get_cost() + (float) $rate->get_shipping_tax();
					?>
					<label class="ssc-choice <?php echo $chosen_id === $rate_id ? 'is-selected' : ''; ?>">
						<span class="ssc-choice-control">
							<input
								type="radio"
								name="shipping_method[<?php echo esc_attr( $i ); ?>]"
								value="<?php echo esc_attr( $rate_id ); ?>"
								class="ssc-shipping-method"
								<?php echo $checked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							/>
							<span class="ssc-radio-ui" aria-hidden="true"></span>
						</span>
						<span class="ssc-choice-body">
							<span class="ssc-choice-label"><?php echo esc_html( $rate->get_label() ); ?></span>
						</span>
						<span class="ssc-choice-price">
							<?php echo $cost > 0 ? wp_kses_post( wc_price( $cost ) ) : esc_html__( 'Free', 'shopify-style-checkout' ); ?>
						</span>
					</label>
					<?php
				endforeach;
			endforeach;
			?>
		</div>
	<?php endif; ?>
</div>