<?php
/**
 * Admin Settings Page for ForgeHub VAT & Tax Number Validator.
 *
 * @package ForgeHub_VAT_Validator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_VAT_Admin
 */
class WPFH_VAT_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_VAT_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_VAT_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register Settings submenu page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'VAT & Tax Number Validator', 'forgehub-vat-validator' ),
			__( 'VAT Validator', 'forgehub-vat-validator' ),
			'manage_options',
			'forgehub-vat-validator',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register WordPress settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_vat_settings_group',
			WPFH_VAT_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_VAT_Settings', 'sanitize' ),
				'default'           => WPFH_VAT_Settings::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin stylesheet on plugin settings screen.
	 *
	 * @param string $hook Current admin hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_forgehub-vat-validator' !== $hook ) {
			return;
		}
		$css_path = WPFH_VAT_PATH . 'assets/css/admin.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_VAT_VERSION;
		wp_enqueue_style( 'wpfh-vat-admin', WPFH_VAT_URL . 'assets/css/admin.css', array(), $css_ver );
	}

	/**
	 * Render the Settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = WPFH_VAT_Settings::get_all();
		$is_pro   = wpfh_vat_is_pro();
		$wc_ready = class_exists( 'WooCommerce' );
		?>
		<div class="wrap wpfh-vat-wrap">
			<div class="wpfh-vat-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub VAT & Tax Number Validator', 'forgehub-vat-validator' ); ?></h1>
					<p class="wpfh-vat-subtitle">
						<?php esc_html_e( 'Collect VAT / Tax Numbers on WooCommerce checkout, store them in HPOS-compatible order meta, and display them in order emails and invoices.', 'forgehub-vat-validator' ); ?>
					</p>
				</div>
				<span class="wpfh-vat-badge <?php echo $is_pro ? 'is-pro' : 'is-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-vat-validator' ) : esc_html__( 'Free Edition', 'forgehub-vat-validator' ); ?>
				</span>
			</div>

			<?php if ( ! $wc_ready ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'WooCommerce is not active. Activate WooCommerce to display the VAT / Tax Number field on checkout.', 'forgehub-vat-validator' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php" class="wpfh-vat-form">
				<?php settings_fields( 'wpfh_vat_settings_group' ); ?>

				<div class="wpfh-vat-card">
					<h2><?php esc_html_e( 'Checkout Field Settings', 'forgehub-vat-validator' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable Checkout Field', 'forgehub-vat-validator' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( 1, (int) $settings['enabled'] ); ?> />
									<?php esc_html_e( 'Show the VAT / Tax Number input field on WooCommerce checkout', 'forgehub-vat-validator' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_vat_field_label"><?php esc_html_e( 'Field Label', 'forgehub-vat-validator' ); ?></label></th>
							<td>
								<input type="text" id="wpfh_vat_field_label" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[field_label]" value="<?php echo esc_attr( $settings['field_label'] ); ?>" class="regular-text" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_vat_field_placeholder"><?php esc_html_e( 'Placeholder', 'forgehub-vat-validator' ); ?></label></th>
							<td>
								<input type="text" id="wpfh_vat_field_placeholder" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[field_placeholder]" value="<?php echo esc_attr( $settings['field_placeholder'] ); ?>" class="regular-text" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_vat_field_description"><?php esc_html_e( 'Helper Description', 'forgehub-vat-validator' ); ?></label></th>
							<td>
								<input type="text" id="wpfh_vat_field_description" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[field_description]" value="<?php echo esc_attr( $settings['field_description'] ); ?>" class="large-text" />
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Required Field', 'forgehub-vat-validator' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[field_required]" value="1" <?php checked( 1, (int) $settings['field_required'] ); ?> />
									<?php esc_html_e( 'Require customers to enter a VAT / Tax Number to place an order', 'forgehub-vat-validator' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wpfh_vat_field_priority"><?php esc_html_e( 'Field Priority', 'forgehub-vat-validator' ); ?></label></th>
							<td>
								<input type="number" id="wpfh_vat_field_priority" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[field_priority]" value="<?php echo esc_attr( (int) $settings['field_priority'] ); ?>" min="10" max="999" class="small-text" />
								<p class="description"><?php esc_html_e( 'Controls where the VAT field appears in the billing form (default: 120, right after email/phone).', 'forgehub-vat-validator' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="wpfh-vat-card">
					<h2><?php esc_html_e( 'Order Meta, Emails & Invoices (HPOS Compatible)', 'forgehub-vat-validator' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Display Locations', 'forgehub-vat-validator' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:8px;">
									<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[show_in_emails]" value="1" <?php checked( 1, (int) $settings['show_in_emails'] ); ?> />
									<?php esc_html_e( 'Include VAT / Tax Number in WooCommerce order emails', 'forgehub-vat-validator' ); ?>
								</label>
								<label style="display:block;margin-bottom:8px;">
									<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[show_in_order_details]" value="1" <?php checked( 1, (int) $settings['show_in_order_details'] ); ?> />
									<?php esc_html_e( 'Show on Thank You page, My Account order details, and PDF invoices', 'forgehub-vat-validator' ); ?>
								</label>
								<label style="display:block;">
									<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[show_in_admin_order]" value="1" <?php checked( 1, (int) $settings['show_in_admin_order'] ); ?> />
									<?php esc_html_e( 'Display VAT / Tax Number badge in wp-admin Order Edit screen', 'forgehub-vat-validator' ); ?>
								</label>
							</td>
						</tr>
					</table>
				</div>

				<?php
				/**
				 * Hook for Pro edition settings (EU VIES live validation & automatic VAT exemption).
				 *
				 * @param array $settings Current settings.
				 */
				do_action( 'wpfh_vat_render_pro_settings', $settings );
				?>

				<?php submit_button( __( 'Save Settings', 'forgehub-vat-validator' ) ); ?>
			</form>

			<?php
			/**
			 * Hook for Pro edition live VIES tester panel.
			 */
			do_action( 'wpfh_vat_render_pro_tools' );
			?>

			<div class="wpfh-vat-footer">
				<span>
					<?php
					/* translators: %s: plugin version */
					echo esc_html( sprintf( __( 'ForgeHub VAT & Tax Number Validator v%s', 'forgehub-vat-validator' ), WPFH_VAT_VERSION ) );
					?>
				</span>
				<?php if ( ! $is_pro ) : ?>
					<span class="wpfh-vat-sep">•</span>
					<a href="<?php echo esc_url( wpfh_vat_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Priority Support & Pro (EU VIES Live Validation & Auto VAT Exemption)', 'forgehub-vat-validator' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
