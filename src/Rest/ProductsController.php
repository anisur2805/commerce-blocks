<?php

namespace CommerceBlocks\Rest;

use CommerceBlocks\Blocks\ProductGrid\Renderer;
use CommerceBlocks\Query\ProductQuery;

/**
 * GET /commerce-blocks/v1/products
 *
 * Returns render-ready card HTML + pagination meta so the card templates
 * live in one place (PHP) and are never duplicated in JS (PRD §10.4).
 */
class ProductsController extends \WP_REST_Controller {

	public function __construct() {
		$this->namespace = 'commerce-blocks/v1';
		$this->rest_base = 'products';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->get_collection_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Public read; product visibility/stock is enforced by the query itself
	 * (publish status, catalog visibility terms, stock meta).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function get_items_permissions_check( $request ): bool {
		return true;
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 */
	public function get_items( $request ): \WP_REST_Response {
		$attributes = $this->map_request_to_attributes( $request );

		$query = ProductQuery::build( $attributes );

		$html = '';
		if ( $query->have_posts() ) {
			$html = Renderer::render_cards( $attributes, $query );
		}

		$found     = (int) $query->found_posts;
		$max_pages = (int) $query->max_num_pages;
		$page      = max( 1, (int) $request->get_param( 'page' ) );

		$response_data = array(
			'html'     => $html,
			'found'    => $found,
			'maxPages' => $max_pages,
			'page'     => $page,
		);

		/**
		 * Filter the REST products response payload.
		 *
		 * @param array            $response_data Response data.
		 * @param \WP_REST_Request $request       Original request.
		 */
		$response_data = apply_filters( 'commerce-blocks/rest/products_response', $response_data, $request );

		$response = rest_ensure_response( $response_data );
		$response->header( 'X-WP-Total', (string) $found );
		$response->header( 'X-WP-TotalPages', (string) $max_pages );

		// Some query types answer differently for every visitor: the wishlist is
		// read from user meta or a cookie, and recently-viewed from a cookie. The
		// URL alone does not distinguish them, so a shared proxy or a full-page
		// cache keyed on the URL would hand one visitor another's saved products.
		if ( in_array( $attributes['queryType'] ?? '', array( 'wishlist', 'recently_viewed' ), true ) ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$response->header( 'Vary', 'Cookie' );
		}

		return $response;
	}

	/**
	 * Map sanitized request params to ProductQuery attributes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function map_request_to_attributes( \WP_REST_Request $request ): array {
		$display = $request->get_param( 'display' );
		$badges  = $request->get_param( 'badges' );
		$style   = $request->get_param( 'style' );
		$hover   = $request->get_param( 'hover' );

		return array(
			'queryType'         => (string) $request->get_param( 'queryType' ),
			'number'            => (int) $request->get_param( 'perPage' ),
			'page'              => (int) $request->get_param( 'page' ),
			'categories'        => array_map( 'absint', (array) $request->get_param( 'categories' ) ),
			'tags'              => array_map( 'absint', (array) $request->get_param( 'tags' ) ),
			'include'           => array_map( 'absint', (array) $request->get_param( 'include' ) ),
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Not a get_posts() call: this builds the attribute array handed to ProductQuery, which caps the list at ProductQuery::MAX_ID_LIST before it ever reaches post__not_in. The request parameter is additionally bounded by sanitize_int_array().
			'exclude'           => array_map( 'absint', (array) $request->get_param( 'exclude' ) ),
			'orderBy'           => (string) $request->get_param( 'orderby' ),
			'order'             => (string) $request->get_param( 'order' ),
			'excludeOutOfStock' => (bool) $request->get_param( 'inStock' ),
			'excludeNoImage'    => false,
			'search'            => (string) $request->get_param( 'search' ),
			'onSale'            => (bool) $request->get_param( 'onSale' ) || 'on_sale' === $request->get_param( 'queryType' ),
			'minPrice'          => (float) $request->get_param( 'minPrice' ),
			'maxPrice'          => (float) $request->get_param( 'maxPrice' ),
			'layout'            => (string) $request->get_param( 'layout' ),
			'display'           => is_array( $display ) ? $this->sanitize_display( $display ) : array(),
			'badges'            => is_array( $badges ) ? $badges : array(),
			'style'             => is_array( $style ) ? $style : array(),
			'hover'             => is_array( $hover ) ? $hover : array(),
			'pagination'        => array( 'enable' => false ),
		);
	}

	/**
	 * Sanitize the client-supplied display object against an allow-list.
	 *
	 * @param array $display Raw display params.
	 * @return array
	 */
	private function sanitize_display( array $display ): array {
		$bool_keys = array(
			'image',
			'title',
			'price',
			'rating',
			'categories',
			'description',
			'secondaryImageHover',
			'addToCart',
			'quickView',
			'wishlist',
			'compare',
		);

		$sanitized = array();
		foreach ( $bool_keys as $key ) {
			if ( isset( $display[ $key ] ) ) {
				$sanitized[ $key ] = rest_sanitize_boolean( $display[ $key ] );
			}
		}
		if ( isset( $display['descriptionLength'] ) ) {
			$sanitized['descriptionLength'] = absint( $display['descriptionLength'] );
		}
		$image_sizes = array( 'woocommerce_thumbnail', 'woocommerce_single', 'medium', 'large', 'full' );
		if ( isset( $display['imageResolution'] ) && in_array( $display['imageResolution'], $image_sizes, true ) ) {
			$sanitized['imageResolution'] = $display['imageResolution'];
		}

		return $sanitized;
	}

	/**
	 * Collection params (validated/sanitized by the REST layer).
	 *
	 * @return array
	 */
	public function get_collection_params(): array {
		return array(
			'queryType'  => array(
				'description'       => __( 'Which product set to show.', 'commerce-blocks' ),
				'type'              => 'string',
				'enum'              => array( 'all', 'recent', 'featured', 'on_sale', 'best_selling', 'top_rated', 'recently_viewed', 'wishlist', 'manual' ),
				'default'           => 'recent',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'page'       => array(
				'description'       => __( 'Current page of the collection.', 'commerce-blocks' ),
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			),
			'perPage'    => array(
				'description'       => __( 'Maximum number of products per page.', 'commerce-blocks' ),
				'type'              => 'integer',
				'default'           => 12,
				'minimum'           => 1,
				'maximum'           => 48,
				'sanitize_callback' => 'absint',
			),
			'categories' => array(
				'description'       => __( 'Limit to product category term IDs.', 'commerce-blocks' ),
				'type'              => 'array',
				'items'             => array( 'type' => 'integer' ),
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_int_array' ),
			),
			'tags'       => array(
				'description'       => __( 'Limit to product tag term IDs.', 'commerce-blocks' ),
				'type'              => 'array',
				'items'             => array( 'type' => 'integer' ),
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_int_array' ),
			),
			'include'    => array(
				'description'       => __( 'Limit to specific product IDs.', 'commerce-blocks' ),
				'type'              => 'array',
				'items'             => array( 'type' => 'integer' ),
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_int_array' ),
			),
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Not a get_posts() call: this is the REST argument schema for the "exclude" query parameter. Its sanitize_callback caps the list length, and ProductQuery caps it again before building post__not_in.
			'exclude'    => array(
				'description'       => __( 'Exclude specific product IDs.', 'commerce-blocks' ),
				'type'              => 'array',
				'items'             => array( 'type' => 'integer' ),
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_int_array' ),
			),
			'orderby'    => array(
				'description'       => __( 'Sort collection by attribute.', 'commerce-blocks' ),
				'type'              => 'string',
				'enum'              => array( 'date', 'title', 'price', 'popularity', 'rating', 'menu_order', 'rand' ),
				'default'           => 'date',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'order'      => array(
				'description'       => __( 'Sort order.', 'commerce-blocks' ),
				'type'              => 'string',
				'enum'              => array( 'ASC', 'DESC' ),
				'default'           => 'DESC',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'onSale'     => array(
				'description'       => __( 'Limit to products on sale.', 'commerce-blocks' ),
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'search'     => array(
				'description'       => __( 'Keyword search.', 'commerce-blocks' ),
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'minPrice'   => array(
				'description' => __( 'Minimum price.', 'commerce-blocks' ),
				'type'        => 'number',
				'default'     => 0,
				'minimum'     => 0,
			),
			'maxPrice'   => array(
				'description' => __( 'Maximum price.', 'commerce-blocks' ),
				'type'        => 'number',
				'default'     => 0,
				'minimum'     => 0,
			),
			'inStock'    => array(
				'description'       => __( 'Limit to in-stock products.', 'commerce-blocks' ),
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'layout'     => array(
				'description'       => __( 'Card layout used to render HTML.', 'commerce-blocks' ),
				'type'              => 'string',
				'enum'              => array( 'grid', 'list' ),
				'default'           => 'grid',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'display'    => array(
				'description'       => __( 'Display toggles for card markup.', 'commerce-blocks' ),
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_object_param' ),
			),
			'badges'     => array(
				'description'       => __( 'Badge settings for card markup.', 'commerce-blocks' ),
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_object_param' ),
			),
			'style'      => array(
				'description'       => __( 'Style settings (unused in card HTML, echoed for clients).', 'commerce-blocks' ),
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_object_param' ),
			),
			'hover'      => array(
				'description'       => __( 'Hover settings for card markup.', 'commerce-blocks' ),
				'type'              => 'object',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_object_param' ),
			),
		);
	}

	/**
	 * Accept an object param that arrived as a JSON string.
	 *
	 * The view script sends `display`/`badges`/`hover`/`style` as JSON in the
	 * query string, which an `object` schema rejects outright. Decode those
	 * back to an array and let normalization downstream handle the contents.
	 *
	 * @param mixed $value Raw parameter value.
	 * @return array
	 */
	public static function sanitize_object_param( $value ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array();
		}

		return is_array( $value ) ? $value : array();
	}

	/**
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public function sanitize_int_array( $value ): array {
		$ids = array_values( array_filter( array_map( 'absint', (array) $value ) ) );

		// Bound the list so an unauthenticated caller cannot force an unbounded
		// IN / NOT IN clause by posting thousands of IDs.
		return array_slice( $ids, 0, ProductQuery::MAX_ID_LIST );
	}

	/**
	 * Item schema for the response.
	 *
	 * @return array
	 */
	public function get_item_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'commerce-blocks-products',
			'type'       => 'object',
			'properties' => array(
				'html'     => array(
					'description' => __( 'Rendered card HTML for this page.', 'commerce-blocks' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'found'    => array(
					'description' => __( 'Total matching products.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'maxPages' => array(
					'description' => __( 'Total pages.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'page'     => array(
					'description' => __( 'Current page.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);
	}
}
