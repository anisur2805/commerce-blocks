<?php
/**
 * ProductQuery Test case.
 *
 * @package CommerceBlocks\Tests
 */

if ( ! class_exists( 'WP_UnitTestCase' ) ) {
	return;
}

use WP_UnitTestCase;

/**
 * Test ProductQuery.
 */
class ProductQueryTest extends WP_UnitTestCase {

	/**
	 * Test that the query type 'recent' sets orderby to date.
	 */
	public function test_query_type_recent() {
		$attributes = array(
			'queryType' => 'recent',
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( 'date', $query->get( 'orderby' ) );
	}

	/**
	 * Test that the query type 'best_selling' sets meta_key to total_sales and orderby to meta_value_num.
	 */
	public function test_query_type_best_selling() {
		$attributes = array(
			'queryType' => 'best_selling',
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( 'total_sales', $query->get( 'meta_key' ) );
		$this->assertEquals( 'meta_value_num', $query->get( 'orderby' ) );
	}

	/**
	 * Test that the query type 'top_rated' sets meta_key to _wc_average_rating and orderby to meta_value_num and order to DESC.
	 */
	public function test_query_type_top_rated() {
		$attributes = array(
			'queryType' => 'top_rated',
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( '_wc_average_rating', $query->get( 'meta_key' ) );
		$this->assertEquals( 'meta_value_num', $query->get( 'orderby' ) );
		$this->assertEquals( 'DESC', $query->get( 'order' ) );
	}

	/**
	 * Test that the query type 'featured' adds a tax_query for product_visibility term 'featured'.
	 */
	public function test_query_type_featured() {
		$attributes = array(
			'queryType' => 'featured',
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'tax_query', $query->get( 'query_vars' ) );
		$tax_query = $query->get( 'query_vars' )['tax_query'];
		$this->assertEquals( 'AND', $tax_query['relation'] );
		$found = false;
		foreach ( $tax_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['taxonomy'] ) && 'product_visibility' === $clause['taxonomy'] && in_array( 'featured', $clause['terms'], true ) ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Featured tax query not found' );
	}

	/**
	 * Test that the query type 'on_sale' uses wc_get_product_ids_on_sale if available.
	 */
	public function test_query_type_on_sale() {
		if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$this->markTestSkipped( 'WooCommerce not available' );
			return;
		}
		$attributes = array(
			'queryType' => 'on_sale',
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$sale_ids = wc_get_product_ids_on_sale();
		if ( ! empty( $sale_ids ) ) {
			$this->assertEquals( $sale_ids, $query->get( 'post__in' ) );
		} else {
			// If no products on sale, post__in should be array(0) to match nothing.
			$this->assertEquals( array( 0 ), $query->get( 'post__in' ) );
		}
	}

	/**
	 * Test that the onSale attribute overrides queryType.
	 */
	public function test_on_sale_attribute_overrides_query_type() {
		if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$this->markTestSkipped( 'WooCommerce not available' );
			return;
		}
		$attributes = array(
			'queryType' => 'recent',
			'onSale'    => true,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$sale_ids = wc_get_product_ids_on_sale();
		if ( ! empty( $sale_ids ) ) {
			$this->assertEquals( $sale_ids, $query->get( 'post__in' ) );
		} else {
			$this->assertEquals( array( 0 ), $query->get( 'post__in' ) );
		}
	}

	/**
	 * Test that the inStock attribute adds a meta query for _stock_status = instock.
	 */
	public function test_in_stock_attribute_adds_meta_query() {
		$attributes = array(
			'inStock' => true,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'meta_query', $query->get( 'query_vars' ) );
		$meta_query = $query->get( 'query_vars' )['meta_query'];
		$this->assertEquals( 'AND', $meta_query['relation'] );
		$found = false;
		foreach ( $meta_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && '_stock_status' === $clause['key'] && isset( $clause['value'] ) && 'instock' === $clause['value'] && isset( $clause['compare'] ) && '=' === $clause['compare'] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'In stock meta query not found' );
	}

	/**
	 * Test that the excludeOutOfStock attribute adds a meta query for _stock_status = instock.
	 */
	public function test_exclude_out_of_stock_attribute_adds_meta_query() {
		$attributes = array(
			'excludeOutOfStock' => true,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'meta_query', $query->get( 'query_vars' ) );
		$meta_query = $query->get( 'query_vars' )['meta_query'];
		$this->assertEquals( 'AND', $meta_query['relation'] );
		$found = false;
		foreach ( $meta_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && '_stock_status' === $clause['key'] && isset( $clause['value'] ) && 'instock' === $clause['value'] && isset( $clause['compare'] ) && '=' === $clause['compare'] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Exclude out of stock meta query not found' );
	}

	/**
	 * Test that the excludeNoImage attribute adds a meta query for _thumbnail_id EXISTS.
	 */
	public function test_exclude_no_image_attribute_adds_meta_query() {
		$attributes = array(
			'excludeNoImage' => true,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'meta_query', $query->get( 'query_vars' ) );
		$meta_query = $query->get( 'query_vars' )['meta_query'];
		$this->assertEquals( 'AND', $meta_query['relation'] );
		$found = false;
		foreach ( $meta_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && '_thumbnail_id' === $clause['key'] && isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Exclude no image meta query not found' );
	}

	/**
	 * Test that minPrice and maxPrice add a meta query for _price BETWEEN.
	 */
	public function test_min_max_price_adds_meta_query_between() {
		$attributes = array(
			'minPrice' => 10,
			'maxPrice' => 100,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'meta_query', $query->get( 'query_vars' ) );
		$meta_query = $query->get( 'query_vars' )['meta_query'];
		$this->assertEquals( 'AND', $meta_query['relation'] );
		$found = false;
		foreach ( $meta_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && '_price' === $clause['key'] && isset( $clause['value'] ) && is_array( $clause['value'] ) && in_array( 10, $clause['value'], true ) && in_array( 100, $clause['value'], true ) && isset( $clause['type'] ) && 'DECIMAL(10,2)' === $clause['type'] && isset( $clause['compare'] ) && 'BETWEEN' === $clause['compare'] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Price BETWEEN meta query not found' );
	}

	/**
	 * Test that only minPrice adds a meta query for _price >=.
	 */
	public function test_min_price_only_adds_meta_query_gte() {
		$attributes = array(
			'minPrice' => 10,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'meta_query', $query->get( 'query_vars' ) );
		$meta_query = $query->get( 'query_vars' )['meta_query'];
		$this->assertEquals( 'AND', $meta_query['relation'] );
		$found = false;
		foreach ( $meta_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && '_price' === $clause['key'] && isset( $clause['value'] ) && 10 === $clause['value'] && isset( $clause['type'] ) && 'DECIMAL(10,2)' === $clause['type'] && isset( $clause['compare'] ) && '>=' === $clause['compare'] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Price >= meta query not found' );
	}

	/**
	 * Test that only maxPrice adds a meta query for _price <=.
	 */
	public function test_max_price_only_adds_meta_query_lte() {
		$attributes = array(
			'maxPrice' => 100,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'meta_query', $query->get( 'query_vars' ) );
		$meta_query = $query->get( 'query_vars' )['meta_query'];
		$this->assertEquals( 'AND', $meta_query['relation'] );
		$found = false;
		foreach ( $meta_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['key'] ) && '_price' === $clause['key'] && isset( $clause['value'] ) && 100 === $clause['value'] && isset( $clause['type'] ) && 'DECIMAL(10,2)' === $clause['type'] && isset( $clause['compare'] ) && '<=' === $clause['compare'] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Price <= meta query not found' );
	}

	/**
	 * Test that the categories attribute adds a tax_query for product_cat.
	 */
	public function test_categories_attribute_adds_tax_query() {
		$attributes = array(
			'categories' => array( 1, 2, 3 ),
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'tax_query', $query->get( 'query_vars' ) );
		$tax_query = $query->get( 'query_vars' )['tax_query'];
		$this->assertEquals( 'AND', $tax_query['relation'] );
		$found = false;
		foreach ( $tax_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['taxonomy'] ) && 'product_cat' === $clause['taxonomy'] && isset( $clause['field'] ) && 'term_id' === $clause['field'] && isset( $clause['terms'] ) && is_array( $clause['terms'] ) && array_values( $clause['terms'] ) === array( 1, 2, 3 ) ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Categories tax query not found' );
	}

	/**
	 * Test that the tags attribute adds a tax_query for product_tag.
	 */
	public function test_tags_attribute_adds_tax_query() {
		$attributes = array(
			'tags' => array( 4, 5, 6 ),
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertArrayHasKey( 'tax_query', $query->get( 'query_vars' ) );
		$tax_query = $query->get( 'query_vars' )['tax_query'];
		$this->assertEquals( 'AND', $tax_query['relation'] );
		$found = false;
		foreach ( $tax_query as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			if ( isset( $clause['taxonomy'] ) && 'product_tag' === $clause['taxonomy'] && isset( $clause['field'] ) && 'term_id' === $clause['field'] && isset( $clause['terms'] ) && is_array( $clause['terms'] ) && array_values( $clause['terms'] ) === array( 4, 5, 6 ) ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Tags tax query not found' );
	}

	/**
	 * Test that the include attribute sets post__in.
	 */
	public function test_include_attribute_sets_post_in() {
		$attributes = array(
			'include' => array( 7, 8, 9 ),
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( array( 7, 8, 9 ), $query->get( 'post__in' ) );
	}

	/**
	 * Test that the exclude attribute sets post__not_in.
	 */
	public function test_exclude_attribute_sets_post_not_in() {
		$attributes = array(
			'exclude' => array( 10, 11, 12 ),
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( array( 10, 11, 12 ), $query->get( 'post__not_in' ) );
	}

	/**
	 * Test that the search attribute sets s.
	 */
	public function test_search_attribute_sets_s() {
		$attributes = array(
			'search' => 'test product',
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( 'test product', $query->get( 's' ) );
	}

	/**
	 * Test that the orderBy and order attributes are respected.
	 */
	public function test_order_by_and_order_attributes() {
		$attributes = array(
			'orderBy' => 'title',
			'order'   => 'ASC',
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( 'title', $query->get( 'orderby' ) );
		$this->assertEquals( 'ASC', $query->get( 'order' ) );
	}

	/**
	 * Test that the number and page attributes are respected.
	 */
	public function test_number_and_page_attributes() {
		$attributes = array(
			'number' => 5,
			'page'   => 3,
		);
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertEquals( 5, $query->get( 'posts_per_page' ) );
		$this->assertEquals( 3, $query->get( 'paged' ) );
	}

	/**
	 * Test that the commerce-blocks/product_query_args filter is applied.
	 */
	public function test_product_query_args_filter_is_applied() {
		$attributes = array(
			'queryType' => 'recent',
		);
		// Add a filter that modifies the args.
		add_filter( 'commerce-blocks/product_query_args', function( $args ) {
			$args['posts_per_page'] = 99;
			return $args;
		} );
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		remove_all_filters( 'commerce-blocks/product_query_args' );
		$this->assertEquals( 99, $query->get( 'posts_per_page' ) );
	}

	/**
	 * Test that when WooCommerce is not available, the plugin still loads and the query building does not break.
	 * We'll test by temporarily making WooCommerce unavailable.
	 */
	public function test_query_build_without_woocommerce() {
		// Temporarily make WooCommerce unavailable.
		if ( class_exists( 'WooCommerce' ) ) {
			// We cannot unset the class, so we'll skip this test if WooCommerce is present.
			// In a real test environment, we would mock or remove the class.
			$this->markTestSkipped( 'WooCommerce is present, skipping test for absence.' );
			return;
		}
		$attributes = array(
			'queryType' => 'recent',
		);
		// This should not throw an error.
		$query = \CommerceBlocks\Query\ProductQuery::build( $attributes );
		$this->assertInstanceOf( 'WP_Query', $query );
	}
}