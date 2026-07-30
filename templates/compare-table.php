<?php
/**
 * Compare table.
 *
 * Override by copying to yourtheme/commerce-blocks/compare-table.php
 *
 * @package CommerceBlocks
 *
 * @var \WC_Product[]                                     $commerce_blocks_products Products being compared, in saved order.
 * @var array<int, array{label: string, cells: string[]}> $commerce_blocks_rows     Rows, each with one cell per product.
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $commerce_blocks_products ) ) :
	?>
	<div class="cb-compare__empty" role="status">
		<p><?php esc_html_e( 'Nothing to compare yet. Add products with the compare button on any card.', 'commerce-blocks' ); ?></p>
	</div>
	<?php
	return;
endif;
?>

<div class="cb-compare__scroll">
	<table class="cb-compare__table">
		<caption class="screen-reader-text"><?php esc_html_e( 'Product comparison', 'commerce-blocks' ); ?></caption>
		<thead>
			<tr>
				<th scope="col" class="cb-compare__corner"><span class="screen-reader-text"><?php esc_html_e( 'Detail', 'commerce-blocks' ); ?></span></th>
				<?php foreach ( $commerce_blocks_products as $commerce_blocks_product ) : ?>
					<th scope="col" class="cb-compare__product">
						<button
							type="button"
							class="cb-compare__remove"
							data-cb-compare-remove="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>"
						>
							<span class="screen-reader-text">
								<?php
								printf(
									/* translators: %s: product name */
									esc_html__( 'Remove %s from the comparison', 'commerce-blocks' ),
									esc_html( $commerce_blocks_product->get_name() )
								);
								?>
							</span>
							<span aria-hidden="true">&times;</span>
						</button>
						<a class="cb-compare__link" href="<?php echo esc_url( (string) $commerce_blocks_product->get_permalink() ); ?>">
							<?php echo wp_kses_post( $commerce_blocks_product->get_image( 'woocommerce_thumbnail' ) ); ?>
							<span class="cb-compare__name"><?php echo esc_html( $commerce_blocks_product->get_name() ); ?></span>
						</a>
					</th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $commerce_blocks_rows as $commerce_blocks_row ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $commerce_blocks_row['label'] ); ?></th>
					<?php foreach ( $commerce_blocks_row['cells'] as $commerce_blocks_cell ) : ?>
						<td><?php echo wp_kses_post( $commerce_blocks_cell ); ?></td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><span class="screen-reader-text"><?php esc_html_e( 'Buy', 'commerce-blocks' ); ?></span></th>
				<?php foreach ( $commerce_blocks_products as $commerce_blocks_product ) : ?>
					<td>
						<?php if ( $commerce_blocks_product->is_purchasable() && $commerce_blocks_product->is_in_stock() && $commerce_blocks_product->is_type( 'simple' ) ) : ?>
							<button
								type="button"
								class="cb-add-to-cart cb-compare__add button"
								data-product-id="<?php echo esc_attr( (string) $commerce_blocks_product->get_id() ); ?>"
								data-cb-compare-add=""
							>
								<span class="cb-add-to-cart__label"><?php echo esc_html( $commerce_blocks_product->add_to_cart_text() ); ?></span>
							</button>
						<?php else : ?>
							<a class="cb-add-to-cart cb-compare__add button" href="<?php echo esc_url( (string) $commerce_blocks_product->get_permalink() ); ?>">
								<span class="cb-add-to-cart__label"><?php echo esc_html( $commerce_blocks_product->add_to_cart_text() ); ?></span>
							</a>
						<?php endif; ?>
					</td>
				<?php endforeach; ?>
			</tr>
		</tbody>
	</table>
</div>
