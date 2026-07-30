<?php

namespace CommerceBlocks\Rest;

use CommerceBlocks\Modules\Compare\CompareStore;
use CommerceBlocks\Modules\Compare\CompareTable;

/**
 * Reads and mutates the current visitor's compare list.
 *
 * Writes go through REST rather than JavaScript touching storage directly, so
 * that one code path owns validation, the item cap and the logged-in/guest
 * split. The rendered table travels with every response, so the drawer is one
 * request behind the click rather than two.
 */
class CompareController extends \WP_REST_Controller {

	public function __construct() {
		$this->namespace = 'commerce-blocks/v1';
		$this->rest_base = 'compare';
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
							'description'       => __( 'Product ID. Not required when clearing.', 'commerce-blocks' ),
							'type'              => 'integer',
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
						'action' => array(
							'description' => __( 'What to do with the product.', 'commerce-blocks' ),
							'type'        => 'string',
							'required'    => true,
							'enum'        => array( 'add', 'remove', 'toggle', 'clear' ),
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Reads are open — the list belongs to whoever is making the request, and
	 * there is no way to ask for someone else's.
	 *
	 * Writes still require the REST nonce. Without it a third-party page could
	 * silently reshape a logged-in visitor's list on their behalf; the nonce is
	 * what ties the write to a real session on this site.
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
		return $this->respond( $this->payload() );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( $request ) {
		$action = (string) $request['action'];

		if ( 'clear' === $action ) {
			CompareStore::clear();

			return $this->respond( $this->payload() );
		}

		$product_id = absint( $request['id'] );

		// A compare entry has to point at something a shopper can actually get
		// back to. Rejecting unknown or non-visible products here also stops the
		// list being used as storage for arbitrary post IDs.
		if ( ! $this->is_comparable( $product_id ) ) {
			return new \WP_Error(
				'commerce_blocks_product_not_found',
				__( 'That product is not available.', 'commerce-blocks' ),
				array( 'status' => 404 )
			);
		}

		if ( 'toggle' === $action ) {
			$action = CompareStore::has( $product_id ) ? 'remove' : 'add';
		}

		if ( 'add' === $action ) {
			// Full is a normal outcome, not a failure: the shopper picked four
			// products on purpose and the answer is which one to drop, which is
			// theirs to make. 409 rather than 400 — the request is well-formed.
			if ( null === CompareStore::add_bounded( $product_id ) ) {
				return new \WP_Error(
					'commerce_blocks_compare_full',
					sprintf(
						/* translators: %d: maximum number of products */
						__( 'You can compare up to %d products. Remove one first.', 'commerce-blocks' ),
						CompareStore::MAX_ITEMS
					),
					array( 'status' => 409 )
				);
			}
		} else {
			CompareStore::remove( $product_id );
		}

		$payload              = $this->payload();
		$payload['id']        = $product_id;
		$payload['inCompare'] = CompareStore::has( $product_id );

		return $this->respond( $payload );
	}

	/**
	 * The compare list is read from user meta or a cookie, so the URL alone does
	 * not identify the response. A shared proxy or full-page cache keyed on the
	 * URL would hand one visitor another's comparison.
	 *
	 * @param array<string, mixed> $payload Response body.
	 */
	private function respond( array $payload ): \WP_REST_Response {
		$response = rest_ensure_response( $payload );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Vary', 'Cookie' );

		return $response;
	}

	/**
	 * Mirrors the catalogue's own visibility rules, so the list cannot hold a
	 * product the grid would refuse to show.
	 */
	private function is_comparable( int $product_id ): bool {
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		return 'publish' === $product->get_status() && $product->is_visible();
	}

	/**
	 * @return array{items: int[], count: int, max: int, html: string}
	 */
	private function payload(): array {
		$items = CompareStore::get();

		return array(
			'items' => $items,
			'count' => count( $items ),
			'max'   => CompareStore::MAX_ITEMS,
			'html'  => CompareTable::render(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_item_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'commerce-blocks-compare',
			'type'       => 'object',
			'properties' => array(
				'items'     => array(
					'description' => __( 'Product IDs on the compare list, newest first.', 'commerce-blocks' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'count'     => array(
					'description' => __( 'Number of products being compared.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'max'       => array(
					'description' => __( 'Maximum number of products that can be compared.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'html'      => array(
					'description' => __( 'Rendered comparison table.', 'commerce-blocks' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'id'        => array(
					'description' => __( 'The product that was just changed.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'inCompare' => array(
					'description' => __( 'Whether that product is now on the compare list.', 'commerce-blocks' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);
	}
}
