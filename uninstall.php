<?php
/**
 * Uninstall handler for ForgeHub VAT & Tax Number Validator (Free edition).
 *
 * @package ForgeHub_VAT_Validator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_vat_settings' );
delete_option( 'wpfh_vat_review_nudge' );
