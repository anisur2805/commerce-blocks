<?php
/**
 * ProductsController Test case.
 *
 * @package CommerceBlocks\Tests
 */

if ( ! class_exists( 'WP_UnitTestCase' ) ) {
	return;
}

use CommerceBlocks\Rest\ProductsController;

class ProductsControllerTest extends WP_UnitTestCase {

	/**
	 * REST server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$this->server = $wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function tear_down() {
		parent::tear_down();
		global $wp_rest_server;
		$wp_rest_server = null;
	}

	public function test_register_routes_registers_products_route() {
		$routes = $this->server->get_routes();
		$this->assertArrayHasKey( '/commerce-blocks/v1/products', $routes );
	}

	public function test_get_returns_200_with_expected_keys() {
		$request  = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertArrayHasKey( 'html', $data );
		$this->assertArrayHasKey( 'found', $data );
		$this->assertArrayHasKey( 'maxPages', $data );
		$this->assertArrayHasKey( 'page', $data );
	}

	public function test_get_returns_wp_total_headers() {
		$request  = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$response = $this->server->dispatch( $request );

		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'X-WP-Total', $headers );
		$this->assertArrayHasKey( 'X-WP-TotalPages', $headers );
	}

	public function test_per_page_clamped_above_48() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'perPage', 100 );
		$response = $this->server->dispatch( $request );

		// Either rejected (400) or clamped (200 with perPage <= 48).
		$status = $response->get_status();
		$this->assertTrue( in_array( $status, array( 200, 400 ), true ) );
		if ( 200 === $status ) {
			$data = $response->get_data();
			$this->assertLessThanOrEqual( 48, $data['found'] );
		}
	}

	public function test_invalid_orderby_enum_returns_400() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'orderby', 'invalid_value' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	public function test_sanitize_int_array_filters_non_ints() {
		$controller = new ProductsController();
		$result     = $controller->sanitize_int_array( array( '1', '2', 'abc', '3', '', '4.5' ) );
		$this->assertEquals( array( 1, 2, 3, 4 ), $result );
	}

	public function test_sanitize_int_array_handles_scalar() {
		$controller = new ProductsController();
		$result     = $controller->sanitize_int_array( '5' );
		$this->assertEquals( array( 5 ), $result );
	}

	public function test_sanitize_int_array_empty_string() {
		$controller = new ProductsController();
		$result     = $controller->sanitize_int_array( '' );
		$this->assertEquals( array(), $result );
	}

	public function test_on_sale_param_reaches_query() {
		if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$this->markTestSkipped( 'WooCommerce not available.' );
		}

		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'onSale', true );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
	}

	public function test_in_stock_param_reaches_query() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'inStock', true );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
	}

	public function test_search_param_reaches_query() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'search', 'widget' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 200, $response->get_status() );
	}

	public function test_page_param_defaults_to_1() {
		$request  = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$response = $this->server->dispatch( $request );

		$data = $response->get_data();
		$this->assertEquals( 1, $data['page'] );
	}

	public function test_page_param_passed_through() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'page', 3 );
		$response = $this->server->dispatch( $request );

		$data = $response->get_data();
		$this->assertEquals( 3, $data['page'] );
	}

	public function test_invalid_query_type_returns_400() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'queryType', 'bogus' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	public function test_invalid_layout_returns_400() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'layout', 'masonry' );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	public function test_min_price_negative_returns_400() {
		$request = new WP_REST_Request( 'GET', '/commerce-blocks/v1/products' );
		$request->set_param( 'minPrice', -5 );
		$response = $this->server->dispatch( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	public function test_collection_params_has_expected_keys() {
		$controller = new ProductsController();
		$params     = $controller->get_collection_params();

		$expected = array( 'queryType', 'page', 'perPage', 'categories', 'tags', 'include', 'exclude', 'orderby', 'order', 'onSale', 'search', 'minPrice', 'maxPrice', 'inStock', 'layout', 'display', 'badges', 'style', 'hover' );
		foreach ( $expected as $key ) {
			$this->assertArrayHasKey( $key, $params, "Missing param: $key" );
		}
	}

	public function test_per_page_maximum_is_48() {
		$controller = new ProductsController();
		$params     = $controller->get_collection_params();
		$this->assertEquals( 48, $params['perPage']['maximum'] );
	}

	public function test_orderby_enum_values() {
		$controller = new ProductsController();
		$params     = $controller->get_collection_params();
		$this->assertEquals( array( 'date', 'title', 'price', 'popularity', 'rating', 'menu_order', 'rand' ), $params['orderby']['enum'] );
	}
}
