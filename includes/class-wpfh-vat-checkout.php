<?php
/**
 * WooCommerce Checkout, HPOS Order Meta, Emails & Invoice integration (Free Core).
 *
 * @package ForgeHub_VAT_Validator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_VAT_Checkout
 */
class WPFH_VAT_Checkout {

	/**
	 * Order meta key for VAT / Tax Number.
	 */
	const META_VAT_NUMBER = '_wpfh_vat_number';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_VAT_Checkout|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_VAT_Checkout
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
		$settings = WPFH_VAT_Settings::get_all();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		add_filter( 'woocommerce_checkout_fields', array( $this, 'add_checkout_field' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_order_meta' ), 10, 2 );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_required_field' ) );

		if ( ! empty( $settings['show_in_admin_order'] ) ) {
			add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'render_admin_order_meta' ) );
		}

		if ( ! empty( $settings['show_in_emails'] ) ) {
			add_action( 'woocommerce_email_customer_details', array( $this, 'render_email_meta' ), 25, 4 );
		}

		if ( ! empty( $settings['show_in_order_details'] ) ) {
			add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'render_order_details_meta' ) );
			add_action( 'wpo_wcpdf_after_billing_address', array( $this, 'render_invoice_meta' ), 10, 2 );
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_assets' ) );
	}

	/**
	 * Register the VAT / Tax Number billing field on WooCommerce checkout.
	 *
	 * @param array $fields Checkout fields array.
	 * @return array
	 */
	public function add_checkout_field( $fields ) {
		$settings = WPFH_VAT_Settings::get_all();

		$fields['billing']['billing_wpfh_vat_number'] = array(
			'type'        => 'text',
			'label'       => $settings['field_label'],
			'placeholder' => $settings['field_placeholder'],
			'description' => $settings['field_description'],
			'required'    => ! empty( $settings['field_required'] ),
			'class'       => array( 'form-row-wide', 'wpfh-vat-field-row' ),
			'clear'       => true,
			'priority'    => (int) $settings['field_priority'],
			'maxlength'   => 32,
		);

		return $fields;
	}

	/**
	 * Enqueue minimal frontend CSS on checkout.
	 *
	 * @return void
	 */
	public function enqueue_checkout_assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$css_path = WPFH_VAT_PATH . 'assets/css/checkout.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_VAT_VERSION;
		wp_enqueue_style( 'wpfh-vat-checkout', WPFH_VAT_URL . 'assets/css/checkout.css', array(), $css_ver );
	}

	/**
	 * Validate required VAT field during checkout processing.
	 *
	 * @return void
	 */
	public function validate_required_field() {
		$settings = WPFH_VAT_Settings::get_all();
		if ( empty( $settings['field_required'] ) ) {
			return;
		}
		// Nonce is already verified by WooCommerce core before woocommerce_checkout_process fires.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = isset( $_POST['billing_wpfh_vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_wpfh_vat_number'] ) ) : '';
		if ( '' === WPFH_VAT_Settings::normalize_vat_number( $raw ) ) {
			/* translators: %s: VAT field label */
			wc_add_notice( sprintf( __( '%s is a required field.', 'forgehub-vat-validator' ), esc_html( $settings['field_label'] ) ), 'error' );
		}
	}

	/**
	 * Save normalized VAT number into HPOS-compatible order meta.
	 *
	 * @param WC_Order $order Order object.
	 * @param array    $data  Posted checkout data.
	 * @return void
	 */
	public function save_order_meta( $order, $data ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return;
		}

		$raw = '';
		if ( is_array( $data ) && isset( $data['billing_wpfh_vat_number'] ) ) {
			$raw = (string) $data['billing_wpfh_vat_number'];
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw = isset( $_POST['billing_wpfh_vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_wpfh_vat_number'] ) ) : '';
		}

		$vat = WPFH_VAT_Settings::normalize_vat_number( $raw );
		if ( '' === $vat ) {
			return;
		}

		$order->update_meta_data( self::META_VAT_NUMBER, $vat );

		/**
		 * Fires after the VAT / Tax Number is saved on an order.
		 *
		 * @param WC_Order $order WooCommerce order.
		 * @param string   $vat   Normalized VAT number.
		 */
		do_action( 'wpfh_vat_after_save_order_meta', $order, $vat );

		$nudge = WPFH_VAT_Validator::get_instance()->get_review_nudge();
		if ( $nudge ) {
			$nudge->record_success();
		}
	}

	/**
	 * Display VAT / Tax Number in wp-admin Order Edit screen (HPOS safe).
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public function render_admin_order_meta( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return;
		}
		$vat = (string) $order->get_meta( self::META_VAT_NUMBER );
		if ( '' === $vat ) {
			return;
		}

		$settings   = WPFH_VAT_Settings::get_all();
		$vies_valid = $order->get_meta( '_wpfh_vat_vies_valid' );
		$vies_name  = (string) $order->get_meta( '_wpfh_vat_vies_company' );
		$exempt     = $order->get_meta( '_wpfh_vat_exempt_applied' );
		?>
		<div class="wpfh-vat-admin-order-meta" style="margin-top:10px;padding:8px 10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:4px;">
			<p style="margin:0;">
				<strong><?php echo esc_html( $settings['field_label'] ); ?>:</strong>
				<code><?php echo esc_html( $vat ); ?></code>
				<?php if ( 'yes' === $vies_valid ) : ?>
					<span style="display:inline-block;margin-left:6px;padding:1px 6px;background:#dcfce7;color:#166534;border-radius:3px;font-size:11px;font-weight:600;"><?php esc_html_e( 'VIES Valid', 'forgehub-vat-validator' ); ?></span>
				<?php elseif ( 'no' === $vies_valid ) : ?>
					<span style="display:inline-block;margin-left:6px;padding:1px 6px;background:#fee2e2;color:#991b1b;border-radius:3px;font-size:11px;font-weight:600;"><?php esc_html_e( 'VIES Invalid', 'forgehub-vat-validator' ); ?></span>
				<?php endif; ?>
				<?php if ( 'yes' === $exempt ) : ?>
					<span style="display:inline-block;margin-left:4px;padding:1px 6px;background:#e0f2fe;color:#075985;border-radius:3px;font-size:11px;font-weight:600;"><?php esc_html_e( 'VAT Exempt', 'forgehub-vat-validator' ); ?></span>
				<?php endif; ?>
			</p>
			<?php if ( '' !== $vies_name ) : ?>
				<p style="margin:4px 0 0;font-size:12px;color:#475569;">
					<?php
					/* translators: %s: VIES registered company name */
					echo esc_html( sprintf( __( 'VIES Company: %s', 'forgehub-vat-validator' ), $vies_name ) );
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Display VAT / Tax Number in WooCommerce order emails.
	 *
	 * @param WC_Order $order         Order object.
	 * @param bool     $sent_to_admin Whether email is sent to admin.
	 * @param bool     $plain_text    Whether email is plain text.
	 * @param object   $email         Email object.
	 * @return void
	 */
	public function render_email_meta( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return;
		}
		$vat = (string) $order->get_meta( self::META_VAT_NUMBER );
		if ( '' === $vat ) {
			return;
		}

		$settings = WPFH_VAT_Settings::get_all();
		if ( $plain_text ) {
			echo "\n" . esc_html( $settings['field_label'] ) . ': ' . esc_html( $vat ) . "\n";
		} else {
			printf(
				'<p style="margin:8px 0 14px;"><strong>%s:</strong> %s</p>',
				esc_html( $settings['field_label'] ),
				esc_html( $vat )
			);
		}
	}

	/**
	 * Display VAT / Tax Number on Thank You & My Account order details pages.
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public function render_order_details_meta( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return;
		}
		$vat = (string) $order->get_meta( self::META_VAT_NUMBER );
		if ( '' === $vat ) {
			return;
		}

		$settings = WPFH_VAT_Settings::get_all();
		printf(
			'<p class="wpfh-vat-order-detail"><strong>%s:</strong> <span>%s</span></p>',
			esc_html( $settings['field_label'] ),
			esc_html( $vat )
		);
	}

	/**
	 * Display VAT / Tax Number on compatible PDF invoices (WCPDF hook).
	 *
	 * @param string   $document_type Invoice document type.
	 * @param WC_Order $order         Order object.
	 * @return void
	 */
	public function render_invoice_meta( $document_type, $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return;
		}
		$vat = (string) $order->get_meta( self::META_VAT_NUMBER );
		if ( '' === $vat ) {
			return;
		}
		$settings = WPFH_VAT_Settings::get_all();
		printf(
			'<div class="wpfh-vat-invoice-line"><strong>%s:</strong> %s</div>',
			esc_html( $settings['field_label'] ),
			esc_html( $vat )
		);
	}
}
