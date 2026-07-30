<?php
/**
 * Plugin Name: Commerce Blocks
 * Plugin URI: https://github.com/anisur2805/commerce-blocks
 * Description: A modern, SSR-first, block-native WooCommerce product-grid plugin with live filtering, pagination, and AJAX add-to-cart.
 * Version: 1.3.0
 * Author: Anisur Rahman
 * Author URI: https://github.com/anisur2805
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: commerce-blocks
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 9.0
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

define( 'COMMERCE_BLOCKS_VERSION', '1.3.0' );
define( 'COMMERCE_BLOCKS_FILE', __FILE__ );
define( 'COMMERCE_BLOCKS_PATH', plugin_dir_path( __FILE__ ) );
define( 'COMMERCE_BLOCKS_URL', plugin_dir_url( __FILE__ ) );
define( 'COMMERCE_BLOCKS_BASENAME', plugin_basename( __FILE__ ) );

define( 'COMMERCE_BLOCKS_MIN_PHP', '7.4' );
define( 'COMMERCE_BLOCKS_MIN_WP', '6.5' );
define( 'COMMERCE_BLOCKS_MIN_WC', '8.0' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

if ( ! function_exists( 'commerce_blocks_requirements_met' ) ) {
	function commerce_blocks_requirements_met() {
		if ( version_compare( PHP_VERSION, COMMERCE_BLOCKS_MIN_PHP, '<' ) ) {
			return false;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
			return false;
		}

		if ( class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' ) && version_compare( WC_VERSION, COMMERCE_BLOCKS_MIN_WC, '>=' ) ) {
			return true;
		}

		return false;
	}
}

if ( ! function_exists( 'commerce_blocks_admin_notice_requirements' ) ) {
	function commerce_blocks_admin_notice_requirements() {
		$messages = array();

		if ( version_compare( PHP_VERSION, COMMERCE_BLOCKS_MIN_PHP, '<' ) ) {
			$messages[] = sprintf(
				/* translators: 1: minimum PHP version, 2: current PHP version */
				__( 'Commerce Blocks requires PHP %1$s or higher. You are running PHP %2$s.', 'commerce-blocks' ),
				COMMERCE_BLOCKS_MIN_PHP,
				PHP_VERSION
			);
		}

		if ( ! is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
			$messages[] = __( 'Commerce Blocks requires WooCommerce to be installed and active.', 'commerce-blocks' );
		} elseif ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, COMMERCE_BLOCKS_MIN_WC, '<' ) ) {
			$messages[] = sprintf(
				/* translators: 1: minimum WooCommerce version, 2: current WooCommerce version */
				__( 'Commerce Blocks requires WooCommerce %1$s or higher. You are running WooCommerce %2$s.', 'commerce-blocks' ),
				COMMERCE_BLOCKS_MIN_WC,
				WC_VERSION
			);
		}

		foreach ( $messages as $message ) {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
				esc_html( $message )
			);
		}
	}
}

register_activation_hook(
	__FILE__,
	function () {
		if ( ! commerce_blocks_requirements_met() ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only presence check on the activation redirect flag. No request value is read, sanitized or persisted; unsetting it only suppresses core's "Plugin activated" notice after we self-deactivate. The activation request itself is already nonce- and capability-checked by wp-admin/plugins.php before this hook fires.
			if ( isset( $_GET['activate'] ) ) {
				unset( $_GET['activate'] );
			}
		}
	}
);

/**
 * Boot the plugin once all active plugins (including WooCommerce) have loaded.
 *
 * commerce-blocks.php can run before woocommerce.php in the active_plugins
 * load order (it's determined by activation order, not alphabetical), so
 * checking WC_VERSION/WooCommerce at this file's top level is unreliable —
 * defer the requirements check and boot to plugins_loaded.
 */
function commerce_blocks_init() {
	if ( ! commerce_blocks_requirements_met() ) {
		add_action( 'admin_notices', 'commerce_blocks_admin_notice_requirements' );
		return;
	}

	require_once COMMERCE_BLOCKS_PATH . 'vendor/autoload.php';

	CommerceBlocks\Plugin::instance()->boot();
}
add_action( 'plugins_loaded', 'commerce_blocks_init' );
