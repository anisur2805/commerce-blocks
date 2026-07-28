<?php

namespace CommerceBlocks\Rest;

use CommerceBlocks\Support\Templates;

/**
 * Serves the Quick View panel for a single product.
 *
 * Returns server-rendered markup rather than raw product fields, for the same
 * reason the grid itself is SSR: price HTML, rating stars and the add-to-cart
 * control are all WooCommerce template output that a JS client would otherwise
 * have to reimplement (and keep in sync with currency, tax and stock settings).
 */
class QuickViewController extends \WP_REST_Controller {

	public function __construct() {
		$this->namespace = 'commerce-blocks/v1';
		$this->rest_base = 'products';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/quick-view',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'id' => array(
							'description'       => __( 'Product ID.', 'commerce-blocks' ),
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
							'validate_callback' => static function ( $value ) {
								return absint( $value ) > 0;
							},
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Public read. Visibility is enforced in get_item() against the same rules
	 * the catalogue uses, so this must not be relaxed into returning drafts or
	 * hidden products.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function get_item_permissions_check( $request ): bool {
		return true;
	}

	/**
	 * Return the rendered Quick View panel for one product.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new \WP_Error(
				'commerce_blocks_woocommerce_missing',
				__( 'WooCommerce is not active.', 'commerce-blocks' ),
				array( 'status' => 501 )
			);
		}

		$product_id = absint( $request->get_param( 'id' ) );
		$product    = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product || ! $this->is_viewable( $product ) ) {
			return new \WP_Error(
				'commerce_blocks_product_not_found',
				__( 'Product not found.', 'commerce-blocks' ),
				array( 'status' => 404 )
			);
		}

		// Woo loop convention: templates may rely on global $product.
		$previous_product   = $GLOBALS['product'] ?? null;
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

		ob_start();
		Templates::render(
			'quick-view.php',
			array(
				'commerce_blocks_product' => $product,
			)
		);
		$html = (string) ob_get_clean();

		if ( null === $previous_product ) {
			unset( $GLOBALS['product'] );
		} else {
			$GLOBALS['product'] = $previous_product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		}

		return rest_ensure_response(
			array(
				'id'        => $product->get_id(),
				'name'      => $product->get_name(),
				'permalink' => $product->get_permalink(),
				'html'      => $html,
			)
		);
	}

	/**
	 * Mirror catalogue visibility so Quick View cannot surface a product the
	 * grid itself would never show.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function is_viewable( \WC_Product $product ): bool {
		if ( 'publish' !== $product->get_status() && ! current_user_can( 'read_post', $product->get_id() ) ) {
			return false;
		}

		return $product->is_visible() || current_user_can( 'edit_post', $product->get_id() );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_item_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'commerce-blocks-quick-view',
			'type'       => 'object',
			'properties' => array(
				'id'        => array(
					'description' => __( 'Product ID.', 'commerce-blocks' ),
					'type'        => 'integer',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'name'      => array(
					'description' => __( 'Product name.', 'commerce-blocks' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'permalink' => array(
					'description' => __( 'Link to the full product page.', 'commerce-blocks' ),
					'type'        => 'string',
					'format'      => 'uri',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'html'      => array(
					'description' => __( 'Rendered Quick View panel markup.', 'commerce-blocks' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);
	}
}
