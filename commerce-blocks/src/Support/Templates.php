<?php

namespace CommerceBlocks\Support;

class Templates {
	private static string $plugin_path = COMMERCE_BLOCKS_PATH . 'templates/';

	public static function locate_template( string $template_name ): string {
		$theme_overrides = locate_template(
			array( 'commerce-blocks/' . $template_name )
		);

		if ( ! empty( $theme_overrides ) ) {
			return $theme_overrides;
		}

		$plugin_template = self::$plugin_path . $template_name;

		if ( file_exists( $plugin_template ) ) {
			return $plugin_template;
		}

		return '';
	}

	public static function render( string $template_name, array $args = array() ): void {
		$template = self::locate_template( $template_name );

		if ( empty( $template ) ) {
			return;
		}

		extract( $args ); // phpcs:disable WordPressVIPMinimum.Variables.VariableAnalysis
		include $template;
	}
}
