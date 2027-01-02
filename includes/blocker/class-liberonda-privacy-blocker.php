<?php
/**
 * Holds back third-party resources until the visitor agrees.
 *
 * The finished page is rewritten once, in the same way for everybody: it never
 * looks at the visitor's cookie, so page caches stay correct. gate.js, printed
 * at the top of the page, restores in the browser what the visitor allows.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-liberonda-privacy-html.php';

class Liberonda_Privacy_Blocker {

	/** Attributes this class writes. Found in the page before that, they are somebody else's and get removed. */
	const MARKS = array( 'data-lbp-key', 'data-lbp-url', 'data-lbp-set', 'data-lbp-rest', 'data-lbp-type', 'data-lbp-css', 'data-lbp-late', 'data-lbp-own', 'data-lbp-service', 'data-lbp-category' );

	/** Attributes that make an element load something. Scripts, frames, images and links have their main address apart. */
	const LOADS = array(
		'SCRIPT'  => array(),
		'IFRAME'  => array( 'srcdoc' ),
		'IMG'     => array( 'srcset', 'data-srcset', 'data-lazy-srcset' ),
		'LINK'    => array( 'imagesrcset' ),
		'EMBED'   => array( 'src' ),
		'OBJECT'  => array( 'data' ),
		'VIDEO'   => array( 'src', 'poster' ),
		'AUDIO'   => array( 'src' ),
		'SOURCE'  => array( 'src', 'srcset' ),
		'TRACK'   => array( 'src' ),
		'INPUT'   => array( 'src' ),
		'IMAGE'   => array( 'src', 'srcset', 'href', 'xlink:href' ),
		'USE'     => array( 'href', 'xlink:href' ),
		'FEIMAGE' => array( 'href', 'xlink:href' ),
		'BODY'    => array( 'background' ),
		'TABLE'   => array( 'background' ),
		'THEAD'   => array( 'background' ),
		'TBODY'   => array( 'background' ),
		'TFOOT'   => array( 'background' ),
		'TR'      => array( 'background' ),
		'TH'      => array( 'background' ),
		'TD'      => array( 'background' ),
		'COLGROUP' => array( 'background' ),
		'COL'     => array( 'background' ),
		'FRAME'   => array( 'src' ),
		'SET'     => array( 'to' ),
		'ANIMATE' => array( 'to', 'from', 'by', 'values' ),
	);

	/** Attributes that hold style. Only the first exists outside drawings. */
	const PAINT = array( 'style', 'fill', 'stroke', 'filter', 'mask', 'clip-path', 'marker-start', 'marker-mid', 'marker-end', 'cursor' );

	/** Parts of a style sheet: a string, and url( … ) with or without quotes. */
	const CSS_STRING = '(?:"[^"\\\\\n]*+(?:\\\\.[^"\\\\\n]*+)*+(?:"|(?=\n)|\z)|\'[^\'\\\\\n]*+(?:\\\\.[^\'\\\\\n]*+)*+(?:\'|(?=\n)|\z))';
	const CSS_URL    = '(?:url\(\s*+(?:' . self::CSS_STRING . '(?:[^()"\']|\([^()]*\))*+|[^\s"\'()\\\\]*+(?:\\\\(?:[0-9a-f]{1,6}\s?|.)[^\s"\'()\\\\]*+)*+\s*+)(?:\)|\z))';

	/** Where lazy loading plugins keep the real address. */
	const LAZY = array( 'src', 'data-src', 'data-lazy-src', 'data-litespeed-src', 'data-lazyload', 'data-original' );

	const BLANK = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';

	/** What stands in the head of a page. Anything else ends a head that was never written. */
	const HEAD = array( 'TITLE', 'META', 'LINK', 'STYLE', 'SCRIPT', 'BASE', 'NOSCRIPT', 'TEMPLATE' );

	/** Each attribute asks one family of optimisation tools not to move, merge or delay a script. */
	const OPT_OUT = array(
		'data-cfasync'            => 'false',
		'data-no-optimize'        => '1',
		'data-no-defer'           => '1',
		'data-no-minify'          => '1',
		'data-noptimize'          => '1',
		'data-pagespeed-no-defer' => true,
		'nowprocket'              => true,
	);

	/** Whether an element is the plugin's own: its markup uses "lbp-", WordPress names the scripts it prints after the handle. */
	public static function is_own_id( $id ) {
		return 1 === preg_match( '/^(lbp-|liberonda_privacy_)/', (string) $id );
	}

	/** The same request for tools that look for a text in the address or in the code. */
	const OWN_SCRIPTS = array( 'liberondaPrivacyGate', 'lbp-gate', 'liberondaPrivacyConfig', 'liberonda_privacy_consent', 'public/consent.min.js' );

	/** Failures while rewriting: [ { day, at, n, message, path } ], the latest first. */
	const ERRORS = 'liberonda_privacy_rewrite_errors';

	/**
	 * AMP elements that load something: the slug of their service, '' when an
	 * address tells it, '*' when they always need consent and have no address.
	 */
	const AMP = array(
		'AMP-IFRAME' => '', 'AMP-IMG' => '', 'AMP-ANIM' => '', 'AMP-VIDEO' => '', 'AMP-VIDEO-IFRAME' => '', 'AMP-AUDIO' => '', 'AMP-PIXEL' => '', 'AMP-LIST' => '',
		'AMP-YOUTUBE' => 'youtube', 'AMP-VIMEO' => 'vimeo', 'AMP-DAILYMOTION' => 'dailymotion', 'AMP-SOUNDCLOUD' => 'soundcloud', 'AMP-WISTIA-PLAYER' => 'wistia',
		'AMP-INSTAGRAM' => 'instagram', 'AMP-TIKTOK' => 'tiktok', 'AMP-REDDIT' => 'reddit', 'AMP-TWITTER' => '*', 'AMP-PINTEREST' => '*',
		'AMP-FACEBOOK' => '*', 'AMP-FACEBOOK-COMMENTS' => '*', 'AMP-FACEBOOK-LIKE' => '*', 'AMP-FACEBOOK-PAGE' => '*',
		'AMP-ANALYTICS' => '*', 'AMP-AD' => '*', 'AMP-EMBED' => '*', 'AMP-AUTO-ADS' => '*', 'AMP-STICKY-AD' => '*', 'AMP-CALL-TRACKING' => '*', 'AMP-SKIMLINKS' => '*', 'AMP-SMARTLINKS' => '*', 'AMP-ADDTHIS' => '*',
		'AMP-GOOGLE-DOCUMENT-EMBED' => '*', 'AMP-EMBEDLY-CARD' => '*', 'AMP-GIST' => '*', 'AMP-GFYCAT' => '*', 'AMP-IMGUR' => '*', 'AMP-VK' => '*', 'AMP-YOTPO' => '*', 'AMP-PLAYBUZZ' => '*', 'AMP-RIDDLE-QUIZ' => '*', 'AMP-APESTER-MEDIA' => '*', 'AMP-BEOPINION' => '*', 'AMP-MEGAPHONE' => '*',
		'AMP-JWPLAYER' => '*', 'AMP-BRIGHTCOVE' => '*', 'AMP-BRID-PLAYER' => '*', 'AMP-KALTURA-PLAYER' => '*', 'AMP-CONNATIX-PLAYER' => '*', 'AMP-IMA-VIDEO' => '*', 'AMP-3Q-PLAYER' => '*', 'AMP-HULU' => '*',
	);

	/**
	 * Empty elements where a script of the site draws a map or a feed of a service.
	 * The gate stops the requests; consent.js puts the notice in the place that would stay empty.
	 */
	const CONTAINERS = array(
		'mapbox' => array( 'div.wp-block-jetpack-map' ),
	);

	/** AMP elements nobody misses: nothing is written in their place. */
	const AMP_UNSEEN = array( 'AMP-ANALYTICS', 'AMP-AD', 'AMP-EMBED', 'AMP-AUTO-ADS', 'AMP-STICKY-AD', 'AMP-CALL-TRACKING', 'AMP-SKIMLINKS', 'AMP-SMARTLINKS', 'AMP-PIXEL', 'AMP-IMG', 'AMP-ANIM', 'AMP-LIST' );

	/** @var string Collected output of the page. */
	private static $page = '';

	/** @var array Services met while rewriting the current page. */
	private static $found = array();

	/** @var array The lazy loading attributes that occur in the current page. */
	private static $lazy = array();

	/** @var array The part of LOADS that occurs in the current page. */
	private static $loads = array();

	/** @var array Addresses taken out of style rules: { service: { variable: url( … ) } }. */
	private static $css = array();

	/** @var array Names that an import map gives to blocked services: { name: service }. */
	private static $modules = array();

	/** @var string Address in <base href> when it leads to another site. */
	private static $base = '';

	/** @var bool Whether the page has shadow roots written in HTML. */
	private static $shadow = false;

	/** Has the buffer that rewrites this page started? */
	private static $holds = false;

	/** Is the page of this buffer an AMP page? */
	private static $amp = false;

	/** @var array Services whose code the page loads by itself, not through this plugin. */
	private static $foreign = array();

	private static $key     = '';
	private static $handles = array();

	public static function init() {
		// Last on purpose: this buffer is the innermost one, so caches and
		// optimisation plugins receive a page that is already safe.
		add_action( 'template_redirect', array( __CLASS__, 'start' ), PHP_INT_MAX );
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_excluded_inline_js_content', 'rocket_defer_inline_exclusions', 'sgo_javascript_combine_excluded_inline_content', 'litespeed_optm_js_defer_exc', 'litespeed_optimize_js_excludes', 'wp_meteor_exclude' ) as $filter ) {
			add_filter( $filter, array( __CLASS__, 'leave_gate_alone' ) );
		}
		add_filter( 'autoptimize_filter_js_exclude', function ( $list ) {
			return is_array( $list ) ? $list + array_fill_keys( self::OWN_SCRIPTS, '' ) : $list . ', ' . implode( ', ', self::OWN_SCRIPTS );
		} );
		// Data of a restored script must be there before it.
		add_filter( 'litespeed_optm_js_defer_exc', function ( $list ) {
			return array_merge( (array) $list, array( '-js-extra' ) );
		} );
		// Blocked styles have no address and no content: merging would lose them.
		foreach ( array( 'autoptimize_filter_css_exclude', 'breeze_filter_css_exclude' ) as $filter ) {
			add_filter( $filter, function ( $list ) {
				return $list . ', data-lbp-key';
			} );
		}
		// Lazy loading that picks frames by address would replace the blocked ones.
		add_filter( 'breeze_iframe_lazy_load_list', function ( $list ) {
			return array_filter( (array) $list, function ( $part ) {
				$slug = Liberonda_Privacy_Services::match_url( "https://$part/" );
				return ! $slug || ! self::blocks( $slug );
			} );
		} );
		// Web fonts merged into a file of this site would load from there without a choice.
		add_filter( 'wp-optimize-minify-default-exclusions', function ( $list ) {
			return self::blocks( 'google-fonts' ) ? array_merge( (array) $list, array( 'fonts.googleapis.com' ) ) : $list;
		} );
	}

	/** Kept for code written before Liberonda_Privacy_Caches. */
	public static function schedule_purge() {
		Liberonda_Privacy_Caches::schedule_purge();
	}

	public static function purge_caches() {
		Liberonda_Privacy_Caches::purge();
	}

	public static function leave_gate_alone( $list ) {
		return is_array( $list ) ? array_merge( $list, self::OWN_SCRIPTS ) : $list;
	}

	/** The attributes of OPT_OUT as text, for a tag that WordPress has written. */
	public static function opt_out() {
		$out = '';
		foreach ( self::OPT_OUT as $name => $value ) {
			$out .= ' ' . $name . ( true === $value ? '' : '="' . $value . '"' );
		}
		return $out;
	}

	/** Is this a normal page for a visitor, where the cookie module must act? */
	public static function runs() {
		/** Last word on whether the cookie module acts on this page. */
		return (bool) apply_filters( 'liberonda_privacy_blocker_runs', self::is_page() && ! self::is_amp() );
	}

	private static function is_page() {
		return Liberonda_Privacy_Settings::get( 'general', 'enabled' )
			&& ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			&& ! is_feed() && ! is_robots() && ! is_trackback() && ! is_embed() && ! is_customize_preview()
			&& ! self::is_editing();
	}

	/** AMP pages allow no scripts of ours, so nothing in them can wait for a choice. */
	private static function is_amp() {
		foreach ( array( 'amp_is_request', 'ampforwp_is_amp_endpoint' ) as $function ) {
			if ( function_exists( $function ) && $function() ) {
				return true;
			}
		}
		return false;
	}

	/** Page builders load the page inside their editor. Only people who can edit may skip the blocking. */
	private static function is_editing() {
		$keys = array( 'elementor-preview', 'fl_builder', 'et_fb', 'vc_editable', 'ct_builder', 'bricks', 'brizy-edit-iframe', 'breakdance', 'tve', 'uxb_iframe', 'customize_changeset_uuid', 'is-editor-iframe' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses how the page is shown.
		return array_intersect_key( $_GET, array_flip( $keys ) ) && current_user_can( 'edit_posts' );
	}

	public static function start() {
		$runs      = self::runs();
		self::$amp = ! $runs && self::is_page() && Liberonda_Privacy_Settings::get( 'general', 'blocking' ) && self::is_amp();
		if ( $runs || self::$amp ) {
			self::$page  = '';
			self::$holds = ob_start( array( __CLASS__, 'collect' ) ) && $runs;
		}
	}

	/**
	 * Will this page be rewritten? Code that must wait for consent is printed only
	 * then: some pages end before the buffer starts, such as maintenance notices.
	 */
	public static function holds() {
		return self::$holds;
	}

	/** A page that cannot be rewritten loses our own code that should have waited. */
	private static function without_own( $page ) {
		if ( false === strpos( $page, 'data-lbp-own' ) ) {
			return $page;
		}
		return (string) preg_replace( array( '#<script\b[^>]*\sdata-lbp-own=[^>]*+>.*?</script\s*>#is', '#<(?:iframe|img|link|embed|object)\b[^>]*\sdata-lbp-own=[^>]*+>#i' ), '', $page );
	}

	/** Output buffer callback. Themes may flush early, so wait for the last part. */
	public static function collect( $part, $phase ) {
		if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
			self::$holds = false;
		}
		if ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) {
			self::$page = '';
			return '';
		}
		self::$page .= $part;
		if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
			return '';
		}
		$page       = self::$page;
		self::$page = '';
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'html' ) ) {
				return self::without_own( $page );
			}
		}
		if ( '' === self::kind( $page ) ) {
			return self::without_own( $page );
		}
		try {
			$out = self::$amp ? self::rewrite_amp( $page ) : self::rewrite( $page );
			if ( ! self::$amp && self::$found && ! headers_sent() ) {
				// A script of another page that loads this one can then give back what was blocked here.
				header( 'X-Liberonda-Privacy-Key: ' . self::$key );
			}
			return $out;
		} catch ( \Throwable $e ) {
			self::failed( $e );
		}
		$page = self::without_own( $page );
		try {
			return self::minimal( $page );
		} catch ( \Throwable $e ) {
			self::failed( $e );
			return $page;
		}
	}

	/** 'page' for a whole page, 'part' for a piece of one, '' for something that is not HTML. */
	private static function kind( $text ) {
		$text = substr( $text, 0, 4096 );
		// Some themes print a byte order mark, a declaration or a warning before the page.
		if ( preg_match( '/^(?:\xEF\xBB\xBF|\s)*+(?:<!--.*?-->\s*+)*+<(?:!doctype\s|(?:html|head|body|title|meta)\b)/is', $text ) || preg_match( '/^(?:\xEF\xBB\xBF|\s)*+(?:<\?xml[^>]*+>)?[^"\'{\[<]*+(?:<(?!!doctype\s|html\b)[^"\'{\[<]*+)*+<(?:!doctype\s+html|html)\b/i', $text ) ) {
			return 'page';
		}
		return preg_match( '/^(?:\xEF\xBB\xBF|\s)*+(?:<!--.*?-->\s*+)*+<[a-z]/is', $text ) ? 'part' : '';
	}

	/** Rows [ slug, selector ] of CONTAINERS for the services that are in use and need consent. */
	public static function containers() {
		$out = array();
		/** More of them: { slug: [ CSS selectors ] }. */
		foreach ( Liberonda_Privacy_Settings::get( 'general', 'blocking' ) && Liberonda_Privacy_Settings::get( 'general', 'placeholders' ) ? (array) apply_filters( 'liberonda_privacy_containers', self::CONTAINERS ) : array() as $slug => $selectors ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			if ( $s && $s['active'] && self::blocks( $slug ) ) {
				$out[] = array( $slug, implode( ',', (array) $selectors ) );
			}
		}
		return $out;
	}

	/* ───────── When rewriting fails ───────── */

	/** Note a failure for the checks. At most one a minute is written, however many people visit. */
	private static function failed( $e ) {
		$message = $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
		error_log( '[Liberonda Privacy] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- a broken page would be worse than a missing notice.
		try {
			$list = self::errors();
			$row  = array( 'day' => gmdate( 'Y-m-d' ), 'at' => time(), 'n' => 1, 'message' => mb_substr( sanitize_text_field( $message ), 0, 300 ), 'path' => '' );
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
			$row['path'] = mb_substr( (string) $uri, 0, 190 );
			foreach ( $list as $i => $old ) {
				if ( $old['day'] === $row['day'] && $old['message'] === $row['message'] ) {
					if ( $row['at'] - $old['at'] < MINUTE_IN_SECONDS ) {
						return;
					}
					$row['n'] = $old['n'] + 1;
					unset( $list[ $i ] );
				}
			}
			array_unshift( $list, $row );
			update_option( self::ERRORS, array_slice( $list, 0, 10 ), false );
		} catch ( \Throwable $ignore ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement -- the log has it already.
			unset( $ignore );
		}
	}

	/** Failures of the last days, see ERRORS. "n" counts the minutes with at least one. */
	public static function errors() {
		$list = get_option( self::ERRORS, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * The page after a failure: the gate, and no address of a known service in
	 * what loads by itself. Plain patterns on purpose, because the reader of the
	 * tags may be what failed. When not even the services can be asked, scripts
	 * and frames of every other site wait.
	 */
	private static function minimal( $html ) {
		self::reset( $html );
		$own    = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$ask    = function ( $function, $value, $strict ) use ( $own ) {
			try {
				return self::$function( $value );
			} catch ( \Throwable $e ) {
				return $strict && preg_match( '#^\s*(?:https?:)?//([^/?\#:]+)#i', $value, $m ) && ! in_array( strtolower( $m[1] ), $own, true ) ? 'unknown' : null;
			}
		};
		$marks  = function ( $slug, $more ) {
			try {
				$category = self::category( $slug );
			} catch ( \Throwable $e ) {
				$category = '';
			}
			$out = '';
			foreach ( array( 'data-lbp-key' => self::$key, 'data-lbp-service' => $slug, 'data-lbp-category' => $category ) + $more as $name => $value ) {
				// Not esc_attr(), which leaves entities as they are: the browser would read another text.
				$out .= ' ' . $name . '="' . htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '"';
			}
			self::$found[ $slug ] = true;
			return $out;
		};
		$out    = '';
		$at     = 0; // What comes before is already in $out.
		$from   = 0; // Where the reading goes on.
		$length = strlen( $html );
		// The page is read from its start, tag by tag, attribute by attribute, as browsers do.
		// A search for names anywhere would also find them inside the value of another attribute.
		$space = '[\t\n\f\r ]';
		$pair  = '(=?[^\t\n\f\r />=]*+)(?:' . $space . '*+=' . $space . '*+("[^"]*+"|\'[^\']*+\'|[^\t\n\f\r >"\'][^\t\n\f\r >]*+|(?=>))|(?!' . $space . '*+=))';
		while ( preg_match( '~<(?:(!--)|([!?]|/(?![a-z]))|(/?[a-z][^\t\n\f\r />]*+))~i', $html, $m, PREG_OFFSET_CAPTURE, $from ) ) {
			$start = $m[0][1];
			$from  = $start + strlen( $m[0][0] );
			if ( ! isset( $m[3] ) ) {
				$comment = '' !== $m[1][0];
				if ( ! preg_match( $comment ? '~\G(?:-?>|.*?--!?>)~s' : '~\G[^>]*+>~', $html, $end, 0, $from ) ) {
					break;
				}
				$from += strlen( $end[0] );
				continue;
			}
			if ( ! preg_match( '~\G((?:[\t\n\f\r /]++|(?=[^>])' . $pair . ')*+)>~', $html, $inner, 0, $from ) ) {
				break; // Never closed: browsers show nothing of what follows.
			}
			$from += strlen( $inner[0] );
			$name  = strtolower( $m[3][0] );
			$text  = '';
			if ( in_array( $name, array( 'script', 'style', 'textarea', 'title', 'xmp', 'noembed', 'noframes', 'iframe' ), true ) ) {
				$close = stripos( $html, '</' . $name, $from );
				$close = false === $close ? $length : $close;
				$text  = substr( $html, $from, $close - $from );
				$from  = $close;
			}
			if ( ! in_array( $name, array( 'script', 'style', 'iframe', 'frame', 'embed', 'object', 'img', 'image', 'use', 'link', 'video', 'audio', 'source', 'track', 'input' ), true ) ) {
				continue;
			}
			$slug  = null;
			$rest  = array();
			$url   = null;
			$attrs = '';
			$has   = array( 'type' => '', 'rel' => '', 'id' => '' );
			preg_match_all( '~(?=[^\t\n\f\r />])' . $pair . '~', $inner[1], $pairs, PREG_SET_ORDER );
			$seen = array();
			foreach ( $pairs as $a ) {
				$key = strtolower( $a[1] );
				// The first of two attributes with the same name counts. Marks in the content are not ours.
				// A name with "=", quotes or "<" could join its neighbour once something between them is gone.
				if ( isset( $seen[ $key ] ) || 0 === strpos( $key, 'data-lbp-' ) || strcspn( $key, "=\"'<" ) < strlen( $key ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$value        = isset( $a[2] ) ? $a[2] : '';
				if ( '' !== $value && false !== strpos( '"\'', $value[0] ) ) {
					$value = substr( $value, 1, -1 );
				}
				$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( isset( $has[ $key ] ) ) {
					$has[ $key ] = trim( $value );
				}
				$found = preg_match( '/^(?:src|srcset|data-src|data-srcset|data-lazy-src|data-lazy-srcset|data-litespeed-src|href|xlink:href|imagesrcset|data|poster|srcdoc)$/', $key )
					? $ask( preg_match( '/set$|doc$/', $key ) ? 'rough_service' : 'service_at', $value, in_array( $name, array( 'script', 'iframe' ), true ) ) : null;
				if ( ! $found ) {
					$attrs .= ' ' . $a[0];
					continue;
				}
				$slug = $found;
				if ( in_array( $name, array( 'script', 'iframe', 'img', 'link' ), true ) && preg_match( '/src$|^href$/', $key ) ) {
					$url = $value;
				} else {
					$rest[ $key ] = $value;
				}
			}
			if ( 'link' === $name && ! preg_match( '/stylesheet|preload|prefetch|preconnect|icon|manifest/i', $has['rel'] ) ) {
				$slug = null;
			}
			$type = $has['type'];
			if ( ! $slug && '' !== $text && ( 'style' === $name || ( 'script' === $name && self::is_code( $type ) ) ) && ! self::is_own_id( $has['id'] ) ) {
				$slug = 'style' === $name ? $ask( 'rough_service', $text, false ) : $ask( 'code_service', $text, false );
			}
			if ( ! $slug ) {
				continue; // Copied as it is with the next piece.
			}
			$out .= substr( $html, $at, $start - $at );
			$at   = $from;
			if ( 'style' === $name ) {
				// The blocked style element of the page itself, rewritten where it was: nothing to enqueue.
				$out .= '<style type="text/plain"' . $marks( $slug, array( 'data-lbp-css' => $text ) ) . '>';
				continue;
			}
			$more = null === $url ? array() : array( 'data-lbp-url' => $url );
			if ( 'script' === $name && '' !== $type ) {
				$more['data-lbp-type'] = $type;
			}
			if ( 'img' === $name && $rest ) {
				$more['data-lbp-set'] = reset( $rest );
			} elseif ( $rest ) {
				$more['data-lbp-rest'] = wp_json_encode( $rest, JSON_UNESCAPED_SLASHES );
			}
			$out .= '<' . $name . ( 'script' === $name ? ' type="text/plain"' : '' ) . $marks( $slug, $more ) . $attrs . '>' . $text;
		}
		if ( preg_last_error() ) {
			throw new \RuntimeException( 'The page is too long for the simple pass.' );
		}
		$out .= substr( $html, $at );
		if ( 'page' !== self::kind( $html ) ) {
			return $out;
		}
		$gate = "\n<!--noptimize-->" . self::gate( false ) . "<!--/noptimize-->\n";
		foreach ( array( '#<head(?=[\s>])[^>]*+>#i', '#<html(?=[\s>])[^>]*+>#i', '#<!doctype[^>]*+>#i' ) as $place ) {
			if ( preg_match( $place, $out, $m, PREG_OFFSET_CAPTURE ) ) {
				return substr_replace( $out, $gate, $m[0][1] + strlen( $m[0][0] ), 0 );
			}
		}
		return $gate . $out;
	}

	/* ───────── AMP ───────── */

	/** On an AMP page what needs consent is taken out, with a link to the normal page in its place. */
	private static function rewrite_amp( $html ) {
		self::reset( $html );
		$tags = new Liberonda_Privacy_HTML( $html );
		$page = '';
		while ( $tags->next_tag( 'LINK' ) ) {
			if ( 'canonical' === strtolower( trim( (string) $tags->get_attribute( 'rel' ) ) ) ) {
				$page = (string) $tags->get_attribute( 'href' );
			}
		}
		if ( function_exists( 'amp_is_canonical' ) && amp_is_canonical() ) {
			$page = ''; // This is the normal page.
		}
		$tags = new Liberonda_Privacy_HTML( $html );
		while ( $tags->next_tag() ) {
			$name = $tags->get_tag();
			$slug = null;
			$url  = '';
			if ( isset( self::AMP[ $name ] ) ) {
				$slug = self::AMP[ $name ];
				$slug = '' === $slug || '*' === $slug || self::blocks( $slug ) ? $slug : null;
				foreach ( '' === $slug ? array( 'src', 'srcset', 'poster' ) : array() as $attribute ) {
					$slug = $slug ? $slug : self::service_in( $attribute, $tags->get_attribute( $attribute ) );
				}
				$url = (string) $tags->get_attribute( 'src' );
			} elseif ( 'STYLE' === $name ) {
				$clean = self::clean_css( $tags->get_modifiable_text() );
				if ( $clean ) {
					$span = $tags->span();
					$tags->replace( $span[0], $span[1], Liberonda_Privacy_HTML::first_tag( $tags->slice( $span ) ) . $clean[0] . '</style>' );
				}
			} elseif ( isset( self::LOADS[ $name ] ) && ( 'SCRIPT' !== $name || null === $tags->get_attribute( 'custom-element' ) ) ) {
				$slug = self::service_of( $name, $tags );
				$url  = 'IFRAME' === $name ? (string) $tags->get_attribute( 'src' ) : '';
			}
			if ( ! $slug ) {
				continue;
			}
			$span = $tags->span();
			if ( isset( self::AMP[ $name ] ) || 'OBJECT' === $name || 'VIDEO' === $name || 'AUDIO' === $name ) {
				$close = stripos( $html, '</' . $name, $span[0] );
				$end   = false === $close ? false : strpos( $html, '>', $close );
				$span[1] = false === $end ? $span[1] : $end + 1 - $span[0];
			}
			$shown = isset( self::AMP[ $name ] ) ? ! in_array( $name, self::AMP_UNSEEN, true ) : 'IFRAME' === $name;
			$tags->replace( $span[0], $span[1], $shown ? self::amp_link( $slug, '' === $page ? self::readable( $url ) : $page ) : '' );
		}
		return $tags->result();
	}

	private static function amp_link( $slug, $url ) {
		$s    = Liberonda_Privacy_Services::get( $slug );
		$text = esc_html( $s ? str_replace( '{service}', Liberonda_Privacy_Services::name( $s ), Liberonda_Privacy_Texts::get( 'embed_plain' ) ) : Liberonda_Privacy_Texts::get( 'embed_elsewhere' ) );
		return '<p class="lbp-amp"' . Liberonda_Privacy_Languages::mark() . '>' . $text . ( '' === $url ? '' : ' <a href="' . esc_url( $url ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'embed_open' ) ) . '</a>' ) . '</p>';
	}

	/* ───────── Rewriting ───────── */

	/**
	 * Rewrite a whole page. $end is for a page that stops inside an element: the closing
	 * tag to try, with null as the answer when it does not help, or '' to take the page as it is.
	 */
	public static function rewrite( $html, $end = null ) {
		$html .= (string) $end;
		self::reset( $html );
		$drawings = false !== stripos( $html, '<svg' );
		$scan     = class_exists( 'Liberonda_Privacy_Scanner' ) && Liberonda_Privacy_Scanner::is_probe();
		$blocking = ! $scan && Liberonda_Privacy_Settings::get( 'general', 'blocking' );
		$marked   = false !== stripos( $html, 'data-lbp-' ) || false !== stripos( $html, 'lbp-embed' );
		$video    = false !== strpos( $html, 'elementor-widget-video' );
		$maps     = false !== stripos( $html, 'importmap' );
		$tags     = new Liberonda_Privacy_HTML( $html );
		$gate_at  = null;
		$in_head  = false;
		$implied  = false;
		// A piece of a page gets no gate: the page that loads it has one.
		$whole    = 'page' === self::kind( $html );
		$noscript = false;
		$player   = null;
		$drawing  = 0;
		// Most drawings only point to parts of their own: fill="url(#a)".
		$painted  = $blocking && $drawings && 0 !== preg_match( '/\b(?:' . implode( '|', array_slice( self::PAINT, 1 ) ) . ')\s*+=\s*+(?:"[^"]*?|\'[^\']*?|[^\s"\'>=]*?)(?:\(\s*+[^#\s]|\\\\|&)/i', $html );

		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$name   = $tags->get_tag();
			$closer = $tags->is_tag_closer();
			if ( null === $gate_at && $whole && ! $closer && 'HTML' !== $name && 'HEAD' !== $name ) {
				// Browsers open a head that was not written before the first element.
				$gate_at = $tags->span()[0];
				$in_head = true;
				$implied = true;
			}
			if ( $implied && ! $closer && ! in_array( $name, self::HEAD, true ) ) {
				$in_head = 'HEAD' === $name;
				$implied = false;
			}
			if ( 'NOSCRIPT' === $name ) {
				$noscript = ! $closer;
				continue;
			}
			if ( 'SVG' === $name ) {
				$drawing = $closer ? max( 0, $drawing - 1 ) : $drawing + ( $tags->has_self_closing_flag() ? 0 : 1 );
			}
			if ( $closer ) {
				if ( 'HEAD' === $name ) {
					$in_head = false;
				}
				continue;
			}
			if ( null === $gate_at && 'HEAD' === $name ) {
				$span    = $tags->span();
				$gate_at = $span[0] + $span[1];
				$in_head = true;
				continue;
			}
			if ( 'META' === $name && $in_head && null !== $tags->get_attribute( 'charset' ) ) {
				// Browsers look for the charset near the start of the page.
				$span = $tags->span();
				if ( '' === trim( substr( $html, $gate_at, $span[0] - $gate_at ) ) ) {
					$gate_at = $span[0] + $span[1];
				}
				continue;
			}

			if ( 'BASE' === $name ) {
				$base       = str_replace( '\\', '/', trim( (string) $tags->get_attribute( 'href' ) ) );
				$base       = 0 === strpos( $base, '//' ) ? 'https:' . $base : $base;
				self::$base = '' === self::$base && preg_match( '#^https?://#i', $base ) && ! in_array( strtolower( (string) wp_parse_url( $base, PHP_URL_HOST ) ), Liberonda_Privacy_Services::own_hosts(), true ) ? $base : self::$base;
				continue;
			}

			$own   = false;
			$raw   = null;
			$dirty = false;
			if ( $marked ) {
				$own   = Liberonda_Privacy_Scripts::owner( $tags->get_attribute( 'data-lbp-own' ) );
				$names = $tags->get_attribute_names_with_prefix( 'data-lbp-' );
				$dirty = $own || ( $names && array_intersect( $names, self::MARKS ) ) || $tags->has_class( 'lbp-embed' );
			}
			$new = null;
			if ( $dirty ) {
				$span = $tags->span();
				$raw  = self::strip( $tags->slice( $span ) );
				$new  = $raw;
			}

			// Where a drawing really ends is not certain, so these are read in every element.
			foreach ( $painted ? self::PAINT : array( 'style' ) as $attribute ) {
				$style = $blocking ? $tags->get_attribute( $attribute ) : null;
				if ( ! is_string( $style ) || ( false === stripos( $style, 'url(' ) && false === stripos( $style, 'image-set' ) && false === strpos( $style, '\\' ) ) ) {
					continue;
				}
				$clean = self::clean_css( $style );
				if ( $clean ) {
					$span  = $dirty ? $span : $tags->span();
					$raw   = self::with_attribute( null === $raw ? $tags->slice( $span ) : $raw, $attribute, $clean[0] );
					$new   = $raw;
					$dirty = true;
				}
			}

			if ( 'STYLE' === $name ) {
				$css = $tags->get_modifiable_text();
				// Inside a drawing the text is written as in the rest of the page: "&quot;" is a quote.
				// A "</svg" in it means that the style was never closed: the rest is the page.
				$coded = $drawings && false !== strpbrk( $css, '&<' ) && false === stripos( $css, '</svg' );
				$clean = $blocking && ! ( $coded && $drawing ) ? self::clean_css( $css ) : null;
				$coded = $coded && ! $clean;
				$clean = $blocking && $coded ? self::clean_css( self::drawing_text( $css ) ) : $clean;
				if ( $clean ) {
					$clean[0] = $coded ? str_replace( array( '&', '<' ), array( '&amp;', '&lt;' ), $clean[0] ) : $clean[0];
					$span = $dirty ? $span : $tags->span();
					$raw  = null === $raw ? $tags->slice( $span ) : $raw;
					$new  = '';
					foreach ( $clean[1] as $slug => $rules ) {
						$new .= self::plain_style( $slug, $rules, (string) $tags->get_attribute( 'media' ) );
					}
					$new .= Liberonda_Privacy_HTML::first_tag( $raw ) . $clean[0] . '</style>';
				}
			} elseif ( isset( self::$loads[ $name ] ) ) {
				if ( $blocking || ( $own && ! $scan ) ) {
					$slug = $own ? $own : self::service_of( $name, $tags );
					if ( $slug ) {
						if ( ! $own && 'SCRIPT' === $name && ( null !== $tags->get_attribute( 'src' ) || false !== strpos( $tags->get_modifiable_text(), 'createElement' ) ) ) {
						// Only what loads the service: a single event or a preconnect is no second copy.
						self::$foreign[ $slug ] = true;
					}
						$span = $dirty ? $span : $tags->span();
						$raw  = null === $raw ? $tags->slice( $span ) : $raw;
						$new  = self::block( $name, $raw, $slug, $noscript, $in_head );
					} elseif ( $maps && 'SCRIPT' === $name && null !== $gate_at && 'importmap' === strtolower( trim( (string) $tags->get_attribute( 'type' ) ) ) ) {
						$map = self::import_map( $tags->get_modifiable_text() );
						if ( $map ) {
							$span = $dirty ? $span : $tags->span();
							$new  = $map;
						}
					}
				}
			} elseif ( 'DIV' === $name && $video && $blocking ) {
				if ( $tags->has_class( 'elementor-widget-video' ) ) {
					$settings = (string) $tags->get_attribute( 'data-settings' );
					$player   = false !== strpos( $settings, 'youtu' ) ? 'youtube' : null;
				} elseif ( $player && $tags->has_class( 'elementor-video' ) && self::blocks( $player ) ) {
					// The player is created later by a script: put the notice in its place.
					$span = $dirty ? $span : $tags->span();
					$raw  = null === $raw ? $tags->slice( $span ) : $raw;
					if ( '</div>' === substr( $html, $span[0] + $span[1], 6 ) ) {
						$span[1] += 6;
						$new      = self::wrap( $player, $raw . '</div>' );
					}
					$player = null;
				}
			}
			if ( null !== $new ) {
				$tags->replace( $span[0], $span[1], $new );
			}
			unset( $span );
		}

		if ( '' !== $end && $tags->paused_at_incomplete_token() ) {
			if ( $end ) {
				return null;
			}
			// Browsers use a frame or a style that is never closed, the tag processor stops before it.
			foreach ( array( '</iframe>', '</style>', '' ) as $end ) {
				$out = '' === $end || false !== stripos( $html, '<' . substr( $end, 2, -1 ) ) ? self::rewrite( $html, $end ) : null;
				if ( null !== $out ) {
					return $out;
				}
			}
		}

		self::discover();
		if ( null !== $gate_at ) {
			// The comments keep optimisers from merging the gate into a file.
			$tags->replace( $gate_at, 0, "\n<!--noptimize-->" . self::gate( $scan ) . self::carriers() . "<!--/noptimize-->\n" );
		}
		$out = $tags->result();
		return $end && substr( $out, -strlen( $end ) ) === $end ? substr( $out, 0, -strlen( $end ) ) : $out;
	}

	/** Start a new page. */
	private static function reset( $html ) {
		// Changes with the content, so nobody can know it while writing that content.
		self::$key     = substr( hash_hmac( 'sha256', $html, wp_salt( 'nonce' ) ), 0, 20 );
		self::$found   = array();
		self::$foreign = array();
		self::$handles = array();
		self::$css     = array();
		self::$modules = array();
		self::$base    = '';
		self::$shadow  = false !== stripos( $html, 'shadowrootmode' );
		self::$lazy    = array_filter( self::LAZY, function ( $attribute ) use ( $html ) {
			return 'src' === $attribute || false !== stripos( $html, $attribute );
		} );
		self::$loads   = array_map( function ( $list ) use ( $html ) {
			return array_filter( $list, function ( $attribute ) use ( $html ) {
				return 'src' === $attribute || false !== stripos( $html, $attribute );
			} );
		}, self::LOADS );
		if ( false !== stripos( $html, '<svg' ) ) {
			self::$loads['SCRIPT'] = self::$loads['USE'];
		}
	}

	/** Remove attributes that only this class may write, and the class of its wrappers. */
	private static function strip( $raw ) {
		$t = new WP_HTML_Tag_Processor( $raw );
		$t->next_tag();
		foreach ( (array) $t->get_attribute_names_with_prefix( 'data-lbp-' ) as $name ) {
			if ( in_array( $name, self::MARKS, true ) ) {
				$t->remove_attribute( $name );
			}
		}
		$t->remove_class( 'lbp-embed' );
		return $t->get_updated_html();
	}

	private static function with_attribute( $raw, $name, $value ) {
		$t = new WP_HTML_Tag_Processor( $raw );
		$t->next_tag();
		$t->set_attribute( $name, $value );
		return $t->get_updated_html();
	}

	/** Must this service be held back on the server? */
	private static function blocks( $slug ) {
		return Liberonda_Privacy_Services::needs_consent( $slug ) && ! Liberonda_Privacy_Signals::is_free( $slug );
	}

	/** Service to hold back for an address, or null. */
	private static function service_at( $url ) {
		$slug = is_string( $url ) ? Liberonda_Privacy_Services::match_url( $url, self::$base ) : null;
		return $slug && self::blocks( $slug ) ? $slug : null;
	}

	/** The same for the value of an attribute, which may hold several addresses or a document. */
	private static function service_in( $attribute, $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		if ( 'srcdoc' === $attribute ) {
			$tags = new WP_HTML_Tag_Processor( $value );
			while ( $tags->next_tag() ) {
				$name = $tags->get_tag();
				$css  = self::css_service( 'STYLE' === $name ? $tags->get_modifiable_text() : $tags->get_attribute( 'style' ) );
				$slug = $css || ! isset( self::$loads[ $name ] ) ? $css : self::service_of( $name, $tags );
				if ( $slug ) {
					return $slug;
				}
			}
			return null;
		}
		if ( false !== strpos( $attribute, 'srcset' ) ) {
			// An address may contain commas, a size may contain brackets.
			if ( false === preg_match_all( '/([^\s,](?:\S*[^\s,])?)(?:\([^)]*+\)?|[^,(])*+/', $value, $m ) ) {
				$m = array( 1 => explode( ' ', strtr( $value, "\t\n\f\r,", '     ' ) ) );
			}
		} elseif ( in_array( $attribute, self::LOADS['ANIMATE'], true ) ) {
			// Either an address or a piece of style; "values" is a list.
			$slug = self::css_service( $value );
			if ( $slug ) {
				return $slug;
			}
			$m = array( 1 => explode( ';', $value ) );
		}
		foreach ( isset( $m ) ? $m[1] : array( $value ) as $url ) {
			$slug = self::service_at( $url );
			if ( $slug ) {
				return $slug;
			}
		}
		return null;
	}

	/** Slug of the service an element belongs to when it must be blocked, or null. */
	private static function service_of( $name, $tags ) {
		$slug = null;
		if ( 'SCRIPT' === $name ) {
			$id = (string) $tags->get_attribute( 'id' );
			if ( self::is_own_id( $id ) || ! self::is_code( $tags->get_attribute( 'type' ) ) ) {
				return null;
			}
			$src  = self::script_address( $tags );
			$url  = $src ? $tags->get_attribute( $src ) : '';
			$code = $src ? self::code_in( $url ) : ( preg_match( '/-js-(extra|translations)$/', $id ) ? '' : $tags->get_modifiable_text() );
			$slug = null === $code ? self::service_at( $url ) : self::code_service( $code );
			if ( ! $slug && preg_match( '/^(.+)-js(-before|-after)?$/', $id, $m ) ) {
				$slug = self::service_of_handle( $m[1] );
			}
			return $slug;
		}
		if ( 'IFRAME' === $name || 'IMG' === $name ) {
			foreach ( self::$lazy as $attribute ) {
				$slug = self::service_at( $tags->get_attribute( $attribute ) );
				if ( $slug ) {
					return $slug;
				}
			}
		} elseif ( 'LINK' === $name ) {
			if ( 0 === preg_match( '/stylesheet|preload|prefetch|preconnect|icon|manifest/i', (string) $tags->get_attribute( 'rel' ) ) ) {
				return null;
			}
			$slug = self::service_at( $tags->get_attribute( 'href' ) );
		}
		foreach ( $slug ? array() : self::$loads[ $name ] as $attribute ) {
			$slug = self::service_in( $attribute, $tags->get_attribute( $attribute ) );
			if ( $slug ) {
				break;
			}
		}
		return $slug;
	}

	/** Service of a piece of code, or null. */
	private static function code_service( $code ) {
		$slug = Liberonda_Privacy_Services::match_inline( $code );
		return $slug && self::blocks( $slug ) ? $slug : self::imported( $code );
	}

	/** Code written in an address: optimisers turn inline scripts into data:text/javascript;base64,… Null for any other address. */
	private static function code_in( $url ) {
		if ( ! preg_match( '/^\s*+data:([^,]{0,200}),/i', substr( $url, 0, 300 ), $m ) ) {
			return null;
		}
		$text = rawurldecode( substr( $url, strlen( $m[0] ), 270000 ) );
		return preg_match( '/;\s*base64\s*$/i', $m[1] ) ? (string) base64_decode( $text ) : $text; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- reads what a browser would run.
	}

	/** Name of the attribute with the address of a script. Those inside a drawing use "href". */
	private static function script_address( $tag ) {
		if ( is_string( $tag->get_attribute( 'src' ) ) ) {
			return 'src';
		}
		foreach ( self::$loads['SCRIPT'] as $attribute ) {
			if ( is_string( $tag->get_attribute( $attribute ) ) ) {
				return $attribute;
			}
		}
		return null;
	}

	/** Service that a script loads with import, or null. */
	private static function imported( $code ) {
		if ( false === strpos( $code, 'import' ) && false === strpos( $code, 'from' ) ) {
			return null;
		}
		if ( false === preg_match_all( '#\b(?:import|from)(?:\s|\(|/\*.{0,999}?\*/|//[^\n]{0,999}+\n){0,99}+(["\'`])((?:\\\\(?:\r\n|.)|(?!\1)[^\\\\\n])++)\1#s', $code, $m ) ) {
			return self::rough_service( $code );
		}
		foreach ( $m[2] as $name ) {
			$name = preg_replace_callback( '/\\\\(?:u\{([0-9a-f]+)\}|u([0-9a-f]{4})|x([0-9a-f]{2})|(.))/is', function ( $c ) {
				$code = isset( $c[4] ) ? 128 : hexdec( end( $c ) );
				return $code < 128 ? chr( $code ) : end( $c );
			}, $name );
			$slug = self::service_at( $name );
			foreach ( $slug ? array() : self::$modules as $prefix => $service ) {
				if ( $name === (string) $prefix || ( '/' === substr( $prefix, -1 ) && 0 === strpos( $name, $prefix ) ) ) {
					$slug = $service;
				}
			}
			if ( $slug ) {
				return $slug;
			}
		}
		return null;
	}

	/**
	 * An import map cannot be corrected once modules are running, and it must
	 * stand before them: the gate writes it, without the names not allowed yet.
	 */
	private static function import_map( $json ) {
		$map   = json_decode( $json );
		$found = false;
		foreach ( is_object( $map ) ? array_merge( array( isset( $map->imports ) ? $map->imports : null ), isset( $map->scopes ) ? array_values( (array) $map->scopes ) : array() ) : array() as $list ) {
			foreach ( is_object( $list ) ? $list : array() as $name => $url ) {
				$slug = self::service_at( $url );
				if ( $slug ) {
					self::$modules[ $name ] = $slug;
					self::$found[ $slug ]   = true;
					$found                  = true;
				}
			}
		}
		return $found ? '<!--noptimize-->' . wp_get_inline_script_tag( 'liberondaPrivacyGate.map(' . wp_json_encode( $map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ')', array( 'data-cfasync' => 'false', 'data-no-optimize' => '1', 'data-no-defer' => '1', 'nowprocket' => true ) ) . '<!--/noptimize-->' : null;
	}

	/** Script types that browsers execute; anything else is data. */
	private static function is_code( $type ) {
		return ! is_string( $type ) || '' === trim( $type ) || preg_match( '#^\s*(module|(text|application)/(x-)?(java|ecma)script|text/(javascript1\.[0-5]|jscript|livescript))\s*(;.*)?$#i', $type );
	}

	/**
	 * A script that needs a blocked library would fail without it and never
	 * start afterwards, so it waits together with the library.
	 */
	private static function service_of_handle( $handle, $depth = 0 ) {
		if ( array_key_exists( $handle, self::$handles ) ) {
			return self::$handles[ $handle ];
		}
		self::$handles[ $handle ] = null;
		$all = wp_scripts()->registered;
		if ( $depth > 20 || ! isset( $all[ $handle ] ) ) {
			return null;
		}
		$slug = is_string( $all[ $handle ]->src ) && $all[ $handle ]->src ? Liberonda_Privacy_Services::match_url( $all[ $handle ]->src ) : null;
		$slug = $slug && self::blocks( $slug ) ? $slug : null;
		foreach ( $slug ? array() : (array) $all[ $handle ]->deps as $dep ) {
			$slug = self::service_of_handle( $dep, $depth + 1 );
			if ( $slug ) {
				break;
			}
		}
		/** Return null to let a script run although a library it depends on is blocked. */
		self::$handles[ $handle ] = apply_filters( 'liberonda_privacy_block_dependent', $slug, $handle );
		return self::$handles[ $handle ];
	}

	/* Style rules */

	/** Service of the first blocked address in a style sheet, or null. */
	private static function css_service( $css ) {
		$found = null;
		$rest  = self::each_address( $css, function ( $all, $slug ) use ( &$found ) {
			$found = $found ? $found : $slug;
			return $all;
		} );
		return null === $rest && ! $found ? self::rough_service( $css ) : $found;
	}

	/** For text too long to be read properly: the first service whose address stands in it. */
	private static function rough_service( $text ) {
		$text = self::css_plain( $text );
		for ( $word = strtok( $text, " \t\r\n\f\"'`(),;" ); false !== $word; $word = strtok( " \t\r\n\f\"'`(),;" ) ) {
			$slug = self::service_at( $word );
			if ( $slug ) {
				return $slug;
			}
		}
		return null;
	}

	/** Text of a style inside a drawing, as browsers read it: only its own text counts, not that of elements in it. */
	private static function drawing_text( $css ) {
		$depth = 0;
		$text  = preg_replace_callback( '/<!\[CDATA\[(.*?)(?:\]\]>|\z)|<!--(?:-?>|.*?(?:--!?>|\z))|<[a-z\/!?](?:"[^"]*+(?:"|\z)|\'[^\']*+(?:\'|\z)|[^"\'>])*+(?:>|\z)|[^<]++|</is', function ( $m ) use ( &$depth ) {
			$tag = isset( $m[0][1] ) && '<' === $m[0][0] ? $m[0][1] : '';
			if ( '!' === $tag ) {
				return isset( $m[1] ) && ! $depth ? $m[1] : '';
			}
			if ( '/' === $tag ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( '' !== $tag ) {
				$depth += '/>' === substr( $m[0], -2 ) ? 0 : 1;
			} elseif ( ! $depth ) {
				return html_entity_decode( $m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			return '';
		}, $css );
		return null === $text ? $css : $text;
	}

	/**
	 * Take what loads from blocked services out of style rules. Imports and fonts
	 * are cut and returned by service. Any other address becomes a variable that
	 * is empty for now, so rules keep their order and their meaning.
	 * Null when there is nothing to block, else { rules left, { service: rules cut } }.
	 */
	private static function clean_css( $css ) {
		$cut  = array();
		$done = false;
		$rest = self::each_address( $css, function ( $all, $slug, $address ) use ( &$cut, &$done ) {
			$done                 = true;
			self::$found[ $slug ] = true;
			if ( '@' === $all[0] ) {
				$cut[ $slug ] = ( isset( $cut[ $slug ] ) ? $cut[ $slug ] : '' ) . $all . "\n";
				return ' ';
			}
			$name                       = '--lbp-' . substr( md5( $address ), 0, 8 );
			self::$css[ $slug ][ $name ] = $address;
			return 'var(' . $name . ',none)';
		} );
		if ( null === $rest ) {
			$slug = self::rough_service( $css );
			if ( ! $slug ) {
				return null;
			}
			self::$found[ $slug ] = true;
			return array( '', array( $slug => $css ) );
		}
		// What is left must not close the element: "</st\\79le>" was harmless before.
		return $done ? array( str_ireplace( '</style', '<\\/style', $rest ), $cut ) : null;
	}

	/** Call $fn( text, service, url( … ) ) for every blocked import, font and address; the result takes its place. Null when the text is too long for that. */
	private static function each_address( $css, $fn ) {
		// Most style sheets have no address of another site.
		if ( ! is_string( $css ) || ( '' === self::$base && false === strpos( $css, '//' ) && false === strpos( $css, '\\' ) && ! preg_match( '/(?:https?|wss?):/i', $css ) ) ) {
			return $css;
		}
		if ( false !== strpos( $css, '\\' ) ) {
			// Letters written as escapes mean the same without them: "@im\port" is an import.
			// A backslash at the end means nothing.
			$css = preg_replace_callback( '/\\\\(?:([0-9a-f]{1,6})(?:\r\n|\s)?|([g-z])|.|\z)/is', function ( $m ) {
				if ( '\\' === $m[0] ) {
					return '';
				}
				$letter = isset( $m[2] ) ? $m[2] : ( isset( $m[1] ) && hexdec( $m[1] ) < 128 ? chr( hexdec( $m[1] ) ) : '' );
				return ctype_alpha( $letter ) ? $letter : $m[0];
			}, $css );
		}
		$string  = self::CSS_STRING;
		$url     = self::CSS_URL;
		$comment = '/\*.*?(?:\*/|\z)';
		$one     = function ( $m ) use ( $fn ) {
			$slug = self::service_at( self::css_address( $m[0] ) );
			return $slug ? $fn( $m[0], $slug, self::css_url( $m[0] ) ) : $m[0];
		};
		$failed  = false;
		$out     = preg_replace_callback(
			"#$comment|@import(?![\w-])(?:$comment|$string|$url|[^;{\"'@])*+(?:;|(?=@)|\z)|@font-face(?:\s|$comment)*+\{(?:$comment|$string|$url|[^}\"'])*+(?:\}|\z)|(?<![\w-])$url|image-set\((?:$string|$url|\([^()]*\)|[^()\"'])*+\)?|$string#is",
			function ( $m ) use ( $fn, $one, $string, $url, $comment, &$failed ) {
				$first = strtolower( $m[0][0] );
				if ( 'u' === $first ) {
					return $one( $m );
				}
				if ( 'i' === $first ) {
					$set    = preg_replace_callback( "#$url|$string#is", $one, $m[0] );
					$failed = $failed || null === $set;
					return $set;
				}
				if ( '@' === $first ) {
					$failed = $failed || false === preg_match_all( "#$comment|$url|$string#is", $m[0], $parts );
					foreach ( $failed ? array() : $parts[0] as $part ) {
						$slug = '/' === $part[0] ? null : self::service_at( self::css_address( $part ) );
						if ( $slug ) {
							return $fn( $m[0], $slug, '' );
						}
					}
				}
				return $m[0];
			},
			$css
		);
		return $failed ? null : $out;
	}

	/** Text of a string or of url( … ): { quote, content }. */
	private static function css_text( $part ) {
		$part = preg_replace( '/^url\(\s*/i', '', $part );
		$q    = $part ? $part[0] : '';
		if ( '"' === $q || "'" === $q ) {
			$read = preg_match( '/^.([^' . $q . '\\\\]*+(?:\\\\.[^' . $q . '\\\\]*+)*+)/s', $part, $m );
			return array( $q, $read ? $m[1] : substr( $part, 1 ) );
		}
		return array( '', rtrim( ')' === substr( $part, -1 ) ? substr( $part, 0, -1 ) : $part ) );
	}

	private static function css_url( $part ) {
		list( $q, $text ) = self::css_text( $part );
		return 'url(' . $q . $text . $q . ')';
	}

	private static function css_address( $part ) {
		return self::css_plain( self::css_text( $part )[1] );
	}

	/** Text without escapes. */
	private static function css_plain( $text ) {
		$plain = preg_replace_callback( '/\\\\(?:([0-9a-f]{1,6})(?:\r\n|\s)?|\r?\n|(.))/is', function ( $m ) {
			return isset( $m[2] ) ? $m[2] : ( isset( $m[1] ) && hexdec( $m[1] ) < 128 ? chr( hexdec( $m[1] ) ) : '' );
		}, $text );
		return null === $plain ? $text : $plain;
	}

	/** The variables that give the addresses back, one style for each service. */
	private static function carriers() {
		$out = '';
		foreach ( self::$css as $slug => $list ) {
			$css = '';
			foreach ( $list as $name => $address ) {
				$css .= $name . ':' . $address . ';';
			}
			$out .= self::plain_style( $slug, ':root{' . $css . '}', '' );
		}
		return $out;
	}

	private static function mark( $tag, $slug ) {
		$tag->set_attribute( 'data-lbp-key', self::$key );
		$tag->set_attribute( 'data-lbp-service', $slug );
		$tag->set_attribute( 'data-lbp-category', self::category( $slug ) );
	}

	private static function category( $slug ) {
		$s = Liberonda_Privacy_Services::get( $slug );
		return $s ? $s['category'] : Liberonda_Privacy_Scripts::category( $slug );
	}

	/** The blocked version of one element. */
	private static function block( $name, $raw, $slug, $noscript, $in_head ) {
		self::$found[ $slug ] = true;
		$s = Liberonda_Privacy_Services::get( $slug );
		$t = new WP_HTML_Tag_Processor( $raw );
		$t->next_tag();

		self::mark( $t, $slug );

		if ( 'SCRIPT' === $name ) {
			$type = $t->get_attribute( 'type' );
			$from = self::script_address( $t );
			$src  = $from ? $t->get_attribute( $from ) : null;
			if ( is_string( $type ) && '' !== trim( $type ) && false === stripos( $type, 'text/javascript' ) ) {
				$t->set_attribute( 'data-lbp-type', $type );
			}
			$t->set_attribute( 'type', 'text/plain' );
			if ( is_string( $src ) ) {
				$t->set_attribute( 'data-lbp-url', $src );
				$t->remove_attribute( $from );
			}
			$out = $t->get_updated_html();
			if ( is_string( $src ) && ! $in_head && ! $t->get_attribute( 'id' ) && ! empty( $s['notice'] ) && Liberonda_Privacy_Settings::get( 'general', 'placeholders' ) ) {
				$out .= self::wrap( $slug, '' );
			}
			return $out;
		}

		// Attributes that may stay are left alone. A snippet of the owner waits as a whole.
		$rest = array();
		foreach ( self::LOADS[ $name ] as $attribute ) {
			$value = $t->get_attribute( $attribute );
			if ( is_string( $value ) && ( ! $s || self::service_in( $attribute, $value ) ) ) {
				$rest[ $attribute ] = $value;
				$t->remove_attribute( $attribute );
			}
		}

		if ( 'LINK' === $name && is_string( $t->get_attribute( 'href' ) ) ) {
			$t->set_attribute( 'data-lbp-url', $t->get_attribute( 'href' ) );
			$t->remove_attribute( 'href' );
		}

		$url = '';
		if ( 'IMG' === $name || 'IFRAME' === $name ) {
			// The address may sit in a lazy loading attribute.
			foreach ( self::LAZY as $attribute ) {
				$value = $t->get_attribute( $attribute );
				if ( is_string( $value ) && ( $s ? self::service_at( $value ) : Liberonda_Privacy_Services::match_url( $value ) || 'src' === $attribute ) ) {
					$url = $value;
					break;
				}
			}
			if ( '' !== $url ) {
				foreach ( self::LAZY as $attribute ) {
					$t->remove_attribute( $attribute );
				}
				$t->set_attribute( 'data-lbp-url', $url );
			}
		}

		if ( 'IMG' === $name ) {
			$set = array_diff_key( $rest, array( 'srcset' => 1 ) );
			if ( $rest ) {
				$t->set_attribute( 'data-lbp-set', isset( $rest['srcset'] ) ? $rest['srcset'] : reset( $set ) );
			}
			// The tag processor refuses data: addresses, so this one is added by hand.
			$html = $t->get_updated_html();
			return '' === $url ? $html : '<img src="' . self::BLANK . '"' . substr( $html, 4 );
		}
		if ( $rest ) {
			$t->set_attribute( 'data-lbp-rest', wp_json_encode( $rest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		}
		if ( 'IFRAME' !== $name ) {
			return $t->get_updated_html();
		}

		if ( '' !== $url ) {
			// The content of its own is a preview of the same service, often with an image from there.
			$t->remove_attribute( 'srcdoc' );
			$t->remove_attribute( 'data-lbp-rest' );
		}
		$hidden = preg_match( '/display\s*:\s*none|visibility\s*:\s*hidden/i', (string) $t->get_attribute( 'style' ) )
			|| in_array( trim( (string) $t->get_attribute( 'width' ) ), array( '0', '1' ), true )
			|| in_array( trim( (string) $t->get_attribute( 'height' ) ), array( '0', '1' ), true );
		$out    = $t->get_updated_html();
		return $noscript || $hidden || ! Liberonda_Privacy_Settings::get( 'general', 'placeholders' ) ? $out : self::wrap( $slug, $out, $url );
	}

	/**
	 * The rules travel in an attribute: browsers look for @import inside style
	 * elements in advance, whatever their type says.
	 */
	private static function plain_style( $slug, $css, $media ) {
		// Tools that merge styles would drop this one, because it looks empty.
		// Replaces an element of the page, at its place, while the finished page is rewritten.
		$t = new WP_HTML_Tag_Processor( '<style type="text/plain" data-no-optimize="1"></style>' );
		$t->next_tag();
		self::mark( $t, $slug );
		$t->set_attribute( 'data-lbp-css', $css );
		if ( '' !== $media ) {
			$t->set_attribute( 'media', $media );
		}
		return $t->get_updated_html();
	}

	/** Box over which consent.js draws the notice for blocked content. */
	private static function wrap( $slug, $content, $url = '' ) {
		self::$found[ $slug ] = true;
		$s   = Liberonda_Privacy_Services::get( $slug );
		$url = self::readable( $url );
		// Read only where consent.js does not arrive. Its box has no slot of this name, so there they do not appear.
		$content .= '<span class="lbp-words" slot="lbp-words"' . Liberonda_Privacy_Languages::mark() . '>'
			. esc_html( str_replace( '{service}', $s ? Liberonda_Privacy_Services::name( $s ) : Liberonda_Privacy_Settings::site_name(), Liberonda_Privacy_Texts::get( 'embed_plain' ) ) )
			. ( '' === $url ? '' : ' <a href="' . esc_url( $url ) . '" rel="noopener noreferrer">' . esc_html( Liberonda_Privacy_Texts::get( 'embed_open' ) ) . '</a>' ) . '</span>';
		return '<div class="lbp-embed" data-lbp-key="' . esc_attr( self::$key ) . '" data-lbp-service="' . esc_attr( $slug ) . '" data-lbp-category="' . esc_attr( self::category( $slug ) ) . '">' . $content . '</div>';
	}

	/** Address of an embed for a person who opens it apart: the page of a video, not its player. */
	private static function readable( $url ) {
		$url = 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		return preg_replace( array(
			'#^https?://(?:www\.)?youtube(?:-nocookie)?\.com/embed/(?!videoseries|live_stream)([\w-]+).*$#is',
			'#^https?://player\.vimeo\.com/video/(\d+).*$#is',
			'#^https?://(?:www\.)?dailymotion\.com/embed/video/(\w+).*$#is',
			'#^https?://open\.spotify\.com/embed/([\w/]+).*$#is',
		), array( 'https://www.youtube.com/watch?v=$1', 'https://vimeo.com/$1', 'https://www.dailymotion.com/video/$1', 'https://open.spotify.com/$1' ), $url );
	}

	/** Services seen on a page for the first time are added to the list of services in use. */
	private static function discover() {
		if ( self::$foreign && self::is_public_view() ) {
			/** Services that a public page loads by itself, not through a connection. List of slugs. */
			do_action( 'liberonda_privacy_services_met', array_keys( self::$foreign ) );
		}
		if ( ! Liberonda_Privacy_Settings::get( 'general', 'detections' ) || ! self::is_public_view() ) {
			return;
		}
		foreach ( array_keys( self::$found ) as $slug ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			if ( $s && ! $s['active'] && ! $s['decided'] ) {
				Liberonda_Privacy_Services::activate( $slug, 'page' );
				// The notice in this copy of the page does not list the service yet.
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- name read by cache plugins.
				}
			}
		}
	}
	/**
	 * Whether this page is what the public sees. Drafts and pages built for
	 * other logged-in people must not decide what the notice lists.
	 */
	private static function is_public_view() {
		if ( is_preview() || ( is_singular() && 'publish' !== get_post_status( get_queried_object_id() ) ) ) {
			return false;
		}
		return ! is_user_logged_in() || current_user_can( 'manage_options' );
	}


	/* ───────── Gate ───────── */

	/** Data for gate.js. Depends on the page, never on the visitor. */
	private static function config( $scan ) {
		$services = array();
		$listed   = array();
		$blocking = Liberonda_Privacy_Settings::get( 'general', 'blocking' );
		foreach ( Liberonda_Privacy_Services::library() as $slug => $unused ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			if ( ( $s['active'] || isset( self::$found[ $slug ] ) ) && ( $s['domains'] || isset( self::$found[ $slug ] ) ) ) {
				$row = array( 'slug' => $slug, 'category' => $s['category'], 'domains' => $blocking ? array_values( $s['domains'] ) : array() );
				if ( Liberonda_Privacy_Signals::is_free( $slug ) ) {
					$row['free'] = 1;
				}
				if ( ! $s['active'] ) {
					$row['loose'] = 1;
				}
				$services[]      = $row;
				$listed[ $slug ] = true;
			}
		}
		foreach ( array_keys( self::$found ) as $slug ) {
			if ( ! isset( $listed[ $slug ] ) ) {
				$services[] = array( 'slug' => $slug, 'category' => self::category( $slug ), 'domains' => array(), 'loose' => 1 );
			}
		}
		// "loose" services are not listed in the preferences, so their category decides.
		// Services not in use yet are blocked too, if a script adds them later.
		$known = array();
		foreach ( $blocking ? Liberonda_Privacy_Services::library() : array() as $slug => $unused ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			if ( ! isset( $listed[ $slug ] ) && Liberonda_Privacy_Services::needs_consent( $slug ) && ! Liberonda_Privacy_Signals::is_free( $slug ) && $s['domains'] ) {
				$known[ $s['category'] ][] = implode( ' ', $s['domains'] );
			}
		}
		$general = Liberonda_Privacy_Settings::get( 'general' );
		return Liberonda_Privacy_Consent::cookie_config() + Liberonda_Privacy_Public::gate_config( $scan ) + array(
			'key'          => self::$key,
			'version'      => (string) $general['policy_version'],
			'duration'     => Liberonda_Privacy_Consent::duration(),
			'gpc'          => (bool) $general['respect_gpc'],
			'placeholders' => (bool) $general['placeholders'],
			'open'         => (bool) $scan,
			'shadow'       => self::$shadow,
			'own'          => Liberonda_Privacy_Services::own_hosts(),
			'services'     => $services,
			'known'        => (object) array_map( function ( $list ) { return implode( ' ', $list ); }, $known ),
		);
	}

	/** Inline script and style for the top of the page. */
	private static function gate( $scan ) {
		// "/*" inside a pattern would look like a comment to simple HTML minifiers.
		$config = str_replace( '*', '\u002a', wp_json_encode( self::config( $scan ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$js     = 'window.liberondaPrivacyGate={config:' . $config . "};\n" . self::file( 'gate.min.js' );
		/** Code that must run right after the gate and before any other script. */
		$js    .= apply_filters( 'liberonda_privacy_gate_script', '' );
		if ( $scan ) {
			$js .= Liberonda_Privacy_Scanner::probe();
		}
		// Not enqueued: the gate and its style go into the finished page in front of everything else, also of scripts
		// that a theme prints by hand. The queue of WordPress cannot promise that.
		$attributes = array( 'id' => 'lbp-gate' ) + self::OPT_OUT;
		// WordPress positions the frame of a responsive embed; the box takes that place.
		$css = '.lbp-words{display:none}@media(scripting:none){.lbp-words{display:block}}.lbp-embed{max-width:100%}.wp-embed-responsive .wp-has-aspect-ratio .wp-block-embed__wrapper{position:relative;display:grid;grid-template-columns:minmax(0,1fr)}.wp-has-aspect-ratio .wp-block-embed__wrapper::before,.wp-has-aspect-ratio .lbp-embed{grid-area:1/1}';
		// Sites with a Content-Security-Policy add their nonce to scripts through this filter of WordPress.
		$nonce = apply_filters( 'wp_inline_script_attributes', $attributes, $js ); // phpcs:ignore WordPress.NamingConventions -- WordPress.
		$nonce = is_array( $nonce ) && ! empty( $nonce['nonce'] ) ? ' nonce="' . esc_attr( $nonce['nonce'] ) . '"' : '';
		return wp_get_inline_script_tag( $js, $attributes ) . '<style id="lbp-gate-css"' . $nonce . '>' . $css . '' . "</style>\n";
	}

	/** Script file for inline printing. */
	public static function file( $name ) {
		return (string) file_get_contents( LIBERONDA_PRIVACY_PLUGIN_DIR . 'assets/public/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
	}
}
