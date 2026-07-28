<?php

namespace CommerceBlocks\Assets;

class Assets {

	/**
	 * Guard so the runtime payload is printed at most once per request.
	 *
	 * @var bool
	 */
	private static bool $runtime_printed = false;

	/**
	 * Expose runtime config to the frontend view script.
	 *
	 * Script/style enqueuing is declared in block.json (viewScriptModule/style),
	 * so WordPress loads them conditionally. This only attaches data.
	 *
	 * The payload used to go through wp_add_inline_script(). That silently did
	 * nothing: the view asset is declared as `viewScriptModule`, so it registers
	 * as a *script module*, and wp_add_inline_script() only attaches to classic
	 * script handles — neither the module handle nor the classic fallback ever
	 * existed in wp_scripts(). `window.commerceBlocksData` was therefore never
	 * defined on the frontend, so the view script had no REST nonce and every
	 * add-to-cart request came back 401.
	 *
	 * Printing a plain inline tag instead is safe ordering-wise: script modules
	 * are deferred, so anything printed in the footer still executes first.
	 */
	public static function localize_frontend(): void {
		if ( self::$runtime_printed ) {
			return;
		}
		self::$runtime_printed = true;

		add_action( 'wp_footer', array( self::class, 'print_runtime_data' ), 1 );
	}

	/**
	 * Print the runtime payload consumed by view.ts as window.commerceBlocksData.
	 */
	public static function print_runtime_data(): void {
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

		wp_print_inline_script_tag(
			'window.commerceBlocksData = ' . wp_json_encode( $data ) . ';',
			array( 'id' => 'commerce-blocks-runtime-data' )
		);
	}

	/**
	 * Ensure Dashicons is available when the card action buttons are rendered.
	 *
	 * The Quick View / Wishlist / Compare buttons draw their icons from the
	 * Dashicons font. WordPress only enqueues Dashicons on the frontend for
	 * logged-in users (it is a dependency of the admin bar), so for anonymous
	 * visitors those buttons rendered as empty boxes. Enqueued per-render and
	 * only when one of the buttons is actually switched on, so the font is not
	 * pushed onto every page that merely contains the block.
	 *
	 * @param array $display Normalized `display` attributes.
	 */
	public static function maybe_enqueue_icons( array $display ): void {
		if ( empty( $display['quickView'] ) && empty( $display['wishlist'] ) && empty( $display['compare'] ) ) {
			return;
		}

		if ( ! wp_style_is( 'dashicons', 'enqueued' ) && ! wp_style_is( 'dashicons', 'done' ) ) {
			wp_enqueue_style( 'dashicons' );
		}
	}
}
