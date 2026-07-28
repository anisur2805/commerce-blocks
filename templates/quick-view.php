<?php
/**
 * Quick View panel contents.
 *
 * Rendered by the REST endpoint and injected into the block's modal shell.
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

$commerce_blocks_gallery_ids = $commerce_blocks_product->get_gallery_image_ids();

// Only simple, in-stock, purchasable products can be added straight from the
// panel. Variable and grouped products need variation pickers that belong on
// the full product page, so those link out instead of pretending to work.
$commerce_blocks_can_add = $commerce_blocks_product->is_purchasable()
	&& $commerce_blocks_product->is_in_stock()
	&& ! $commerce_blocks_product->is_type( array( 'variable', 'grouped', 'external' ) );

$commerce_blocks_description = $commerce_blocks_product->get_short_description();
if ( '' === $commerce_blocks_description ) {
	$commerce_blocks_description = $commerce_blocks_product->get_description();
}
?>
<div class="cb-quick-view__layout">
	<div class="cb-quick-view__media">
		<?php
		if ( $commerce_blocks_product->get_image_id() ) {
			echo $commerce_blocks_product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WC escapes.
				'woocommerce_single',
				array(
					'class'    => 'cb-quick-view__image',
					'decoding' => 'async',
				)
			);
		} else {
			echo wp_kses_post( wc_placeholder_img( 'woocommerce_single', 'cb-quick-view__image' ) );
		}

		if ( ! empty( $commerce_blocks_gallery_ids ) ) :
			?>
			<ul class="cb-quick-view__thumbs">
				<?php foreach ( array_slice( $commerce_blocks_gallery_ids, 0, 4 ) as $commerce_blocks_thumb_id ) : ?>
					<li class="cb-quick-view__thumb">
						<?php
						echo wp_get_attachment_image(
							$commerce_blocks_thumb_id,
							'woocommerce_thumbnail',
							false,
							array(
								'loading'  => 'lazy',
								'decoding' => 'async',
							)
						);
						?>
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
		</div>

		<?php if ( '' !== $commerce_blocks_description ) : ?>
			<div class="cb-quick-view__description">
				<?php echo esc_html( wp_trim_words( wp_strip_all_tags( $commerce_blocks_description ), 55, '…' ) ); ?>
			</div>
		<?php endif; ?>

		<div class="cb-quick-view__meta">
			<span class="cb-quick-view__stock <?php echo $commerce_blocks_product->is_in_stock() ? 'is-in-stock' : 'is-out-of-stock'; ?>">
				<?php
				echo $commerce_blocks_product->is_in_stock()
					? esc_html__( 'In stock', 'commerce-blocks' )
					: esc_html__( 'Out of stock', 'commerce-blocks' );
				?>
			</span>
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

		<div class="cb-quick-view__actions">
			<?php if ( $commerce_blocks_can_add ) : ?>
				<button
					type="button"
					class="cb-add-to-cart cb-quick-view__add button"
					data-product-id="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>"
					data-wp-on--click="actions.addToCart"
				>
					<span class="cb-add-to-cart__label"><?php echo esc_html( $commerce_blocks_product->add_to_cart_text() ); ?></span>
				</button>
			<?php endif; ?>

			<a
				href="<?php echo esc_url( $commerce_blocks_product->get_permalink() ); ?>"
				class="cb-quick-view__permalink"
			>
				<?php esc_html_e( 'View full details', 'commerce-blocks' ); ?>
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
