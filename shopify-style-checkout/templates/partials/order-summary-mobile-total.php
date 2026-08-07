<?php
/**
 * Mobile disclosure total.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

$data = SSC_Checkout::get_order_summary_data();
echo wp_kses_post( $data['total_html'] );