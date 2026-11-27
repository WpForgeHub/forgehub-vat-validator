<?php
/**
 * Pro Module: Live EU VIES REST/SOAP Validation & Automatic WooCommerce VAT Exemption.
 *
 * @package ForgeHub_VAT_Validator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_VAT_Pro
 */
class WPFH_VAT_Pro {

	/**
	 * Official EU VIES REST API endpoint.
	 */
	const VIES_REST_URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

	/**
	 * Official EU VIES SOAP fallback endpoint.
	 */
	const VIES_SOAP_URL = 'https://ec.europa.eu/taxation_customs/vies/services/checkVatService';

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_VAT_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_VAT_Pro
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
		add_action( 'wpfh_vat_render_pro_settings', array( $this, 'render_pro_settings' ) );
		add_action( 'wpfh_vat_render_pro_tools', array( $this, 'render_vies_tester' ) );

		add_action( 'wp_ajax_wpfh_vat_validate', array( $this, 'ajax_validate_vat' ) );
		add_action( 'wp_ajax_nopriv_wpfh_vat_validate', array( $this, 'ajax_validate_vat' ) );
		add_action( 'wp_ajax_wpfh_vat_admin_test', array( $this, 'ajax_admin_test_vies' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_pro_checkout_js' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_pro_admin_js' ), 20 );

		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'handle_checkout_update_order_review' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'handle_checkout_process' ), 20 );
		add_action( 'wpfh_vat_after_save_order_meta', array( $this, 'save_vies_order_meta' ), 10, 2 );
	}

	/**
	 * Enqueue live checkout VIES validation script.
	 *
	 * @return void
	 */
	public function enqueue_pro_checkout_js() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$settings = WPFH_VAT_Settings::get_all();
		if ( empty( $settings['enabled'] ) || empty( $settings['enable_vies_validation'] ) ) {
			return;
		}

		$js_path = WPFH_VAT_PATH . 'assets/js/checkout.js';
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_VAT_VERSION;
		wp_enqueue_script( 'wpfh-vat-checkout', WPFH_VAT_URL . 'assets/js/checkout.js', array( 'jquery' ), $js_ver, true );
		wp_localize_script(
			'wpfh-vat-checkout',
			'wpfhVatPro',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wpfh_vat_validate_nonce' ),
				'i18n'    => array(
					'checking' => __( 'Validating VAT number with EU VIES...', 'forgehub-vat-validator' ),
					'valid'    => __( 'Valid EU VAT number', 'forgehub-vat-validator' ),
					'exempt'   => __( 'VAT exemption applied (Reverse Charge).', 'forgehub-vat-validator' ),
					'invalid'  => __( 'Invalid VAT number according to EU VIES.', 'forgehub-vat-validator' ),
					'error'    => __( 'Could not reach EU VIES right now. Standard tax rules apply.', 'forgehub-vat-validator' ),
				),
			)
		);
	}

	/**
	 * Enqueue admin JS for the live VIES tester tool.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public function enqueue_pro_admin_js( $hook ) {
		if ( 'settings_page_forgehub-vat-validator' !== $hook ) {
			return;
		}
		$js_path = WPFH_VAT_PATH . 'assets/js/admin-vies.js';
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_VAT_VERSION;
		wp_enqueue_script( 'wpfh-vat-admin-vies', WPFH_VAT_URL . 'assets/js/admin-vies.js', array(), $js_ver, true );
		wp_localize_script(
			'wpfh-vat-admin-vies',
			'wpfhVatAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wpfh_vat_admin_test_nonce' ),
				'i18n'    => array(
					'checking' => __( 'Querying EU VIES...', 'forgehub-vat-validator' ),
					'empty'    => __( 'Enter a VAT number with 2-letter EU country prefix (e.g. DE123456789).', 'forgehub-vat-validator' ),
				),
			)
		);
	}

	/**
	 * Render Pro EU VIES settings section on the Settings page.
	 *
	 * @param array $settings Current plugin settings.
	 * @return void
	 */
	public function render_pro_settings( $settings ) {
		$base = function_exists( 'wc_get_base_location' ) ? wc_get_base_location() : array( 'country' => '' );
		?>
		<div class="wpfh-vat-card wpfh-vat-pro-card">
			<h2><?php esc_html_e( 'EU VIES Live Validation & Automatic VAT Exemption (Pro)', 'forgehub-vat-validator' ); ?></h2>
			<p class="description">
				<?php
				/* translators: %s: WooCommerce store base country code */
				echo esc_html( sprintf( __( 'Store base country detected: %s. Cross-border EU B2B orders with a VIES-verified VAT number automatically receive 0%% VAT via WooCommerce reverse charge.', 'forgehub-vat-validator' ), ! empty( $base['country'] ) ? $base['country'] : 'N/A' ) );
				?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Live EU VIES Validation', 'forgehub-vat-validator' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[enable_vies_validation]" value="1" <?php checked( 1, (int) $settings['enable_vies_validation'] ); ?> />
							<?php esc_html_e( 'Validate entered EU VAT numbers in real time via European Commission VIES REST API (with automatic SOAP fallback)', 'forgehub-vat-validator' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Auto VAT Exemption', 'forgehub-vat-validator' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[auto_vat_exempt]" value="1" <?php checked( 1, (int) $settings['auto_vat_exempt'] ); ?> />
							<?php esc_html_e( 'Automatically call set_is_vat_exempt(true) for valid EU VAT numbers outside the store base country', 'forgehub-vat-validator' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Domestic VAT Exemption', 'forgehub-vat-validator' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[exempt_same_country]" value="1" <?php checked( 1, (int) $settings['exempt_same_country'] ); ?> />
							<?php esc_html_e( 'Also exempt valid VAT numbers from the same country as the store (disabled by default for standard EU reverse charge)', 'forgehub-vat-validator' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpfh_vat_invalid_behavior"><?php esc_html_e( 'Invalid VAT Number Handling', 'forgehub-vat-validator' ); ?></label></th>
					<td>
						<select id="wpfh_vat_invalid_behavior" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[invalid_vat_behavior]">
							<option value="warn" <?php selected( 'warn', $settings['invalid_vat_behavior'] ); ?>><?php esc_html_e( 'Show warning and keep standard VAT charged', 'forgehub-vat-validator' ); ?></option>
							<option value="block" <?php selected( 'block', $settings['invalid_vat_behavior'] ); ?>><?php esc_html_e( 'Block checkout with a validation error notice', 'forgehub-vat-validator' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpfh_vat_vies_unavailable"><?php esc_html_e( 'If VIES Service Is Unavailable', 'forgehub-vat-validator' ); ?></label></th>
					<td>
						<select id="wpfh_vat_vies_unavailable" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[vies_unavailable_action]">
							<option value="allow_taxed" <?php selected( 'allow_taxed', $settings['vies_unavailable_action'] ); ?>><?php esc_html_e( 'Allow checkout with standard VAT charged (recommended)', 'forgehub-vat-validator' ); ?></option>
							<option value="block" <?php selected( 'block', $settings['vies_unavailable_action'] ); ?>><?php esc_html_e( 'Block checkout until VIES responds', 'forgehub-vat-validator' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpfh_vat_cache_hours"><?php esc_html_e( 'VIES Result Cache (Hours)', 'forgehub-vat-validator' ); ?></label></th>
					<td>
						<input type="number" id="wpfh_vat_cache_hours" name="<?php echo esc_attr( WPFH_VAT_Settings::OPTION_NAME ); ?>[vies_cache_hours]" value="<?php echo esc_attr( (int) $settings['vies_cache_hours'] ); ?>" min="1" max="168" class="small-text" />
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render Live VIES Tester card in admin settings.
	 *
	 * @return void
	 */
	public function render_vies_tester() {
		?>
		<div class="wpfh-vat-card" id="wpfh-vat-vies-tester">
			<h2><?php esc_html_e( 'Live EU VIES Validator Tester (Pro)', 'forgehub-vat-validator' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Test any EU VAT number directly against the official European Commission VIES REST / SOAP API.', 'forgehub-vat-validator' ); ?></p>
			<div class="wpfh-vat-tester-row">
				<input type="text" id="wpfh-vat-test-input" class="regular-text" placeholder="e.g. IE6388047V or DE123456789" />
				<button type="button" id="wpfh-vat-test-btn" class="button button-secondary"><?php esc_html_e( 'Validate with VIES', 'forgehub-vat-validator' ); ?></button>
			</div>
			<div id="wpfh-vat-test-result" class="wpfh-vat-test-result" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * Parse a VAT string into EU country code and number body.
	 *
	 * @param string $vat_number      Normalized VAT number.
	 * @param string $fallback_country Optional billing country ISO-2.
	 * @return array{country:string,number:string}
	 */
	public static function split_vat_number( $vat_number, $fallback_country = '' ) {
		$vat     = WPFH_VAT_Settings::normalize_vat_number( $vat_number );
		$country = strtoupper( sanitize_text_field( (string) $fallback_country ) );

		if ( preg_match( '/^([A-Z]{2})([A-Z0-9]{2,20})$/', $vat, $matches ) ) {
			$prefix = $matches[1];
			if ( in_array( $prefix, WPFH_VAT_Settings::get_eu_countries(), true ) ) {
				$country = $prefix;
				$vat     = $matches[2];
			}
		}

		// Greece uses EL in VIES instead of ISO GR.
		if ( 'GR' === $country ) {
			$country = 'EL';
		}

		return array(
			'country' => $country,
			'number'  => $vat,
		);
	}

	/**
	 * Validate an EU VAT number via VIES REST API with automatic SOAP fallback & transient cache.
	 *
	 * @param string $vat_number       Raw or normalized VAT number.
	 * @param string $fallback_country Billing country ISO-2.
	 * @param bool   $bypass_cache     Whether to bypass transient cache.
	 * @return array
	 */
	public static function validate_vies( $vat_number, $fallback_country = '', $bypass_cache = false ) {
		$parts   = self::split_vat_number( $vat_number, $fallback_country );
		$country = $parts['country'];
		$number  = $parts['number'];

		if ( '' === $country || '' === $number || ! in_array( $country, WPFH_VAT_Settings::get_eu_countries(), true ) ) {
			return array(
				'valid'       => false,
				'unavailable' => false,
				'country'     => $country,
				'number'      => $number,
				'company'     => '',
				'address'     => '',
				'source'      => 'syntax',
				'message'     => __( 'VAT number must include a valid 2-letter EU member state prefix.', 'forgehub-vat-validator' ),
			);
		}

		$cache_key = 'wpfh_vat_vies_' . md5( $country . ':' . $number );
		if ( ! $bypass_cache ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		// 1. Primary: Official EU VIES REST API.
		$result = self::query_vies_rest( $country, $number );

		// 2. Fallback: Official EU VIES SOAP API (no SoapClient extension required).
		if ( ! empty( $result['unavailable'] ) ) {
			$soap_result = self::query_vies_soap( $country, $number );
			if ( empty( $soap_result['unavailable'] ) ) {
				$result = $soap_result;
			}
		}

		if ( empty( $result['unavailable'] ) ) {
			$settings = WPFH_VAT_Settings::get_all();
			$ttl      = max( 1, (int) $settings['vies_cache_hours'] ) * HOUR_IN_SECONDS;
			set_transient( $cache_key, $result, $ttl );
		}

		return $result;
	}

	/**
	 * Query the EU VIES REST API.
	 *
	 * @param string $country Two-letter EU country code.
	 * @param string $number  VAT number without country prefix.
	 * @return array
	 */
	private static function query_vies_rest( $country, $number ) {
		$response = wp_remote_post(
			self::VIES_REST_URL,
			array(
				'timeout' => 12,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'countryCode' => $country,
						'vatNumber'   => $number,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'valid'       => false,
				'unavailable' => true,
				'country'     => $country,
				'number'      => $number,
				'company'     => '',
				'address'     => '',
				'source'      => 'rest',
				'message'     => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) || ! isset( $data['valid'] ) ) {
			return array(
				'valid'       => false,
				'unavailable' => true,
				'country'     => $country,
				'number'      => $number,
				'company'     => '',
				'address'     => '',
				'source'      => 'rest',
				'message'     => __( 'EU VIES REST API returned an unexpected response.', 'forgehub-vat-validator' ),
			);
		}

		$is_valid = (bool) $data['valid'];
		$company  = isset( $data['name'] ) && '---' !== $data['name'] ? sanitize_text_field( (string) $data['name'] ) : '';
		$address  = isset( $data['address'] ) && '---' !== $data['address'] ? sanitize_text_field( (string) $data['address'] ) : '';

		return array(
			'valid'       => $is_valid,
			'unavailable' => false,
			'country'     => $country,
			'number'      => $number,
			'company'     => $company,
			'address'     => $address,
			'source'      => 'rest',
			'message'     => $is_valid
				? __( 'VAT number verified via EU VIES REST API.', 'forgehub-vat-validator' )
				: __( 'VAT number is not registered in EU VIES.', 'forgehub-vat-validator' ),
		);
	}

	/**
	 * Query the EU VIES SOAP API via raw XML HTTP POST (zero SoapClient dependency).
	 *
	 * @param string $country Two-letter EU country code.
	 * @param string $number  VAT number without country prefix.
	 * @return array
	 */
	private static function query_vies_soap( $country, $number ) {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:urn="urn:ec.europa.eu:taxud:vies:services:checkVat:types">'
			. '<soapenv:Header/>'
			. '<soapenv:Body>'
			. '<urn:checkVat>'
			. '<urn:countryCode>' . esc_xml( $country ) . '</urn:countryCode>'
			. '<urn:vatNumber>' . esc_xml( $number ) . '</urn:vatNumber>'
			. '</urn:checkVat>'
			. '</soapenv:Body>'
			. '</soapenv:Envelope>';

		$response = wp_remote_post(
			self::VIES_SOAP_URL,
			array(
				'timeout' => 12,
				'headers' => array(
					'Content-Type' => 'text/xml; charset=utf-8',
					'SOAPAction'   => '',
				),
				'body'    => $xml,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'valid'       => false,
				'unavailable' => true,
				'country'     => $country,
				'number'      => $number,
				'company'     => '',
				'address'     => '',
				'source'      => 'soap',
				'message'     => $response->get_error_message(),
			);
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( ! preg_match( '/<(?:\w+:)?valid>(true|false)<\/(?:\w+:)?valid>/i', $body, $m_valid ) ) {
			return array(
				'valid'       => false,
				'unavailable' => true,
				'country'     => $country,
				'number'      => $number,
				'company'     => '',
				'address'     => '',
				'source'      => 'soap',
				'message'     => __( 'EU VIES SOAP service is temporarily unavailable.', 'forgehub-vat-validator' ),
			);
		}

		$is_valid = ( 'true' === strtolower( $m_valid[1] ) );
		$company  = '';
		$address  = '';
		if ( preg_match( '/<(?:\w+:)?name>(.*?)<\/(?:\w+:)?name>/is', $body, $m_name ) ) {
			$raw_name = html_entity_decode( wp_strip_all_tags( $m_name[1] ), ENT_QUOTES, 'UTF-8' );
			if ( '---' !== trim( $raw_name ) ) {
				$company = sanitize_text_field( $raw_name );
			}
		}
		if ( preg_match( '/<(?:\w+:)?address>(.*?)<\/(?:\w+:)?address>/is', $body, $m_addr ) ) {
			$raw_addr = html_entity_decode( wp_strip_all_tags( $m_addr[1] ), ENT_QUOTES, 'UTF-8' );
			if ( '---' !== trim( $raw_addr ) ) {
				$address = sanitize_text_field( $raw_addr );
			}
		}

		return array(
			'valid'       => $is_valid,
			'unavailable' => false,
			'country'     => $country,
			'number'      => $number,
			'company'     => $company,
			'address'     => $address,
			'source'      => 'soap',
			'message'     => $is_valid
				? __( 'VAT number verified via EU VIES SOAP API.', 'forgehub-vat-validator' )
				: __( 'VAT number is not registered in EU VIES.', 'forgehub-vat-validator' ),
		);
	}

	/**
	 * Determine whether the customer qualifies for VAT exemption and apply it to WC()->customer.
	 *
	 * @param string $vat_number      VAT number.
	 * @param string $billing_country Billing country ISO-2.
	 * @return array{exempt:bool,result:array}
	 */
	public function evaluate_and_apply_exemption( $vat_number, $billing_country ) {
		$settings = WPFH_VAT_Settings::get_all();
		$vat      = WPFH_VAT_Settings::normalize_vat_number( $vat_number );

		if ( '' === $vat || empty( $settings['enable_vies_validation'] ) ) {
			if ( function_exists( 'WC' ) && WC()->customer ) {
				WC()->customer->set_is_vat_exempt( false );
			}
			return array(
				'exempt' => false,
				'result' => array(),
			);
		}

		$result       = self::validate_vies( $vat, $billing_country );
		$base         = function_exists( 'wc_get_base_location' ) ? wc_get_base_location() : array( 'country' => '' );
		$base_country = ! empty( $base['country'] ) ? strtoupper( (string) $base['country'] ) : '';
		if ( 'GR' === $base_country ) {
			$base_country = 'EL';
		}

		$is_eu_cross_border = ! empty( $result['valid'] )
			&& in_array( $result['country'], WPFH_VAT_Settings::get_eu_countries(), true )
			&& ( ! empty( $settings['exempt_same_country'] ) || $result['country'] !== $base_country );

		$should_exempt = ! empty( $settings['auto_vat_exempt'] ) && $is_eu_cross_border;

		if ( function_exists( 'WC' ) && WC()->customer ) {
			WC()->customer->set_is_vat_exempt( $should_exempt );
		}

		return array(
			'exempt' => $should_exempt,
			'result' => $result,
		);
	}

	/**
	 * Handle WooCommerce checkout AJAX update_order_review to toggle VAT exemption live.
	 *
	 * @param string $posted_data Serialized checkout form string.
	 * @return void
	 */
	public function handle_checkout_update_order_review( $posted_data ) {
		$parsed = array();
		parse_str( (string) $posted_data, $parsed );

		$vat     = isset( $parsed['billing_wpfh_vat_number'] ) ? sanitize_text_field( (string) $parsed['billing_wpfh_vat_number'] ) : '';
		$country = isset( $parsed['billing_country'] ) ? sanitize_text_field( (string) $parsed['billing_country'] ) : '';

		$this->evaluate_and_apply_exemption( $vat, $country );
	}

	/**
	 * Validate VAT on checkout submit and show warning/error if invalid.
	 *
	 * @return void
	 */
	public function handle_checkout_process() {
		$settings = WPFH_VAT_Settings::get_all();
		if ( empty( $settings['enable_vies_validation'] ) ) {
			return;
		}

		// Nonce verified by WooCommerce core before woocommerce_checkout_process.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_vat = isset( $_POST['billing_wpfh_vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_wpfh_vat_number'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$country = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '';

		$vat = WPFH_VAT_Settings::normalize_vat_number( $raw_vat );
		if ( '' === $vat ) {
			if ( function_exists( 'WC' ) && WC()->customer ) {
				WC()->customer->set_is_vat_exempt( false );
			}
			return;
		}

		$eval   = $this->evaluate_and_apply_exemption( $vat, $country );
		$result = $eval['result'];

		if ( ! empty( $result['unavailable'] ) ) {
			if ( 'block' === $settings['vies_unavailable_action'] ) {
				wc_add_notice( __( 'EU VIES VAT validation service is currently unavailable. Please try again in a moment.', 'forgehub-vat-validator' ), 'error' );
			}
			return;
		}

		if ( empty( $result['valid'] ) ) {
			if ( 'block' === $settings['invalid_vat_behavior'] ) {
				wc_add_notice( __( 'The VAT number you entered could not be verified by EU VIES. Please check the number or remove it to continue.', 'forgehub-vat-validator' ), 'error' );
			} else {
				wc_add_notice( __( 'Notice: Your VAT number could not be verified by EU VIES, so standard VAT has been applied.', 'forgehub-vat-validator' ), 'notice' );
			}
		}
	}

	/**
	 * Store VIES validation metadata on the HPOS order.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $vat   Normalized VAT number.
	 * @return void
	 */
	public function save_vies_order_meta( $order, $vat ) {
		$settings = WPFH_VAT_Settings::get_all();
		if ( empty( $settings['enable_vies_validation'] ) ) {
			return;
		}

		$country = method_exists( $order, 'get_billing_country' ) ? (string) $order->get_billing_country() : '';
		$eval    = $this->evaluate_and_apply_exemption( $vat, $country );
		$result  = $eval['result'];

		if ( ! empty( $result ) ) {
			$order->update_meta_data( '_wpfh_vat_vies_valid', ! empty( $result['valid'] ) ? 'yes' : 'no' );
			$order->update_meta_data( '_wpfh_vat_vies_source', isset( $result['source'] ) ? sanitize_key( $result['source'] ) : 'rest' );
			$order->update_meta_data( '_wpfh_vat_vies_company', isset( $result['company'] ) ? sanitize_text_field( $result['company'] ) : '' );
			$order->update_meta_data( '_wpfh_vat_exempt_applied', ! empty( $eval['exempt'] ) ? 'yes' : 'no' );
			$order->update_meta_data( '_wpfh_vat_validated_at', current_time( 'mysql' ) );
		}
	}

	/**
	 * Frontend AJAX endpoint for live checkout VAT validation.
	 *
	 * @return void
	 */
	public function ajax_validate_vat() {
		check_ajax_referer( 'wpfh_vat_validate_nonce', 'nonce' );

		$vat     = isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : '';
		$country = isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '';

		$eval = $this->evaluate_and_apply_exemption( $vat, $country );
		wp_send_json_success( $eval );
	}

	/**
	 * Admin AJAX endpoint for the Settings Live VIES Tester.
	 *
	 * @return void
	 */
	public function ajax_admin_test_vies() {
		check_ajax_referer( 'wpfh_vat_admin_test_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'forgehub-vat-validator' ) ), 403 );
		}

		$vat = isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : '';
		if ( '' === trim( $vat ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a VAT number.', 'forgehub-vat-validator' ) ) );
		}

		$result = self::validate_vies( $vat, '', true );
		wp_send_json_success( $result );
	}
}
