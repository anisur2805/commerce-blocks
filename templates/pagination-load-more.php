<?php
/**
 * Load-more / infinite-scroll partial.
 *
 * Used by both pagination types: `load_more` shows a button;
 * `infinite_scroll` keeps the button as a keyboard/AT fallback and adds
 * an IntersectionObserver sentinel on the client.
 *
 * Override in your theme: yourtheme/commerce-blocks/pagination-load-more.php
 *
 * @var int  $commerce_blocks_current_page Current page (1-based).
 * @var int  $commerce_blocks_max_pages    Total pages.
 * @var bool $commerce_blocks_infinite     Whether infinite scroll is active.
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

$commerce_blocks_current_page = isset( $commerce_blocks_current_page ) ? max( 1, absint( $commerce_blocks_current_page ) ) : 1;
$commerce_blocks_max_pages    = isset( $commerce_blocks_max_pages ) ? absint( $commerce_blocks_max_pages ) : 1;
$commerce_blocks_infinite     = ! empty( $commerce_blocks_infinite );

if ( $commerce_blocks_max_pages <= 1 || $commerce_blocks_current_page >= $commerce_blocks_max_pages ) {
	return;
}
?>
<div class="cb-load-more<?php echo $commerce_blocks_infinite ? ' cb-load-more--infinite' : ''; ?>">
	<button
		type="button"
		class="cb-load-more__button button"
		data-wp-on--click="actions.loadMore"
		data-wp-bind--hidden="state.isAtEnd"
	>
		<?php esc_html_e( 'Load more', 'commerce-blocks' ); ?>
	</button>
	<p class="cb-load-more__end screen-reader-text" data-wp-bind--hidden="!state.isAtEnd">
		<?php esc_html_e( 'You’ve reached the end.', 'commerce-blocks' ); ?>
	</p>
	<?php if ( $commerce_blocks_infinite ) : ?>
		<div class="cb-load-more__sentinel" aria-hidden="true"></div>
	<?php endif; ?>
</div>
