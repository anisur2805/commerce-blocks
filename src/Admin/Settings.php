<?php

namespace CommerceBlocks\Admin;

class Settings {
	private static ?self $instance = null;

	private string $option_key = 'commerce_blocks_settings';

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
	}

	public function register_settings(): void {
		register_setting(
			'commerce_blocks_settings',
			$this->option_key,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);
	}

	public function sanitize_settings( array $input ): array {
		$sanitized = array();
		if ( isset( $input['delete_data_on_uninstall'] ) ) {
			$sanitized['delete_data_on_uninstall'] = (bool) $input['delete_data_on_uninstall'];
		}
		if ( isset( $input['wishlist_page_id'] ) ) {
			$sanitized['wishlist_page_id'] = absint( $input['wishlist_page_id'] );
		}
		return $sanitized;
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Returned when the key was never saved.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$settings = get_option( $this->option_key, array() );

		return is_array( $settings ) && array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Write one setting, leaving the rest of the option untouched.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value to store.
	 */
	public function set( string $key, $value ): void {
		$settings = get_option( $this->option_key, array() );
		$settings = is_array( $settings ) ? $settings : array();

		$settings[ $key ] = $value;

		update_option( $this->option_key, $settings );
	}

	public function add_settings_page(): void {
		add_options_page(
			__( 'Commerce Blocks Settings', 'commerce-blocks' ),
			__( 'Commerce Blocks', 'commerce-blocks' ),
			'manage_options',
			'commerce-blocks-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function render_settings_page(): void {
		$settings = get_option( $this->option_key, array() );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'commerce_blocks_settings' );
				do_settings_sections( 'commerce-blocks-settings' );
				?>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Wishlist Page', 'commerce-blocks' ); ?></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => esc_attr( $this->option_key . '[wishlist_page_id]' ),
									'id'                => 'commerce-blocks-wishlist-page',
									'selected'          => absint( $settings['wishlist_page_id'] ?? 0 ),
									'show_option_none'  => esc_html__( '— No wishlist page —', 'commerce-blocks' ),
									'option_none_value' => '0',
								)
							);
							?>
							<p class="description">
								<?php esc_html_e( 'The page shoppers land on from the "Wishlist" link above a product grid. It should contain a Product Grid block with the Wishlist query type.', 'commerce-blocks' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Delete Data on Uninstall', 'commerce-blocks' ); ?></th>
						<td>
							<label>
								<input type="checkbox"
									name="<?php echo esc_attr( $this->option_key ); ?>[delete_data_on_uninstall]"
									value="1"
									<?php checked( $settings['delete_data_on_uninstall'] ?? false ); ?>
								/>
								<?php esc_html_e( 'Completely remove all plugin data when the plugin is deleted.', 'commerce-blocks' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public function is_delete_data_on_uninstall(): bool {
		$settings = get_option( $this->option_key, array() );
		return ! empty( $settings['delete_data_on_uninstall'] );
	}
}
