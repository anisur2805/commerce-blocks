/**
 * Product Grid frontend interactivity (WordPress Interactivity API).
 *
 * Card HTML is always rendered server-side via the REST endpoint — the client
 * never builds card markup.
 *
 * Where the reactive values live
 * ------------------------------
 * The SSR markup binds its directives to `state.*`, not `context.*`
 * (Renderer::render() and templates/*.php):
 *
 *   .cb-grid          data-wp-class--cb-is-loading="state.isLoading"
 *   .cb-error-region  data-wp-bind--hidden="!state.hasError"
 *   .cb-live-region   data-wp-text="state.announcement"
 *   view switcher     data-wp-class--is-active="state.isGridView"
 *   load more         data-wp-bind--hidden="state.isAtEnd"
 *
 * so those five must be written on the store's `state`, which is what
 * Renderer::register_interactivity_state() seeds. Interactivity contexts only
 * make a key reactive if it was declared in `data-wp-context`; isLoading /
 * hasError / announcement are not in build_context(), so writing them onto the
 * context (as this file previously did) updated nothing.
 *
 * `page` and `layout` stay on the context — they are per-grid bookkeeping that
 * no directive reads, so they keep working with several grids on one page.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import { sprintf, buildParams as buildParamsUtil, pageItems } from './utils';

interface CbI18n {
	showingProducts: string;
	loading: string;
	error: string;
	retry: string;
	empty: string;
	added: string;
	endOfResults: string;
	quickViewOpened: string;
	quickViewError: string;
	wishlistAdd: string;
	wishlistRemove: string;
	wishlistAdded: string;
	wishlistRemoved: string;
	wishlistFailed: string;
	compareAdd: string;
	compareRemove: string;
	compareAdded: string;
	compareRemoved: string;
	compareCleared: string;
	compareOpened: string;
	compareFailed: string;
}

interface CbData {
	restUrl?: string;
	restNamespace?: string;
	storeApiUrl?: string;
	storeApiNonce?: string;
	wpNonce?: string;
	/** Partial: the payload is a superset of some keys and a subset of others. */
	i18n?: Partial< CbI18n >;
}

interface CbState {
	isLoading: boolean;
	hasError: boolean;
	announcement: string;
	isGridView: boolean;
	isAtEnd: boolean;
	/** Registered server-side; never re-declared here. */
	i18n?: CbI18n;
}

interface CbContext {
	perPage: number;
	maxPages: number;
	paginationType: string;
	enableUrlState: boolean;
	page: number;
	layout: string;
	query: Record< string, unknown >;
	render: Record< string, unknown >;
}

declare global {
	interface Window {
		commerceBlocksData?: CbData;
	}
}

/**
 * Endpoints only — all user-facing strings come from the Interactivity state.
 * Read per key so a partially populated `commerceBlocksData` still falls back
 * to the plugin's own routes.
 */
const endpoints = {
	rest: window.commerceBlocksData?.restUrl || '/wp-json/commerce-blocks/v1/products',
	storeApi: window.commerceBlocksData?.storeApiUrl || '/wp-json/wc/store/v1',
	storeApiNonce: window.commerceBlocksData?.storeApiNonce || '',
	wishlist: `/wp-json/${ window.commerceBlocksData?.restNamespace || 'commerce-blocks/v1' }/wishlist`,
	compare: `/wp-json/${ window.commerceBlocksData?.restNamespace || 'commerce-blocks/v1' }/compare`,
	/** Cookie-auth nonce for our own routes — distinct from the Store API's. */
	wpNonce: window.commerceBlocksData?.wpNonce || '',
};

/**
 * Headers every request to our own REST namespace must carry.
 *
 * The nonce is not optional on reads. WordPress authenticates a cookie request
 * only when a nonce is present: `rest_cookie_check_errors()` calls
 * `wp_set_current_user( 0 )` when there is none, treating a signed-in shopper as
 * a guest. Without it the Wishlist query type answers from the *guest* cookie
 * and returns nothing, so switching view or changing page on a wishlist grid
 * emptied it — the products were never gone, the request just asked as
 * somebody else.
 */
function restHeaders( extra: Record< string, string > = {} ): Record< string, string > {
	return { Accept: 'application/json', 'X-WP-Nonce': endpoints.wpNonce, ...extra };
}

/** Delay before an in-flight request may show any loading affordance. */
const LOADING_GRACE_MS = 140;

/** Debounce for free-text / numeric filter inputs. */
const FILTER_DEBOUNCE_MS = 300;

/**
 * Per-block runtime handles (abort controllers, timers, observers).
 *
 * Deliberately kept out of `context`: context is a reactive proxy and writing
 * timer ids into it schedules pointless work.
 */
interface RuntimeState {
	abort?: AbortController;
	filterTimer?: ReturnType< typeof setTimeout >;
	loadingTimer?: ReturnType< typeof setTimeout >;
	labelTimer?: ReturnType< typeof setTimeout >;
	observer?: IntersectionObserver;
	busy: boolean;
	/** Element focus returns to when the Quick View dialog closes. */
	quickViewOpener?: HTMLElement | null;
	/** Aborts an in-flight Quick View fetch when the dialog is closed early. */
	quickViewAbort?: AbortController;
	/** Bound keydown handler, so it can be detached on close. */
	quickViewKeydown?: ( event: KeyboardEvent ) => void;
	/**
	 * Aborts every listener attached to injected Quick View markup.
	 *
	 * The panel body is filled with innerHTML, which the Interactivity runtime
	 * never hydrates, so its controls are wired with plain listeners instead.
	 * One controller owns all of them: aborting it detaches the lot.
	 */
	quickViewBindings?: AbortController;
	/**
	 * Label-reset timer for the panel's add-to-cart.
	 *
	 * Deliberately a separate slot from `labelTimer`: a card and the panel can
	 * each be mid-reset, and a single slot would let one cancel the other's
	 * reset and strand its label on "Added to cart".
	 */
	quickViewLabelTimer?: ReturnType< typeof setTimeout >;
}

const runtimes = new WeakMap< HTMLElement, RuntimeState >();

function runtimeFor( root: HTMLElement ): RuntimeState {
	let runtime = runtimes.get( root );
	if ( ! runtime ) {
		runtime = { busy: false };
		runtimes.set( root, runtime );
	}
	return runtime;
}

function rootOf( ref: HTMLElement | null | undefined ): HTMLElement | null {
	return ref?.closest?.( '.cb-product-grid' ) ?? null;
}

function prefersReducedMotion(): boolean {
	return (
		typeof window.matchMedia === 'function' &&
		window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
	);
}

function toPositiveInt( value: unknown, fallback: number ): number {
	const parsed = typeof value === 'number' ? value : parseInt( String( value ?? '' ), 10 );
	return Number.isFinite( parsed ) && parsed > 0 ? Math.floor( parsed ) : fallback;
}

/**
 * Every user-facing string comes from the Interactivity state, which
 * Renderer::register_interactivity_state() seeds. Any new string has to be added
 * there — `window.commerceBlocksData.i18n` is not a fallback and is not read.
 */
function i18n( key: keyof CbI18n ): string {
	return state.i18n?.[ key ] ?? '';
}

/**
 * Seed the context keys the server does not serialize.
 *
 * build_context() emits perPage/maxPages/paginationType/enableUrlState/query/
 * render — but not `page` or `layout`. Without this, `ctx.page + 1` is NaN and
 * load-more / infinite scroll request `page=NaN`. The wrapper carries the real
 * values in data-current-page / data-max-pages.
 */
function ensureContext( ctx: CbContext, root: HTMLElement ): void {
	if ( ! Number.isFinite( ctx.page ) || ctx.page < 1 ) {
		ctx.page = toPositiveInt( root.dataset.currentPage, 1 );
	}
	if ( ! Number.isFinite( ctx.maxPages ) || ctx.maxPages < 1 ) {
		ctx.maxPages = toPositiveInt( root.dataset.maxPages, 1 );
	}
	if ( typeof ctx.layout !== 'string' || ctx.layout === '' ) {
		ctx.layout = root.classList.contains( 'cb-layout-list' ) ? 'list' : 'grid';
	}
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

async function fetchProducts(
	runtime: RuntimeState,
	params: Record< string, string >
): Promise< { html: string; found: number; maxPages: number; page: number } | null > {
	runtime.abort?.abort();
	const controller = new AbortController();
	runtime.abort = controller;

	const url = new URL( endpoints.rest, window.location.origin );
	Object.entries( params ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );

	try {
		const response = await fetch( url.toString(), {
			signal: controller.signal,
			headers: restHeaders(),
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
 * Start a request.
 *
 * Busy is flagged immediately so guards (load more, infinite scroll) work, but
 * the *visible* loading state is held back by a grace period: a fast response
 * then never produces a one-frame flash, and a screen reader is never told
 * "Loading…" about a request that has already finished.
 *
 * For a replacing fetch the grid's current height is pinned inline first, so
 * the innerHTML swap cannot collapse the page under the reader's scroll
 * position. It is released only once the new cards are in the DOM.
 */
function beginLoading( root: HTMLElement, append: boolean ): void {
	const runtime = runtimeFor( root );
	runtime.busy = true;

	if ( ! append ) {
		const grid = root.querySelector< HTMLElement >( '.cb-grid' );
		if ( grid ) {
			const height = Math.round( grid.getBoundingClientRect().height );
			if ( height > 0 ) {
				grid.style.minHeight = `${ height }px`;
			}
		}
	}

	if ( runtime.loadingTimer ) {
		clearTimeout( runtime.loadingTimer );
	}
	runtime.loadingTimer = setTimeout( () => {
		if ( ! runtime.busy ) {
			return;
		}
		state.isLoading = true;
		state.announcement = i18n( 'loading' );
		// Styling hooks for the CSS owner: which kind of update is in flight.
		root.classList.add( append ? 'cb-is-appending' : 'cb-is-replacing' );
	}, LOADING_GRACE_MS );
}

function endLoading( root: HTMLElement ): void {
	const runtime = runtimeFor( root );
	runtime.busy = false;
	if ( runtime.loadingTimer ) {
		clearTimeout( runtime.loadingTimer );
		runtime.loadingTimer = undefined;
	}
	state.isLoading = false;
	root.classList.remove( 'cb-is-appending', 'cb-is-replacing' );

	const grid = root.querySelector< HTMLElement >( '.cb-grid' );
	if ( grid ) {
		grid.style.removeProperty( 'min-height' );
	}
}

/**
 * Replace (or append) the card list and update meta.
 *
 * Trust boundary: `result.html` is rendered by our own REST endpoint
 * (commerce-blocks/v1/products) from server-side templates where every
 * output is escaped (esc_html/esc_url/wp_kses_post). It is never
 * user-supplied markup — same contract as WooCommerce Blocks' partials.
 *
 * @return The first newly appended list item, when appending.
 */
function applyResult(
	ctx: CbContext,
	root: HTMLElement,
	result: { html: string; found: number; maxPages: number },
	append: boolean
): HTMLElement | null {
	const list = root.querySelector( '[data-cb-list]' );
	const grid = root.querySelector( '.cb-grid' );
	if ( ! grid ) {
		return null;
	}

	ctx.maxPages = result.maxPages;
	state.isAtEnd = ctx.page >= result.maxPages;
	state.hasError = false;
	state.announcement =
		result.found > 0 ? sprintf( i18n( 'showingProducts' ), result.found ) : i18n( 'empty' );

	if ( result.html.trim() === '' ) {
		if ( ! append ) {
			grid.innerHTML = `<div class="cb-empty-state" role="status"><p>${ i18n( 'empty' ) }</p></div>`;
		}
		return null;
	}

	let firstAppended: HTMLElement | null = null;

	if ( append && list ) {
		const incoming = new DOMParser().parseFromString( result.html, 'text/html' );
		const newItems = incoming.querySelectorAll( '[data-cb-list] > li' );
		newItems.forEach( ( li ) => {
			const node = li.cloneNode( true ) as HTMLElement;
			list.appendChild( node );
			if ( ! firstAppended ) {
				firstAppended = node;
			}
		} );
	} else {
		grid.innerHTML = result.html;
	}

	// Re-render pagination controls for numbers mode.
	const paginationRegion = root.querySelector( '.cb-pagination-region' );
	if ( paginationRegion && ctx.paginationType === 'numbers' ) {
		paginationRegion.innerHTML = buildNumbersPagination( ctx );
	}

	return firstAppended;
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

function firstFocusable( scope: HTMLElement | null ): HTMLElement | null {
	return scope?.querySelector< HTMLElement >( 'a[href], button:not([disabled])' ) ?? null;
}

/**
 * Move focus after the card list has been rebuilt.
 *
 * A numbered-pagination click destroys the very button that was activated, so
 * keyboard focus would otherwise fall back to <body> and the reader would lose
 * their place. Park focus on the grid region instead and bring the grid into
 * view with a motion-respecting scroll, so the movement tracks the action the
 * user just took rather than teleporting.
 */
function moveFocusToGrid( root: HTMLElement ): void {
	const grid = root.querySelector< HTMLElement >( '.cb-grid' );
	if ( ! grid ) {
		return;
	}
	if ( ! grid.hasAttribute( 'tabindex' ) ) {
		// Programmatic-only focus target.
		grid.setAttribute( 'tabindex', '-1' );
	}
	grid.focus( { preventScroll: true } );

	const top = root.getBoundingClientRect().top + window.scrollY;
	if ( window.scrollY > top ) {
		window.scrollTo( { top, behavior: prefersReducedMotion() ? 'auto' : 'smooth' } );
	}
}

type FocusMode = 'none' | 'grid' | 'appended';

async function refreshGrid(
	ctx: CbContext,
	root: HTMLElement,
	page: number,
	append = false,
	focusMode: FocusMode = 'none'
): Promise< void > {
	ensureContext( ctx, root );

	const runtime = runtimeFor( root );
	const activeBefore = document.activeElement;
	const filters = readFilters( root );
	const params = buildParams( ctx, filters, page );

	beginLoading( root, append );

	try {
		const result = await fetchProducts( runtime, params );
		if ( result === null ) {
			return; // Aborted — a newer request now owns the loading state.
		}

		ctx.page = toPositiveInt( result.page, page );
		const firstAppended = applyResult( ctx, root, result, append );
		syncUrl( ctx, filters );
		// Released only after the new cards are in the DOM, so the reserved
		// height covers the swap itself.
		endLoading( root );

		if ( focusMode === 'grid' ) {
			moveFocusToGrid( root );
		} else if ( focusMode === 'appended' ) {
			// Keep focus on Load more while it survives; when the final page
			// hides it, hand focus to the first newly added card instead.
			const button = root.querySelector< HTMLElement >( '.cb-load-more__button' );
			if ( button && activeBefore === button && state.isAtEnd ) {
				( firstFocusable( firstAppended ) ?? firstAppended )?.focus?.();
			}
		}
	} catch {
		endLoading( root );
		state.hasError = true;
		state.announcement = i18n( 'error' );
	}
}

async function addToCartRequest(
	productId: number,
	quantity = 1,
	retry = false
): Promise< Response > {
	const headers: Record< string, string > = {
		'Content-Type': 'application/json',
		Nonce: endpoints.storeApiNonce,
		'X-WC-Store-API-Nonce': endpoints.storeApiNonce,
	};
	const response = await fetch( `${ endpoints.storeApi }/cart/add-item`, {
		method: 'POST',
		headers,
		credentials: 'same-origin',
		body: JSON.stringify( { id: productId, quantity } ),
	} );

	// Invalid/expired nonce or cart token → refresh the cart session, retry once.
	if ( ( response.status === 403 || response.status === 409 ) && ! retry ) {
		try {
			await fetch( `${ endpoints.storeApi }/cart`, {
				headers: { Nonce: endpoints.storeApiNonce },
				credentials: 'same-origin',
			} );
		} catch {
			// Fall through to retry with the same credentials.
		}
		return addToCartRequest( productId, quantity, true );
	}

	return response;
}

/**
 * Quantity to add for a given add-to-cart button.
 *
 * Only the Quick View panel renders a quantity field, so the lookup is scoped
 * to the panel body: a card button can never pick up the panel's value, and a
 * panel without the input (product types that cannot be added with a quantity)
 * falls back to 1. Anything non-numeric, zero, negative or fractional collapses
 * to a positive integer via toPositiveInt().
 */
function readQuantity( button: HTMLElement ): number {
	const panelBody = button.closest< HTMLElement >( '[data-cb-quick-view-body]' );
	const input = panelBody?.querySelector< HTMLInputElement >( '[data-cb-qv-qty]' ) ?? null;
	if ( ! input ) {
		return 1;
	}
	return toPositiveInt( input.value, 1 );
}

/**
 * Add a product to the cart from a given button.
 *
 * Extracted from `actions.addToCart` so the Quick View panel can reuse it. The
 * action itself can only run inside the Interactivity runtime (it needs
 * getElement()), but injected panel markup is never hydrated, so its button is
 * wired with a plain listener that calls straight into here.
 *
 * @param button   The activated add-to-cart button.
 * @param timerKey Runtime slot holding this button's label-reset timer.
 */
async function performAddToCart(
	button: HTMLButtonElement,
	timerKey: 'labelTimer' | 'quickViewLabelTimer' = 'labelTimer'
): Promise< void > {
	const productId = parseInt( button.dataset.productId || '0', 10 );
	if ( ! productId || button.disabled ) return;

	const root = rootOf( button );
	const runtime = root ? runtimeFor( root ) : null;
	const label = button.querySelector( '.cb-add-to-cart__label' );
	const originalText = label?.textContent || '';
	const quantity = readQuantity( button );

	// Pin the current width so swapping the label can't reflow the card.
	button.style.minWidth = `${ Math.round( button.getBoundingClientRect().width ) }px`;
	button.disabled = true;
	button.setAttribute( 'aria-busy', 'true' );
	if ( label ) label.textContent = i18n( 'loading' ) || originalText;

	const settle = () => {
		button.disabled = false;
		button.removeAttribute( 'aria-busy' );
	};
	const resetLabel = () => {
		if ( label ) label.textContent = originalText;
		button.classList.remove( 'is-added' );
		button.style.removeProperty( 'min-width' );
	};
	if ( runtime?.[ timerKey ] ) {
		clearTimeout( runtime[ timerKey ] );
	}

	try {
		const response = await addToCartRequest( productId, quantity );
		if ( ! response.ok ) {
			throw new Error( `HTTP ${ response.status }` );
		}
		// Re-enable straight away: the confirmation is a label state,
		// not a reason to keep the control dead for two seconds.
		settle();
		if ( label ) label.textContent = i18n( 'added' ) || originalText;
		button.classList.add( 'is-added' );
		// Announce through the block's live region — a silent label
		// swap is invisible to a screen reader.
		state.announcement = i18n( 'added' );
		document.dispatchEvent( new CustomEvent( 'commerce-blocks:cart-updated', { bubbles: true, detail: { productId, quantity } } ) );
		document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } ) );
	} catch {
		settle();
		if ( label ) label.textContent = i18n( 'retry' ) || originalText;
		state.announcement = i18n( 'error' );
	}

	const timer = setTimeout( resetLabel, 2000 );
	if ( runtime ) {
		runtime[ timerKey ] = timer;
	}
}

/* -------------------------------------------------------------------------
 * Wishlist
 * ---------------------------------------------------------------------- */

/**
 * Buttons with a toggle request in flight.
 *
 * Kept here rather than on RuntimeState because the guard is per *button*, not
 * per block: two cards in the same grid must be togglable at once. A WeakSet
 * also lets buttons destroyed by a grid re-render be collected on their own.
 */
const wishlistPending = new WeakSet< HTMLElement >();

/**
 * Paint a wishlist button for a given membership state.
 *
 * None of these four are directive-bound — the server authors them on the
 * initial markup — so the client owns keeping them consistent. Labels are only
 * written when a translation actually resolved, so a missing i18n key leaves the
 * server's wording in place instead of blanking the accessible name.
 */
function setWishlistState( button: HTMLElement, inWishlist: boolean ): void {
	button.classList.toggle( 'is-active', inWishlist );
	button.setAttribute( 'aria-pressed', inWishlist ? 'true' : 'false' );

	const label = inWishlist ? i18n( 'wishlistRemove' ) : i18n( 'wishlistAdd' );
	if ( ! label ) {
		return;
	}
	button.title = label;
	const srText = button.querySelector( '.screen-reader-text' );
	if ( srText ) {
		srText.textContent = label;
	}
}

/**
 * Play the saved-state pop.
 *
 * A transient class rather than styling `.is-active` directly: the server
 * renders `.is-active` for products that are already saved, and a CSS animation
 * runs as soon as its element paints, so binding it to `.is-active` would set
 * every saved card popping on page load.
 */
function pulseWishlist( button: HTMLElement ): void {
	button.classList.remove( 'is-just-toggled' );
	// Reading a layout property forces the class removal to flush, so a rapid
	// second toggle restarts the animation instead of being coalesced away.
	void button.offsetWidth;
	button.classList.add( 'is-just-toggled' );
	button.addEventListener(
		'animationend',
		() => button.classList.remove( 'is-just-toggled' ),
		{ once: true }
	);
}

interface WishlistResponse {
	items: number[];
	count: number;
	id: number;
	inWishlist: boolean;
}

async function wishlistToggleRequest( productId: number ): Promise< WishlistResponse > {
	const response = await fetch( endpoints.wishlist, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/json',
			'X-WP-Nonce': endpoints.wpNonce,
		},
		credentials: 'same-origin',
		body: JSON.stringify( { id: productId, action: 'toggle' } ),
	} );
	if ( ! response.ok ) {
		throw new Error( `HTTP ${ response.status }` );
	}
	return ( await response.json() ) as WishlistResponse;
}

/**
 * Toggle a product's wishlist membership from a card button.
 *
 * Painted optimistically: a heart that waits on a round-trip before filling
 * reads as a broken control, and the request is cheap enough that a rollback is
 * rare. The server's `inWishlist` is still applied on success — it is the
 * authority, and it corrects the optimistic guess if the two ever disagree
 * (a stale card, or the same product toggled from another tab).
 *
 * @return The server's membership answer, or null when nothing was submitted or
 *         the request failed. Callers use it to decide whether the card still
 *         belongs where it is.
 */
async function performWishlistToggle( button: HTMLElement ): Promise< boolean | null > {
	const productId = parseInt( button.dataset.productId || '0', 10 );
	// Ignore rather than queue: a second click on a pending heart means the user
	// wants the state they can already see, which is what the request will land.
	if ( ! productId || wishlistPending.has( button ) ) {
		return null;
	}

	const wasInWishlist = button.getAttribute( 'aria-pressed' ) === 'true';
	wishlistPending.add( button );
	setWishlistState( button, ! wasInWishlist );
	// Only on save. Removing something is its own confirmation — the chip empties.
	if ( ! wasInWishlist ) {
		pulseWishlist( button );
	}

	try {
		const result = await wishlistToggleRequest( productId );
		setWishlistState( button, result.inWishlist );
		// The live region is the only channel that reports this to a screen
		// reader; the visual change alone is silent.
		state.announcement = i18n( result.inWishlist ? 'wishlistAdded' : 'wishlistRemoved' );
		document.dispatchEvent( new CustomEvent( 'commerce-blocks:wishlist-updated', { bubbles: true, detail: { productId, inWishlist: result.inWishlist, count: result.count } } ) );

		return result.inWishlist;
	} catch {
		setWishlistState( button, wasInWishlist );
		state.announcement = i18n( 'wishlistFailed' );

		return null;
	} finally {
		wishlistPending.delete( button );
	}
}

/**
 * Take an unsaved product off a grid that exists only to list saved products.
 *
 * The card is removed rather than the grid re-queried: no request, immediate
 * feedback, and it behaves the same for a card that was hydrated and one that
 * arrived through innerHTML. Pagination totals go stale until the next load,
 * which is the trade every wishlist does — a card that stays put after you
 * unsaved it reads as a failed click.
 */
function dropFromWishlistGrid( button: HTMLElement ): void {
	const root = rootOf( button );
	if ( root?.dataset.queryType !== 'wishlist' ) {
		return;
	}

	button.closest( '[data-cb-list] > li' )?.remove();

	if ( root.querySelector( '[data-cb-list] > li' ) ) {
		return;
	}

	const grid = root.querySelector( '.cb-grid' );
	if ( grid ) {
		grid.innerHTML = `<div class="cb-empty-state" role="status"><p>${ i18n( 'empty' ) }</p></div>`;
	}
}

async function handleWishlistClick( button: HTMLElement ): Promise< void > {
	if ( ( await performWishlistToggle( button ) ) === false ) {
		dropFromWishlistGrid( button );
	}
}

/* -------------------------------------------------------------------------
 * Compare
 * ---------------------------------------------------------------------- */

interface CompareResponse {
	items: number[];
	count: number;
	max: number;
	html: string;
	id?: number;
	inCompare?: boolean;
	/** Present on a WP_Error body. */
	code?: string;
	message?: string;
}

let comparePending = false;
/** Element focus returns to when the comparison drawer closes. */
let compareOpener: HTMLElement | null = null;
let compareKeydown: ( ( event: KeyboardEvent ) => void ) | null = null;

function compareEls() {
	return {
		root: document.querySelector< HTMLElement >( '[data-cb-compare]' ),
		bar: document.querySelector< HTMLElement >( '[data-cb-compare-bar]' ),
		panel: document.querySelector< HTMLElement >( '[data-cb-compare-panel]' ),
		dialog: document.querySelector< HTMLElement >( '.cb-compare__dialog' ),
		body: document.querySelector< HTMLElement >( '[data-cb-compare-body]' ),
	};
}

/**
 * Paint every compare control on the page from one answer.
 *
 * The same product can appear in more than one grid, and the drawer's own remove
 * buttons change cards that are nowhere near them, so the whole page is
 * reconciled rather than the button that was clicked.
 */
function applyCompareState( result: CompareResponse ): void {
	const { bar, body } = compareEls();
	const items = new Set( result.items );

	document
		.querySelectorAll< HTMLElement >( '[data-cb-module="compare"]' )
		.forEach( ( button ) => {
			const id = parseInt( button.dataset.productId || '0', 10 );
			const inCompare = items.has( id );
			const label = i18n( inCompare ? 'compareRemove' : 'compareAdd' );
			button.classList.toggle( 'is-active', inCompare );
			button.setAttribute( 'aria-pressed', inCompare ? 'true' : 'false' );
			if ( label ) {
				button.title = label;
				const srText = button.querySelector( '.screen-reader-text' );
				if ( srText ) {
					srText.textContent = label;
				}
			}
		} );

	document.querySelectorAll< HTMLElement >( '[data-cb-compare-count]' ).forEach( ( el ) => {
		el.textContent = result.count.toLocaleString();
	} );

	if ( bar ) {
		bar.hidden = result.count === 0;
	}

	// Only while the drawer is open: replacing the table under a closed drawer
	// would throw away markup nobody is looking at, and the next open refetches.
	if ( body && ! compareEls().panel?.hidden ) {
		// First-party markup, rendered by our own REST endpoint from the same
		// escaped templates the grid uses.
		body.innerHTML = result.html;
	}

	if ( result.count === 0 ) {
		closeComparePanel();
	}

	document.dispatchEvent(
		new CustomEvent( 'commerce-blocks:compare-updated', {
			bubbles: true,
			detail: { items: result.items, count: result.count },
		} )
	);
}

/**
 * @param body Request body, or null for a plain read.
 */
async function compareRequest( body: Record< string, unknown > | null ): Promise< CompareResponse > {
	const response = await fetch( endpoints.compare, {
		method: body ? 'POST' : 'GET',
		headers: body ? restHeaders( { 'Content-Type': 'application/json' } ) : restHeaders(),
		credentials: 'same-origin',
		body: body ? JSON.stringify( body ) : undefined,
	} );

	const data = ( await response.json() ) as CompareResponse;

	if ( ! response.ok ) {
		// The server owns this message — "you can compare up to 4 products" is
		// already translated there, and duplicating it here would let the two
		// drift apart from the limit that actually applies.
		throw new Error( data?.message || `HTTP ${ response.status }` );
	}

	return data;
}

/**
 * @param body      Request body.
 * @param announce  Live-region message on success. The server's message is used
 *                  on failure, since it explains what went wrong.
 */
async function runCompareRequest(
	body: Record< string, unknown >,
	announce: keyof CbI18n
): Promise< void > {
	if ( comparePending ) {
		return;
	}
	comparePending = true;

	try {
		applyCompareState( await compareRequest( body ) );
		state.announcement = i18n( announce );
	} catch ( error ) {
		state.announcement = ( error as Error ).message || i18n( 'compareFailed' );
	} finally {
		comparePending = false;
	}
}

async function toggleCompare( button: HTMLElement ): Promise< void > {
	const productId = parseInt( button.dataset.productId || '0', 10 );
	if ( ! productId ) {
		return;
	}

	// Not painted optimistically, unlike the heart: an add can legitimately be
	// refused when the list is full, and a control that fills and then empties
	// again reads as a bug rather than as a limit.
	const wasInCompare = button.getAttribute( 'aria-pressed' ) === 'true';

	await runCompareRequest(
		{ id: productId, action: 'toggle' },
		wasInCompare ? 'compareRemoved' : 'compareAdded'
	);
}

async function openComparePanel( opener: HTMLElement ): Promise< void > {
	const { panel, dialog, body } = compareEls();
	if ( ! panel || ! dialog || ! body ) {
		return;
	}

	compareOpener = opener;
	panel.hidden = false;
	document.body.classList.add( 'cb-quick-view-lock' );
	body.innerHTML = `<p class="cb-compare__loading">${ i18n( 'loading' ) }</p>`;
	dialog.focus();

	compareKeydown = ( event: KeyboardEvent ) => {
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			closeComparePanel();
			return;
		}
		trapFocus( dialog, event );
	};
	document.addEventListener( 'keydown', compareKeydown );

	try {
		const result = await compareRequest( null );
		body.innerHTML = result.html;
		applyCompareState( result );
		state.announcement = i18n( 'compareOpened' );
	} catch {
		body.innerHTML = `<p class="cb-compare__error" role="alert">${ i18n( 'compareFailed' ) }</p>`;
	}
}

function closeComparePanel(): void {
	const { panel, body } = compareEls();
	if ( ! panel || panel.hidden ) {
		return;
	}

	panel.hidden = true;
	document.body.classList.remove( 'cb-quick-view-lock' );
	if ( body ) {
		body.innerHTML = '';
	}

	if ( compareKeydown ) {
		document.removeEventListener( 'keydown', compareKeydown );
		compareKeydown = null;
	}

	// Return focus to the control that opened the dialog, per WAI-ARIA.
	compareOpener?.focus();
	compareOpener = null;
}

/**
 * The bar, the drawer and the drawer's own controls, all delegated.
 *
 * None of this markup is hydrated: the bar is outside any card but the table
 * inside the drawer is injected, so its remove buttons would be inert if they
 * were bound any other way.
 */
document.addEventListener( 'click', ( event ) => {
	const target = event.target as HTMLElement | null;
	if ( ! target ) {
		return;
	}

	const remove = target.closest< HTMLElement >( '[data-cb-compare-remove]' );
	if ( remove ) {
		void runCompareRequest(
			{ id: parseInt( remove.dataset.cbCompareRemove || '0', 10 ), action: 'remove' },
			'compareRemoved'
		);
		return;
	}

	if ( target.closest( '[data-cb-compare-clear]' ) ) {
		void runCompareRequest( { action: 'clear' }, 'compareCleared' );
		return;
	}

	if ( target.closest( '[data-cb-compare-close]' ) ) {
		closeComparePanel();
		return;
	}

	const open = target.closest< HTMLElement >( '[data-cb-compare-open]' );
	if ( open ) {
		void openComparePanel( open );
	}
} );

/**
 * Card controls are bound by delegation, not by directive.
 *
 * The Interactivity runtime binds `data-wp-on--*` once, at hydration, and ships
 * no MutationObserver — wp-includes' interactivity module contains no reference
 * to one. The card list is replaced wholesale with innerHTML on every filter,
 * page change and view switch, so a directive-bound card button is inert from
 * the first re-render onward. A listener on the document behaves identically
 * before and after that swap.
 *
 * Events a directive already handled are skipped, so a theme template override
 * still carrying `data-wp-on--click` fires once rather than twice.
 */
/**
 * A flag on the event rather than a WeakSet keyed on it: the runtime hands an
 * async action a Proxy around the event, not the event, so the two objects are
 * never identity-equal. The Proxy defines no `set` trap, so writing through it
 * lands on the native event this listener will see.
 */
const HANDLED_FLAG = '__cbDirectiveHandled';

function markDirectiveHandled( event?: Event ): void {
	if ( event ) {
		( event as unknown as Record< string, boolean > )[ HANDLED_FLAG ] = true;
	}
}

const CARD_CONTROLS =
	'.cb-add-to-cart, .cb-card__action--quick-view, .cb-card__action--wishlist, .cb-card__action--compare';

document.addEventListener( 'click', ( event ) => {
	if ( ( event as unknown as Record< string, boolean > )[ HANDLED_FLAG ] ) {
		return;
	}

	const control = ( event.target as HTMLElement | null )?.closest< HTMLElement >( CARD_CONTROLS );

	// The Quick View panel binds its own controls when it injects them, and its
	// add button carries the same class as the card's.
	if ( ! control || ! control.closest( '.cb-product-grid' ) || control.closest( '.cb-quick-view' ) ) {
		return;
	}

	// Without AJAX support the add-to-cart is a plain link to the product page.
	if ( control.tagName === 'A' ) {
		return;
	}

	if ( control.classList.contains( 'cb-card__action--wishlist' ) ) {
		void handleWishlistClick( control );
		return;
	}

	if ( control.classList.contains( 'cb-card__action--compare' ) ) {
		void toggleCompare( control );
		return;
	}

	if ( control.classList.contains( 'cb-card__action--quick-view' ) ) {
		void performQuickViewOpen( control );
		return;
	}

	void performAddToCart( control as HTMLButtonElement );
} );

/**
 * Keep every "Wishlist (n)" link on the page in step with the list.
 *
 * Document-level and count-only, so it works for links belonging to a different
 * block than the heart that was clicked, and for links in markup this script
 * does not own.
 */
document.addEventListener( 'commerce-blocks:wishlist-updated', ( event ) => {
	const count = ( event as CustomEvent< { count: number } > ).detail?.count;
	if ( typeof count !== 'number' ) {
		return;
	}
	document.querySelectorAll< HTMLElement >( '[data-cb-wishlist-count]' ).forEach( ( el ) => {
		el.textContent = count.toLocaleString();
	} );
} );

/**
 * `isGridView` / `isAtEnd` are read by directives but are not part of the
 * server-registered state, so they are declared here — at module evaluation,
 * before hydration — and seeded from the SSR markup. Declaring them up front
 * is what makes them reactive; keys added to a store after hydration are not.
 */
/* -------------------------------------------------------------------------
 * Quick View
 * ---------------------------------------------------------------------- */

const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

function quickViewEls( root: HTMLElement ) {
	const panel = root.querySelector< HTMLElement >( '[data-cb-quick-view]' );
	return {
		panel,
		dialog: panel?.querySelector< HTMLElement >( '.cb-quick-view__dialog' ) || null,
		body: panel?.querySelector< HTMLElement >( '[data-cb-quick-view-body]' ) || null,
	};
}

/**
 * Keep Tab inside the dialog and close on Escape.
 *
 * The dialog is a plain div rather than <dialog>, because showModal() puts it
 * in the top layer where the block's own stacking context and CSS custom
 * properties no longer apply predictably inside arbitrary themes.
 */
function trapFocus( dialog: HTMLElement, event: KeyboardEvent ): void {
	if ( event.key !== 'Tab' ) return;

	const focusable = Array.from( dialog.querySelectorAll< HTMLElement >( FOCUSABLE ) ).filter(
		( el ) => el.offsetParent !== null || el === document.activeElement
	);
	if ( ! focusable.length ) {
		event.preventDefault();
		dialog.focus();
		return;
	}

	const first = focusable[ 0 ];
	const last = focusable[ focusable.length - 1 ];
	const active = document.activeElement;

	if ( event.shiftKey && ( active === first || active === dialog ) ) {
		event.preventDefault();
		last.focus();
	} else if ( ! event.shiftKey && active === last ) {
		event.preventDefault();
		first.focus();
	}
}

/**
 * Swap the panel's main image for the one a thumbnail points at.
 *
 * The thumbnail strip carries the full-size source triple in data attributes so
 * the swap needs no second request: the browser already has the candidates and
 * picks from the new srcset itself.
 */
function selectQuickViewThumb( body: HTMLElement, thumb: HTMLElement ): void {
	const main = body.querySelector< HTMLImageElement >( '[data-cb-qv-main]' );
	if ( ! main ) return;

	const { fullSrc, fullSrcset, fullSizes, fullAlt } = thumb.dataset;
	if ( ! fullSrc ) return;

	// srcset wins over src in every modern browser, so a stale one would pin the
	// old image. Clear it before assigning, and drop it entirely when empty.
	main.removeAttribute( 'srcset' );
	main.src = fullSrc;
	if ( fullSrcset ) main.srcset = fullSrcset;
	if ( fullSizes ) main.sizes = fullSizes;
	main.alt = fullAlt || '';

	body.querySelectorAll< HTMLElement >( '[data-cb-qv-thumb]' ).forEach( ( el ) => {
		const isActive = el === thumb;
		el.classList.toggle( 'is-active', isActive );
		el.setAttribute( 'aria-pressed', isActive ? 'true' : 'false' );
	} );
}

/**
 * Wire the controls inside freshly injected panel markup.
 *
 * The panel body is filled with innerHTML, and the Interactivity runtime only
 * hydrates markup that was present at page load — directives inside it would
 * never bind. Plain listeners are used instead, all owned by one AbortController
 * so closing the panel detaches them in a single call.
 */
function bindQuickViewPanel( root: HTMLElement, body: HTMLElement ): void {
	const runtime = runtimeFor( root );
	runtime.quickViewBindings?.abort();
	const bindings = new AbortController();
	runtime.quickViewBindings = bindings;
	const { signal } = bindings;

	const add = body.querySelector< HTMLButtonElement >( '[data-cb-qv-add]' );
	if ( add ) {
		add.addEventListener(
			'click',
			() => void performAddToCart( add, 'quickViewLabelTimer' ),
			{ signal }
		);
	}

	body.querySelectorAll< HTMLElement >( '[data-cb-qv-thumb]' ).forEach( ( thumb ) => {
		thumb.addEventListener( 'click', () => selectQuickViewThumb( body, thumb ), { signal } );
	} );
}

/**
 * Open the Quick View dialog for a card button and load its panel.
 *
 * A free function rather than an inline action, because the same work has to be
 * reachable from the delegated listener that serves cards injected after
 * hydration.
 */
async function performQuickViewOpen( button: HTMLElement ): Promise< void > {
	const productId = parseInt( button.dataset.productId || '0', 10 );
	const root = rootOf( button );
	if ( ! root || ! productId ) return;

	const { panel, dialog, body } = quickViewEls( root );
	if ( ! panel || ! dialog || ! body ) return;

	const runtime = runtimeFor( root );
	runtime.quickViewAbort?.abort();
	const controller = new AbortController();
	runtime.quickViewAbort = controller;
	runtime.quickViewOpener = button;

	panel.hidden = false;
	root.classList.add( 'cb-quick-view-open' );
	// Stop the page behind the dialog scrolling under the pointer.
	document.body.classList.add( 'cb-quick-view-lock' );
	body.innerHTML = `<p class="cb-quick-view__loading">${ i18n( 'loading' ) }</p>`;
	dialog.focus();

	const keydown = ( event: KeyboardEvent ) => {
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			closeQuickViewPanel( root );
			return;
		}
		trapFocus( dialog, event );
	};
	runtime.quickViewKeydown = keydown;
	document.addEventListener( 'keydown', keydown );

	try {
		const response = await fetch(
			`${ endpoints.rest }/${ productId }/quick-view`,
			{ signal: controller.signal, headers: restHeaders(), credentials: 'same-origin' }
		);
		if ( ! response.ok ) {
			throw new Error( `HTTP ${ response.status }` );
		}
		const data = ( await response.json() ) as { html?: string };
		if ( controller.signal.aborted ) return;

		// First-party markup: rendered by our own REST endpoint through the
		// same escaped WooCommerce templates the grid uses.
		body.innerHTML = data.html || '';
		bindQuickViewPanel( root, body );
		state.announcement = i18n( 'quickViewOpened' );

		// Focus the first control in the freshly injected panel so keyboard
		// users land somewhere useful rather than on the bare dialog.
		const target = body.querySelector< HTMLElement >( FOCUSABLE );
		( target || dialog ).focus();
	} catch ( error ) {
		if ( ( error as Error )?.name === 'AbortError' ) return;
		body.innerHTML = `<p class="cb-quick-view__error" role="alert">${ i18n( 'quickViewError' ) }</p>`;
		state.announcement = i18n( 'quickViewError' );
	}
}

function closeQuickViewPanel( root: HTMLElement ): void {
	const { panel, body } = quickViewEls( root );
	const runtime = runtimeFor( root );
	if ( ! panel || panel.hidden ) return;

	runtime.quickViewAbort?.abort();
	runtime.quickViewAbort = undefined;
	runtime.quickViewBindings?.abort();
	runtime.quickViewBindings = undefined;
	if ( runtime.quickViewLabelTimer ) {
		clearTimeout( runtime.quickViewLabelTimer );
		runtime.quickViewLabelTimer = undefined;
	}

	if ( runtime.quickViewKeydown ) {
		document.removeEventListener( 'keydown', runtime.quickViewKeydown );
		runtime.quickViewKeydown = undefined;
	}

	panel.hidden = true;
	root.classList.remove( 'cb-quick-view-open' );
	document.body.classList.remove( 'cb-quick-view-lock' );
	if ( body ) body.innerHTML = '';

	// Return focus to the button that opened the dialog, per WAI-ARIA.
	runtime.quickViewOpener?.focus();
	runtime.quickViewOpener = null;
}

function firstRoot(): HTMLElement | null {
	return document.querySelector< HTMLElement >( '.cb-product-grid' );
}

function initialIsGridView(): boolean {
	return ! firstRoot()?.classList.contains( 'cb-layout-list' );
}

function initialIsAtEnd(): boolean {
	const root = firstRoot();
	if ( ! root ) {
		return true;
	}
	return (
		toPositiveInt( root.dataset.currentPage, 1 ) >= toPositiveInt( root.dataset.maxPages, 1 )
	);
}

const productGridStore = store( 'commerce-blocks', {
	state: {
		isGridView: initialIsGridView(),
		isAtEnd: initialIsAtEnd(),
	},
	actions: {
		onFilterChange() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			ensureContext( ctx, root );
			ctx.page = 1;
			void refreshGrid( ctx, root, 1 );
		},

		onFilterInput() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			const runtime = runtimeFor( root );
			if ( runtime.filterTimer ) {
				clearTimeout( runtime.filterTimer );
			}
			runtime.filterTimer = setTimeout( () => {
				ensureContext( ctx, root );
				ctx.page = 1;
				void refreshGrid( ctx, root, 1 );
			}, FILTER_DEBOUNCE_MS );
		},

		goToPage() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const el = ref as HTMLElement;
			const root = rootOf( el );
			const page = parseInt( el.dataset.page || '1', 10 );
			if ( ! root || ! Number.isInteger( page ) || page < 1 ) return;
			void refreshGrid( ctx, root, page, false, 'grid' );
		},

		loadMore() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			ensureContext( ctx, root );
			if ( runtimeFor( root ).busy || ctx.page >= ctx.maxPages ) return;
			void refreshGrid( ctx, root, ctx.page + 1, true, 'appended' );
		},

		switchView() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const el = ref as HTMLElement;
			const root = rootOf( el );
			if ( ! root ) return;
			ensureContext( ctx, root );
			const view = el.dataset.view === 'list' ? 'list' : 'grid';
			if ( view === ctx.layout ) return;
			ctx.layout = view;
			state.isGridView = view === 'grid';
			root.classList.toggle( 'cb-layout-grid', view === 'grid' );
			root.classList.toggle( 'cb-layout-list', view === 'list' );
			// aria-pressed is authored server-side and is not directive-bound,
			// so keep the pair in sync by hand.
			root.querySelectorAll< HTMLElement >( '.cb-view-switcher__button' ).forEach( ( button ) => {
				button.setAttribute( 'aria-pressed', button.dataset.view === view ? 'true' : 'false' );
			} );
			void refreshGrid( ctx, root, ctx.page );
		},

		retry() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			ensureContext( ctx, root );
			state.hasError = false;
			void refreshGrid( ctx, root, ctx.page, false, 'grid' );
		},

		async openQuickView( event?: Event ) {
			markDirectiveHandled( event );
			const { ref } = getElement();
			await performQuickViewOpen( ref as HTMLElement );
		},

		closeQuickView() {
			const { ref } = getElement();
			const root = rootOf( ref as HTMLElement );
			if ( ! root ) return;
			closeQuickViewPanel( root );
		},

		// These three stay registered for theme template overrides that still
		// carry the directive; our own templates delegate instead.
		async addToCart( event?: Event ) {
			markDirectiveHandled( event );
			const { ref } = getElement();
			await performAddToCart( ref as HTMLButtonElement );
		},

		async toggleWishlist( event?: Event ) {
			markDirectiveHandled( event );
			const { ref } = getElement();
			await handleWishlistClick( ref as HTMLElement );
		},
	},
	callbacks: {
		/** Arm the infinite-scroll sentinel via IntersectionObserver. */
		initSentinel() {
			const ctx = getContext< CbContext >();
			const { ref } = getElement();
			const sentinel = ref as HTMLElement;
			const root = rootOf( sentinel );
			if ( ! root || ctx.paginationType !== 'infinite_scroll' ) {
				return undefined;
			}

			ensureContext( ctx, root );
			const runtime = runtimeFor( root );
			runtime.observer?.disconnect();

			const observer = new IntersectionObserver(
				( entries ) => {
					const visible = entries.some( ( entry ) => entry.isIntersecting );
					if ( ! visible || runtime.busy || ctx.page >= ctx.maxPages ) {
						return;
					}
					void refreshGrid( ctx, root, ctx.page + 1, true, 'none' );
				},
				{ rootMargin: '300px' }
			);
			observer.observe( sentinel );
			runtime.observer = observer;

			return () => {
				observer.disconnect();
				if ( runtime.observer === observer ) {
					runtime.observer = undefined;
				}
			};
		},
	},
} );

/**
 * The five directive-facing keys. `isLoading` / `hasError` / `announcement` /
 * `i18n` come from Renderer::register_interactivity_state(); `isGridView` /
 * `isAtEnd` are declared above.
 */
const state = ( productGridStore as unknown as { state: CbState } ).state;
