<?php
/**
 * Country of a visitor, and how it was found.
 *
 * The address is shortened first and looked up in a list that comes with the
 * plugin: nothing is sent to anybody and nothing is stored. The answer is a
 * guess. '' means unknown, and unknown means the general document and the
 * strictest rules. A page never depends on it: the browser asks afterwards.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-liberonda-privacy-geo-database.php';

class Liberonda_Privacy_Geo {

	/** What a content network adds to a request: { country, region without the country }. */
	const HEADERS = array(
		'cloudflare' => array( 'HTTP_CF_IPCOUNTRY', 'HTTP_CF_REGION_CODE' ),
		'cloudfront' => array( 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY_REGION' ),
		'vercel'     => array( 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY_REGION' ),
		// Set by a module of the web server. Without HTTP_ in the name no visitor can send them.
		'server'     => array( 'GEOIP_COUNTRY_CODE', 'GEOIP_REGION' ),
		'server_mm'  => array( 'MM_COUNTRY_CODE', 'MM_REGION_CODE' ),
	);

	/** Signs that the connection comes from a proxy and not from the visitor. */
	const PROXY = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED', 'HTTP_VIA', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_CF_RAY', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_AMZ_CF_ID', 'HTTP_X_VARNISH' );

	const CREDIT = 'https://db-ip.com';

	/** Months after which the list is called old. */
	const OLD = 6;

	private static $here = null;

	public static function init() {
		add_filter( 'liberonda_privacy_schema', function ( $groups ) {
			$groups['geo'] = array(
				'source'  => array( 'enum', 'database', array_merge( array( 'database' ), array_keys( self::HEADERS ) ) ),
				// Show the document for the country of the visitor, or only offer it.
				'suggest' => array( 'enum', 'show', array( 'show', 'offer', 'off' ) ),
			);
			return $groups;
		} );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'liberonda_privacy_checks', array( __CLASS__, 'checks' ) );
	}

	/* ------------------------------------------------------------- Answer */

	/** { country, region, by } of this request. Use it only in answers that are never cached. */
	public static function here() {
		if ( null === self::$here ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- locate() accepts only codes of two letters.
			$found = self::locate( $_SERVER, Liberonda_Privacy_Logger::anonymize_ip( Liberonda_Privacy_Logger::get_client_ip() ), array(
				'source' => Liberonda_Privacy_Settings::get( 'geo', 'source' ),
				'proxy'  => (bool) apply_filters( 'liberonda_privacy_trust_proxy_headers', false ),
			), self::database( 'country' ), self::database( 'region' ) );
			/** Where the visitor is: { country: 'US', region: 'US-CA' or '', by }. Empty when unknown. */
			self::$here = array_merge( $found, array_intersect_key( (array) apply_filters( 'liberonda_privacy_geo_location', $found ), $found ) );
		}
		return self::$here;
	}

	public static function flush() {
		self::$here = null;
	}

	public static function database( $name ) {
		return new Liberonda_Privacy_Geo_Database( __DIR__ . '/' . $name . '.dat' );
	}

	/**
	 * @param array                  $server   $_SERVER.
	 * @param string                 $ip       Address, already shortened.
	 * @param array                  $settings { source, proxy: the address comes from a declared proxy }.
	 * @param Liberonda_Privacy_Geo_Database      $countries
	 * @param Liberonda_Privacy_Geo_Database|null $regions
	 */
	public static function locate( $server, $ip, $settings, $countries, $regions = null ) {
		$source = isset( $settings['source'] ) ? $settings['source'] : 'database';
		if ( isset( self::HEADERS[ $source ] ) ) {
			list( $c, $r ) = self::HEADERS[ $source ];
			$country       = self::country( isset( $server[ $c ] ) ? $server[ $c ] : '' );
			$region        = isset( $server[ $r ] ) && self::has_regions( $country ) && preg_match( '/^[A-Z]{2}$/', (string) $server[ $r ] ) ? $country . '-' . $server[ $r ] : '';
			// Never fall back to the address: here it may be that of the content network.
			return self::answer( $country, $region, $country ? $source : 'unknown' );
		}
		// The address of an undeclared proxy would give every visitor the country of the proxy.
		if ( empty( $settings['proxy'] ) && self::proxy_signs( $server ) ) {
			return self::answer( '', '', 'proxy' );
		}
		$country = self::country( $countries->find( $ip ) );
		$region  = $regions && self::has_regions( $country ) ? $regions->find( $ip ) : '';
		return self::answer( $country, 0 === strpos( $region, $country . '-' ) ? $region : '', $country ? 'database' : 'unknown' );
	}

	/** Countries whose states or provinces have laws of their own. */
	public static function has_regions( $country ) {
		return in_array( $country, array( 'US', 'CA' ), true );
	}

	public static function proxy_signs( $server ) {
		return array_keys( array_intersect_key( array_filter( $server ), array_flip( self::PROXY ) ) );
	}

	/** XX (unknown), T1 (Tor), EU, AP and A1 to A9 are no countries. */
	private static function country( $code ) {
		$code = is_string( $code ) ? strtoupper( trim( $code ) ) : '';
		return preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, array( 'XX', 'ZZ', 'EU', 'AP' ), true ) ? $code : '';
	}

	private static function answer( $country, $region, $by ) {
		return compact( 'country', 'region', 'by' );
	}

	/** Is the country looked up on this site, and not told by a content network? */
	public static function is_local() {
		return in_array( Liberonda_Privacy_Settings::get( 'geo', 'source' ), array( 'database', 'server', 'server_mm' ), true );
	}

	/** Does anything on this site depend on the country? If not, no browser asks. */
	public static function needed() {
		$needed = 'off' !== Liberonda_Privacy_Settings::get( 'geo', 'suggest' ) && (bool) Liberonda_Privacy_Editions::all();
		/** Return true when an extension needs the answer of POST liberonda-privacy/v1/where in the browser. */
		return (bool) apply_filters( 'liberonda_privacy_geo_needed', $needed );
	}

	/* --------------------------------------------------------------- REST */

	public static function routes() {
		// Public: tells a visitor their own country, nothing else; limited, never cached.
		Liberonda_Privacy_REST::open( 'POST', '/where', array( __CLASS__, 'rest_where' ) );
		Liberonda_Privacy_REST::admin( 'GET', '/geo', array( __CLASS__, 'rest_state' ) );
	}

	/**
	 * Where is this visitor? The browser sends a random word and trusts only the answer
	 * that repeats it: one that a cache kept for somebody else is recognised.
	 */
	public static function rest_where( WP_REST_Request $r ) {
		$word = is_string( $r['n'] ) && preg_match( '/^[a-z0-9]{8,40}$/i', $r['n'] ) ? $r['n'] : '';
		$here = Liberonda_Privacy_REST::throttle( 'where', 120 ) ? self::here() : self::answer( '', '', 'unknown' );
		$out  = new WP_REST_Response( array( 'n' => $word ) + $here );
		$out->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $out;
	}

	/** What the panel shows: what we see of this administrator and how old the list is. */
	public static function rest_state() {
		$info = self::database( 'country' )->info();
		return array(
			'here'   => self::here(),
			'name'   => self::here()['country'] ? Liberonda_Privacy_Editions::name( self::here()['region'] ? self::here()['region'] : self::here()['country'], get_user_locale() ) : '',
			'date'   => $info ? $info['date'] : '',
			'old'    => self::is_old(),
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only the names are used.
			'proxy'  => self::proxy_signs( $_SERVER ),
			'credit' => self::CREDIT,
		);
	}

	/* ------------------------------------------------------------- Checks */

	private static function is_old() {
		$info = self::database( 'country' )->info();
		return ! $info || strtotime( $info['date'] ) < time() - self::OLD * 30 * DAY_IN_SECONDS;
	}

	public static function checks( $items ) {
		if ( ! self::needed() ) {
			return $items;
		}
		$add = function ( $id, $status, $title, $why ) use ( &$items ) {
			$items[] = array( 'id' => $id, 'area' => 'documents', 'status' => $status, 'title' => $title, 'why' => $why, 'law' => '', 'fix' => null );
		};
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only the names are used.
		if ( 'database' === Liberonda_Privacy_Settings::get( 'geo', 'source' ) && self::proxy_signs( $_SERVER ) && ! apply_filters( 'liberonda_privacy_trust_proxy_headers', false ) ) {
			$add( 'geo_proxy', 'warn', __( 'The country of visitors cannot be found', 'liberonda-privacy' ), __( 'Your site seems to be behind a content network or a proxy, so every visitor would appear to be where that service is. Until you say which one it is, everybody reads the general documents. Choose it in Legal documents, “Who reads which”.', 'liberonda-privacy' ) );
		} elseif ( self::is_old() ) {
			$add( 'geo_old', 'info', __( 'The list of countries is more than six months old', 'liberonda-privacy' ), __( 'Some addresses have changed country since then. Update the plugin to get the new list.', 'liberonda-privacy' ) );
		}
		return $items;
	}
}
