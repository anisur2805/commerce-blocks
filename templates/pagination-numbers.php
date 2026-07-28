<?php
/**
 * Numbered pagination partial.
 *
 * Override in your theme: yourtheme/commerce-blocks/pagination-numbers.php
 *
 * @var int $commerce_blocks_current_page Current page (1-based).
 * @var int $commerce_blocks_max_pages    Total pages.
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

$commerce_blocks_current_page = isset( $commerce_blocks_current_page ) ? max( 1, absint( $commerce_blocks_current_page ) ) : 1;
$commerce_blocks_max_pages    = isset( $commerce_blocks_max_pages ) ? absint( $commerce_blocks_max_pages ) : 1;

if ( $commerce_blocks_max_pages <= 1 ) {
	return;
}

$commerce_blocks_page_items = \CommerceBlocks\Support\Pagination::page_items( $commerce_blocks_current_page, $commerce_blocks_max_pages );
?>
<nav class="cb-pagination cb-pagination--numbers" aria-label="<?php esc_attr_e( 'Product grid pagination', 'commerce-blocks' ); ?>">
	<ul class="cb-pagination__list">
		<?php if ( $commerce_blocks_current_page > 1 ) : ?>
			<li>
				<button type="button" class="cb-pagination__button cb-pagination__button--prev" data-page="<?php echo esc_attr( (string) ( $commerce_blocks_current_page - 1 ) ); ?>" data-wp-on--click="actions.goToPage">
					<span aria-hidden="true">&laquo;</span>
					<span class="screen-reader-text"><?php esc_html_e( 'Previous page', 'commerce-blocks' ); ?></span>
				</button>
			</li>
		<?php endif; ?>

		<?php foreach ( $commerce_blocks_page_items as $commerce_blocks_item ) : ?>
			<?php if ( 'dots' === $commerce_blocks_item ) : ?>
				<li aria-hidden="true"><span class="cb-pagination__dots">&hellip;</span></li>
			<?php elseif ( (int) $commerce_blocks_item === $commerce_blocks_current_page ) : ?>
				<li>
					<span class="cb-pagination__current" aria-current="page"><?php echo esc_html( (string) $commerce_blocks_item ); ?></span>
				</li>
			<?php else : ?>
				<li>
					<button type="button" class="cb-pagination__button" data-page="<?php echo esc_attr( (string) $commerce_blocks_item ); ?>" data-wp-on--click="actions.goToPage">
						<?php echo esc_html( (string) $commerce_blocks_item ); ?>
					</button>
				</li>
			<?php endif; ?>
		<?php endforeach; ?>

		<?php if ( $commerce_blocks_current_page < $commerce_blocks_max_pages ) : ?>
			<li>
				<button type="button" class="cb-pagination__button cb-pagination__button--next" data-page="<?php echo esc_attr( (string) ( $commerce_blocks_current_page + 1 ) ); ?>" data-wp-on--click="actions.goToPage">
					<span class="screen-reader-text"><?php esc_html_e( 'Next page', 'commerce-blocks' ); ?></span>
					<span aria-hidden="true">&raquo;</span>
				</button>
			</li>
		<?php endif; ?>
	</ul>
</nav>
