<?php
/**
 * Integration tests: real WordPress and WooCommerce, with a test database.
 *
 * Environment variables:
 * - WP_CORE_DIR: a WordPress install (only its files are used);
 * - WC_DIR: the WooCommerce plugin folder (default: WP_CORE_DIR/wp-content/plugins/woocommerce);
 * - WP_TESTS_DB_NAME, WP_TESTS_DB_USER, WP_TESTS_DB_PASSWORD, WP_TESTS_DB_HOST.
 *
 * @package Souk_Tools
 */

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;

$souk_tools_root = dirname( __DIR__, 2 );

require_once $souk_tools_root . '/vendor/autoload.php';

// The wp-phpunit package reads its settings from this file.
putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );

$souk_tools_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
require_once $souk_tools_tests_dir . '/includes/functions.php';

// Load WooCommerce, then the plugin, like WordPress would.
tests_add_filter(
	'muplugins_loaded',
	function () use ( $souk_tools_root ) {
		$wc_dir = getenv( 'WC_DIR' ) ? getenv( 'WC_DIR' ) : rtrim( (string) getenv( 'WP_CORE_DIR' ), '/' ) . '/wp-content/plugins/woocommerce';
		require_once $wc_dir . '/woocommerce.php';
		require_once $souk_tools_root . '/souk-tools.php';
	}
);

// Create the WooCommerce tables, the custom order tables (HPOS) included, once per run.
tests_add_filter(
	'setup_theme',
	function () {
		WC_Install::install();
		wc_get_container()->get( DataSynchronizer::class )->create_database_tables();

		// WC_Install added the shop roles: reload them.
		$GLOBALS['wp_roles'] = null;
		wp_roles();
	}
);

require_once $souk_tools_tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/class-souk-tools-test-case.php';
