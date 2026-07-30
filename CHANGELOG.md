# Changelog

All notable changes to Commerce Blocks are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/), and this project adheres to [Semantic Versioning](https://semver.org/).

## [1.5.0] - 2026-07-30

### Added
- Three more card presets, bringing the total to six. **Bordered** is flat and architectural: a hairline edge, a tight radius, the image running to the card's edges and a rule above the action row. **Spotlight** keeps the card quiet at rest and slides the action chips up over the bottom of the image on hover or keyboard focus, behind a scrim. **Split** puts the image beside the copy in a compact horizontal card, inside grid layout.
- Spotlight reserves the space its controls occupy, so a card is the same height before and after the reveal, and the controls stay tabbable throughout — the reveal is `opacity`/`transform` and `pointer-events`, never `visibility`. Under `@media (hover: none)` they are simply always visible, because a control that only appears on hover does not exist on a phone.
- Split raises its own `--cb-card-min` floor. A horizontal card needs roughly twice the width of a vertical one before the copy stops being a column of single words.
- Per-element typography, with responsive controls. Title, price, description and add-to-cart each take a font family, size, line height, weight, letter spacing and text transform, and size and line height take a separate value per device.
- Each element's controls open in a popover from a single row, the way Elementor's do, rather than adding four more panels to the sidebar. A dot on the row marks an element that has been customised, and each popover carries its own Reset.
- The device switcher sits at the top of the popover, over the size and line-height pair — the only two properties that are stored per device. Tablet and mobile show the value they inherit as a placeholder, so an author can see what they are overriding rather than guessing at an empty field.
- The font family list is the site's own registered families — theme.json and the Font Library — followed by stacks that need no webfont at all. Nothing is fetched from a third party: a family that would need an `@font-face` has to be installed through the Font Library, where WordPress prints the rule for it and it then appears in this list on its own. A hardcoded webfont list would render in the editor and fall back to a system font on the front end.

### Changed
- Responsive typography is driven by the same container queries as the columns, not by the viewport — a grid in a 620px block-theme content area gets the tablet size in a maximised window, because that is the width the card actually has. The `@supports not (container-type: inline-size)` fallback keeps the old viewport behaviour for browsers without container queries.
- `style.titleFontSize` is emitted as `--cb-title-font-size-desktop` rather than `--cb-title-font-size`. The consumed property is re-pointed at each breakpoint, so writing to it directly would have meant an author's size applying on desktop and being silently dropped in a narrow container. The block attribute is unchanged; **theme CSS that overrides `--cb-title-font-size` should target `--cb-title-font-size-desktop` instead.**
- A typography value that does not parse is dropped rather than coerced. A font size of `16` with no unit is a mistake, and guessing `px` for it renders something the author never asked for.

## [1.4.1] - 2026-07-30

### Fixed
- **A wishlist grid emptied itself on any client-side update.** Switching grid/list, filtering or changing page returned "No products found", and `GET /commerce-blocks/v1/wishlist` answered `{"items":[],"count":0}` for a signed-in shopper who plainly had saved products. Neither the list nor the endpoint was at fault: our REST reads sent cookies but no `X-WP-Nonce`, and WordPress authenticates a cookie request only when a nonce is present — `rest_cookie_check_errors()` calls `wp_set_current_user( 0 )` when there is none. The request was asking as a guest, so it got the guest cookie's empty list. Proven with one cookie and one URL: without the nonce `found 0`, with it `found 4`. Every request to our own namespace now carries the nonce.
- **Columns followed the viewport instead of the container.** Block themes constrain post content hard — Twenty Twenty-Three, -Four and -Five set `contentSize` to 650px, 620px and 645px — so a four-column grid in a 1400px window was four columns inside 645px: ~145px cards, an "Add to cart" clipped to "Add to …", and an action row that could not fit on one line. The same block in Astra or Hello Elementor, with nearly twice the content width, looked correct, which is why this read as a theme bug. Columns are now driven by a container query with a `--cb-card-min` floor of 180px, so a narrow container drops to fewer columns instead of thinner cards.
- The add-to-cart label is never truncated. Clipping "Add to cart" to "Add to …" is not a smaller button, it is a button that no longer says what it does.

### Added
- `enableFilters` attribute and a "Show filter bar" toggle. A wishlist or recently-viewed page is a short personal list, not a catalogue to search and filter.
- The auto-created Wishlist page is now wide-aligned with the filter bar and view switcher off. Existing pages are untouched.

## [1.4.0] - 2026-07-30

### Added
- Compare. The third chip on every card was an `aria-disabled` stub; it now works. Pick up to four products and see them side by side in a bottom-sheet table: price, rating, availability, SKU, and every attribute any of the selected products has.
- Attribute rows are the **union** of the products' attributes, with an em dash where a product does not have one. Without the union the columns would silently describe different things, which is the one thing a comparison table must never do.
- A compare bar, fixed to the bottom of the viewport, showing the count with **Compare** and **Clear**. It is rendered at most once per page even when several grids are present, because the list it reports is the visitor's, not any one grid's.
- REST endpoints `GET`/`POST /commerce-blocks/v1/compare`, with `add`, `remove`, `toggle` and `clear`. Every response carries the rendered table, so the drawer is one request behind a click rather than two. Writes require the `wp_rest` nonce and are validated against the catalogue's own visibility rules.
- `commerce-blocks/compare_updated` action, `commerce-blocks/compare_rows` filter, and a theme-overridable `compare-table.php`.
- `commerce-blocks:compare-updated` DOM event (`{ items, count }`).

### Changed
- Wishlist and compare storage now share one class, `Support\ProductListStore`. `WishlistStore`'s public API and behaviour are unchanged.
- Adding a fifth product to a full comparison returns `409` with the server's own message rather than silently evicting the first one. A wishlist is accumulated, so evicting the oldest is right there; a comparison is a set assembled on purpose, and which product to drop is the shopper's call.
- The compare chip is not painted optimistically, unlike the wishlist heart: an add can legitimately be refused, and a control that fills and then empties again reads as a bug rather than as a limit.

### Fixed
- The Quick View and Compare display toggles in the editor were still labelled "(placeholder)", and Quick View still carried "behavior ships in a future release". Both have shipped.

## [1.3.0] - 2026-07-30

### Added
- A wishlist page. Saving a product was only half a feature while there was nowhere to go and look at what was saved. A **Wishlist** page is created once, on the first admin request after upgrading, holding a Product Grid block with the Wishlist query type — and it can be pointed at any other page from Settings → Commerce Blocks.
- A "Wishlist (n)" link above any grid that shows the wishlist control, linking to that page. The count is rendered server-side so it is right on first paint, and every link on the page updates as products are saved. Hidden on the wishlist page itself.
- Unsaving a product on the wishlist page removes its card, instead of leaving a product sitting in a list that claims everything in it is saved.

### Fixed
- **Card buttons stopped working after any grid re-render.** The Interactivity runtime binds `data-wp-on--*` once, at hydration, and ships no MutationObserver, but the card list is replaced with `innerHTML` on every filter, page change and view switch. Add to cart, Quick View and the wishlist heart were all inert from the first re-render onwards. Card controls are now bound by delegation from the document, which behaves the same before and after the swap. The store actions remain registered, and skip an event a directive already handled, so a theme template override still carrying the old attributes fires once rather than twice.
- Saved and unsaved hearts were hard to tell apart — both were the same filled glyph, distinguished only by a faint tint. The heart is now outlined until saved and filled once saved.
- The card action row overflowed the card, and in the last column the block, when the add-to-cart label and three action chips did not fit. The row wraps, the add-to-cart can shrink, and its label truncates rather than growing to two lines.

### Security
- Grids that render per-visitor state (the wishlist hearts and count, or the Recently Viewed / Wishlist query types) now set `DONOTCACHEPAGE`. Without it a full-page cache keyed on the URL alone can serve one shopper's saved products to the next. The REST responses already sent `Cache-Control: private, no-store`; the rendered page did not.

## [1.2.0] - 2026-07-29

### Added
- Wishlist. The heart on each card is live: it toggles optimistically, announces through the block's live region, and reconciles against the server's answer. Saved products live in user meta for signed-in shoppers and in a cookie for guests, and a guest's list is merged into their account on sign-in rather than discarded.
- `wishlist` query type, so a "My Wishlist" page is a Product Grid block with that option selected — no second block. An empty wishlist renders an empty grid, not the whole catalogue.
- REST endpoints `GET`/`POST /commerce-blocks/v1/wishlist`. Writes require the `wp_rest` nonce and are validated against the same visibility rules the catalogue uses, so the list cannot hold a hidden product or an arbitrary post ID.
- `commerce-blocks/wishlist_updated` action, fired with the new list and the current user ID.
- `commerce-blocks:wishlist-updated` DOM event (`{ productId, inWishlist, count }`) for a future counter or mini-cart to listen to.

### Changed
- Saved state is rendered server-side, so hearts are filled on first paint. This is why the guest backend is a cookie and not `localStorage`: PHP cannot see `localStorage`, so every card would paint "not saved" and correct itself after hydration — a visible flash on the one control whose whole job is reporting state.
- Visitor-specific grid responses (`wishlist`, `recently_viewed`) now send `Cache-Control: private, no-store` and `Vary: Cookie`. Without them a shared proxy or full-page cache keyed on the URL alone could serve one visitor's saved products to another. `recently_viewed` had this exposure since 1.0.0.
- The Wishlist display toggle is no longer labelled "(placeholder)".

### Fixed
- Wishlist product IDs are rejected rather than coerced. `absint( '-5' )` is `5`, so a corrupt or hand-edited cookie value used to resolve to a real but different product.

## [1.1.0] - 2026-07-28

### Added
- Quick View: opens a product panel in an accessible modal without leaving the grid. Focus is trapped while open, Escape closes, and focus returns to the button that opened it. Simple in-stock products can be added to the cart directly from the panel, with a quantity field bounded by the product's own purchase limits and stock; variable, grouped and external products link out to the full product page, where their variation pickers live.
- Quick View gallery: thumbnails switch the panel's main image without a page load or a second request.
- Quick View detail: stock state (including backorder), SKU, rating, discount percentage, and category/tag links.
- REST endpoint `GET /commerce-blocks/v1/products/<id>/quick-view` returning the server-rendered panel markup. Product visibility mirrors the catalogue rules, so Quick View cannot surface a product the grid itself would not show.
- Theme-overridable `quick-view.php` template and a `commerce-blocks/quick_view_details` action for extending the panel.
- `bin/build-dist.sh` (`npm run build:dist`) producing a distributable that excludes development tooling.

### Changed
- Quick View, Wishlist and Compare buttons are gated on their own display toggles instead of the Add to Cart toggle, which previously removed all three when Add to Cart was switched off.
- List view renders the secondary hover image and the card action buttons, matching grid.
- Image hover effects (zoom, secondary-image swap) now trigger from the product image rather than from anywhere on the card, so hovering the title or the price no longer moves the photo. Keyboard focus still triggers them card-wide, because the image link is not focusable. Under the Overlay preset the image fills the tile, so nothing changes there.
- The block wrapper now goes through `get_block_wrapper_attributes()`, so `align`, spacing and Additional CSS class settings reach the front end.
- Template variables renamed from the `$cb_` prefix to `$commerce_blocks_`. **Theme template overrides that reference the old names need updating.**

### Fixed
- Front-end runtime data (`window.commerceBlocksData`) was never printed, because it was attached with `wp_add_inline_script()` to a script *module* handle. Add-to-cart consequently failed with a 401.
- Dashicons are enqueued when the card action buttons are enabled; they previously rendered as empty boxes for logged-out visitors.
- Badges anchor to the product image in list view instead of the far edge of the row.
- Attribute schema now validates enums and numeric bounds, so invalid values are rejected rather than producing dead CSS classes.
- `uninstall.php` uses `delete_metadata()` instead of direct `$wpdb` queries.
- Quick View's add-to-cart button did nothing. It was bound with an Interactivity directive, but the panel body is injected with `innerHTML`, which the runtime never hydrates. The panel's controls now use plain listeners over the same add-to-cart routine the cards use.
- Quick View took its dialog background from `--cb-card-bg` and its button styling from the active card preset, so the panel picked up the card colour and, under the Minimal preset, rendered its buttons as bare text links. The modal now styles itself as its own surface.
- The Quick View main image is height-capped, so a portrait product photo no longer leaves a column of empty space beside the details.

### Security
- `include`/`exclude` product ID lists are capped at 100 entries, bounding the generated `IN` / `NOT IN` clauses.

## [1.0.0] - 2026-07-27

### Added
- `commerce-blocks/product-grid` dynamic block: server-side rendered grid/list with a front-end view switcher.
- Query builder: All / Recent / Featured / On Sale / Best Selling / Top Rated / Recently Viewed / Manual, with category/tag/ID filters, ordering, and out-of-stock / no-image exclusions.
- Live AJAX filtering (category, tag, price range, on-sale, search) via the Interactivity API with debouncing and in-flight request cancellation.
- Pagination: numbered, load more, and infinite scroll (with keyboard/AT fallback).
- AJAX add-to-cart via the WooCommerce Store API with nonce/token recovery.
- Sale/New badges with configurable text, position, and style.
- Curated style controls serialized to `--cb-*` CSS custom properties.
- Starter block patterns: clean grid, sale grid, featured list.
- Theme-overridable templates and a documented hooks/filters extension API.
- REST endpoint `GET /commerce-blocks/v1/products` returning render-ready HTML + pagination meta.
- Accessibility: ARIA live announcements, `aria-busy`, keyboard-operable controls, `prefers-reduced-motion`.
- RTL stylesheet, HPOS compatibility, requirement checks with admin notices.
