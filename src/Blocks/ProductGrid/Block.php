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

		register_block_type(
			$block_dir,
			array(
				'render_callback' => array( Renderer::class, 'render' ),
			)
		);
	}
}
