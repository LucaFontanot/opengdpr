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

class WPOG_Scanner {

	const STATE  = 'wpog_scan_state';
	const PARAM  = 'wpog_scan';
	const TYPES  = array( 'script', 'iframe', 'img', 'link', 'request', 'local', 'cookie', 'localStorage', 'sessionStorage' );
	const STATUS = array( 'new', 'resolved', 'ignored' );

	/** Cookies and keys that only administrators get, or that test whether storage works. */
	const SKIP = '/^(wp-wpml_current_admin|wp-saving-post|tk_ai$|wordpress_test_cookie|XDEBUG|_wp_session|__wpDataTest|wc-blocks_dismissed_|WP_DATA_|elementor_onboarding_|uagSvgConfirmation$)/';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'prepare_probe' ), 0 );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wpog_scan';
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
			$probe = '' !== $token && current_user_can( WPOG_REST::CAP ) && wp_verify_nonce( $token, 'wpog_scan' );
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
		if ( '' !== $host && ! in_array( $host, WPOG_Services::own_hosts(), true ) ) {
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
		return "\nwindow.WPOG_PROBE=" . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ";\n" . WPOG_Blocker::file( 'probe.js' );
	}

	private static function current_url() {
		$home = wp_parse_url( home_url() );
		$path = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path;
	}

	/* ───────── Plan ───────── */

	/** Representative addresses, the most telling first. */
	public static function plan() {
		$urls = array( home_url( '/' ) );
		$blog = (int) get_option( 'page_for_posts' );
		if ( $blog ) {
			$urls[] = get_permalink( $blog );
		}
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
			if ( function_exists( 'wc_get_page_permalink' ) && wc_get_page_id( $page ) > 0 ) {
				$urls[] = wc_get_page_permalink( $page );
			}
		}
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'has_password' => false ) ) as $p ) {
				$urls[] = get_permalink( $p );
			}
		}
		foreach ( self::telling_posts() as $id ) {
			$urls[] = get_permalink( $id );
		}
		foreach ( array( 'privacy', 'cookie', 'terms' ) as $document ) {
			$urls[] = WPOG_Settings::page_url( $document );
		}
		$own  = WPOG_Services::own_hosts();
		$urls = array_filter( array_unique( array_filter( $urls ) ), function ( $url ) use ( $own ) {
			return in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), $own, true );
		} );
		/** Addresses visited by the scan. */
		return array_slice( array_values( apply_filters( 'wpog_scan_urls', $urls ) ), 0, 30 );
	}

	/** Published posts with frames, embeds, scripts, forms or builder widgets; one or two for each kind. */
	private static function telling_posts() {
		global $wpdb;
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$out   = array();
		foreach ( array( '<iframe', 'wp:embed', '<script', 'youtu', 'vimeo.com', 'google.com/maps', '[contact-form', 'wp:contact-form-7', 'wpforms', '[ninja_form', '[fluentform', '[forminator', '[formidable', '[ARForms', 'wp:arforms-form-builder', '[mailpoet', '[mc4wp', 'calendly', 'instagram.com', 'facebook.com', 'spotify.com' ) as $needle ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in holds only placeholders, one per type.
			$out = array_merge( $out, $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($in) AND post_content LIKE %s ORDER BY post_modified DESC LIMIT 2", array_merge( array_values( $types ), array( '%' . $wpdb->esc_like( $needle ) . '%' ) ) ) ) );
		}
		// Elementor keeps the widgets in a field of its own.
		foreach ( array( '"widgetType":"video"', '"widgetType":"google_maps"', '"widgetType":"form"', '"widgetType":"html"' ) as $needle ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a search inside a field, done once per scan.
			$out = array_merge( $out, $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data' WHERE p.post_status = 'publish' AND m.meta_value LIKE %s ORDER BY p.post_modified DESC LIMIT 1", '%' . $wpdb->esc_like( $needle ) . '%' ) ) );
		}
		return array_unique( array_map( 'intval', $out ) );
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
			$rest = $tags->get_attribute( 'data-wpog-rest' );
			foreach ( is_string( $rest ) ? (array) json_decode( $rest, true ) : array() as $value ) {
				$add( isset( $types[ $name ] ) ? $types[ $name ] : 'img', $value );
			}
			if ( isset( $types[ $name ] ) ) {
				foreach ( array( 'data-wpog-url', 'src', 'data-src', 'data-lazy-src' ) as $attribute ) {
					$add( $types[ $name ], $tags->get_attribute( $attribute ) );
				}
				if ( 'SCRIPT' === $name && 0 !== strpos( (string) $tags->get_attribute( 'id' ), 'wpog-' ) ) {
					$src = $tags->get_attribute( 'data-wpog-url' );
					$src = $src ? $src : $tags->get_attribute( 'src' );
					if ( is_string( $src ) ) {
						$path = (string) wp_parse_url( $src, PHP_URL_PATH );
						if ( in_array( (string) wp_parse_url( $src, PHP_URL_HOST ), WPOG_Services::own_hosts(), true ) ) {
							$items[] = array( 'type' => 'local', 'value' => $path );
						}
					} else {
						$slug = WPOG_Services::match_inline( $tags->get_modifiable_text() );
						if ( $slug ) {
							$items[] = array( 'type' => 'inline', 'value' => $slug );
						}
					}
				}
			} elseif ( 'LINK' === $name && preg_match( '/stylesheet|preload|preconnect|dns-prefetch/i', (string) $tags->get_attribute( 'rel' ) ) ) {
				$add( 'link', $tags->get_attribute( 'data-wpog-url' ) );
				$add( 'link', $tags->get_attribute( 'href' ) );
			} elseif ( 'STYLE' === $name && preg_match_all( '#(?:@import\s+(?:url\()?|url\()\s*["\']?((?:https?:)?//[^"\')\s;]+)#i', $tags->get_modifiable_text() . ' ' . $tags->get_attribute( 'data-wpog-css' ), $m ) ) {
				foreach ( $m[1] as $url ) {
					$add( 'link', $url );
				}
			}
		}
		return $items;
	}

	/** On a host of this site, and on a port where the site answers. */
	private static function is_own( $url ) {
		$port = function ( $address ) {
			$p = wp_parse_url( $address );
			return isset( $p['port'] ) ? (int) $p['port'] : ( isset( $p['scheme'] ) && 'http' === strtolower( $p['scheme'] ) ? 80 : 443 );
		};
		return $url && in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), WPOG_Services::own_hosts(), true )
			&& in_array( $port( $url ), array( 80, 443, $port( home_url() ), $port( site_url() ) ), true );
	}

	/** Read one page as an anonymous visitor and record what it contains. */
	public static function scan_url( $url ) {
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! self::is_own( $url ) ) {
			return new WP_Error( 'wpog_foreign_url', __( 'Only pages of this site can be scanned.', 'opengdpr' ), array( 'status' => 400 ) );
		}
		$args = array(
			'timeout'     => 20,
			// Followed below, as long as they stay on this site.
			'redirection' => 0,
			'user-agent'  => 'OpenGDPR site scan',
			/** Local sites often use certificates the server does not trust. */
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions -- core filter.
		);
		$response = wp_remote_get( $url, $args );
		$cookies  = array();
		for ( $i = 0, $from = $url; $i < 3 && ! is_wp_error( $response ); $i++ ) {
			$cookies = array_merge( $cookies, wp_remote_retrieve_cookies( $response ) );
			$to      = wp_remote_retrieve_header( $response, 'location' );
			$to      = is_string( $to ) && '' !== $to ? WP_Http::make_absolute_url( $to, $from ) : '';
			if ( ! in_array( wp_remote_retrieve_response_code( $response ), array( 301, 302, 303, 307, 308 ), true ) || ! self::is_own( $to ) ) {
				break;
			}
			$from     = $to;
			$response = wp_remote_get( $to, array( 'cookies' => $cookies ) + $args );
		}
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			// Not an error for the scan: the browser frame reads the same page.
			return array( 'url' => $url, 'read' => false, 'found' => 0, 'reason' => is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response ) );
		}
		$items = self::analyse( wp_remote_retrieve_body( $response ) );
		foreach ( array_unique( wp_list_pluck( array_merge( $cookies, wp_remote_retrieve_cookies( $response ) ), 'name' ) ) as $name ) {
			$items[] = array( 'type' => 'cookie', 'value' => $name );
		}
		return array( 'url' => $url, 'read' => true, 'found' => self::ingest( $url, $items ) );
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
			if ( $finding ) {
				self::store( $finding, $url );
				$count++;
			}
		}
		return $count;
	}

	/** { type, value, domain, service, category, hint } or null when irrelevant. */
	private static function identify( $type, $value ) {
		if ( '' === $value ) {
			return null;
		}
		$f = array( 'type' => $type, 'value' => $value, 'domain' => '', 'service' => '', 'category' => '', 'hint' => '' );
		if ( 'inline' === $type ) {
			$f['service'] = WPOG_Services::get( $value ) ? $value : '';
			$f['type']    = 'script';
			return $f['service'] ? $f : null;
		}
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}
		if ( 'local' === $type ) {
			$slug = WPOG_Services::match_url( '/' . ltrim( $value, '/' ) );
			return $slug ? array_merge( $f, array( 'type' => 'script', 'service' => $slug ) ) : null;
		}
		if ( in_array( $type, array( 'cookie', 'localStorage', 'sessionStorage' ), true ) ) {
			if ( preg_match( self::SKIP, $value ) ) {
				return null;
			}
			$f['service'] = (string) self::service_of_cookie( $value, $type );
			if ( ! $f['service'] ) {
				$row = 'cookie' === $type ? WPOG_Cookie_Database::lookup( $value ) : null;
				if ( $row ) {
					$f['category'] = $row->category;
					$f['hint']     = trim( $row->platform . ': ' . $row->description, ': ' );
				}
			}
			return $f;
		}
		$host = strtolower( (string) wp_parse_url( 0 === strpos( $value, '//' ) ? 'https:' . $value : $value, PHP_URL_HOST ) );
		if ( '' === $host || in_array( $host, WPOG_Services::own_hosts(), true ) ) {
			return null;
		}
		$f['domain']  = $host;
		$f['service'] = (string) WPOG_Services::match_url( $value );
		if ( ! $f['service'] ) {
			$f['value'] = $host;
		} else {
			$f['value'] = strtok( $value, '?' );
		}
		return $f;
	}

	/** Service whose cookie list contains this name; services in use are preferred. */
	private static function service_of_cookie( $name, $type ) {
		$kind = array( 'cookie' => 'http', 'localStorage' => 'local', 'sessionStorage' => 'session' );
		$best = '';
		$len  = -1;
		foreach ( array( WPOG_Services::active(), WPOG_Services::library() ) as $services ) {
			foreach ( $services as $slug => $s ) {
				foreach ( $s['cookies'] as $c ) {
					if ( ( isset( $c['type'] ) ? $c['type'] : 'http' ) !== $kind[ $type ] || strlen( $c['name'] ) <= $len ) {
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

	/** Cookie names shared by several vendors do not prove which one is in use. */
	private static function is_proof( $finding ) {
		return ! in_array( $finding['type'], array( 'cookie', 'localStorage', 'sessionStorage' ), true )
			|| ! preg_match( '/^(__cf|_cf|cf_|m|ts|G|SP|uid|uuid|player|flags|SM|MR|NID|IDE|fr|pixel|JSESSIONID|test_cookie)/', $finding['value'] );
	}

	private static function store( $f, $url ) {
		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );
		$hash  = md5( $f['type'] . '|' . $f['value'] );
		$page  = remove_query_arg( self::PARAM, esc_url_raw( $url ) );
		$old   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE hash = %s', $table, $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		if ( $old && $old->service && WPOG_Services::get( $old->service ) ) {
			// Keep what the administrator assigned.
			$f['service'] = $old->service;
		}
		if ( $f['service'] ) {
			if ( self::is_proof( $f ) ) {
				WPOG_Services::activate( $f['service'], 'scan' );
			}
			$s             = WPOG_Services::get( $f['service'] );
			$f['category'] = $s['category'];
		}
		$pages  = $old ? (array) json_decode( (string) $old->pages, true ) : array();
		$pages  = array_slice( array_values( array_unique( array_merge( $pages, array( $page ) ) ) ), 0, 20 );
		$status = $f['service'] ? 'resolved' : 'new';
		if ( $old && 'ignored' === $old->status ) {
			$status = 'ignored';
		}
		$row = array_merge( $f, array( 'hash' => $hash, 'pages' => wp_json_encode( $pages ), 'status' => $status, 'last_seen' => $now ) );
		if ( $old ) {
			$wpdb->update( $table, $row, array( 'id' => $old->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		} else {
			$wpdb->insert( $table, array_merge( $row, array( 'first_seen' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		}
	}

	/* ───────── Session ───────── */

	public static function start() {
		$urls = self::plan();
		WPOG_Cookie_Database::refresh_if_old();
		foreach ( WPOG_Services::for_plugins() as $slug ) {
			WPOG_Services::activate( $slug, 'plugin' );
		}
		update_option( self::STATE, array( 'status' => 'running', 'started' => gmdate( 'c' ), 'urls' => $urls ), false );
		return $urls;
	}

	/** Close the scan: forget unknown items that are gone and report. */
	public static function finish() {
		global $wpdb;
		$state = self::state();
		if ( 'running' === $state['status'] && $state['started'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('new','resolved') AND last_seen < %s", self::table(), gmdate( 'Y-m-d H:i:s', strtotime( $state['started'] ) - 1 ) ) );
		}
		$state['status'] = 'done';
		update_option( self::STATE, $state, false );
		WPOG_Settings::update( 'setup', array( 'last_scan' => gmdate( 'c' ) ) );
		$summary = self::payload();
		$slugs   = array_values( array_unique( array_filter( wp_list_pluck( $summary['findings'], 'service' ) ) ) );
		return array_merge( $summary, array(
			'services' => $slugs,
			'unknown'  => count( wp_list_filter( $summary['findings'], array( 'status' => 'new' ) ) ),
		) );
	}

	private static function state() {
		$s = get_option( self::STATE, array() );
		return array_merge( array( 'status' => 'idle', 'started' => '', 'urls' => array() ), is_array( $s ) ? $s : array() );
	}

	public static function findings() {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY FIELD(status,'new','resolved','ignored'), service, value LIMIT 1000", self::table() ) ) as $r ) {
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
				'first_seen' => $r->first_seen,
			);
		}
		return $out;
	}

	/**
	 * Whether this request came through a proxy the site was not told about.
	 * All visitors then seem to share one address, and the limits on public
	 * requests count them together. Meant for requests of administrators:
	 * the headers can be made up. Solved by the wpog_trust_proxy_headers filter,
	 * or by a server that puts the visitor's address in REMOTE_ADDR.
	 */
	public static function is_proxy_undeclared() {
		if ( apply_filters( 'wpog_trust_proxy_headers', false ) ) {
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
		$state = self::state();
		return array(
			'status'    => $state['status'],
			'last_scan' => WPOG_Settings::get( 'setup', 'last_scan' ),
			'urls'      => $state['urls'],
			'param'     => self::PARAM,
			'token'     => wp_create_nonce( 'wpog_scan' ),
			'findings'  => self::findings(),
		);
	}

	/* ───────── REST ───────── */

	public static function routes() {
		WPOG_REST::admin( 'GET', '/scan', array( __CLASS__, 'payload' ) );
		WPOG_REST::admin( 'POST', '/scan/start', function () {
			$urls  = WPOG_Scanner::start();
			$token = wp_create_nonce( 'wpog_scan' );
			return array(
				'urls'   => $urls,
				'token'  => $token,
				'frames' => array_map( function ( $url ) use ( $token ) {
					return add_query_arg( WPOG_Scanner::PARAM, $token, $url );
				}, $urls ),
			);
		} );
		WPOG_REST::admin( 'POST', '/scan/url', function ( WP_REST_Request $r ) {
			return WPOG_Scanner::scan_url( (string) $r->get_param( 'url' ) );
		} );
		WPOG_REST::admin( 'POST', '/scan/ingest', array( __CLASS__, 'rest_ingest' ) );
		WPOG_REST::admin( 'POST', '/scan/finish', array( __CLASS__, 'finish' ) );
		WPOG_REST::admin( 'POST', '/scan/findings/(?P<id>\d+)', array( __CLASS__, 'rest_decide' ) );
	}

	public static function rest_ingest( WP_REST_Request $r ) {
		$url = esc_url_raw( (string) $r->get_param( 'url' ), array( 'http', 'https' ) );
		if ( ! in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), WPOG_Services::own_hosts(), true ) ) {
			return new WP_Error( 'wpog_foreign_url', __( 'Only pages of this site can be scanned.', 'opengdpr' ), array( 'status' => 400 ) );
		}
		return array( 'found' => self::ingest( $url, $r->get_param( 'items' ) ) );
	}

	/**
	 * ignore, or assign to a service. Without a service a new one is created for
	 * the domain or cookie, in the given category.
	 */
	public static function rest_decide( WP_REST_Request $r ) {
		global $wpdb;
		$table = self::table();
		$f     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		if ( ! $f ) {
			return new WP_Error( 'wpog_unknown_finding', __( 'This item is no longer in the list.', 'opengdpr' ), array( 'status' => 404 ) );
		}
		$change = array( 'status' => 'ignored' );
		if ( 'assign' === $r->get_param( 'action' ) ) {
			$slug = self::assign( $f, sanitize_key( (string) $r->get_param( 'service' ) ), (string) $r->get_param( 'category' ) );
			if ( ! $slug ) {
				return new WP_Error( 'wpog_unknown_service', __( 'Choose a service or a category.', 'opengdpr' ), array( 'status' => 400 ) );
			}
			$change = array( 'status' => 'resolved', 'service' => $slug, 'category' => WPOG_Services::get( $slug )['category'] );
		} elseif ( 'ignore' !== $r->get_param( 'action' ) ) {
			return new WP_Error( 'wpog_unknown_action', 'Unknown action.', array( 'status' => 400 ) );
		}
		$wpdb->update( $table, $change, array( 'id' => $f->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		return self::payload();
	}

	private static function assign( $f, $slug, $category ) {
		$cookie = array(
			'name'     => $f->value,
			'type'     => 'localStorage' === $f->type ? 'local' : ( 'sessionStorage' === $f->type ? 'session' : 'http' ),
			'duration' => '',
			'purpose'  => (string) $f->hint,
		);
		if ( $slug ) {
			if ( ! WPOG_Services::get( $slug ) ) {
				return null;
			}
			WPOG_Services::activate( $slug );
			WPOG_Services::extend( $slug, $f->domain ? 'domains' : 'cookies', $f->domain ? $f->domain : $cookie );
			return $slug;
		}
		if ( ! in_array( $category, WPOG_Schema::CATEGORIES, true ) ) {
			return null;
		}
		$name = $f->domain ? $f->domain : $f->value;
		$slug = WPOG_Services::save_custom( 'custom-' . sanitize_title( $name ), array(
			'name'     => $name,
			'provider' => $f->domain ? $f->domain : WPOG_Settings::site_name(),
			'category' => $category,
			'purpose'  => (string) $f->hint,
			'domains'  => $f->domain ? array( $f->domain ) : array(),
			'cookies'  => $f->domain ? array() : array( $cookie ),
			'active'   => true,
		) );
		return $slug ? $slug : null;
	}
}
