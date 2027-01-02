<?php
/**
 * The same notice on other websites of the owner, WordPress or not.
 *
 * Those sites load one script from this one:
 *   <script src="https://this-site/wp-json/liberonda-privacy/v1/consent-bridge"></script>
 * It contains this site's configuration followed by the same files that run
 * here. The cookie belongs to the other domain; the choice is logged here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Cross_Domain {

	const OPTION = 'liberonda_privacy_cross_domains';
	/** Published address: other sites have it in their pages. */
	const NS     = 'liberonda-privacy/v1';
	const ROUTE  = '/consent-bridge';

	/** @var string|null Script of this request, printed instead of a JSON body. */
	private static $script = null;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve' ), 20, 4 );
		add_action( 'liberonda_privacy_import', array( __CLASS__, 'import' ) );
	}

	public static function routes() {
		// Public: other sites of the owner load these in the browsers of their visitors, who have no account here.
		// The script holds only what the notice shows. The log accepts the listed domains, a valid choice and so many an hour.
		$open = array( 'permission_callback' => '__return_true' );
		register_rest_route( self::NS, self::ROUTE, $open + array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'script' ) ) );
		register_rest_route( self::NS, self::ROUTE . '/log', $open + array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'receive' ) ) );

		Liberonda_Privacy_REST::admin( 'GET', '/cross-domains', array( __CLASS__, 'payload' ) );
		Liberonda_Privacy_REST::admin( 'PUT', '/cross-domains', function ( WP_REST_Request $r ) {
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
		if ( ! Liberonda_Privacy_REST::throttle( 'bridge-script', 1000 ) ) {
			self::$script = '/* Liberonda Privacy: too many requests. */';
			return new WP_REST_Response( null, 429 );
		}
		$origin = self::origin( true );
		if ( '' !== $origin && ! self::is_allowed( $origin ) ) {
			self::$script = '/* Liberonda Privacy: this domain is not in the list of allowed domains. */';
			return new WP_REST_Response( null, 403 );
		}
		$locale = Liberonda_Privacy_Languages::known( $r['lang'] );
		self::$script = Liberonda_Privacy_Languages::in( $locale ? $locale : Liberonda_Privacy_Languages::owner(), array( __CLASS__, 'build' ) );
		return new WP_REST_Response( null, 200 );
	}

	public static function build() {
		$config             = Liberonda_Privacy_Public::config();
		$config['endpoint'] = rest_url( self::NS . self::ROUTE . '/log' );
		$config['notice']   = Liberonda_Privacy_Notices::remember( $config );
		// Page rules of this site mean nothing on another one.
		$config['auto']  = true;
		$config['legal'] = false;

		$js = 'window.liberondaPrivacyConfig=' . Liberonda_Privacy_Public::json( $config ) . ';'
			// Loaded twice, or on a page that already has a gate: keep the first one.
			. 'if(!window.liberondaPrivacyGate){window.liberondaPrivacyGate={config:' . Liberonda_Privacy_Public::json( self::gate_config() ) . '};' . "\n"
			. Liberonda_Privacy_Blocker::file( 'gate.min.js' ) . apply_filters( 'liberonda_privacy_gate_script', '' ) . "}\n"
			. '(function(){var s=document.createElement("style");s.textContent=' . Liberonda_Privacy_Public::json( Liberonda_Privacy_Design::css() ) . ';(document.head||document.documentElement).appendChild(s);}());' . "\n";
		return $js . Liberonda_Privacy_Blocker::file( 'consent.min.js' );
	}

	/**
	 * Settings of gate.js for a page this plugin does not produce. Code written
	 * by hand is released when it is marked like this:
	 *   <script type="text/plain" data-lbp-key="bridge" data-lbp-service="google-analytics" data-lbp-url="https://…"></script>
	 */
	private static function gate_config() {
		$services = array();
		$known    = array();
		foreach ( Liberonda_Privacy_Services::library() as $slug => $unused ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			if ( $s['active'] ) {
				$row = array( 'slug' => $slug, 'category' => $s['category'], 'domains' => array_values( $s['domains'] ) );
				if ( Liberonda_Privacy_Signals::is_free( $slug ) ) {
					$row['free'] = 1;
				}
				$services[] = $row;
			} elseif ( Liberonda_Privacy_Services::needs_consent( $slug ) && $s['domains'] ) {
				$known[ $s['category'] ][] = implode( ' ', $s['domains'] );
			}
		}
		$general = Liberonda_Privacy_Settings::get( 'general' );
		return Liberonda_Privacy_Consent::cookie_config() + array(
			'send'         => array( rest_url( self::NS . self::ROUTE . '/log' ) ),
			'key'          => 'bridge',
			'version'      => (string) $general['policy_version'],
			'duration'     => Liberonda_Privacy_Consent::duration(),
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
			return new WP_Error( 'liberonda_privacy_origin', 'This domain is not allowed.', array( 'status' => 403 ) );
		}
		$sent    = strlen( $r->get_body() ) > 65536 ? null : json_decode( $r->get_body(), true );
		$data    = Liberonda_Privacy_Consent::validate( $sent );
		$context = $data ? Liberonda_Privacy_Consent::context( $sent ) : null;
		if ( ! $context ) {
			return new WP_Error( 'liberonda_privacy_payload', 'Invalid consent.', array( 'status' => 400 ) );
		}
		if ( ! Liberonda_Privacy_REST::throttle( 'bridge', 120 ) ) {
			return new WP_Error( 'liberonda_privacy_throttled', 'Too many requests.', array( 'status' => 429 ) );
		}
		Liberonda_Privacy_Consent::record( $data, $context + array( 'site' => strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) ) ) );
		return array( 'ok' => true );
	}
}
