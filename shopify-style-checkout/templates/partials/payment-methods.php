<?php
/**
 * Payment gateways — Shopify chrome around WooCommerce-standard markup
 * so Payment Plugins for PayPal (and similar) can initialize correctly.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

$available_gateways = WC()->payment_gateways()->get_available_payment_gateways();
$chosen             = WC()->session ? WC()->session->get( 'chosen_payment_method' ) : '';

if ( empty( $available_gateways ) ) {
	echo '<div class="ssc-payment-empty">';
	echo esc_html__( 'No payment methods are available. Please contact the store.', 'shopify-style-checkout' );
	echo '</div>';
	return;
}

if ( empty( $chosen ) || ! isset( $available_gateways[ $chosen ] ) ) {
	$chosen = key( $available_gateways );
}
?>
<div id="payment" class="woocommerce-checkout-payment ssc-payment-wrap">
	<ul class="wc_payment_methods payment_methods methods ssc-choice-list ssc-payment-list" id="ssc-payment-list">
		<?php foreach ( $available_gateways as $gateway_id => $gateway ) : ?>
			<?php
			$selected  = ( $chosen === $gateway_id );
			$icons     = $gateway->get_icon();
			$has_panel = $gateway->has_fields() || $gateway->get_description();
			?>
			<li class="wc_payment_method payment_method_<?php echo esc_attr( $gateway_id ); ?> ssc-payment-option <?php echo $selected ? 'is-selected' : ''; ?>" data-gateway="<?php echo esc_attr( $gateway_id ); ?>">
				<label class="ssc-choice ssc-payment-choice" for="payment_method_<?php echo esc_attr( $gateway_id ); ?>">
					<span class="ssc-choice-control">
						<input
							id="payment_method_<?php echo esc_attr( $gateway_id ); ?>"
							type="radio"
							class="input-radio ssc-payment-method"
							name="payment_method"
							value="<?php echo esc_attr( $gateway_id ); ?>"
							<?php checked( $selected ); ?>
							data-order_button_text="<?php echo esc_attr( $gateway->order_button_text ); ?>"
						/>
						<span class="ssc-radio-ui" aria-hidden="true"></span>
					</span>
					<span class="ssc-choice-body">
						<span class="ssc-choice-label"><?php echo esc_html( $gateway->get_title() ); ?></span>
					</span>
					<?php if ( $icons ) : ?>
						<span class="ssc-payment-icons"><?php echo $icons; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php endif; ?>
				</label>
				<?php if ( $has_panel ) : ?>
					<div class="payment_box payment_method_<?php echo esc_attr( $gateway_id ); ?> ssc-payment-panel" <?php echo $selected ? '' : 'style="display:none;"'; ?>>
						<?php $gateway->payment_fields(); ?>
					</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>