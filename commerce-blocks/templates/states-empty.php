<?php
/**
 * Empty state partial.
 *
 * Override in your theme: yourtheme/commerce-blocks/states-empty.php
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cb-empty-state" role="status">
	<p><?php esc_html_e( 'No products found.', 'commerce-blocks' ); ?></p>
</div>
