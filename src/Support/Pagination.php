<?php

namespace CommerceBlocks\Support;

/**
 * Pagination helpers.
 *
 * Lives here rather than in the template because templates are included once
 * per render — declaring a function at template scope fatals with
 * "Cannot redeclare" as soon as a second grid renders in the same request.
 */
class Pagination {

	/**
	 * Build the list of page items: 1 … window around current … last.
	 *
	 * @param int $current Current page (1-based).
	 * @param int $max     Total pages.
	 * @return array<int|string> Page numbers, with 'dots' marking gaps.
	 */
	public static function page_items( int $current, int $max ): array {
		$items = array();

		for ( $i = 1; $i <= $max; $i++ ) {
			if ( 1 === $i || $i === $max || abs( $i - $current ) <= 1 ) {
				$items[] = $i;
			} elseif ( end( $items ) !== 'dots' ) {
				$items[] = 'dots';
			}
		}

		return $items;
	}
}
