<?php

namespace CommerceBlocks\Modules\Wishlist;

use CommerceBlocks\Admin\Settings;
use CommerceBlocks\Contracts\Module;

/**
 * Wishlist module.
 *
 * Owns the hooks the feature needs outside of rendering. Registered with
 * ModuleRegistry so the card templates can ask whether the feature is present
 * rather than assuming it, and so the whole thing can be switched off from a
 * single place.
 */
class Wishlist implements Module {

	public const ID = 'wishlist';

	/** Settings key holding the page shoppers view their saved products on. */
	public const PAGE_SETTING = 'wishlist_page_id';

	/**
	 * Marks the one-time page bootstrap as done.
	 *
	 * Separate from the page ID itself, so that deleting the page or setting the
	 * dropdown back to "none" is respected rather than undone on the next admin
	 * request.
	 */
	public const PAGE_BOOTSTRAP_OPTION = 'commerce_blocks_wishlist_page_created';

	public function id(): string {
		return self::ID;
	}

	public function boot(): void {
		// A guest can fill a wishlist and then sign in, so the cookie list has to
		// be folded into the account. wp_login fires after the auth cookies are
		// set but while the guest cookie is still readable, which is the only
		// point where both lists exist at once.
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );

		// Not register_activation_hook(): the activation callback runs before
		// vendor/autoload.php is loaded, and it never fires for installs that
		// were already active when the feature shipped. admin_init covers both,
		// and the option guard makes it a no-op from the second request on.
		add_action( 'admin_init', array( $this, 'maybe_create_page' ) );
	}

	/**
	 * The configured wishlist page, or 0 when there is no usable one.
	 *
	 * Validated rather than trusted: the page can be trashed or deleted long
	 * after it was chosen, and linking shoppers to a 404 is worse than not
	 * showing the link at all.
	 */
	public static function page_id(): int {
		$page_id = absint( Settings::instance()->get( self::PAGE_SETTING, 0 ) );

		if ( $page_id <= 0 ) {
			return 0;
		}

		$page = get_post( $page_id );

		return ( $page instanceof \WP_Post && 'publish' === $page->post_status ) ? $page_id : 0;
	}

	/** Permalink of the wishlist page, or an empty string when none is set. */
	public static function page_url(): string {
		$page_id = self::page_id();

		return $page_id > 0 ? (string) get_permalink( $page_id ) : '';
	}

	/**
	 * Create the wishlist page once, so the feature is reachable out of the box.
	 *
	 * A wishlist nobody can open is not a feature. WooCommerce does the same for
	 * Cart and Checkout, for the same reason.
	 */
	public function maybe_create_page(): void {
		if ( get_option( self::PAGE_BOOTSTRAP_OPTION ) ) {
			return;
		}

		// Recorded before the insert, so a failure cannot make every admin
		// request retry — and, worse, eventually succeed several times over.
		update_option( self::PAGE_BOOTSTRAP_OPTION, 1, false );

		if ( self::page_id() > 0 ) {
			return;
		}

		$page_id = wp_insert_post(
			array(
				'post_title'     => __( 'Wishlist', 'commerce-blocks' ),
				'post_name'      => 'wishlist',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				// Wide, and without the filter bar or the view switcher. A block
				// theme constrains post content to ~620-650px, which is not enough
				// for a product grid; and a wishlist is a short personal list, not
				// a catalogue to search and filter.
				'post_content'   => '<!-- wp:commerce-blocks/product-grid {"align":"wide","queryType":"wishlist","number":24,"display":{"wishlist":true},"enableFilters":false,"enableViewSwitcher":false,"enableUrlState":false} /-->',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		);

		if ( ! is_wp_error( $page_id ) && $page_id > 0 ) {
			Settings::instance()->set( self::PAGE_SETTING, $page_id );
		}
	}

	/**
	 * @param string   $user_login Username. Unused; the user object is authoritative.
	 * @param \WP_User $user       The user that just signed in.
	 */
	public function on_login( $user_login, $user ): void {
		if ( $user instanceof \WP_User ) {
			WishlistStore::merge_guest_list( $user->ID );
		}
	}
}
