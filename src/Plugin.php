<?php

namespace CommerceBlocks;

use CommerceBlocks\Admin\Settings;
use CommerceBlocks\Assets\Assets;
use CommerceBlocks\Blocks\ProductGrid\Block;
use CommerceBlocks\Blocks\ProductGrid\Patterns;
use CommerceBlocks\Modules\ModuleRegistry;
use CommerceBlocks\Modules\Compare\Compare;
use CommerceBlocks\Modules\Wishlist\Wishlist;
use CommerceBlocks\Rest\CompareController;
use CommerceBlocks\Rest\ProductsController;
use CommerceBlocks\Rest\QuickViewController;
use CommerceBlocks\Rest\WishlistController;

class Plugin {
	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		add_action( 'init', array( $this, 'on_init' ) );
		add_action( 'enqueue_block_assets', array( $this, 'on_enqueue_block_assets' ) );
		add_action( 'rest_api_init', array( $this, 'on_rest_api_init' ) );
		add_action( 'before_woocommerce_init', array( $this, 'on_before_woocommerce_init' ) );
		add_filter( 'block_categories_all', array( $this, 'on_block_categories' ) );
	}

	public function on_init(): void {
		// No load_plugin_textdomain() call: discouraged since WP 4.6. Core loads
		// translations just-in-time from the "Text Domain" / "Domain Path" plugin
		// headers and from WP_LANG_DIR/plugins, which covers both WordPress.org
		// language packs and any locally bundled .mo files under /languages.
		Block::register();
		Patterns::register();

		register_block_pattern_category(
			'commerce-blocks',
			array( 'label' => __( 'Commerce Blocks', 'commerce-blocks' ) )
		);

		ModuleRegistry::instance()->register( new Wishlist() );
		ModuleRegistry::instance()->register( new Compare() );
		ModuleRegistry::instance()->boot_all();
		Settings::instance()->init();

		do_action( 'commerce-blocks/registered' );
	}

	/**
	 * Localize runtime config only where the block is present.
	 * Script/style enqueuing is handled declaratively via block.json.
	 */
	public function on_enqueue_block_assets(): void {
		if ( has_block( 'commerce-blocks/product-grid' ) ) {
			Assets::localize_frontend();
		}
	}

	public function on_block_categories( array $categories ): array {
		return array_merge(
			$categories,
			array(
				array(
					'slug'  => 'commerce-blocks',
					'title' => __( 'Commerce Blocks', 'commerce-blocks' ),
				),
			)
		);
	}

	public function on_rest_api_init(): void {
		( new ProductsController() )->register_routes();
		( new QuickViewController() )->register_routes();
		( new WishlistController() )->register_routes();
		( new CompareController() )->register_routes();
	}

	public function on_before_woocommerce_init(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				COMMERCE_BLOCKS_FILE,
				true
			);
		}
	}
}
