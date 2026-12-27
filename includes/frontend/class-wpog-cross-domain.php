<?php
/**
 * The same notice on other websites of the owner, WordPress or not.
 *
 * Those sites load one script from this one:
 *   <script src="https://this-site/wp-json/wpog/v1/consent-bridge"></script>
 * It contains this site's configuration followed by the same files that run
 * here. The cookie belongs to the other domain; the choice is logged here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Cross_Domain {

	const OPTION = 'wpog_cross_domains';
	/** Published address: other sites have it in their pages. */
	const NS     = 'wpog/v1';
	const ROUTE  = '/consent-bridge';

	/** @var string|null Script of this request, printed instead of a JSON body. */
	private static $script = null;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve' ), 20, 4 );
		add_action( 'wpog_import', array( __CLASS__, 'import' ) );
	}

	public static function routes() {
		$open = array( 'permission_callback' => '__return_true' );
		register_rest_route( self::NS, self::ROUTE, $open + array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'script' ) ) );
		register_rest_route( self::NS, self::ROUTE . '/log', $open + array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'receive' ) ) );

		WPOG_REST::admin( 'GET', '/cross-domains', array( __CLASS__, 'payload' ) );
		WPOG_REST::admin( 'PUT', '/cross-domains', function ( WP_REST_Request $r ) {
			$body = $r->get_json_params();
			self::save( isset( $body['domains'] ) ? $body['domains'] : array() );
			return self::payload();
		} );
	}

	/* ---------- Allowed domains ---------- */

	/** List of { domain, active }. */
	public static function domains() {
		$list = get_option( self::OPTION, array() );
		return self::sanitize( $list );
	}

	public static function save( $list ) {
		update_option( self::OPTION, self::sanitize( $list ) );
	}

	public static function import( $options ) {
		if ( isset( $options[ self::OPTION ] ) ) {
			self::save( $options[ self::OPTION ] );
		}
	}

	private static function sanitize( $list ) {
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $row ) {
			$domain = is_array( $row ) && isset( $row['domain'] ) && is_string( $row['domain'] ) ? strtolower( trim( $row['domain'] ) ) : '';
			// People paste addresses; only the host counts.
			$domain = preg_replace( '#^[a-z][a-z0-9+.\-]*://#', '', $domain );
			$domain = ltrim( preg_replace( '#[/?\#:].*$#', '', $domain ), '.' );
			if ( preg_match( '/^(\*\.)?[\p{L}\p{N}]([\p{L}\p{N}\-]*[\p{L}\p{N}])?(\.[\p{L}\p{N}]([\p{L}\p{N}\-]*[\p{L}\p{N}])?)*$/u', $domain ) ) {
				$out[ $domain ] = array( 'domain' => $domain, 'active' => empty( $row['active'] ) ? 0 : 1 );
			}
		}
		return array_values( $out );
	}

	public static function payload() {
		return array(
			'domains' => self::domains(),
			'url'     => self::url(),
			'snippet' => '<script src="' . esc_url( self::url() ) . '"></script>', // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- text to copy into another site.
		);
	}

	public static function url() {
		return rest_url( self::NS . self::ROUTE );
	}

	/** example.com also covers www.example.com; *.example.com covers every subdomain. */
	public static function is_allowed( $origin ) {
		$host = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		foreach ( self::domains() as $row ) {
			if ( ! $row['active'] ) {
				continue;
			}
			$base = preg_replace( '/^\*\./', '', $row['domain'] );
			if ( $host === $base || 'www.' . $base === $host
				|| ( $base !== $row['domain'] && substr( $host, -strlen( $base ) - 1 ) === '.' . $base ) ) {
				return true;
			}
		}
		return false;
	}

	/** Origin of the calling page. A plain script element only sends the referrer. */
	private static function origin( $with_referer ) {
		$header = '';
		if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
			$header = esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
		} elseif ( $with_referer && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$header = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		}
		$p = wp_parse_url( $header );
		return empty( $p['scheme'] ) || empty( $p['host'] ) ? '' : $p['scheme'] . '://' . $p['host'] . ( empty( $p['port'] ) ? '' : ':' . $p['port'] );
	}

	/* ---------- Script ---------- */

	public static function script( WP_REST_Request $r ) {
		$origin = self::origin( true );
		if ( '' !== $origin && ! self::is_allowed( $origin ) ) {
			self::$script = '/* OpenGDPR: this domain is not in the list of allowed domains. */';
			return new WP_REST_Response( null, 403 );
		}
		$locale = WPOG_Languages::known( $r['lang'] );
		self::$script = WPOG_Languages::in( $locale ? $locale : WPOG_Languages::owner(), array( __CLASS__, 'build' ) );
		return new WP_REST_Response( null, 200 );
	}

	public static function build() {
		$config             = WPOG_Public::config();
		$config['endpoint'] = rest_url( self::NS . self::ROUTE . '/log' );
		$config['notice']   = WPOG_Notices::remember( $config );
		// Page rules of this site mean nothing on another one.
		$config['auto']  = true;
		$config['legal'] = false;

		$js = 'window.WPOG_CONFIG=' . WPOG_Public::json( $config ) . ';'
			// Loaded twice, or on a page that already has a gate: keep the first one.
			. 'if(!window.WPOG_GATE){window.WPOG_GATE={config:' . WPOG_Public::json( self::gate_config() ) . '};' . "\n"
			. WPOG_Blocker::file( 'gate.min.js' ) . apply_filters( 'wpog_gate_script', '' ) . "}\n"
			. '(function(){var s=document.createElement("style");s.textContent=' . WPOG_Public::json( WPOG_Design::css() ) . ';(document.head||document.documentElement).appendChild(s);}());' . "\n";
		return $js . WPOG_Blocker::file( 'consent.min.js' );
	}

	/**
	 * Settings of gate.js for a page this plugin does not produce. Code written
	 * by hand is released when it is marked like this:
	 *   <script type="text/plain" data-wpog-key="bridge" data-wpog-service="google-analytics" data-wpog-url="https://…"></script>
	 */
	private static function gate_config() {
		$services = array();
		$known    = array();
		foreach ( WPOG_Services::library() as $slug => $unused ) {
			$s = WPOG_Services::get( $slug );
			if ( $s['active'] ) {
				$row = array( 'slug' => $slug, 'category' => $s['category'], 'domains' => array_values( $s['domains'] ) );
				if ( WPOG_Signals::is_free( $slug ) ) {
					$row['free'] = 1;
				}
				$services[] = $row;
			} elseif ( WPOG_Services::needs_consent( $slug ) && $s['domains'] ) {
				$known[ $s['category'] ][] = implode( ' ', $s['domains'] );
			}
		}
		$general = WPOG_Settings::get( 'general' );
		return WPOG_Consent::cookie_config() + array(
			'send'         => array( rest_url( self::NS . self::ROUTE . '/log' ) ),
			'key'          => 'bridge',
			'version'      => (string) $general['policy_version'],
			'duration'     => WPOG_Consent::duration(),
			'gpc'          => (bool) $general['respect_gpc'],
			'placeholders' => (bool) $general['placeholders'],
			'open'         => false,
			'own'          => array(),
			'services'     => $services,
			'known'        => (object) array_map( function ( $list ) {
				return implode( ' ', $list );
			}, $known ),
		);
	}

	/** Print the script as it is, and let allowed domains read the answers. */
	public static function serve( $served, $result, $request, $server ) {
		if ( 0 !== strpos( $request->get_route(), '/' . self::NS . self::ROUTE ) ) {
			return $served;
		}
		// The REST API answers any origin by default; this route answers the listed ones.
		$origin = self::origin( false );
		if ( '' !== $origin && self::is_allowed( $origin ) ) {
			$server->send_header( 'Access-Control-Allow-Origin', $origin );
		} else {
			$server->remove_header( 'Access-Control-Allow-Origin' );
		}
		$server->remove_header( 'Access-Control-Allow-Credentials' );
		$server->send_header( 'Vary', 'Origin' );
		if ( null === self::$script ) {
			return $served;
		}
		$server->send_header( 'Content-Type', 'application/javascript; charset=utf-8' );
		$server->send_header( 'Cache-Control', 'private, max-age=300' );
		// A page of another origin may load it even under a strict resource policy.
		$server->send_header( 'Cross-Origin-Resource-Policy', 'cross-origin' );
		if ( 'HEAD' !== $request->get_method() ) {
			echo self::$script; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JavaScript built above.
		}
		self::$script = null;
		return true;
	}

	/* ---------- Log ---------- */

	public static function receive( WP_REST_Request $r ) {
		$origin = self::origin( false );
		if ( ! self::is_allowed( $origin ) ) {
			return new WP_Error( 'wpog_origin', 'This domain is not allowed.', array( 'status' => 403 ) );
		}
		$sent    = json_decode( $r->get_body(), true );
		$data    = WPOG_Consent::validate( $sent );
		$context = $data ? WPOG_Consent::context( $sent ) : null;
		if ( ! $context ) {
			return new WP_Error( 'wpog_payload', 'Invalid consent.', array( 'status' => 400 ) );
		}
		if ( ! WPOG_REST::throttle( 'bridge', 120 ) ) {
			return new WP_Error( 'wpog_throttled', 'Too many requests.', array( 'status' => 429 ) );
		}
		WPOG_Consent::record( $data, $context + array( 'site' => strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) ) ) );
		return array( 'ok' => true );
	}
}
