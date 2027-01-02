<?php
/**
 * Descriptions of the cookies that the service library does not know.
 *
 * The list is included in the plugin (cookies.json, made by tools/cookies.mjs)
 * and copied to a table when the plugin is installed or updated. When an
 * administrator starts a scan and the copy is old, the site asks the Open Cookie
 * Database for what is new or different. Visitors never contact it.
 *
 * @see https://github.com/jkwakman/Open-Cookie-Database
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the list is kept in a table of its own and only read during a scan.

class Liberonda_Privacy_Cookie_Database {

	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- a list of cookies read by the server, nothing is loaded by the page.
	const SOURCE_URL        = 'https://raw.githubusercontent.com/jkwakman/Open-Cookie-Database/master/open-cookie-database.json';
	const FILE              = __DIR__ . '/cookies.json';
	const OPTION_LAST_FETCH = 'liberonda_privacy_cookie_db_last_fetch';
	/** Version of the plugin whose list was loaded. */
	const OPTION_LOADED     = 'liberonda_privacy_cookie_db_loaded';
	/** Start of the ids that do not come from the Open Cookie Database. */
	const EXTRA             = 'local-';
	const BATCH             = 200;

	/** Categories of the source and their equivalent here. */
	const CATEGORY = array(
		''                => '',
		'necessary'       => 'necessary',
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
		return $wpdb->prefix . 'liberonda_privacy_open_cookie_db';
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

	/** Load the included list once for every version of the plugin. */
	public static function maybe_load() {
		// Saved first: of several visitors in the same second, only one gets true and loads.
		if ( get_option( self::OPTION_LOADED ) !== LIBERONDA_PRIVACY_VERSION && update_option( self::OPTION_LOADED, LIBERONDA_PRIVACY_VERSION ) ) {
			self::load();
		}
	}

	/** @return int|WP_Error Number of records in the included list, which replaces the stored one. */
	public static function load() {
		$data = wp_json_file_decode( self::FILE, array( 'associative' => true ) );
		$rows = is_array( $data ) && isset( $data['cookies'] ) ? self::rows( $data['cookies'] ) : array();
		if ( ! $rows ) {
			return new WP_Error( 'liberonda_privacy_cookie_db', 'The included cookie list could not be read.' );
		}
		$result = self::store( $rows, true );
		if ( ! is_wp_error( $result ) ) {
			// The list is as old as its date: that decides when to look for news.
			update_option( self::OPTION_LAST_FETCH, (int) strtotime( $data['date'] . ' UTC' ), false );
		}
		return is_wp_error( $result ) ? $result : count( $rows );
	}

	/** Look for news when the stored list is older than three months. */
	public static function refresh_if_old() {
		if ( ! self::has_data() ) {
			self::load();
		}
		$age = time() - (int) get_option( self::OPTION_LAST_FETCH, 0 );
		if ( $age < 90 * DAY_IN_SECONDS && self::has_data() ) {
			return 0;
		}
		if ( get_transient( 'liberonda_privacy_cookie_db_failed' ) ) {
			return 0;
		}
		$result = self::refresh();
		if ( is_wp_error( $result ) ) {
			// Without a connection the scan goes on; try again later.
			set_transient( 'liberonda_privacy_cookie_db_failed', 1, HOUR_IN_SECONDS );
		}
		return $result;
	}

	/**
	 * Add what is new in the Open Cookie Database and update what changed. Nothing is deleted.
	 *
	 * @return int|WP_Error 0 when there was nothing new.
	 */
	public static function refresh() {
		$response = wp_remote_get( self::SOURCE_URL, array( 'timeout' => 15, 'user-agent' => 'Liberonda Privacy' ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$rows = 200 === $code && is_array( $data ) ? self::rows( $data ) : array();
		if ( ! $rows ) {
			return new WP_Error( 'liberonda_privacy_cookie_db', sprintf( 'Unexpected answer (HTTP %d).', $code ) );
		}
		$result = self::store( $rows );
		if ( ! is_wp_error( $result ) ) {
			update_option( self::OPTION_LAST_FETCH, time(), false );
		}
		return $result;
	}

	/** Rows of the table from a list in the format of the source: { platform: [ cookie ] }. */
	private static function rows( array $list ) {
		$rows = array();
		foreach ( $list as $platform => $cookies ) {
			foreach ( is_array( $cookies ) ? $cookies : array() as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$c['platform'] = $platform;
				$get           = function ( $key, $max ) use ( $c ) {
					return isset( $c[ $key ] ) && is_scalar( $c[ $key ] ) ? mb_substr( sanitize_text_field( (string) $c[ $key ] ), 0, $max ) : '';
				};
				$id   = $get( 'id', 40 );
				$full = $get( 'cookie', 255 );
				// Some names of the source end with an asterisk instead of using the field for it.
				$name = rtrim( $full, '*' );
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
					empty( $c['wildcardMatch'] ) && $name === $full ? 0 : 1,
				);
			}
		}
		return $rows;
	}

	/**
	 * Write rows in batches, all or none. Rows already stored take the new values.
	 *
	 * @param bool $replace Delete the stored rows first.
	 * @return int|WP_Error 0 when nothing changed.
	 */
	private static function store( array $rows, $replace = false ) {
		global $wpdb;
		$table   = self::table_name();
		$changed = 0;
		$wpdb->query( 'START TRANSACTION' );
		if ( $replace ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
		}
		foreach ( array_chunk( $rows, self::BATCH ) as $batch ) {
			$places = implode( ',', array_fill( 0, count( $batch ), '(%s,%s,%s,%s,%s,%s,%s,%s,%d)' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $places holds only placeholders, nine per row.
			$ok = $wpdb->query( $wpdb->prepare( "INSERT INTO %i (source_id, platform, category, cookie_name, description, retention_period, data_controller, privacy_url, wildcard_match) VALUES $places ON DUPLICATE KEY UPDATE platform = VALUES(platform), category = VALUES(category), cookie_name = VALUES(cookie_name), description = VALUES(description), retention_period = VALUES(retention_period), data_controller = VALUES(data_controller), privacy_url = VALUES(privacy_url), wildcard_match = VALUES(wildcard_match)", array_merge( array( $table ), ...$batch ) ) );
			if ( false === $ok ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'liberonda_privacy_cookie_db', 'The cookie list could not be saved.' );
			}
			$changed += $ok;
		}
		$wpdb->query( 'COMMIT' );
		return $changed;
	}

	/** Best row for the name of a cookie or of a stored item: exact first, then the longest wildcard prefix. The Open Cookie Database goes before the other entries. */
	public static function lookup( $name ) {
		global $wpdb;
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return null;
		}
		// Prefixes shorter than three characters would match unrelated names.
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM %i WHERE ( cookie_name = %s ) OR ( wildcard_match = 1 AND CHAR_LENGTH(cookie_name) > 2 AND LEFT( %s, CHAR_LENGTH(cookie_name) ) = cookie_name ) ORDER BY ( cookie_name = %s ) DESC, CHAR_LENGTH(cookie_name) DESC, ( LEFT( source_id, CHAR_LENGTH( %s ) ) = %s ) ASC LIMIT 1',
			self::table_name(),
			$name,
			$name,
			$name,
			self::EXTRA,
			self::EXTRA
		) );
	}

	public static function has_data() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', self::table_name() ) );
	}
}
