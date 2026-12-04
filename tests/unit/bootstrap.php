<?php
/**
 * Unit tests: plain PHP, without WordPress.
 *
 * The classes tested here only do string and date work, so they are loaded on their own.
 *
 * @package Souk_Tools
 */

// The plugin files stop when ABSPATH is missing (no direct access).
define( 'ABSPATH', __DIR__ . '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress constant, faked for the tests.

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$souk_tools_includes = dirname( __DIR__, 2 ) . '/includes/';
require_once $souk_tools_includes . 'class-settings.php';
require_once $souk_tools_includes . 'class-slot-calendar.php';
require_once $souk_tools_includes . 'class-whatsapp-button.php';
