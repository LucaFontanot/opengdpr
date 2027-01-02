<?php
/**
 * Languages of the site, whichever plugin manages them. The rest of the code
 * asks only here: current() is the visitor's language, owner() the one of who
 * runs the site. On translated sites get_locale() can be either.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Languages {

	/** With two active, the first one counts. */
	const ORDER = array( 'liberonda-translate', 'polylang', 'wpml', 'translatepress', 'weglot', 'qtranslate', 'gtranslate' );

	/** Last list of the languages, for the moments when the plugin cannot give it yet. */
	const OPTION = 'liberonda_privacy_languages';

	const LOCALE = '/^[a-z]{2,3}(_[A-Za-z0-9]{1,8}){0,2}$/';

	private static $adapter = array();

	private static $all = array();

	/** @var string[] Locales asked for with in(), the innermost last. */
	private static $stack = array();

	public static function init() {
		add_action( 'init', function () {
			self::flush();
			self::adapter()->register();
		}, 5 );
	}

	public static function flush() {
		self::$adapter = array();
		self::$all     = array();
	}

	/** @return Liberonda_Privacy_Multilingual */
	public static function adapter() {
		$blog = get_current_blog_id();
		if ( ! isset( self::$adapter[ $blog ] ) ) {
			$found = current( self::active() );
			/** Lets another plugin describe its languages: an object that extends Liberonda_Privacy_Multilingual. */
			$found = apply_filters( 'liberonda_privacy_multilingual_adapter', $found ? $found : new Liberonda_Privacy_Multilingual() );
			if ( ! did_action( 'init' ) && ! doing_action( 'init' ) ) {
				return $found;
			}
			self::$adapter[ $blog ] = $found;
		}
		return self::$adapter[ $blog ];
	}

	/** Every supported multilingual plugin that is active. */
	public static function active() {
		$out = array();
		foreach ( self::ORDER as $key ) {
			$class   = 'Liberonda_Privacy_Multilingual_' . str_replace( '-', '_', ucfirst( $key ) );
			$adapter = new $class();
			if ( $adapter->available() ) {
				$out[] = $adapter;
			}
		}
		return $out;
	}

	/** Languages, the default one first: { code: { locale, name, public } }. */
	public static function all() {
		$blog = get_current_blog_id();
		if ( isset( self::$all[ $blog ] ) ) {
			return self::$all[ $blog ];
		}
		$adapter = self::adapter();
		$list    = array();
		foreach ( (array) $adapter->languages() as $code => $l ) {
			if ( ! empty( $l['locale'] ) && preg_match( self::LOCALE, $l['locale'] ) ) {
				$list[ $code ] = $l + array( 'name' => '', 'public' => true );
			}
		}
		if ( '' === $adapter->key() ) {
			return $list;
		}
		$known = get_option( self::OPTION, array() );
		if ( ! $list ) {
			$list = ! empty( $known[ $adapter->key() ] ) ? $known[ $adapter->key() ] : ( new Liberonda_Privacy_Multilingual() )->languages();
			return $list;
		}
		self::$all[ $blog ] = $list;
		if ( is_admin() && ( ! isset( $known[ $adapter->key() ] ) || $known[ $adapter->key() ] !== $list ) ) {
			update_option( self::OPTION, array( $adapter->key() => $list ), true );
		}
		return $list;
	}

	/** @param bool $public Leave out the languages visitors do not see yet. */
	public static function locales( $public = false ) {
		$list = $public ? array_filter( self::all(), function ( $l ) {
			return $l['public'];
		} ) : self::all();
		return array_values( array_unique( array_column( $list, 'locale' ) ) );
	}

	/** Name to show for a locale. */
	public static function name( $locale ) {
		foreach ( self::all() as $l ) {
			if ( $l['locale'] === $locale && '' !== $l['name'] ) {
				return $l['name'];
			}
		}
		if ( class_exists( 'Locale' ) ) {
			$name = Locale::getDisplayName( $locale, determine_locale() );
			if ( $name && $name !== $locale ) {
				return mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 );
			}
		}
		return $locale;
	}

	/** Locale of the default language of the site. */
	public static function owner() {
		$list  = self::all();
		$first = reset( $list );
		return $first ? $first['locale'] : 'en_US';
	}

	/** Locale in which to write for whoever is looking. */
	public static function current() {
		if ( self::$stack ) {
			return end( self::$stack );
		}
		if ( ( is_admin() && ! wp_doing_ajax() ) || is_locale_switched() ) {
			return determine_locale();
		}
		$code = self::adapter()->current();
		$list = '' !== $code ? self::all() : array();
		return isset( $list[ $code ] ) ? $list[ $code ]['locale'] : determine_locale();
	}

	/** Code of a locale for the multilingual plugin: exact, then the same language, then ''. */
	public static function code( $locale ) {
		$list = self::all();
		foreach ( $list as $code => $l ) {
			if ( $l['locale'] === $locale ) {
				return (string) $code;
			}
		}
		foreach ( $list as $code => $l ) {
			if ( Liberonda_Privacy_Language::code( $l['locale'] ) === Liberonda_Privacy_Language::code( $locale ) ) {
				return (string) $code;
			}
		}
		return '';
	}

	/** What a page says about its language, or null. It can be one that no supported plugin lists. */
	public static function valid( $locale ) {
		return is_string( $locale ) && preg_match( self::LOCALE, $locale ) ? $locale : null;
	}

	/** One of the languages of the site, or null: for locales that arrive from outside. */
	public static function known( $locale ) {
		return is_string( $locale ) && in_array( $locale, self::locales(), true ) ? $locale : null;
	}

	/**
	 * Write in a language, links included, whatever the language of the request.
	 * Works also without the language pack of WordPress, which switch_to_locale() needs.
	 */
	public static function in( $locale, $callback ) {
		if ( ! $locale || ( self::$stack && end( self::$stack ) === $locale ) ) {
			return $callback();
		}
		self::$stack[] = $locale;
		$code          = self::code( $locale );
		try {
			return '' === $code ? $callback() : self::adapter()->in( $code, $callback );
		} finally {
			array_pop( self::$stack );
		}
	}

	/** Address of a page in a language, or of the page itself where it is not translated. */
	public static function page_url( $page_id, $locale = null ) {
		$code = self::code( $locale ? $locale : self::current() );
		$url  = '' === $code ? '' : self::adapter()->url( (int) $page_id, $code );
		return '' !== $url ? $url : ( 'publish' === get_post_status( $page_id ) ? (string) get_permalink( $page_id ) : '' );
	}

	public static function home( $locale = null ) {
		$code = self::code( $locale ? $locale : self::current() );
		return '' === $code ? home_url( '/' ) : self::adapter()->home( $code );
	}

	/** Locale of the customer who placed an order. */
	public static function order_locale( WC_Order $order ) {
		$code = self::adapter()->order( $order );
		$list = self::all();
		return isset( $list[ $code ] ) ? $list[ $code ]['locale'] : self::current();
	}

	/** Is there something that translates our finished texts once more? */
	public static function rewrites() {
		foreach ( self::active() as $adapter ) {
			if ( $adapter->rewrites() ) {
				return true;
			}
		}
		return self::adapter()->rewrites();
	}

	/**
	 * Attributes that keep a text as we wrote it. A text in another language than the page's
	 * is left to the translator, so that people can at least understand it.
	 */
	public static function mark( $locale = null ) {
		if ( ! self::rewrites() || ( $locale && Liberonda_Privacy_Language::used( $locale ) !== Liberonda_Privacy_Language::code( self::current() ) ) ) {
			return '';
		}
		return ' translate="no" data-no-translation data-no-dynamic-translation data-wg-notranslate="true"';
	}

	/** Class that goes with mark(). */
	public static function mark_class( $locale = null ) {
		return self::mark( $locale ) ? ' notranslate' : '';
	}
}
