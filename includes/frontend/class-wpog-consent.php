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

	/** How the choice was made. "close" is the X or Escape: nothing was accepted, and nothing refused in words. */
	const METHODS = array( 'accept', 'refuse', 'close', 'preferences', 'embed', 'api', 'small' );

	/** Option: moment from which this site has a cookie of its own. */
	const SINCE = 'wpog_cookie_since';

	/** Option: choices that arrived and could not be stored, { day: { origin, limit, hosts: { host: n } } }. */
	const LOST = 'wpog_proofs_lost';

	/** Days for which a proof that could not be sent at once is still accepted. */
	const LATE_DAYS = 7;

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
		// The same under a name that content filters do not look for.
		WPOG_REST::open( 'POST', '/ui', array( __CLASS__, 'receive' ) );
		WPOG_REST::admin( 'GET', '/cookie-log', array( __CLASS__, 'log' ) );
		WPOG_REST::admin( 'GET', '/cookie-log/export', array( __CLASS__, 'export' ) );
		WPOG_REST::admin( 'GET', '/cookie-log/notice/(?P<id>\d+)', function ( WP_REST_Request $r ) {
			$notice = WPOG_Notices::get( (int) $r['id'] );
			return $notice ? $notice : new WP_Error( 'wpog_unknown_notice', 'Unknown notice.', array( 'status' => 404 ) );
		} );
	}

	/* ---------- Cookie ---------- */

	/**
	 * Name of the cookie on this site. Sites of a network in subdirectories share
	 * the host, and a choice made on one says nothing about the others.
	 */
	public static function cookie_name() {
		return self::is_shared_host() ? self::COOKIE_NAME . '_' . ( is_multisite() ? get_current_blog_id() : substr( md5( home_url( '/' ) ), 0, 6 ) ) : self::COOKIE_NAME;
	}

	private static function is_shared_host() {
		/** Return true when another site with this plugin answers at the same host name, in another folder. */
		return (bool) apply_filters( 'wpog_shared_host', is_multisite() && ! is_subdomain_install() && ! is_main_site() );
	}

	/**
	 * For gate.js and consent.js: { cookie: name, old: [ name, time ] }. "old" is
	 * the common cookie of before, valid here only when the choice in it is older
	 * than the cookie of this site. The first page view writes it again as ours.
	 */
	public static function cookie_config() {
		$out   = array( 'cookie' => self::cookie_name() );
		$since = self::is_shared_host() ? (int) get_option( self::SINCE ) : 0;
		if ( $since ) {
			$out['old'] = array( self::COOKIE_NAME, $since * 1000 );
		}
		return $out;
	}

	/* ---------- Public endpoint ---------- */

	/**
	 * Record a choice. There is no nonce because it would expire inside cached
	 * pages; the request must come from this site instead.
	 */
	public static function receive( WP_REST_Request $r ) {
		if ( ! self::is_same_origin() ) {
			self::lose( 'origin' );
			return new WP_Error( 'wpog_origin', 'Cross-site request refused.', array( 'status' => 403 ) );
		}
		$sent = strlen( $r->get_body() ) > 65536 ? null : json_decode( $r->get_body(), true );
		$data = self::validate( $sent );
		if ( ! $data ) {
			return new WP_Error( 'wpog_payload', 'Invalid consent.', array( 'status' => 400 ) );
		}
		$context = self::context( $sent );
		if ( ! $context ) {
			return new WP_Error( 'wpog_too_late', 'This choice is too old.', array( 'status' => 400 ) );
		}
		if ( ! WPOG_REST::throttle( 'consent', 120 ) ) {
			self::lose( 'limit' );
			return new WP_Error( 'wpog_throttled', 'Too many requests.', array( 'status' => 429 ) );
		}
		if ( $context['late'] && WPOG_Logger::has( $data['id'], $context['given_at'] ) ) {
			return array( 'ok' => true ); // Sent again because the first answer was lost.
		}
		self::record( $data, $context );
		if ( $context['late'] ) {
			// The visitor may have chosen again since then.
			return array( 'ok' => true );
		}
		self::expire_refused( $data['services'] );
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

	/**
	 * What came along with a choice: { given_at, late, method, page, gpc, notice }.
	 * It goes into the register, never into the cookie. Null when the choice is too old to be believed.
	 */
	public static function context( $in ) {
		$now  = time();
		$late = ! empty( $in['late'] );
		$at   = $late ? (int) strtotime( $in['date'] ) : $now;
		if ( $at < $now - self::LATE_DAYS * DAY_IN_SECONDS ) {
			return null;
		}
		return array(
			// The clock of the visitor counts only for a proof that arrives late, and never beyond ours.
			'given_at' => gmdate( 'Y-m-d H:i:s', min( $at, $now ) ),
			'late'     => $late ? 1 : 0,
			'method'   => isset( $in['method'] ) && in_array( $in['method'], self::METHODS, true ) ? $in['method'] : '',
			'page'     => self::page_path( isset( $in['page'] ) ? $in['page'] : '' ),
			'gpc'      => isset( $in['gpc'] ) && true === $in['gpc'] ? 1 : 0,
			'notice'   => WPOG_Notices::id( isset( $in['notice'] ) ? $in['notice'] : '' ),
		);
	}

	/** Path of a page without what could name a person: no query, and nothing after the page of an order or an account. */
	private static function page_path( $path ) {
		if ( ! is_string( $path ) || ! preg_match( '#^/[^\x00-\x20<>"\']*$#', $path ) ) {
			return '';
		}
		$path = rawurldecode( strtok( $path, '?#' ) );
		$ends = function_exists( 'WC' ) && isset( WC()->query ) ? array_filter( (array) WC()->query->get_query_vars() ) : array();
		$keep = '';
		foreach ( explode( '/', trim( $path, '/' ) ) as $part ) {
			if ( in_array( $part, $ends, true ) || false !== strpos( $part, '@' ) ) {
				break;
			}
			$keep .= '/' . $part;
		}
		return mb_substr( sanitize_text_field( '' === $keep ? '/' : $keep ), 0, 190 );
	}

	/** Count a choice that could not be stored; the checks tell the owner. */
	private static function lose( $why ) {
		$all   = self::lost();
		$today = gmdate( 'Y-m-d' );
		$row   = ( isset( $all[ $today ] ) ? $all[ $today ] : array() ) + array( 'origin' => 0, 'limit' => 0, 'hosts' => array() );
		if ( $row[ $why ] >= 1000 ) {
			return;
		}
		++$row[ $why ];
		$host = 'origin' === $why ? self::sender() : '';
		if ( preg_match( '/^[a-z0-9.\-]{1,100}(:\d+)?$/', $host ) && ( isset( $row['hosts'][ $host ] ) || count( $row['hosts'] ) < 5 ) ) {
			$row['hosts'][ $host ] = 1 + ( isset( $row['hosts'][ $host ] ) ? $row['hosts'][ $host ] : 0 );
		}
		$all[ $today ] = $row;
		update_option( self::LOST, $all, false );
	}

	/** Choices refused in the last thirty days: { day (UTC): { origin: n, limit: n, hosts: { host: n } } }. */
	public static function lost() {
		$all = get_option( self::LOST, array() );
		$min = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		return array_filter( is_array( $all ) ? $all : array(), function ( $day ) use ( $min ) {
			return $day >= $min;
		}, ARRAY_FILTER_USE_KEY );
	}

	/** Cookies of refused services that scripts cannot see are deleted by the server, for this visitor. */
	private static function expire_refused( $choices ) {
		if ( headers_sent() || empty( $_SERVER['HTTP_COOKIE'] ) || ! in_array( false, $choices, true ) ) {
			return;
		}
		$keep = array();
		$drop = array();
		foreach ( WPOG_Services::active() as $slug => $s ) {
			foreach ( $s['cookies'] as $c ) {
				if ( ! isset( $c['type'] ) || 'http' === $c['type'] ) {
					$rule = '/^' . str_replace( '\*', '.*', preg_quote( $c['name'], '/' ) ) . '$/';
					if ( isset( $choices[ $slug ] ) && false === $choices[ $slug ] ) {
						$drop[] = $rule;
					} else {
						$keep[] = $rule;
					}
				}
			}
		}
		$is     = function ( $rules, $name ) {
			foreach ( $rules as $rule ) {
				if ( preg_match( $rule, $name ) ) {
					return true;
				}
			}
			return false;
		};
		$labels = explode( '.', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$hosts  = array( '' );
		for ( $i = 0; $i < count( $labels ) - 1; $i++ ) {
			$hosts[] = implode( '.', array_slice( $labels, $i ) );
		}
		$left = 20;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only names that match the pattern below are used.
		foreach ( explode( ';', wp_unslash( $_SERVER['HTTP_COOKIE'] ) ) as $pair ) {
			$name = trim( strtok( $pair, '=' ) );
			if ( ! preg_match( '/^[\w.\-]{1,100}$/', $name ) || 0 === strpos( $name, self::COOKIE_NAME ) || ! $is( $drop, $name ) || $is( $keep, $name ) || $left-- <= 0 ) {
				continue;
			}
			foreach ( $hosts as $host ) {
				setcookie( $name, '', array( 'expires' => 1, 'path' => '/' ) + ( '' === $host ? array() : array( 'domain' => $host ) ) );
			}
		}
	}

	/** Log a validated choice. A page from a cache may carry a version written before the format was fixed. */
	public static function record( $data, $context = array() ) {
		$data['version'] = WPOG_Schema::sanitize( 'general', array( 'policy_version' => $data['version'] ) )['policy_version'];
		// Anybody can send a choice: names this site does not know would only fill the table.
		$data['services'] = array_intersect_key( $data['services'], self::listed() );
		WPOG_Logger::log( $data, $context );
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
		setcookie( self::cookie_name(), self::pack( $data ), array(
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
		$host = self::sender();
		return '' !== $host && ( in_array( $host, self::own_hosts(), true ) || in_array( preg_replace( '/:\d+$/', '', $host ), WPOG_Services::own_hosts(), true ) );
	}

	/** Host of the page that sent this request. */
	private static function sender() {
		$from = '';
		foreach ( array( 'HTTP_ORIGIN', 'HTTP_REFERER' ) as $h ) {
			if ( ! empty( $_SERVER[ $h ] ) ) {
				$from = esc_url_raw( wp_unslash( $_SERVER[ $h ] ) );
				break;
			}
		}
		return self::host( $from );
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
		$config = self::cookie_config();
		$name   = $config['cookie'];
		if ( empty( $_COOKIE[ $name ] ) && isset( $config['old'] ) ) {
			$name = $config['old'][0];
		}
		if ( empty( $_COOKIE[ $name ] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validate() is strict.
		$data = self::validate( json_decode( wp_unslash( $_COOKIE[ $name ] ), true ) );
		if ( $data && $name !== $config['cookie'] && strtotime( $data['date'] ) * 1000 >= $config['old'][1] ) {
			return null;
		}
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
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions -- blocked on some hosts.
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cookie-choices-' . wp_date( 'Y-m-d' ) . '.csv"' );
		self::write_csv( fopen( 'php://output', 'w' ), self::filters( $r ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Write the register to an open file, in pieces.
	 *
	 * @param resource $out
	 * @param array    $filters As in WPOG_Logger::query().
	 * @return int[] Ids of the notices named in the rows.
	 */
	public static function write_csv( $out, $filters ) {
		$last    = null;
		$notices = array();
		$cols    = array_merge( array( 'consent_id', 'consent_date', 'action', 'necessary', 'functional', 'analytics', 'marketing', 'services_allowed', 'services_refused', 'policy_version', 'ip_address', 'user_agent' ), array_keys( WPOG_Logger::CONTEXT ) );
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
				$notices[ (int) $row->notice ] = true;
			}
		} while ( 1000 === count( $rows ) );
		unset( $notices[0] );
		return array_keys( $notices );
	}
}
