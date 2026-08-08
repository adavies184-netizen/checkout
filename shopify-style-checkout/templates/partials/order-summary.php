<?php
/**
 * Right-column / mobile order summary.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

$cart               = WC()->cart;
$items              = $cart->get_cart();
$data               = SSC_Checkout::get_order_summary_data();
$allow_remove_items = (bool) SSC_Settings::instance()->get( 'allow_remove_items', 1 );
?>
<?php
$ssc_summary_id = isset( $ssc_summary_id ) ? $ssc_summary_id : 'ssc-order-summary-inner';
?>
<div class="ssc-summary" id="<?php echo esc_attr( $ssc_summary_id ); ?>">
	<div class="ssc-line-items">
		<?php foreach ( $items as $cart_item_key => $cart_item ) : ?>
			<?php
			$product = $cart_item['data'];
			if ( ! $product || ! $product->exists() || $cart_item['quantity'] <= 0 ) {
				continue;
			}
			$thumbnail  = $product->get_image( 'woocommerce_thumbnail', array( 'class' => 'ssc-line-thumb-img' ) );
			$name       = $product->get_name();
			$qty        = $cart_item['quantity'];
			$line_total = WC()->cart->get_product_subtotal( $product, $cart_item['quantity'] );
			?>
			<div class="ssc-line-item" data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>">
				<div class="ssc-line-thumb">
					<?php echo $thumbnail ? $thumbnail : '<span class="ssc-line-thumb-fallback"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="ssc-line-qty" aria-hidden="true"><?php echo esc_html( (string) $qty ); ?></span>
				</div>
				<div class="ssc-line-meta">
					<div class="ssc-line-name"><?php echo esc_html( $name ); ?></div>
					<?php
					if ( ! empty( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ) {
						echo '<div class="ssc-line-variant">';
						foreach ( $cart_item['variation'] as $attr => $val ) {
							if ( '' === $val ) {
								continue;
							}
							echo '<span>' . esc_html( wc_attribute_label( str_replace( 'attribute_', '', $attr ), $product ) ) . ': ' . esc_html( $val ) . '</span>';
						}
						echo '</div>';
					}
					?>
					<?php if ( $allow_remove_items ) : ?>
						<button
							type="button"
							class="ssc-remove-item"
							data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>"
							aria-label="<?php echo esc_attr( sprintf( /* translators: %s product name */ __( 'Remove %s', 'shopify-style-checkout' ), $name ) ); ?>"
						>
							<?php esc_html_e( 'Remove', 'shopify-style-checkout' ); ?>
						</button>
					<?php endif; ?>
				</div>
				<div class="ssc-line-price"><?php echo wp_kses_post( $line_total ); ?></div>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="ssc-discount-row">
		<div class="ssc-discount-field">
			<input
				type="text"
				name="ssc_coupon_code"
				class="ssc-input ssc-coupon-input"
				placeholder="<?php esc_attr_e( 'Gift card or coupon code', 'shopify-style-checkout' ); ?>"
				autocomplete="off"
			/>
			<button type="button" class="ssc-btn ssc-btn-secondary ssc-apply-coupon"><?php esc_html_e( 'Apply', 'shopify-style-checkout' ); ?></button>
		</div>
		<div class="ssc-coupon-message" hidden></div>
		<?php if ( $cart->get_coupons() ) : ?>
			<ul class="ssc-applied-coupons">
				<?php foreach ( $cart->get_coupons() as $code => $coupon ) : ?>
					<li>
						<span class="ssc-coupon-tag"><?php echo esc_html( $code ); ?></span>
						<button type="button" class="ssc-remove-coupon" data-code="<?php echo esc_attr( $code ); ?>" aria-label="<?php esc_attr_e( 'Remove coupon', 'shopify-style-checkout' ); ?>">&times;</button>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<div class="ssc-totals">
		<div class="ssc-total-row">
			<span><?php esc_html_e( 'Subtotal', 'shopify-style-checkout' ); ?></span>
			<span><?php echo wp_kses_post( $data['subtotal_html'] ); ?></span>
		</div>
		<div class="ssc-total-row">
			<span><?php esc_html_e( 'Shipping', 'shopify-style-checkout' ); ?></span>
			<span class="ssc-shipping-value"><?php echo wp_kses_post( $data['shipping_html'] ); ?></span>
		</div>
		<?php if ( $data['discount_html'] ) : ?>
			<div class="ssc-total-row">
				<span><?php esc_html_e( 'Discount', 'shopify-style-checkout' ); ?></span>
				<span>-<?php echo wp_kses_post( $data['discount_html'] ); ?></span>
			</div>
		<?php endif; ?>
		<div class="ssc-total-row ssc-total-row-grand">
			<span class="ssc-grand-label"><?php esc_html_e( 'Total', 'shopify-style-checkout' ); ?></span>
			<span class="ssc-grand-value">
				<span class="ssc-currency-code"><?php echo esc_html( $data['currency'] ); ?></span>
				<?php echo wp_kses_post( $data['total_html'] ); ?>
			</span>
		</div>
		<?php if ( $data['tax_html'] ) : ?>
			<div class="ssc-tax-note">
				<?php
				printf(
					/* translators: %s: tax amount */
					esc_html__( 'Including %s in taxes', 'shopify-style-checkout' ),
					wp_kses_post( $data['tax_html'] )
				);
				?>
			</div>
		<?php endif; ?>
	</div>
</div>
