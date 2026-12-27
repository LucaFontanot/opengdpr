<?php
/**
 * REST helpers shared by the modules, plus the settings and texts routes.
 * Namespace wpog/v2. Everything requires manage_options unless declared public.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_REST {

	const NS  = 'wpog/v2';
	const CAP = 'manage_options';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wpog_daily_event', array( __CLASS__, 'forget_hits' ) );
	}

	/** Register an administrator route. Call inside rest_api_init. */
	public static function admin( $method, $path, $callback ) {
		register_rest_route( self::NS, $path, array(
			'methods'             => $method,
			'callback'            => $callback,
			'permission_callback' => function () {
				return current_user_can( WPOG_REST::CAP );
			},
		) );
	}

	/** Register a visitor route. The callback must validate and rate-limit. */
	public static function open( $method, $path, $callback ) {
		register_rest_route( self::NS, $path, array(
			'methods'             => $method,
			'callback'            => $callback,
			'permission_callback' => '__return_true',
		) );
	}

	/** Allow $max calls per window for one address; false when exceeded. */
	public static function throttle( $bucket, $max, $seconds = HOUR_IN_SECONDS ) {
		return self::hit( $bucket . '|' . WPOG_Logger::client_network(), $seconds ) <= $max;
	}

	/**
	 * Count one use of $key and return the uses in the present window, this one
	 * included. A single statement in the database, so requests that arrive
	 * together are all counted, on any number of servers and with any object cache.
	 */
	public static function hit( $key, $seconds ) {
		global $wpdb;
		$end  = ( (int) floor( time() / $seconds ) + 1 ) * $seconds;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the options functions read first and write later.
		$rows = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, '1', 'no' ) ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID( option_value + 1 )", 'wpog_n_' . $end . '_' . md5( $key ) ) );
		if ( ! $rows ) {
			return 0; // Nobody is locked out because the count failed.
		}
		return 1 === $rows ? 1 : (int) $wpdb->insert_id;
	}

	/** Delete the counters of windows that are over: their names start with the end of the window. */
	public static function forget_hits() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see hit().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s", $wpdb->esc_like( 'wpog_n_' ) . '%', 'wpog_n_' . time() ) );
	}

	public static function routes() {
		self::admin( 'GET', '/settings', array( __CLASS__, 'get_settings' ) );
		self::admin( 'POST', '/settings/(?P<group>[a-z]+)', array( __CLASS__, 'save_settings' ) );
		self::admin( 'DELETE', '/settings/(?P<group>[a-z]+)', array( __CLASS__, 'reset_settings' ) );
		self::admin( 'GET', '/texts', array( __CLASS__, 'get_texts' ) );
		self::admin( 'POST', '/texts', array( __CLASS__, 'save_texts' ) );
		self::admin( 'GET', '/pages', array( __CLASS__, 'pages' ) );
		self::admin( 'GET', '/export', array( __CLASS__, 'export' ) );
		self::admin( 'POST', '/import', array( __CLASS__, 'import' ) );
	}

	/** { group: values } for every schema group. */
	public static function settings_payload() {
		$out = array();
		foreach ( array_keys( WPOG_Schema::groups() ) as $g ) {
			$out[ $g ] = WPOG_Settings::get( $g );
		}
		return $out;
	}

	public static function get_settings() {
		return array(
			'values'   => self::settings_payload(),
			'defaults' => array_map( array( 'WPOG_Schema', 'defaults' ), array_combine( array_keys( WPOG_Schema::groups() ), array_keys( WPOG_Schema::groups() ) ) ),
			'schema'   => WPOG_Schema::groups(),
		);
	}

	public static function save_settings( WP_REST_Request $r ) {
		if ( ! array_key_exists( $r['group'], WPOG_Schema::groups() ) ) {
			return new WP_Error( 'wpog_unknown_group', 'Unknown settings group.', array( 'status' => 404 ) );
		}
		return WPOG_Settings::update( $r['group'], self::permitted( (array) $r->get_json_params() ) );
	}

	/** On a network the administrators of a site may not add their own CSS or code. */
	private static function permitted( $values ) {
		if ( ! current_user_can( 'edit_css' ) ) {
			unset( $values['custom_css'] );
		}
		if ( ! WPOG_Scripts::may_write() ) {
			unset( $values['advanced'] );
		}
		return $values;
	}

	public static function reset_settings( WP_REST_Request $r ) {
		// Other options have names of the same kind, such as the key behind every proof.
		if ( ! array_key_exists( $r['group'], WPOG_Schema::groups() ) ) {
			return new WP_Error( 'wpog_unknown_group', 'Unknown settings group.', array( 'status' => 404 ) );
		}
		$keep = 'general' === $r['group'] && WPOG_Scripts::enabled() && ! WPOG_Scripts::may_write();
		WPOG_Settings::reset( $r['group'] );
		if ( $keep ) {
			WPOG_Settings::update( 'general', array( 'advanced' => 1 ) );
		}
		return WPOG_Settings::get( $r['group'] );
	}

	/** Texts for each site language: { locales, catalog, values: { locale: { key: text } } }. */
	public static function texts_payload() {
		$values = array();
		foreach ( WPOG_Texts::locales() as $locale ) {
			foreach ( array_keys( WPOG_Texts::catalog() ) as $key ) {
				$values[ $locale ][ $key ] = WPOG_Texts::get( $key, $locale );
			}
		}
		$catalog = array();
		foreach ( WPOG_Texts::catalog() as $key => $t ) {
			$catalog[ $key ] = array( 'section' => $t['section'], 'label' => $t['label'] );
		}
		return array( 'locales' => WPOG_Texts::locales(), 'catalog' => $catalog, 'values' => $values );
	}

	public static function get_texts() {
		return self::texts_payload();
	}

	public static function save_texts( WP_REST_Request $r ) {
		foreach ( (array) $r->get_json_params() as $locale => $texts ) {
			if ( in_array( $locale, WPOG_Texts::locales(), true ) ) {
				WPOG_Texts::save( $locale, $texts );
			}
		}
		return self::texts_payload();
	}

	public static function pages() {
		$out = array();
		foreach ( get_pages( array( 'post_status' => 'publish,draft', 'number' => 500 ) ) as $p ) {
			$out[] = array( 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status, 'url' => get_permalink( $p ) );
		}
		return $out;
	}

	const PORTABLE = array( 'wpog_general', 'wpog_design', 'wpog_profile', 'wpog_texts', 'wpog_consents', 'wpog_services', 'wpog_custom_services', 'wpog_scripts', 'wpog_connections', 'wpog_cross_domains', 'wpog_documents', 'wpog_editions', 'wpog_geo', 'wpog_requests', 'wpog_advertising' );

	public static function export() {
		$data = array( 'plugin' => 'opengdpr', 'version' => WPOG_VERSION, 'exported_at' => gmdate( 'c' ), 'options' => array() );
		foreach ( self::PORTABLE as $name ) {
			$data['options'][ $name ] = get_option( $name, array() );
		}
		return $data;
	}

	/** Every imported value goes through the same sanitiser as a manual edit. */
	public static function import( WP_REST_Request $r ) {
		$data = $r->get_json_params();
		if ( ! isset( $data['plugin'], $data['options'] ) || 'opengdpr' !== $data['plugin'] || ! is_array( $data['options'] ) ) {
			return new WP_Error( 'wpog_bad_file', __( 'This file was not exported from OpenGDPR 2.', 'opengdpr' ), array( 'status' => 400 ) );
		}
		$o = $data['options'];
		foreach ( array( 'general', 'design', 'profile', 'requests', 'geo', 'advertising' ) as $g ) {
			if ( isset( $o[ 'wpog_' . $g ] ) ) {
				WPOG_Settings::update( $g, self::permitted( (array) $o[ 'wpog_' . $g ] ) );
			}
		}
		foreach ( isset( $o['wpog_texts'] ) ? (array) $o['wpog_texts'] : array() as $locale => $texts ) {
			if ( preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', (string) $locale ) ) {
				WPOG_Texts::save( $locale, $texts );
			}
		}
		if ( isset( $o['wpog_consents'] ) ) {
			WPOG_Consents::save_all( $o['wpog_consents'] );
		}
		/** Modules import and sanitise their own options here. */
		do_action( 'wpog_import', $o );
		return array( 'ok' => true );
	}
}
