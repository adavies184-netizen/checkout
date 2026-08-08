<?php
/**
 * Admin settings UI.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SSC_Admin
 */
class SSC_Admin {

	/**
	 * Singleton.
	 *
	 * @var SSC_Admin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return SSC_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . SSC_PLUGIN_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Settings link on plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=shopify-style-checkout' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'shopify-style-checkout' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Add WooCommerce submenu.
	 */
	public function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Shopify Style Checkout', 'shopify-style-checkout' ),
			__( 'Shopify Checkout', 'shopify-style-checkout' ),
			'manage_woocommerce',
			'shopify-style-checkout',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register option.
	 */
	public function register_settings() {
		register_setting(
			'ssc_settings_group',
			SSC_Settings::OPTION_KEY,
			array( $this, 'sanitize' )
		);
	}

	/**
	 * Sanitize posted settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$defaults = SSC_Settings::instance()->defaults();
		$output   = $defaults;

		if ( ! is_array( $input ) ) {
			return $output;
		}

		$output['logo_id']              = isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0;
		$output['logo_max_width']       = isset( $input['logo_max_width'] ) ? max( 80, min( 400, absint( $input['logo_max_width'] ) ) ) : 235;
		$output['accent_color']         = isset( $input['accent_color'] ) ? sanitize_hex_color( $input['accent_color'] ) : '#005BD1';
		$output['enabled']              = ! empty( $input['enabled'] ) ? 1 : 0;
		$output['show_express']         = ! empty( $input['show_express'] ) ? 1 : 0;
		$output['show_marketing_optin'] = ! empty( $input['show_marketing_optin'] ) ? 1 : 0;
		$output['show_company']         = ! empty( $input['show_company'] ) ? 1 : 0;
		$output['show_phone']           = ! empty( $input['show_phone'] ) ? 1 : 0;
		$output['allow_remove_items']   = ! empty( $input['allow_remove_items'] ) ? 1 : 0;
		$output['show_custom_notice']   = ! empty( $input['show_custom_notice'] ) ? 1 : 0;
		$output['custom_notice_title']  = isset( $input['custom_notice_title'] ) ? sanitize_text_field( $input['custom_notice_title'] ) : $defaults['custom_notice_title'];
		$output['custom_notice_text']   = isset( $input['custom_notice_text'] ) ? wp_kses_post( $input['custom_notice_text'] ) : '';

		if ( empty( $output['accent_color'] ) ) {
			$output['accent_color'] = '#005BD1';
		}

		return $output;
	}

	/**
	 * Admin assets on settings page.
	 *
	 * @param string $hook Current screen hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'woocommerce_page_shopify-style-checkout' !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style(
			'ssc-admin',
			SSC_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			SSC_VERSION
		);
		wp_enqueue_script(
			'ssc-admin',
			SSC_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			SSC_VERSION,
			true
		);
	}

	/**
	 * Render settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings = SSC_Settings::instance()->all();
		$logo_url = SSC_Settings::instance()->get_logo_url();
		?>
		<div class="wrap ssc-admin-wrap">
			<h1><?php esc_html_e( 'Shopify Style Checkout', 'shopify-style-checkout' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Replaces the default WooCommerce checkout (shortcode and block/FSE) with a Shopify-style one-page checkout.', 'shopify-style-checkout' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'ssc_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable custom checkout', 'shopify-style-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
								<?php esc_html_e( 'Replace the standard WooCommerce checkout with this Shopify-style page', 'shopify-style-checkout' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Checkout logo', 'shopify-style-checkout' ); ?></th>
						<td>
							<div class="ssc-logo-field">
								<input type="hidden" id="ssc_logo_id" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[logo_id]" value="<?php echo esc_attr( $settings['logo_id'] ); ?>" />
								<div class="ssc-logo-preview" id="ssc_logo_preview">
									<?php if ( $logo_url && ! empty( $settings['logo_id'] ) ) : ?>
										<img src="<?php echo esc_url( $logo_url ); ?>" alt="" />
									<?php else : ?>
										<span class="ssc-logo-placeholder"><?php esc_html_e( 'No logo selected — store name will be shown as text.', 'shopify-style-checkout' ); ?></span>
									<?php endif; ?>
								</div>
								<p>
									<button type="button" class="button" id="ssc_upload_logo"><?php esc_html_e( 'Upload / Select logo', 'shopify-style-checkout' ); ?></button>
									<button type="button" class="button" id="ssc_remove_logo" <?php disabled( empty( $settings['logo_id'] ) ); ?>><?php esc_html_e( 'Remove logo', 'shopify-style-checkout' ); ?></button>
								</p>
								<p class="description"><?php esc_html_e( 'Recommended: transparent PNG or SVG, roughly 235×40px.', 'shopify-style-checkout' ); ?></p>
							</div>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="ssc_logo_max_width"><?php esc_html_e( 'Logo max width (px)', 'shopify-style-checkout' ); ?></label></th>
						<td>
							<input type="number" min="80" max="400" id="ssc_logo_max_width" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[logo_max_width]" value="<?php echo esc_attr( $settings['logo_max_width'] ); ?>" class="small-text" />
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="ssc_accent_color"><?php esc_html_e( 'Accent color', 'shopify-style-checkout' ); ?></label></th>
						<td>
							<input type="color" id="ssc_accent_color" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used for links, primary buttons, and selected radio borders (Shopify default: #005BD1).', 'shopify-style-checkout' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Express checkout', 'shopify-style-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[show_express]" value="1" <?php checked( ! empty( $settings['show_express'] ) ); ?> />
								<?php esc_html_e( 'Show express payment buttons when available (PayPal, etc.)', 'shopify-style-checkout' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Marketing opt-in', 'shopify-style-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[show_marketing_optin]" value="1" <?php checked( ! empty( $settings['show_marketing_optin'] ) ); ?> />
								<?php esc_html_e( 'Show “Email me with news and offers” checkbox', 'shopify-style-checkout' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Company field', 'shopify-style-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[show_company]" value="1" <?php checked( ! empty( $settings['show_company'] ) ); ?> />
								<?php esc_html_e( 'Show Company (optional) under Delivery / Billing', 'shopify-style-checkout' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Phone field', 'shopify-style-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[show_phone]" value="1" <?php checked( ! empty( $settings['show_phone'] ) ); ?> />
								<?php esc_html_e( 'Show Phone under Delivery', 'shopify-style-checkout' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Removable cart items', 'shopify-style-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[allow_remove_items]" value="1" <?php checked( ! empty( $settings['allow_remove_items'] ) ); ?> />
								<?php esc_html_e( 'Let customers remove items from the order summary on checkout', 'shopify-style-checkout' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Custom notice', 'shopify-style-checkout' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[show_custom_notice]" value="1" <?php checked( ! empty( $settings['show_custom_notice'] ) ); ?> />
								<?php esc_html_e( 'Show a notice box above express checkout (e.g. customs / duties)', 'shopify-style-checkout' ); ?>
							</label>
							<p>
								<input type="text" class="regular-text" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[custom_notice_title]" value="<?php echo esc_attr( $settings['custom_notice_title'] ); ?>" placeholder="<?php esc_attr_e( 'Notice title', 'shopify-style-checkout' ); ?>" />
							</p>
							<textarea class="large-text" rows="3" name="<?php echo esc_attr( SSC_Settings::OPTION_KEY ); ?>[custom_notice_text]" placeholder="<?php esc_attr_e( 'Notice body / checkbox label…', 'shopify-style-checkout' ); ?>"><?php echo esc_textarea( $settings['custom_notice_text'] ); ?></textarea>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save changes', 'shopify-style-checkout' ) ); ?>
			</form>
		</div>
		<?php
	}
}