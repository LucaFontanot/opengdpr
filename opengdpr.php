<?php
/**
 * Plugin Name:       OpenGDPR
 * Plugin URI:        https://github.com/LucaFontanot/wp-opengdpr
 * Description:       Cookie banner, script blocking, legal documents, consent checkboxes for forms and WooCommerce, privacy requests and proof of consent. Everything stays on your site.
 * Version:           2.0.0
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

if ( ! function_exists( 'wpog_without_v1' ) ) {
	/** Without the former version, which had another file name and cannot run beside this one. */
	function wpog_without_v1( $plugins ) {
		return is_array( $plugins ) ? array_filter( $plugins, function ( $plugin ) {
			return 'wp-opengdpr.php' !== basename( (string) $plugin );
		} ) : $plugins;
	}
}

if ( defined( 'WPOG_PLUGIN_FILE' ) ) {
	// Another copy is running: it makes way when this one is activated, its data stays.
	register_activation_hook( __FILE__, function ( $network_wide ) {
		$other = plugin_basename( WPOG_PLUGIN_FILE );
		if ( ! $network_wide && is_plugin_active_for_network( $other ) ) {
			wp_die( esc_html__( 'Another version is active on the whole network. Only the network administrator can replace it.', 'opengdpr' ), '', array( 'back_link' => true ) );
		}
		deactivate_plugins( $other );
	} );
	return;
}

if ( is_multisite() && array_key_exists( plugin_basename( __FILE__ ), (array) get_site_option( 'active_sitewide_plugins' ) ) ) {
	// Plugins of the network load first: the single sites must not add the former version.
	add_filter( 'option_active_plugins', 'wpog_without_v1' );
} elseif ( wpog_without_v1( (array) get_option( 'active_plugins' ) ) !== (array) get_option( 'active_plugins' ) ) {
	// Both are switched on, which the plugins screen prevents. The former version runs once more, then this one.
	update_option( 'active_plugins', array_values( wpog_without_v1( get_option( 'active_plugins' ) ) ) );
	return;
}

define( 'WPOG_VERSION', '2.0.0' );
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
