<?php

namespace CommerceBlocks\Modules\Compare;

use CommerceBlocks\Contracts\Module;

/**
 * Compare module.
 *
 * Owns the hooks the feature needs outside of rendering, so the card templates
 * can ask whether the feature is present rather than assuming it.
 */
class Compare implements Module {

	public const ID = 'compare';

	public function id(): string {
		return self::ID;
	}

	public function boot(): void {
		// A guest can build a comparison and then sign in, so the cookie list has
		// to be folded into the account. wp_login fires after the auth cookies are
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
			CompareStore::merge_guest_list( $user->ID );
		}
	}
}
