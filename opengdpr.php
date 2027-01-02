<?php
/**
 * Plugin Name:       OpenGDPR
 * Plugin URI:        https://github.com/LucaFontanot/opengdpr
 * Description:       Cookie banner, script blocking, legal documents, consent checkboxes for forms and WooCommerce, privacy requests and proof of consent. Everything stays on your site.
 * Version:           2.3.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Luca Fontanot
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       opengdpr
 * Domain Path:       /languages
 *
 * Copyright 2026 Luca Fontanot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A second copy in another folder must not declare the same classes again.
if ( defined( 'WPOG_PLUGIN_FILE' ) ) {
	return;
}

define( 'WPOG_VERSION', '2.3.0' );
define( 'WPOG_PLUGIN_FILE', __FILE__ );
define( 'WPOG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPOG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPOG_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once WPOG_PLUGIN_DIR . 'includes/core/class-wpog-loader.php';
require_once WPOG_PLUGIN_DIR . 'includes/core/class-wpog-core.php';
WPOG_Loader::load();

register_activation_hook( __FILE__, array( 'WPOG_Core', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPOG_Core', 'deactivate' ) );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPOG_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WPOG_PLUGIN_FILE, true );
	}
} );

WPOG_Core::boot();
