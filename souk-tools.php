<?php
/**
 * Plugin Name:       Souk Tools
 * Plugin URI:        https://github.com/sirine2907/woocommerce-custom-plugin
 * Description:       WhatsApp order button and delivery date/time slots for WooCommerce shops.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Sirine Ayadi
 * Author URI:        https://github.com/sirine2907
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       souk-tools
 * Domain Path:       /languages
 * WC requires at least: 8.9
 * WC tested up to:   11.3
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

define( 'SOUK_TOOLS_VERSION', '1.0.0' );
define( 'SOUK_TOOLS_FILE', __FILE__ );
define( 'SOUK_TOOLS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SOUK_TOOLS_URL', plugin_dir_url( __FILE__ ) );

/**
 * Loads Souk_Tools_* classes from includes/.
 *
 * Souk_Tools_Delivery_Slots lives in includes/class-delivery-slots.php, following the
 * WordPress file naming rules.
 *
 * @param string $class_name Class being loaded.
 * @return void
 */
function souk_tools_autoload( $class_name ) {
	if ( 0 !== strpos( $class_name, 'Souk_Tools_' ) ) {
		return;
	}

	$name = strtolower( str_replace( '_', '-', substr( $class_name, strlen( 'Souk_Tools_' ) ) ) );
	$file = SOUK_TOOLS_DIR . 'includes/class-' . $name . '.php';

	if ( is_readable( $file ) ) {
		require_once $file;
	}
}
spl_autoload_register( 'souk_tools_autoload' );

// Tell WooCommerce the plugin works with the custom order tables (HPOS) and the cart/checkout blocks.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Starts the plugin once all plugins are loaded, so WooCommerce is there.
 *
 * @return void
 */
function souk_tools_init() {
	Souk_Tools_Plugin::instance();
}
add_action( 'plugins_loaded', 'souk_tools_init' );
