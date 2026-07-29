<?php

namespace CommerceBlocks\Rest;

use CommerceBlocks\Modules\Wishlist\WishlistStore;

/**
 * Reads and mutates the current visitor's wishlist.
 *
 * Writes go through REST rather than JavaScript touching storage directly, so
 * that one code path owns validation, the item cap and the logged-in/guest
 * split — and so the guest cookie can stay HttpOnly.
 */
class WishlistController extends \WP_REST_Controller {

	public function __construct() {
		$this->namespace = 'commerce-blocks/v1';
		$this->rest_base = 'wishlist';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'update_item_permissions_check' ),
					'args'                => array(
						'id'     => array(
							'description'       => __( 'Product ID.', 'commerce-blocks' ),
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
							'validate_callback' => static function ( $value ) {
								return absint( $value ) > 0;
							},
						),
						'action' => array(
							'description' => __( 'Whether to add or remove the product.', 'commerce-blocks' ),
							'type'        => 'string',
							'required'    => true,
							'enum'        => array( 'add', 'remove', 'toggle' ),
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Reads are open — the wishlist belongs to whoever is making the request,
	 * and there is no way to ask for someone else's.
	 *
	 * Writes still require the REST nonce. Without it a third-party page could
	 * silently reshape a logged-in visitor's saved list on their behalf; the
	 * nonce is what ties the write to a real session on this site.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function update_item_permissions_check( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'commerce_blocks_invalid_nonce',
				__( 'Your session has expired. Reload the page and try again.', 'commerce-blocks' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_items( $request ) {
		return rest_ensure_response( $this->payload() );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		$product_id = absint( $request['id'] );
		$action     = (string) $request['action'];

		// A wishlist entry has to point at something a shopper can actually get
		// back to. Rejecting unknown or non-visible products here also stops the
		// list being used as storage for arbitrary post IDs.
		if ( ! $this->is_wishlistable( $product_id ) ) {
			return new \WP_Error(
				'commerce_blocks_product_not_found',
				__( 'That product is not available.', 'commerce-blocks' ),
				array( 'status' => 404 )
			);
		}

		if ( 'toggle' === $action ) {
			$action = WishlistStore::has( $product_id ) ? 'remove' : 'add';
		}

		if ( 'add' === $action ) {
			WishlistStore::add( $product_id );
		} else {
			WishlistStore::remove( $product_id );
		}

		$payload               = $this->payload();
		$payload['id']         = $product_id;
		$payload['inWishlist'] = WishlistStore::has( $product_id );

		return rest_ensure_response( $payload );
	}

	/**
	 * Mirrors the catalogue's own visibility rules, so the wishlist cannot hold
	 * a product the grid would refuse to show.
	 */
	private function is_wishlistable( int $product_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		return 'publish' === $product->get_status() && $product->is_visible();
	}

	/**
	 * @return array{items: int[], count: int}
	 */
	private function payload(): array {
		$items = WishlistStore::get();

		return array(
			'items' => $items,
			'count' => count( $items ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_item_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'commerce-blocks-wishlist',
			'type'       => 'object',
			'properties' => array(
				'items'      => array(
					'description' => __( 'Product IDs on the wishlist, newest first.', 'commerce-blocks' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'count'      => array(
					'description' => __( 'Number of products on the wishlist.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'id'         => array(
					'description' => __( 'The product that was just changed.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'inWishlist' => array(
					'description' => __( 'Whether that product is now on the wishlist.', 'commerce-blocks' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);
	}
}
