<?php
/**
 * Versions of the documents for single countries.
 *
 * The general document is written for the law of the owner and is valid for
 * everybody. An edition adds what the law of the reader's country asks for, and
 * the owner can change its words without touching the others. Each edition has an
 * address of its own, so every page stays the same for all who open it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Editions {

	const OPTION = 'liberonda_privacy_editions';

	/** A country, or a state or province with laws of its own. */
	const CODE = '/^[A-Z]{2}(?:-[A-Z]{2})?$/';

	/** In the address of a page: the general document, asked for on purpose. */
	const GENERAL = 'any';

	const REGIONS = array(
		'US' => 'AL Alabama|AK Alaska|AZ Arizona|AR Arkansas|CA California|CO Colorado|CT Connecticut|DE Delaware|DC District of Columbia|FL Florida|GA Georgia|HI Hawaii|ID Idaho|IL Illinois|IN Indiana|IA Iowa|KS Kansas|KY Kentucky|LA Louisiana|ME Maine|MD Maryland|MA Massachusetts|MI Michigan|MN Minnesota|MS Mississippi|MO Missouri|MT Montana|NE Nebraska|NV Nevada|NH New Hampshire|NJ New Jersey|NM New Mexico|NY New York|NC North Carolina|ND North Dakota|OH Ohio|OK Oklahoma|OR Oregon|PA Pennsylvania|RI Rhode Island|SC South Carolina|SD South Dakota|TN Tennessee|TX Texas|UT Utah|VT Vermont|VA Virginia|WA Washington|WV West Virginia|WI Wisconsin|WY Wyoming',
		'CA' => 'AB Alberta|BC British Columbia|MB Manitoba|NB New Brunswick|NL Newfoundland and Labrador|NS Nova Scotia|NT Northwest Territories|NU Nunavut|ON Ontario|PE Prince Edward Island|QC Québec|SK Saskatchewan|YT Yukon',
	);

	/** Countries whose law asks for the terms in their own language. */
	const LANGUAGE = array( 'ES' => 'es', 'PL' => 'pl', 'PT' => 'pt', 'SK' => 'sk' );

	/** @var array Editions that visitors can read, per type. */
	private static $public = array();

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'liberonda_privacy_import', array( __CLASS__, 'import' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'liberonda_privacy_checks', array( __CLASS__, 'checks' ) );
	}

	public static function flush() {
		self::$public = array();
	}

	/* -------------------------------------------------------------- State */

	/** { code: { types, languages } }, in the order in which they were added. */
	public static function all() {
		$out = array();
		foreach ( (array) get_option( self::OPTION, array() ) as $code => $e ) {
			if ( self::is_code( $code ) && is_array( $e ) ) {
				$out[ $code ] = array(
					'types'     => array_values( array_intersect( Liberonda_Privacy_Documents::TYPES, isset( $e['types'] ) ? (array) $e['types'] : array() ) ),
					'languages' => array_values( array_filter( isset( $e['languages'] ) ? (array) $e['languages'] : array(), array( 'Liberonda_Privacy_Languages', 'valid' ) ) ),
				);
			}
		}
		return $out;
	}

	public static function is_code( $code ) {
		return is_string( $code ) && preg_match( self::CODE, $code );
	}

	/** Has the owner asked for this edition of a document? '' is the general one. */
	public static function has( $code, $type ) {
		$all = self::all();
		return '' === $code || ( isset( $all[ $code ] ) && in_array( $type, $all[ $code ]['types'], true ) );
	}

	/** Editions of a document, '' first. */
	public static function codes( $type ) {
		return array_merge( array( '' ), array_keys( array_filter( self::all(), function ( $e ) use ( $type ) {
			return in_array( $type, $e['types'], true );
		} ) ) );
	}

	/** Languages in which an edition is written: those of the site, then the ones added for it. */
	public static function locales( $code ) {
		$all = self::all();
		return array_values( array_unique( array_merge( Liberonda_Privacy_Texts::locales(), isset( $all[ $code ] ) ? $all[ $code ]['languages'] : array() ) ) );
	}

	/** Editions of a document that have been published. */
	public static function published( $type ) {
		if ( ! isset( self::$public[ $type ] ) ) {
			$asked                 = array_filter( self::codes( $type ) );
			self::$public[ $type ] = $asked ? array_values( array_intersect( $asked, Liberonda_Privacy_Documents::published_countries( $type ) ) ) : array();
		}
		return self::$public[ $type ];
	}

	/** Edition of a document for somebody in a place: that of the state, of the country, or the general one. */
	public static function nearest( $type, $country, $region = '' ) {
		foreach ( array_filter( array( $region, $country ) ) as $code ) {
			if ( in_array( $code, self::published( $type ), true ) ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * Edition to write in a proof made now. The country of an order counts more than the
	 * address of the connection, which counts only if the site shows editions by itself.
	 *
	 * @param array $place { country, region } of the order, or empty.
	 */
	public static function for_proof( $type, $place = array() ) {
		if ( ! self::published( $type ) ) {
			return '';
		}
		if ( empty( $place['country'] ) ) {
			$place = 'show' === Liberonda_Privacy_Settings::get( 'geo', 'suggest' ) ? Liberonda_Privacy_Geo::here() : array( 'country' => '' );
		}
		return self::nearest( $type, $place['country'], isset( $place['region'] ) ? $place['region'] : '' );
	}

	/** { country, region } of the address on an order. */
	public static function place_of( $order ) {
		$country = (string) $order->get_billing_country();
		$state   = (string) $order->get_billing_state();
		return array( 'country' => $country, 'region' => Liberonda_Privacy_Geo::has_regions( $country ) && $state ? $country . '-' . $state : '' );
	}

	/** Name of a country, or of a state with its country. */
	public static function name( $code, $locale = null ) {
		$f       = new Liberonda_Privacy_Facts( $locale ? $locale : Liberonda_Privacy_Languages::current() );
		$country = $f->country_name( substr( $code, 0, 2 ) );
		$region  = self::region_name( $code );
		return $region ? $region . ' (' . $country . ')' : $country;
	}

	private static function region_name( $code ) {
		$list = isset( self::REGIONS[ substr( $code, 0, 2 ) ] ) ? self::REGIONS[ substr( $code, 0, 2 ) ] : '';
		return preg_match( '/(?:^|\|)' . preg_quote( substr( $code, 3 ), '/' ) . ' ([^|]+)/', 5 === strlen( $code ) ? $list : '', $m ) ? $m[1] : '';
	}

	/** Terms for a country that wants them in its own language. */
	public static function checks( $items ) {
		$without = array();
		foreach ( array_keys( self::all() ) as $code ) {
			if ( isset( self::LANGUAGE[ $code ] ) && self::has( $code, 'terms' ) && ! in_array( self::LANGUAGE[ $code ], array_map( array( 'Liberonda_Privacy_Language', 'code' ), self::locales( $code ) ), true ) ) {
				$without[] = self::name( $code, get_user_locale() );
			}
		}
		if ( $without ) {
			$items[] = array(
				'id'     => 'edition_language',
				'area'   => 'documents',
				'status' => 'warn',
				'title'  => __( 'Some terms are not in the language of their country', 'liberonda-privacy' ),
				/* translators: %s: list of countries */
				'why'    => sprintf( __( 'The law of these countries asks for the terms in the national language when the customer lives there: %s. Add the language to the version for the country, or a page of your own.', 'liberonda-privacy' ), implode( ', ', $without ) ),
				'law'    => '',
				'fix'    => null,
			);
		}
		$old = array();
		foreach ( self::published( 'privacy' ) as $code ) {
			$last = Liberonda_Privacy_World::is_us( $code ) ? Liberonda_Privacy_Documents::latest( 'privacy', Liberonda_Privacy_Languages::owner(), true, $code ) : null;
			if ( $last && strtotime( $last['created_at'] . ' UTC' ) < time() - YEAR_IN_SECONDS ) {
				$old[] = self::name( $code, get_user_locale() );
			}
		}
		if ( $old ) {
			$items[] = array(
				'id'     => 'edition_review',
				'area'   => 'documents',
				'status' => 'warn',
				'title'  => __( 'A privacy policy for the United States is more than a year old', 'liberonda-privacy' ),
				/* translators: %s: list of countries or states */
				'why'    => sprintf( __( 'California asks for a review at least every twelve months. Read the version again, correct it if needed and publish it: %s.', 'liberonda-privacy' ), implode( ', ', $old ) ),
				'law'    => 'Cal. Civ. Code § 1798.130(a)(5)',
				'fix'    => null,
			);
		}
		return $items;
	}

	/* ------------------------------------------------------------- Public */

	/** { country, locale } asked for in the address of the page; null when it does not say. */
	public static function requested( $type ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- chooses which public text is shown.
		$code = isset( $_GET['liberonda_privacy_country'] ) ? sanitize_text_field( wp_unslash( $_GET['liberonda_privacy_country'] ) ) : '';
		$lang = isset( $_GET['liberonda_privacy_lang'] ) ? sanitize_text_field( wp_unslash( $_GET['liberonda_privacy_lang'] ) ) : '';
		// phpcs:enable
		if ( '' === $code ) {
			return null;
		}
		$code = strtoupper( $code );
		$code = in_array( $code, self::published( $type ), true ) ? $code : '';
		return array( 'country' => $code, 'locale' => in_array( $lang, self::locales( $code ), true ) ? $lang : Liberonda_Privacy_Documents::locale() );
	}

	/** Address of an edition. Languages of the site have pages of their own, the added ones do not. */
	public static function url( $type, $code, $locale ) {
		$own = in_array( $locale, Liberonda_Privacy_Texts::locales(), true );
		$url = Liberonda_Privacy_Settings::page_url( $type, $own ? $locale : null );
		if ( '' === $url ) {
			return '';
		}
		return add_query_arg( array( 'liberonda_privacy_country' => '' === $code ? self::GENERAL : strtolower( $code ) ) + ( $own ? array() : array( 'liberonda_privacy_lang' => $locale ) ), $url );
	}

	/** The line above a document that says for which country it is and leads to the others. */
	public static function chooser( $type, $now, $locale ) {
		$codes = self::published( $type );
		if ( ! $codes ) {
			return '';
		}
		$t     = function ( $key, $vars = array() ) use ( $locale ) {
			return strtr( Liberonda_Privacy_Texts::get( $key, $locale ), $vars );
		};
		$items = array();
		$data  = array();
		foreach ( array_merge( array( '' ), $codes ) as $code ) {
			$name = '' === $code ? $t( 'edition_general' ) : self::name( $code, $locale );
			$urls = array();
			foreach ( '' === $code ? array( $locale ) : self::locales( $code ) as $l ) {
				$urls[ $l ] = self::url( $type, $code, $l );
				if ( $code === $now && $l === $locale ) {
					$items[] = '<li><strong aria-current="true">' . esc_html( $name ) . '</strong></li>';
				} elseif ( $l === $locale ) {
					$items[] = '<li><a href="' . esc_url( $urls[ $l ] ) . '">' . esc_html( $name ) . '</a></li>';
				} elseif ( ! in_array( $l, Liberonda_Privacy_Texts::locales(), true ) ) {
					$items[] = '<li><a href="' . esc_url( $urls[ $l ] ) . '" hreflang="' . esc_attr( str_replace( '_', '-', $l ) ) . '" lang="' . esc_attr( Liberonda_Privacy_Language::code( $l ) ) . '">' . esc_html( self::name( $code, $l ) ) . '</a></li>';
				}
			}
			if ( '' !== $code ) {
				$data[ $code ] = array( 'urls' => $urls, 'offer' => $t( 'edition_offer', array( '{country}' => $name ) ) );
			}
		}
		$what = array(
			'mode'  => Liberonda_Privacy_Settings::get( 'geo', 'suggest' ),
			'where' => rest_url( Liberonda_Privacy_REST::NS . '/where' ),
			'now'   => $now,
			'lang'  => $locale,
			'own'   => Liberonda_Privacy_Texts::locales(),
			'found' => $t( 'edition_found' ),
			'read'  => $t( 'edition_read' ),
			'list'  => $data,
		);
		$name = '' === $now ? $t( 'edition_general' ) : $t( 'edition_for', array( '{country}' => self::name( $now, $locale ) ) );
		$json = Liberonda_Privacy_Public::json( $what );
		$key  = 'e' . substr( md5( $json ), 0, 12 );
		self::register();
		wp_enqueue_script( 'liberonda_privacy_editions' );
		wp_add_inline_script( 'liberonda_privacy_editions', '(window.liberondaPrivacyEditions=window.liberondaPrivacyEditions||{}).' . $key . '=' . $json . ';', 'before' );
		return '<div class="lbp-doc__edition' . Liberonda_Privacy_Languages::mark_class( $locale ) . '" lang="' . esc_attr( Liberonda_Privacy_Language::used( $locale ) ) . '" data-lbp-editions="' . esc_attr( $key ) . '"' . Liberonda_Privacy_Languages::mark( $locale ) . '>'
			. '<p role="status">' . esc_html( $name ) . '</p><details><summary>' . esc_html( $t( 'edition_choose' ) ) . '</summary><ul>' . implode( '', $items ) . '</ul></details></div>';
	}

	/** Not in a hook: block themes build the page before the scripts are registered, and data for an unknown script are lost. */
	private static function register() {
		wp_register_script( 'liberonda_privacy_editions', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/editions.js', array(), LIBERONDA_PRIVACY_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}

	/** In the checkout the links to the documents follow the country of the order. */
	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! self::all() ) {
			return;
		}
		$links = array();
		foreach ( Liberonda_Privacy_Documents::TYPES as $type ) {
			$url = self::published( $type ) ? Liberonda_Privacy_Settings::page_url( $type ) : '';
			if ( $url ) {
				$links[ $url ] = self::published( $type );
			}
		}
		if ( $links ) {
			self::register();
			wp_enqueue_script( 'liberonda_privacy_editions' );
			wp_add_inline_script( 'liberonda_privacy_editions', 'window.liberondaPrivacyEditionLinks=' . Liberonda_Privacy_Public::json( $links ) . ';', 'before' );
		}
	}

	/* --------------------------------------------------------------- REST */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/editions', array( __CLASS__, 'rest_list' ) );
		Liberonda_Privacy_REST::admin( 'PUT', '/editions/(?P<code>[A-Z]{2}(?:-[A-Z]{2})?)', array( __CLASS__, 'rest_save' ) );
		Liberonda_Privacy_REST::admin( 'DELETE', '/editions/(?P<code>[A-Z]{2}(?:-[A-Z]{2})?)', array( __CLASS__, 'rest_delete' ) );
	}

	public static function rest_list() {
		$items = array();
		foreach ( self::all() as $code => $e ) {
			$items[] = array( 'code' => $code, 'name' => self::name( $code, get_user_locale() ), 'locales' => self::locales( $code ) ) + $e;
		}
		$regions = array();
		foreach ( self::REGIONS as $country => $list ) {
			foreach ( explode( '|', $list ) as $row ) {
				$regions[ $country . '-' . substr( $row, 0, 2 ) ] = substr( $row, 3 );
			}
		}
		return array(
			'items'     => $items,
			'home'      => strtoupper( Liberonda_Privacy_Settings::get( 'profile', 'country' ) ),
			'regions'   => $regions,
			'languages' => self::writable(),
			'site'      => Liberonda_Privacy_Texts::locales(),
			'types'     => array_values( array_filter( Liberonda_Privacy_Documents::TYPES, array( 'Liberonda_Privacy_Documents', 'applies' ) ) ),
			'suggested' => self::suggested(),
			'geo'       => Liberonda_Privacy_Geo::rest_state() + array( 'settings' => Liberonda_Privacy_Settings::get( 'geo' ), 'sources' => array_merge( array( 'database' ), array_keys( Liberonda_Privacy_Geo::HEADERS ) ) ),
		);
	}

	/** Languages in which the documents can be written: { locale: name }. */
	private static function writable() {
		$out = array();
		foreach ( array( 'it_IT', 'en_US', 'en_GB', 'de_DE', 'fr_FR', 'es_ES', 'nl_NL', 'pl_PL', 'pt_PT' ) as $locale ) {
			if ( Liberonda_Privacy_Language::used( $locale ) === Liberonda_Privacy_Language::code( $locale ) ) {
				$out[ $locale ] = Liberonda_Privacy_Languages::name( $locale );
			}
		}
		return $out;
	}

	/** Countries where the shop delivers, when they are few enough to mean something. */
	private static function suggested() {
		$f    = new Liberonda_Privacy_Facts( Liberonda_Privacy_Languages::owner() );
		$list = array_diff( (array) $f->ships_to(), array( $f->country() ), array_keys( self::all() ) );
		return count( $list ) <= 12 ? array_values( $list ) : array();
	}

	public static function rest_save( WP_REST_Request $r ) {
		self::save( $r['code'], (array) $r->get_json_params() );
		return self::rest_list();
	}

	/** The versions already stored stay: they may be in a proof. */
	public static function rest_delete( WP_REST_Request $r ) {
		$all = self::all();
		unset( $all[ $r['code'] ] );
		self::store( $all );
		return self::rest_list();
	}

	private static function save( $code, $in ) {
		$all  = self::all();
		$old  = isset( $all[ $code ] ) ? $all[ $code ] : array( 'types' => Liberonda_Privacy_Documents::TYPES, 'languages' => array() );
		$list = function ( $key ) use ( $in, $old ) {
			return isset( $in[ $key ] ) ? array_values( array_unique( array_filter( (array) $in[ $key ], 'is_string' ) ) ) : $old[ $key ];
		};
		$all[ $code ] = array(
			'types'     => array_values( array_intersect( Liberonda_Privacy_Documents::TYPES, $list( 'types' ) ) ),
			'languages' => array_values( array_intersect( array_keys( self::writable() ), array_diff( $list( 'languages' ), Liberonda_Privacy_Texts::locales() ) ) ),
		);
		self::store( $all );
	}

	private static function store( $all ) {
		update_option( self::OPTION, $all );
		Liberonda_Privacy_Documents::flush();
		Liberonda_Privacy_Blocker::schedule_purge();
	}

	public static function import( $options ) {
		foreach ( isset( $options[ self::OPTION ] ) ? (array) $options[ self::OPTION ] : array() as $code => $e ) {
			if ( self::is_code( $code ) && is_array( $e ) ) {
				self::save( $code, $e );
			}
		}
	}
}
