<?php
/**
 * Plugin Name:       ForgeHub VAT & Tax Number Validator
 * Plugin URI:        https://wpforgehub.com/product/vat-validator/
 * Description:       Add a VAT / Tax Number field to WooCommerce checkout with HPOS order meta and email/invoice display, plus Pro live EU VIES REST/SOAP validation and automatic VAT exemption.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-vat-validator
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_VAT_VERSION', '1.0.0' );
define( 'WPFH_VAT_FILE', __FILE__ );
define( 'WPFH_VAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_VAT_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_vat_fs' ) ) {
	function wpfh_vat_fs() {
		global $wpfh_vat_fs;

		if ( ! isset( $wpfh_vat_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_vat_fs_config',
				array(
					'id'         => get_option( 'wpfh_vat_fs_id', '' ),
					'public_key' => get_option( 'wpfh_vat_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_VAT_FORCE_PRO' ) && WPFH_VAT_FORCE_PRO;
			$fs_path   = WPFH_VAT_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_vat_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-vat-validator',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-vat-validator',
							'first-path' => 'options-general.php?page=forgehub-vat-validator',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_vat_fs->add_action( 'after_uninstall', 'wpfh_vat_uninstall_cleanup' );
			} else {
				$wpfh_vat_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-vat-validator', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-vat-validator', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/vat-validator/#pricing';
					}
				};
			}
		}

		return $wpfh_vat_fs;
	}

	wpfh_vat_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_vat_uninstall_cleanup() {
	delete_option( 'wpfh_vat_settings' );
	delete_option( 'wpfh_vat_review_nudge' );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_vat_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/vat-validator/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_vat_fs' ) ) {
		$url = wpfh_vat_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_vat_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_VAT_PATH . 'includes/pro/class-wpfh-vat-pro.php' )
		&& function_exists( 'wpfh_vat_fs' )
		&& wpfh_vat_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Declare WooCommerce HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPFH_VAT_FILE, true );
		}
	}
);

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_VAT_Validator {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_VAT_Validator|null
	 */
	private static $instance = null;

	/**
	 * Review nudge instance.
	 *
	 * @var WPFH_Review_Nudge|null
	 */
	private $review_nudge = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_VAT_Validator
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
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_VAT_FILE ), array( $this, 'action_links' ) );
		register_activation_hook( WPFH_VAT_FILE, array( $this, 'on_activate' ) );
	}

	/**
	 * Initialize default options on first activation.
	 *
	 * @return void
	 */
	public function on_activate() {
		require_once WPFH_VAT_PATH . 'includes/class-wpfh-vat-settings.php';
		if ( false === get_option( WPFH_VAT_Settings::OPTION_NAME, false ) ) {
			add_option( WPFH_VAT_Settings::OPTION_NAME, WPFH_VAT_Settings::get_defaults() );
		}
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_VAT_PATH . 'includes/class-wpfh-review-nudge.php';
		require_once WPFH_VAT_PATH . 'includes/class-wpfh-vat-settings.php';
		require_once WPFH_VAT_PATH . 'includes/class-wpfh-vat-admin.php';
		require_once WPFH_VAT_PATH . 'includes/class-wpfh-vat-checkout.php';

		$this->review_nudge = new WPFH_Review_Nudge(
			array(
				'plugin_slug'   => 'forgehub-vat-validator',
				'plugin_name'   => 'ForgeHub VAT & Tax Number Validator',
				'option_prefix' => 'wpfh_vat',
				'github_url'    => 'https://github.com/WpForgeHub/forgehub-vat-validator',
				'min_actions'   => 5,
				'min_days'      => 7,
				'trigger_mode'  => 'or',
				'screens'       => array( 'settings_page_forgehub-vat-validator' ),
			)
		);
		$this->review_nudge->register();

		WPFH_VAT_Admin::get_instance();

		if ( class_exists( 'WooCommerce' ) ) {
			WPFH_VAT_Checkout::get_instance();

			// <wpfh-pro-only>
			if ( wpfh_vat_is_pro() ) {
				$pro_file = WPFH_VAT_PATH . 'includes/pro/class-wpfh-vat-pro.php';
				if ( file_exists( $pro_file ) ) {
					require_once $pro_file;
					WPFH_VAT_Pro::get_instance();
				}
			}
			// </wpfh-pro-only>
		}
	}

	/**
	 * Return review nudge instance.
	 *
	 * @return WPFH_Review_Nudge|null
	 */
	public function get_review_nudge() {
		return $this->review_nudge;
	}

	/**
	 * Add Settings and calm Priority Support & Pro links on Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url  = admin_url( 'options-general.php?page=forgehub-vat-validator' );
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Settings', 'forgehub-vat-validator' )
		);
		array_unshift( $links, $settings_link );

		if ( ! wpfh_vat_is_pro() ) {
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( wpfh_vat_get_upgrade_url() ),
				esc_html__( 'Priority Support & Pro', 'forgehub-vat-validator' )
			);
		}

		return $links;
	}
}

WPFH_VAT_Validator::get_instance();
