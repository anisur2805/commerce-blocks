<?php

namespace CommerceBlocks\Modules\Wishlist;

use CommerceBlocks\Support\ProductListStore;

/**
 * Single source of truth for wishlist contents.
 *
 * All of the behaviour lives in ProductListStore, which the compare list shares.
 * See that class for why a guest list is a cookie and not localStorage.
 */
class WishlistStore extends ProductListStore {

	/** Cookie holding a guest's wishlist, pipe-delimited product IDs. */
	public const COOKIE = 'commerce_blocks_wishlist';

	/** User meta key holding a logged-in visitor's wishlist. */
	public const META_KEY = '_commerce_blocks_wishlist';

	/** 50 IDs is roughly 350 bytes — well inside the browser cookie limit. */
	public const MAX_ITEMS = 50;

	protected static function updated_hook(): string {
		return 'commerce-blocks/wishlist_updated';
	}
}
