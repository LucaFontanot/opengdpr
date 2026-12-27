<?php
/**
 * Settings of the page "Advertising" and what the parts of this area share.
 *
 * Every part is off until the owner switches it on, and then adds nothing to a
 * page that does not need it. The exception are the signals to the providers of
 * services in use, which only repeat the choice of the visitor to them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Advertising {

	/** Where the law asks for consent before advertising cookies: EEA with its outermost regions, United Kingdom, Switzerland. */
	const EUROPE = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'IS', 'LI', 'NO', 'AX', 'GF', 'GP', 'MF', 'MQ', 'RE', 'YT', 'GB', 'GG', 'GI', 'IM', 'JE', 'CH' );

	const SHOWN = array( 'google-adsense', 'google-ad-manager' );

	public static function init() {
		add_filter( 'wpog_connections_catalogue', array( __CLASS__, 'adverts' ) );
		add_filter( 'wpog_services_library', array( __CLASS__, 'own_storage' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 6 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'wpog_checks', array( __CLASS__, 'checks' ) );
	}

	public static function schema( $groups ) {
		$groups['advertising'] = array(
			// Google signals: denied before the choice everywhere, or only where the law asks for consent.
			'consent_regions'     => array( 'enum', 'everywhere', array( 'everywhere', 'europe' ) ),
			'url_passthrough'     => array( 'bool', 0 ),
			'ads_mode'            => array( 'enum', 'normal', array( 'normal', 'plain', 'limited' ) ),
			'conversions'         => array( 'order', array(), array_keys( WPOG_Conversions::SERVICES ) ),
			'conversions_when'    => array( 'enum', 'placed', array( 'placed', 'paid' ) ),
			'conversions_names'   => array( 'bool', 0 ),
			// What a service calls the purchase in the account of the owner.
			'google_ads_label'    => array( 'text', '' ),
			'linkedin_conversion' => array( 'text', '' ),
			'x_event'             => array( 'text', '' ),
			'taboola_event'       => array( 'text', '' ),
			'outbrain_event'      => array( 'text', '' ),
			'us_optout'           => array( 'bool', 0 ),
			'us_mode'             => array( 'enum', 'block', array( 'block', 'limit' ) ),
			'us_label'            => array( 'enum', 'sell', array( 'sell', 'choices' ) ),
			'us_footer'           => array( 'bool', 1 ),
			'gpp'                 => array( 'bool', 0 ),
			'tcf'                 => array( 'bool', 0 ),
			'tcf_cmp_id'          => array( 'int', 0, array( 'min' => 0, 'max' => 4095 ) ),
			'tcf_cmp_version'     => array( 'int', 1, array( 'min' => 1, 'max' => 4095 ) ),
			'tcf_confirmed'       => array( 'bool', 0 ),
			'tcf_vendors'         => array( 'list', array() ),
		);
		return $groups;
	}

	public static function get( $key ) {
		return WPOG_Settings::get( 'advertising', $key );
	}

	/** Is this service part of the site now? */
	public static function in_use( $slugs ) {
		return array_intersect_key( WPOG_Services::active(), array_flip( $slugs ) );
	}

	/* ------------------------------------------------ Adverts of Google */

	/**
	 * How AdSense and Ad Manager choose adverts, with the calls Google documents.
	 * Also adverts without personalisation use cookies, so they still wait for consent.
	 */
	public static function adverts( $catalogue ) {
		$mode = self::get( 'ads_mode' );
		if ( 'normal' === $mode ) {
			return $catalogue;
		}
		if ( isset( $catalogue['google-adsense'] ) && is_string( $catalogue['google-adsense']['code'] ) ) {
			$catalogue['google-adsense']['code'] = '<script>(window.adsbygoogle=window.adsbygoogle||[]).requestNonPersonalizedAds=1;</script>' . $catalogue['google-adsense']['code'];
		}
		if ( isset( $catalogue['google-ad-manager'] ) && is_string( $catalogue['google-ad-manager']['code'] ) ) {
			$code = $catalogue['google-ad-manager']['code'];
			if ( 'limited' === $mode ) {
				// From the usual address Google ignores the setting.
				$code = str_replace( 'https://securepubads.g.doubleclick.net/tag/js/gpt.js', 'https://pagead2.googlesyndication.com/tag/js/gpt.js', $code );
			}
			$catalogue['google-ad-manager']['code'] = self::before( $code, 'googletag.enableServices()', 'googletag.pubads().setPrivacySettings(' . ( 'limited' === $mode ? '{limitedAds:true}' : '{nonPersonalizedAds:true}' ) . ');' );
		}
		return $catalogue;
	}

	/** Put a call in front of another one in the code of a provider. */
	public static function before( $code, $call, $new ) {
		$at = strpos( $code, $call );
		return false === $at ? $code : substr_replace( $code, $new, $at, 0 );
	}

	/* ------------------------------------------------------- In the page */

	/** The page says which parts it needs; each class adds its own when it runs. */
	public static function enqueue() {
		if ( ! WPOG_Blocker::runs() || WPOG_Public::is_preview() || WPOG_Scanner::is_probe() ) {
			return;
		}
		$config = array_filter( array(
			'optout'   => WPOG_Opt_Out::on() ? WPOG_Opt_Out::config() : null,
			'purchase' => WPOG_Conversions::on_this_page(),
		) );
		if ( $config ) {
			wp_enqueue_script( 'wpog-advertising', self::asset( 'advertising.js' ), array( 'wpog-consent' ), WPOG_VERSION, array( 'strategy' => 'defer', 'in_footer' => false ) );
			wp_add_inline_script( 'wpog-advertising', 'window.WPOG_ADVERTISING=' . WPOG_Public::json( $config ) . ';', 'before' );
		}
	}

	/** Address of a public file, minified when the build produced it. */
	public static function asset( $file ) {
		$min = preg_replace( '/\.(js|css)$/', '.min.$1', $file );
		$use = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && is_readable( WPOG_PLUGIN_DIR . 'assets/public/' . $min );
		return WPOG_PLUGIN_URL . 'assets/public/' . ( $use ? $min : $file );
	}

	/** Script for printing inside the page. */
	public static function inline( $file ) {
		$min = preg_replace( '/\.js$/', '.min.js', $file );
		return "\n" . WPOG_Blocker::file( is_readable( WPOG_PLUGIN_DIR . 'assets/public/' . $min ) ? $min : $file );
	}

	/** What these parts keep in the browser, for the cookie policy. Only the parts that are on. */
	public static function own_storage( $library ) {
		if ( ! isset( $library['opengdpr'] ) ) {
			return $library;
		}
		$add = function ( $name, $type, $duration, $it, $en ) use ( &$library ) {
			$library['opengdpr']['cookies'][] = array( 'name' => $name, 'type' => $type, 'duration' => $duration, 'purpose' => array( 'it' => $it, 'en' => $en ) );
		};
		if ( WPOG_Opt_Out::on() ) {
			$add( WPOG_Opt_Out::COOKIE, 'http', '13 months', 'Ricorda che hai chiesto di non vendere e non condividere i tuoi dati.', 'Remembers that you asked us not to sell or share your data.' );
		}
		if ( WPOG_GPP::on() ) {
			$add( 'wpog_region', 'session', 'session', 'Ricorda in quale Stato degli USA si trova chi visita il sito, per applicare la legge giusta.', 'Remembers the US state of the visitor, to apply the right law.' );
		}
		if ( self::get( 'conversions' ) ) {
			$add( 'wpog_sent', 'local', 'persistent', 'Evita di contare due volte lo stesso acquisto.', 'Stops the same purchase from being counted twice.' );
		}
		if ( WPOG_TCF::on() ) {
			$add( 'wpog_tcf', 'local', '6 months', 'Ricorda le scelte sui fornitori di pubblicità.', 'Remembers the choices about advertising vendors.' );
		}
		return $library;
	}

	/* -------------------------------------------------------------- REST */

	public static function routes() {
		WPOG_REST::admin( 'GET', '/advertising', array( __CLASS__, 'payload' ) );
		WPOG_REST::admin( 'POST', '/advertising', array( __CLASS__, 'rest_save' ) );
	}

	public static function payload() {
		$general = WPOG_Settings::get( 'general' );
		return array(
			'settings'    => (object) array_diff_key( WPOG_Settings::get( 'advertising' ), array_flip( WPOG_TCF::FIELDS ) ),
			'consent'     => array( 'on' => (bool) $general['consent_mode'], 'advanced' => (bool) $general['consent_mode_advanced'] ),
			'signals'     => WPOG_Vendor_Signals::payload(),
			'adverts'     => (bool) array_filter( WPOG_Ads::ready() ),
			'conversions' => WPOG_Conversions::payload(),
			'optout'      => WPOG_Opt_Out::payload(),
			'tcf'         => WPOG_TCF::payload(),
		);
	}

	/** The part of IAB Europe has a route of its own, because its number is verified first. */
	public static function rest_save( WP_REST_Request $r ) {
		$in     = array_diff_key( (array) $r->get_json_params(), array_flip( WPOG_TCF::FIELDS ) );
		$errors = array();
		foreach ( WPOG_Conversions::NAMES as $slug => $n ) {
			if ( isset( $in[ $n['field'] ] ) ) {
				$in[ $n['field'] ] = is_scalar( $in[ $n['field'] ] ) ? WPOG_Conversions::clean_name( $slug, (string) $in[ $n['field'] ] ) : '';
				if ( null === $in[ $n['field'] ] ) {
					/* translators: %s: example of an identifier */
					$errors[ $n['field'] ] = sprintf( __( 'This does not look right. It should look like %s.', 'opengdpr' ), $n['example'] );
				}
			}
		}
		if ( $errors ) {
			return new WP_Error( 'wpog_bad_values', __( 'Check the highlighted fields.', 'opengdpr' ), array( 'status' => 400, 'fields' => $errors ) );
		}
		WPOG_Settings::update( 'advertising', $in );
		WPOG_Services::flush();
		WPOG_Connections::flush();
		return self::payload();
	}

	/* ------------------------------------------------------------ Checks */

	public static function checks( $items ) {
		$add = function ( $id, $status, $title, $why ) use ( &$items ) {
			$items[] = array( 'id' => $id, 'area' => 'services', 'status' => $status, 'title' => $title, 'why' => $why, 'law' => '', 'fix' => null );
		};
		if ( self::get( 'conversions' ) ) {
			$twice = array();
			foreach ( WPOG_Conversions::payload()['services'] as $s ) {
				if ( $s['on'] && $s['other'] ) {
					$twice[] = $s['name'] . ' (' . implode( ', ', $s['other'] ) . ')';
				}
			}
			if ( $twice ) {
				/* translators: %s: names of services, each with the plugin that also sends purchases */
				$add( 'conversions_twice', 'warn', __( 'Another plugin already sends some purchases', 'opengdpr' ), sprintf( __( 'To avoid counting them twice we do not send them to: %s. Choose which plugin does it in Advertising.', 'opengdpr' ), implode( '; ', $twice ) ) );
			}
		}
		if ( self::get( 'tcf' ) && ! WPOG_TCF::on() ) {
			$add( 'tcf_stopped', 'warn', __( 'The IAB Europe signal is not running', 'opengdpr' ), WPOG_TCF::payload()['problem'] );
		} elseif ( ! self::get( 'tcf' ) && self::in_use( self::SHOWN ) ) {
			$add( 'ads_without_tcf', 'info', __( 'In Europe Google shows fewer adverts on your site', 'opengdpr' ), __( 'In the European Economic Area, the United Kingdom and Switzerland, Google shows personalised adverts only on sites with a consent tool certified by Google. This plugin is not. Google may show non-personalised or limited adverts instead, and you can earn less.', 'opengdpr' ) );
		}
		return $items;
	}
}

add_filter( 'wpog_schema', array( 'WPOG_Advertising', 'schema' ) );
