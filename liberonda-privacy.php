<?php
/**
 * Plugin Name:       Liberonda Privacy – Cookie Consent & GDPR
 * Plugin URI:        https://github.com/LucaFontanot/liberonda-privacy
 * Description:       Cookie banner, script blocking, legal documents, consent checkboxes for forms and WooCommerce, privacy requests and proof of consent. Everything stays on your site.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Luca Fontanot
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       liberonda-privacy
 * Domain Path:       /languages
 *
 * Copyright 2026 Luca Fontanot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A second copy in another folder must not declare the same classes again.
if ( defined( 'LIBERONDA_PRIVACY_PLUGIN_FILE' ) ) {
	return;
}

define( 'LIBERONDA_PRIVACY_VERSION', '1.0.0' );
define( 'LIBERONDA_PRIVACY_PLUGIN_FILE', __FILE__ );
define( 'LIBERONDA_PRIVACY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LIBERONDA_PRIVACY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LIBERONDA_PRIVACY_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/core/class-liberonda-privacy-loader.php';
require_once LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/core/class-liberonda-privacy-core.php';
Liberonda_Privacy_Loader::load();

register_activation_hook( __FILE__, array( 'Liberonda_Privacy_Core', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Liberonda_Privacy_Core', 'deactivate' ) );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LIBERONDA_PRIVACY_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', LIBERONDA_PRIVACY_PLUGIN_FILE, true );
	}
} );

Liberonda_Privacy_Core::boot();
