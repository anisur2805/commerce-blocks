<?php

namespace CommerceBlocks\Modules\Compare;

use CommerceBlocks\Support\Templates;

/**
 * Builds the compare table's data and renders it.
 *
 * The table is server-rendered rather than assembled in JavaScript for the same
 * reason the grid is: it is product content, it should be indexable and it has
 * to survive with scripts off. It is also the only place where the "rows line
 * up across products" rule can be enforced once.
 */
class CompareTable {

	/**
	 * Rendered table markup, or an empty-state message when nothing is saved.
	 */
	public static function render(): string {
		$products = self::products();

		ob_start();
		Templates::render(
			'compare-table.php',
			array(
				'commerce_blocks_products' => $products,
				'commerce_blocks_rows'     => self::rows( $products ),
			)
		);

		return (string) ob_get_clean();
	}

	/**
	 * The saved products that are still visible, in saved order.
	 *
	 * A product can be unpublished or hidden long after it was added, and a
	 * column of blanks is worse than no column.
	 *
	 * @return \WC_Product[]
	 */
	public static function products(): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array();
		}

		$products = array();

		foreach ( CompareStore::get() as $product_id ) {
			$product = wc_get_product( $product_id );

			if ( $product instanceof \WC_Product && 'publish' === $product->get_status() && $product->is_visible() ) {
				$products[] = $product;
			}
		}

		return $products;
	}

	/**
	 * One row per comparable fact, every row holding a cell for every product.
	 *
	 * Attribute rows are the union of the products' attributes, in first-seen
	 * order, with an em dash where a product does not have that attribute at
	 * all. Without the union the columns would silently describe different
	 * things — the one thing a comparison table must never do.
	 *
	 * @param \WC_Product[] $products Products to compare.
	 * @return array<int, array{label: string, cells: string[]}>
	 */
	public static function rows( array $products ): array {
		if ( empty( $products ) ) {
			return array();
		}

		$rows = array(
			array(
				'label' => __( 'Price', 'commerce-blocks' ),
				'cells' => array_map(
					static function ( $product ) {
						return $product->get_price_html();
					},
					$products
				),
			),
			array(
				'label' => __( 'Rating', 'commerce-blocks' ),
				'cells' => array_map( array( self::class, 'rating_cell' ), $products ),
			),
			array(
				'label' => __( 'Availability', 'commerce-blocks' ),
				'cells' => array_map( array( self::class, 'stock_cell' ), $products ),
			),
			array(
				'label' => __( 'SKU', 'commerce-blocks' ),
				'cells' => array_map(
					static function ( $product ) {
						return $product->get_sku() ? esc_html( $product->get_sku() ) : '&mdash;';
					},
					$products
				),
			),
		);

		foreach ( self::attribute_rows( $products ) as $row ) {
			$rows[] = $row;
		}

		/**
		 * Filter the compare table rows.
		 *
		 * @param array         $rows     Row definitions.
		 * @param \WC_Product[] $products Products being compared.
		 */
		return apply_filters( 'commerce-blocks/compare_rows', $rows, $products );
	}

	/**
	 * @param \WC_Product[] $products Products to compare.
	 * @return array<int, array{label: string, cells: string[]}>
	 */
	private static function attribute_rows( array $products ): array {
		$labels = array();

		foreach ( $products as $product ) {
			foreach ( $product->get_attributes() as $attribute ) {
				if ( ! $attribute instanceof \WC_Product_Attribute ) {
					continue;
				}
				$name = $attribute->get_name();
				if ( ! isset( $labels[ $name ] ) ) {
					$labels[ $name ] = wc_attribute_label( $name );
				}
			}
		}

		$rows = array();

		foreach ( $labels as $name => $label ) {
			$cells = array();

			foreach ( $products as $product ) {
				$value   = $product->get_attribute( $name );
				$cells[] = '' !== $value ? esc_html( $value ) : '&mdash;';
			}

			$rows[] = array(
				'label' => $label,
				'cells' => $cells,
			);
		}

		return $rows;
	}

	private static function rating_cell( \WC_Product $product ): string {
		$rating = (float) $product->get_average_rating();

		if ( $rating <= 0 ) {
			return '&mdash;';
		}

		return sprintf(
			/* translators: 1: rating out of five, 2: number of reviews */
			esc_html__( '%1$s out of 5 (%2$d)', 'commerce-blocks' ),
			esc_html( wc_format_localized_decimal( (string) $rating ) ),
			(int) $product->get_review_count()
		);
	}

	private static function stock_cell( \WC_Product $product ): string {
		if ( $product->is_on_backorder() ) {
			return esc_html__( 'On backorder', 'commerce-blocks' );
		}

		if ( ! $product->is_in_stock() ) {
			return esc_html__( 'Out of stock', 'commerce-blocks' );
		}

		$quantity = $product->get_stock_quantity();

		if ( $product->managing_stock() && null !== $quantity ) {
			return sprintf(
				/* translators: %d: number of items left in stock */
				esc_html__( 'In stock (%d)', 'commerce-blocks' ),
				(int) $quantity
			);
		}

		return esc_html__( 'In stock', 'commerce-blocks' );
	}
}
