# Changelog

All notable changes to Commerce Blocks are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/), and this project adheres to [Semantic Versioning](https://semver.org/).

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
