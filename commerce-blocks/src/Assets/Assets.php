<?php

namespace CommerceBlocks\Assets;

class Assets {
	/**
	 * Expose runtime config to the frontend view script.
	 *
	 * Script/style enqueuing is declared in block.json (viewScriptModule/style),
	 * so WordPress loads them conditionally. This only attaches data.
	 */
	public static function localize_frontend(): void {
		$handle = 'commerce-blocks-product-grid-view-module';

		$data = array(
			'restNamespace' => 'commerce-blocks/v1',
			'storeApiNonce' => wp_create_nonce( 'wc_store_api' ),
			'wpNonce'       => wp_create_nonce( 'wp_rest' ),
			'i18n'          => array(
				/* translators: %d: number of products */
				'showingProducts' => __( 'Showing %d products', 'commerce-blocks' ),
				'loading'          => __( 'Loading products…', 'commerce-blocks' ),
				'error'            => __( 'Couldn’t load products.', 'commerce-blocks' ),
				'retry'            => __( 'Retry', 'commerce-blocks' ),
				'empty'            => __( 'No products found.', 'commerce-blocks' ),
				'added'            => __( 'Added to cart', 'commerce-blocks' ),
				'addToCartFailed'  => __( 'Could not add to cart.', 'commerce-blocks' ),
				'endOfResults'     => __( 'You’ve reached the end.', 'commerce-blocks' ),
			),
		);

		// viewScriptModule registers as `<name>-view-module`; fall back to the
		// classic viewScript handle if the module handle is absent.
		if ( ! wp_script_is( $handle, 'enqueued' ) && ! wp_script_is( $handle, 'done' ) ) {
			$handle = 'commerce-blocks-product-grid-view-script';
		}

		wp_add_inline_script(
			$handle,
			'window.commerceBlocksData = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}
}
