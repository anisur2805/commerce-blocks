/**
 * Product Grid block editor UI.
 *
 * Inspector panels: Query, Layout, Display, Badges, Style, Pagination (PRD §8.8).
 * Preview via ServerSideRender so authors see real products.
 */
import { useEffect, useState } from '@wordpress/element';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import ServerSideRender from '@wordpress/server-side-render';
import {
	BaseControl,
	ColorPalette,
	FormTokenField,
	PanelBody,
	Placeholder,
	RangeControl,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const QUERY_TYPES = [
	{ value: 'recent', label: __( 'Recent', 'commerce-blocks' ) },
	{ value: 'all', label: __( 'All products', 'commerce-blocks' ) },
	{ value: 'featured', label: __( 'Featured', 'commerce-blocks' ) },
	{ value: 'on_sale', label: __( 'On sale', 'commerce-blocks' ) },
	{ value: 'best_selling', label: __( 'Best selling', 'commerce-blocks' ) },
	{ value: 'top_rated', label: __( 'Top rated', 'commerce-blocks' ) },
	{ value: 'recently_viewed', label: __( 'Recently viewed', 'commerce-blocks' ) },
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
	{ value: 'overlay', label: __( 'Overlay', 'commerce-blocks' ) },
	{ value: 'minimal', label: __( 'Minimal', 'commerce-blocks' ) },
];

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

const SHADOW_OPTIONS = [
	{ value: '', label: __( 'Default', 'commerce-blocks' ) },
	{ value: 'none', label: __( 'None', 'commerce-blocks' ) },
	{ value: '0 1px 3px rgba(0, 0, 0, 0.1)', label: __( 'Soft', 'commerce-blocks' ) },
	{ value: '0 4px 12px rgba(0, 0, 0, 0.12)', label: __( 'Medium', 'commerce-blocks' ) },
	{ value: '0 8px 24px rgba(0, 0, 0, 0.16)', label: __( 'Strong', 'commerce-blocks' ) },
];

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
 * Labeled color control bound to a style-attribute key.
 */
function StyleColorControl( { label, value, onChange } ) {
	return (
		<BaseControl label={ label } className="cb-editor-color-control">
			<ColorPalette value={ value || undefined } onChange={ ( v ) => onChange( v || '' ) } />
		</BaseControl>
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
		columns,
		gap,
		preset,
		display,
		badges,
		hover,
		pagination,
		style,
		enableUrlState,
	} = attributes;

	// Debounce attributes feeding the SSR preview.
	const [ previewAttributes, setPreviewAttributes ] = useState( attributes );
	useEffect( () => {
		const timer = setTimeout( () => setPreviewAttributes( attributes ), 400 );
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

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Query', 'commerce-blocks' ) } initialOpen={ true }>
					<SelectControl
						label={ __( 'Query type', 'commerce-blocks' ) }
						value={ queryType }
						options={ QUERY_TYPES }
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
						label={ __( 'Quick view button (placeholder)', 'commerce-blocks' ) }
						help={ __( 'Button renders now; behavior ships in a future release.', 'commerce-blocks' ) }
						checked={ display.quickView }
						onChange={ ( v ) => setDisplay( 'quickView', v ) }
					/>
					<ToggleControl
						label={ __( 'Wishlist button (placeholder)', 'commerce-blocks' ) }
						checked={ display.wishlist }
						onChange={ ( v ) => setDisplay( 'wishlist', v ) }
					/>
					<ToggleControl
						label={ __( 'Compare button (placeholder)', 'commerce-blocks' ) }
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

				<PanelBody title={ __( 'Style', 'commerce-blocks' ) } initialOpen={ false }>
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

					<p className="cb-editor-panel-heading">{ __( 'Card', 'commerce-blocks' ) }</p>
					<StyleColorControl label={ __( 'Background', 'commerce-blocks' ) } value={ style.cardBackground } onChange={ ( v ) => setStyle( 'cardBackground', v ) } />
					<StyleColorControl label={ __( 'Border color', 'commerce-blocks' ) } value={ style.cardBorderColor } onChange={ ( v ) => setStyle( 'cardBorderColor', v ) } />
					<TextControl
						label={ __( 'Border radius', 'commerce-blocks' ) }
						placeholder="8px"
						value={ style.cardBorderRadius || '' }
						onChange={ ( v ) => setStyle( 'cardBorderRadius', v ) }
					/>
					<TextControl
						label={ __( 'Padding', 'commerce-blocks' ) }
						placeholder="16px"
						value={ style.cardPadding || '' }
						onChange={ ( v ) => setStyle( 'cardPadding', v ) }
					/>
					<SelectControl
						label={ __( 'Shadow', 'commerce-blocks' ) }
						value={ style.cardShadow || '' }
						options={ SHADOW_OPTIONS }
						onChange={ ( v ) => setStyle( 'cardShadow', v ) }
					/>

					<p className="cb-editor-panel-heading">{ __( 'Image', 'commerce-blocks' ) }</p>
					<TextControl
						label={ __( 'Image border radius', 'commerce-blocks' ) }
						placeholder="6px"
						value={ style.imageRadius || '' }
						onChange={ ( v ) => setStyle( 'imageRadius', v ) }
					/>
					<SelectControl
						label={ __( 'Aspect ratio', 'commerce-blocks' ) }
						value={ style.imageAspectRatio || '1 / 1' }
						options={ ASPECT_RATIO_OPTIONS }
						onChange={ ( v ) => setStyle( 'imageAspectRatio', v ) }
					/>

					<p className="cb-editor-panel-heading">{ __( 'Title', 'commerce-blocks' ) }</p>
					<StyleColorControl label={ __( 'Color', 'commerce-blocks' ) } value={ style.titleColor } onChange={ ( v ) => setStyle( 'titleColor', v ) } />
					<StyleColorControl label={ __( 'Hover color', 'commerce-blocks' ) } value={ style.titleHoverColor } onChange={ ( v ) => setStyle( 'titleHoverColor', v ) } />
					<TextControl
						label={ __( 'Font size', 'commerce-blocks' ) }
						placeholder="1rem"
						value={ style.titleFontSize || '' }
						onChange={ ( v ) => setStyle( 'titleFontSize', v ) }
					/>

					<p className="cb-editor-panel-heading">{ __( 'Price', 'commerce-blocks' ) }</p>
					<StyleColorControl label={ __( 'Regular color', 'commerce-blocks' ) } value={ style.priceColor } onChange={ ( v ) => setStyle( 'priceColor', v ) } />
					<StyleColorControl label={ __( 'Sale color', 'commerce-blocks' ) } value={ style.priceSaleColor } onChange={ ( v ) => setStyle( 'priceSaleColor', v ) } />

					<p className="cb-editor-panel-heading">{ __( 'Rating', 'commerce-blocks' ) }</p>
					<StyleColorControl label={ __( 'Star color', 'commerce-blocks' ) } value={ style.starColor } onChange={ ( v ) => setStyle( 'starColor', v ) } />

					<p className="cb-editor-panel-heading">{ __( 'Add-to-cart button', 'commerce-blocks' ) }</p>
					<StyleColorControl label={ __( 'Background', 'commerce-blocks' ) } value={ style.buttonBackground } onChange={ ( v ) => setStyle( 'buttonBackground', v ) } />
					<StyleColorControl label={ __( 'Text color', 'commerce-blocks' ) } value={ style.buttonColor } onChange={ ( v ) => setStyle( 'buttonColor', v ) } />
					<StyleColorControl label={ __( 'Hover background', 'commerce-blocks' ) } value={ style.buttonHoverBackground } onChange={ ( v ) => setStyle( 'buttonHoverBackground', v ) } />
					<StyleColorControl label={ __( 'Hover text color', 'commerce-blocks' ) } value={ style.buttonHoverColor } onChange={ ( v ) => setStyle( 'buttonHoverColor', v ) } />
					<TextControl
						label={ __( 'Border radius', 'commerce-blocks' ) }
						placeholder="4px"
						value={ style.buttonRadius || '' }
						onChange={ ( v ) => setStyle( 'buttonRadius', v ) }
					/>

					<p className="cb-editor-panel-heading">{ __( 'Badge', 'commerce-blocks' ) }</p>
					<StyleColorControl label={ __( 'Background', 'commerce-blocks' ) } value={ style.badgeBackground } onChange={ ( v ) => setStyle( 'badgeBackground', v ) } />
					<StyleColorControl label={ __( 'Text color', 'commerce-blocks' ) } value={ style.badgeColor } onChange={ ( v ) => setStyle( 'badgeColor', v ) } />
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
					EmptyResponse={ <Spinner /> }
				/>
			) }
		</div>
	);
}
