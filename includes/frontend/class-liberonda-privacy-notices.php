<?php
/**
 * Copies of the cookie notice as visitors saw it.
 *
 * A proof has to say what the person was told, and a version number does not.
 * Each different notice is stored once per language: texts, services, purposes,
 * cookies, buttons and colours. Its hash travels in the page and comes back with
 * the choice, so a page from a cache names the notice it really showed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a table of its own; the ids of the present notices are kept in an option.

class Liberonda_Privacy_Notices {

	/** { hash: id } of the latest copies, so that a page view needs no query. */
	const KNOWN = 'liberonda_privacy_notices_known';

	/** More different notices than this in a day are a fault of some code, not changes of an owner. */
	const PER_DAY = 200;

	private static $current = '';

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'liberonda_privacy_notices';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table_name() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hash char(64) NOT NULL,
			locale varchar(20) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			content longtext NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hash (hash),
			KEY locale (locale)
		) {$wpdb->get_charset_collate()};" );
		add_option( self::KNOWN, array() );
	}

	/** Hash of the notice of this page, '' when none is kept. */
	public static function current() {
		return self::$current;
	}

	/**
	 * Store the notice made from a configuration, unless it is known already.
	 *
	 * @param array      $config Configuration of consent.js.
	 * @param array|null $small  Texts of the small notice.
	 */
	public static function remember( $config, $small = null ) {
		self::$current = '';
		if ( ! Liberonda_Privacy_Settings::get( 'general', 'log_enabled' ) || count( $config['categories'] ) < 2 ) {
			return '';
		}
		$content = array(
			'plugin'     => LIBERONDA_PRIVACY_VERSION,
			'version'    => $config['version'],
			'language'   => $config['lang'],
			'days'       => $config['days'],
			'texts'      => $config['texts'],
			'vars'       => $config['vars'],
			'links'      => $config['urls'],
			'categories' => $config['categories'],
			'services'   => array_map( function ( $s ) {
				return array_diff_key( $s, array( 'found' => 1, 'own' => 1 ) );
			}, $config['services'] ),
			'design'     => $config['design'],
			'colours'    => Liberonda_Privacy_Settings::get( 'design', 'scheme' ) . ' ' . wp_json_encode( array( Liberonda_Privacy_Settings::get( 'design', 'colors' ), Liberonda_Privacy_Settings::get( 'design', 'colors_dark' ) ) ),
			'css'        => $config['customCss'],
			'small'      => $small ? array_intersect_key( $small, array_flip( array( 'title', 'text', 'accept', 'reject', 'link' ) ) ) : null,
		);
		$json  = wp_json_encode( $content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$hash  = hash( 'sha256', $json );
		$known = get_option( self::KNOWN, array() );
		$known = is_array( $known ) ? $known : array();
		if ( ! isset( $known[ $hash ] ) ) {
			$id = self::store( $hash, $config['lang'], $json );
			if ( ! $id ) {
				return '';
			}
			$known[ $hash ] = $id;
			update_option( self::KNOWN, array_slice( $known, -60, null, true ) );
		}
		self::$current = $hash;
		return $hash;
	}

	private static function store( $hash, $locale, $json ) {
		global $wpdb;
		$id = self::id( $hash );
		if ( $id ) {
			return $id;
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at > %s', self::table_name(), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ) >= self::PER_DAY ) {
			return 0;
		}
		// Two first visits can arrive together.
		$quiet = $wpdb->suppress_errors();
		$wpdb->insert( self::table_name(), array( 'hash' => $hash, 'locale' => substr( $locale, 0, 20 ), 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'content' => $json ) );
		$wpdb->suppress_errors( $quiet );
		return self::id( $hash );
	}

	/** Id of a stored notice, 0 when the hash is not one of ours. */
	public static function id( $hash ) {
		global $wpdb;
		if ( ! is_string( $hash ) || ! preg_match( '/^[0-9a-f]{64}$/', $hash ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE hash = %s', self::table_name(), $hash ) );
	}

	/** One copy: { id, hash, locale, created_at (UTC), content }, or null. */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table_name(), $id ) );
		if ( $row ) {
			$row->content = json_decode( $row->content, true );
		}
		return $row;
	}

	/** Copies that no proof needs any more. The latest of each language stays, and so does what a cached page may still show. */
	public static function purge() {
		global $wpdb;
		$table = self::table_name();
		$old   = $wpdb->get_col( $wpdb->prepare(
			'SELECT n.id FROM %i n WHERE n.created_at < %s
				AND n.id NOT IN ( SELECT MAX( m.id ) FROM %i m GROUP BY m.locale )
				AND NOT EXISTS ( SELECT 1 FROM %i c WHERE c.notice = n.id )
			LIMIT 500',
			$table, gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), $table, Liberonda_Privacy_Logger::table_name()
		) );
		if ( ! $old ) {
			return;
		}
		$old = array_map( 'intval', $old );
		foreach ( $old as $id ) {
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		}
		update_option( self::KNOWN, array_filter( (array) get_option( self::KNOWN, array() ), function ( $id ) use ( $old ) {
			return ! in_array( (int) $id, $old, true );
		} ) );
	}
}
