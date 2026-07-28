<?php

namespace CommerceBlocks\Support;

/**
 * Serializes style attributes to inline CSS custom properties (--cb-*).
 * Keeps the stylesheet static and cache-friendly (PRD §8.3).
 */
class StyleBuilder {

	/**
	 * Allow-list of style keys → CSS custom property suffixes.
	 * Values are sanitized per type below.
	 *
	 * @var array<string, string>
	 */
	private const STYLE_MAP = array(
		'cardBackground'   => 'card-bg',
		'cardBorderColor'  => 'card-border-color',
		'cardBorderRadius' => 'card-radius',
		'cardShadow'       => 'card-shadow',
		'cardPadding'      => 'card-padding',
		'imageRadius'      => 'image-radius',
		'imageAspectRatio' => 'image-aspect-ratio',
		'titleColor'       => 'title-color',
		'titleHoverColor'  => 'title-hover-color',
		'titleFontSize'    => 'title-font-size',
		'priceColor'       => 'price-color',
		'priceSaleColor'   => 'price-sale-color',
		'starColor'        => 'star-color',
		'buttonBackground' => 'button-bg',
		'buttonColor'      => 'button-color',
		'buttonHoverBackground' => 'button-hover-bg',
		'buttonHoverColor' => 'button-hover-color',
		'buttonRadius'     => 'button-radius',
		'badgeBackground'  => 'badge-bg',
		'badgeColor'       => 'badge-color',
	);

	private array $styles = array();

	public function set( string $property, string $value ): self {
		$this->styles[ '--cb-' . $property ] = $value;
		return $this;
	}

	public function set_many( array $styles ): self {
		foreach ( $styles as $property => $value ) {
			$this->set( $property, $value );
		}
		return $this;
	}

	/**
	 * Build the raw CSS declaration list (no `style=` wrapper, no escaping).
	 *
	 * Returns declarations rather than a full attribute so the result can be
	 * handed to get_block_wrapper_attributes(), which merges it with the
	 * inline styles core generates from block supports (spacing, colour…) and
	 * escapes the combined value itself. Escaping here would double-encode.
	 */
	public function build(): string {
		if ( empty( $this->styles ) ) {
			return '';
		}

		$parts = array();
		foreach ( $this->styles as $property => $value ) {
			$parts[] = $property . ':' . $value;
		}

		return implode( ';', $parts );
	}

	/**
	 * @param array $styles property => value pairs.
	 */
	public static function from_array( array $styles ): string {
		$builder = new self();
		foreach ( $styles as $property => $value ) {
			$builder->set( $property, (string) $value );
		}
		return $builder->build();
	}

	/**
	 * Build the wrapper style attribute from normalized block attributes:
	 * responsive columns, gap, and the curated `style` object (§8.3).
	 *
	 * @param array $attributes Normalized attributes (see Renderer::normalize_attributes).
	 */
	public static function from_attributes( array $attributes ): string {
		$builder = new self();

		$columns = $attributes['columns'] ?? array();
		$builder->set( 'columns-desktop', (string) absint( $columns['desktop'] ?? 4 ) );
		$builder->set( 'columns-tablet', (string) absint( $columns['tablet'] ?? 2 ) );
		$builder->set( 'columns-mobile', (string) absint( $columns['mobile'] ?? 1 ) );
		$builder->set( 'grid-gap', absint( $attributes['gap'] ?? 24 ) . 'px' );

		$style = is_array( $attributes['style'] ?? null ) ? $attributes['style'] : array();
		foreach ( self::STYLE_MAP as $key => $css_var ) {
			if ( ! isset( $style[ $key ] ) || '' === $style[ $key ] ) {
				continue;
			}
			$value = self::sanitize_style_value( $key, (string) $style[ $key ] );
			if ( '' !== $value ) {
				$builder->set( $css_var, $value );
			}
		}

		return $builder->build();
	}

	/**
	 * Sanitize a style value by key type.
	 *
	 * @param string $key   Style attribute key.
	 * @param string $value Raw value.
	 */
	private static function sanitize_style_value( string $key, string $value ): string {
		// Color keys → hex/rgb(a)/named via sanitize_hex_color fallback.
		$color_keys = array(
			'cardBackground',
			'cardBorderColor',
			'titleColor',
			'titleHoverColor',
			'priceColor',
			'priceSaleColor',
			'starColor',
			'buttonBackground',
			'buttonColor',
			'buttonHoverBackground',
			'buttonHoverColor',
			'badgeBackground',
			'badgeColor',
		);

		if ( in_array( $key, $color_keys, true ) ) {
			$hex = sanitize_hex_color( $value );
			if ( null !== $hex ) {
				return $hex;
			}
			// Allow rgb()/rgba() forms.
			if ( preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)$/', $value ) ) {
				return $value;
			}
			return '';
		}

		// Dimension keys → number + unit.
		$dimension_keys = array(
			'cardBorderRadius',
			'cardPadding',
			'imageRadius',
			'titleFontSize',
			'buttonRadius',
		);
		if ( in_array( $key, $dimension_keys, true ) ) {
			if ( preg_match( '/^\d+(\.\d+)?(px|rem|em|%)$/', $value ) ) {
				return $value;
			}
			return '';
		}

		// Aspect ratio → e.g. "1 / 1", "4 / 3", "auto".
		if ( 'imageAspectRatio' === $key ) {
			if ( preg_match( '/^(\d+(\.\d+)?\s*\/\s*\d+(\.\d+)?|auto)$/', $value ) ) {
				return $value;
			}
			return '';
		}

		// Shadow → restricted character set.
		if ( 'cardShadow' === $key ) {
			$value = str_replace( array( '"', "'", '<', '>', '&', ';', '(', ')' ), '', $value );
			if ( preg_match( '/^[a-z0-9#.,\s%-]+$/i', $value ) ) {
				return $value;
			}
			return '';
		}

		return '';
	}
}
