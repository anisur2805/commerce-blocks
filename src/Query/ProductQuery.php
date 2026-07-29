<?php

namespace CommerceBlocks\Query;

/**
 * Maps block/REST attributes to a WP_Query for products.
 *
 * Supported attribute keys:
 * - queryType: all|recent|featured|on_sale|best_selling|top_rated|recently_viewed|wishlist|manual
 * - number (per page), page
 * - categories[], tags[] (term IDs), include[], exclude[] (product IDs)
 * - orderBy (date|title|price|popularity|rating|menu_order|rand), order (ASC|DESC)
 * - excludeOutOfStock, excludeNoImage, inStock (bool)
 * - search (string), onSale (bool), minPrice, maxPrice (numbers)
 */
class ProductQuery {

	/**
	 * Hard cap on the number of product IDs accepted in include[] / exclude[].
	 *
	 * post__in / post__not_in are expensive at scale, so the list is bounded here
	 * rather than trusting whatever the editor or a REST client sends.
	 */
	public const MAX_ID_LIST = 100;

	private const ORDERBY_MAP = array(
		'date'       => array( 'orderby' => 'date' ),
		'title'      => array( 'orderby' => 'title' ),
		'menu_order' => array( 'orderby' => 'menu_order title' ),
		'rand'       => array( 'orderby' => 'rand' ),
		'price'      => array(
			'meta_key' => '_price', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'  => 'meta_value_num',
		),
		'popularity' => array(
			'meta_key' => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'  => 'meta_value_num',
		),
		'rating'     => array(
			'meta_key' => '_wc_average_rating', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'  => 'meta_value_num',
		),
	);

	/**
	 * @param array $attributes Block attributes or sanitized REST params.
	 */
	public static function build( array $attributes ): \WP_Query {
		$query_type = $attributes['queryType'] ?? 'recent';
		$per_page   = absint( $attributes['number'] ?? 12 );
		$page       = max( 1, absint( $attributes['page'] ?? 1 ) );
		$order_by   = $attributes['orderBy'] ?? 'date';
		$order      = strtoupper( $attributes['order'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';

		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page > 0 ? $per_page : 12,
			'paged'          => $page,
			'order'          => $order,
			'no_found_rows'  => false,
		);

		// Orderby (query types below may override).
		if ( isset( self::ORDERBY_MAP[ $order_by ] ) ) {
			$args = array_merge( $args, self::ORDERBY_MAP[ $order_by ] );
		} else {
			$args['orderby'] = 'date';
		}

		// Taxonomies (featured visibility is appended below before wrapping).
		$tax_query = array();
		if ( ! empty( $attributes['categories'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => array_map( 'absint', (array) $attributes['categories'] ),
			);
		}
		if ( ! empty( $attributes['tags'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'term_id',
				'terms'    => array_map( 'absint', (array) $attributes['tags'] ),
			);
		}
		if ( 'featured' === $query_type ) {
			$tax_query[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => 'featured',
				'operator' => 'IN',
			);
		}
		if ( count( $tax_query ) > 1 ) {
			$tax_query = array_merge( array( 'relation' => 'AND' ), $tax_query );
		}
		if ( ! empty( $tax_query ) ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		// Include/exclude. Both lists are capped at self::MAX_ID_LIST entries.
		if ( ! empty( $attributes['include'] ) ) {
			$args['post__in'] = array_slice( array_map( 'absint', (array) $attributes['include'] ), 0, self::MAX_ID_LIST );
		}
		if ( ! empty( $attributes['exclude'] ) ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- "Exclude products" is a user-facing block control, so the exclusion cannot be inverted into an inclusive query. The list is sanitised with absint() and hard-capped at self::MAX_ID_LIST (100) IDs above, which bounds the generated NOT IN clause.
			$args['post__not_in'] = array_slice( array_map( 'absint', (array) $attributes['exclude'] ), 0, self::MAX_ID_LIST );
		}

		// Search.
		if ( ! empty( $attributes['search'] ) ) {
			$args['s'] = sanitize_text_field( $attributes['search'] );
		}

		// Meta conditions (stock, image, price range).
		$meta_query = array();
		if ( ! empty( $attributes['excludeOutOfStock'] ) || ! empty( $attributes['inStock'] ) ) {
			$meta_query[] = array(
				'key'     => '_stock_status',
				'value'   => 'instock',
				'compare' => '=',
			);
		}
		if ( ! empty( $attributes['excludeNoImage'] ) ) {
			$meta_query[] = array(
				'key'     => '_thumbnail_id',
				'compare' => 'EXISTS',
			);
		}
		$min_price = isset( $attributes['minPrice'] ) ? (float) $attributes['minPrice'] : 0;
		$max_price = isset( $attributes['maxPrice'] ) ? (float) $attributes['maxPrice'] : 0;
		if ( $min_price > 0 || $max_price > 0 ) {
			if ( $min_price > 0 && $max_price > 0 ) {
				$meta_query[] = array(
					'key'     => '_price',
					'value'   => array( $min_price, $max_price ),
					'type'    => 'DECIMAL(10,2)',
					'compare' => 'BETWEEN',
				);
			} elseif ( $min_price > 0 ) {
				$meta_query[] = array(
					'key'     => '_price',
					'value'   => $min_price,
					'type'    => 'DECIMAL(10,2)',
					'compare' => '>=',
				);
			} else {
				$meta_query[] = array(
					'key'     => '_price',
					'value'   => $max_price,
					'type'    => 'DECIMAL(10,2)',
					'compare' => '<=',
				);
			}
		}
		if ( count( $meta_query ) > 1 ) {
			$meta_query = array_merge( array( 'relation' => 'AND' ), $meta_query );
		}
		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		// Query type specifics.
		if ( 'on_sale' === $query_type || ! empty( $attributes['onSale'] ) ) {
			$sale_ids = function_exists( 'wc_get_product_ids_on_sale' ) ? wc_get_product_ids_on_sale() : array();
			if ( ! empty( $args['post__in'] ) ) {
				$args['post__in'] = array_values( array_intersect( $args['post__in'], $sale_ids ) );
			} else {
				$args['post__in'] = ! empty( $sale_ids ) ? $sale_ids : array( 0 );
			}
		}

		if ( 'best_selling' === $query_type ) {
			$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['orderby']  = 'meta_value_num';
		}

		if ( 'top_rated' === $query_type ) {
			$args['meta_key'] = '_wc_average_rating'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		}

		if ( 'recently_viewed' === $query_type ) {
			$viewed = array();
			if ( isset( $_COOKIE['woocommerce_recently_viewed'] ) ) {
				$viewed = array_filter( array_map( 'absint', explode( '|', sanitize_text_field( wp_unslash( $_COOKIE['woocommerce_recently_viewed'] ) ) ) ) );
			}
			$args['post__in'] = ! empty( $viewed ) ? $viewed : array( 0 );
			$args['orderby']  = 'post__in';
		}

		if ( 'wishlist' === $query_type ) {
			// post__in of array( 0 ) matches nothing. Leaving it unset instead
			// would drop the constraint entirely and show the whole catalogue
			// to a visitor whose wishlist is empty.
			$wishlisted = \CommerceBlocks\Modules\Wishlist\WishlistStore::get();

			$args['post__in'] = ! empty( $wishlisted ) ? $wishlisted : array( 0 );
			$args['orderby']  = 'post__in';
		}

		if ( 'recent' === $query_type ) {
			$args['orderby'] = 'date';
		}

		if ( 'manual' === $query_type && ! empty( $args['post__in'] ) ) {
			$args['orderby'] = 'post__in';
			unset( $args['meta_key'] );
		}

		/**
		 * Filter the WP_Query args before the products query runs.
		 *
		 * @param array $args       WP_Query arguments.
		 * @param array $attributes Original block/REST attributes.
		 */
		$args = apply_filters( 'commerce-blocks/product_query_args', $args, $attributes );

		return new \WP_Query( $args );
	}
}
