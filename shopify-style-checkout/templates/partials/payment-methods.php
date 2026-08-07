<?php
/**
 * Payment gateways list in Shopify style.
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
<div class="ssc-choice-list ssc-payment-list" id="ssc-payment-list" role="radiogroup" aria-label="<?php esc_attr_e( 'Payment', 'shopify-style-checkout' ); ?>">
	<?php foreach ( $available_gateways as $gateway_id => $gateway ) : ?>
		<?php
		$selected = ( $chosen === $gateway_id );
		$icons    = $gateway->get_icon();
		$has_panel = $gateway->has_fields() || $gateway->get_description();
		?>
		<div class="ssc-payment-option <?php echo $selected ? 'is-selected' : ''; ?>" data-gateway="<?php echo esc_attr( $gateway_id ); ?>">
			<label class="ssc-choice ssc-payment-choice">
				<span class="ssc-choice-control">
					<input
						type="radio"
						name="payment_method"
						value="<?php echo esc_attr( $gateway_id ); ?>"
						class="ssc-payment-method"
						<?php checked( $selected ); ?>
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
				<div class="ssc-payment-panel" <?php echo $selected ? '' : 'hidden'; ?>>
					<?php if ( $gateway->get_description() ) : ?>
						<div class="ssc-payment-description"><?php echo wp_kses_post( wpautop( wptexturize( $gateway->get_description() ) ) ); ?></div>
					<?php endif; ?>
					<?php if ( $gateway->has_fields() ) : ?>
						<div class="ssc-payment-fields">
							<?php $gateway->payment_fields(); ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</div>