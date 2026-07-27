<?php
/**
 * Filters bar partial (category, tag, price, on-sale, search).
 *
 * Override in your theme: yourtheme/commerce-blocks/filters-bar.php
 *
 * @var \WP_Term[] $cb_categories Product categories.
 * @var \WP_Term[] $cb_tags       Product tags.
 *
 * @package CommerceBlocks
 */

defined( 'ABSPATH' ) || exit;

$cb_categories = isset( $cb_categories ) && is_array( $cb_categories ) ? $cb_categories : array();
$cb_tags       = isset( $cb_tags ) && is_array( $cb_tags ) ? $cb_tags : array();
?>
<div class="cb-filters-bar" role="search" aria-label="<?php esc_attr_e( 'Product filters', 'commerce-blocks' ); ?>">
	<?php if ( ! empty( $cb_categories ) ) : ?>
		<div class="cb-filters-bar__field">
			<label for="cb-filter-category"><?php esc_html_e( 'Category', 'commerce-blocks' ); ?></label>
			<select id="cb-filter-category" name="category" data-wp-on--change="actions.onFilterChange">
				<option value=""><?php esc_html_e( 'All categories', 'commerce-blocks' ); ?></option>
				<?php foreach ( $cb_categories as $cb_category ) : ?>
					<option value="<?php echo esc_attr( (string) $cb_category->term_id ); ?>"><?php echo esc_html( $cb_category->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $cb_tags ) ) : ?>
		<div class="cb-filters-bar__field">
			<label for="cb-filter-tag"><?php esc_html_e( 'Tag', 'commerce-blocks' ); ?></label>
			<select id="cb-filter-tag" name="tag" data-wp-on--change="actions.onFilterChange">
				<option value=""><?php esc_html_e( 'All tags', 'commerce-blocks' ); ?></option>
				<?php foreach ( $cb_tags as $cb_tag ) : ?>
					<option value="<?php echo esc_attr( (string) $cb_tag->term_id ); ?>"><?php echo esc_html( $cb_tag->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	<?php endif; ?>

	<div class="cb-filters-bar__field cb-filters-bar__field--price">
		<label for="cb-filter-min-price"><?php esc_html_e( 'Min price', 'commerce-blocks' ); ?></label>
		<input type="number" id="cb-filter-min-price" name="minPrice" min="0" step="any" inputmode="decimal" data-wp-on--input="actions.onFilterInput" />
	</div>

	<div class="cb-filters-bar__field cb-filters-bar__field--price">
		<label for="cb-filter-max-price"><?php esc_html_e( 'Max price', 'commerce-blocks' ); ?></label>
		<input type="number" id="cb-filter-max-price" name="maxPrice" min="0" step="any" inputmode="decimal" data-wp-on--input="actions.onFilterInput" />
	</div>

	<div class="cb-filters-bar__field cb-filters-bar__field--checkbox">
		<label for="cb-filter-on-sale">
			<input type="checkbox" id="cb-filter-on-sale" name="onSale" value="1" data-wp-on--change="actions.onFilterChange" />
			<?php esc_html_e( 'On sale only', 'commerce-blocks' ); ?>
		</label>
	</div>

	<div class="cb-filters-bar__field cb-filters-bar__field--search">
		<label for="cb-filter-search"><?php esc_html_e( 'Search', 'commerce-blocks' ); ?></label>
		<input type="search" id="cb-filter-search" name="search" placeholder="<?php esc_attr_e( 'Search products…', 'commerce-blocks' ); ?>" data-wp-on--input="actions.onFilterInput" />
	</div>
</div>
