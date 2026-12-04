<?php
/**
 * Removes the plugin options when the plugin is deleted from the Plugins screen.
 *
 * Delivery slots saved on orders are kept: they are part of the order history.
 *
 * @package Souk_Tools
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Options and the cached slot counts (transients) all start with souk_tools_.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off clean-up, there is no API to delete options by prefix.
$souk_tools_options = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'souk_tools_' ) . '%',
		$wpdb->esc_like( '_transient_souk_tools_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_souk_tools_' ) . '%'
	)
);

foreach ( $souk_tools_options as $souk_tools_option ) {
	delete_option( $souk_tools_option );
}
