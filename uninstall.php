<?php
/**
 * Runs when the plugin is deleted.
 *
 * Consent proofs may be needed for years, so data is removed only when the
 * site owner asked for it in the settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Another copy of the plugin, also of version 1, still runs on this site: the data is in use. */
function wpog_in_use() {
	$active = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
	foreach ( $active as $plugin ) {
		if ( in_array( basename( $plugin ), array( 'opengdpr.php', 'wp-opengdpr.php' ), true ) && WP_UNINSTALL_PLUGIN !== $plugin ) {
			return true;
		}
	}
	return false;
}

function wpog_uninstall_site() {
	global $wpdb;

	if ( wpog_in_use() ) {
		return;
	}
	foreach ( array( 'wpog_daily_event', 'wpog_monthly_cookie_db_refresh' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	// Its events carry arguments.
	wp_unschedule_hook( 'wpog_withdrawal_deliver' );
	wp_clear_scheduled_hook( 'wpog_withdrawal_retry' );
	wp_clear_scheduled_hook( 'wpog_scan_step' );

	$general = get_option( 'wpog_general', array() );
	if ( empty( $general['delete_on_uninstall'] ) ) {
		return;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress cannot remove tables, or options and fields by the start of their name.
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'wpog_' ) . '%' ) );
	foreach ( $tables as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}

	$options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'wpog_' ) . '%',
			$wpdb->esc_like( '_transient_wpog_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wpog_' ) . '%'
		)
	);
	array_map( 'delete_option', $options );

	$metas = array( $wpdb->postmeta, $wpdb->termmeta, $wpdb->prefix . 'wc_orders_meta' );
	if ( is_main_site() ) {
		$metas[] = $wpdb->usermeta;
	}
	foreach ( $metas as $meta ) {
		if ( $meta === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $meta ) ) ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $meta, $wpdb->esc_like( '_wpog_' ) . '%' ) );
		}
	}
	// phpcs:enable
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wpog_site ) {
		switch_to_blog( $wpog_site );
		wpog_uninstall_site();
		restore_current_blog();
	}
} else {
	wpog_uninstall_site();
}

if ( ! wpog_in_use() ) {
	delete_metadata( 'user', 0, 'wpog_menu', '', true );
}
