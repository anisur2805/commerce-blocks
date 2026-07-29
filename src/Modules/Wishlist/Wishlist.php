<?php

namespace CommerceBlocks\Modules\Wishlist;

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

	public function id(): string {
		return self::ID;
	}

	public function boot(): void {
		// A guest can fill a wishlist and then sign in, so the cookie list has to
		// be folded into the account. wp_login fires after the auth cookies are
		// set but while the guest cookie is still readable, which is the only
		// point where both lists exist at once.
		add_action( 'wp_login', array( $this, 'on_login' ), 10, 2 );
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
