<?php
/**
 * Plugin bootstrap.
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Starts the plugin: loads translations, adds the settings tab and turns on the features.
 */
final class Souk_Tools_Plugin {

	/**
	 * The one plugin instance.
	 *
	 * @var Souk_Tools_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the plugin instance, creating it the first time.
	 *
	 * @return Souk_Tools_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}

		return self::$instance;
	}

	/**
	 * Hooks everything in. Does nothing when WooCommerce is not active.
	 *
	 * @return void
	 */
	private function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_settings_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SOUK_TOOLS_FILE ), array( $this, 'add_settings_link' ) );

		( new Souk_Tools_WhatsApp_Button() )->register_hooks();
		( new Souk_Tools_Delivery_Slots() )->register_hooks();
		( new Souk_Tools_Order_Meta() )->register_hooks();
	}

	/**
	 * Loads the plugin translations from languages/.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'souk-tools', false, dirname( plugin_basename( SOUK_TOOLS_FILE ) ) . '/languages' );
	}

	/**
	 * Adds the "Souk Tools" tab to WooCommerce > Settings.
	 *
	 * The page class extends WC_Settings_Page, which only exists once WooCommerce has loaded
	 * its admin code, so it is created here and not earlier.
	 *
	 * @param WC_Settings_Page[] $pages Settings pages.
	 * @return WC_Settings_Page[]
	 */
	public function add_settings_page( $pages ) {
		$pages[] = new Souk_Tools_Settings_Page();
		return $pages;
	}

	/**
	 * Adds a "Settings" link under the plugin name on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function add_settings_link( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=' . Souk_Tools_Settings_Page::ID );

		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'souk-tools' ) . '</a>' );

		return $links;
	}

	/**
	 * Shown in the admin when WooCommerce is missing.
	 *
	 * @return void
	 */
	public function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		esc_html_e( 'Souk Tools needs WooCommerce to be installed and active.', 'souk-tools' );
		echo '</p></div>';
	}
}
