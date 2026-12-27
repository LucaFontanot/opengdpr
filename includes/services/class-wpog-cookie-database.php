<?php
/**
 * Local copy of the Open Cookie Database, used to describe cookies that the
 * service library does not know.
 *
 * The site downloads the list when an administrator starts a scan; visitors
 * never contact it.
 *
 * @see https://github.com/jkwakman/Open-Cookie-Database
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the list is kept in a table of its own and only read during a scan.

class WPOG_Cookie_Database {

	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- a list of cookies read by the server, nothing is loaded by the page.
	const SOURCE_URL        = 'https://raw.githubusercontent.com/jkwakman/Open-Cookie-Database/master/open-cookie-database.json';
	const OPTION_LAST_FETCH = 'wpog_cookie_db_last_fetch';
	const BATCH             = 200;

	/** Categories of the source and their equivalent here. */
	const CATEGORY = array(
		'functional'      => 'necessary',
		'security'        => 'necessary',
		'personalization' => 'functional',
		'preferences'     => 'functional',
		'analytics'       => 'analytics',
		'performance'     => 'analytics',
		'statistics'      => 'analytics',
	);

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wpog_open_cookie_db';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table_name() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_id varchar(40) NOT NULL,
			platform varchar(255) DEFAULT '',
			category varchar(64) DEFAULT '',
			cookie_name varchar(255) NOT NULL,
			description text,
			retention_period varchar(128) DEFAULT '',
			data_controller varchar(255) DEFAULT '',
			privacy_url varchar(512) DEFAULT '',
			wildcard_match tinyint(3) unsigned DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY source_id_idx (source_id),
			KEY cookie_name_idx (cookie_name(191)),
			KEY category_idx (category)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	/** Download the list when it is missing or older than three months. */
	public static function refresh_if_old() {
		$age = time() - (int) get_option( self::OPTION_LAST_FETCH, 0 );
		if ( $age < 90 * DAY_IN_SECONDS && self::has_data() ) {
			return 0;
		}
		if ( get_transient( 'wpog_cookie_db_failed' ) ) {
			return 0;
		}
		$result = self::refresh();
		if ( is_wp_error( $result ) ) {
			// Without a connection the scan goes on; try again later.
			set_transient( 'wpog_cookie_db_failed', 1, HOUR_IN_SECONDS );
		}
		return $result;
	}

	/** @return int|WP_Error Number of records stored. */
	public static function refresh() {
		$response = wp_remote_get( self::SOURCE_URL, array( 'timeout' => 15, 'user-agent' => 'OpenGDPR' ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			return new WP_Error( 'wpog_cookie_db', sprintf( 'Unexpected answer (HTTP %d).', $code ) );
		}
		$rows = array();
		foreach ( $data as $platform => $cookies ) {
			foreach ( is_array( $cookies ) ? $cookies : array() as $c ) {
				if ( is_array( $c ) ) {
					$rows[] = array_merge( $c, array( 'platform' => $platform ) );
				}
			}
		}
		return self::store( $rows );
	}

	/** Replace the stored list in batches; rows that left the source are deleted. */
	public static function store( array $records ) {
		global $wpdb;
		$rows = array();
		foreach ( $records as $r ) {
			$get = function ( $key, $max ) use ( $r ) {
				return isset( $r[ $key ] ) && is_scalar( $r[ $key ] ) ? mb_substr( sanitize_text_field( (string) $r[ $key ] ), 0, $max ) : '';
			};
			$id   = $get( 'id', 40 );
			$name = $get( 'cookie', 255 );
			if ( '' === $id || '' === $name ) {
				continue;
			}
			$category    = strtolower( $get( 'category', 64 ) );
			$rows[ $id ] = array(
				$id,
				$get( 'platform', 255 ),
				isset( self::CATEGORY[ $category ] ) ? self::CATEGORY[ $category ] : 'marketing',
				$name,
				$get( 'description', 2000 ),
				$get( 'retentionPeriod', 128 ),
				$get( 'dataController', 255 ),
				mb_substr( esc_url_raw( $get( 'privacyLink', 512 ), array( 'http', 'https' ) ), 0, 512 ),
				empty( $r['wildcardMatch'] ) ? 0 : 1,
			);
		}
		if ( ! $rows ) {
			return 0;
		}
		$table = self::table_name();
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
		foreach ( array_chunk( $rows, self::BATCH ) as $batch ) {
			$places = implode( ',', array_fill( 0, count( $batch ), '(%s,%s,%s,%s,%s,%s,%s,%s,%d)' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $places holds only placeholders, nine per row.
			$ok = $wpdb->query( $wpdb->prepare( "INSERT INTO %i (source_id, platform, category, cookie_name, description, retention_period, data_controller, privacy_url, wildcard_match) VALUES $places", array_merge( array( $table ), ...$batch ) ) );
			if ( false === $ok ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'wpog_cookie_db', 'The cookie list could not be saved.' );
			}
		}
		$wpdb->query( 'COMMIT' );
		update_option( self::OPTION_LAST_FETCH, time(), false );
		return count( $rows );
	}

	/** Best row for a cookie name: exact first, then the longest wildcard prefix. */
	public static function lookup( $name ) {
		global $wpdb;
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return null;
		}
		// Prefixes shorter than three characters would match unrelated names.
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM %i WHERE ( cookie_name = %s ) OR ( wildcard_match = 1 AND CHAR_LENGTH(cookie_name) > 2 AND LEFT( %s, CHAR_LENGTH(cookie_name) ) = cookie_name ) ORDER BY ( cookie_name = %s ) DESC, CHAR_LENGTH(cookie_name) DESC LIMIT 1',
			self::table_name(),
			$name,
			$name,
			$name
		) );
	}

	public static function has_data() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', self::table_name() ) );
	}
}
