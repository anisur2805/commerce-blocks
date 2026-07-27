<?php
/**
 * Numbered pagination partial.
 *
 * Override in your theme: yourtheme/commerce-blocks/pagination-numbers.php
 *
 * @var int $cb_current_page Current page (1-based).
 * @var int $cb_max_pages    Total pages.
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

$cb_current_page = isset( $cb_current_page ) ? max( 1, absint( $cb_current_page ) ) : 1;
$cb_max_pages    = isset( $cb_max_pages ) ? absint( $cb_max_pages ) : 1;

if ( $cb_max_pages <= 1 ) {
	return;
}

/**
 * Build the list of page items: 1 … window around current … last.
 *
 * @return array<int|string> Page numbers, 'dots' for gaps.
 */
function commerce_blocks_page_items( int $current, int $max ): array {
	$items = array();
	for ( $i = 1; $i <= $max; $i++ ) {
		if ( 1 === $i || $i === $max || abs( $i - $current ) <= 1 ) {
			$items[] = $i;
		} elseif ( end( $items ) !== 'dots' ) {
			$items[] = 'dots';
		}
	}
	return $items;
}
?>
<nav class="cb-pagination cb-pagination--numbers" aria-label="<?php esc_attr_e( 'Product grid pagination', 'commerce-blocks' ); ?>">
	<ul class="cb-pagination__list">
		<?php if ( $cb_current_page > 1 ) : ?>
			<li>
				<button type="button" class="cb-pagination__button cb-pagination__button--prev" data-page="<?php echo esc_attr( (string) ( $cb_current_page - 1 ) ); ?>" data-wp-on--click="actions.goToPage">
					<span aria-hidden="true">&laquo;</span>
					<span class="screen-reader-text"><?php esc_html_e( 'Previous page', 'commerce-blocks' ); ?></span>
				</button>
			</li>
		<?php endif; ?>

		<?php foreach ( commerce_blocks_page_items( $cb_current_page, $cb_max_pages ) as $cb_item ) : ?>
			<?php if ( 'dots' === $cb_item ) : ?>
				<li aria-hidden="true"><span class="cb-pagination__dots">&hellip;</span></li>
			<?php elseif ( (int) $cb_item === $cb_current_page ) : ?>
				<li>
					<span class="cb-pagination__current" aria-current="page"><?php echo esc_html( (string) $cb_item ); ?></span>
				</li>
			<?php else : ?>
				<li>
					<button type="button" class="cb-pagination__button" data-page="<?php echo esc_attr( (string) $cb_item ); ?>" data-wp-on--click="actions.goToPage">
						<?php echo esc_html( (string) $cb_item ); ?>
					</button>
				</li>
			<?php endif; ?>
		<?php endforeach; ?>

		<?php if ( $cb_current_page < $cb_max_pages ) : ?>
			<li>
				<button type="button" class="cb-pagination__button cb-pagination__button--next" data-page="<?php echo esc_attr( (string) ( $cb_current_page + 1 ) ); ?>" data-wp-on--click="actions.goToPage">
					<span class="screen-reader-text"><?php esc_html_e( 'Next page', 'commerce-blocks' ); ?></span>
					<span aria-hidden="true">&raquo;</span>
				</button>
			</li>
		<?php endif; ?>
	</ul>
</nav>
