# Shopify Style Checkout

WordPress / WooCommerce plugin that replaces the default checkout (classic shortcode **and** FSE/block checkout) with a Shopify-style one-page checkout.

## Install

1. Copy `shopify-style-checkout/` into `wp-content/plugins/`
2. Activate **Shopify Style Checkout**
3. Open **WooCommerce → Shopify Checkout**
4. Upload your logo and configure accent color / notices

## What it does

- Full-page checkout takeover (theme chrome is not used), matching Shopify’s layout on desktop and mobile
- Uses WooCommerce cart, shipping, coupons, taxes, and payment gateways underneath
- Logo upload in admin settings
- Works with standard themes and block/FSE themes

## Requirements

- WordPress 6.0+
- WooCommerce 7.0+
- PHP 7.4+

## Developer hooks

- `ssc_express_checkout` — inject express wallet buttons
- `ssc_footer_links` — filter policy links in the footer
- `ssc_checkout_head` — add tags to the checkout `<head>`
