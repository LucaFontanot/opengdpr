<?php
/**
 * Server side of the cookie choice: the public endpoint that records it, the
 * administrator's log, and a reader for PHP code.
 *
 * Cookie: { id, date, version, categories: { slug: bool }, services: { slug: bool }, action }
 * With many services the list is written as { "*": "allowed.~refused" }, see pack().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Consent {

	const COOKIE_NAME = 'wpog_consent';
	const ACTIONS     = array( 'accept_all', 'reject_all', 'custom' );

	/** Six calendar months never exceed 184 days; a refusal must hold at least that long. */
	const MIN_REFUSAL_DAYS = 184;

	/** Length of the encoded cookie from which the short list is used. Browsers drop cookies over 4096 bytes. */
	const LONG = 3000;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Before anything else that listens to the gate.
		add_filter( 'wpog_gate_script', array( __CLASS__, 'gate_script' ), 1 );
	}

	public static function routes() {
		WPOG_REST::open( 'POST', '/consent', array( __CLASS__, 'receive' ) );
		WPOG_REST::admin( 'GET', '/cookie-log', array( __CLASS__, 'log' ) );
		WPOG_REST::admin( 'GET', '/cookie-log/export', array( __CLASS__, 'export' ) );
	}

	/* ---------- Public endpoint ---------- */

	/**
	 * Record a choice. There is no nonce because it would expire inside cached
	 * pages; the request must come from this site instead.
	 */
	public static function receive( WP_REST_Request $r ) {
		if ( ! self::is_same_origin() ) {
			return new WP_Error( 'wpog_origin', 'Cross-site request refused.', array( 'status' => 403 ) );
		}
		$sent = strlen( $r->get_body() ) > 65536 ? null : json_decode( $r->get_body(), true );
		$data = self::validate( $sent );
		if ( ! $data ) {
			return new WP_Error( 'wpog_payload', 'Invalid consent.', array( 'status' => 400 ) );
		}
		if ( ! WPOG_REST::throttle( 'consent', 120 ) ) {
			return new WP_Error( 'wpog_throttled', 'Too many requests.', array( 'status' => 429 ) );
		}
		self::record( $data );
		// A cookie without some of the services would make the page ask again.
		if ( isset( $sent['services'] ) && is_array( $sent['services'] ) && count( $sent['services'] ) === count( $data['services'] ) && ! array_diff_key( $data['services'], self::listed() ) ) {
			self::extend_cookie( $data );
		}
		return array( 'ok' => true );
	}

	/** Strict check of a payload from the browser; null when anything is off. */
	public static function validate( $in ) {
		if ( ! is_array( $in )
			|| ! isset( $in['id'], $in['action'], $in['version'], $in['date'], $in['categories'] )
			|| ! is_string( $in['id'] ) || ! preg_match( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $in['id'] )
			|| ! in_array( $in['action'], self::ACTIONS, true )
			|| ! is_string( $in['version'] ) || ! preg_match( '/^[^\x00-\x1f<>]{1,100}$/u', $in['version'] )
			|| ! is_string( $in['date'] ) || ! preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?Z$/', $in['date'] )
			|| ! is_array( $in['categories'] )
		) {
			return null;
		}
		$out = array_intersect_key( $in, array_flip( array( 'id', 'date', 'version', 'action' ) ) );
		// A category that is missing was not offered, which differs from refused.
		$out['categories'] = array( 'necessary' => true );
		foreach ( WPOG_Schema::CATEGORIES as $cat ) {
			if ( 'necessary' !== $cat && isset( $in['categories'][ $cat ] ) ) {
				$out['categories'][ $cat ] = true === $in['categories'][ $cat ];
			}
		}
		$out['services'] = array();
		foreach ( isset( $in['services'] ) && is_array( $in['services'] ) ? self::unpack( $in['services'] ) : array() as $slug => $on ) {
			if ( preg_match( '/^[a-z0-9_\-]{1,64}$/', (string) $slug ) && is_bool( $on ) ) {
				$out['services'][ $slug ] = $on;
			}
		}
		return $out;
	}

	/** Log a validated choice. A page from a cache may carry a version written before the format was fixed. */
	public static function record( $data ) {
		$data['version'] = WPOG_Schema::sanitize( 'general', array( 'policy_version' => $data['version'] ) )['policy_version'];
		// Anybody can send a choice: names this site does not know would only fill the table.
		$data['services'] = array_intersect_key( $data['services'], self::listed() );
		WPOG_Logger::log( $data );
	}

	/** Every service this site can offer: { slug: position }. */
	private static function listed() {
		return array_flip( array_merge(
			array_keys( WPOG_Services::library() ),
			wp_list_pluck( WPOG_Scripts::all(), 'id' ),
			wp_list_pluck( WPOG_Public::config()['services'], 'slug' )
		) );
	}

	/** Cookie value for a choice; consent.js writes the same. */
	public static function pack( $data ) {
		$plain = wp_json_encode( array_merge( $data, array( 'services' => (object) $data['services'] ) ) );
		if ( strlen( rawurlencode( $plain ) ) <= self::LONG ) {
			return $plain;
		}
		return wp_json_encode( array_merge( $data, array( 'services' => array( '*' => self::short_list( $data['services'] ) ) ) ) );
	}

	/** 'allowed.~refused', also the form in which the register keeps them. */
	public static function short_list( $services ) {
		$list = array();
		foreach ( $services as $slug => $on ) {
			$list[] = ( $on ? '' : '~' ) . $slug;
		}
		return implode( '.', $list );
	}

	/** { slug: allowed } from a row of the register. Rows written before 2.0.4 have only the categories. */
	private static function services_of( $row ) {
		return '' === (string) $row->services ? array() : self::unpack( array( '*' => $row->services ) );
	}

	/** Names for people: [ { name, category, on } ]. A service that no longer exists keeps its slug. */
	private static function named( $services ) {
		static $snippets = null;
		if ( null === $snippets ) {
			$snippets = array_column( WPOG_Scripts::all(), null, 'id' );
		}
		$out = array();
		foreach ( $services as $slug => $on ) {
			$s     = WPOG_Services::get( $slug );
			$name  = $s ? WPOG_Services::name( $s, get_user_locale() ) : ( empty( $snippets[ $slug ]['name'] ) ? $slug : $snippets[ $slug ]['name'] );
			$from  = $s ? $s : ( isset( $snippets[ $slug ] ) ? $snippets[ $slug ] : array() );
			$out[] = array( 'name' => $name, 'category' => isset( $from['category'] ) ? $from['category'] : '', 'on' => $on );
		}
		return $out;
	}

	/** List of services of a cookie, whichever way it was written. */
	private static function unpack( $services ) {
		if ( ! isset( $services['*'] ) || ! is_string( $services['*'] ) ) {
			return $services;
		}
		$out = array();
		foreach ( explode( '.', $services['*'] ) as $slug ) {
			$out[ ltrim( $slug, '~' ) ] = '~' !== substr( $slug, 0, 1 );
		}
		return $out;
	}

	/** gate.js reads { slug: bool } only; give it the full list when the cookie holds the short one. */
	public static function gate_script( $js ) {
		return $js . <<<'JS'

(function(G){
var c=G.choice(),t=c&&c.services&&c.services['*'],out={};
if(typeof t!=='string'){return;}
t.split('.').forEach(function(k){out[k.replace('~','')]=k[0]!=='~';});
G.restore(c.categories,out);
})(window.WPOG_GATE);
JS;
	}

	/**
	 * Some browsers keep cookies written by scripts for only a week, which
	 * would ask the visitor again long before six months. The same cookie sent
	 * by the server keeps its full duration.
	 */
	private static function extend_cookie( $data ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie( self::COOKIE_NAME, self::pack( $data ), array(
			'expires'  => time() + self::duration() * DAY_IN_SECONDS,
			'path'     => '/',
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		) );
	}

	/** Days a choice is remembered. */
	public static function duration() {
		return max( self::MIN_REFUSAL_DAYS, (int) WPOG_Settings::get( 'general', 'consent_duration' ) );
	}

	private static function is_same_origin() {
		$from = '';
		foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				$from = esc_url_raw( wp_unslash( $_SERVER[ $h ] ) );
				break;
			}
		}
		$host = self::host( $from );
		return '' !== $host && in_array( $host, self::own_hosts(), true );
	}

	private static function own_hosts() {
		$hosts = array( self::host( home_url() ), self::host( site_url() ) );
		if ( isset( $_SERVER['HTTP_HOST'] ) ) {
			// Sites that serve each language from its own domain.
			$hosts[] = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) );
		}
		return $hosts;
	}

	private static function host( $url ) {
		$p = wp_parse_url( (string) $url );
		return empty( $p['host'] ) ? '' : strtolower( $p['host'] ) . ( empty( $p['port'] ) ? '' : ':' . $p['port'] );
	}

	/* ---------- Reading the choice in PHP ---------- */

	/**
	 * Whether the current visitor allowed a category or a service.
	 *
	 * Only for responses that are never cached (AJAX, checkout, REST, e-mail).
	 * Output that a page cache could store must decide in the browser with
	 * window.WPOG.allowed(), or one visitor's choice is served to everyone.
	 */
	public static function allowed( $key ) {
		if ( 'necessary' === $key ) {
			return true;
		}
		$c = self::current();
		if ( ! $c ) {
			return false;
		}
		return isset( $c['services'][ $key ] ) ? $c['services'][ $key ] : ! empty( $c['categories'][ $key ] );
	}

	/** The valid choice in this request's cookie, or null. Same warning as allowed(). */
	public static function current() {
		if ( empty( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validate() is strict.
		$data = self::validate( json_decode( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ), true ) );
		return $data && (string) WPOG_Settings::get( 'general', 'policy_version' ) === $data['version'] ? $data : null;
	}

	/* ---------- Administrator's log ---------- */

	private static function filters( WP_REST_Request $r ) {
		$day = function ( $v ) {
			return is_string( $v ) && preg_match( '/^\d{4}-\d\d-\d\d$/', $v ) ? $v : '';
		};
		return array(
			'from'   => $day( $r['from'] ),
			'to'     => $day( $r['to'] ),
			'action' => is_string( $r['action'] ) ? $r['action'] : '',
		);
	}

	public static function log( WP_REST_Request $r ) {
		$out          = WPOG_Logger::query( self::filters( $r ) + array(
			'page'     => max( 1, (int) $r['page'] ),
			'per_page' => $r['per_page'] ? min( 200, max( 1, (int) $r['per_page'] ) ) : 25,
		) );
		foreach ( $out['rows'] as $row ) {
			$row->services = self::named( self::services_of( $row ) );
		}
		$out['stats'] = WPOG_Logger::stats() + array( 'days' => self::days() );
		return $out;
	}

	/** Choices per day for the last 30 days, days without any included. */
	private static function days() {
		global $wpdb;
		$today = current_datetime();
		$days  = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$date          = $today->modify( "-$i days" )->format( 'Y-m-d' );
			$days[ $date ] = array( 'date' => $date ) + array_fill_keys( self::ACTIONS, 0 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(consent_date) AS d, action, COUNT(*) AS n FROM %i WHERE consent_date >= %s GROUP BY d, action', WPOG_Logger::table_name(), key( $days ) . ' 00:00:00' ) );
		foreach ( (array) $rows as $row ) {
			if ( isset( $days[ $row->d ][ $row->action ] ) ) {
				$days[ $row->d ][ $row->action ] = (int) $row->n;
			}
		}
		return array_values( $days );
	}

	/** CSV download, opened by the admin app as a link with a REST nonce. */
	public static function export( WP_REST_Request $r ) {
		$filters = self::filters( $r );
		$last    = null;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions -- blocked on some hosts.
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cookie-choices-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$out  = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$cols = array( 'consent_id', 'consent_date', 'action', 'necessary', 'functional', 'analytics', 'marketing', 'services_allowed', 'services_refused', 'policy_version', 'ip_address', 'user_agent' );
		// The mark makes spreadsheet programs read the file as UTF-8.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, $cols, ',', '"', '\\' );
		do {
			$rows = WPOG_Logger::query( $filters + array( 'before' => $last, 'per_page' => 1000 ) )['rows'];
			$last = end( $rows );
			foreach ( $rows as $row ) {
				$line = array();
				$all  = self::services_of( $row );
				$yes  = array_filter( $all );

				$row->services_allowed = implode( ' ', array_keys( $yes ) );
				$row->services_refused = implode( ' ', array_keys( array_diff_key( $all, $yes ) ) );
				foreach ( $cols as $c ) {
					$v = (string) $row->$c;
					// A leading sign would be run as a formula by a spreadsheet.
					$line[] = preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
				}
				fputcsv( $out, $line, ',', '"', '\\' );
			}
		} while ( 1000 === count( $rows ) );
		exit;
	}
}
