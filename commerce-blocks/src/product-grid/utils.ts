/**
 * Pure, framework-free utilities for the Product Grid frontend.
 * Extracted so they can be unit-tested with Jest (PRD §14).
 */

/** Minimal sprintf supporting %d and %s. */
export function sprintf( format: string, ...args: ( string | number )[] ): string {
	let i = 0;
	return format.replace( /%d|%s/g, () => String( args[ i++ ] ?? '' ) );
}

/** Leading-edge debounce that returns a cancelable wrapper. */
export function debounce< A extends unknown[] >(
	fn: ( ...args: A ) => void,
	wait: number
): ( ( ...args: A ) => void ) & { cancel: () => void } {
	let timer: ReturnType< typeof setTimeout > | undefined;
	const wrapped = ( ...args: A ) => {
		if ( timer ) {
			clearTimeout( timer );
		}
		timer = setTimeout( () => fn( ...args ), wait );
	};
	wrapped.cancel = () => {
		if ( timer ) {
			clearTimeout( timer );
			timer = undefined;
		}
	};
	return wrapped;
}

export interface GridQuery {
	queryType?: string;
	orderBy?: string;
	order?: string;
	categories?: number[];
	tags?: number[];
	include?: number[];
	exclude?: number[];
	excludeOutOfStock?: boolean;
}

export interface GridRender {
	display?: Record< string, unknown >;
	badges?: Record< string, unknown >;
	hover?: Record< string, unknown >;
}

export interface FilterValues {
	categories?: string;
	tags?: string;
	onSale?: string;
	minPrice?: string;
	maxPrice?: string;
	search?: string;
}

/**
 * Build REST query params from block context + live filter values.
 * Live filters override block-level query settings.
 */
export function buildParams(
	query: GridQuery,
	render: GridRender,
	filters: FilterValues,
	page: number,
	perPage: number,
	layout: string
): Record< string, string > {
	const params: Record< string, string > = {
		page: String( page ),
		perPage: String( perPage ),
		queryType: String( query.queryType ?? 'recent' ),
		orderby: String( query.orderBy ?? 'date' ),
		order: String( query.order ?? 'DESC' ),
		layout,
		display: JSON.stringify( render.display ?? {} ),
		badges: JSON.stringify( render.badges ?? {} ),
		hover: JSON.stringify( render.hover ?? {} ),
	};

	const cats = query.categories || [];
	const tags = query.tags || [];
	const include = query.include || [];
	const exclude = query.exclude || [];
	if ( cats.length ) params.categories = cats.join( ',' );
	if ( tags.length ) params.tags = tags.join( ',' );
	if ( include.length ) params.include = include.join( ',' );
	if ( exclude.length ) params.exclude = exclude.join( ',' );
	if ( query.excludeOutOfStock ) params.inStock = '1';

	if ( filters.categories ) params.categories = filters.categories;
	if ( filters.tags ) params.tags = filters.tags;
	if ( filters.onSale ) params.onSale = '1';
	if ( filters.minPrice ) params.minPrice = filters.minPrice;
	if ( filters.maxPrice ) params.maxPrice = filters.maxPrice;
	if ( filters.search ) params.search = filters.search;

	return params;
}

/**
 * Compute the numbered-pagination item list: 1 … window … last.
 * Returns page numbers and 'dots' gap markers.
 */
export function pageItems( current: number, max: number ): ( number | 'dots' )[] {
	const items: ( number | 'dots' )[] = [];
	for ( let i = 1; i <= max; i++ ) {
		if ( i === 1 || i === max || Math.abs( i - current ) <= 1 ) {
			items.push( i );
		} else if ( items[ items.length - 1 ] !== 'dots' ) {
			items.push( 'dots' );
		}
	}
	return items;
}
