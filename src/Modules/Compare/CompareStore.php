<?php

namespace CommerceBlocks\Modules\Compare;

use CommerceBlocks\Support\ProductListStore;

/**
 * Single source of truth for the compare list.
 *
 * Same storage rules as the wishlist — see ProductListStore — with a much
 * tighter cap, because the compare table puts every product in its own column
 * and stops being readable long before a wishlist stops being useful.
 */
class CompareStore extends ProductListStore {

	/** Cookie holding a guest's compare list, pipe-delimited product IDs. */
	public const COOKIE = 'commerce_blocks_compare';

	/** User meta key holding a logged-in visitor's compare list. */
	public const META_KEY = '_commerce_blocks_compare';

	/**
	 * A compare table is columns side by side. Four fits a laptop without
	 * horizontal scrolling and still reads on a tablet; beyond that the table
	 * is the thing that breaks, not the storage.
	 */
	public const MAX_ITEMS = 4;

	protected static function updated_hook(): string {
		return 'commerce-blocks/compare_updated';
	}

	/**
	 * Add a product, keeping the oldest entries rather than the newest.
	 *
	 * The wishlist evicts the oldest on overflow, which is right for a list you
	 * accumulate. A comparison is a set you assembled on purpose, so silently
	 * dropping the first product you picked to make room for a fifth would undo
	 * a deliberate choice. Full means full; the caller reports it.
	 *
	 * @return int[]|null The list after the change, or null when it was full.
	 */
	public static function add_bounded( int $product_id ): ?array {
		if ( ! self::has( $product_id ) && self::count() >= self::MAX_ITEMS ) {
			return null;
		}

		return self::add( $product_id );
	}
}
