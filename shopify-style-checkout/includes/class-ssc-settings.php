<?php
/**
 * Plugin settings helper.
 *
 * @package ShopifyStyleCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SSC_Settings
 */
class SSC_Settings {

	const OPTION_KEY = 'ssc_settings';

	/**
	 * Singleton.
	 *
	 * @var SSC_Settings|null
	 */
	private static $instance = null;

	/**
	 * Cached settings.
	 *
	 * @var array
	 */
	private $settings = array();

	/**
	 * Get singleton.
	 *
	 * @return SSC_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->settings = wp_parse_args(
			get_option( self::OPTION_KEY, array() ),
			$this->defaults()
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public function defaults() {
		return array(
			'logo_id'              => 0,
			'logo_max_width'       => 235,
			'accent_color'         => '#005BD1',
			'enabled'              => 1,
			'show_express'         => 1,
			'show_marketing_optin' => 1,
			'show_company'         => 1,
			'show_phone'           => 1,
			'allow_remove_items'   => 1,
			'custom_notice_title'  => __( 'Customs Duties & Taxes Notice', 'shopify-style-checkout' ),
			'custom_notice_text'   => '',
			'show_custom_notice'   => 0,
		);
	}

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public function all() {
		return $this->settings;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		if ( array_key_exists( $key, $this->settings ) ) {
			return $this->settings[ $key ];
		}
		return $default;
	}

	/**
	 * Update settings.
	 *
	 * @param array $data New values.
	 */
	public function update( $data ) {
		$this->settings = wp_parse_args( $data, $this->defaults() );
		update_option( self::OPTION_KEY, $this->settings );
	}

	/**
	 * Logo URL if set.
	 *
	 * @return string
	 */
	public function get_logo_url() {
		$logo_id = absint( $this->get( 'logo_id', 0 ) );
		if ( $logo_id ) {
			$url = wp_get_attachment_image_url( $logo_id, 'full' );
			if ( $url ) {
				return $url;
			}
		}
		$custom_logo_id = get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id ) {
			$url = wp_get_attachment_image_url( $custom_logo_id, 'full' );
			if ( $url ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Store / brand display name.
	 *
	 * @return string
	 */
	public function get_store_name() {
		return get_bloginfo( 'name' );
	}
}