<?php
/**
 * PHPStan bootstrap — defines plugin constants without loading WordPress.
 *
 * Deliberately has no `defined( 'ABSPATH' ) || exit;` guard: PHPStan includes
 * this file in a plain CLI process where ABSPATH does not exist, so the guard
 * would abort static analysis. The file is CLI-only tooling and is excluded
 * from the distributed plugin — see .distignore.
 *
 * @package CommerceBlocks
 */

if ( defined( 'ABSPATH' ) ) {
	// Never run inside a WordPress request; the real plugin file owns these constants.
	return;
}

define( 'COMMERCE_BLOCKS_VERSION', '1.3.0' );
define( 'COMMERCE_BLOCKS_FILE', __DIR__ . '/commerce-blocks.php' );
define( 'COMMERCE_BLOCKS_PATH', __DIR__ . '/' );
define( 'COMMERCE_BLOCKS_URL', 'https://example.com/wp-content/plugins/commerce-blocks/' );
define( 'COMMERCE_BLOCKS_BASENAME', 'commerce-blocks/commerce-blocks.php' );
define( 'COMMERCE_BLOCKS_MIN_PHP', '7.4' );
define( 'COMMERCE_BLOCKS_MIN_WP', '6.5' );
define( 'COMMERCE_BLOCKS_MIN_WC', '8.0' );

// WordPress core constants the stubs do not carry. Values match core's own.
define( 'YEAR_IN_SECONDS', 31536000 );
define( 'COOKIEPATH', '/' );
define( 'COOKIE_DOMAIN', '' );
