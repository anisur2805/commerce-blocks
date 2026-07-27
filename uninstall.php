<?php
/**
 * Uninstall handler.
 *
 * Only removes data when the "delete data on uninstall" setting is enabled
 * (Settings → Commerce Blocks).
 *
 * @package CommerceBlocks
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$commerce_blocks_settings = get_option( 'commerce_blocks_settings', array() );

if ( empty( $commerce_blocks_settings['delete_data_on_uninstall'] ) ) {
	return;
}

delete_option( 'commerce_blocks_settings' );

global $wpdb;
$wpdb->delete(
	$wpdb->usermeta,
	array( 'meta_key' => '_commerce_blocks_wishlist' ),
	array( '%s' )
);
$wpdb->delete(
	$wpdb->usermeta,
	array( 'meta_key' => '_commerce_blocks_compare' ),
	array( '%s' )
);
