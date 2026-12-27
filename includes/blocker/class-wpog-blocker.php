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

require_once __DIR__ . '/class-wpog-html.php';

class WPOG_Blocker {

	/** Attributes this class writes. Found in the page before that, they are somebody else's and get removed. */
	const MARKS = array( 'data-wpog-key', 'data-wpog-url', 'data-wpog-set', 'data-wpog-rest', 'data-wpog-type', 'data-wpog-css', 'data-wpog-late', 'data-wpog-own', 'data-wpog-service', 'data-wpog-category' );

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
		add_action( 'wpog_services_updated', array( __CLASS__, 'schedule_purge' ) );
		add_action( 'wpog_settings_updated', array( __CLASS__, 'schedule_purge' ) );
		add_filter( 'autoptimize_filter_js_exclude', function ( $list ) {
			return is_array( $list ) ? $list + array( 'WPOG_GATE' => '' ) : $list . ', WPOG_GATE, wpog-gate';
		} );
		// Data of a restored script must be there before it.
		add_filter( 'litespeed_optm_js_defer_exc', function ( $list ) {
			return array_merge( (array) $list, array( '-js-extra' ) );
		} );
		// Blocked styles have no address and no content: merging would lose them.
		foreach ( array( 'autoptimize_filter_css_exclude', 'breeze_filter_css_exclude' ) as $filter ) {
			add_filter( $filter, function ( $list ) {
				return $list . ', data-wpog-key';
			} );
		}
		// Lazy loading that picks frames by address would replace the blocked ones.
		add_filter( 'breeze_iframe_lazy_load_list', function ( $list ) {
			return array_filter( (array) $list, function ( $part ) {
				$slug = WPOG_Services::match_url( "https://$part/" );
				return ! $slug || ! self::blocks( $slug );
			} );
		} );
		// Web fonts merged into a file of this site would load from there without a choice.
		add_filter( 'wp-optimize-minify-default-exclusions', function ( $list ) {
			return self::blocks( 'google-fonts' ) ? array_merge( (array) $list, array( 'fonts.googleapis.com' ) ) : $list;
		} );
	}

	/** Cached pages contain the old settings: ask the cache plugins to drop them. */
	public static function schedule_purge() {
		if ( ! has_action( 'shutdown', array( __CLASS__, 'purge_caches' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'purge_caches' ), 20 );
		}
	}

	public static function purge_caches() {
		foreach ( array( 'rocket_clean_domain', 'wp_cache_clear_cache', 'w3tc_flush_posts', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache', 'wpo_cache_flush' ) as $function ) {
			if ( function_exists( $function ) ) {
				$function();
			}
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions -- LiteSpeed Cache.
		do_action( 'cache_enabler_clear_complete_cache' ); // phpcs:ignore WordPress.NamingConventions -- Cache Enabler.
		do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions -- Breeze.
		do_action( 'wphb_clear_page_cache' ); // phpcs:ignore WordPress.NamingConventions -- Hummingbird.
		do_action( 'jetpack_boost_clear_page_cache_all' ); // phpcs:ignore WordPress.NamingConventions -- Jetpack Boost.
	}

	public static function leave_gate_alone( $list ) {
		if ( is_array( $list ) ) {
			$list[] = 'WPOG_GATE';
		}
		return $list;
	}

	/** Is this a normal page for a visitor, where the cookie module must act? */
	public static function runs() {
		$runs = WPOG_Settings::get( 'general', 'enabled' )
			&& ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			&& ! is_feed() && ! is_robots() && ! is_trackback() && ! is_embed() && ! is_customize_preview()
			&& ! self::is_editing()
			&& ! ( function_exists( 'amp_is_request' ) && amp_is_request() );
		/** Last word on whether the cookie module acts on this page. */
		return (bool) apply_filters( 'wpog_blocker_runs', $runs );
	}

	/** Page builders load the page inside their editor. Only people who can edit may skip the blocking. */
	private static function is_editing() {
		$keys = array( 'elementor-preview', 'fl_builder', 'et_fb', 'vc_editable', 'ct_builder', 'bricks', 'brizy-edit-iframe', 'breakdance', 'tve', 'uxb_iframe', 'customize_changeset_uuid', 'is-editor-iframe' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses how the page is shown.
		return array_intersect_key( $_GET, array_flip( $keys ) ) && current_user_can( 'edit_posts' );
	}

	public static function start() {
		if ( self::runs() ) {
			self::$page  = '';
			self::$holds = ob_start( array( __CLASS__, 'collect' ) );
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
		if ( false === strpos( $page, 'data-wpog-own' ) ) {
			return $page;
		}
		return (string) preg_replace( array( '#<script\b[^>]*\sdata-wpog-own=[^>]*+>.*?</script\s*>#is', '#<(?:iframe|img|link|embed|object)\b[^>]*\sdata-wpog-own=[^>]*+>#i' ), '', $page );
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
		if ( 0 === preg_match( '/^\s*+(<!--.*?-->\s*+)*+<(!doctype html|html|[a-z])/is', substr( $page, 0, 4096 ) ) ) {
			return self::without_own( $page );
		}
		try {
			return self::rewrite( $page );
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions -- a broken page would be worse than a missing notice.
			error_log( '[OpenGDPR] ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine() );
			return self::without_own( $page );
		}
	}

	/* ───────── Rewriting ───────── */

	/**
	 * Rewrite a whole page. $end is for a page that stops inside an element: the closing
	 * tag to try, with null as the answer when it does not help, or '' to take the page as it is.
	 */
	public static function rewrite( $html, $end = null ) {
		$html .= (string) $end;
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
		$drawings      = false !== stripos( $html, '<svg' );
		if ( $drawings ) {
			self::$loads['SCRIPT'] = self::$loads['USE'];
		}

		$scan     = class_exists( 'WPOG_Scanner' ) && WPOG_Scanner::is_probe();
		$blocking = ! $scan && WPOG_Settings::get( 'general', 'blocking' );
		$marked   = false !== stripos( $html, 'data-wpog-' ) || false !== stripos( $html, 'wpog-embed' );
		$video    = false !== strpos( $html, 'elementor-widget-video' );
		$maps     = false !== stripos( $html, 'importmap' );
		$tags     = new WPOG_HTML( $html );
		$gate_at  = null;
		$in_head  = false;
		$noscript = false;
		$player   = null;
		$drawing  = 0;
		// Most drawings only point to parts of their own: fill="url(#a)".
		$painted  = $blocking && $drawings && 0 !== preg_match( '/\b(?:' . implode( '|', array_slice( self::PAINT, 1 ) ) . ')\s*+=\s*+(?:"[^"]*?|\'[^\']*?|[^\s"\'>=]*?)(?:\(\s*+[^#\s]|\\\\|&)/i', $html );

		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$name   = $tags->get_tag();
			$closer = $tags->is_tag_closer();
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
				self::$base = '' === self::$base && preg_match( '#^https?://#i', $base ) && ! in_array( strtolower( (string) wp_parse_url( $base, PHP_URL_HOST ) ), WPOG_Services::own_hosts(), true ) ? $base : self::$base;
				continue;
			}

			$own   = false;
			$raw   = null;
			$dirty = false;
			if ( $marked ) {
				$own   = WPOG_Scripts::owner( $tags->get_attribute( 'data-wpog-own' ) );
				$names = $tags->get_attribute_names_with_prefix( 'data-wpog-' );
				$dirty = $own || ( $names && array_intersect( $names, self::MARKS ) ) || $tags->has_class( 'wpog-embed' );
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
					$new .= WPOG_HTML::first_tag( $raw ) . $clean[0] . '</style>';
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

	/** Remove attributes that only this class may write, and the class of its wrappers. */
	private static function strip( $raw ) {
		$t = new WP_HTML_Tag_Processor( $raw );
		$t->next_tag();
		foreach ( (array) $t->get_attribute_names_with_prefix( 'data-wpog-' ) as $name ) {
			if ( in_array( $name, self::MARKS, true ) ) {
				$t->remove_attribute( $name );
			}
		}
		$t->remove_class( 'wpog-embed' );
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
		return WPOG_Services::needs_consent( $slug ) && ! WPOG_Signals::is_free( $slug );
	}

	/** Service to hold back for an address, or null. */
	private static function service_at( $url ) {
		$slug = is_string( $url ) ? WPOG_Services::match_url( $url, self::$base ) : null;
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
			if ( 0 === strpos( $id, 'wpog-' ) || ! self::is_code( $tags->get_attribute( 'type' ) ) ) {
				return null;
			}
			$src = self::script_address( $tags );
			if ( $src ) {
				$slug = self::service_at( $tags->get_attribute( $src ) );
			} elseif ( ! preg_match( '/-js-(extra|translations)$/', $id ) ) {
				$code = $tags->get_modifiable_text();
				$slug = WPOG_Services::match_inline( $code );
				$slug = $slug && self::blocks( $slug ) ? $slug : self::imported( $code );
			}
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
		return $found ? '<!--noptimize-->' . wp_get_inline_script_tag( 'WPOG_GATE.map(' . wp_json_encode( $map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ')', array( 'data-cfasync' => 'false', 'data-no-optimize' => '1', 'data-no-defer' => '1', 'nowprocket' => true ) ) . '<!--/noptimize-->' : null;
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
		$slug = is_string( $all[ $handle ]->src ) && $all[ $handle ]->src ? WPOG_Services::match_url( $all[ $handle ]->src ) : null;
		$slug = $slug && self::blocks( $slug ) ? $slug : null;
		foreach ( $slug ? array() : (array) $all[ $handle ]->deps as $dep ) {
			$slug = self::service_of_handle( $dep, $depth + 1 );
			if ( $slug ) {
				break;
			}
		}
		/** Return null to let a script run although a library it depends on is blocked. */
		self::$handles[ $handle ] = apply_filters( 'wpog_block_dependent', $slug, $handle );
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
			$name                       = '--wpog-' . substr( md5( $address ), 0, 8 );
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
		$tag->set_attribute( 'data-wpog-key', self::$key );
		$tag->set_attribute( 'data-wpog-service', $slug );
		$tag->set_attribute( 'data-wpog-category', self::category( $slug ) );
	}

	private static function category( $slug ) {
		$s = WPOG_Services::get( $slug );
		return $s ? $s['category'] : WPOG_Scripts::category( $slug );
	}

	/** The blocked version of one element. */
	private static function block( $name, $raw, $slug, $noscript, $in_head ) {
		self::$found[ $slug ] = true;
		$s = WPOG_Services::get( $slug );
		$t = new WP_HTML_Tag_Processor( $raw );
		$t->next_tag();

		self::mark( $t, $slug );

		if ( 'SCRIPT' === $name ) {
			$type = $t->get_attribute( 'type' );
			$from = self::script_address( $t );
			$src  = $from ? $t->get_attribute( $from ) : null;
			if ( is_string( $type ) && '' !== trim( $type ) && false === stripos( $type, 'text/javascript' ) ) {
				$t->set_attribute( 'data-wpog-type', $type );
			}
			$t->set_attribute( 'type', 'text/plain' );
			if ( is_string( $src ) ) {
				$t->set_attribute( 'data-wpog-url', $src );
				$t->remove_attribute( $from );
			}
			$out = $t->get_updated_html();
			if ( is_string( $src ) && ! $in_head && ! $t->get_attribute( 'id' ) && ! empty( $s['notice'] ) && WPOG_Settings::get( 'general', 'placeholders' ) ) {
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
			$t->set_attribute( 'data-wpog-url', $t->get_attribute( 'href' ) );
			$t->remove_attribute( 'href' );
		}

		$url = '';
		if ( 'IMG' === $name || 'IFRAME' === $name ) {
			// The address may sit in a lazy loading attribute.
			foreach ( self::LAZY as $attribute ) {
				$value = $t->get_attribute( $attribute );
				if ( is_string( $value ) && ( $s ? self::service_at( $value ) : WPOG_Services::match_url( $value ) || 'src' === $attribute ) ) {
					$url = $value;
					break;
				}
			}
			if ( '' !== $url ) {
				foreach ( self::LAZY as $attribute ) {
					$t->remove_attribute( $attribute );
				}
				$t->set_attribute( 'data-wpog-url', $url );
			}
		}

		if ( 'IMG' === $name ) {
			$set = array_diff_key( $rest, array( 'srcset' => 1 ) );
			if ( $rest ) {
				$t->set_attribute( 'data-wpog-set', isset( $rest['srcset'] ) ? $rest['srcset'] : reset( $set ) );
			}
			// The tag processor refuses data: addresses, so this one is added by hand.
			$html = $t->get_updated_html();
			return '' === $url ? $html : '<img src="' . self::BLANK . '"' . substr( $html, 4 );
		}
		if ( $rest ) {
			$t->set_attribute( 'data-wpog-rest', wp_json_encode( $rest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		}
		if ( 'IFRAME' !== $name ) {
			return $t->get_updated_html();
		}

		if ( '' !== $url ) {
			// The content of its own is a preview of the same service, often with an image from there.
			$t->remove_attribute( 'srcdoc' );
			$t->remove_attribute( 'data-wpog-rest' );
		}
		$hidden = preg_match( '/display\s*:\s*none|visibility\s*:\s*hidden/i', (string) $t->get_attribute( 'style' ) )
			|| in_array( trim( (string) $t->get_attribute( 'width' ) ), array( '0', '1' ), true )
			|| in_array( trim( (string) $t->get_attribute( 'height' ) ), array( '0', '1' ), true );
		$out    = $t->get_updated_html();
		return $noscript || $hidden || ! WPOG_Settings::get( 'general', 'placeholders' ) ? $out : self::wrap( $slug, $out );
	}

	/**
	 * The rules travel in an attribute: browsers look for @import inside style
	 * elements in advance, whatever their type says.
	 */
	private static function plain_style( $slug, $css, $media ) {
		// Tools that merge styles would drop this one, because it looks empty.
		$t = new WP_HTML_Tag_Processor( '<style type="text/plain" data-no-optimize="1"></style>' );
		$t->next_tag();
		self::mark( $t, $slug );
		$t->set_attribute( 'data-wpog-css', $css );
		if ( '' !== $media ) {
			$t->set_attribute( 'media', $media );
		}
		return $t->get_updated_html();
	}

	/** Box over which consent.js draws the notice for blocked content. */
	private static function wrap( $slug, $content ) {
		self::$found[ $slug ] = true;
		return '<div class="wpog-embed" data-wpog-key="' . esc_attr( self::$key ) . '" data-wpog-service="' . esc_attr( $slug ) . '" data-wpog-category="' . esc_attr( self::category( $slug ) ) . '">' . $content . '</div>';
	}

	/** Services seen on a page for the first time are added to the list of services in use. */
	private static function discover() {
		if ( self::$foreign && self::is_public_view() ) {
			/** Services that a public page loads by itself, not through a connection. List of slugs. */
			do_action( 'wpog_services_met', array_keys( self::$foreign ) );
		}
		if ( ! WPOG_Settings::get( 'general', 'detections' ) || ! self::is_public_view() ) {
			return;
		}
		foreach ( array_keys( self::$found ) as $slug ) {
			$s = WPOG_Services::get( $slug );
			if ( $s && ! $s['active'] && ! $s['decided'] ) {
				WPOG_Services::activate( $slug, 'page' );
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
		$blocking = WPOG_Settings::get( 'general', 'blocking' );
		foreach ( WPOG_Services::library() as $slug => $unused ) {
			$s = WPOG_Services::get( $slug );
			if ( ( $s['active'] || isset( self::$found[ $slug ] ) ) && ( $s['domains'] || isset( self::$found[ $slug ] ) ) ) {
				$row = array( 'slug' => $slug, 'category' => $s['category'], 'domains' => $blocking ? array_values( $s['domains'] ) : array() );
				if ( WPOG_Signals::is_free( $slug ) ) {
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
		foreach ( $blocking ? WPOG_Services::library() : array() as $slug => $unused ) {
			$s = WPOG_Services::get( $slug );
			if ( ! isset( $listed[ $slug ] ) && WPOG_Services::needs_consent( $slug ) && ! WPOG_Signals::is_free( $slug ) && $s['domains'] ) {
				$known[ $s['category'] ][] = implode( ' ', $s['domains'] );
			}
		}
		$general = WPOG_Settings::get( 'general' );
		return array(
			'key'          => self::$key,
			'cookie'       => WPOG_Consent::COOKIE_NAME,
			'version'      => (string) $general['policy_version'],
			'duration'     => WPOG_Consent::duration(),
			'gpc'          => (bool) $general['respect_gpc'],
			'placeholders' => (bool) $general['placeholders'],
			'open'         => (bool) $scan,
			'shadow'       => self::$shadow,
			'own'          => WPOG_Services::own_hosts(),
			'services'     => $services,
			'known'        => (object) array_map( function ( $list ) { return implode( ' ', $list ); }, $known ),
		);
	}

	/** Inline script and style for the top of the page. */
	private static function gate( $scan ) {
		// "/*" inside a pattern would look like a comment to simple HTML minifiers.
		$config = str_replace( '*', '\u002a', wp_json_encode( self::config( $scan ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$js     = 'window.WPOG_GATE={config:' . $config . "};\n" . self::file( 'gate.min.js' );
		/** Code that must run right after the gate and before any other script. */
		$js    .= apply_filters( 'wpog_gate_script', '' );
		if ( $scan ) {
			$js .= WPOG_Scanner::probe();
		}
		// Each attribute asks one family of optimisation tools not to move or delay the script.
		$attributes = array(
			'id'                       => 'wpog-gate',
			'data-cfasync'             => 'false',
			'data-no-optimize'         => '1',
			'data-no-defer'            => '1',
			'data-no-minify'           => '1',
			'data-noptimize'           => '1',
			'data-pagespeed-no-defer'  => true,
			'nowprocket'               => true,
		);
		// WordPress positions the frame of a responsive embed; the box takes that place.
		$css = '.wpog-embed{max-width:100%}.wp-embed-responsive .wp-has-aspect-ratio .wp-block-embed__wrapper{position:relative;display:grid;grid-template-columns:minmax(0,1fr)}.wp-has-aspect-ratio .wp-block-embed__wrapper::before,.wp-has-aspect-ratio .wpog-embed{grid-area:1/1}';
		// Sites with a Content-Security-Policy add their nonce to scripts through this filter of WordPress.
		$nonce = apply_filters( 'wp_inline_script_attributes', $attributes, $js ); // phpcs:ignore WordPress.NamingConventions -- WordPress.
		$nonce = is_array( $nonce ) && ! empty( $nonce['nonce'] ) ? ' nonce="' . esc_attr( $nonce['nonce'] ) . '"' : '';
		return wp_get_inline_script_tag( $js, $attributes ) . '<style id="wpog-gate-css"' . $nonce . '>' . $css . "</style>\n";
	}

	/** Script file for inline printing. */
	public static function file( $name ) {
		return (string) file_get_contents( WPOG_PLUGIN_DIR . 'assets/public/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
	}
}
