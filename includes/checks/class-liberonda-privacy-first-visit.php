<?php
/**
 * What a first visit really receives.
 *
 * The other checks read settings. This one opens pages as somebody who has not
 * chosen yet and, after that, as somebody who refused, and reports what was
 * sent out all the same: the server asks for the page without a login, as it is
 * and past the caches, and a hidden frame in the administrator's browser runs it.
 *
 * Only what a page does counts: elements that load, requests, cookies written.
 * What already lies in the browser is no evidence.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_First_Visit {

	const OPTION = 'liberonda_privacy_first_visit';
	const PARAM  = 'liberonda_privacy_first';
	const MODES  = array( 'first', 'refused' );

	/** Days after which the evidence is too old to say anything. */
	const DAYS = 30;

	/** Ordinary, so that no page, cache or firewall treats the request as a robot. */
	const AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

	/** Attributes that make a browser load something, per element. */
	const LOADS = array(
		'SCRIPT' => array( 'src' ),
		'IFRAME' => array( 'src' ),
		'FRAME'  => array( 'src' ),
		'IMG'    => array( 'src' ),
		'EMBED'  => array( 'src' ),
		'OBJECT' => array( 'data' ),
		'VIDEO'  => array( 'src', 'poster' ),
		'AUDIO'  => array( 'src' ),
		'SOURCE' => array( 'src' ),
		'INPUT'  => array( 'src' ),
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'prepare' ), 0 );
	}

	/* ───────── Frame ───────── */

	/** first, refused, or an empty string when the page is an ordinary one. */
	private static function mode() {
		static $mode = null;
		if ( null === $mode ) {
			$mode = '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the value holds the nonce.
			$parts = explode( '-', isset( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : '', 2 );
			if ( 2 === count( $parts ) && in_array( $parts[0], self::MODES, true ) && current_user_can( Liberonda_Privacy_REST::CAP ) && wp_verify_nonce( $parts[1], 'liberonda_privacy_first' ) ) {
				$mode = $parts[0];
			}
		}
		return $mode;
	}

	/** The page as visitors get it, with a script before the gate that watches and keeps the real choice apart. */
	public static function prepare() {
		if ( '' === self::mode() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- name read by cache plugins.
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'show_admin_bar', '__return_false' );
		ob_start( array( __CLASS__, 'insert' ) );
	}

	/** Before the first script of the page, whichever that is. */
	public static function insert( $html ) {
		$admin  = wp_parse_url( admin_url() );
		$data   = array(
			'mode'   => self::mode(),
			'token'  => sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ), // phpcs:ignore WordPress.Security -- verified by mode().
			'url'    => '',
			'origin' => $admin['scheme'] . '://' . $admin['host'] . ( isset( $admin['port'] ) ? ':' . $admin['port'] : '' ),
		);
		// Added to a copy of a page fetched for the test, before its first script: no queue exists here.
		$script = '<script id="lbp-probe">window.liberondaPrivacyProbe=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ";\n" . Liberonda_Privacy_Blocker::file( 'probe.js' ) . '</script>';
		$at     = stripos( $html, '<script' );
		return false === $at ? $html : substr( $html, 0, $at ) . $script . substr( $html, $at );
	}

	/* ───────── Pages ───────── */

	/** Forget the evidence of before and return the pages to open. */
	public static function start() {
		$pages = Liberonda_Privacy_Scan_Plan::sample( 4 );
		update_option( self::OPTION, array( 'at' => 0, 'version' => LIBERONDA_PRIVACY_VERSION, 'planned' => $pages, 'pages' => array(), 'items' => array() ), false );
		return $pages;
	}

	private static function evidence() {
		$e = get_option( self::OPTION );
		return array_merge( array( 'at' => 0, 'version' => '', 'planned' => array(), 'pages' => array(), 'items' => array() ), is_array( $e ) ? $e : array() );
	}

	/**
	 * Add what one view of a page showed.
	 *
	 * @param string  $url
	 * @param array   $facts Facts about the page.
	 * @param array[] $items { type, value, service, view, when, level, at, by }
	 */
	private static function keep( $url, $facts, $items ) {
		$e                  = self::evidence();
		$e['pages'][ $url ] = array_merge( isset( $e['pages'][ $url ] ) ? $e['pages'][ $url ] : array(), $facts );
		foreach ( $items as $item ) {
			$key = md5( wp_json_encode( array( $item['type'], $item['value'], $item['when'], $item['view'] ) ) );
			if ( ! isset( $e['items'][ $key ] ) && count( $e['items'] ) < 200 ) {
				$e['items'][ $key ] = $item + array( 'page' => $url );
			}
		}
		$e['at'] = time();
		update_option( self::OPTION, $e, false );
	}

	/* ───────── What counts ───────── */

	/**
	 * Judge one thing a page did. Null when it needs no permission; "info" when
	 * nobody knows what it is, because an unknown name proves nothing.
	 */
	private static function judge( $type, $value ) {
		$f = Liberonda_Privacy_Scanner::identify( $type, $value );
		if ( ! $f ) {
			return null;
		}
		$slug = $f['service'];
		if ( $slug && ( ! Liberonda_Privacy_Services::needs_consent( $slug ) || Liberonda_Privacy_Signals::is_free( $slug ) ) ) {
			return null;
		}
		return array( 'type' => $f['type'], 'value' => $f['value'], 'service' => $slug, 'level' => $slug && Liberonda_Privacy_Scanner::is_proof( $f ) ? 'fail' : 'info' );
	}

	/** Everything in the HTML that a browser loads at once, blocked elements left out. */
	public static function loads( $html ) {
		$out  = array();
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$name = $tags->get_tag();
			if ( 'SCRIPT' === $name ) {
				$type = strtolower( trim( (string) $tags->get_attribute( 'type' ) ) );
				if ( '' !== $type && 'module' !== $type && false === strpos( $type, 'javascript' ) && false === strpos( $type, 'ecmascript' ) ) {
					continue;
				}
				$slug = null === $tags->get_attribute( 'src' ) && ! Liberonda_Privacy_Blocker::is_own_id( $tags->get_attribute( 'id' ) ) ? Liberonda_Privacy_Services::match_inline( $tags->get_modifiable_text() ) : '';
				if ( $slug ) {
					$out[] = array( 'inline', $slug );
				}
			}
			if ( 'LINK' === $name && preg_match( '/(^|\s)(stylesheet|preload|modulepreload|preconnect)(\s|$)/i', (string) $tags->get_attribute( 'rel' ) ) ) {
				$out[] = array( 'link', $tags->get_attribute( 'href' ) );
			}
			foreach ( isset( self::LOADS[ $name ] ) ? self::LOADS[ $name ] : array() as $attribute ) {
				$out[] = array( 'SCRIPT' === $name ? 'script' : ( in_array( $name, array( 'IFRAME', 'FRAME', 'EMBED', 'OBJECT' ), true ) ? 'iframe' : 'img' ), $tags->get_attribute( $attribute ) );
			}
		}
		return array_values( array_filter( $out, function ( $row ) {
			return is_string( $row[1] ) && ( 'inline' === $row[0] || preg_match( '#^(https?:)?//#i', trim( $row[1] ) ) );
		} ) );
	}

	/** What is wrong with our own scripts in a page: '', none, twice, late, notice or old. */
	private static function gate_fault( $html ) {
		$gates  = 0;
		$others = 0;
		$notice = false;
		$tags   = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'SCRIPT' ) ) {
			$type = strtolower( (string) $tags->get_attribute( 'type' ) );
			$runs = '' === $type || 'module' === $type || false !== strpos( $type, 'javascript' );
			$text = $tags->get_modifiable_text();
			if ( false !== strpos( $text, 'liberondaPrivacyGate={' ) ) {
				if ( ! $runs ) {
					return 'late';
				}
				$gates++;
				if ( $others && 1 === $gates ) {
					return 'late';
				}
			} elseif ( $runs ) {
				$others++;
			}
			$notice = $notice || ( $runs && ( false !== strpos( (string) $tags->get_attribute( 'src' ), '/consent.' ) || false !== strpos( $text, 'liberondaPrivacyConfig=' ) ) );
		}
		if ( ! $gates ) {
			return 'none';
		}
		return $gates > 1 ? 'twice' : ( $notice ? '' : 'notice' );
	}

	/** Copy with the scripts of this version. An optimiser can rewrite them, so false alone proves nothing. */
	private static function is_current( $html ) {
		return false !== strpos( $html, trim( Liberonda_Privacy_Blocker::file( 'gate.min.js' ) ) );
	}

	/* ───────── Server ───────── */

	/** Read a page twice without a login: as it is served, and past the caches. */
	public static function read( $url ) {
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! Liberonda_Privacy_Scanner::is_own( $url ) ) {
			return new WP_Error( 'liberonda_privacy_foreign_url', __( 'Only pages of this site can be scanned.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		$args = array(
			'timeout'    => 20,
			'user-agent' => self::AGENT,
			'headers'    => array( 'Accept' => 'text/html,application/xhtml+xml' ),
			'sslverify'  => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions -- core filter.
		);
		list( $served, $cookies ) = Liberonda_Privacy_Scanner::fetch( $url, $args );
		if ( is_wp_error( $served ) || 200 !== (int) wp_remote_retrieve_response_code( $served ) ) {
			self::keep( $url, array( 'server' => false ), array() );
			return array( 'url' => $url, 'read' => false, 'reason' => is_wp_error( $served ) ? $served->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $served ) );
		}
		list( $fresh ) = Liberonda_Privacy_Scanner::fetch( add_query_arg( 'liberonda_privacy_fresh', wp_rand(), $url ), $args );
		$html          = wp_remote_retrieve_body( $served );
		$new           = is_wp_error( $fresh ) || 200 !== (int) wp_remote_retrieve_response_code( $fresh ) ? '' : wp_remote_retrieve_body( $fresh );
		$fault         = self::gate_fault( $html );
		$stale         = '' !== $new && ( ( '' !== $fault && '' === self::gate_fault( $new ) ) || ( self::is_current( $new ) && ! self::is_current( $html ) ) );
		$items         = array();
		foreach ( self::loads( $html ) as $row ) {
			$items[] = self::judge( $row[0], $row[1] );
		}
		foreach ( $cookies as $c ) {
			$items[] = $c['deleted'] ? null : self::judge( 'cookie', $c['name'] );
		}
		$items = array_map( function ( $i ) {
			return $i + array( 'view' => 'server', 'when' => 'first' );
		}, array_filter( $items ) );
		// The list of the scan is where the administrator says what they are.
		Liberonda_Privacy_Scanner::ingest( $url, $items );
		self::keep( $url, array( 'server' => true, 'fault' => $fault, 'stale' => $stale ), $items );
		return array( 'url' => $url, 'read' => true, 'found' => count( $items ) );
	}

	/* ───────── Browser ───────── */

	/** Report of the hidden frame. */
	public static function report( $url, $r ) {
		$items = array();
		foreach ( array( 'items' => 'refused' === $r['mode'] ? 'refused' : 'first', 'after' => 'refused' ) as $list => $when ) {
			foreach ( isset( $r[ $list ] ) && is_array( $r[ $list ] ) ? array_slice( $r[ $list ], 0, 500 ) : array() as $i ) {
				if ( ! is_array( $i ) || ! isset( $i['type'], $i['value'] ) || ! is_string( $i['type'] ) || ! is_string( $i['value'] ) ) {
					continue;
				}
				$row = self::judge( $i['type'], substr( sanitize_text_field( $i['value'] ), 0, 500 ) );
				if ( $row ) {
					$by      = isset( $i['detail']['by'] ) && is_string( $i['detail']['by'] ) && 'page' !== $i['detail']['by'] ? substr( esc_url_raw( $i['detail']['by'], array( 'http', 'https' ) ), 0, 300 ) : '';
					$items[] = $row + array( 'view' => 'browser', 'when' => $when, 'at' => isset( $i['at'] ) ? min( 60, (int) round( (int) $i['at'] / 1000 ) ) : 0, 'by' => $by );
				}
			}
		}
		$facts = array( 'browser' => true );
		if ( isset( $r['notice'] ) && is_array( $r['notice'] ) ) {
			$n               = array_map( 'boolval', array_intersect_key( $r['notice'], array( 'expected' => 1, 'ran' => 1, 'shown' => 1 ) ) ) + array( 'expected' => false, 'ran' => false, 'shown' => false );
			$facts['notice'] = ! $n['expected'] && $n['ran'] ? 'none' : ( $n['shown'] ? 'shown' : ( $n['ran'] ? 'hidden' : 'missing' ) );
		}
		Liberonda_Privacy_Scanner::ingest( $url, $items );
		self::keep( $url, $facts, $items );
	}

	/* ───────── Result ───────── */

	/**
	 * @return array { at, state, pages, items, faults, blind }
	 * state: never, old, fail, stale, info or ok.
	 */
	public static function result() {
		$e      = self::evidence();
		$items  = array_values( $e['items'] );
		$faults = array();
		$stale  = false;
		$read   = 0;
		foreach ( $e['pages'] as $url => $p ) {
			$read += ! empty( $p['server'] ) || ! empty( $p['browser'] ) ? 1 : 0;
			$stale = $stale || ! empty( $p['stale'] );
			$fault = ! empty( $p['fault'] ) && empty( $p['stale'] ) ? $p['fault'] : ( isset( $p['notice'] ) && in_array( $p['notice'], array( 'hidden', 'missing' ), true ) ? $p['notice'] : '' );
			if ( $fault ) {
				$faults[] = array( 'page' => $url, 'fault' => $fault );
			}
		}
		foreach ( $items as &$i ) {
			$s         = $i['service'] ? Liberonda_Privacy_Services::get( $i['service'] ) : null;
			$i['name'] = $s ? $s['name'] : $i['value'];
		}
		unset( $i );
		$fails = count( wp_list_filter( $items, array( 'level' => 'fail' ) ) );
		$state = 'ok';
		if ( ! $read ) {
			$state = 'never';
		} elseif ( LIBERONDA_PRIVACY_VERSION !== $e['version'] || $e['at'] < time() - self::DAYS * DAY_IN_SECONDS ) {
			$state = 'old';
		} elseif ( $stale ) {
			$state = 'stale';
		} elseif ( $fails || $faults ) {
			$state = 'fail';
		} elseif ( $items ) {
			$state = 'info';
		}
		return array(
			'state'   => $state,
			'at'      => $e['at'] ? gmdate( 'c', $e['at'] ) : '',
			'pages'   => array_keys( $e['pages'] ),
			'items'   => $items,
			'faults'  => $faults,
			// The server of some sites cannot open their own pages.
			'blind'   => $read && ! array_filter( wp_list_pluck( $e['pages'], 'server' ) ),
			'browser' => (bool) array_filter( wp_list_pluck( $e['pages'], 'browser' ) ),
		);
	}

	/* ───────── REST ───────── */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/first-visit', array( __CLASS__, 'result' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/first-visit/start', function () {
			$nonce = wp_create_nonce( 'liberonda_privacy_first' );
			return array( 'pages' => array_map( function ( $url ) use ( $nonce ) {
				$out = array( 'url' => $url );
				foreach ( Liberonda_Privacy_First_Visit::MODES as $mode ) {
					$out[ $mode ] = array( 'src' => add_query_arg( Liberonda_Privacy_First_Visit::PARAM, $mode . '-' . $nonce, $url ), 'token' => $mode . '-' . $nonce );
				}
				return $out;
			}, Liberonda_Privacy_First_Visit::start() ) );
		} );
		Liberonda_Privacy_REST::admin( 'POST', '/first-visit/server', function ( WP_REST_Request $r ) {
			return Liberonda_Privacy_First_Visit::read( (string) $r->get_param( 'url' ) );
		} );
		Liberonda_Privacy_REST::admin( 'POST', '/first-visit/browser', function ( WP_REST_Request $r ) {
			$url    = esc_url_raw( (string) $r->get_param( 'url' ), array( 'http', 'https' ) );
			$report = $r->get_param( 'report' );
			if ( ! Liberonda_Privacy_Scanner::is_own( $url ) || ! is_array( $report ) ) {
				return new WP_Error( 'liberonda_privacy_foreign_url', __( 'Only pages of this site can be scanned.', 'liberonda-privacy' ), array( 'status' => 400 ) );
			}
			Liberonda_Privacy_First_Visit::report( $url, $report + array( 'mode' => 'first' ) );
			return Liberonda_Privacy_First_Visit::result();
		} );
	}
}
