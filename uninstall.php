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

function liberonda_privacy_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'liberonda_privacy_daily_event' );
	// Its events carry arguments.
	wp_unschedule_hook( 'liberonda_privacy_withdrawal_deliver' );
	wp_clear_scheduled_hook( 'liberonda_privacy_withdrawal_retry' );
	wp_clear_scheduled_hook( 'liberonda_privacy_scan_step' );

	$general = get_option( 'liberonda_privacy_general', array() );
	if ( empty( $general['delete_on_uninstall'] ) ) {
		return;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress cannot remove tables, or options and fields by the start of their name.
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'liberonda_privacy_' ) . '%' ) );
	foreach ( $tables as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}

	$options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'liberonda_privacy_' ) . '%',
			$wpdb->esc_like( '_transient_liberonda_privacy_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_liberonda_privacy_' ) . '%'
		)
	);
	array_map( 'delete_option', $options );

	$metas = array( $wpdb->postmeta, $wpdb->termmeta, $wpdb->prefix . 'wc_orders_meta' );
	if ( is_main_site() ) {
		$metas[] = $wpdb->usermeta;
	}
	foreach ( $metas as $meta ) {
		if ( $meta === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $meta ) ) ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $meta, $wpdb->esc_like( '_liberonda_privacy_' ) . '%' ) );
		}
	}
	if ( is_main_site() ) {
		delete_metadata( 'user', 0, 'liberonda_privacy_menu', '', true );
	}
	// phpcs:enable
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $liberonda_privacy_site ) {
		switch_to_blog( $liberonda_privacy_site );
		liberonda_privacy_uninstall_site();
		restore_current_blog();
	}
} else {
	liberonda_privacy_uninstall_site();
}

delete_metadata( 'user', 0, 'liberonda_privacy_menu', '', true );
