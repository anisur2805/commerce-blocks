<?php
/**
 * Error state partial.
 *
 * Override in your theme: yourtheme/commerce-blocks/states-error.php
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cb-error-state" role="alert">
	<p><?php esc_html_e( 'Couldn’t load products.', 'commerce-blocks' ); ?></p>
	<button type="button" class="cb-error-state__retry button" data-wp-on--click="actions.retry">
		<?php esc_html_e( 'Retry', 'commerce-blocks' ); ?>
	</button>
</div>
