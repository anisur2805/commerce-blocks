<?php
/**
 * Product card template — grid layout.
 *
 * Override in your theme: yourtheme/commerce-blocks/product-card.php
 *
 * @var \WC_Product $commerce_blocks_product    Current product.
 * @var array       $commerce_blocks_display    Display toggles.
 * @var array       $commerce_blocks_badges     Badge settings.
 * @var array       $commerce_blocks_attributes Normalized block attributes.
 * @var string[]    $commerce_blocks_classes    Card classes (filtered).
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $commerce_blocks_product ) || ! $commerce_blocks_product instanceof WC_Product ) {
	return;
}

$commerce_blocks_display         = $commerce_blocks_display ?? array();
$commerce_blocks_badges          = $commerce_blocks_badges ?? array();
$commerce_blocks_classes         = $commerce_blocks_classes ?? array( 'cb-card' );

$commerce_blocks_show_image       = ! empty( $commerce_blocks_display['image'] );
$commerce_blocks_show_title       = ! empty( $commerce_blocks_display['title'] );
$commerce_blocks_show_price       = ! empty( $commerce_blocks_display['price'] );
$commerce_blocks_show_rating      = ! empty( $commerce_blocks_display['rating'] );
$commerce_blocks_show_categories  = ! empty( $commerce_blocks_display['categories'] );
$commerce_blocks_show_description = ! empty( $commerce_blocks_display['description'] );
$commerce_blocks_desc_length      = absint( $commerce_blocks_display['descriptionLength'] ?? 15 );
$commerce_blocks_show_add_to_cart = ! empty( $commerce_blocks_display['addToCart'] );
$commerce_blocks_image_size       = $commerce_blocks_display['imageResolution'] ?? 'woocommerce_thumbnail';
$commerce_blocks_secondary_hover  = ! empty( $commerce_blocks_display['secondaryImageHover'] );
$commerce_blocks_show_quick_view  = ! empty( $commerce_blocks_display['quickView'] );
$commerce_blocks_show_wishlist    = ! empty( $commerce_blocks_display['wishlist'] );
$commerce_blocks_show_compare     = ! empty( $commerce_blocks_display['compare'] );

// Actions render when add-to-cart OR any quick action is on, so disabling add-to-cart never drops the others.
$commerce_blocks_show_actions = $commerce_blocks_show_add_to_cart || $commerce_blocks_show_quick_view || $commerce_blocks_show_wishlist || $commerce_blocks_show_compare;

$commerce_blocks_show_badges = ! empty( $commerce_blocks_badges['showBadge'] );
$commerce_blocks_show_sale   = $commerce_blocks_show_badges && ! empty( $commerce_blocks_badges['saleBadge'] ) && $commerce_blocks_product->is_on_sale();
$commerce_blocks_show_new    = false;
if ( $commerce_blocks_show_badges && ! empty( $commerce_blocks_badges['newBadge'] ) ) {
	$commerce_blocks_date_created = $commerce_blocks_product->get_date_created();
	if ( $commerce_blocks_date_created ) {
		$commerce_blocks_new_days  = absint( $commerce_blocks_badges['newBadgeDays'] ?? 30 );
		$commerce_blocks_show_new  = ( time() - $commerce_blocks_date_created->getTimestamp() ) < ( $commerce_blocks_new_days * DAY_IN_SECONDS );
	}
}

$commerce_blocks_supports_ajax_cart = $commerce_blocks_product->supports( 'ajax_add_to_cart' ) && $commerce_blocks_product->is_purchasable() && $commerce_blocks_product->is_in_stock();

// Resolved at render time so the button paints its real pressed state instead of
// correcting itself after hydration. Short-circuited so a hidden button costs no lookup.
$commerce_blocks_in_wishlist = $commerce_blocks_show_wishlist && \CommerceBlocks\Modules\Wishlist\WishlistStore::has( $commerce_blocks_product->get_id() );

// One label drives both the tooltip and the accessible name so the two can never drift.
$commerce_blocks_wishlist_label = $commerce_blocks_in_wishlist ? __( 'Remove from wishlist', 'commerce-blocks' ) : __( 'Add to wishlist', 'commerce-blocks' );

$commerce_blocks_in_compare = $commerce_blocks_show_compare && \CommerceBlocks\Modules\Compare\CompareStore::has( $commerce_blocks_product->get_id() );

$commerce_blocks_compare_label = $commerce_blocks_in_compare ? __( 'Remove from comparison', 'commerce-blocks' ) : __( 'Add to comparison', 'commerce-blocks' );

$commerce_blocks_gallery_ids = $commerce_blocks_secondary_hover ? $commerce_blocks_product->get_gallery_image_ids() : array();
?>
<li class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $commerce_blocks_classes ) ) ); ?>">
	<article class="cb-card__inner" aria-label="<?php echo esc_attr( $commerce_blocks_product->get_name() ); ?>">
		<?php if ( $commerce_blocks_show_image ) : ?>
			<div class="cb-card__media">
				<a href="<?php echo esc_url( $commerce_blocks_product->get_permalink() ); ?>" tabindex="-1" aria-hidden="true">
					<?php
					if ( $commerce_blocks_product->get_image_id() ) {
						echo $commerce_blocks_product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC escapes.
							$commerce_blocks_image_size,
							array(
								'loading'  => 'lazy',
								'decoding' => 'async',
								'class'    => 'cb-card__image',
							)
						);
					} else {
						echo wp_kses_post( wc_placeholder_img( $commerce_blocks_image_size, 'cb-card__image' ) );
					}

					if ( ! empty( $commerce_blocks_gallery_ids ) ) {
						echo wp_get_attachment_image(
							$commerce_blocks_gallery_ids[0],
							$commerce_blocks_image_size,
							false,
							array(
								'loading'  => 'lazy',
								'decoding' => 'async',
								'class'    => 'cb-card__image cb-card__image--secondary',
								'aria-hidden' => 'true',
							)
						);
					}
					?>
				</a>

			</div>
		<?php endif; ?>

		<?php // Badges sit outside the media block so they still render when images are disabled. ?>
		<?php if ( $commerce_blocks_show_sale || $commerce_blocks_show_new ) : ?>
			<div class="cb-card__badges">
				<?php if ( $commerce_blocks_show_sale ) : ?>
					<span class="cb-card__badge cb-card__badge--sale"><?php echo esc_html( $commerce_blocks_badges['saleBadgeText'] ?? __( 'Sale', 'commerce-blocks' ) ); ?></span>
				<?php endif; ?>
				<?php if ( $commerce_blocks_show_new ) : ?>
					<span class="cb-card__badge cb-card__badge--new"><?php echo esc_html( $commerce_blocks_badges['newBadgeText'] ?? __( 'New', 'commerce-blocks' ) ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="cb-card__content">
			<?php if ( $commerce_blocks_show_categories && $commerce_blocks_product->get_category_ids() ) : ?>
				<div class="cb-card__categories">
					<?php echo wp_kses_post( wc_get_product_category_list( $commerce_blocks_product->get_id(), ', ' ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( $commerce_blocks_show_title ) : ?>
				<h3 class="cb-card__title">
					<a href="<?php echo esc_url( $commerce_blocks_product->get_permalink() ); ?>"><?php echo esc_html( $commerce_blocks_product->get_name() ); ?></a>
				</h3>
			<?php endif; ?>

			<?php if ( $commerce_blocks_show_rating && $commerce_blocks_product->get_average_rating() > 0 ) : ?>
				<div class="cb-card__rating">
					<?php echo wp_kses_post( wc_get_rating_html( $commerce_blocks_product->get_average_rating(), $commerce_blocks_product->get_rating_count() ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( $commerce_blocks_show_price ) : ?>
				<div class="cb-card__price"><?php echo wp_kses_post( $commerce_blocks_product->get_price_html() ); ?></div>
			<?php endif; ?>

			<?php if ( $commerce_blocks_show_description ) : ?>
				<div class="cb-card__description">
					<?php
					$commerce_blocks_description = $commerce_blocks_product->get_short_description();
					if ( '' === $commerce_blocks_description ) {
						$commerce_blocks_description = $commerce_blocks_product->get_description();
					}
					echo esc_html( wp_trim_words( wp_strip_all_tags( $commerce_blocks_description ), $commerce_blocks_desc_length, '…' ) );
					?>
				</div>
			<?php endif; ?>

			<?php if ( $commerce_blocks_show_actions ) : ?>
				<div class="cb-card__actions">
					<?php if ( $commerce_blocks_show_add_to_cart ) : ?>
						<?php if ( $commerce_blocks_supports_ajax_cart ) : ?>
							<button
								type="button"
								class="cb-add-to-cart button"
								data-product-id="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>"
							>
								<span class="cb-add-to-cart__label"><?php echo esc_html( $commerce_blocks_product->add_to_cart_text() ); ?></span>
							</button>
						<?php else : ?>
							<a
								href="<?php echo esc_url( $commerce_blocks_product->add_to_cart_url() ); ?>"
								class="cb-add-to-cart button"
								rel="nofollow"
							>
								<span class="cb-add-to-cart__label"><?php echo esc_html( $commerce_blocks_product->add_to_cart_text() ); ?></span>
							</a>
						<?php endif; ?>
					<?php endif; ?>

					<?php
					/**
					 * Fires inside the card actions area.
					 *
					 * @param array       $commerce_blocks_attributes Normalized block attributes.
					 * @param \WC_Product $commerce_blocks_product    Current product.
					 */
					do_action( 'commerce-blocks/card_actions', $commerce_blocks_attributes ?? array(), $commerce_blocks_product );
					?>

					<?php if ( $commerce_blocks_show_quick_view ) : ?>
						<button type="button" class="cb-card__action cb-card__action--quick-view" data-cb-module="quick-view" data-product-id="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>" title="<?php esc_attr_e( 'Quick View', 'commerce-blocks' ); ?>">
							<span class="screen-reader-text"><?php esc_html_e( 'Quick view', 'commerce-blocks' ); ?></span>
							<span aria-hidden="true" class="dashicons dashicons-visibility"></span>
						</button>
					<?php endif; ?>
					<?php if ( $commerce_blocks_show_wishlist ) : ?>
						<button type="button" class="cb-card__action cb-card__action--wishlist<?php echo $commerce_blocks_in_wishlist ? ' is-active' : ''; ?>" data-cb-module="wishlist" data-product-id="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>" aria-pressed="<?php echo $commerce_blocks_in_wishlist ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $commerce_blocks_wishlist_label ); ?>">
							<span class="screen-reader-text"><?php echo esc_html( $commerce_blocks_wishlist_label ); ?></span>
							<span aria-hidden="true" class="dashicons dashicons-heart"></span>
						</button>
					<?php endif; ?>
					<?php if ( $commerce_blocks_show_compare ) : ?>
						<button type="button" class="cb-card__action cb-card__action--compare<?php echo $commerce_blocks_in_compare ? ' is-active' : ''; ?>" data-cb-module="compare" data-product-id="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>" aria-pressed="<?php echo $commerce_blocks_in_compare ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $commerce_blocks_compare_label ); ?>">
							<span class="screen-reader-text"><?php echo esc_html( $commerce_blocks_compare_label ); ?></span>
							<span aria-hidden="true" class="dashicons dashicons-columns"></span>
						</button>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</article>
</li>
