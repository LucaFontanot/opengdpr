<?php
/**
 * REST helpers shared by the modules, plus the settings and texts routes.
 * Namespace liberonda-privacy/v1. Everything requires manage_options unless declared public.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_REST {

	const NS  = 'liberonda-privacy/v1';
	const CAP = 'manage_options';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'forget_hits' ) );
	}

	/** Register an administrator route. Call inside rest_api_init. */
	public static function admin( $method, $path, $callback ) {
		register_rest_route( self::NS, $path, array(
			'methods'             => $method,
			'callback'            => $callback,
			'permission_callback' => function () {
				return current_user_can( Liberonda_Privacy_REST::CAP );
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
		return self::hit( $bucket . '|' . Liberonda_Privacy_Logger::client_network(), $seconds ) <= $max;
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
		$rows = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, '1', 'no' ) ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID( option_value + 1 )", 'liberonda_privacy_n_' . $end . '_' . md5( $key ) ) );
		if ( ! $rows ) {
			return 0; // Nobody is locked out because the count failed.
		}
		return 1 === $rows ? 1 : (int) $wpdb->insert_id;
	}

	/** Delete the counters of windows that are over: their names start with the end of the window. */
	public static function forget_hits() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see hit().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s", $wpdb->esc_like( 'liberonda_privacy_n_' ) . '%', 'liberonda_privacy_n_' . time() ) );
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
		foreach ( array_keys( Liberonda_Privacy_Schema::groups() ) as $g ) {
			$out[ $g ] = Liberonda_Privacy_Settings::get( $g );
		}
		return $out;
	}

	public static function get_settings() {
		return array(
			'values'   => self::settings_payload(),
			'defaults' => array_map( array( 'Liberonda_Privacy_Schema', 'defaults' ), array_combine( array_keys( Liberonda_Privacy_Schema::groups() ), array_keys( Liberonda_Privacy_Schema::groups() ) ) ),
			'schema'   => Liberonda_Privacy_Schema::groups(),
		);
	}

	public static function save_settings( WP_REST_Request $r ) {
		if ( ! array_key_exists( $r['group'], Liberonda_Privacy_Schema::groups() ) ) {
			return new WP_Error( 'liberonda_privacy_unknown_group', 'Unknown settings group.', array( 'status' => 404 ) );
		}
		return Liberonda_Privacy_Settings::update( $r['group'], self::permitted( (array) $r->get_json_params() ) );
	}

	/** On a network the administrators of a site may not add their own CSS or code. */
	private static function permitted( $values ) {
		if ( ! current_user_can( 'edit_css' ) ) {
			unset( $values['custom_css'] );
		}
		if ( ! Liberonda_Privacy_Scripts::may_write() ) {
			unset( $values['advanced'] );
		}
		return $values;
	}

	public static function reset_settings( WP_REST_Request $r ) {
		// Other options have names of the same kind, such as the key behind every proof.
		if ( ! array_key_exists( $r['group'], Liberonda_Privacy_Schema::groups() ) ) {
			return new WP_Error( 'liberonda_privacy_unknown_group', 'Unknown settings group.', array( 'status' => 404 ) );
		}
		$keep = 'general' === $r['group'] && Liberonda_Privacy_Scripts::enabled() && ! Liberonda_Privacy_Scripts::may_write();
		Liberonda_Privacy_Settings::reset( $r['group'] );
		if ( $keep ) {
			Liberonda_Privacy_Settings::update( 'general', array( 'advanced' => 1 ) );
		}
		return Liberonda_Privacy_Settings::get( $r['group'] );
	}

	/** Texts for each site language: { locales, catalog, values: { locale: { key: text } } }. */
	public static function texts_payload() {
		$values = array();
		foreach ( Liberonda_Privacy_Texts::locales() as $locale ) {
			foreach ( array_keys( Liberonda_Privacy_Texts::catalog() ) as $key ) {
				$values[ $locale ][ $key ] = Liberonda_Privacy_Texts::get( $key, $locale );
			}
		}
		$catalog = array();
		foreach ( Liberonda_Privacy_Texts::catalog() as $key => $t ) {
			$catalog[ $key ] = array( 'section' => $t['section'], 'label' => $t['label'] );
		}
		return array( 'locales' => Liberonda_Privacy_Texts::locales(), 'catalog' => $catalog, 'values' => $values );
	}

	public static function get_texts() {
		return self::texts_payload();
	}

	public static function save_texts( WP_REST_Request $r ) {
		foreach ( (array) $r->get_json_params() as $locale => $texts ) {
			if ( in_array( $locale, Liberonda_Privacy_Texts::locales(), true ) ) {
				Liberonda_Privacy_Texts::save( $locale, $texts );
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

	const PORTABLE = array( 'liberonda_privacy_general', 'liberonda_privacy_design', 'liberonda_privacy_profile', 'liberonda_privacy_texts', 'liberonda_privacy_consents', 'liberonda_privacy_services', 'liberonda_privacy_custom_services', 'liberonda_privacy_scripts', 'liberonda_privacy_connections', 'liberonda_privacy_cross_domains', 'liberonda_privacy_documents', 'liberonda_privacy_editions', 'liberonda_privacy_geo', 'liberonda_privacy_requests', 'liberonda_privacy_advertising' );

	public static function export() {
		$data = array( 'plugin' => 'liberonda-privacy', 'version' => LIBERONDA_PRIVACY_VERSION, 'exported_at' => gmdate( 'c' ), 'options' => array() );
		foreach ( self::PORTABLE as $name ) {
			$data['options'][ $name ] = get_option( $name, array() );
		}
		return $data;
	}

	/** Every imported value goes through the same sanitiser as a manual edit. */
	public static function import( WP_REST_Request $r ) {
		$data = $r->get_json_params();
		if ( ! isset( $data['plugin'], $data['options'] ) || 'liberonda-privacy' !== $data['plugin'] || ! is_array( $data['options'] ) ) {
			return new WP_Error( 'liberonda_privacy_bad_file', __( 'This file was not exported from Liberonda Privacy 2.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		$o = $data['options'];
		foreach ( array( 'general', 'design', 'profile', 'requests', 'geo', 'advertising' ) as $g ) {
			if ( isset( $o[ 'liberonda_privacy_' . $g ] ) ) {
				Liberonda_Privacy_Settings::update( $g, self::permitted( (array) $o[ 'liberonda_privacy_' . $g ] ) );
			}
		}
		foreach ( isset( $o['liberonda_privacy_texts'] ) ? (array) $o['liberonda_privacy_texts'] : array() as $locale => $texts ) {
			if ( preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', (string) $locale ) ) {
				Liberonda_Privacy_Texts::save( $locale, $texts );
			}
		}
		if ( isset( $o['liberonda_privacy_consents'] ) ) {
			Liberonda_Privacy_Consents::save_all( $o['liberonda_privacy_consents'] );
		}
		/** Modules import and sanitise their own options here. */
		do_action( 'liberonda_privacy_import', $o );
		return array( 'ok' => true );
	}
}
