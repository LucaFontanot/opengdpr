<?php
/**
 * The key behind the hashes that must stay valid for years: the subject of a
 * proof, and signed links in e-mails. The WordPress salts are not used for
 * these, because owners change them, and every proof would lose its person.
 *
 * The key is never exported: with it, the hashes could be tested for known
 * addresses.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Secret {

	const OPTION = 'liberonda_privacy_secret';

	private static $keys = array();

	/** Keyed SHA-256 of a text; '' if the key can be neither read nor stored. */
	public static function hash( $text ) {
		$site = get_current_blog_id();
		if ( empty( self::$keys[ $site ] ) ) {
			self::$keys[ $site ] = self::load( self::OPTION );
		}
		return self::$keys[ $site ] ? hash_hmac( 'sha256', $text, self::$keys[ $site ] ) : '';
	}

	/**
	 * Read a key, creating it the first time. add_option() replaces a value that
	 * another request stored a moment before, so the database has to decide.
	 */
	public static function load( $option ) {
		global $wpdb;
		$key = get_option( $option );
		if ( ! $key ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the option functions cannot do this, see above.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $option, bin2hex( random_bytes( 32 ) ) ) );
			$key = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
			// phpcs:enable
			// The cache still says that the option does not exist.
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( $option, 'options' );
		}
		return (string) $key;
	}
}
