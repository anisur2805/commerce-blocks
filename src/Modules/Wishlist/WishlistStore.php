<?php

namespace CommerceBlocks\Modules\Wishlist;

/**
 * Single source of truth for wishlist contents.
 *
 * Two backends, one interface. Logged-in visitors get user meta, which follows
 * them across devices and survives a cookie purge. Guests get a cookie.
 *
 * A cookie rather than localStorage, deliberately: the grid is server-rendered,
 * so the button's pressed state has to be known at render time. localStorage is
 * invisible to PHP, which would force every card to paint "not saved" and then
 * correct itself after hydration — a visible flash on every page load, on the
 * one control whose entire job is to report state. The cookie is readable in the
 * same request that renders the card, so the markup is right the first time.
 *
 * This mirrors WooCommerce's own `woocommerce_recently_viewed`, which the grid
 * already reads server-side for the Recently Viewed query type.
 */
class WishlistStore {

	/** Cookie holding a guest's wishlist, pipe-delimited product IDs. */
	public const COOKIE = 'commerce_blocks_wishlist';

	/** User meta key holding a logged-in visitor's wishlist. */
	public const META_KEY = '_commerce_blocks_wishlist';

	/**
	 * Hard cap on stored products.
	 *
	 * Browsers drop cookies over ~4KB and a rejected cookie fails silently, so
	 * the guest list has to stay comfortably inside that. 50 IDs is roughly 350
	 * bytes. The same cap applies to the meta backend so that a list built while
	 * logged in does not truncate on logout.
	 */
	public const MAX_ITEMS = 50;

	/**
	 * Product IDs currently on the wishlist, newest first.
	 *
	 * @return int[]
	 */
	public static function get(): array {
		$user_id = get_current_user_id();

		if ( $user_id > 0 ) {
			$stored = get_user_meta( $user_id, self::META_KEY, true );

			return self::sanitize( is_array( $stored ) ? $stored : array() );
		}

		return self::sanitize( self::read_cookie() );
	}

	public static function has( int $product_id ): bool {
		return in_array( $product_id, self::get(), true );
	}

	public static function count(): int {
		return count( self::get() );
	}

	/**
	 * Add a product. Newest first, so a full list evicts the oldest entry.
	 *
	 * @return int[] The list after the change.
	 */
	public static function add( int $product_id ): array {
		$items = self::get();

		// Re-adding moves it to the front rather than duplicating it.
		$items = array_values( array_diff( $items, array( $product_id ) ) );
		array_unshift( $items, $product_id );

		return self::save( $items );
	}

	/**
	 * @return int[] The list after the change.
	 */
	public static function remove( int $product_id ): array {
		return self::save( array_values( array_diff( self::get(), array( $product_id ) ) ) );
	}

	/**
	 * Fold a guest's cookie list into the account they just signed into.
	 *
	 * Without this, saving products and then logging in silently discards them —
	 * the store would switch backends mid-session and the cookie list would never
	 * be read again. Merged rather than replaced, because the account's own list
	 * predates this session and is not the visitor's to lose either.
	 *
	 * @param int $user_id The user that just signed in.
	 */
	public static function merge_guest_list( int $user_id ): void {
		$guest = self::sanitize( self::read_cookie() );

		if ( empty( $guest ) ) {
			return;
		}

		$stored = get_user_meta( $user_id, self::META_KEY, true );
		$stored = self::sanitize( is_array( $stored ) ? $stored : array() );
		$merged = self::sanitize( array_merge( $guest, $stored ) );

		update_user_meta( $user_id, self::META_KEY, $merged );
		self::write_cookie( array() );
	}

	/**
	 * Persist to whichever backend applies to the current visitor.
	 *
	 * @param int[] $items Raw list.
	 * @return int[] The sanitized list that was stored.
	 */
	private static function save( array $items ): array {
		$items   = self::sanitize( $items );
		$user_id = get_current_user_id();

		if ( $user_id > 0 ) {
			update_user_meta( $user_id, self::META_KEY, $items );
		} else {
			self::write_cookie( $items );
		}

		/**
		 * Fires after the wishlist changes.
		 *
		 * @param int[] $items   Product IDs now on the list.
		 * @param int   $user_id Current user ID, 0 for a guest.
		 */
		do_action( 'commerce-blocks/wishlist_updated', $items, $user_id );

		return $items;
	}

	/**
	 * Positive integers, de-duplicated, capped, order preserved.
	 *
	 * @param mixed[] $items Raw list from meta, cookie or request.
	 * @return int[]
	 */
	private static function sanitize( array $items ): array {
		// Rejected, not coerced. absint( '-5' ) is 5, so coercing would quietly
		// turn a corrupt or hand-edited cookie value into a different, real
		// product that the visitor never saved.
		$items = array_filter(
			$items,
			static function ( $id ) {
				return is_numeric( $id ) && (int) $id > 0;
			}
		);

		$items = array_map( 'intval', $items );

		return array_slice( array_values( array_unique( $items ) ), 0, self::MAX_ITEMS );
	}

	/**
	 * Raw cookie segments, left unconverted so sanitize() can reject bad values
	 * rather than coerce them.
	 *
	 * @return string[]
	 */
	private static function read_cookie(): array {
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return array();
		}

		$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );

		return explode( '|', $raw );
	}

	/**
	 * @param int[] $items Sanitized product IDs. An empty list clears the cookie.
	 */
	private static function write_cookie( array $items ): void {
		$value = implode( '|', $items );

		// Keep the request's own view of the cookie in step. Templates rendered
		// later in this same request read $_COOKIE, and the header set below only
		// takes effect on the *next* request.
		if ( empty( $items ) ) {
			unset( $_COOKIE[ self::COOKIE ] );
		} else {
			$_COOKIE[ self::COOKIE ] = $value;
		}

		if ( headers_sent() ) {
			return;
		}

		$expiry = empty( $items ) ? time() - YEAR_IN_SECONDS : time() + YEAR_IN_SECONDS;

		// wc_setcookie() applies WooCommerce's own secure/samesite handling and
		// respects the site's cookie constants; the fallback keeps the store
		// usable if this ever runs with WooCommerce inactive.
		if ( function_exists( 'wc_setcookie' ) ) {
			wc_setcookie( self::COOKIE, $value, $expiry, is_ssl(), false );

			return;
		}

		// COOKIEPATH is derived from the home URL by core and always ends in a
		// slash, so it needs no fallback.
		setcookie( self::COOKIE, $value, $expiry, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), false );
	}
}
