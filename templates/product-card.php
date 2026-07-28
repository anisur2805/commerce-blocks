<?php
/**
 * Product card template — grid layout.
 *
 * Override in your theme: yourtheme/commerce-blocks/product-card.php
 *
 * @var \WC_Product $cb_product    Current product.
 * @var array       $cb_display    Display toggles.
 * @var array       $cb_badges     Badge settings.
 * @var array       $cb_attributes Normalized block attributes.
 * @var string[]    $cb_classes    Card classes (filtered).
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $cb_product ) || ! $cb_product instanceof WC_Product ) {
	return;
}

$cb_display         = $cb_display ?? array();
$cb_badges          = $cb_badges ?? array();
$cb_classes         = $cb_classes ?? array( 'cb-card' );

$cb_show_image       = ! empty( $cb_display['image'] );
$cb_show_title       = ! empty( $cb_display['title'] );
$cb_show_price       = ! empty( $cb_display['price'] );
$cb_show_rating      = ! empty( $cb_display['rating'] );
$cb_show_categories  = ! empty( $cb_display['categories'] );
$cb_show_description = ! empty( $cb_display['description'] );
$cb_desc_length      = absint( $cb_display['descriptionLength'] ?? 15 );
$cb_show_add_to_cart = ! empty( $cb_display['addToCart'] );
$cb_image_size       = $cb_display['imageResolution'] ?? 'woocommerce_thumbnail';
$cb_secondary_hover  = ! empty( $cb_display['secondaryImageHover'] );

$cb_show_badges = ! empty( $cb_badges['showBadge'] );
$cb_show_sale   = $cb_show_badges && ! empty( $cb_badges['saleBadge'] ) && $cb_product->is_on_sale();
$cb_show_new    = false;
if ( $cb_show_badges && ! empty( $cb_badges['newBadge'] ) ) {
	$cb_date_created = $cb_product->get_date_created();
	if ( $cb_date_created ) {
		$cb_new_days  = absint( $cb_badges['newBadgeDays'] ?? 30 );
		$cb_show_new  = ( time() - $cb_date_created->getTimestamp() ) < ( $cb_new_days * DAY_IN_SECONDS );
	}
}

$cb_supports_ajax_cart = $cb_product->supports( 'ajax_add_to_cart' ) && $cb_product->is_purchasable() && $cb_product->is_in_stock();

$cb_gallery_ids = $cb_secondary_hover ? $cb_product->get_gallery_image_ids() : array();
?>
<li class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $cb_classes ) ) ); ?>">
	<article class="cb-card__inner" aria-label="<?php echo esc_attr( $cb_product->get_name() ); ?>">
		<?php if ( $cb_show_image ) : ?>
			<div class="cb-card__media">
				<a href="<?php echo esc_url( $cb_product->get_permalink() ); ?>" tabindex="-1" aria-hidden="true">
					<?php
					if ( $cb_product->get_image_id() ) {
						echo $cb_product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC escapes.
							$cb_image_size,
							array(
								'loading'  => 'lazy',
								'decoding' => 'async',
								'class'    => 'cb-card__image',
							)
						);
					} else {
						echo wp_kses_post( wc_placeholder_img( $cb_image_size, 'cb-card__image' ) );
					}

					if ( ! empty( $cb_gallery_ids ) ) {
						echo wp_get_attachment_image(
							$cb_gallery_ids[0],
							$cb_image_size,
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
		<?php if ( $cb_show_sale || $cb_show_new ) : ?>
			<div class="cb-card__badges">
				<?php if ( $cb_show_sale ) : ?>
					<span class="cb-card__badge cb-card__badge--sale"><?php echo esc_html( $cb_badges['saleBadgeText'] ?? __( 'Sale', 'commerce-blocks' ) ); ?></span>
				<?php endif; ?>
				<?php if ( $cb_show_new ) : ?>
					<span class="cb-card__badge cb-card__badge--new"><?php echo esc_html( $cb_badges['newBadgeText'] ?? __( 'New', 'commerce-blocks' ) ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="cb-card__content">
			<?php if ( $cb_show_categories && $cb_product->get_category_ids() ) : ?>
				<div class="cb-card__categories">
					<?php echo wp_kses_post( wc_get_product_category_list( $cb_product->get_id(), ', ' ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( $cb_show_title ) : ?>
				<h3 class="cb-card__title">
					<a href="<?php echo esc_url( $cb_product->get_permalink() ); ?>"><?php echo esc_html( $cb_product->get_name() ); ?></a>
				</h3>
			<?php endif; ?>

			<?php if ( $cb_show_rating && $cb_product->get_average_rating() > 0 ) : ?>
				<div class="cb-card__rating">
					<?php echo wp_kses_post( wc_get_rating_html( $cb_product->get_average_rating(), $cb_product->get_rating_count() ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( $cb_show_price ) : ?>
				<div class="cb-card__price"><?php echo wp_kses_post( $cb_product->get_price_html() ); ?></div>
			<?php endif; ?>

			<?php if ( $cb_show_description ) : ?>
				<div class="cb-card__description">
					<?php
					$cb_description = $cb_product->get_short_description();
					if ( '' === $cb_description ) {
						$cb_description = $cb_product->get_description();
					}
					echo esc_html( wp_trim_words( wp_strip_all_tags( $cb_description ), $cb_desc_length, '…' ) );
					?>
				</div>
			<?php endif; ?>

			<?php if ( $cb_show_add_to_cart ) : ?>
				<div class="cb-card__actions">
					<?php if ( $cb_supports_ajax_cart ) : ?>
						<button
							type="button"
							class="cb-add-to-cart button"
							data-product-id="<?php echo esc_attr( (string) $cb_product->get_id() ); ?>"
							data-wp-on--click="actions.addToCart"
						>
							<span class="cb-add-to-cart__label"><?php echo esc_html( $cb_product->add_to_cart_text() ); ?></span>
						</button>
					<?php else : ?>
						<a
							href="<?php echo esc_url( $cb_product->add_to_cart_url() ); ?>"
							class="cb-add-to-cart button"
							rel="nofollow"
						>
							<span class="cb-add-to-cart__label"><?php echo esc_html( $cb_product->add_to_cart_text() ); ?></span>
						</a>
					<?php endif; ?>

					<?php
					/**
					 * Fires inside the card actions area.
					 *
					 * @param array       $cb_attributes Normalized block attributes.
					 * @param \WC_Product $cb_product    Current product.
					 */
					do_action( 'commerce-blocks/card_actions', $cb_attributes ?? array(), $cb_product );
					?>

					<?php if ( ! empty( $cb_display['quickView'] ) ) : ?>
						<button type="button" class="cb-card__action cb-card__action--quick-view" data-cb-module="quick-view" data-cb-placeholder="true" aria-disabled="true" title="<?php esc_attr_e( 'Quick View — available in a future release', 'commerce-blocks' ); ?>">
							<span class="screen-reader-text"><?php esc_html_e( 'Quick view (coming soon)', 'commerce-blocks' ); ?></span>
							<span aria-hidden="true" class="dashicons dashicons-visibility"></span>
						</button>
					<?php endif; ?>
					<?php if ( ! empty( $cb_display['wishlist'] ) ) : ?>
						<button type="button" class="cb-card__action cb-card__action--wishlist" data-cb-module="wishlist" data-cb-placeholder="true" aria-disabled="true" title="<?php esc_attr_e( 'Wishlist — available in a future release', 'commerce-blocks' ); ?>">
							<span class="screen-reader-text"><?php esc_html_e( 'Add to wishlist (coming soon)', 'commerce-blocks' ); ?></span>
							<span aria-hidden="true" class="dashicons dashicons-heart"></span>
						</button>
					<?php endif; ?>
					<?php if ( ! empty( $cb_display['compare'] ) ) : ?>
						<button type="button" class="cb-card__action cb-card__action--compare" data-cb-module="compare" data-cb-placeholder="true" aria-disabled="true" title="<?php esc_attr_e( 'Compare — available in a future release', 'commerce-blocks' ); ?>">
							<span class="screen-reader-text"><?php esc_html_e( 'Compare (coming soon)', 'commerce-blocks' ); ?></span>
							<span aria-hidden="true" class="dashicons dashicons-columns"></span>
						</button>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</article>
</li>
