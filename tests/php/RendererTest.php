<?php
/**
 * Renderer Test case.
 *
 * @package CommerceBlocks\Tests
 */

if ( ! class_exists( 'WP_UnitTestCase' ) ) {
	return;
}

use CommerceBlocks\Blocks\ProductGrid\Renderer;

class RendererTest extends WP_UnitTestCase {

	public function test_normalize_attributes_deep_merges_display_defaults() {
		$attrs   = array(
			'display' => array(
				'image' => false,
			),
		);
		$result  = Renderer::normalize_attributes( $attrs );
		$this->assertArrayHasKey( 'display', $result );
		$this->assertFalse( $result['display']['image'] );
		$this->assertTrue( $result['display']['title'] );
		$this->assertTrue( $result['display']['price'] );
		$this->assertTrue( $result['display']['addToCart'] );
		$this->assertEquals( 'woocommerce_thumbnail', $result['display']['imageResolution'] );
		$this->assertEquals( 15, $result['display']['descriptionLength'] );
	}

	public function test_normalize_attributes_deep_merges_badges_defaults() {
		$attrs  = array();
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertArrayHasKey( 'badges', $result );
		$this->assertTrue( $result['badges']['showBadge'] );
		$this->assertTrue( $result['badges']['saleBadge'] );
		$this->assertEquals( 'Sale', $result['badges']['saleBadgeText'] );
		$this->assertEquals( 'top-left', $result['badges']['badgePosition'] );
	}

	public function test_normalize_attributes_deep_merges_hover_defaults() {
		$attrs  = array();
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 'lift', $result['hover']['card'] );
		$this->assertEquals( 'zoom', $result['hover']['image'] );
		$this->assertTrue( $result['hover']['quickActions'] );
	}

	public function test_normalize_attributes_deep_merges_pagination_defaults() {
		$attrs  = array();
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertTrue( $result['pagination']['enable'] );
		$this->assertEquals( 'numbers', $result['pagination']['type'] );
	}

	public function test_normalize_attributes_deep_merges_columns_defaults() {
		$attrs  = array();
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 4, $result['columns']['desktop'] );
		$this->assertEquals( 2, $result['columns']['tablet'] );
		$this->assertEquals( 1, $result['columns']['mobile'] );
	}

	public function test_normalize_attributes_clamps_number_to_max_48() {
		$attrs  = array( 'number' => 100 );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 48, $result['number'] );
	}

	public function test_normalize_attributes_clamps_number_to_min_1() {
		$attrs  = array( 'number' => 0 );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 1, $result['number'] );
	}

	public function test_normalize_attributes_invalid_layout_falls_back_to_grid() {
		$attrs  = array( 'layout' => 'masonry' );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 'grid', $result['layout'] );
	}

	public function test_normalize_attributes_valid_layout_list() {
		$attrs  = array( 'layout' => 'list' );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 'list', $result['layout'] );
	}

	public function test_normalize_attributes_invalid_preset_falls_back_to_classic() {
		$attrs  = array( 'preset' => 'magazine' );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 'classic', $result['preset'] );
	}

	public function test_normalize_attributes_invalid_pagination_type_falls_back_to_numbers() {
		$attrs  = array( 'pagination' => array( 'type' => 'slider' ) );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 'numbers', $result['pagination']['type'] );
	}

	public function test_normalize_attributes_invalid_image_resolution_falls_back() {
		$attrs  = array( 'display' => array( 'imageResolution' => 'huge' ) );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 'woocommerce_thumbnail', $result['display']['imageResolution'] );
	}

	public function test_normalize_attributes_gap_clamped_to_120() {
		$attrs  = array( 'gap' => 999 );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 120, $result['gap'] );
	}

	public function test_normalize_attributes_page_min_1() {
		$attrs  = array( 'page' => 0 );
		$result = Renderer::normalize_attributes( $attrs );
		$this->assertEquals( 1, $result['page'] );
	}

	public function test_render_returns_wrapper_with_wp_interactive() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$result = Renderer::render( array( 'number' => 1 ) );
		$this->assertStringContainsString( 'data-wp-interactive="commerce-blocks"', $result );
		$this->assertStringContainsString( 'data-wp-context', $result );
	}

	public function test_render_contains_style_vars() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$result = Renderer::render( array( 'number' => 1 ) );
		$this->assertStringContainsString( '--cb-columns-desktop', $result );
		$this->assertStringContainsString( '--cb-columns-tablet', $result );
		$this->assertStringContainsString( '--cb-columns-mobile', $result );
	}

	public function test_render_empty_query_shows_empty_state() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$result = Renderer::render( array( 'number' => 1, 'queryType' => 'manual', 'include' => array( 0 ) ) );
		$this->assertStringContainsString( 'cb-empty-state', $result );
		$this->assertStringContainsString( 'No products found.', $result );
	}

	public function test_render_wrapper_classes_include_layout_and_preset() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$result = Renderer::render( array( 'layout' => 'grid', 'preset' => 'classic' ) );
		$this->assertStringContainsString( 'cb-layout-grid', $result );
		$this->assertStringContainsString( 'cb-preset-classic', $result );
	}

	public function test_render_list_layout_adds_list_card_class() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$result = Renderer::render( array( 'layout' => 'list' ) );
		$this->assertStringContainsString( 'cb-layout-list', $result );
	}

	public function test_render_display_title_false_omits_title_markup() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$result = Renderer::render( array( 'display' => array( 'title' => false ) ) );
		$this->assertStringNotContainsString( 'cb-card__title', $result );
	}

	public function test_render_cards_returns_ul_with_grid_list_class() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$post_id = $this->factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );
		$product = wc_create_product(
			array(
				'id'         => $post_id,
				'name'       => 'Test Product',
				'price'      => '19.99',
				'regular_price' => '19.99',
			)
		);

		$query = new WP_Query(
			array(
				'post_type'      => 'product',
				'posts_per_page' => 1,
				'post_status'    => 'publish',
			)
		);

		$result = Renderer::render_cards( array(), $query );
		$this->assertStringContainsString( '<ul class="cb-grid__list"', $result );
		$this->assertStringContainsString( 'cb-card', $result );
		wp_reset_postdata();
	}

	public function test_render_cards_contains_one_li_per_product() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$this->factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );
		$this->factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		$query = new WP_Query(
			array(
				'post_type'      => 'product',
				'posts_per_page' => 10,
				'post_status'    => 'publish',
			)
		);

		$result = Renderer::render_cards( array(), $query );
		$li_count = substr_count( $result, '<li ' );
		$this->assertGreaterThanOrEqual( 2, $li_count );
		wp_reset_postdata();
	}
}
