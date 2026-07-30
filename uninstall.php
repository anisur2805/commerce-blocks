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

// The wishlist page itself is deliberately left alone: it is a published page
// the site may have edited or linked to, and deleting content on uninstall is
// not ours to do. Only the "we already created one" marker goes.
delete_option( 'commerce_blocks_wishlist_page_created' );

/*
 * Remove per-user wishlist/compare state for every user.
 *
 * delete_metadata() with $delete_all = true is the core API for "delete this
 * meta key everywhere". It replaces a direct $wpdb->delete() on $wpdb->usermeta,
 * so it also fires the delete_user_meta / deleted_user_meta hooks and invalidates
 * the user-meta object cache, which a raw query would silently skip.
 */
delete_metadata( 'user', 0, '_commerce_blocks_wishlist', '', true );
delete_metadata( 'user', 0, '_commerce_blocks_compare', '', true );
