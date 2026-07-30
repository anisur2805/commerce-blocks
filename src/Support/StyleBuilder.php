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
		// Emitted as the desktop step of the responsive chain rather than as the
		// consumed variable. The tablet and mobile container queries re-point
		// `--cb-title-font-size` at their own step, falling back to this one; if
		// this were the consumed variable itself, an author's size would win on
		// desktop and then be silently dropped in a narrow container.
		'titleFontSize'    => 'title-font-size-desktop',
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

	/**
	 * Card elements that carry their own typography, → CSS custom property stem.
	 *
	 * Deliberately a short list. These are the four things an author reads when
	 * scanning a product card; giving every label and chip its own type controls
	 * would trade a usable panel for a settings dump.
	 *
	 * @var array<string, string>
	 */
	private const TYPOGRAPHY_ELEMENTS = array(
		'title'       => 'title',
		'price'       => 'price',
		'description' => 'description',
		'button'      => 'button',
	);

	/**
	 * Typography properties that vary per device, → CSS custom property suffix.
	 *
	 * Size and leading are what actually break at a narrow width; weight, tracking
	 * and casing read the same at any size, so they are emitted once.
	 *
	 * @var array<string, string>
	 */
	private const TYPOGRAPHY_RESPONSIVE = array(
		'fontSize'   => 'font-size',
		'lineHeight' => 'line-height',
	);

	/**
	 * Typography properties that apply at every width.
	 *
	 * @var array<string, string>
	 */
	private const TYPOGRAPHY_STATIC = array(
		'fontFamily'    => 'font-family',
		'fontWeight'    => 'font-weight',
		'letterSpacing' => 'letter-spacing',
		'textTransform' => 'text-transform',
	);

	/** Device keys, in cascade order: later steps fall back to earlier ones. */
	private const DEVICES = array( 'desktop', 'tablet', 'mobile' );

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

		// After the style map, so that a typography size beats the legacy
		// `style.titleFontSize` that writes to the same custom property.
		self::apply_typography( $builder, is_array( $attributes['typography'] ?? null ) ? $attributes['typography'] : array() );

		return $builder->build();
	}

	/**
	 * Emit the per-element typography custom properties.
	 *
	 * Only the values an author actually set are emitted; the stylesheet holds the
	 * defaults, so an untouched grid ships no typography declarations at all and
	 * a theme's own type scale keeps showing through.
	 *
	 * @param self  $builder    Builder to write into.
	 * @param array $typography The `typography` attribute.
	 */
	private static function apply_typography( self $builder, array $typography ): void {
		foreach ( self::TYPOGRAPHY_ELEMENTS as $element => $stem ) {
			$settings = is_array( $typography[ $element ] ?? null ) ? $typography[ $element ] : array();

			if ( empty( $settings ) ) {
				continue;
			}

			foreach ( self::TYPOGRAPHY_RESPONSIVE as $key => $suffix ) {
				$per_device = is_array( $settings[ $key ] ?? null ) ? $settings[ $key ] : array();

				foreach ( self::DEVICES as $device ) {
					$value = self::sanitize_typography_value( $key, (string) ( $per_device[ $device ] ?? '' ) );

					if ( '' !== $value ) {
						$builder->set( $stem . '-' . $suffix . '-' . $device, $value );
					}
				}
			}

			foreach ( self::TYPOGRAPHY_STATIC as $key => $suffix ) {
				$value = self::sanitize_typography_value( $key, (string) ( $settings[ $key ] ?? '' ) );

				if ( '' !== $value ) {
					$builder->set( $stem . '-' . $suffix, $value );
				}
			}
		}
	}

	/**
	 * Sanitize one typography value. An unrecognized value is dropped, not
	 * clamped: a size of "12" with no unit is a mistake, and guessing a unit for
	 * it would render something the author never asked for.
	 *
	 * @param string $key   Typography property key.
	 * @param string $value Raw value.
	 */
	private static function sanitize_typography_value( string $key, string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		switch ( $key ) {
			case 'fontSize':
				return preg_match( '/^\d+(\.\d+)?(px|rem|em|%|vw)$/', $value ) ? $value : '';

			case 'lineHeight':
				// Unitless is the useful default for leading — it scales with the
				// font size rather than fighting it — so the unit is optional here.
				return preg_match( '/^\d+(\.\d+)?(px|rem|em|%)?$/', $value ) ? $value : '';

			case 'fontFamily':
				// A font stack, not a single name: theme.json ships values like
				// `-apple-system, "Segoe UI", Roboto, sans-serif`, so commas,
				// quotes, hyphens and dots all have to survive. Everything that
				// could end the declaration or open a function is rejected
				// outright — `;`, braces, parentheses, angle brackets, backslash —
				// which also rules out `url(` and anything after it.
				if ( strlen( $value ) > 200 ) {
					return '';
				}

				return preg_match( '/^[a-zA-Z0-9 _\-,.\'"]+$/', $value ) ? $value : '';

			case 'fontWeight':
				return in_array( $value, array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' ), true ) ? $value : '';

			case 'letterSpacing':
				// Negative is legitimate: tightening tracking is how large display
				// text is set.
				return preg_match( '/^-?\d+(\.\d+)?(px|rem|em)$/', $value ) ? $value : '';

			case 'textTransform':
				return in_array( $value, array( 'none', 'uppercase', 'lowercase', 'capitalize' ), true ) ? $value : '';
		}

		return '';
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
