#!/usr/bin/env bash
#
# Build a distributable copy of the plugin containing only the files that
# should ship to WordPress.org.
#
# The source repo deliberately carries dev tooling (eslint/stylelint/phpcs
# configs, tests, planning notes). Plugin Check flags every one of those as an
# error, because it assumes it is looking at a distributable. Rather than strip
# tooling out of the repo, we build a clean tree here and check that instead.
#
# Usage:  ./bin/build-dist.sh [output-dir]
# Default output: dist/commerce-blocks
#
set -euo pipefail

PLUGIN_SLUG="commerce-blocks"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT_ROOT="${1:-$ROOT_DIR/dist}"
DEST="$OUT_ROOT/$PLUGIN_SLUG"

cd "$ROOT_DIR"

if [[ ! -f .distignore ]]; then
	echo "error: .distignore not found in $ROOT_DIR" >&2
	exit 1
fi

# The block is registered from build/product-grid/block.json, so a missing
# build directory would produce a silently inert plugin.
if [[ ! -f build/product-grid/block.json ]]; then
	echo "error: build/ is missing or stale. Run 'npm run build' first." >&2
	exit 1
fi

echo "==> Cleaning $DEST"
rm -rf "$DEST"
mkdir -p "$DEST"

# Translate .distignore into rsync --exclude patterns. Blank lines and
# comments are skipped; everything else is passed through verbatim, which
# matches rsync's gitignore-like pattern syntax closely enough for our rules.
EXCLUDES=()
while IFS= read -r line || [[ -n "$line" ]]; do
	line="${line%"${line##*[![:space:]]}"}"   # rstrip
	[[ -z "$line" || "$line" == \#* ]] && continue
	EXCLUDES+=( --exclude="$line" )
done < .distignore

echo "==> Copying tree (${#EXCLUDES[@]} exclude patterns)"
rsync -a "${EXCLUDES[@]}" ./ "$DEST/"

# vendor/ holds the PSR-4 autoloader. Dev dependencies (phpcs, phpstan,
# phpunit) must not ship, so regenerate it production-only into the dist tree
# instead of copying whatever the developer happens to have installed.
if [[ -f composer.json ]]; then
	echo "==> Installing production Composer dependencies"
	rm -rf "$DEST/vendor"
	composer install \
		--working-dir="$DEST" \
		--no-dev \
		--optimize-autoloader \
		--no-interaction \
		--quiet
	# composer.json stays: Plugin Check flags a shipped vendor/ directory whose
	# composer.json is missing. The lock file is a build input, so it goes.
	rm -f "$DEST/composer.lock"
fi

echo "==> Done: $DEST"
echo
echo "Verify with:"
echo "  wp plugin check $DEST"
