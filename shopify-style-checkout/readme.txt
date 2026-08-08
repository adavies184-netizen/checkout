=== Shopify Style Checkout ===
Contributors: adavies
Tags: woocommerce, checkout, shopify, one-page checkout
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Replaces the WooCommerce checkout (classic shortcode and block/FSE) with a Shopify-style one-page checkout.

== Description ==

Shopify Style Checkout takes over the WooCommerce checkout page and renders a full-page experience that mirrors Shopify’s modern one-page checkout:

* Header with configurable logo + cart link
* Mobile collapsible order summary
* Optional customs / notice checkbox
* Express checkout area (hooks for PayPal and other wallets)
* Contact, Delivery, Shipping method, Payment, Billing address
* Sticky desktop order summary with coupons
* “Pay now” powered by WooCommerce’s native checkout AJAX

Works with both:

1. Classic `[woocommerce_checkout]` shortcode pages
2. Block / FSE checkout (Checkout block) themes

== Installation ==

1. Upload the `shopify-style-checkout` folder to `/wp-content/plugins/`
2. Activate **Shopify Style Checkout** in the Plugins screen
3. Ensure WooCommerce is active and a checkout page is set
4. Go to **WooCommerce → Shopify Checkout**
5. Upload your logo and save

== Configuration ==

* **Enable custom checkout** — turn the takeover on/off
* **Checkout logo** — replaces the header logo (PNG/SVG recommended)
* **Logo max width** — default 235px
* **Accent color** — buttons, links, selected radios (default `#005BD1`)
* **Express checkout** — show the express section when gateways provide buttons
* **Marketing opt-in** — show the email offers checkbox
* **Custom notice** — optional duties/taxes style notice above the form

== FAQ ==

= Does this replace the Checkout block? =

Yes. On the checkout page the plugin outputs its own full HTML document, so it works whether the page uses the classic shortcode or the WooCommerce Checkout block.

= Do payment gateways still work? =

Yes. Available WooCommerce payment gateways are listed in the Payment section and checkout is submitted through WooCommerce’s `wc-ajax=checkout` endpoint. Always test your gateways (Stripe, PayPal, etc.) on a staging site.

= Can I customize footer policy links? =

Use the `ssc_footer_links` filter to add/remove links.

== Changelog ==

= 1.0.6 =
* Fix email field width so it matches other full-width delivery fields
* Remove ? / search icons from email, address, and phone fields
* Settings to show/hide Company and Phone fields
* Optional removable cart line items in the order summary
* Stretch shipping method list to the same width as delivery fields
* Fix payment plugin hosted fields (Stripe/PayPal) so card inputs are clickable and editable

= 1.0.5 =
* Force Contact email field to full width on desktop
* Replace delivery “save info / SMS” checkboxes with “Use different billing address”
* Move billing fields under Delivery (shown only when that checkbox is checked)
* Remove separate Billing address radio section below Payment
* Hide gateway “Place Order” buttons; keep the blue Pay now CTA
* Treat Payment section as a mount point for payment plugin fields/iframes

= 1.0.4 =
* Prefer free shipping on first visit and persist the default so summary totals match
* Harden Payment Plugins for PayPal classic script loading on block checkout pages
* Prevent WooCommerce core checkout.js from double-submitting with the custom form
* Protect PayPal/hosted-field iframes from layout CSS overrides

= 1.0.3 =
* Default to cheapest/free shipping when no method is chosen yet
* Use WooCommerce `update_order_review` so order summary totals refresh on shipping change
* Restore WordPress admin bar for logged-in users on checkout
* Force Payment Plugins for PayPal classic scripts (card fields) to load on block checkout pages

= 1.0.2 =
* Fix order summary not updating when a paid shipping method is selected
* Remove broken “?” artifact next to Shipping in the order summary
* Compatibility fixes for Payment Plugins for PayPal (advanced card fields + buttons)

= 1.0.1 =
* Fix broken layout caused by WooCommerce core CSS overriding the checkout
* Inline checkout CSS/JS so styles cannot fail to load
* Harden floating labels, fonts, and desktop two-column grid

= 1.0.0 =
* Initial release