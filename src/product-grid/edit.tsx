/**
 * Product Grid block editor UI.
 *
 * Inspector panels: Query, Layout, Display, Badges, Style, Pagination (PRD §8.8).
 * Preview via ServerSideRender so authors see real products.
 */
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { InspectorControls, useBlockProps, useSettings } from '@wordpress/block-editor';
import ServerSideRender from '@wordpress/server-side-render';
import {
	BaseControl,
	Button,
	ColorPalette,
	Dashicon,
	Dropdown,
	FormTokenField,
	PanelBody,
	Placeholder,
	RangeControl,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
	__experimentalNumberControl as NumberControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOptionIcon as ToggleGroupControlOptionIcon,
	__experimentalUnitControl as UnitControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

const QUERY_TYPES = [
	{ value: 'recent', label: __( 'Recent', 'commerce-blocks' ) },
	{ value: 'all', label: __( 'All products', 'commerce-blocks' ) },
	{ value: 'featured', label: __( 'Featured', 'commerce-blocks' ) },
	{ value: 'on_sale', label: __( 'On sale', 'commerce-blocks' ) },
	{ value: 'best_selling', label: __( 'Best selling', 'commerce-blocks' ) },
	{ value: 'top_rated', label: __( 'Top rated', 'commerce-blocks' ) },
	{ value: 'recently_viewed', label: __( 'Recently viewed', 'commerce-blocks' ) },
	{ value: 'wishlist', label: __( 'Wishlist', 'commerce-blocks' ) },
	{ value: 'manual', label: __( 'Manual selection', 'commerce-blocks' ) },
];

const ORDER_BY_OPTIONS = [
	{ value: 'date', label: __( 'Date', 'commerce-blocks' ) },
	{ value: 'title', label: __( 'Title', 'commerce-blocks' ) },
	{ value: 'price', label: __( 'Price', 'commerce-blocks' ) },
	{ value: 'popularity', label: __( 'Popularity', 'commerce-blocks' ) },
	{ value: 'rating', label: __( 'Rating', 'commerce-blocks' ) },
	{ value: 'menu_order', label: __( 'Menu order', 'commerce-blocks' ) },
	{ value: 'rand', label: __( 'Random', 'commerce-blocks' ) },
];

const ORDER_OPTIONS = [
	{ value: 'DESC', label: __( 'Descending', 'commerce-blocks' ) },
	{ value: 'ASC', label: __( 'Ascending', 'commerce-blocks' ) },
];

const LAYOUT_OPTIONS = [
	{ value: 'grid', label: __( 'Grid', 'commerce-blocks' ) },
	{ value: 'list', label: __( 'List', 'commerce-blocks' ) },
];

const PRESET_OPTIONS = [
	{ value: 'classic', label: __( 'Classic', 'commerce-blocks' ) },
	{ value: 'bordered', label: __( 'Bordered', 'commerce-blocks' ) },
	{ value: 'minimal', label: __( 'Minimal', 'commerce-blocks' ) },
	{ value: 'overlay', label: __( 'Overlay', 'commerce-blocks' ) },
	{ value: 'spotlight', label: __( 'Spotlight', 'commerce-blocks' ) },
	{ value: 'split', label: __( 'Split', 'commerce-blocks' ) },
];

/**
 * One line per preset, shown under the select for whichever is chosen.
 *
 * A select can only carry one `help` string, and six bare nouns ("Spotlight"?)
 * are not something an author can choose between without inserting each one and
 * looking. Describing the selected value at least turns the choice into a
 * confirm-or-move-on, instead of a guess with a page reload attached.
 */
const PRESET_HELP: Record< string, string > = {
	classic: __( 'Standard card; an accent underline resolves on hover.', 'commerce-blocks' ),
	bordered: __( 'Flat outlined card, no shadow, full-bleed image.', 'commerce-blocks' ),
	minimal: __( 'No card chrome; quiet, type-led, add-to-cart reads as a link.', 'commerce-blocks' ),
	overlay: __( 'Image-first tile with the content over a scrim.', 'commerce-blocks' ),
	spotlight: __( 'Quiet card; actions reveal over the image on hover or focus.', 'commerce-blocks' ),
	split: __( 'Image beside the content, in a compact horizontal card.', 'commerce-blocks' ),
};

const IMAGE_SIZE_OPTIONS = [
	{ value: 'woocommerce_thumbnail', label: __( 'Shop thumbnail', 'commerce-blocks' ) },
	{ value: 'woocommerce_single', label: __( 'Single product', 'commerce-blocks' ) },
	{ value: 'medium', label: __( 'Medium', 'commerce-blocks' ) },
	{ value: 'large', label: __( 'Large', 'commerce-blocks' ) },
];

const BADGE_POSITION_OPTIONS = [
	{ value: 'top-left', label: __( 'Top left', 'commerce-blocks' ) },
	{ value: 'top-right', label: __( 'Top right', 'commerce-blocks' ) },
];

const BADGE_STYLE_OPTIONS = [
	{ value: 'solid', label: __( 'Solid', 'commerce-blocks' ) },
	{ value: 'outline', label: __( 'Outline', 'commerce-blocks' ) },
	{ value: 'gradient', label: __( 'Gradient', 'commerce-blocks' ) },
];

const PAGINATION_TYPES = [
	{ value: 'numbers', label: __( 'Numbered', 'commerce-blocks' ) },
	{ value: 'load_more', label: __( 'Load more', 'commerce-blocks' ) },
	{ value: 'infinite_scroll', label: __( 'Infinite scroll', 'commerce-blocks' ) },
];

const HOVER_CARD_OPTIONS = [
	{ value: 'none', label: __( 'None', 'commerce-blocks' ) },
	{ value: 'lift', label: __( 'Lift', 'commerce-blocks' ) },
	{ value: 'zoom', label: __( 'Zoom', 'commerce-blocks' ) },
];

const HOVER_IMAGE_OPTIONS = [
	{ value: 'none', label: __( 'None', 'commerce-blocks' ) },
	{ value: 'zoom', label: __( 'Zoom', 'commerce-blocks' ) },
	{ value: 'fade-to-secondary', label: __( 'Fade to secondary image', 'commerce-blocks' ) },
];

const ASPECT_RATIO_OPTIONS = [
	{ value: '1 / 1', label: __( 'Square (1:1)', 'commerce-blocks' ) },
	{ value: '4 / 3', label: __( 'Landscape (4:3)', 'commerce-blocks' ) },
	{ value: '3 / 4', label: __( 'Portrait (3:4)', 'commerce-blocks' ) },
	{ value: 'auto', label: __( 'Natural', 'commerce-blocks' ) },
];

/**
 * Shadow presets.
 *
 * Values must survive StyleBuilder::sanitize_style_value(), which strips
 * parentheses before matching — an `rgba(…)` preset came out the other side as
 * `rgba0, 0, 0, 0.12`, which is invalid inside `box-shadow: var(--cb-card-shadow), …`
 * and silently blanked the card shadow instead of changing it. Eight-digit hex
 * carries the same alpha with no parentheses.
 */
const SHADOW_OPTIONS = [
	{ value: '', label: __( 'Default', 'commerce-blocks' ) },
	{ value: 'none', label: __( 'None', 'commerce-blocks' ) },
	{ value: '0 1px 3px #0000001a', label: __( 'Soft', 'commerce-blocks' ) },
	{ value: '0 4px 12px #0000001f', label: __( 'Medium', 'commerce-blocks' ) },
	{ value: '0 8px 24px #00000029', label: __( 'Strong', 'commerce-blocks' ) },
];

/**
 * Units accepted by StyleBuilder's dimension sanitizer. Anything else — a bare
 * `8`, or `vw` — is dropped server-side, so the control must not be able to
 * produce it.
 */
const CSS_UNITS = [
	{ value: 'px', label: 'px', default: 0 },
	{ value: 'rem', label: 'rem', default: 0 },
	{ value: 'em', label: 'em', default: 0 },
	{ value: '%', label: '%', default: 0 },
];

/**
 * Units StyleBuilder::sanitize_typography_value() accepts for `fontSize`.
 *
 * `vw` is allowed here and nowhere else in the file, so this list cannot be
 * shared with CSS_UNITS above. Going through UnitControl with a units list is
 * also the reason a bare `16` cannot reach the server: UnitControl always
 * re-joins the parsed quantity with a unit from this list.
 */
const FONT_SIZE_UNITS = [
	{ value: 'px', label: 'px', default: 16, step: 1 },
	{ value: 'rem', label: 'rem', default: 1, step: 0.05 },
	{ value: 'em', label: 'em', default: 1, step: 0.05 },
	{ value: '%', label: '%', default: 100, step: 1 },
	{ value: 'vw', label: 'vw', default: 2, step: 0.1 },
];

/** Units accepted for `letterSpacing`. No `%` — the sanitizer rejects it. */
const LETTER_SPACING_UNITS = [
	{ value: 'px', label: 'px', default: 0, step: 0.1 },
	{ value: 'em', label: 'em', default: 0, step: 0.01 },
	{ value: 'rem', label: 'rem', default: 0, step: 0.01 },
];

/**
 * Card elements that carry their own typography.
 *
 * Mirrors StyleBuilder::TYPOGRAPHY_ELEMENTS — a key that is not in that list is
 * dropped server-side, so this list is not free to grow on its own.
 */
const TYPOGRAPHY_ELEMENTS = [
	{ key: 'title', label: __( 'Title', 'commerce-blocks' ) },
	{ key: 'price', label: __( 'Price', 'commerce-blocks' ) },
	{ key: 'description', label: __( 'Description', 'commerce-blocks' ) },
	{ key: 'button', label: __( 'Button', 'commerce-blocks' ) },
];

/**
 * Device switcher entries, in the same cascade order the server uses: a device
 * with no value of its own falls back to the one before it.
 */
const TYPOGRAPHY_DEVICES = [
	{ value: 'desktop', label: __( 'Desktop', 'commerce-blocks' ), icon: <Dashicon icon="desktop" /> },
	{ value: 'tablet', label: __( 'Tablet', 'commerce-blocks' ), icon: <Dashicon icon="tablet" /> },
	{ value: 'mobile', label: __( 'Mobile', 'commerce-blocks' ), icon: <Dashicon icon="smartphone" /> },
];

/** Which devices a given device inherits from, nearest first. */
const DEVICE_INHERITS_FROM: Record< string, string[] > = {
	desktop: [],
	tablet: [ 'desktop' ],
	mobile: [ 'tablet', 'desktop' ],
};

const DEVICE_LABELS: Record< string, string > = {
	desktop: __( 'Desktop', 'commerce-blocks' ),
	tablet: __( 'Tablet', 'commerce-blocks' ),
	mobile: __( 'Mobile', 'commerce-blocks' ),
};

/**
 * Exactly the weights StyleBuilder accepts, plus an empty "inherit" entry.
 */
const FONT_WEIGHT_OPTIONS = [
	{ value: '', label: __( 'Default', 'commerce-blocks' ) },
	{ value: '100', label: __( '100 — Thin', 'commerce-blocks' ) },
	{ value: '200', label: __( '200 — Extra light', 'commerce-blocks' ) },
	{ value: '300', label: __( '300 — Light', 'commerce-blocks' ) },
	{ value: '400', label: __( '400 — Regular', 'commerce-blocks' ) },
	{ value: '500', label: __( '500 — Medium', 'commerce-blocks' ) },
	{ value: '600', label: __( '600 — Semi bold', 'commerce-blocks' ) },
	{ value: '700', label: __( '700 — Bold', 'commerce-blocks' ) },
	{ value: '800', label: __( '800 — Extra bold', 'commerce-blocks' ) },
	{ value: '900', label: __( '900 — Black', 'commerce-blocks' ) },
	{ value: 'normal', label: __( 'Normal (keyword)', 'commerce-blocks' ) },
	{ value: 'bold', label: __( 'Bold (keyword)', 'commerce-blocks' ) },
];

const TEXT_TRANSFORM_OPTIONS = [
	{ value: '', label: __( 'Default', 'commerce-blocks' ) },
	{ value: 'none', label: __( 'None', 'commerce-blocks' ) },
	{ value: 'uppercase', label: __( 'Uppercase', 'commerce-blocks' ) },
	{ value: 'lowercase', label: __( 'Lowercase', 'commerce-blocks' ) },
	{ value: 'capitalize', label: __( 'Capitalize', 'commerce-blocks' ) },
];

/**
 * The exact test StyleBuilder::sanitize_typography_value() applies to
 * `fontFamily`, mirrored so the control cannot offer a value the server will
 * silently drop.
 *
 * A stack has to survive whole — commas, quotes, hyphens and dots are all
 * legitimate inside `-apple-system, "Segoe UI", Roboto, sans-serif` — while
 * anything that could close the declaration or open a function is rejected.
 * PHP measures bytes with strlen(); JS measures UTF-16 units. They can only
 * disagree on non-ASCII input, which the pattern already rejects, so comparing
 * `.length` here is not a loophole.
 */
const FONT_FAMILY_PATTERN = /^[a-zA-Z0-9 _\-,.'"]+$/;
const FONT_FAMILY_MAX_LENGTH = 200;

/**
 * Attributes whose change forces a fresh product query on the server.
 *
 * Everything else only re-skins markup the server already has cached warm, so
 * it does not deserve the same waiting period. See the debounce below.
 */
const QUERY_ATTRIBUTES = new Set( [
	'queryType',
	'number',
	'categories',
	'tags',
	'include',
	'exclude',
	'orderBy',
	'order',
	'excludeOutOfStock',
	'excludeNoImage',
] );

/** Hold a query change until the author stops fiddling with it. */
const QUERY_DEBOUNCE_MS = 400;

/**
 * Presentation changes (colours, toggles, spacing) go straight through.
 *
 * ServerSideRender already debounces its own fetches by 500ms internally, so
 * this layer was stacking on top of that: a colour swatch took ~900ms plus a
 * round trip before anything moved, which is what made styling feel dead.
 */
const PRESENTATION_DEBOUNCE_MS = 0;

/**
 * Multi-select for taxonomy terms, stored as term IDs.
 */
function TermTokenField( { label, help, taxonomy, values, onChange } ) {
	const [ terms, setTerms ] = useState( [] );

	useEffect( () => {
		let cancelled = false;
		apiFetch( {
			path: `/wp/v2/${ taxonomy }?per_page=100&hide_empty=0&_fields=id,name`,
		} )
			.then( ( result ) => {
				if ( ! cancelled ) {
					setTerms( result );
				}
			} )
			.catch( () => {} );
		return () => {
			cancelled = true;
		};
	}, [ taxonomy ] );

	const suggestions = terms.map( ( term ) => term.name );
	const tokens = values.map( ( id ) => {
		const term = terms.find( ( item ) => item.id === id );
		return term ? term.name : String( id );
	} );

	const handleChange = ( newTokens ) => {
		const ids = newTokens
			.map( ( token ) => {
				const term = terms.find( ( item ) => item.name === token );
				return term ? term.id : parseInt( token, 10 );
			} )
			.filter( ( id ) => Number.isInteger( id ) && id > 0 );
		onChange( ids );
	};

	return (
		<FormTokenField
			label={ label }
			help={ help }
			value={ tokens }
			suggestions={ suggestions }
			onChange={ handleChange }
		/>
	);
}

/**
 * Multi-select for raw product IDs.
 */
function IdTokenField( { label, help, values, onChange } ) {
	const tokens = values.map( ( id ) => String( id ) );
	const handleChange = ( newTokens ) => {
		const ids = newTokens
			.map( ( token ) => parseInt( token, 10 ) )
			.filter( ( id ) => Number.isInteger( id ) && id > 0 );
		onChange( ids );
	};
	return (
		<FormTokenField
			label={ label }
			help={ help }
			value={ tokens }
			onChange={ handleChange }
		/>
	);
}

/**
 * Theme colour palette, when the running WordPress exposes it.
 *
 * Resolved once at module scope so the hook call itself stays unconditional.
 */
const useThemePalette =
	typeof useSettings === 'function'
		? () => useSettings( 'color.palette' )[ 0 ]
		: () => undefined;

/**
 * The font families this site actually has registered.
 *
 * Sourced from the editor's own settings — theme.json plus anything installed
 * through the Font Library — rather than a bundled list, because core only
 * prints `@font-face` rules for families it knows about. A hardcoded list would
 * render in the editor and then fall back to a system font on the front end,
 * and would put a third-party request on a site whose owner never asked for one.
 *
 * Unlike `typography.fontSizes`, the `typography.fontFamilies` path is not in
 * core's `__EXPERIMENTAL_PATHS_WITH_OVERRIDE` map, so it arrives in the shape
 * theme.json stores it in — `{ default, theme, custom }` — not as a flat array.
 * Normalizing is left to buildFontFamilyOptions() below, which also copes with a
 * plain array in case a `blockEditor.useSetting.before` filter hands one back.
 */
const useSiteFontFamilies =
	typeof useSettings === 'function'
		? () => useSettings( 'typography.fontFamilies' )[ 0 ]
		: () => undefined;

type FontFamilyPreset = { fontFamily?: string; name?: string; slug?: string };

/**
 * Generic stacks, offered alongside whatever the site has registered.
 *
 * Sourcing the list from the site alone is correct but not sufficient: a theme
 * that declares no `theme.json` font families — Hello Elementor, the theme this
 * was built against, declares none — leaves the control with a single "Default"
 * entry, which is a font picker that cannot pick a font.
 *
 * These are stacks, not webfonts. Every family named here is either a CSS
 * generic or ships with the operating systems the site's visitors are already
 * using, so choosing one loads nothing, requests nothing from a third party, and
 * renders the same in the editor as on the front end. Anything that would need
 * an `@font-face` belongs in theme.json or the Font Library, where core will
 * print the rule for it — and it then shows up in this list on its own.
 */
const SYSTEM_FONT_FAMILIES: FontFamilyPreset[] = [
	{
		name: __( 'System UI', 'commerce-blocks' ),
		fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
	},
	{ name: __( 'Sans-serif', 'commerce-blocks' ), fontFamily: 'sans-serif' },
	{ name: __( 'Serif', 'commerce-blocks' ), fontFamily: 'serif' },
	{ name: __( 'Monospace', 'commerce-blocks' ), fontFamily: 'monospace' },
	{ name: 'Arial', fontFamily: 'Arial, Helvetica, sans-serif' },
	{ name: 'Helvetica', fontFamily: '"Helvetica Neue", Helvetica, Arial, sans-serif' },
	{ name: 'Verdana', fontFamily: 'Verdana, Geneva, sans-serif' },
	{ name: 'Tahoma', fontFamily: 'Tahoma, Verdana, sans-serif' },
	{ name: 'Trebuchet MS', fontFamily: '"Trebuchet MS", Tahoma, sans-serif' },
	{ name: 'Georgia', fontFamily: 'Georgia, "Times New Roman", serif' },
	{ name: 'Times New Roman', fontFamily: '"Times New Roman", Times, serif' },
	{ name: 'Palatino', fontFamily: '"Palatino Linotype", Palatino, Georgia, serif' },
	{ name: 'Courier New', fontFamily: '"Courier New", Courier, monospace' },
];

/**
 * Flatten the registered families into select options.
 *
 * Origins are read in core's own merge order (default, then theme, then
 * custom), the CSS stack is what gets stored, and the human name is what gets
 * shown. Families whose stack would fail the server-side test are dropped here
 * rather than offered and then silently ignored on render.
 */
function buildFontFamilyOptions( raw: unknown ): { value: string; label: string }[] {
	const source = raw as Record< string, FontFamilyPreset[] > | FontFamilyPreset[] | undefined;

	// The site's own families first: a family the theme went to the trouble of
	// registering is more likely to be the one the author wants than a generic
	// stack. Duplicates collapse below, so a theme that registers Georgia takes
	// the entry and its own name for it.
	const entries: FontFamilyPreset[] = [
		...( Array.isArray( source )
			? source
			: [ 'default', 'theme', 'custom' ].flatMap( ( origin ) => source?.[ origin ] ?? [] ) ),
		...SYSTEM_FONT_FAMILIES,
	];

	const seen = new Set< string >();
	const options: { value: string; label: string }[] = [];

	entries.forEach( ( entry ) => {
		const value = String( entry?.fontFamily ?? '' ).trim();

		if ( ! value || seen.has( value ) || ! isAllowedFontFamily( value ) ) {
			return;
		}

		seen.add( value );
		options.push( { value, label: entry?.name || entry?.slug || value } );
	} );

	return options;
}

/** Mirror of the server-side `fontFamily` test. See FONT_FAMILY_PATTERN. */
function isAllowedFontFamily( value: string ): boolean {
	return value.length <= FONT_FAMILY_MAX_LENGTH && FONT_FAMILY_PATTERN.test( value );
}

/**
 * Labeled color control bound to a style-attribute key.
 *
 * Without a `colors` list ColorPalette renders only the custom picker, so the
 * theme's own palette never appeared — every colour had to be dialled in by
 * hand.
 */
function StyleColorControl( { label, value, colors, onChange } ) {
	return (
		<BaseControl label={ label } className="cb-editor-color-control">
			<ColorPalette
				colors={ colors }
				value={ value || undefined }
				onChange={ ( v ) => onChange( v || '' ) }
				clearable
				enableAlpha={ false }
			/>
		</BaseControl>
	);
}

/**
 * Dimension control that can only emit values the server will accept.
 */
function StyleDimensionControl( {
	label,
	value,
	onChange,
	help,
	placeholder,
}: {
	label: string;
	value?: string;
	onChange: ( value: string ) => void;
	help?: string;
	placeholder?: string;
} ) {
	return (
		<UnitControl
			label={ label }
			help={ help }
			placeholder={ placeholder }
			units={ CSS_UNITS }
			value={ value || '' }
			onChange={ ( v ) => onChange( v ?? '' ) }
		/>
	);
}

type TypographySettings = {
	fontSize?: Record< string, string >;
	lineHeight?: Record< string, string >;
	fontFamily?: string;
	fontWeight?: string;
	letterSpacing?: string;
	textTransform?: string;
};

/**
 * Drop empty strings and the now-empty objects around them.
 *
 * Without this, clearing a field leaves `{ title: { fontSize: {} } }` behind:
 * invisible in the UI, but serialized into the post content forever and enough
 * to make `empty( $settings )` on the PHP side stop short-circuiting.
 */
function pruneEmpty( value: Record< string, any > ): Record< string, any > {
	const result: Record< string, any > = {};

	Object.keys( value ).forEach( ( key ) => {
		const entry = value[ key ];

		if ( entry && 'object' === typeof entry && ! Array.isArray( entry ) ) {
			const nested = pruneEmpty( entry );
			if ( Object.keys( nested ).length > 0 ) {
				result[ key ] = nested;
			}
			return;
		}

		if ( '' !== entry && undefined !== entry && null !== entry ) {
			result[ key ] = entry;
		}
	} );

	return result;
}

/**
 * The value a device would show if it has none of its own, and where it comes
 * from — used to fill placeholders instead of showing an empty box.
 */
function inheritedValue(
	perDevice: Record< string, string > = {},
	device: string
): { value: string; from: string } | undefined {
	const sources = DEVICE_INHERITS_FROM[ device ] || [];
	const from = sources.find( ( source ) => !! perDevice[ source ] );
	return from ? { value: perDevice[ from ], from } : undefined;
}

/** Split "1.25rem" into its parts so a placeholder can address each field. */
function splitDimension( raw?: string ): { quantity?: string; unit?: string } {
	if ( ! raw ) {
		return {};
	}
	const quantity = parseFloat( raw );
	const unit = raw.match( /(px|rem|em|%|vw)$/ );
	return {
		quantity: Number.isFinite( quantity ) ? String( quantity ) : undefined,
		unit: unit ? unit[ 1 ] : undefined,
	};
}

/**
 * Put the inherited unit first so an empty override field shows the unit it is
 * about to override, rather than defaulting the select to `px` next to a
 * placeholder that reads `1.25`.
 */
function unitsPreferring( units: typeof FONT_SIZE_UNITS, unit?: string ) {
	if ( ! unit ) {
		return units;
	}
	const match = units.find( ( item ) => item.value === unit );
	return match ? [ match, ...units.filter( ( item ) => item !== match ) ] : units;
}

/** Whether this element carries any typography at all — i.e. whether Reset has work to do. */
function hasTypography( settings: TypographySettings ): boolean {
	return Object.keys( pruneEmpty( settings as Record< string, any > ) ).length > 0;
}

/**
 * The font family select for one element.
 *
 * Split out because the empty case needs prose, not an empty dropdown: a site
 * with no theme.json families and nothing in the Font Library has nothing to
 * offer, and saying so is more useful than a select with one entry and no
 * explanation. "Default" is always present so a chosen family can be cleared
 * back to inherit.
 */
function FontFamilyControl( {
	value,
	fontFamilies,
	onChange,
}: {
	value: string;
	fontFamilies: { value: string; label: string }[];
	onChange: ( value: string ) => void;
} ) {
	const options = [ { value: '', label: __( 'Default (theme font)', 'commerce-blocks' ) }, ...fontFamilies ];

	/*
	 * A family that was picked and later removed from the theme or Font Library
	 * would otherwise leave the select blank, and the next change to any other
	 * field would quietly overwrite it. Keeping it selectable makes it visible
	 * and clearable instead.
	 */
	if ( value && ! options.some( ( option ) => option.value === value ) ) {
		options.push( {
			value,
			/* translators: %s: CSS font stack that is no longer registered. */
			label: sprintf( __( '%s (no longer registered)', 'commerce-blocks' ), value ),
		} );
	}

	return (
		<SelectControl
			label={ __( 'Font family', 'commerce-blocks' ) }
			value={ value }
			options={ options }
			help={ __(
				'The list holds this site’s registered families plus stacks that need no webfont. To add more, install them through the Font Library — WordPress only loads families it knows about.',
				'commerce-blocks'
			) }
			onChange={ ( next ) => onChange( next ) }
		/>
	);
}

/**
 * The contents of one element's typography popover.
 *
 * Order follows Elementor: family first (one choice for the element, at every
 * width), then the device switcher sitting directly on top of the two fields it
 * scopes. Size and leading are the only per-device properties the server
 * stores, so they are the only things inside the switcher's box — the boxing is
 * what stops weight and tracking from reading as responsive too.
 */
function TypographyFields( {
	settings,
	fontFamilies,
	device,
	setDevice,
	onChange,
	onReset,
}: {
	settings: TypographySettings;
	fontFamilies: { value: string; label: string }[];
	device: string;
	setDevice: ( device: string ) => void;
	onChange: ( property: string, value: string, device?: string ) => void;
	onReset: () => void;
} ) {
	const fontSize = settings.fontSize || {};
	const lineHeight = settings.lineHeight || {};

	const fontSizeValue = fontSize[ device ] || '';
	const lineHeightValue = lineHeight[ device ] || '';

	const inheritedSize = inheritedValue( fontSize, device );
	const inheritedLeading = inheritedValue( lineHeight, device );
	const inheritedSizeParts = splitDimension( inheritedSize?.value );

	const inheritNote = ( inherited?: { value: string; from: string } ) =>
		inherited
			? sprintf(
					/* translators: 1: CSS value, e.g. 1.25rem. 2: device name, e.g. Desktop. */
					__( 'Empty inherits %1$s from %2$s.', 'commerce-blocks' ),
					inherited.value,
					DEVICE_LABELS[ inherited.from ]
			  )
			: undefined;

	return (
		<div className="cb-typography-popover__body">
			<FontFamilyControl
				value={ settings.fontFamily || '' }
				fontFamilies={ fontFamilies }
				onChange={ ( value ) => onChange( 'fontFamily', value ) }
			/>

			<div className="cb-typography-popover__responsive">
				<div className="cb-editor-device-switcher">
					<ToggleGroupControl
						label={ __( 'Device', 'commerce-blocks' ) }
						value={ device }
						onChange={ ( value ) => setDevice( String( value || 'desktop' ) ) }
						help={ __(
							'Font size and line height below apply to this width and narrower.',
							'commerce-blocks'
						) }
						__nextHasNoMarginBottom
					>
						{ TYPOGRAPHY_DEVICES.map( ( entry ) => (
							<ToggleGroupControlOptionIcon
								key={ entry.value }
								value={ entry.value }
								label={ entry.label }
								icon={ entry.icon }
							/>
						) ) }
					</ToggleGroupControl>
				</div>

				<UnitControl
					label={ __( 'Font size', 'commerce-blocks' ) }
					value={ fontSizeValue }
					units={ fontSizeValue ? FONT_SIZE_UNITS : unitsPreferring( FONT_SIZE_UNITS, inheritedSizeParts.unit ) }
					min={ 0 }
					placeholder={ inheritedSizeParts.quantity }
					help={ inheritNote( inheritedSize ) }
					onChange={ ( value ) => onChange( 'fontSize', value ?? '', device ) }
				/>

				<NumberControl
					label={ __( 'Line height', 'commerce-blocks' ) }
					value={ lineHeightValue }
					min={ 0 }
					step={ 0.1 }
					placeholder={ inheritedLeading?.value }
					help={
						inheritNote( inheritedLeading ) ||
						__( 'Unitless, e.g. 1.4. Leave empty to inherit.', 'commerce-blocks' )
					}
					onChange={ ( value ) => onChange( 'lineHeight', value ?? '', device ) }
				/>
			</div>

			<SelectControl
				label={ __( 'Font weight', 'commerce-blocks' ) }
				value={ settings.fontWeight || '' }
				options={ FONT_WEIGHT_OPTIONS }
				onChange={ ( value ) => onChange( 'fontWeight', value ) }
			/>

			<UnitControl
				label={ __( 'Letter spacing', 'commerce-blocks' ) }
				value={ settings.letterSpacing || '' }
				units={ LETTER_SPACING_UNITS }
				help={ __( 'Negative values tighten the tracking.', 'commerce-blocks' ) }
				onChange={ ( value ) => onChange( 'letterSpacing', value ?? '' ) }
			/>

			<SelectControl
				label={ __( 'Text transform', 'commerce-blocks' ) }
				value={ settings.textTransform || '' }
				options={ TEXT_TRANSFORM_OPTIONS }
				onChange={ ( value ) => onChange( 'textTransform', value ) }
			/>

			{ /*
			  * Reset stays inside the popover, and clears the element outright.
			  * Behind a popover the fields are not all on screen at once, so
			  * "start this element over" cannot reasonably cost six visits to
			  * six controls. It does not close the popover: the point is to see
			  * the fields go back to their inherited placeholders.
			  */ }
			<div className="cb-typography-popover__footer">
				<Button variant="tertiary" disabled={ ! hasTypography( settings ) } onClick={ onReset }>
					{ __( 'Reset', 'commerce-blocks' ) }
				</Button>
			</div>
		</div>
	);
}

/**
 * One element's row in the Typography panel: a label and an edit toggle.
 *
 * Four elements' worth of stacked sections made the panel taller than the
 * sidebar, so each element collapses to a row and puts its controls in a
 * popover — the shape authors already know from Elementor. Dropdown is doing
 * the fiddly half: Escape and click-outside dismiss it, and focus returns to
 * this toggle when it closes.
 *
 * The device being edited is session state, not block state, and it lives here
 * rather than in the popover so that closing and reopening does not snap the
 * author back to Desktop mid-edit.
 */
function TypographyRow( {
	label,
	settings,
	fontFamilies,
	onChange,
	onReset,
}: {
	label: string;
	settings: TypographySettings;
	fontFamilies: { value: string; label: string }[];
	onChange: ( property: string, value: string, device?: string ) => void;
	onReset: () => void;
} ) {
	const [ device, setDevice ] = useState( 'desktop' );
	const isCustomised = hasTypography( settings );

	return (
		<Dropdown
			className="cb-typography-row"
			contentClassName="cb-typography-popover"
			popoverProps={ { placement: 'left-start', offset: 12 } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<>
					<span className="cb-typography-row__label">
						{ label }
						{ /* The dot answers "which of these four did I touch?" at a
						     glance; screen readers get the same fact from the
						     toggle's label rather than from a decorative span. */ }
						{ isCustomised && <span className="cb-typography-row__dot" aria-hidden="true" /> }
					</span>
					<Button
						className="cb-typography-row__toggle"
						icon={ <Dashicon icon="edit" /> }
						isPressed={ isOpen }
						aria-expanded={ isOpen }
						label={
							isCustomised
								? /* translators: %s: card element name, e.g. Title. */
								  sprintf( __( 'Edit %s typography (customised)', 'commerce-blocks' ), label )
								: /* translators: %s: card element name, e.g. Title. */
								  sprintf( __( 'Edit %s typography', 'commerce-blocks' ), label )
						}
						showTooltip
						onClick={ onToggle }
					/>
				</>
			) }
			renderContent={ () => (
				<TypographyFields
					settings={ settings }
					fontFamilies={ fontFamilies }
					device={ device }
					setDevice={ setDevice }
					onChange={ onChange }
					onReset={ onReset }
				/>
			) }
		/>
	);
}

/**
 * Preview state while a render is in flight.
 *
 * Keeps the previous markup at full opacity — dimming it is what made small
 * changes read as "nothing happened" — and pins a small badge so the author can
 * see the preview is catching up.
 */
function PreviewLoading( { children } ) {
	return (
		<div className="cb-editor-preview is-updating">
			<span className="cb-editor-preview__status">
				<Spinner />
				{ __( 'Updating preview…', 'commerce-blocks' ) }
			</span>
			<div className="cb-editor-preview__body">{ children }</div>
		</div>
	);
}

/**
 * Shown before the first response arrives.
 *
 * ServerSideRender routes both "no response yet" and "response was empty"
 * here, and the renderer always emits wrapper markup, so in practice this is
 * only ever the first paint — it should read as pending, not as "empty query".
 * The previous code passed an `EmptyResponse` prop, which the component does
 * not read, so this slot fell through to core's "Block rendered as empty."
 */
function PreviewPending() {
	return (
		<Placeholder label={ __( 'Product Grid', 'commerce-blocks' ) }>
			<Spinner />
		</Placeholder>
	);
}

function PreviewError( { response } ) {
	return (
		<Placeholder
			label={ __( 'Product Grid', 'commerce-blocks' ) }
			instructions={ response?.errorMsg || __( 'The preview could not be rendered.', 'commerce-blocks' ) }
		/>
	);
}

export default function Edit( { attributes, setAttributes } ) {
	const {
		queryType,
		number,
		categories,
		tags,
		include,
		exclude,
		orderBy,
		order,
		excludeOutOfStock,
		excludeNoImage,
		layout,
		enableViewSwitcher,
		enableFilters,
		columns,
		gap,
		preset,
		display,
		badges,
		hover,
		pagination,
		style,
		typography,
		enableUrlState,
	} = attributes;

	// Blocks inserted before the attribute existed deserialize without it.
	const typographySettings: Record< string, TypographySettings > = typography || {};

	const themePalette = useThemePalette();

	// Resolved once for all four popovers rather than per popover: the shape
	// arrives origin-keyed and flattening it on every open would be wasted work.
	const siteFontFamilies = useSiteFontFamilies();
	const fontFamilyOptions = useMemo(
		() => buildFontFamilyOptions( siteFontFamilies ),
		[ siteFontFamilies ]
	);

	/**
	 * Feed the SSR preview on two tiers.
	 *
	 * A query change is expensive and usually mid-thought (typing a number,
	 * picking terms), so it waits. A colour, toggle or slider only re-skins
	 * markup, so it goes through immediately and lets ServerSideRender's own
	 * internal debounce do the coalescing.
	 */
	const previousAttributesRef = useRef( attributes );
	const [ previewAttributes, setPreviewAttributes ] = useState( attributes );

	useEffect( () => {
		const previous = previousAttributesRef.current;
		previousAttributesRef.current = attributes;

		const touchesQuery = Object.keys( attributes ).some(
			( key ) => QUERY_ATTRIBUTES.has( key ) && attributes[ key ] !== previous[ key ]
		);

		if ( ! touchesQuery ) {
			setPreviewAttributes( attributes );
			return undefined;
		}

		const timer = setTimeout( () => setPreviewAttributes( attributes ), QUERY_DEBOUNCE_MS );
		return () => clearTimeout( timer );
	}, [ attributes ] );

	const { hasProducts } = useSelect( ( select ) => {
		const products = select( 'core' ).getEntityRecords( 'postType', 'product', {
			per_page: 1,
			_fields: [ 'id' ],
		} );
		return { hasProducts: Array.isArray( products ) && products.length > 0 };
	}, [] );

	const setDisplay = ( key, value ) => setAttributes( { display: { ...display, [ key ]: value } } );
	const setBadges = ( key, value ) => setAttributes( { badges: { ...badges, [ key ]: value } } );
	const setHover = ( key, value ) => setAttributes( { hover: { ...hover, [ key ]: value } } );
	const setPagination = ( key, value ) => setAttributes( { pagination: { ...pagination, [ key ]: value } } );
	const setColumns = ( key, value ) => setAttributes( { columns: { ...columns, [ key ]: value } } );
	const setStyle = ( key, value ) => setAttributes( { style: { ...style, [ key ]: value } } );

	/**
	 * Write one typography value, then prune.
	 *
	 * Same shape as the other nested setters above, with one extra level for the
	 * per-device properties. Writing '' is how a field is cleared: pruneEmpty
	 * removes the key (and its parents, if they are now empty) so the block
	 * markup never carries a value the author cannot see in the panel.
	 */
	const setTypography = ( element: string, property: string, value: string, device?: string ) => {
		const current: Record< string, any > = typographySettings[ element ] || {};
		const nextElement: Record< string, any > = { ...current };

		if ( device ) {
			nextElement[ property ] = { ...( current[ property ] || {} ), [ device ]: value };
		} else {
			nextElement[ property ] = value;
		}

		setAttributes( {
			typography: pruneEmpty( { ...typographySettings, [ element ]: nextElement } ),
		} );
	};

	/** Drop one element's typography entirely — what the popover's Reset does. */
	const resetTypography = ( element: string ) => {
		const next = { ...typographySettings };
		delete next[ element ];
		setAttributes( { typography: pruneEmpty( next ) } );
	};

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Query', 'commerce-blocks' ) } initialOpen={ true }>
					<SelectControl
						label={ __( 'Query type', 'commerce-blocks' ) }
						value={ queryType }
						options={ QUERY_TYPES }
						help={
							queryType === 'wishlist'
								? __( 'Each visitor sees their own wishlist, so this preview shows yours.', 'commerce-blocks' )
								: undefined
						}
						onChange={ ( value ) => setAttributes( { queryType: value } ) }
					/>
					<RangeControl
						label={ __( 'Products per page', 'commerce-blocks' ) }
						value={ number }
						onChange={ ( value ) => setAttributes( { number: value } ) }
						min={ 1 }
						max={ 48 }
					/>
					<TermTokenField
						label={ __( 'Categories', 'commerce-blocks' ) }
						help={ __( 'Limit results to these product categories.', 'commerce-blocks' ) }
						taxonomy="product_cat"
						values={ categories }
						onChange={ ( value ) => setAttributes( { categories: value } ) }
					/>
					<TermTokenField
						label={ __( 'Tags', 'commerce-blocks' ) }
						help={ __( 'Limit results to these product tags.', 'commerce-blocks' ) }
						taxonomy="product_tag"
						values={ tags }
						onChange={ ( value ) => setAttributes( { tags: value } ) }
					/>
					<IdTokenField
						label={ __( 'Include product IDs', 'commerce-blocks' ) }
						help={ __( 'Manual selection uses this as an ordered set.', 'commerce-blocks' ) }
						values={ include }
						onChange={ ( value ) => setAttributes( { include: value } ) }
					/>
					<IdTokenField
						label={ __( 'Exclude product IDs', 'commerce-blocks' ) }
						values={ exclude }
						onChange={ ( value ) => setAttributes( { exclude: value } ) }
					/>
					<SelectControl
						label={ __( 'Order by', 'commerce-blocks' ) }
						value={ orderBy }
						options={ ORDER_BY_OPTIONS }
						onChange={ ( value ) => setAttributes( { orderBy: value } ) }
					/>
					<SelectControl
						label={ __( 'Order', 'commerce-blocks' ) }
						value={ order }
						options={ ORDER_OPTIONS }
						onChange={ ( value ) => setAttributes( { order: value } ) }
					/>
					<ToggleControl
						label={ __( 'Exclude out-of-stock', 'commerce-blocks' ) }
						checked={ excludeOutOfStock }
						onChange={ ( value ) => setAttributes( { excludeOutOfStock: value } ) }
					/>
					<ToggleControl
						label={ __( 'Exclude products without an image', 'commerce-blocks' ) }
						checked={ excludeNoImage }
						onChange={ ( value ) => setAttributes( { excludeNoImage: value } ) }
					/>
				</PanelBody>

				<PanelBody title={ __( 'Layout', 'commerce-blocks' ) } initialOpen={ false }>
					<SelectControl
						label={ __( 'Layout', 'commerce-blocks' ) }
						value={ layout }
						options={ LAYOUT_OPTIONS }
						onChange={ ( value ) => setAttributes( { layout: value } ) }
					/>
					<ToggleControl
						label={ __( 'Show grid/list switcher', 'commerce-blocks' ) }
						checked={ enableViewSwitcher }
						onChange={ ( value ) => setAttributes( { enableViewSwitcher: value } ) }
					/>
					<ToggleControl
						label={ __( 'Show filter bar', 'commerce-blocks' ) }
						help={ __( 'Category, price, on-sale and search controls above the grid.', 'commerce-blocks' ) }
						checked={ enableFilters }
						onChange={ ( value ) => setAttributes( { enableFilters: value } ) }
					/>
					{ /* Columns only apply to the grid layout — list is always a
					     single column, so showing these for list would offer
					     controls that provably do nothing. */ }
					{ 'grid' === layout && (
						<>
							<RangeControl
								label={ __( 'Columns — desktop', 'commerce-blocks' ) }
								value={ columns.desktop }
								onChange={ ( value ) => setColumns( 'desktop', value ) }
								min={ 1 }
								max={ 6 }
							/>
							<RangeControl
								label={ __( 'Columns — tablet', 'commerce-blocks' ) }
								value={ columns.tablet }
								onChange={ ( value ) => setColumns( 'tablet', value ) }
								min={ 1 }
								max={ 4 }
							/>
							<RangeControl
								label={ __( 'Columns — mobile', 'commerce-blocks' ) }
								value={ columns.mobile }
								onChange={ ( value ) => setColumns( 'mobile', value ) }
								min={ 1 }
								max={ 2 }
							/>
						</>
					) }
					<RangeControl
						label={ __( 'Gap (px)', 'commerce-blocks' ) }
						value={ gap }
						onChange={ ( value ) => setAttributes( { gap: value } ) }
						min={ 0 }
						max={ 60 }
					/>
					<SelectControl
						label={ __( 'Preset', 'commerce-blocks' ) }
						value={ preset }
						options={ PRESET_OPTIONS }
						help={ PRESET_HELP[ preset ] }
						onChange={ ( value ) => setAttributes( { preset: value } ) }
					/>
				</PanelBody>

				<PanelBody title={ __( 'Display', 'commerce-blocks' ) } initialOpen={ false }>
					<ToggleControl label={ __( 'Image', 'commerce-blocks' ) } checked={ display.image } onChange={ ( v ) => setDisplay( 'image', v ) } />
					{ display.image && (
						<>
							<SelectControl
								label={ __( 'Image size', 'commerce-blocks' ) }
								value={ display.imageResolution }
								options={ IMAGE_SIZE_OPTIONS }
								onChange={ ( v ) => setDisplay( 'imageResolution', v ) }
							/>
							<ToggleControl
								label={ __( 'Show secondary image on hover', 'commerce-blocks' ) }
								help={ __(
									'Uses the first image from each product’s WooCommerce product gallery. Products without a gallery image simply keep their featured image.',
									'commerce-blocks'
								) }
								checked={ display.secondaryImageHover }
								onChange={ ( v ) => setDisplay( 'secondaryImageHover', v ) }
							/>
						</>
					) }
					<ToggleControl label={ __( 'Title', 'commerce-blocks' ) } checked={ display.title } onChange={ ( v ) => setDisplay( 'title', v ) } />
					<ToggleControl label={ __( 'Price', 'commerce-blocks' ) } checked={ display.price } onChange={ ( v ) => setDisplay( 'price', v ) } />
					<ToggleControl label={ __( 'Rating', 'commerce-blocks' ) } checked={ display.rating } onChange={ ( v ) => setDisplay( 'rating', v ) } />
					<ToggleControl label={ __( 'Categories', 'commerce-blocks' ) } checked={ display.categories } onChange={ ( v ) => setDisplay( 'categories', v ) } />
					<ToggleControl label={ __( 'Description', 'commerce-blocks' ) } checked={ display.description } onChange={ ( v ) => setDisplay( 'description', v ) } />
					{ display.description && (
						<RangeControl
							label={ __( 'Description length (words)', 'commerce-blocks' ) }
							value={ display.descriptionLength }
							onChange={ ( v ) => setDisplay( 'descriptionLength', v ) }
							min={ 5 }
							max={ 60 }
						/>
					) }
					<ToggleControl label={ __( 'Add to cart button', 'commerce-blocks' ) } checked={ display.addToCart } onChange={ ( v ) => setDisplay( 'addToCart', v ) } />
					<ToggleControl
						label={ __( 'Quick view button', 'commerce-blocks' ) }
						checked={ display.quickView }
						onChange={ ( v ) => setDisplay( 'quickView', v ) }
					/>
					<ToggleControl
						label={ __( 'Wishlist button', 'commerce-blocks' ) }
						checked={ display.wishlist }
						onChange={ ( v ) => setDisplay( 'wishlist', v ) }
					/>
					<ToggleControl
						label={ __( 'Compare button', 'commerce-blocks' ) }
						help={ __( 'Adds a compare bar and a side-by-side comparison table. Up to four products.', 'commerce-blocks' ) }
						checked={ display.compare }
						onChange={ ( v ) => setDisplay( 'compare', v ) }
					/>
				</PanelBody>

				<PanelBody title={ __( 'Badges', 'commerce-blocks' ) } initialOpen={ false }>
					<ToggleControl label={ __( 'Show badges', 'commerce-blocks' ) } checked={ badges.showBadge } onChange={ ( v ) => setBadges( 'showBadge', v ) } />
					{ badges.showBadge && (
						<>
							<ToggleControl label={ __( 'Sale badge', 'commerce-blocks' ) } checked={ badges.saleBadge } onChange={ ( v ) => setBadges( 'saleBadge', v ) } />
							{ badges.saleBadge && (
								<TextControl
									label={ __( 'Sale badge text', 'commerce-blocks' ) }
									value={ badges.saleBadgeText }
									onChange={ ( v ) => setBadges( 'saleBadgeText', v ) }
								/>
							) }
							<ToggleControl label={ __( 'New badge', 'commerce-blocks' ) } checked={ badges.newBadge } onChange={ ( v ) => setBadges( 'newBadge', v ) } />
							{ badges.newBadge && (
								<>
									<TextControl
										label={ __( 'New badge text', 'commerce-blocks' ) }
										value={ badges.newBadgeText }
										onChange={ ( v ) => setBadges( 'newBadgeText', v ) }
									/>
									<RangeControl
										label={ __( '“New” window (days)', 'commerce-blocks' ) }
										value={ badges.newBadgeDays }
										onChange={ ( v ) => setBadges( 'newBadgeDays', v ) }
										min={ 1 }
										max={ 365 }
									/>
								</>
							) }
							<SelectControl
								label={ __( 'Badge position', 'commerce-blocks' ) }
								value={ badges.badgePosition }
								options={ BADGE_POSITION_OPTIONS }
								onChange={ ( v ) => setBadges( 'badgePosition', v ) }
							/>
							<SelectControl
								label={ __( 'Badge style', 'commerce-blocks' ) }
								value={ badges.badgeStyle }
								options={ BADGE_STYLE_OPTIONS }
								onChange={ ( v ) => setBadges( 'badgeStyle', v ) }
							/>
						</>
					) }
				</PanelBody>

				{ /*
				  * Style used to be ~20 controls in one flat scroll under bare <p>
				  * headings. The two effects most authors touch stay at the top;
				  * everything else is a collapsed sub-section, so the panel opens
				  * about one screen tall instead of six.
				  */ }
				<PanelBody title={ __( 'Style', 'commerce-blocks' ) } initialOpen={ false } className="cb-editor-style-panel">
					<SelectControl
						label={ __( 'Card hover effect', 'commerce-blocks' ) }
						value={ hover.card }
						options={ HOVER_CARD_OPTIONS }
						onChange={ ( v ) => setHover( 'card', v ) }
					/>
					<SelectControl
						label={ __( 'Image hover effect', 'commerce-blocks' ) }
						value={ hover.image }
						options={ HOVER_IMAGE_OPTIONS }
						onChange={ ( v ) => setHover( 'image', v ) }
					/>

					<PanelBody title={ __( 'Card', 'commerce-blocks' ) } initialOpen={ false } className="cb-editor-subpanel">
						<StyleColorControl
							label={ __( 'Background', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.cardBackground }
							onChange={ ( v ) => setStyle( 'cardBackground', v ) }
						/>
						<StyleColorControl
							label={ __( 'Border color', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.cardBorderColor }
							onChange={ ( v ) => setStyle( 'cardBorderColor', v ) }
						/>
						<StyleDimensionControl
							label={ __( 'Border radius', 'commerce-blocks' ) }
							placeholder="8"
							value={ style.cardBorderRadius }
							onChange={ ( v ) => setStyle( 'cardBorderRadius', v ) }
						/>
						<StyleDimensionControl
							label={ __( 'Padding', 'commerce-blocks' ) }
							placeholder="16"
							value={ style.cardPadding }
							onChange={ ( v ) => setStyle( 'cardPadding', v ) }
						/>
						<SelectControl
							label={ __( 'Shadow', 'commerce-blocks' ) }
							value={ style.cardShadow || '' }
							options={ SHADOW_OPTIONS }
							onChange={ ( v ) => setStyle( 'cardShadow', v ) }
						/>
					</PanelBody>

					<PanelBody title={ __( 'Image', 'commerce-blocks' ) } initialOpen={ false } className="cb-editor-subpanel">
						<StyleDimensionControl
							label={ __( 'Border radius', 'commerce-blocks' ) }
							placeholder="6"
							value={ style.imageRadius }
							onChange={ ( v ) => setStyle( 'imageRadius', v ) }
						/>
						<SelectControl
							label={ __( 'Aspect ratio', 'commerce-blocks' ) }
							value={ style.imageAspectRatio || '1 / 1' }
							options={ ASPECT_RATIO_OPTIONS }
							onChange={ ( v ) => setStyle( 'imageAspectRatio', v ) }
						/>
					</PanelBody>

					<PanelBody title={ __( 'Title', 'commerce-blocks' ) } initialOpen={ false } className="cb-editor-subpanel">
						<StyleColorControl
							label={ __( 'Color', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.titleColor }
							onChange={ ( v ) => setStyle( 'titleColor', v ) }
						/>
						<StyleColorControl
							label={ __( 'Hover color', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.titleHoverColor }
							onChange={ ( v ) => setStyle( 'titleHoverColor', v ) }
						/>
						<StyleDimensionControl
							label={ __( 'Font size', 'commerce-blocks' ) }
							placeholder="1"
							value={ style.titleFontSize }
							onChange={ ( v ) => setStyle( 'titleFontSize', v ) }
						/>
					</PanelBody>

					<PanelBody title={ __( 'Price & rating', 'commerce-blocks' ) } initialOpen={ false } className="cb-editor-subpanel">
						<StyleColorControl
							label={ __( 'Regular price', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.priceColor }
							onChange={ ( v ) => setStyle( 'priceColor', v ) }
						/>
						<StyleColorControl
							label={ __( 'Sale price', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.priceSaleColor }
							onChange={ ( v ) => setStyle( 'priceSaleColor', v ) }
						/>
						<StyleColorControl
							label={ __( 'Star color', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.starColor }
							onChange={ ( v ) => setStyle( 'starColor', v ) }
						/>
					</PanelBody>

					<PanelBody title={ __( 'Add-to-cart button', 'commerce-blocks' ) } initialOpen={ false } className="cb-editor-subpanel">
						<StyleColorControl
							label={ __( 'Background', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.buttonBackground }
							onChange={ ( v ) => setStyle( 'buttonBackground', v ) }
						/>
						<StyleColorControl
							label={ __( 'Text color', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.buttonColor }
							onChange={ ( v ) => setStyle( 'buttonColor', v ) }
						/>
						<StyleColorControl
							label={ __( 'Hover background', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.buttonHoverBackground }
							onChange={ ( v ) => setStyle( 'buttonHoverBackground', v ) }
						/>
						<StyleColorControl
							label={ __( 'Hover text color', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.buttonHoverColor }
							onChange={ ( v ) => setStyle( 'buttonHoverColor', v ) }
						/>
						<StyleDimensionControl
							label={ __( 'Border radius', 'commerce-blocks' ) }
							placeholder="4"
							value={ style.buttonRadius }
							onChange={ ( v ) => setStyle( 'buttonRadius', v ) }
						/>
					</PanelBody>

					<PanelBody title={ __( 'Badge', 'commerce-blocks' ) } initialOpen={ false } className="cb-editor-subpanel">
						<StyleColorControl
							label={ __( 'Background', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.badgeBackground }
							onChange={ ( v ) => setStyle( 'badgeBackground', v ) }
						/>
						<StyleColorControl
							label={ __( 'Text color', 'commerce-blocks' ) }
							colors={ themePalette }
							value={ style.badgeColor }
							onChange={ ( v ) => setStyle( 'badgeColor', v ) }
						/>
					</PanelBody>
				</PanelBody>

				{ /*
				  * Typography is its own panel rather than four more sub-sections
				  * inside Style: it is the one group an author opens with a
				  * specific element in mind ("the title is too big"), and burying
				  * it under Style would put it two disclosure levels deep.
				  * Opened, it is now four rows tall — the controls live in a
				  * popover per row, not stacked in the sidebar.
				  */ }
				<PanelBody
					title={ __( 'Typography', 'commerce-blocks' ) }
					initialOpen={ false }
					className="cb-editor-typography-panel"
				>
					{ TYPOGRAPHY_ELEMENTS.map( ( element ) => (
						<TypographyRow
							key={ element.key }
							label={ element.label }
							settings={ typographySettings[ element.key ] || {} }
							fontFamilies={ fontFamilyOptions }
							onChange={ ( property, value, device ) =>
								setTypography( element.key, property, value, device )
							}
							onReset={ () => resetTypography( element.key ) }
						/>
					) ) }
				</PanelBody>

				<PanelBody title={ __( 'Pagination', 'commerce-blocks' ) } initialOpen={ false }>
					<ToggleControl
						label={ __( 'Enable pagination', 'commerce-blocks' ) }
						checked={ pagination.enable }
						onChange={ ( v ) => setPagination( 'enable', v ) }
					/>
					{ pagination.enable && (
						<SelectControl
							label={ __( 'Pagination type', 'commerce-blocks' ) }
							value={ pagination.type }
							options={ PAGINATION_TYPES }
							onChange={ ( v ) => setPagination( 'type', v ) }
						/>
					) }
					<ToggleControl
						label={ __( 'Sync filters to the URL', 'commerce-blocks' ) }
						help={ __( 'Makes filtered views shareable and back-button friendly.', 'commerce-blocks' ) }
						checked={ enableUrlState }
						onChange={ ( v ) => setAttributes( { enableUrlState: v } ) }
					/>
				</PanelBody>
			</InspectorControls>

			{ hasProducts === false ? (
				<Placeholder
					label={ __( 'Product Grid', 'commerce-blocks' ) }
					instructions={ __( 'No published products found. Add products in WooCommerce, then this block will preview them here.', 'commerce-blocks' ) }
				/>
			) : (
				<ServerSideRender
					block="commerce-blocks/product-grid"
					attributes={ previewAttributes }
					LoadingResponsePlaceholder={ PreviewLoading }
					EmptyResponsePlaceholder={ PreviewPending }
					ErrorResponsePlaceholder={ PreviewError }
				/>
			) }
		</div>
	);
}
