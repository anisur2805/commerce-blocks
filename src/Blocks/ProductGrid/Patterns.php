<?php

namespace CommerceBlocks\Blocks\ProductGrid;

class Patterns {
	public static function register(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		register_block_pattern(
			'commerce-blocks/product-grid-clean',
			array(
				'title'       => __( 'Clean Product Grid', 'commerce-blocks' ),
				'description' => __( 'A clean product grid showing your latest products.', 'commerce-blocks' ),
				'content'     => self::get_clean_grid_markup(),
				'categories'  => array( 'commerce-blocks' ),
				'keywords'    => array( 'products', 'grid', 'woocommerce' ),
			)
		);

		register_block_pattern(
			'commerce-blocks/product-grid-sale',
			array(
				'title'       => __( 'Sale Products Grid', 'commerce-blocks' ),
				'description' => __( 'A product grid highlighting items on sale.', 'commerce-blocks' ),
				'content'     => self::get_sale_grid_markup(),
				'categories'  => array( 'commerce-blocks' ),
				'keywords'    => array( 'products', 'sale', 'grid', 'woocommerce' ),
			)
		);

		register_block_pattern(
			'commerce-blocks/product-grid-featured-list',
			array(
				'title'       => __( 'Featured Products List', 'commerce-blocks' ),
				'description' => __( 'A list layout showcasing featured products.', 'commerce-blocks' ),
				'content'     => self::get_featured_list_markup(),
				'categories'  => array( 'commerce-blocks' ),
				'keywords'    => array( 'products', 'featured', 'list', 'woocommerce' ),
			)
		);
	}

	private static function get_clean_grid_markup(): string {
		return '<!-- wp:commerce-blocks/product-grid {"queryType":"recent","number":8,"layout":"grid","columns":{"desktop":4,"tablet":2,"mobile":1},"preset":"classic","display":{"image":true,"title":true,"price":true,"rating":true,"addToCart":true}} /-->';
	}

	private static function get_sale_grid_markup(): string {
		return '<!-- wp:commerce-blocks/product-grid {"queryType":"on_sale","number":8,"layout":"grid","columns":{"desktop":4,"tablet":2,"mobile":1},"preset":"classic","display":{"image":true,"title":true,"price":true,"rating":true,"addToCart":true}} /-->';
	}

	private static function get_featured_list_markup(): string {
		return '<!-- wp:commerce-blocks/product-grid {"queryType":"featured","number":4,"layout":"list","columns":{"desktop":1,"tablet":1,"mobile":1},"preset":"minimal","display":{"image":true,"title":true,"price":true,"rating":true,"categories":true,"addToCart":true}} /-->';
	}
}
