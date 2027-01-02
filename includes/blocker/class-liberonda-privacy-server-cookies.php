<?php
/**
 * Holds back cookies that the server itself sends, if the owner asks for it.
 *
 * Only headers change, never the page. On an answer that a cache may keep, the
 * choice of the visitor is not looked at and the cookie is always left out:
 * otherwise one person's choice would be served to others.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Server_Cookies {

	/** Names held back, for the owner: { name: { service, path, day } }. */
	const NOTES = 'liberonda_privacy_server_cookies';

	/** Logins, sessions, carts, protection and load balancers: without them the site breaks. */
	const KEEP = '/^(wordpress_|wp-|wp_|woocommerce_|wc_|PHPSESSID$|JSESSIONID$|liberonda_privacy_|__cf|_cf|cf_|cf-|AWSALB|AWSELB|ARRAffinity|SERVERID|BIGip|incap_|visid_incap|ak_bmsc|bm_|__Host-|__Secure-|pll_language$|comment_author)/i';

	public static function init() {
		add_action( 'rest_api_init', function () {
			Liberonda_Privacy_REST::admin( 'GET', '/server-cookies', array( __CLASS__, 'notes' ) );
		} );
		// Not earlier: reading a setting while the modules start would close the list of fields before the others have added theirs.
		add_action( 'init', array( __CLASS__, 'listen' ), 1 );
	}

	public static function listen() {
		if ( Liberonda_Privacy_Settings::get( 'general', 'server_cookies' ) && ( ! is_admin() || wp_doing_ajax() ) ) {
			// PHP calls it just before the headers leave, whether for a page, an answer to a script or a redirect.
			header_register_callback( array( __CLASS__, 'watch' ) );
		}
	}

	public static function watch() {
		if ( ! Liberonda_Privacy_Settings::get( 'general', 'enabled' ) || ! Liberonda_Privacy_Settings::get( 'general', 'blocking' ) || Liberonda_Privacy_Scanner::is_probe() ) {
			return;
		}
		$lines = array();
		$fresh = 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) || wp_doing_ajax(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'set-cookie:' ) ) {
				$lines[] = trim( substr( $header, 11 ) );
			}
			$fresh = $fresh || preg_match( '/^cache-control:.*\bno-store\b/i', $header );
		}
		$out = $lines ? self::sort( $lines, $fresh ) : null;
		if ( ! $out || ! $out['dropped'] ) {
			return;
		}
		header_remove( 'Set-Cookie' );
		foreach ( $out['kept'] as $line ) {
			header( 'Set-Cookie: ' . $line, false );
		}
		self::note( $out['dropped'] );
	}

	/**
	 * @param string[] $lines Contents of Set-Cookie headers.
	 * @param bool     $fresh No cache can keep this answer, so the choice of the visitor counts.
	 * @return array { kept: lines, dropped: { name: service } }
	 */
	public static function sort( $lines, $fresh ) {
		$out = array( 'kept' => array(), 'dropped' => array() );
		foreach ( $lines as $line ) {
			$c    = Liberonda_Privacy_Set_Cookie::parse( $line );
			$slug = $c && ! $c['deleted'] ? self::service( $c['name'] ) : '';
			if ( $slug && ! ( $fresh && Liberonda_Privacy_Consent::allowed( $slug ) ) ) {
				$out['dropped'][ $c['name'] ] = $slug;
			} else {
				$out['kept'][] = $line;
			}
		}
		return $out;
	}

	/** Service in use that needs consent and lists this name, or '' when the cookie may pass. */
	private static function service( $name ) {
		if ( preg_match( self::KEEP, $name ) || ! Liberonda_Privacy_Scanner::is_proof( array( 'type' => 'cookie', 'value' => $name ) ) ) {
			return '';
		}
		$found = '';
		foreach ( Liberonda_Privacy_Services::active() as $slug => $s ) {
			foreach ( $s['cookies'] as $c ) {
				if ( ( isset( $c['type'] ) && 'http' !== $c['type'] ) || ! preg_match( '/^' . str_replace( '\*', '.*', preg_quote( $c['name'], '/' ) ) . '$/', $name ) ) {
					continue;
				}
				// Shared with something the site needs.
				if ( ! Liberonda_Privacy_Services::needs_consent( $slug ) || Liberonda_Privacy_Signals::is_free( $slug ) || in_array( $slug, array_merge( Liberonda_Privacy_Checks::PAYMENTS, Liberonda_Privacy_Checks::CAPTCHAS ), true ) ) {
					return '';
				}
				$found = $slug;
			}
		}
		return $found;
	}

	/** At most one write a day for each name. */
	private static function note( $dropped ) {
		$notes = get_option( self::NOTES );
		$notes = is_array( $notes ) ? $notes : array();
		$today = gmdate( 'Y-m-d' );
		$new   = false;
		foreach ( $dropped as $name => $slug ) {
			if ( ! isset( $notes[ $name ] ) || $today !== $notes[ $name ]['day'] ) {
				$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
				unset( $notes[ $name ] );
				$notes[ $name ] = array( 'service' => $slug, 'path' => substr( $path, 0, 190 ), 'day' => $today );
				$new            = true;
			}
		}
		if ( $new ) {
			update_option( self::NOTES, array_slice( $notes, -20, null, true ), false );
		}
	}

	/** For the settings, latest first. */
	public static function notes() {
		$out   = array();
		$notes = get_option( self::NOTES );
		foreach ( array_reverse( is_array( $notes ) ? $notes : array(), true ) as $name => $n ) {
			$s     = Liberonda_Privacy_Services::get( $n['service'] );
			$out[] = array( 'name' => $name, 'service' => $s ? $s['name'] : $n['service'], 'path' => $n['path'], 'day' => $n['day'] );
		}
		return $out;
	}
}
