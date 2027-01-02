<?php
/** One request at a time, by a named lock of the database. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Lock {

	/**
	 * The database frees the lock when the connection ends, so a crash cannot
	 * leave it behind.
	 *
	 * @return bool False while another request holds it; true also on servers
	 *              without named locks, which must still be able to work.
	 */
	public static function get( $name, $wait ) {
		global $wpdb;
		return '0' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::full( $name ), $wait ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a lock is never cached.
	}

	public static function release( $name ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::full( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a lock is never cached.
	}

	private static function full( $name ) {
		global $wpdb;
		// Locks are shared by the whole database server.
		return 'liberonda_privacy_' . $name . '_' . substr( md5( DB_NAME . $wpdb->prefix ), 0, 12 );
	}
}
