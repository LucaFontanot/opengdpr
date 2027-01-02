<?php
/**
 * Finds out which services and cookies the site uses.
 *
 * Two sources: the HTML of representative pages, read by the server, and a
 * hidden frame in the administrator's browser, where scripts really run. In the
 * frame nothing is blocked; the address works only for a logged-in
 * administrator and expires.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Scanner {

	const STATE  = 'liberonda_privacy_scan_state';
	const PARAM  = 'liberonda_privacy_scan';
	const TYPES  = array( 'script', 'iframe', 'img', 'link', 'request', 'local', 'cookie', 'localStorage', 'sessionStorage', 'indexedDB', 'cacheStorage' );

	/** Names kept by the browser, and the kind of cookie they are in the list of services. */
	const STORED = array( 'cookie' => 'http', 'localStorage' => 'local', 'sessionStorage' => 'session', 'indexedDB' => 'local', 'cacheStorage' => 'local' );

	/**
	 * new       to be sorted
	 * resolved  belongs to a service
	 * ignored   set aside by the administrator
	 * gone      not met in the last two complete scans
	 * kept      gone, but the administrator says it is still in use
	 * aside     only lies in the administrator's browser, no page was seen writing it
	 */
	const STATUS = array( 'new', 'resolved', 'ignored', 'gone', 'kept', 'aside' );

	/** Complete scans without an item before it counts as gone. */
	const MISSES = 2;

	/** Cookie that marks the requests of the administrator's browser during a scan. */
	const RUN = 'liberonda_privacy_scan_run';

	/** Outcome of a page, for the server and for the browser. */
	const WAITING = 0;
	const READ    = 1;
	const FAILED  = 2;
	const ABSENT  = 3;

	/** Cookies and keys that only administrators get, or that test whether storage works. */
	const SKIP = '/^(wp-wpml_current_admin|wp-saving-post|tk_ai$|wordpress_(test_cookie|logged_in_|sec_|[0-9a-f]{32})|liberonda_privacy_scan_run$|XDEBUG|_wp_session|__wpDataTest|wc-blocks_dismissed_|WP_DATA_|elementor_onboarding_|uagSvgConfirmation$)/';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'prepare_probe' ), 0 );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with a signature in is_run().
		if ( isset( $_COOKIE[ self::RUN ] ) ) {
			add_action( 'shutdown', array( __CLASS__, 'watch_request' ), 0 );
		}
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'liberonda_privacy_scan';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hash char(32) NOT NULL,
			type varchar(20) NOT NULL,
			value varchar(500) NOT NULL,
			domain varchar(191) NOT NULL DEFAULT '',
			service varchar(100) NOT NULL DEFAULT '',
			category varchar(20) NOT NULL DEFAULT '',
			hint text,
			status varchar(20) NOT NULL DEFAULT 'new',
			pages longtext,
			detail text,
			missed tinyint(3) unsigned NOT NULL DEFAULT 0,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hash (hash),
			KEY status (status)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	/* ───────── Probe ───────── */

	/** Is this page being shown to the scan? */
	public static function is_probe() {
		static $probe = null;
		if ( null === $probe ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the value is the nonce.
			$token = isset( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
			$probe = '' !== $token && current_user_can( Liberonda_Privacy_REST::CAP ) && wp_verify_nonce( $token, 'liberonda_privacy_scan' );
		}
		return $probe;
	}

	public static function prepare_probe() {
		if ( ! self::is_probe() ) {
			return;
		}
		foreach ( array( 'DONOTCACHEPAGE', 'DONOTMINIFY', 'DONOTROCKETOPTIMIZE' ) as $constant ) {
			if ( ! defined( $constant ) ) {
				define( $constant, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- names read by cache plugins.
			}
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'show_admin_bar', '__return_false' );
		// The checkout is worth seeing even with an empty cart.
		add_filter( 'woocommerce_checkout_redirect_empty_cart', '__return_false' ); // phpcs:ignore WordPress.NamingConventions -- WooCommerce filter.
		add_filter( 'wp_redirect', array( __CLASS__, 'follow_redirect' ) );
	}

	/** A redirect to another page of the site is still part of the scan. */
	public static function follow_redirect( $location ) {
		$host = strtolower( (string) wp_parse_url( $location, PHP_URL_HOST ) );
		if ( '' !== $host && ! in_array( $host, Liberonda_Privacy_Services::own_hosts(), true ) ) {
			return $location;
		}
		return add_query_arg( self::PARAM, rawurlencode( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) ), $location ); // phpcs:ignore WordPress.Security -- verified by is_probe().
	}

	/** Script appended to the gate during a scan. */
	public static function probe() {
		$admin = wp_parse_url( admin_url() );
		$data  = array(
			'token'  => sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ), // phpcs:ignore WordPress.Security -- verified by is_probe().
			'url'    => remove_query_arg( self::PARAM, self::current_url() ),
			'origin' => $admin['scheme'] . '://' . $admin['host'] . ( isset( $admin['port'] ) ? ':' . $admin['port'] : '' ),
		);
		return "\nwindow.liberondaPrivacyProbe=" . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ";\n" . Liberonda_Privacy_Blocker::file( 'probe.js' );
	}

	private static function current_url() {
		$home = wp_parse_url( home_url() );
		$path = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path;
	}

	/* ───────── Requests of the browser during a scan ───────── */

	/**
	 * Scripts cannot see HttpOnly cookies, nor those set by the answer to a
	 * request in the background. While the scan runs, the administrator's
	 * browser carries a signed cookie and the server notes what it sets.
	 */
	private static function mark_browser() {
		$until = time() + 30 * MINUTE_IN_SECONDS;
		self::send_mark( get_current_user_id() . '.' . $until . '.' . self::sign( get_current_user_id(), $until ), $until );
	}

	private static function unmark_browser() {
		if ( isset( $_COOKIE[ self::RUN ] ) ) {
			self::send_mark( '', 1 );
		}
	}

	private static function send_mark( $value, $until ) {
		if ( ! headers_sent() ) {
			setcookie( self::RUN, $value, array( 'expires' => $until, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		}
	}

	private static function sign( $user, $until ) {
		return substr( wp_hash( 'liberonda_privacy_scan_run|' . $user . '|' . $until ), 0, 32 );
	}

	/** Whether the request carries the mark of a scan started by its own user. */
	private static function is_run() {
		$parts = explode( '.', isset( $_COOKIE[ self::RUN ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::RUN ] ) ) : '' );
		return 3 === count( $parts ) && (int) $parts[1] > time() && hash_equals( self::sign( (int) $parts[0], (int) $parts[1] ), $parts[2] );
	}

	/** At the end of a request made during a scan: the cookies it set. */
	public static function watch_request() {
		$from = wp_get_raw_referer();
		// The pages of the administration have cookies that no visitor gets.
		if ( ! self::is_run() || ( ! self::is_probe() && ( ! $from || 0 === strpos( $from, admin_url() ) || false !== strpos( $from, 'wp-login.php' ) ) ) ) {
			return;
		}
		$get = isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'];
		self::note_cookies( Liberonda_Privacy_Set_Cookie::being_sent(), self::is_probe() ? self::current_url() : $from, $get && ! self::is_probe() ? self::current_url() : '' );
	}

	/**
	 * Cookies set for the logged-in administrator. Whether everybody gets them
	 * is known when the server, without a login, asks for the same address.
	 *
	 * @param array[] $cookies Rows of Liberonda_Privacy_Set_Cookie.
	 * @param string  $page    Page that made the request.
	 * @param string  $request Address to ask for again, if it was a GET in the background.
	 */
	public static function note_cookies( $cookies, $page, $request = '' ) {
		foreach ( $cookies as $c ) {
			$f = $c['deleted'] ? null : self::identify( 'cookie', substr( sanitize_text_field( $c['name'] ), 0, 500 ) );
			if ( $f ) {
				self::store( $f, $page, self::cookie_detail( $c ) + array( 'who' => 'member', 'request' => esc_url_raw( $request ) ) );
			}
		}
	}

	private static function cookie_detail( $c ) {
		return array( 'seconds' => $c['seconds'], 'domain' => $c['domain'], 'http_only' => $c['http_only'], 'by' => 'server' );
	}

	/** Ask again, without a login, for the addresses that set a cookie in the background. */
	private static function replay() {
		global $wpdb;
		$asked = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, value, detail FROM %i WHERE type = 'cookie' AND detail LIKE %s", self::table(), '%' . $wpdb->esc_like( '"request"' ) . '%' ) ) as $row ) {
			$detail = (array) json_decode( (string) $row->detail, true );
			$url    = isset( $detail['request'] ) ? (string) $detail['request'] : '';
			if ( isset( $detail['who'] ) && 'member' === $detail['who'] && self::is_own( $url ) && $asked < 10 ) {
				$asked++;
				$response = wp_remote_get( $url, array( 'timeout' => 8 ) + self::request() );
				if ( ! is_wp_error( $response ) && in_array( $row->value, wp_list_pluck( wp_list_filter( Liberonda_Privacy_Set_Cookie::of_response( $response ), array( 'deleted' => false ) ), 'name' ), true ) ) {
					$detail['who'] = 'anyone';
				}
			}
			// The address can hold data of the request: it is not kept.
			unset( $detail['request'] );
			$wpdb->update( self::table(), array( 'detail' => wp_json_encode( $detail ) ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		}
	}

	private static function request() {
		return array(
			'timeout'     => 20,
			// Followed by hand, as long as they stay on this site.
			'redirection' => 0,
			'user-agent'  => 'Liberonda Privacy site scan',
			/** Local sites often use certificates the server does not trust. */
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions -- core filter.
		);
	}

	/* ───────── Analysis ───────── */

	/** Services and unknown hosts in the HTML of a page, blocked elements included. */
	public static function analyse( $html ) {
		$items = array();
		$add   = function ( $type, $url ) use ( &$items ) {
			if ( is_string( $url ) && preg_match( '#^(https?:)?//#i', trim( $url ) ) ) {
				$items[] = array( 'type' => $type, 'value' => trim( $url ) );
			}
		};
		$types = array( 'SCRIPT' => 'script', 'IFRAME' => 'iframe', 'IMG' => 'img', 'EMBED' => 'iframe' );
		$tags  = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$name = $tags->get_tag();
			$rest = $tags->get_attribute( 'data-lbp-rest' );
			foreach ( is_string( $rest ) ? (array) json_decode( $rest, true ) : array() as $value ) {
				$add( isset( $types[ $name ] ) ? $types[ $name ] : 'img', $value );
			}
			if ( isset( $types[ $name ] ) ) {
				foreach ( array( 'data-lbp-url', 'src', 'data-src', 'data-lazy-src' ) as $attribute ) {
					$add( $types[ $name ], $tags->get_attribute( $attribute ) );
				}
				if ( 'SCRIPT' === $name && ! Liberonda_Privacy_Blocker::is_own_id( $tags->get_attribute( 'id' ) ) ) {
					$src = $tags->get_attribute( 'data-lbp-url' );
					$src = $src ? $src : $tags->get_attribute( 'src' );
					if ( is_string( $src ) ) {
						$path = (string) wp_parse_url( $src, PHP_URL_PATH );
						if ( in_array( (string) wp_parse_url( $src, PHP_URL_HOST ), Liberonda_Privacy_Services::own_hosts(), true ) ) {
							$items[] = array( 'type' => 'local', 'value' => $path );
						}
					} else {
						$slug = Liberonda_Privacy_Services::match_inline( $tags->get_modifiable_text() );
						if ( $slug ) {
							$items[] = array( 'type' => 'inline', 'value' => $slug );
						}
					}
				}
			} elseif ( 'LINK' === $name && preg_match( '/stylesheet|preload|preconnect|dns-prefetch/i', (string) $tags->get_attribute( 'rel' ) ) ) {
				$add( 'link', $tags->get_attribute( 'data-lbp-url' ) );
				$add( 'link', $tags->get_attribute( 'href' ) );
			} elseif ( 'STYLE' === $name && preg_match_all( '#(?:@import\s+(?:url\()?|url\()\s*["\']?((?:https?:)?//[^"\')\s;]+)#i', $tags->get_modifiable_text() . ' ' . $tags->get_attribute( 'data-lbp-css' ), $m ) ) {
				foreach ( $m[1] as $url ) {
					$add( 'link', $url );
				}
			}
		}
		return $items;
	}

	/** On a host of this site, and on a port where the site answers. */
	public static function is_own( $url ) {
		$port = function ( $address ) {
			$p = wp_parse_url( $address );
			return isset( $p['port'] ) ? (int) $p['port'] : ( isset( $p['scheme'] ) && 'http' === strtolower( $p['scheme'] ) ? 80 : 443 );
		};
		return $url && in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), Liberonda_Privacy_Services::own_hosts(), true )
			&& in_array( $port( $url ), array( 80, 443, $port( home_url() ), $port( site_url() ) ), true );
	}

	/** Read one page as an anonymous visitor and record what it contains. */
	public static function scan_url( $url ) {
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! self::is_own( $url ) ) {
			return new WP_Error( 'liberonda_privacy_foreign_url', __( 'Only pages of this site can be scanned.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		list( $response, $cookies ) = self::fetch( $url, self::request() );
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			self::mark( $url, 'server', in_array( $code, array( 404, 410 ), true ) ? self::ABSENT : self::FAILED );
			// Not an error for the scan: the browser frame reads the same page.
			return array( 'url' => $url, 'read' => false, 'found' => 0, 'reason' => is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code );
		}
		$found = self::ingest( $url, self::analyse( wp_remote_retrieve_body( $response ) ) );
		foreach ( $cookies as $c ) {
			$f = $c['deleted'] ? null : self::identify( 'cookie', substr( sanitize_text_field( $c['name'] ), 0, 500 ) );
			if ( $f ) {
				self::store( $f, $url, self::cookie_detail( $c ) + array( 'who' => 'anyone' ) );
				$found++;
			}
		}
		self::mark( $url, 'server', self::READ );
		return array( 'url' => $url, 'read' => true, 'found' => $found );
	}

	/**
	 * Ask for a page of this site, following redirects that stay on it.
	 *
	 * @return array { answer or WP_Error, cookies of all the answers as in Liberonda_Privacy_Set_Cookie }
	 */
	public static function fetch( $url, $args ) {
		$cookies = array();
		for ( $i = 0; ; $i++ ) {
			$carry = array();
			foreach ( $cookies as $c ) {
				if ( ! $c['deleted'] ) {
					$carry[ $c['name'] ] = '1';
				}
			}
			$response = wp_remote_get( $url, array( 'redirection' => 0, 'cookies' => $carry ) + $args );
			if ( is_wp_error( $response ) ) {
				break;
			}
			foreach ( Liberonda_Privacy_Set_Cookie::of_response( $response ) as $c ) {
				$cookies[ $c['name'] ] = $c;
			}
			$to = wp_remote_retrieve_header( $response, 'location' );
			$to = is_string( $to ) && '' !== $to ? WP_Http::make_absolute_url( $to, $url ) : '';
			if ( $i >= 3 || ! in_array( wp_remote_retrieve_response_code( $response ), array( 301, 302, 303, 307, 308 ), true ) || ! self::is_own( $to ) ) {
				break;
			}
			$url = $to;
		}
		return array( $response, array_values( $cookies ) );
	}

	/**
	 * Record findings of one page. Known ones switch their service on, the
	 * others are listed for the administrator. Returns the number recorded.
	 */
	public static function ingest( $url, $items ) {
		$count = 0;
		foreach ( array_slice( (array) $items, 0, 500 ) as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['type'], $item['value'] ) || ! is_string( $item['value'] ) || ! is_string( $item['type'] ) ) {
				continue;
			}
			$finding = self::identify( $item['type'], substr( trim( sanitize_text_field( $item['value'] ) ), 0, 500 ) );
			if ( $finding && self::store( $finding, $url, self::clean_detail( $item ), ! empty( $item['aside'] ) ) ) {
				$count++;
			}
		}
		return $count;
	}

	/** What the browser says about a cookie: how long it lasts and which script wrote it. */
	private static function clean_detail( $item ) {
		$d   = isset( $item['detail'] ) && is_array( $item['detail'] ) ? $item['detail'] : array();
		$out = array();
		if ( isset( $d['seconds'] ) && is_numeric( $d['seconds'] ) ) {
			$out['seconds'] = max( 0, min( 10 * YEAR_IN_SECONDS, (int) $d['seconds'] ) );
		}
		if ( isset( $d['by'] ) && is_string( $d['by'] ) && '' !== $d['by'] ) {
			$out['by'] = 'page' === $d['by'] ? 'page' : substr( esc_url_raw( strtok( $d['by'], '?#' ), array( 'http', 'https' ) ), 0, 300 );
		}
		return $out;
	}

	/** { type, value, domain, service, category, hint } or null when irrelevant. */
	public static function identify( $type, $value ) {
		if ( '' === $value ) {
			return null;
		}
		$f = array( 'type' => $type, 'value' => $value, 'domain' => '', 'service' => '', 'category' => '', 'hint' => '' );
		if ( 'inline' === $type ) {
			$f['service'] = Liberonda_Privacy_Services::get( $value ) ? $value : '';
			$f['type']    = 'script';
			return $f['service'] ? $f : null;
		}
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}
		if ( 'local' === $type ) {
			$slug = Liberonda_Privacy_Services::match_url( '/' . ltrim( $value, '/' ) );
			return $slug ? array_merge( $f, array( 'type' => 'script', 'service' => $slug ) ) : null;
		}
		if ( isset( self::STORED[ $type ] ) ) {
			if ( preg_match( self::SKIP, $value ) ) {
				return null;
			}
			$f['service'] = (string) self::service_of_cookie( $value, $type );
			if ( ! $f['service'] ) {
				$row = Liberonda_Privacy_Cookie_Database::lookup( $value );
				if ( $row ) {
					$f['category'] = $row->category;
					$f['hint']     = trim( $row->platform . ': ' . $row->description, ': ' );
				}
			}
			return $f;
		}
		$host = strtolower( (string) wp_parse_url( 0 === strpos( $value, '//' ) ? 'https:' . $value : $value, PHP_URL_HOST ) );
		if ( '' === $host || in_array( $host, Liberonda_Privacy_Services::own_hosts(), true ) ) {
			return null;
		}
		$f['domain']  = $host;
		$f['service'] = (string) Liberonda_Privacy_Services::match_url( $value );
		if ( ! $f['service'] ) {
			$f['value'] = $host;
		} else {
			$f['value'] = strtok( $value, '?' );
		}
		return $f;
	}

	/** Service whose cookie list contains this name; services in use are preferred. */
	private static function service_of_cookie( $name, $type ) {
		$best = '';
		$len  = -1;
		foreach ( array( Liberonda_Privacy_Services::active(), Liberonda_Privacy_Services::library() ) as $services ) {
			foreach ( $services as $slug => $s ) {
				foreach ( $s['cookies'] as $c ) {
					if ( ( isset( $c['type'] ) ? $c['type'] : 'http' ) !== self::STORED[ $type ] || strlen( $c['name'] ) <= $len ) {
						continue;
					}
					if ( preg_match( '/^' . str_replace( '\*', '.*', preg_quote( $c['name'], '/' ) ) . '$/', $name ) ) {
						$best = $slug;
						$len  = strlen( $c['name'] );
					}
				}
			}
			if ( $best ) {
				break;
			}
		}
		return $best;
	}

	/** Cookie names shared by several vendors do not prove which one is in use. Neither does a name of one to three characters, _ga excepted. */
	public static function is_proof( $finding ) {
		return ! isset( self::STORED[ $finding['type'] ] )
			|| ! preg_match( '/^(?!_ga$).{1,3}$|^(__cf|_cf|cf_|m|ts|G|SP|uid|uuid|player|flags|SM|MR|NID|IDE|fr|pixel|JSESSIONID|test_cookie)/', $finding['value'] );
	}

	/**
	 * @param array  $f      Row of identify().
	 * @param string $url    Page it was found on.
	 * @param array  $detail Lifetime, writer and audience, if known.
	 * @param bool   $aside  It was in the browser before the page opened, and nobody saw it written.
	 * @return bool Whether it counts as found.
	 */
	private static function store( $f, $url, $detail = array(), $aside = false ) {
		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );
		$hash  = md5( $f['type'] . '|' . $f['value'] );
		$page  = remove_query_arg( self::PARAM, esc_url_raw( $url ) );
		$old   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE hash = %s', $table, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		if ( $aside ) {
			// No proof about this site, so it neither changes a row nor switches a service on.
			if ( ! $old && ! isset( Liberonda_Privacy_Services::active()[ $f['service'] ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
				$wpdb->insert( $table, array_merge( $f, array( 'hash' => $hash, 'pages' => wp_json_encode( array( $page ) ), 'status' => 'aside', 'first_seen' => $now, 'last_seen' => $now ) ) );
			}
			return false;
		}
		if ( $old && $old->service && Liberonda_Privacy_Services::get( $old->service ) ) {
			// Keep what the administrator assigned.
			$f['service'] = $old->service;
		}
		if ( $f['service'] ) {
			if ( self::is_proof( $f ) ) {
				Liberonda_Privacy_Services::activate( $f['service'], 'scan' );
			}
			$s             = Liberonda_Privacy_Services::get( $f['service'] );
			$f['category'] = $s['category'];
		}
		$pages  = $old ? (array) json_decode( (string) $old->pages, true ) : array();
		$pages  = array_slice( array_values( array_unique( array_merge( $pages, array( $page ) ) ) ), 0, 20 );
		$status = $f['service'] ? 'resolved' : 'new';
		if ( $old && 'ignored' === $old->status ) {
			$status = 'ignored';
		}
		$known  = $old ? (array) json_decode( (string) $old->detail, true ) : array();
		$detail = array_merge( $known, array_filter( $detail, function ( $v ) { return '' !== $v && false !== $v; } ) );
		if ( isset( $known['who'] ) && 'anyone' === $known['who'] ) {
			$detail['who'] = 'anyone';
			unset( $detail['request'] );
		}
		$row = array_merge( $f, array( 'hash' => $hash, 'pages' => wp_json_encode( $pages ), 'detail' => $detail ? wp_json_encode( $detail ) : '', 'missed' => 0, 'status' => $status, 'last_seen' => $now ) );
		if ( $old ) {
			$wpdb->update( $table, $row, array( 'id' => $old->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		} else {
			$wpdb->insert( $table, array_merge( $row, array( 'first_seen' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		}
		return true;
	}

	/* ───────── Session ───────── */

	/** @param string $size Key of Liberonda_Privacy_Scan_Plan::SIZES. */
	public static function start( $size = 'quick' ) {
		global $wpdb;
		$plan = Liberonda_Privacy_Scan_Plan::build( $size );
		Liberonda_Privacy_Cookie_Database::refresh_if_old();
		foreach ( Liberonda_Privacy_Services::for_plugins() as $slug ) {
			Liberonda_Privacy_Services::activate( $slug, 'plugin' );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'aside'", self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		update_option( self::STATE, array(
			'status'  => 'running',
			'started' => gmdate( 'c' ),
			'size'    => isset( Liberonda_Privacy_Scan_Plan::SIZES[ $size ] ) ? $size : 'quick',
			'cut'     => $plan['cut'],
			'version' => LIBERONDA_PRIVACY_VERSION,
			'pages'   => array_fill_keys( $plan['urls'], array( self::WAITING, self::WAITING ) ),
		), false );
		return $plan['urls'];
	}

	/** Pages an interrupted scan still has to read; none if the plugin changed in the meantime or a week has passed. */
	public static function left() {
		$state = self::state();
		if ( 'running' !== $state['status'] || LIBERONDA_PRIVACY_VERSION !== $state['version'] || strtotime( $state['started'] ) < time() - WEEK_IN_SECONDS ) {
			return array();
		}
		return array_keys( array_filter( $state['pages'], function ( $page ) {
			return self::WAITING === $page[0] || ( self::WAITING === $page[1] && self::ABSENT !== $page[0] );
		} ) );
	}

	/** Note how a page went. */
	private static function mark( $url, $view, $result ) {
		$state = self::state();
		if ( 'running' === $state['status'] && isset( $state['pages'][ $url ] ) ) {
			$state['pages'][ $url ][ 'server' === $view ? 0 : 1 ] = $result;
			update_option( self::STATE, $state, false );
		}
	}

	/** Only a scan that saw every page both ways can tell that something is no longer there. */
	private static function is_complete( $state ) {
		if ( 'running' !== $state['status'] || ! $state['pages'] || $state['cut'] ) {
			return false;
		}
		foreach ( $state['pages'] as $page ) {
			if ( self::ABSENT !== $page[0] && array( self::READ, self::READ ) !== $page ) {
				return false;
			}
		}
		return true;
	}

	/** Close the scan: count the items that were not met and report. */
	public static function finish() {
		global $wpdb;
		$state    = self::state();
		$complete = self::is_complete( $state );
		if ( 'running' === $state['status'] ) {
			self::replay();
			self::unmark_browser();
		}
		if ( $complete ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET missed = missed + 1 WHERE status IN ('new','resolved') AND last_seen < %s", self::table(), gmdate( 'Y-m-d H:i:s', strtotime( $state['started'] ) - 1 ) ) );
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'gone' WHERE status IN ('new','resolved') AND missed >= %d", self::table(), self::MISSES ) );
			// phpcs:enable
		}
		$state['status']   = 'done';
		$state['complete'] = $complete;
		update_option( self::STATE, $state, false );
		Liberonda_Privacy_Settings::update( 'setup', array( 'last_scan' => gmdate( 'c' ) ) );
		$summary = self::payload();
		$slugs   = array_values( array_unique( array_filter( wp_list_pluck( wp_list_filter( $summary['findings'], array( 'status' => 'resolved' ) ), 'service' ) ) ) );
		return array_merge( $summary, array(
			'services' => $slugs,
			'unknown'  => count( wp_list_filter( $summary['findings'], array( 'status' => 'new' ) ) ),
		) );
	}

	private static function state() {
		$s = get_option( self::STATE, array() );
		$s = array_merge( array( 'status' => 'idle', 'started' => '', 'size' => 'normal', 'cut' => false, 'version' => '', 'complete' => false, 'pages' => array() ), is_array( $s ) ? $s : array() );
		// Before 2.1 there was only the list of addresses.
		unset( $s['urls'] );
		return $s;
	}

	public static function findings() {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY FIELD(status,'new','gone','resolved','kept','aside','ignored'), service, value LIMIT 1000", self::table() ) ) as $r ) {
			$out[] = array(
				'id'         => (int) $r->id,
				'type'       => $r->type,
				'value'      => $r->value,
				'domain'     => $r->domain,
				'service'    => $r->service,
				'category'   => $r->category,
				'hint'       => (string) $r->hint,
				'status'     => $r->status,
				'pages'      => (array) json_decode( (string) $r->pages, true ),
				'detail'     => (object) array_diff_key( (array) json_decode( (string) $r->detail, true ), array( 'request' => 1 ) ),
				'first_seen' => $r->first_seen,
				'last_seen'  => $r->last_seen,
			);
		}
		return $out;
	}

	/**
	 * Whether this request came through a proxy the site was not told about.
	 * All visitors then seem to share one address, and the limits on public
	 * requests count them together. Meant for requests of administrators:
	 * the headers can be made up. Solved by the liberonda_privacy_trust_proxy_headers filter,
	 * or by a server that puts the visitor's address in REMOTE_ADDR.
	 */
	public static function is_proxy_undeclared() {
		if ( apply_filters( 'liberonda_privacy_trust_proxy_headers', false ) ) {
			return false;
		}
		$server = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! filter_var( $server, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			foreach ( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_CLIENT_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP' ) as $key ) {
				if ( ! empty( $_SERVER[ $key ] ) ) {
					return true;
				}
			}
			return false;
		}
		// With a public address only shared proxies that name the visitor are certain.
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP' ) as $key ) {
			$visitor = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
			if ( filter_var( $visitor, FILTER_VALIDATE_IP ) && inet_pton( $visitor ) !== inet_pton( $server ) ) {
				return true;
			}
		}
		return false;
	}

	/** Same shape as GET /scan. The token goes into the address of the hidden frame. */
	public static function payload() {
		$state  = self::state();
		$unread = array_filter( $state['pages'], function ( $page ) {
			return self::READ !== $page[0] && self::READ !== $page[1] && self::ABSENT !== $page[0] && array( self::WAITING, self::WAITING ) !== $page;
		} );
		return array(
			'status'    => $state['status'],
			'last_scan' => Liberonda_Privacy_Settings::get( 'setup', 'last_scan' ),
			'size'      => $state['size'],
			'sizes'     => Liberonda_Privacy_Scan_Plan::SIZES,
			'urls'      => array_keys( $state['pages'] ),
			'left'      => count( self::left() ),
			'complete'  => $state['complete'],
			'cut'       => $state['cut'],
			'unread'    => array_keys( $unread ),
			// The server of some sites cannot open their own pages.
			'blind'     => 'done' === $state['status'] && $state['pages'] && ! in_array( self::READ, array_column( $state['pages'], 0 ), true ),
			'param'     => self::PARAM,
			'token'     => wp_create_nonce( 'liberonda_privacy_scan' ),
			'findings'  => self::findings(),
		);
	}

	/* ───────── REST ───────── */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/scan', array( __CLASS__, 'payload' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/scan/start', array( __CLASS__, 'rest_start' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/scan/url', function ( WP_REST_Request $r ) {
			return Liberonda_Privacy_Scanner::scan_url( (string) $r->get_param( 'url' ) );
		} );
		Liberonda_Privacy_REST::admin( 'POST', '/scan/ingest', array( __CLASS__, 'rest_ingest' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/scan/finish', array( __CLASS__, 'finish' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/scan/findings/(?P<id>\d+)', array( __CLASS__, 'rest_decide' ) );
	}

	/** size: quick, normal or all. resume: go on with the pages an interrupted scan left. */
	public static function rest_start( WP_REST_Request $r ) {
		$urls = $r->get_param( 'resume' ) ? self::left() : array();
		if ( ! $urls ) {
			$urls = self::start( sanitize_key( (string) $r->get_param( 'size' ) ) );
		}
		self::mark_browser();
		$token = wp_create_nonce( 'liberonda_privacy_scan' );
		return array(
			'urls'   => $urls,
			'done'   => count( self::state()['pages'] ) - count( $urls ),
			'token'  => $token,
			'frames' => array_map( function ( $url ) use ( $token ) {
				return add_query_arg( self::PARAM, $token, $url );
			}, $urls ),
		);
	}

	/** Report of the browser about a page. Without a list the page could not be read. */
	public static function rest_ingest( WP_REST_Request $r ) {
		$url = esc_url_raw( (string) $r->get_param( 'url' ), array( 'http', 'https' ) );
		if ( ! in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), Liberonda_Privacy_Services::own_hosts(), true ) ) {
			return new WP_Error( 'liberonda_privacy_foreign_url', __( 'Only pages of this site can be scanned.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		$items = $r->get_param( 'items' );
		self::mark( $url, 'browser', is_array( $items ) ? self::READ : self::FAILED );
		// A long scan outlives the mark.
		self::mark_browser();
		return array( 'found' => is_array( $items ) ? self::ingest( $url, $items ) : 0 );
	}

	/**
	 * ignore, or assign to a service. Without a service a new one is created for
	 * the domain or cookie, in the given category. keep and remove answer for an
	 * item that is gone; declare takes one that was only in the browser.
	 */
	public static function rest_decide( WP_REST_Request $r ) {
		global $wpdb;
		$table = self::table();
		$f     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		if ( ! $f ) {
			return new WP_Error( 'liberonda_privacy_unknown_finding', __( 'This item is no longer in the list.', 'liberonda-privacy' ), array( 'status' => 404 ) );
		}
		$change = array( 'status' => 'ignored' );
		if ( 'assign' === $r->get_param( 'action' ) ) {
			$slug = self::assign( $f, sanitize_key( (string) $r->get_param( 'service' ) ), (string) $r->get_param( 'category' ) );
			if ( ! $slug ) {
				return new WP_Error( 'liberonda_privacy_unknown_service', __( 'Choose a service or a category.', 'liberonda-privacy' ), array( 'status' => 400 ) );
			}
			$change = array( 'status' => 'resolved', 'service' => $slug, 'category' => Liberonda_Privacy_Services::get( $slug )['category'] );
		} elseif ( 'keep' === $r->get_param( 'action' ) ) {
			$change = array( 'status' => 'kept' );
		} elseif ( 'remove' === $r->get_param( 'action' ) ) {
			self::remove( $f );
			return self::payload();
		} elseif ( 'declare' === $r->get_param( 'action' ) ) {
			$change = array( 'status' => 'new' );
			if ( $f->service && Liberonda_Privacy_Services::activate( $f->service, 'scan' ) ) {
				$change = array( 'status' => 'resolved', 'category' => Liberonda_Privacy_Services::get( $f->service )['category'] );
			}
		} elseif ( 'ignore' !== $r->get_param( 'action' ) ) {
			return new WP_Error( 'liberonda_privacy_unknown_action', 'Unknown action.', array( 'status' => 400 ) );
		}
		$wpdb->update( $table, $change, array( 'id' => $f->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		return self::payload();
	}

	/** Forget an item. Its service leaves the list with the last item, unless the owner put it there. */
	private static function remove( $f ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $f->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$s = $f->service ? Liberonda_Privacy_Services::get( $f->service ) : null;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		if ( $s && in_array( $s['source'], array( 'scan', 'page' ), true ) && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE service = %s AND status <> 'ignored' LIMIT 1", self::table(), $f->service ) ) ) {
			// Undecided and not switched off: if a page loads it again, it waits for a choice and comes back.
			Liberonda_Privacy_Services::forget( $f->service );
		}
	}

	/** Lifetime in the words of the list of services. */
	private static function duration( $detail ) {
		if ( ! isset( $detail['seconds'] ) ) {
			return '';
		}
		$s = (int) $detail['seconds'];
		if ( ! $s ) {
			return 'session';
		}
		foreach ( array( 'year' => YEAR_IN_SECONDS, 'month' => MONTH_IN_SECONDS, 'day' => DAY_IN_SECONDS, 'hour' => HOUR_IN_SECONDS ) as $unit => $length ) {
			// 400 days are 13 months, not "1 year"; 364.9 days are one.
			if ( $s >= $length * .98 && ( 'year' !== $unit || abs( $s / $length - round( $s / $length ) ) < .03 ) ) {
				$n = max( 1, (int) round( $s / $length ) );
				return $n . ' ' . $unit . ( 1 === $n ? '' : 's' );
			}
		}
		$n = max( 1, (int) round( $s / MINUTE_IN_SECONDS ) );
		return $n . ' minute' . ( 1 === $n ? '' : 's' );
	}

	private static function assign( $f, $slug, $category ) {
		$cookie = array(
			'name'     => $f->value,
			'type'     => isset( self::STORED[ $f->type ] ) ? self::STORED[ $f->type ] : 'http',
			'duration' => self::duration( (array) json_decode( (string) $f->detail, true ) ),
			'purpose'  => (string) $f->hint,
		);
		if ( $slug ) {
			if ( ! Liberonda_Privacy_Services::get( $slug ) ) {
				return null;
			}
			Liberonda_Privacy_Services::activate( $slug );
			Liberonda_Privacy_Services::extend( $slug, $f->domain ? 'domains' : 'cookies', $f->domain ? $f->domain : $cookie );
			return $slug;
		}
		if ( ! in_array( $category, Liberonda_Privacy_Schema::CATEGORIES, true ) ) {
			return null;
		}
		$name = $f->domain ? $f->domain : $f->value;
		$slug = Liberonda_Privacy_Services::save_custom( 'custom-' . sanitize_title( $name ), array(
			'name'     => $name,
			'provider' => $f->domain ? $f->domain : Liberonda_Privacy_Settings::site_name(),
			'category' => $category,
			'purpose'  => (string) $f->hint,
			'domains'  => $f->domain ? array( $f->domain ) : array(),
			'cookies'  => $f->domain ? array() : array( $cookie ),
			'active'   => true,
		) );
		return $slug ? $slug : null;
	}
}
