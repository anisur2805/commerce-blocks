<?php
/**
 * PHPUnit bootstrap for Commerce Blocks.
 *
 * Loads the WP test framework then the plugin under test.
 *
 * This file is CLI-only (PHPUnit) and is never shipped — see .distignore. It
 * therefore cannot use an ABSPATH guard (WordPress is not loaded yet at this
 * point; loading it is precisely this file's job) and its diagnostics are
 * written to stdout rather than to an HTML response.
 *
 * @package CommerceBlocks\Tests
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI-only test bootstrap; output goes to the terminal, never to a browser.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test-suite scaffolding, not shipped plugin code.

// Read WP_TESTS_DIR from env; fall back to the standard temp location.
$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Try to load the WP test bootstrap.
if ( ! file_exists( "{$_tests_dir}/includes/functions.php" ) ) {
	echo "Could not find {$_tests_dir}/includes/functions.php\n";
	echo "Run bash tests/php/install-wp-tests.sh first, or set WP_TESTS_DIR.\n";
	exit( 1 );
}

// Load Composer autoloader (plugin root).
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// Load WP test functions.
require_once "{$_tests_dir}/includes/functions.php";

/**
 * Load the plugin once WP is ready.
 */
function _commerce_blocks_test_load_plugin() {
	// Guard: if WC is missing the plugin's own requirement check will bail
	// (it calls deactivate_plugins), so we define the constants it expects.
	require_once dirname( __DIR__, 2 ) . '/commerce-blocks.php';
}
tests_add_filter( 'muplugins_loaded', '_commerce_blocks_test_load_plugin' );

// Start up the WP testing environment.
require "{$_tests_dir}/includes/bootstrap.php";

// If WooCommerce is not available, some tests are skipped via markTestSkipped
// inside each test method — no hard failure.
