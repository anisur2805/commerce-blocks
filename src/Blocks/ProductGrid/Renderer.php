<?php

namespace CommerceBlocks\Blocks\ProductGrid;

use CommerceBlocks\Assets\Assets;
use CommerceBlocks\Modules\Compare\CompareStore;
use CommerceBlocks\Modules\Wishlist\Wishlist;
use CommerceBlocks\Modules\Wishlist\WishlistStore;
use CommerceBlocks\Query\ProductQuery;
use CommerceBlocks\Support\StyleBuilder;
use CommerceBlocks\Support\Templates;

/**
 * Server-side renderer for commerce-blocks/product-grid.
 *
 * Produces the full SSR markup (wrapper chrome, filters, card list,
 * pagination, live region) and exposes render_cards() so the REST
 * endpoint can reuse the exact same card templates.
 */
class Renderer {

	/**
	 * The compare bar is fixed to the viewport and reports a page-level list, so
	 * only the first grid on the page emits it.
	 */
	private static bool $compare_shell_rendered = false;

	private const DISPLAY_DEFAULTS = array(
		'image'               => true,
		'title'               => true,
		'price'               => true,
		'rating'              => true,
		'categories'          => false,
		'description'         => false,
		'descriptionLength'   => 15,
		'secondaryImageHover' => false,
		'imageResolution'     => 'woocommerce_thumbnail',
		'addToCart'           => true,
		'quickView'           => false,
		'wishlist'            => false,
		'compare'             => false,
	);

	private const BADGES_DEFAULTS = array(
		'showBadge'     => true,
		'saleBadge'     => true,
		'saleBadgeText' => 'Sale',
		'newBadge'      => false,
		'newBadgeText'  => 'New',
		'newBadgeDays'  => 30,
		'badgePosition' => 'top-left',
		'badgeStyle'    => 'solid',
	);

	private const HOVER_DEFAULTS = array(
		'card'         => 'lift',
		'image'        => 'zoom',
		'quickActions' => true,
	);

	private const PAGINATION_DEFAULTS = array(
		'enable' => true,
		'type'   => 'numbers',
	);

	private const COLUMNS_DEFAULTS = array(
		'desktop' => 4,
		'tablet'  => 2,
		'mobile'  => 1,
	);

	/**
	 * Card presets. Must stay in step with the `preset` enum in block.json and
	 * the `.cb-preset-*` rules in style.scss — an unlisted value falls back to
	 * classic rather than emitting a class no stylesheet answers.
	 */
	public const PRESETS = array(
		'classic',
		'overlay',
		'minimal',
		'bordered',
		'spotlight',
		'split',
	);

	/**
	 * Block render_callback.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Inner block content (unused — dynamic block).
	 */
	public static function render( array $attributes, string $content = '' ): string {
		$attributes = self::normalize_attributes( $attributes );

		// Optional shareable URL state (first load only; JS takes over after).
		if ( $attributes['enableUrlState'] && isset( $_GET['cb_page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$attributes['page'] = absint( $_GET['cb_page'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		Assets::maybe_enqueue_icons( $attributes['display'] );

		// The hearts, the wishlist count and the recently-viewed list are all
		// per-visitor and rendered into the page itself. Full-page caches key on
		// the URL alone, so without this signal one shopper's saved products get
		// served to the next. DONOTCACHEPAGE is the flag WP Super Cache, W3 Total
		// Cache and Batcache all honour.
		$per_visitor = ! empty( $attributes['display']['wishlist'] )
			|| ! empty( $attributes['display']['compare'] )
			|| in_array( $attributes['queryType'], array( 'wishlist', 'recently_viewed' ), true );

		if ( $per_visitor && ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Deliberately unprefixed: DONOTCACHEPAGE is the shared contract WP Super Cache, W3 Total Cache, Batcache and others read. A prefixed constant would be read by nothing.
			define( 'DONOTCACHEPAGE', true );
		}

		$query = ProductQuery::build( $attributes );

		$layout       = $attributes['layout'];
		$preset       = $attributes['preset'];
		$hover        = $attributes['hover'];
		$pagination   = $attributes['pagination'];
		$columns      = $attributes['columns'];
		$max_pages    = (int) $query->max_num_pages;
		$current_page = max( 1, absint( $attributes['page'] ?? 1 ) );
		$found        = (int) $query->found_posts;

		$wrapper_classes = array(
			'cb-product-grid',
			'cb-layout-' . $layout,
			'cb-preset-' . $preset,
			'cb-hover-card-' . $hover['card'],
			'cb-hover-image-' . $hover['image'],
			'cb-badges-' . $attributes['badges']['badgeStyle'],
			'cb-badges-pos-' . $attributes['badges']['badgePosition'],
		);

		/**
		 * Filter the wrapper classes.
		 *
		 * @param string[] $wrapper_classes Wrapper class list.
		 * @param array    $attributes      Normalized block attributes.
		 */
		$wrapper_classes = apply_filters( 'commerce-blocks/card_classes', $wrapper_classes, $attributes );

		$context = self::build_context( $attributes, $max_pages );

		$output  = '<div ' . self::wrapper_attributes( $wrapper_classes, StyleBuilder::from_attributes( $attributes ) );
		$output .= ' data-wp-interactive="commerce-blocks"';
		$output .= " data-wp-context='" . esc_attr( wp_json_encode( $context ) ) . "'";
		$output .= ' data-current-page="' . esc_attr( (string) $current_page ) . '"';
		$output .= ' data-max-pages="' . esc_attr( (string) $max_pages ) . '"';
		$output .= ' data-query-type="' . esc_attr( $attributes['queryType'] ) . '"';
		$output .= '>';

		// Toolbar cluster: wishlist link + view switcher.
		$output .= self::render_toolbar_end( $attributes, $layout );

		// Filters bar. Not every grid is a catalogue: a wishlist or a
		// recently-viewed page is a short, personal list where a category and
		// price filter is chrome around four products.
		if ( $attributes['enableFilters'] ) {
			$output .= self::render_filters_bar();
		}

		// Live region for result announcements.
		$output .= '<div class="cb-live-region screen-reader-text" role="status" aria-live="polite" data-wp-text="state.announcement">';
		/* translators: %d: number of products */
		$output .= esc_html( sprintf( __( 'Showing %d products', 'commerce-blocks' ), $found ) );
		$output .= '</div>';

		// Grid list (or empty state).
		$output .= '<div class="cb-grid" data-wp-class--cb-is-loading="state.isLoading">';
		if ( $query->have_posts() ) {
			$output .= self::render_cards( $attributes, $query );
		} else {
			$output .= self::capture_template( 'states-empty.php', array() );
		}
		$output .= '</div>';

		// Error state (hidden until needed).
		$output .= '<div class="cb-error-region" hidden data-wp-bind--hidden="!state.hasError">';
		$output .= self::capture_template( 'states-error.php', array() );
		$output .= '</div>';

		// Pagination.
		if ( $pagination['enable'] && $max_pages > 1 ) {
			$output .= '<div class="cb-pagination-region" data-pagination-type="' . esc_attr( $pagination['type'] ) . '">';
			if ( 'numbers' === $pagination['type'] ) {
				$output .= self::capture_template(
					'pagination-numbers.php',
					array(
						'commerce_blocks_current_page' => $current_page,
						'commerce_blocks_max_pages'    => $max_pages,
					)
				);
			} else {
				// load_more + infinite_scroll share the button; infinite adds an observer.
				$output .= self::capture_template(
					'pagination-load-more.php',
					array(
						'commerce_blocks_current_page' => $current_page,
						'commerce_blocks_max_pages'    => $max_pages,
						'commerce_blocks_infinite'     => 'infinite_scroll' === $pagination['type'],
					)
				);
			}
			$output .= '</div>';
		}

		// Quick View modal shell — one per block, populated on demand.
		if ( ! empty( $attributes['display']['quickView'] ) ) {
			$output .= self::render_quick_view_shell();
		}

		$output .= self::render_compare_shell( $attributes );

		$output .= '</div>';

		self::register_interactivity_state();

		return $output;
	}

	/**
	 * Compare bar and drawer, rendered at most once per page.
	 *
	 * The bar is fixed to the viewport, so a second copy from a second grid would
	 * sit on top of the first. It is also a page-level object rather than a block
	 * one: the list it reports is the visitor's, not this grid's.
	 *
	 * The count is server-rendered and the bar's `hidden` follows it, so a
	 * returning visitor sees their comparison immediately instead of watching the
	 * bar appear a moment after the page settles.
	 *
	 * @param array $attributes Normalized attributes.
	 */
	private static function render_compare_shell( array $attributes ): string {
		if ( empty( $attributes['display']['compare'] ) || self::$compare_shell_rendered ) {
			return '';
		}

		self::$compare_shell_rendered = true;

		$count = CompareStore::count();

		$output  = '<div class="cb-compare" data-cb-compare>';
		$output .= '<div class="cb-compare__bar" data-cb-compare-bar' . ( $count > 0 ? '' : ' hidden' ) . '>';
		$output .= '<p class="cb-compare__status">';
		$output .= '<span class="cb-compare__count" data-cb-compare-count>' . esc_html( number_format_i18n( $count ) ) . '</span> ';
		$output .= '<span>' . esc_html__( 'selected to compare', 'commerce-blocks' ) . '</span>';
		$output .= '</p>';
		$output .= '<button type="button" class="cb-compare__open" data-cb-compare-open>' . esc_html__( 'Compare', 'commerce-blocks' ) . '</button>';
		$output .= '<button type="button" class="cb-compare__clear" data-cb-compare-clear>' . esc_html__( 'Clear', 'commerce-blocks' ) . '</button>';
		$output .= '</div>';

		$output .= '<div class="cb-compare__panel" data-cb-compare-panel hidden>';
		$output .= '<div class="cb-compare__backdrop" data-cb-compare-close></div>';
		$output .= '<div class="cb-compare__dialog" role="dialog" aria-modal="true" aria-labelledby="cb-compare-title" tabindex="-1">';
		$output .= '<div class="cb-compare__header">';
		$output .= '<h2 class="cb-compare__title" id="cb-compare-title">' . esc_html__( 'Compare products', 'commerce-blocks' ) . '</h2>';
		$output .= '<button type="button" class="cb-compare__close" data-cb-compare-close>';
		$output .= '<span class="screen-reader-text">' . esc_html__( 'Close comparison', 'commerce-blocks' ) . '</span>';
		$output .= '<span aria-hidden="true">&times;</span>';
		$output .= '</button>';
		$output .= '</div>';
		$output .= '<div class="cb-compare__body" data-cb-compare-body aria-live="polite"></div>';
		$output .= '</div>';
		$output .= '</div>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Empty Quick View dialog, rendered once per block.
	 *
	 * The panel body arrives from the REST endpoint on first open, so the shell
	 * ships no product markup. `hidden` keeps it out of the accessibility tree
	 * until opened; the heading id matches the `<h2>` the panel template emits.
	 */
	private static function render_quick_view_shell(): string {
		$output  = '<div class="cb-quick-view" data-cb-quick-view hidden>';
		$output .= '<div class="cb-quick-view__backdrop" data-wp-on--click="actions.closeQuickView"></div>';
		$output .= '<div class="cb-quick-view__dialog" role="dialog" aria-modal="true" aria-labelledby="cb-quick-view-title" tabindex="-1">';
		$output .= '<button type="button" class="cb-quick-view__close" data-wp-on--click="actions.closeQuickView">';
		$output .= '<span class="screen-reader-text">' . esc_html__( 'Close Quick View', 'commerce-blocks' ) . '</span>';
		$output .= '<span aria-hidden="true">&times;</span>';
		$output .= '</button>';
		$output .= '<div class="cb-quick-view__body" data-cb-quick-view-body aria-live="polite"></div>';
		$output .= '</div>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Build the opening wrapper attributes, honouring block supports.
	 *
	 * The wrapper used to be hand-assembled, which silently discarded everything
	 * declared under `supports` in block.json — align, spacing and the user's
	 * Additional CSS class never reached the frontend. get_block_wrapper_attributes()
	 * merges our own classes and CSS custom properties with the ones core derives
	 * from those supports.
	 *
	 * It only works while a block is actually rendering; when render() is called
	 * directly (REST re-render, tests) there is no block context, so fall back to
	 * emitting our own attributes.
	 *
	 * @param string[] $classes   Plugin-generated wrapper classes.
	 * @param string   $css_text  Raw CSS declarations (no `style=` wrapper).
	 */
	private static function wrapper_attributes( array $classes, string $css_text ): string {
		$classes    = array_map( 'sanitize_html_class', $classes );
		$class_attr = implode( ' ', $classes );

		if ( function_exists( 'get_block_wrapper_attributes' ) && null !== \WP_Block_Supports::$block_to_render ) {
			$extra = array( 'class' => $class_attr );
			if ( '' !== $css_text ) {
				$extra['style'] = $css_text;
			}

			return get_block_wrapper_attributes( $extra );
		}

		$attributes = 'class="' . esc_attr( $class_attr ) . '"';
		if ( '' !== $css_text ) {
			$attributes .= ' style="' . esc_attr( $css_text ) . '"';
		}

		return $attributes;
	}

	/**
	 * Render the card list (<ul> + cards) for a query. Shared with REST.
	 *
	 * @param array     $attributes Normalized attributes.
	 * @param \WP_Query $query      Products query.
	 */
	public static function render_cards( array $attributes, \WP_Query $query ): string {
		$attributes = self::normalize_attributes( $attributes );
		$layout     = $attributes['layout'];

		/**
		 * Filter which card template is used.
		 *
		 * @param string $template Template file name.
		 * @param string $layout   Current layout (grid|list).
		 */
		$card_template = apply_filters(
			'commerce-blocks/card_template',
			'list' === $layout ? 'product-card-list.php' : 'product-card.php',
			$layout
		);

		$output = '<ul class="cb-grid__list" data-cb-list>';

		while ( $query->have_posts() ) {
			$query->the_post();

			if ( ! function_exists( 'wc_get_product' ) ) {
				break;
			}

			$product = wc_get_product( get_the_ID() );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			// Woo loop convention: templates may rely on global $product. The name
			// is fixed by WooCommerce — prefixing it would break every Woo template
			// function and third-party card override that reads it.
			$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

			$card_classes = array( 'cb-card' );
			if ( 'list' === $layout ) {
				$card_classes[] = 'cb-card--list';
			}

			/** This filter is documented in src/Blocks/ProductGrid/Renderer.php */
			$card_classes = apply_filters( 'commerce-blocks/card_classes', $card_classes, $attributes );

			/**
			 * Fires before a product card.
			 *
			 * @param array      $attributes Normalized block attributes.
			 * @param \WC_Product $product   Current product.
			 */
			do_action( 'commerce-blocks/before_card', $attributes, $product );

			$output .= self::capture_template(
				$card_template,
				array(
					'commerce_blocks_product'    => $product,
					'commerce_blocks_display'    => $attributes['display'],
					'commerce_blocks_badges'     => $attributes['badges'],
					'commerce_blocks_attributes' => $attributes,
					'commerce_blocks_classes'    => $card_classes,
				)
			);

			/**
			 * Fires after a product card.
			 *
			 * @param array      $attributes Normalized block attributes.
			 * @param \WC_Product $product   Current product.
			 */
			do_action( 'commerce-blocks/after_card', $attributes, $product );
		}

		wp_reset_postdata();

		$output .= '</ul>';

		return $output;
	}

	/**
	 * Normalize attributes, deep-merging nested object defaults.
	 *
	 * @param array $attributes Raw attributes.
	 * @return array
	 */
	public static function normalize_attributes( array $attributes ): array {
		$attributes = wp_parse_args(
			$attributes,
			array(
				'queryType'          => 'recent',
				'number'             => 12,
				'page'               => 1,
				'categories'         => array(),
				'tags'               => array(),
				'include'            => array(),
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Not a query call: this is the default value for the block's "exclude" attribute. ProductQuery caps the list at ProductQuery::MAX_ID_LIST before it ever reaches post__not_in.
				'exclude'            => array(),
				'orderBy'            => 'date',
				'order'              => 'DESC',
				'excludeOutOfStock'  => false,
				'excludeNoImage'     => false,
				'layout'             => 'grid',
				'enableViewSwitcher' => true,
				'enableFilters'      => true,
				'columns'            => self::COLUMNS_DEFAULTS,
				'gap'                => 24,
				'preset'             => 'classic',
				'display'            => self::DISPLAY_DEFAULTS,
				'badges'             => self::BADGES_DEFAULTS,
				'hover'              => self::HOVER_DEFAULTS,
				'pagination'         => self::PAGINATION_DEFAULTS,
				'style'              => array(),
				'typography'         => array(),
				'enableUrlState'     => true,
			)
		);

		$attributes['display']    = wp_parse_args( is_array( $attributes['display'] ) ? $attributes['display'] : array(), self::DISPLAY_DEFAULTS );
		$attributes['badges']     = wp_parse_args( is_array( $attributes['badges'] ) ? $attributes['badges'] : array(), self::BADGES_DEFAULTS );
		$attributes['hover']      = wp_parse_args( is_array( $attributes['hover'] ) ? $attributes['hover'] : array(), self::HOVER_DEFAULTS );
		$attributes['pagination'] = wp_parse_args( is_array( $attributes['pagination'] ) ? $attributes['pagination'] : array(), self::PAGINATION_DEFAULTS );
		$attributes['columns']    = wp_parse_args( is_array( $attributes['columns'] ) ? $attributes['columns'] : array(), self::COLUMNS_DEFAULTS );
		$attributes['style']      = is_array( $attributes['style'] ) ? $attributes['style'] : array();
		// Left un-merged with defaults on purpose: StyleBuilder emits only the
		// values an author set, so an empty typography object has to stay empty.
		$attributes['typography'] = is_array( $attributes['typography'] ) ? $attributes['typography'] : array();

		// Clamp/sanitize scalars.
		$attributes['number'] = min( 48, max( 1, absint( $attributes['number'] ) ) );
		$attributes['page']   = max( 1, absint( $attributes['page'] ) );
		$attributes['gap']    = min( 120, max( 0, absint( $attributes['gap'] ) ) );

		if ( ! in_array( $attributes['layout'], array( 'grid', 'list' ), true ) ) {
			$attributes['layout'] = 'grid';
		}
		if ( ! in_array( $attributes['preset'], self::PRESETS, true ) ) {
			$attributes['preset'] = 'classic';
		}
		if ( ! in_array( $attributes['pagination']['type'], array( 'numbers', 'load_more', 'infinite_scroll' ), true ) ) {
			$attributes['pagination']['type'] = 'numbers';
		}

		$image_sizes = array( 'woocommerce_thumbnail', 'woocommerce_single', 'medium', 'large', 'full' );
		if ( ! in_array( $attributes['display']['imageResolution'], $image_sizes, true ) ) {
			$attributes['display']['imageResolution'] = 'woocommerce_thumbnail';
		}

		return $attributes;
	}

	/**
	 * Per-block Interactivity API context.
	 *
	 * @param array $attributes Normalized attributes.
	 * @param int   $max_pages  Total pages for the initial query.
	 * @return array
	 */
	private static function build_context( array $attributes, int $max_pages ): array {
		return array(
			'perPage'        => $attributes['number'],
			'maxPages'       => $max_pages,
			'paginationType' => $attributes['pagination']['type'],
			'enableUrlState' => $attributes['enableUrlState'],
			// Attributes the REST endpoint needs to re-render matching cards.
			'query'          => array(
				'queryType'         => $attributes['queryType'],
				'categories'        => array_map( 'absint', (array) $attributes['categories'] ),
				'tags'              => array_map( 'absint', (array) $attributes['tags'] ),
				'include'           => array_map( 'absint', (array) $attributes['include'] ),
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Not a query call: this serialises the block's "exclude" attribute into the Interactivity context so the REST endpoint can rebuild a matching query. The list is absint()-sanitised here and capped at ProductQuery::MAX_ID_LIST before use.
				'exclude'           => array_map( 'absint', (array) $attributes['exclude'] ),
				'orderBy'           => $attributes['orderBy'],
				'order'             => $attributes['order'],
				'excludeOutOfStock' => (bool) $attributes['excludeOutOfStock'],
				'excludeNoImage'    => (bool) $attributes['excludeNoImage'],
			),
			'render'         => array(
				'layout'  => $attributes['layout'],
				'display' => $attributes['display'],
				'badges'  => $attributes['badges'],
				'style'   => $attributes['style'],
				'preset'  => $attributes['preset'],
				'hover'   => $attributes['hover'],
			),
		);
	}

	/**
	 * Register global Interactivity API state (once per request).
	 */
	private static function register_interactivity_state(): void {
		if ( ! function_exists( 'wp_interactivity_state' ) ) {
			return;
		}

		wp_interactivity_state(
			'commerce-blocks',
			array(
				'isLoading'    => false,
				'hasError'     => false,
				'announcement' => '',
				'i18n'         => array(
					/* translators: %d: number of products */
					'showingProducts' => __( 'Showing %d products', 'commerce-blocks' ),
					'loading'         => __( 'Loading products…', 'commerce-blocks' ),
					'error'           => __( 'Couldn’t load products.', 'commerce-blocks' ),
					'retry'           => __( 'Retry', 'commerce-blocks' ),
					'empty'           => __( 'No products found.', 'commerce-blocks' ),
					'added'           => __( 'Added to cart', 'commerce-blocks' ),
					'endOfResults'    => __( 'You’ve reached the end.', 'commerce-blocks' ),
					'quickViewOpened' => __( 'Quick view opened.', 'commerce-blocks' ),
					'quickViewError'  => __( 'Couldn’t load this product.', 'commerce-blocks' ),
					'wishlistAdd'     => __( 'Add to wishlist', 'commerce-blocks' ),
					'wishlistRemove'  => __( 'Remove from wishlist', 'commerce-blocks' ),
					'wishlistAdded'   => __( 'Added to wishlist', 'commerce-blocks' ),
					'wishlistRemoved' => __( 'Removed from wishlist', 'commerce-blocks' ),
					'wishlistFailed'  => __( 'Could not update your wishlist.', 'commerce-blocks' ),
					'compareAdd'      => __( 'Add to comparison', 'commerce-blocks' ),
					'compareRemove'   => __( 'Remove from comparison', 'commerce-blocks' ),
					'compareAdded'    => __( 'Added to comparison', 'commerce-blocks' ),
					'compareRemoved'  => __( 'Removed from comparison', 'commerce-blocks' ),
					'compareCleared'  => __( 'Comparison cleared', 'commerce-blocks' ),
					'compareOpened'   => __( 'Comparison opened.', 'commerce-blocks' ),
					'compareFailed'   => __( 'Could not update your comparison.', 'commerce-blocks' ),
				),
			)
		);
	}

	/**
	 * The toolbar's trailing control cluster.
	 *
	 * The wishlist link and the view switcher share one cell so they read as a
	 * single control band rather than two independently placed widgets. Emits
	 * nothing when neither is present, so the grid keeps its own top edge.
	 *
	 * @param array  $attributes Normalized attributes.
	 * @param string $layout     Current layout.
	 */
	private static function render_toolbar_end( array $attributes, string $layout ): string {
		$wishlist = self::render_wishlist_link( $attributes );
		$switcher = $attributes['enableViewSwitcher'] ? self::render_view_switcher( $layout ) : '';

		if ( '' === $wishlist && '' === $switcher ) {
			return '';
		}

		return '<div class="cb-toolbar-end">' . $wishlist . $switcher . '</div>';
	}

	/**
	 * "Wishlist (n)" link to the configured wishlist page.
	 *
	 * Saving a product is worthless if there is nowhere to go and look at what
	 * was saved. Hidden on the wishlist page itself — a link to the page you are
	 * already on is noise — and when no page is configured, since the alternative
	 * is sending shoppers to a 404.
	 *
	 * The count is server-rendered so it is correct on first paint; view.ts keeps
	 * it in step with later toggles.
	 *
	 * @param array $attributes Normalized attributes.
	 */
	private static function render_wishlist_link( array $attributes ): string {
		if ( empty( $attributes['display']['wishlist'] ) || 'wishlist' === $attributes['queryType'] ) {
			return '';
		}

		$url = Wishlist::page_url();

		if ( '' === $url ) {
			return '';
		}

		$count = WishlistStore::count();

		$output  = '<a class="cb-wishlist-link" href="' . esc_url( $url ) . '" data-cb-wishlist-link>';
		$output .= '<span aria-hidden="true" class="dashicons dashicons-heart"></span>';
		$output .= '<span class="cb-wishlist-link__label">' . esc_html__( 'Wishlist', 'commerce-blocks' ) . '</span>';
		$output .= '<span class="cb-wishlist-link__count" data-cb-wishlist-count>' . esc_html( number_format_i18n( $count ) ) . '</span>';
		$output .= '</a>';

		return $output;
	}

	/**
	 * Grid/List switcher markup.
	 *
	 * @param string $current_layout Current layout.
	 */
	private static function render_view_switcher( string $current_layout ): string {
		$output  = '<div class="cb-view-switcher" role="group" aria-label="' . esc_attr__( 'Layout view', 'commerce-blocks' ) . '">';
		$output .= '<button type="button" class="cb-view-switcher__button' . ( 'grid' === $current_layout ? ' is-active' : '' ) . '" data-view="grid" aria-pressed="' . ( 'grid' === $current_layout ? 'true' : 'false' ) . '" data-wp-on--click="actions.switchView" data-wp-class--is-active="state.isGridView">';
		$output .= '<span aria-hidden="true" class="dashicons dashicons-grid-view"></span>';
		$output .= '<span class="screen-reader-text">' . esc_html__( 'Grid view', 'commerce-blocks' ) . '</span>';
		$output .= '</button>';
		$output .= '<button type="button" class="cb-view-switcher__button' . ( 'list' === $current_layout ? ' is-active' : '' ) . '" data-view="list" aria-pressed="' . ( 'list' === $current_layout ? 'true' : 'false' ) . '" data-wp-on--click="actions.switchView" data-wp-class--is-active="!state.isGridView">';
		$output .= '<span aria-hidden="true" class="dashicons dashicons-list-view"></span>';
		$output .= '<span class="screen-reader-text">' . esc_html__( 'List view', 'commerce-blocks' ) . '</span>';
		$output .= '</button>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Filters bar markup (category, tag, price, on-sale, search).
	 */
	private static function render_filters_bar(): string {
		$categories = array();
		$tags       = array();

		if ( function_exists( 'get_terms' ) ) {
			$categories = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
					'number'     => 100,
				)
			);
			$tags       = get_terms(
				array(
					'taxonomy'   => 'product_tag',
					'hide_empty' => true,
					'number'     => 100,
				)
			);

			if ( is_wp_error( $categories ) ) {
				$categories = array();
			}
			if ( is_wp_error( $tags ) ) {
				$tags = array();
			}
		}

		return self::capture_template(
			'filters-bar.php',
			array(
				'commerce_blocks_categories' => $categories,
				'commerce_blocks_tags'       => $tags,
			)
		);
	}

	/**
	 * Render a template to a string.
	 *
	 * @param string $template_name Template file name.
	 * @param array  $args          Variables exposed to the template.
	 */
	private static function capture_template( string $template_name, array $args ): string {
		ob_start();
		Templates::render( $template_name, $args );
		return (string) ob_get_clean();
	}
}
