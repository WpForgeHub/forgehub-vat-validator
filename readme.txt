=== ForgeHub VAT & Tax Number Validator ===
Contributors: wpforgehub
Tags: woocommerce, vat, tax number, eu vies, vat exempt
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a VAT / Tax Number field to WooCommerce checkout with HPOS order meta and email/invoice display, plus Pro EU VIES validation & VAT exemption.

== Description ==

**ForgeHub VAT & Tax Number Validator** adds a clean, customizable VAT / Tax Number field to your WooCommerce checkout, stores the normalized tax ID in HPOS-compatible order metadata, and displays it automatically in order emails, customer order details, wp-admin order screens, and compatible PDF invoices.

### Key Features (Free Version)
* **Checkout VAT / Tax Number Field**: Adds a configurable billing field with custom label, placeholder, helper description, optional/required toggle, and form priority.
* **WooCommerce HPOS Compatible**: Declares full compatibility with High-Performance Order Storage (`custom_order_tables`) and uses native order meta APIs.
* **Emails, Thank You & Invoices**: Automatically prints the customer's VAT / Tax Number in WooCommerce order emails, My Account / Thank You pages, wp-admin Order Edit screens, and WCPDF invoices.
* **Automatic Normalization**: Cleans whitespace and formatting automatically while preserving alphanumeric VAT IDs.
* **Zero-Nag Experience**: No aggressive upgrade banners, locked tabs, or admin popups.

### Pro Features (Separate Commercial Plugin)
Selling B2B across the European Union? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/vat-validator/) and is not bundled in this free plugin:
* **Live EU VIES REST & SOAP Validation**: Validates customer VAT numbers in real time against the official European Commission VIES REST API with automatic SOAP fallback (zero PHP SoapClient extension required) and transient caching.
* **Automatic EU Reverse-Charge VAT Exemption**: Calls WooCommerce `set_is_vat_exempt(true)` automatically when a valid EU VAT number is entered from a country outside your store's base country.
* **Invalid VAT Handling**: Choose to either warn customers and keep standard VAT charged, or block checkout with a clear error message.
* **Admin Live VIES Tester & Order Badges**: Test any EU VAT number directly in Settings and inspect VIES verification badges and company names on every order.

== Installation ==

1. Ensure WooCommerce is installed and active.
2. Upload the `forgehub-vat-validator` folder to `/wp-content/plugins/`.
3. Activate the plugin through the **Plugins** menu.
4. Go to **Settings > VAT Validator** to customize the checkout field label, placement, and email/invoice visibility.

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =
Yes. The VAT / Tax Number field attaches to WooCommerce checkout, orders, and transactional emails.

= Is it compatible with WooCommerce HPOS (High-Performance Order Storage)? =
Yes. ForgeHub VAT & Tax Number Validator declares full HPOS compatibility and saves all VAT metadata through WooCommerce's order object API.

= How does EU VIES automatic VAT exemption work? =
The separate commercial Pro edition queries the official European Commission VIES REST API (with automatic SOAP fallback). When a valid EU VAT number is verified for a customer outside your store's base country, WooCommerce's native `set_is_vat_exempt(true)` removes VAT automatically.

= Does it require the PHP SoapClient extension? =
No. Both the primary VIES REST API and the automatic SOAP XML fallback use native WordPress HTTP requests (`wp_remote_post`).

== Screenshots ==

1. ForgeHub VAT & Tax Number Validator settings screen under Settings > VAT Validator.

== Changelog ==

= 1.0.0 =
* Initial stable release with WooCommerce checkout VAT / Tax Number field, HPOS order meta storage, email/order/invoice display, and Pro live EU VIES REST/SOAP validation with automatic reverse-charge VAT exemption.
