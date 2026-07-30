=== Commerce Blocks ===
Contributors: anisurrahman
Tags: woocommerce, product-grid, gutenberg-blocks, storefront, ecommerce
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A modern, SSR-first, block-native WooCommerce product-grid plugin with live filtering, pagination, and AJAX add-to-cart.

== Description ==

Commerce Blocks is a WooCommerce extension that provides a highly configurable Product Grid/List Gutenberg block. It lets store owners display products anywhere (shop page, archives, landing pages, homepages) with a rich query builder, layout presets, styling controls, live AJAX filtering, multiple pagination modes, and AJAX add-to-cart.

The technical spine is server-side rendering (SSR) with the WordPress Interactivity API powering all client-side interactivity — giving you SEO-friendly, fast first paint and a modern, no-jQuery interactive experience.

== Features ==

* Product Grid and List layouts
* Rich query builder (All, Recent, Featured, On Sale, Best Selling, Top Rated, Recently Viewed, Wishlist, Manual)
* Responsive column controls (desktop, tablet, mobile)
* Live AJAX filtering by category, tag, price range, and keyword search
* Pagination: numbered, load more, and infinite scroll
* AJAX add-to-cart from the grid
* Sale and new badges with configurable text and positioning
* Quick View modal with an image gallery, quantity, stock detail, and add-to-cart for simple products
* Compare: put up to four products side by side, with attribute rows that line up
* Wishlist: save products from any card, kept in the account for signed-in shoppers and in a cookie for guests, with a dedicated wishlist page
* Curated style controls with CSS custom properties
* Fully accessible (WCAG 2.1 AA target)
* RTL-ready
* Theme-overridable templates
* Modular architecture for extending with Wishlist, Compare, and more
* HPOS (High-Performance Order Storage) compatible

== Installation ==

1. Upload the `commerce-blocks` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Add the **Product Grid** block to any page or post from the block inserter
4. Configure the block settings from the editor sidebar

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =
Yes. Commerce Blocks is a WooCommerce extension and requires WooCommerce 8.0 or later to function.

= Is the grid SEO-friendly? =
Yes. The grid is server-side rendered by default, which means it works without JavaScript and is fully indexable by search engines. JavaScript enhances the experience with live filtering and pagination.

= Can I customize the appearance? =
Yes. The plugin uses CSS custom properties for all themeable values, and templates are overridable by your theme via `yourtheme/commerce-blocks/{template}.php`.

== Screenshots ==

1. Product Grid block in the editor with the Query panel open and a live server-side preview.
2. Front-end grid with sale/new badges, hover effects, and the add-to-cart button.
3. Live AJAX filtering bar (category, tag, price, on-sale, search) with numbered pagination.
4. Style panel — curated color and typography controls serialized to CSS custom properties.

== Changelog ==

= 1.5.0 =
* Added three more card presets — Bordered, Spotlight and Split — for six in total. Bordered is a flat outlined card with a full-bleed image; Spotlight keeps the card quiet and reveals the action buttons over the image on hover or keyboard focus; Split puts the image beside the text in a compact horizontal card.
* Added typography controls for the title, price, description and add-to-cart button: font family, size, line height, weight, letter spacing and text transform. Each element's controls open in a popover with its own Reset, and a dot marks the elements you have customised.
* The font family list holds the families your theme or the Font Library has registered, plus stacks that need no webfont. Nothing is loaded from a third party.
* Font size and line height can be set separately for desktop, tablet and mobile. The size that applies is chosen from the width the grid actually has, so a grid inside a narrow theme content area gets the smaller size even on a wide screen.
* Theme CSS that overrides `--cb-title-font-size` should now target `--cb-title-font-size-desktop`.

= 1.4.1 =
* Fixed a wishlist grid showing "No products found" after switching between grid and list, filtering or changing page, and the wishlist REST endpoint reporting an empty list for signed-in shoppers. Our requests were not sending the REST nonce, so WordPress treated them as coming from a logged-out visitor.
* Fixed the grid squeezing four columns into a block theme's narrow content area, which produced tiny cards and an "Add to …" button. Columns now respond to the space the block actually has, not to the window size.
* Added a "Show filter bar" toggle, and turned it off on the auto-created Wishlist page along with the grid/list switcher.

= 1.4.0 =
* Added Compare. The compare button on each card now works: pick up to four products and see them side by side in a table with price, rating, availability, SKU and every attribute any of them has.
* Added a compare bar that appears once you pick something, with the count, a Compare button and Clear.
* Added the `commerce-blocks/v1/compare` REST endpoint, a `commerce-blocks/compare_updated` action, a `commerce-blocks/compare_rows` filter and an overridable `compare-table.php` template.
* The compare list is kept in the account for signed-in shoppers and in a cookie for guests, and a guest's list is merged into their account when they sign in — same as the wishlist.
* Fixed the Quick View and Compare toggles in the editor still being labelled "(placeholder)".

= 1.3.0 =
* Added a Wishlist page, created for you on upgrade and changeable from Settings → Commerce Blocks, so shoppers have somewhere to see what they saved.
* Added a "Wishlist (n)" link above the grid, with a count that stays in step as products are saved.
* Unsaving a product on the wishlist page now removes its card.
* Fixed card buttons (add to cart, Quick View, the wishlist heart) doing nothing after a filter, a page change or a view switch.
* Fixed saved and unsaved hearts looking almost identical — the heart is now outlined until saved and filled once saved.
* Fixed the card action row overflowing the card when the button label and the action icons did not fit.
* Pages with per-visitor grid content now tell full-page caches not to cache them.

= 1.2.0 =
* Added Wishlist. The heart on each card now works: saved products are kept in the account for signed-in shoppers and in a cookie for guests, and a guest's list is merged into their account when they sign in.
* Added a "Wishlist" query type, so a My Wishlist page is just a Product Grid block with that option selected — no extra block needed.
* Added the `commerce-blocks/v1/wishlist` REST endpoint and a `commerce-blocks/wishlist_updated` action for extending.
* Saved state is rendered server-side, so hearts are filled on first paint instead of flickering after the page loads.
* Visitor-specific grid responses (Wishlist, Recently Viewed) now send `Cache-Control: private` and `Vary: Cookie`, so a shared cache cannot serve one visitor's saved products to another.

= 1.1.0 =
* Added Quick View: view a product in an accessible modal without leaving the grid, with a thumbnail gallery, quantity, stock detail, categories and tags, and add-to-cart for simple products.
* Added the `commerce-blocks/v1/products/<id>/quick-view` REST endpoint and an overridable `quick-view.php` template.
* Fixed the Quick View add-to-cart button doing nothing, and the panel picking up card colours and card button styling from the active style preset.
* Fixed add-to-cart failing with a 401 because the front-end runtime data was never printed.
* Fixed Quick View, Wishlist and Compare buttons disappearing when Add to Cart was switched off.
* Fixed Dashicons not loading for logged-out visitors, which left the card action buttons blank.
* List view now renders the secondary hover image and card action buttons, matching grid.
* Block alignment, spacing and Additional CSS class settings now reach the front end.
* Badges anchor to the product image in list view.
* Template variables renamed from `$cb_` to `$commerce_blocks_`.

= 1.0.0 =
* Initial release: Product Grid/List block with query builder, live AJAX filtering, numbered/load-more/infinite-scroll pagination, AJAX add-to-cart, badges, curated style controls, starter patterns, and theme-overridable templates.

== Upgrade Notice ==

= 1.5.0 =
Adds three card presets and per-element typography with desktop/tablet/mobile sizes. Theme CSS overriding `--cb-title-font-size` should switch to `--cb-title-font-size-desktop`.

= 1.4.1 =
Fixes wishlist grids appearing empty after any filter or view change, and the grid rendering four cramped columns in block themes.

= 1.4.0 =
Adds a working Compare feature. No breaking changes.

= 1.3.0 =
Adds a Wishlist page and fixes card buttons going dead after a filter or page change. A "Wishlist" page is created on upgrade if you do not already have one set.

= 1.2.0 =
Adds a working Wishlist and a Wishlist query type for building a saved-products page. No breaking changes.

= 1.1.0 =
Adds Quick View and fixes add-to-cart returning 401. If your theme overrides Commerce Blocks templates, note that template variables are now prefixed `$commerce_blocks_` instead of `$cb_`.

= 1.0.0 =
Initial release of Commerce Blocks.
