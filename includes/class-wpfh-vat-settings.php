<?php
/**
 * Settings helper for ForgeHub VAT & Tax Number Validator.
 *
 * @package ForgeHub_VAT_Validator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_VAT_Settings
 */
class WPFH_VAT_Settings {

	/**
	 * Option name in wp_options.
	 */
	const OPTION_NAME = 'wpfh_vat_settings';

	/**
	 * Return default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'enabled'                 => 1,
			'field_label'             => 'VAT / Tax Number',
			'field_placeholder'       => 'e.g. DE123456789',
			'field_description'       => 'Enter your EU VAT or business tax ID to include it on your invoice.',
			'field_required'          => 0,
			'field_priority'          => 120,
			'show_in_emails'          => 1,
			'show_in_order_details'   => 1,
			'show_in_admin_order'     => 1,
			// Pro settings (used only when Pro module is active).
			'enable_vies_validation'  => 1,
			'auto_vat_exempt'         => 1,
			'exempt_same_country'     => 0,
			'invalid_vat_behavior'    => 'warn', // warn | block
			'vies_unavailable_action' => 'allow_taxed', // allow_taxed | block
			'vies_cache_hours'        => 24,
		);
	}

	/**
	 * Return merged settings array.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Sanitize incoming settings payload.
	 *
	 * @param array $input Raw POST input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::get_defaults();
		$input    = is_array( $input ) ? $input : array();

		$invalid_behavior = isset( $input['invalid_vat_behavior'] ) ? sanitize_key( $input['invalid_vat_behavior'] ) : 'warn';
		if ( ! in_array( $invalid_behavior, array( 'warn', 'block' ), true ) ) {
			$invalid_behavior = 'warn';
		}

		$vies_fail = isset( $input['vies_unavailable_action'] ) ? sanitize_key( $input['vies_unavailable_action'] ) : 'allow_taxed';
		if ( ! in_array( $vies_fail, array( 'allow_taxed', 'block' ), true ) ) {
			$vies_fail = 'allow_taxed';
		}

		$cache_hours = isset( $input['vies_cache_hours'] ) ? absint( $input['vies_cache_hours'] ) : 24;
		if ( $cache_hours < 1 || $cache_hours > 168 ) {
			$cache_hours = 24;
		}

		$priority = isset( $input['field_priority'] ) ? absint( $input['field_priority'] ) : 120;
		if ( $priority < 10 || $priority > 999 ) {
			$priority = 120;
		}

		$label = isset( $input['field_label'] ) ? sanitize_text_field( $input['field_label'] ) : $defaults['field_label'];
		if ( '' === trim( $label ) ) {
			$label = $defaults['field_label'];
		}

		return array(
			'enabled'                 => ! empty( $input['enabled'] ) ? 1 : 0,
			'field_label'             => $label,
			'field_placeholder'       => isset( $input['field_placeholder'] ) ? sanitize_text_field( $input['field_placeholder'] ) : $defaults['field_placeholder'],
			'field_description'       => isset( $input['field_description'] ) ? sanitize_text_field( $input['field_description'] ) : $defaults['field_description'],
			'field_required'          => ! empty( $input['field_required'] ) ? 1 : 0,
			'field_priority'          => $priority,
			'show_in_emails'          => ! empty( $input['show_in_emails'] ) ? 1 : 0,
			'show_in_order_details'   => ! empty( $input['show_in_order_details'] ) ? 1 : 0,
			'show_in_admin_order'     => ! empty( $input['show_in_admin_order'] ) ? 1 : 0,
			'enable_vies_validation'  => ! empty( $input['enable_vies_validation'] ) ? 1 : 0,
			'auto_vat_exempt'         => ! empty( $input['auto_vat_exempt'] ) ? 1 : 0,
			'exempt_same_country'     => ! empty( $input['exempt_same_country'] ) ? 1 : 0,
			'invalid_vat_behavior'    => $invalid_behavior,
			'vies_unavailable_action' => $vies_fail,
			'vies_cache_hours'        => $cache_hours,
		);
	}

	/**
	 * Normalize a raw VAT / Tax Number (uppercase, strip spaces/dashes/dots).
	 *
	 * @param string $raw Raw VAT number string.
	 * @return string
	 */
	public static function normalize_vat_number( $raw ) {
		$clean = strtoupper( trim( sanitize_text_field( (string) $raw ) ) );
		$clean = preg_replace( '/[^A-Z0-9]/', '', $clean );
		return is_string( $clean ) ? substr( $clean, 0, 32 ) : '';
	}

	/**
	 * Return the list of EU member state ISO-2 codes (plus XI for Northern Ireland).
	 *
	 * @return array
	 */
	public static function get_eu_countries() {
		return array(
			'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES',
			'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV',
			'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI',
		);
	}
}
