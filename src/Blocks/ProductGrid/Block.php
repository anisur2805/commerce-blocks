<?php

namespace CommerceBlocks\Blocks\ProductGrid;

use CommerceBlocks\Blocks\ProductGrid\Renderer;
use CommerceBlocks\Query\ProductQuery;
use CommerceBlocks\Support\Templates;

class Block {
	public static function register(): void {
		$block_dir = COMMERCE_BLOCKS_PATH . 'build/product-grid/';

		if ( ! file_exists( $block_dir . 'block.json' ) ) {
			return;
		}

		add_filter( 'block_type_metadata', array( self::class, 'add_asset_version' ) );

		register_block_type(
			$block_dir,
			array(
				'render_callback' => array( Renderer::class, 'render' ),
			)
		);
	}

	/**
	 * Version the block's stylesheets by build mtime.
	 *
	 * Without this, block.json styles register with no version and WordPress
	 * falls back to its own version string, so every CSS rebuild is served
	 * from the same URL and stays cached in browsers.
	 *
	 * @param array $metadata Parsed block.json metadata.
	 * @return array
	 */
	public static function add_asset_version( array $metadata ): array {
		if ( 'commerce-blocks/product-grid' !== ( $metadata['name'] ?? '' ) ) {
			return $metadata;
		}

		$style = COMMERCE_BLOCKS_PATH . 'build/product-grid/style-index.css';
		$mtime = file_exists( $style ) ? (string) filemtime( $style ) : '';

		$metadata['version'] = COMMERCE_BLOCKS_VERSION . ( '' !== $mtime ? '.' . $mtime : '' );

		return $metadata;
	}
}
