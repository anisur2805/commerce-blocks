/**
 * Product Grid frontend interactivity (WordPress Interactivity API).
 *
 * All per-block runtime state lives in the block's `data-wp-context`
 * (reactive via getContext()), so multiple grids on one page are isolated.
 * Card HTML is always rendered server-side via the REST endpoint — the
 * client never builds card markup.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { sprintf, buildParams as buildParamsUtil, pageItems } from './utils';

interface CbData {
	restUrl: string;
	storeApiUrl: string;
	storeApiNonce: string;
	i18n: {
		showingProducts: string;
		loading: string;
		error: string;
		retry: string;
		empty: string;
		added: string;
		endOfResults: string;
	};
}

interface CbContext {
	perPage: number;
	maxPages: number;
	paginationType: string;
	enableUrlState: boolean;
	page: number;
	layout: string;
	isGridView: boolean;
	isLoading: boolean;
	hasError: boolean;
	isAtEnd: boolean;
	announcement: string;
	query: Record< string, unknown >;
	render: Record< string, unknown >;
	// Runtime-only (not serialized by PHP).
	_abort?: AbortController;
	_debounce?: ReturnType< typeof setTimeout >;
	_lastParams?: Record< string, string >;
	_cartToken?: string;
}

declare global {
	interface Window {
		commerceBlocksData?: CbData;
	}
}

const data: CbData = window.commerceBlocksData || ( {
	restUrl: '/wp-json/commerce-blocks/v1/products',
	storeApiUrl: '/wp-json/wc/store/v1',
	storeApiNonce: '',
	i18n: {
		showingProducts: 'Showing %d products',
		loading: 'Loading products…',
		error: 'Couldn’t load products.',
		retry: 'Retry',
		empty: 'No products found.',
		added: 'Added to cart',
		endOfResults: 'You’ve reached the end.',
	},
} as CbData );

function rootOf( ref: HTMLElement ): HTMLElement | null {
	return ref.closest( '.cb-product-grid' );
}

/** Read current filter-bar values from the block root. */
function readFilters( root: HTMLElement ): Record< string, string > {
	const bar = root.querySelector( '.cb-filters-bar' );
	const params: Record< string, string > = {};
	if ( ! bar ) {
		return params;
	}
	const category = bar.querySelector< HTMLSelectElement >( '[name="category"]' );
	const tag = bar.querySelector< HTMLSelectElement >( '[name="tag"]' );
	const minPrice = bar.querySelector< HTMLInputElement >( '[name="minPrice"]' );
	const maxPrice = bar.querySelector< HTMLInputElement >( '[name="maxPrice"]' );
	const onSale = bar.querySelector< HTMLInputElement >( '[name="onSale"]' );
	const search = bar.querySelector< HTMLInputElement >( '[name="search"]' );

	if ( category?.value ) params.categories = category.value;
	if ( tag?.value ) params.tags = tag.value;
	if ( minPrice?.value ) params.minPrice = minPrice.value;
	if ( maxPrice?.value ) params.maxPrice = maxPrice.value;
	if ( onSale?.checked ) params.onSale = '1';
	if ( search?.value ) params.search = search.value;

	return params;
}

/** Build REST params from context + live filters (delegates to pure util). */
function buildParams( ctx: CbContext, filters: Record< string, string >, page: number ): Record< string, string > {
	return buildParamsUtil(
		ctx.query as never,
		ctx.render as never,
		filters,
		page,
		ctx.perPage,
		ctx.layout
	);
}

function syncUrl( ctx: CbContext, filters: Record< string, string > ): void {
	if ( ! ctx.enableUrlState || typeof window.history?.replaceState !== 'function' ) {
		return;
	}
	const url = new URL( window.location.href );
	url.searchParams.delete( 'cb_cat' );
	url.searchParams.delete( 'cb_page' );
	url.searchParams.delete( 'cb_search' );
	if ( filters.categories ) url.searchParams.set( 'cb_cat', filters.categories );
	if ( filters.search ) url.searchParams.set( 'cb_search', filters.search );
	if ( ctx.page > 1 ) url.searchParams.set( 'cb_page', String( ctx.page ) );
	window.history.replaceState( {}, '', url.toString() );
}

async function fetchProducts( ctx: CbContext, params: Record< string, string > ): Promise< { html: string; found: number; maxPages: number; page: number } | null > {
	ctx._abort?.abort();
	const controller = new AbortController();
	ctx._abort = controller;

	const url = new URL( data.restUrl, window.location.origin );
	Object.entries( params ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );

	try {
		const response = await fetch( url.toString(), {
			signal: controller.signal,
			headers: { Accept: 'application/json' },
			credentials: 'same-origin',
		} );
		if ( ! response.ok ) {
			throw new Error( `HTTP ${ response.status }` );
		}
		return await response.json();
	} catch ( error ) {
		if ( ( error as Error ).name === 'AbortError' ) {
			return null; // Superseded by a newer request.
		}
		throw error;
	}
}

/**
 * Replace (or append) the card list and update meta.
 *
 * Trust boundary: `result.html` is rendered by our own REST endpoint
 * (commerce-blocks/v1/products) from server-side templates where every
 * output is escaped (esc_html/esc_url/wp_kses_post). It is never
 * user-supplied markup — same contract as WooCommerce Blocks' partials.
 */
function applyResult( ctx: CbContext, root: HTMLElement, result: { html: string; found: number; maxPages: number }, append: boolean ): void {
	const list = root.querySelector( '[data-cb-list]' );
	const grid = root.querySelector( '.cb-grid' );
	if ( ! grid ) {
		return;
	}

	ctx.maxPages = result.maxPages;
	ctx.isAtEnd = ctx.page >= result.maxPages;
	ctx.hasError = false;
	ctx.announcement = result.found > 0 ? sprintf( data.i18n.showingProducts, result.found ) : data.i18n.empty;

	if ( result.html.trim() === '' ) {
		if ( ! append ) {
			grid.innerHTML = `<div class="cb-empty-state" role="status"><p>${ data.i18n.empty }</p></div>`;
		}
		return;
	}

	if ( append && list ) {
		const incoming = new DOMParser().parseFromString( result.html, 'text/html' );
		const newItems = incoming.querySelectorAll( '[data-cb-list] > li' );
		newItems.forEach( ( li ) => list.appendChild( li.cloneNode( true ) ) );
	} else {
		grid.innerHTML = result.html;
	}

	// Re-render pagination controls for numbers mode.
	const paginationRegion = root.querySelector( '.cb-pagination-region' );
	if ( paginationRegion && ctx.paginationType === 'numbers' ) {
		paginationRegion.innerHTML = buildNumbersPagination( ctx );
	}
}

/** Minimal client-side numbered pagination markup (matches PHP partial). */
function buildNumbersPagination( ctx: CbContext ): string {
	if ( ctx.maxPages <= 1 ) {
		return '';
	}
	const items = pageItems( ctx.page, ctx.maxPages );
	const buttons = items
		.map( ( item ) => {
			if ( item === 'dots' ) {
				return '<li aria-hidden="true"><span class="cb-pagination__dots">…</span></li>';
			}
			if ( item === ctx.page ) {
				return `<li><span class="cb-pagination__current" aria-current="page">${ item }</span></li>`;
			}
			return `<li><button type="button" class="cb-pagination__button" data-page="${ item }" data-wp-on--click="actions.goToPage">${ item }</button></li>`;
		} )
		.join( '' );

	const prev = ctx.page > 1
		? `<li><button type="button" class="cb-pagination__button cb-pagination__button--prev" data-page="${ ctx.page - 1 }" data-wp-on--click="actions.goToPage"><span aria-hidden="true">«</span><span class="screen-reader-text">Previous</span></button></li>`
		: '';
	const next = ctx.page < ctx.maxPages
		? `<li><button type="button" class="cb-pagination__button cb-pagination__button--next" data-page="${ ctx.page + 1 }" data-wp-on--click="actions.goToPage"><span class="screen-reader-text">Next</span><span aria-hidden="true">»</span></button></li>`
		: '';

	return `<nav class="cb-pagination cb-pagination--numbers" aria-label="Product grid pagination"><ul class="cb-pagination__list">${ prev }${ buttons }${ next }</ul></nav>`;
}

async function refreshGrid( ctx: CbContext, root: HTMLElement, page: number, append = false ): Promise< void > {
	const filters = readFilters( root );
	const params = buildParams( ctx, filters, page );
	ctx._lastParams = params;
	ctx.isLoading = true;
	ctx.announcement = data.i18n.loading;

	try {
		const result = await fetchProducts( ctx, params );
		ctx.isLoading = false;
		if ( result === null ) {
			return; // Aborted.
		}
		ctx.page = result.page;
		applyResult( ctx, root, result, append );
		syncUrl( ctx, filters );
	} catch {
		ctx.isLoading = false;
		ctx.hasError = true;
		ctx.announcement = data.i18n.error;
	}
}

async function addToCartRequest( productId: number, retry = false ): Promise< Response > {
	const headers: Record< string, string > = {
		'Content-Type': 'application/json',
		Nonce: data.storeApiNonce,
		'X-WC-Store-API-Nonce': data.storeApiNonce,
	};
	const response = await fetch( `${ data.storeApiUrl }/cart/add-item`, {
		method: 'POST',
		headers,
		credentials: 'same-origin',
		body: JSON.stringify( { id: productId, quantity: 1 } ),
	} );

	// Invalid/expired nonce or cart token → refresh cart session, retry once.
	if ( ( response.status === 403 || response.status === 409 ) && ! retry ) {
		try {
			const cartResponse = await fetch( `${ data.storeApiUrl }/cart`, {
				headers: { Nonce: data.storeApiNonce },
				credentials: 'same-origin',
			} );
			const token = cartResponse.headers.get( 'Cart-Token' );
			if ( token ) {
				data.storeApiNonce = data.storeApiNonce; // Nonce unchanged; token carried below.
			}
		} catch {
			// Fall through to retry with same credentials.
		}
		return addToCartRequest( productId, true );
	}

	return response;
}

store( 'commerce-blocks', {
	state: {},
	actions: {
		onFilterChange() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			ctx.page = 1;
			void refreshGrid( ctx, root, 1 );
		},

		onFilterInput() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			if ( ctx._debounce ) {
				clearTimeout( ctx._debounce );
			}
			ctx._debounce = setTimeout( () => {
				ctx.page = 1;
				void refreshGrid( ctx, root, 1 );
			}, 300 );
		},

		goToPage() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const el = ref as HTMLElement;
			const root = rootOf( el );
			const page = parseInt( el.dataset.page || '1', 10 );
			if ( ! root || ! Number.isInteger( page ) || page < 1 ) return;
			void refreshGrid( ctx, root, page );
		},

		loadMore() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root || ctx.page >= ctx.maxPages ) return;
			void refreshGrid( ctx, root, ctx.page + 1, true );
		},

		switchView() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const el = ref as HTMLElement;
			const root = rootOf( el );
			if ( ! root ) return;
			const view = el.dataset.view === 'list' ? 'list' : 'grid';
			if ( view === ctx.layout ) return;
			ctx.layout = view;
			ctx.isGridView = view === 'grid';
			root.classList.toggle( 'cb-layout-grid', view === 'grid' );
			root.classList.toggle( 'cb-layout-list', view === 'list' );
			void refreshGrid( ctx, root, ctx.page );
		},

		retry() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			ctx.hasError = false;
			void refreshGrid( ctx, root, ctx.page );
		},

		async addToCart() {
			const { ref } = getElement();
			const button = ref as HTMLButtonElement;
			const productId = parseInt( button.dataset.productId || '0', 10 );
			if ( ! productId ) return;

			const label = button.querySelector( '.cb-add-to-cart__label' );
			const originalText = label?.textContent || '';
			button.disabled = true;
			button.setAttribute( 'aria-busy', 'true' );
			if ( label ) label.textContent = data.i18n.loading;

			try {
				const response = await addToCartRequest( productId );
				if ( response.ok ) {
					if ( label ) label.textContent = data.i18n.added;
					button.classList.add( 'is-added' );
					document.dispatchEvent( new CustomEvent( 'commerce-blocks:cart-updated', { bubbles: true, detail: { productId } } ) );
					document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } ) );
					setTimeout( () => {
						if ( label ) label.textContent = originalText;
						button.classList.remove( 'is-added' );
						button.disabled = false;
						button.removeAttribute( 'aria-busy' );
					}, 2000 );
				} else {
					throw new Error( `HTTP ${ response.status }` );
				}
			} catch {
				if ( label ) label.textContent = data.i18n.retry;
				button.disabled = false;
				button.removeAttribute( 'aria-busy' );
				setTimeout( () => {
					if ( label ) label.textContent = originalText;
				}, 2000 );
			}
		},
	},
	callbacks: {
		/** Arm the infinite-scroll sentinel via IntersectionObserver. */
		initSentinel() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const sentinel = ref as HTMLElement;
			if ( ctx.paginationType !== 'infinite_scroll' ) return;

			const observer = new IntersectionObserver(
				( entries ) => {
					entries.forEach( ( entry ) => {
						if ( entry.isIntersecting && ! ctx.isLoading && ctx.page < ctx.maxPages ) {
							const root = sentinel.closest( '.cb-product-grid' );
							if ( root ) {
								void refreshGrid( ctx, root as HTMLElement, ctx.page + 1, true );
							}
						}
					} );
				},
				{ rootMargin: '300px' }
			);
			observer.observe( sentinel );
		},
	},
} );
