<?php
/**
 * Quick View panel contents.
 *
 * Rendered by the REST endpoint and injected into the block's modal shell with
 * innerHTML. Interactivity API directives are deliberately absent: the runtime
 * only hydrates markup present at page load, so the view script binds real
 * listeners to the `data-cb-qv-*` hooks below instead.
 *
 * Override in your theme: yourtheme/commerce-blocks/quick-view.php
 *
 * @var \WC_Product $commerce_blocks_product Current product.
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $commerce_blocks_product ) || ! $commerce_blocks_product instanceof WC_Product ) {
	return;
}

/**
 * Maximum number of thumbnails rendered.
 *
 * Eight keeps the strip to two rows of four at the panel's usual width, and
 * caps the payload: every thumb carries a full-size src/srcset/sizes triple, so
 * an unbounded gallery would bloat the injected HTML for images most shoppers
 * never reach. The full gallery stays one click away on the product page.
 */
$commerce_blocks_thumb_limit = 8;

// Featured image first so the shopper can always get back to it, then the
// gallery. De-duplicated because stores sometimes repeat the featured image.
$commerce_blocks_image_id  = (int) $commerce_blocks_product->get_image_id();
$commerce_blocks_thumb_ids = array();

if ( 0 < $commerce_blocks_image_id ) {
	$commerce_blocks_thumb_ids[] = $commerce_blocks_image_id;
}

foreach ( $commerce_blocks_product->get_gallery_image_ids() as $commerce_blocks_gallery_id ) {
	$commerce_blocks_gallery_id = (int) $commerce_blocks_gallery_id;

	if ( 0 < $commerce_blocks_gallery_id && ! in_array( $commerce_blocks_gallery_id, $commerce_blocks_thumb_ids, true ) ) {
		$commerce_blocks_thumb_ids[] = $commerce_blocks_gallery_id;
	}
}

$commerce_blocks_thumb_ids = array_slice( $commerce_blocks_thumb_ids, 0, $commerce_blocks_thumb_limit );

// A single image has nothing to switch between, so no controls are rendered.
$commerce_blocks_thumb_total = count( $commerce_blocks_thumb_ids );

if ( 2 > $commerce_blocks_thumb_total ) {
	$commerce_blocks_thumb_ids = array();
}

$commerce_blocks_is_external   = $commerce_blocks_product->is_type( 'external' );
$commerce_blocks_needs_options = $commerce_blocks_product->is_type( array( 'variable', 'grouped' ) );

// Only single-purchase products can be added straight from the panel. Variable
// and grouped products need pickers that belong on the full product page, and
// external products hand off to a third-party URL, so those get their own
// controls below instead of pretending a generic button works.
$commerce_blocks_can_add = $commerce_blocks_product->is_purchasable()
	&& $commerce_blocks_product->is_in_stock()
	&& ! $commerce_blocks_needs_options
	&& ! $commerce_blocks_is_external;

$commerce_blocks_options_notice = '';

if ( $commerce_blocks_product->is_type( 'variable' ) ) {
	$commerce_blocks_options_notice = __( 'This product has options to choose from. Pick your combination on the full product page.', 'commerce-blocks' );
} elseif ( $commerce_blocks_product->is_type( 'grouped' ) ) {
	$commerce_blocks_options_notice = __( 'This is a grouped product. Choose which items you want on the full product page.', 'commerce-blocks' );
}

// Quantity bounds straight from the product. get_max_purchase_quantity()
// already returns -1 for "unlimited" and folds in stock, but stock is checked
// again so a backorder setting change cannot let the field overshoot.
$commerce_blocks_show_qty = $commerce_blocks_can_add && ! $commerce_blocks_product->is_sold_individually();
$commerce_blocks_qty_min  = max( 1, (int) $commerce_blocks_product->get_min_purchase_quantity() );
$commerce_blocks_qty_max  = (int) $commerce_blocks_product->get_max_purchase_quantity();

if ( $commerce_blocks_product->managing_stock() && ! $commerce_blocks_product->backorders_allowed() ) {
	$commerce_blocks_stock_left = $commerce_blocks_product->get_stock_quantity();

	if ( null !== $commerce_blocks_stock_left && ( 1 > $commerce_blocks_qty_max || (int) $commerce_blocks_stock_left < $commerce_blocks_qty_max ) ) {
		$commerce_blocks_qty_max = (int) $commerce_blocks_stock_left;
	}
}

$commerce_blocks_qty_value = $commerce_blocks_qty_min;

if ( 0 < $commerce_blocks_qty_max && $commerce_blocks_qty_max < $commerce_blocks_qty_value ) {
	$commerce_blocks_qty_value = $commerce_blocks_qty_max;
}

$commerce_blocks_qty_id = 'cb-quick-view-qty-' . $commerce_blocks_product->get_id();

// Three distinct stock states. Backorder is its own state because "you can buy
// it but it will not ship today" is not the same promise as "in stock".
$commerce_blocks_stock_status = $commerce_blocks_product->get_stock_status();
$commerce_blocks_stock_qty    = $commerce_blocks_product->managing_stock()
	? $commerce_blocks_product->get_stock_quantity()
	: null;

// Percentage is only computed where both numbers are real. Variable and
// grouped products expose a price range, not a single regular price, so they
// get the badge without a figure rather than an invented one.
$commerce_blocks_sale_percent = 0;

if ( $commerce_blocks_product->is_on_sale() && ! $commerce_blocks_needs_options ) {
	$commerce_blocks_regular_price = (float) $commerce_blocks_product->get_regular_price();
	$commerce_blocks_active_price  = (float) $commerce_blocks_product->get_price();

	if ( 0 < $commerce_blocks_regular_price && 0 < $commerce_blocks_active_price && $commerce_blocks_active_price < $commerce_blocks_regular_price ) {
		$commerce_blocks_sale_percent = (int) round( ( ( $commerce_blocks_regular_price - $commerce_blocks_active_price ) / $commerce_blocks_regular_price ) * 100 );
	}
}

// Taxonomies live in the term tables, not product meta, so this stays
// HPOS-safe. Variations inherit their parent's terms.
$commerce_blocks_term_owner_id = $commerce_blocks_product->get_parent_id()
	? $commerce_blocks_product->get_parent_id()
	: $commerce_blocks_product->get_id();

$commerce_blocks_terms = array();

foreach ( array( 'product_cat', 'product_tag' ) as $commerce_blocks_taxonomy ) {
	$commerce_blocks_found = get_the_terms( $commerce_blocks_term_owner_id, $commerce_blocks_taxonomy );

	if ( ! is_array( $commerce_blocks_found ) ) {
		continue;
	}

	foreach ( $commerce_blocks_found as $commerce_blocks_term ) {
		$commerce_blocks_term_link = get_term_link( $commerce_blocks_term );

		if ( is_wp_error( $commerce_blocks_term_link ) ) {
			continue;
		}

		$commerce_blocks_terms[] = array(
			'taxonomy' => $commerce_blocks_taxonomy,
			'name'     => $commerce_blocks_term->name,
			'link'     => $commerce_blocks_term_link,
		);
	}
}

$commerce_blocks_description = $commerce_blocks_product->get_short_description();
if ( '' === $commerce_blocks_description ) {
	$commerce_blocks_description = $commerce_blocks_product->get_description();
}
?>
<div class="cb-quick-view__layout">
	<div class="cb-quick-view__media">
		<?php
		if ( 0 < $commerce_blocks_image_id ) {
			echo $commerce_blocks_product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes.
				'woocommerce_single',
				array(
					'class'           => 'cb-quick-view__image',
					'decoding'        => 'async',
					'data-cb-qv-main' => '',
				)
			);
		} else {
			?>
			<img
				class="cb-quick-view__image"
				data-cb-qv-main=""
				src="<?php echo esc_url( wc_placeholder_img_src( 'woocommerce_single' ) ); ?>"
				alt=""
				decoding="async"
			/>
			<?php
		}

		if ( ! empty( $commerce_blocks_thumb_ids ) ) :
			?>
			<ul class="cb-quick-view__thumbs">
				<?php
				foreach ( $commerce_blocks_thumb_ids as $commerce_blocks_index => $commerce_blocks_thumb_id ) :
					$commerce_blocks_full = wp_get_attachment_image_src( $commerce_blocks_thumb_id, 'woocommerce_single' );

					if ( ! is_array( $commerce_blocks_full ) || empty( $commerce_blocks_full[0] ) ) {
						continue;
					}

					$commerce_blocks_full_srcset = wp_get_attachment_image_srcset( $commerce_blocks_thumb_id, 'woocommerce_single' );
					$commerce_blocks_full_sizes  = wp_get_attachment_image_sizes( $commerce_blocks_thumb_id, 'woocommerce_single' );
					$commerce_blocks_full_alt    = trim( (string) get_post_meta( $commerce_blocks_thumb_id, '_wp_attachment_image_alt', true ) );

					if ( '' === $commerce_blocks_full_alt ) {
						$commerce_blocks_full_alt = $commerce_blocks_product->get_name();
					}

					$commerce_blocks_is_active = ( 0 === $commerce_blocks_index );
					?>
					<li class="cb-quick-view__thumb-item">
						<button
							type="button"
							class="cb-quick-view__thumb<?php echo $commerce_blocks_is_active ? ' is-active' : ''; ?>"
							data-cb-qv-thumb=""
							data-full-src="<?php echo esc_url( $commerce_blocks_full[0] ); ?>"
							data-full-srcset="<?php echo esc_attr( (string) $commerce_blocks_full_srcset ); ?>"
							data-full-sizes="<?php echo esc_attr( (string) $commerce_blocks_full_sizes ); ?>"
							data-full-alt="<?php echo esc_attr( $commerce_blocks_full_alt ); ?>"
							aria-pressed="<?php echo $commerce_blocks_is_active ? 'true' : 'false'; ?>"
						>
							<?php
							echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes.
								$commerce_blocks_thumb_id,
								'woocommerce_thumbnail',
								false,
								array(
									'alt'      => '',
									'loading'  => 'lazy',
									'decoding' => 'async',
								)
							);
							?>
							<span class="screen-reader-text">
								<?php
								printf(
									/* translators: 1: position of this image in the gallery, 2: total number of images shown. */
									esc_html__( 'Show image %1$d of %2$d', 'commerce-blocks' ),
									(int) $commerce_blocks_index + 1,
									(int) $commerce_blocks_thumb_total
								);
								?>
							</span>
						</button>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>

	<div class="cb-quick-view__details">
		<h2 class="cb-quick-view__title" id="cb-quick-view-title">
			<?php echo esc_html( $commerce_blocks_product->get_name() ); ?>
		</h2>

		<?php if ( $commerce_blocks_product->get_average_rating() > 0 ) : ?>
			<div class="cb-quick-view__rating">
				<?php echo wp_kses_post( wc_get_rating_html( $commerce_blocks_product->get_average_rating(), $commerce_blocks_product->get_rating_count() ) ); ?>
			</div>
		<?php endif; ?>

		<div class="cb-quick-view__price">
			<?php echo wp_kses_post( $commerce_blocks_product->get_price_html() ); ?>
			<?php if ( $commerce_blocks_product->is_on_sale() ) : ?>
				<span class="cb-quick-view__sale-badge">
					<?php
					if ( 0 < $commerce_blocks_sale_percent ) {
						printf(
							/* translators: %d: discount percentage off the regular price. */
							esc_html__( 'Save %d%%', 'commerce-blocks' ),
							(int) $commerce_blocks_sale_percent
						);
					} else {
						esc_html_e( 'Sale', 'commerce-blocks' );
					}
					?>
				</span>
			<?php endif; ?>
		</div>

		<?php if ( '' !== $commerce_blocks_description ) : ?>
			<div class="cb-quick-view__description">
				<?php echo esc_html( wp_trim_words( wp_strip_all_tags( $commerce_blocks_description ), 55, '…' ) ); ?>
			</div>
		<?php endif; ?>

		<div class="cb-quick-view__meta">
			<?php if ( 'onbackorder' === $commerce_blocks_stock_status ) : ?>
				<span class="cb-quick-view__stock is-on-backorder">
					<?php esc_html_e( 'Available on backorder', 'commerce-blocks' ); ?>
				</span>
			<?php elseif ( 'outofstock' === $commerce_blocks_stock_status ) : ?>
				<span class="cb-quick-view__stock is-out-of-stock">
					<?php esc_html_e( 'Out of stock', 'commerce-blocks' ); ?>
				</span>
			<?php elseif ( null !== $commerce_blocks_stock_qty && 0 < $commerce_blocks_stock_qty ) : ?>
				<span class="cb-quick-view__stock is-in-stock">
					<?php
					printf(
						/* translators: %s: number of units remaining in stock. */
						esc_html__( '%s in stock', 'commerce-blocks' ),
						esc_html( number_format_i18n( $commerce_blocks_stock_qty ) )
					);
					?>
				</span>
			<?php else : ?>
				<span class="cb-quick-view__stock is-in-stock">
					<?php esc_html_e( 'In stock', 'commerce-blocks' ); ?>
				</span>
			<?php endif; ?>

			<?php if ( $commerce_blocks_product->get_sku() ) : ?>
				<span class="cb-quick-view__sku">
					<?php
					printf(
						/* translators: %s: product SKU. */
						esc_html__( 'SKU: %s', 'commerce-blocks' ),
						esc_html( $commerce_blocks_product->get_sku() )
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<?php if ( ! empty( $commerce_blocks_terms ) ) : ?>
			<ul class="cb-quick-view__terms">
				<?php foreach ( $commerce_blocks_terms as $commerce_blocks_term_data ) : ?>
					<li class="cb-quick-view__term is-<?php echo esc_attr( 'product_tag' === $commerce_blocks_term_data['taxonomy'] ? 'tag' : 'category' ); ?>">
						<a
							href="<?php echo esc_url( $commerce_blocks_term_data['link'] ); ?>"
							aria-label="
							<?php
							if ( 'product_tag' === $commerce_blocks_term_data['taxonomy'] ) {
								/* translators: %s: product tag name. */
								printf( esc_attr__( 'Tag: %s', 'commerce-blocks' ), esc_attr( $commerce_blocks_term_data['name'] ) );
							} else {
								/* translators: %s: product category name. */
								printf( esc_attr__( 'Category: %s', 'commerce-blocks' ), esc_attr( $commerce_blocks_term_data['name'] ) );
							}
							?>
							"
						><?php echo esc_html( $commerce_blocks_term_data['name'] ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( '' !== $commerce_blocks_options_notice ) : ?>
			<div class="cb-quick-view__variations-notice">
				<?php echo esc_html( $commerce_blocks_options_notice ); ?>
			</div>
		<?php endif; ?>

		<div class="cb-quick-view__actions">
			<?php if ( $commerce_blocks_show_qty ) : ?>
				<div class="cb-quick-view__qty-field">
					<label class="cb-quick-view__qty-label" for="<?php echo esc_attr( $commerce_blocks_qty_id ); ?>">
						<?php esc_html_e( 'Quantity', 'commerce-blocks' ); ?>
					</label>
					<input
						type="number"
						id="<?php echo esc_attr( $commerce_blocks_qty_id ); ?>"
						class="cb-quick-view__qty"
						data-cb-qv-qty=""
						name="quantity"
						value="<?php echo esc_attr( (string) $commerce_blocks_qty_value ); ?>"
						min="<?php echo esc_attr( (string) $commerce_blocks_qty_min ); ?>"
						<?php if ( 0 < $commerce_blocks_qty_max ) : ?>
							max="<?php echo esc_attr( (string) $commerce_blocks_qty_max ); ?>"
						<?php endif; ?>
						step="1"
						inputmode="numeric"
						autocomplete="off"
					/>
				</div>
			<?php endif; ?>

			<?php if ( $commerce_blocks_can_add ) : ?>
				<button
					type="button"
					class="cb-add-to-cart cb-quick-view__add button"
					data-cb-qv-add=""
					data-product-id="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>"
				>
					<span class="cb-add-to-cart__label"><?php echo esc_html( $commerce_blocks_product->add_to_cart_text() ); ?></span>
				</button>
			<?php endif; ?>

			<?php if ( $commerce_blocks_is_external ) : ?>
				<a
					href="<?php echo esc_url( $commerce_blocks_product->add_to_cart_url() ); ?>"
					class="cb-quick-view__external button"
					rel="nofollow"
					<?php if ( method_exists( $commerce_blocks_product, 'add_to_cart_description' ) ) : ?>
						aria-label="<?php echo esc_attr( $commerce_blocks_product->add_to_cart_description() ); ?>"
					<?php endif; ?>
				>
					<?php echo esc_html( $commerce_blocks_product->add_to_cart_text() ); ?>
				</a>
			<?php endif; ?>

			<a
				href="<?php echo esc_url( $commerce_blocks_product->get_permalink() ); ?>"
				class="cb-quick-view__permalink<?php echo $commerce_blocks_needs_options ? ' is-primary' : ''; ?>"
			>
				<?php
				if ( $commerce_blocks_needs_options ) {
					esc_html_e( 'Choose options', 'commerce-blocks' );
				} else {
					esc_html_e( 'View full details', 'commerce-blocks' );
				}
				?>
			</a>
		</div>

		<?php
		/**
		 * Fires at the end of the Quick View panel.
		 *
		 * @param \WC_Product $commerce_blocks_product Current product.
		 */
		do_action( 'commerce-blocks/quick_view_details', $commerce_blocks_product );
		?>
	</div>
</div>
