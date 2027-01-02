<?php
/**
 * Services in use on the site: the built-in library, the administrator's own
 * services and their choices (active, category, note), merged in one place.
 *
 * liberonda_privacy_services holds only the choices: { slug: { active, category, source, note,
 * domains, cookies } }, where domains and cookies are additions found by a scan.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Services {

	const OPTION        = 'liberonda_privacy_services';
	const CUSTOM_OPTION = 'liberonda_privacy_custom_services';

	/** @var array Per-request caches, emptied whenever something is saved. */
	private static $cache = array();

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'liberonda_privacy_import', array( __CLASS__, 'import' ) );
		add_action( 'switch_blog', array( __CLASS__, 'flush' ) );
		add_action( 'change_locale', array( __CLASS__, 'flush' ) );
	}

	public static function flush() {
		self::$cache = array();
	}

	/* ───────── Reading ───────── */

	/** Built-in and custom definitions, without the administrator's choices. */
	public static function library() {
		if ( isset( self::$cache['library'] ) ) {
			return self::$cache['library'];
		}
		$all  = require LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/services/library.php';
		$site = Liberonda_Privacy_Settings::site_name();
		foreach ( $all as $slug => $s ) {
			$s['names'] = array( 'it' => $s['name'], 'en' => isset( $s['name_en'] ) ? $s['name_en'] : $s['name'] );
			$s['name']  = self::translate( $s['names'], null );
			if ( '' === $s['provider'] ) {
				$s['provider'] = $site;
			}
			$all[ $slug ] = $s;
		}
		foreach ( self::option( self::CUSTOM_OPTION ) as $slug => $s ) {
			$all[ $slug ] = array_merge( self::blank(), $s, array( 'custom' => true ) );
		}
		/** Lets extensions describe their own services. */
		self::$cache['library'] = apply_filters( 'liberonda_privacy_services_library', $all );
		return self::$cache['library'];
	}

	private static function blank() {
		return array(
			'name' => '', 'provider' => '', 'country' => '', 'transfer' => '', 'dpf' => null, 'category' => 'marketing',
			'purpose' => '', 'privacy_url' => '', 'domains' => array(), 'inline' => array(), 'plugins' => array(),
			'cookies' => array(), 'embed' => false, 'verified' => true,
		);
	}

	/** Every known service with the administrator's choices applied. */
	private static function merged() {
		if ( isset( self::$cache['merged'] ) ) {
			return self::$cache['merged'];
		}
		$choices = self::option( self::OPTION );
		$plugins = self::active_plugins();
		$all     = self::library();
		$folders = self::folders();
		foreach ( $all as $slug => $s ) {
			$c               = isset( $choices[ $slug ] ) ? $choices[ $slug ] : array();
			$auto            = ! empty( $s['auto'] ) && ( ! $s['plugins'] || array_intersect( $s['plugins'], $plugins ) );
			$s['slug']       = $slug;
			if ( $folders ) {
				$s['domains'] = array_map( function ( $rule ) use ( $folders ) {
					return strtr( $rule, $folders );
				}, $s['domains'] );
			}
			$s['decided']    = isset( $c['active'] );
			$s['active']     = isset( $c['active'] ) ? (bool) $c['active'] : $auto;
			$s['source']     = isset( $c['source'] ) ? $c['source'] : ( $auto ? 'auto' : '' );
			$s['note']       = isset( $c['note'] ) ? $c['note'] : '';
			$s['default_category'] = $s['category'];
			if ( ! empty( $c['category'] ) ) {
				$s['category'] = $c['category'];
			}
			foreach ( array( 'domains', 'cookies' ) as $key ) {
				if ( ! empty( $c[ $key ] ) ) {
					$s[ $key ] = array_merge( $s[ $key ], self::unlisted( $key, $c[ $key ], $s[ $key ] ) );
				}
			}
			$all[ $slug ] = $s;
		}
		foreach ( $all as $slug => $s ) {
			foreach ( $s['active'] && ! empty( $s['shares'] ) ? $s['shares'] : array() as $other => $rules ) {
				if ( isset( $all[ $other ] ) && ! $all[ $other ]['active'] ) {
					$taken                    = array_intersect( $all[ $other ]['domains'], $rules );
					$all[ $other ]['domains'] = array_values( array_diff( $all[ $other ]['domains'], $taken ) );
					$all[ $slug ]['domains']  = array_values( array_merge( $all[ $slug ]['domains'], $taken ) );
				}
			}
		}
		self::$cache['merged'] = $all;
		return $all;
	}

	/** The library writes paths of the default folders: where this site has them, if elsewhere. */
	private static function folders() {
		$uploads = wp_get_upload_dir();
		$out     = array();
		foreach ( array( 'plugins' => plugins_url(), 'uploads' => $uploads['baseurl'] ) as $name => $url ) {
			$path = '/' . trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) . '/';
			if ( false === strpos( $path, "/wp-content/$name/" ) ) {
				$out[ "/wp-content/$name/" ] = $path;
			}
		}
		return $out;
	}

	/** Which of the plugin files of a service are active. */
	public static function running_plugins( $files ) {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_values( array_intersect( (array) $files, $active ) );
	}

	/** Their names, for the screens of administrators: it reads the header of every plugin. */
	public static function plugin_names( $files ) {
		if ( ! $files ) {
			return array();
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$all = get_plugins();
		return array_map( function ( $file ) use ( $all ) {
			return empty( $all[ $file ]['Name'] ) ? dirname( $file ) : $all[ $file ]['Name'];
		}, $files );
	}

	/** Items that the list lacks; cookies are the same when name and type are. */
	private static function unlisted( $key, $items, $list ) {
		$id = function ( $i ) use ( $key ) {
			return 'cookies' === $key ? $i['type'] . ':' . $i['name'] : $i;
		};
		$known = array_map( $id, $list );
		return array_filter( $items, function ( $i ) use ( $id, $known ) {
			return ! in_array( $id( $i ), $known, true );
		} );
	}

	/** Services in use, as { slug: service }. */
	public static function active() {
		if ( ! isset( self::$cache['active'] ) ) {
			self::$cache['active'] = array_filter( self::merged(), function ( $s ) {
				return $s['active'];
			} );
		}
		return self::$cache['active'];
	}

	/** One service, active or not; null when unknown. */
	public static function get( $slug ) {
		$all = self::merged();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/** Must this service wait for consent? A service the administrator switched off is ignored. */
	public static function needs_consent( $slug ) {
		$s = self::get( $slug );
		return $s && 'necessary' !== $s['category'] && ( $s['active'] || ! $s['decided'] );
	}

	/** Services implied by the plugins active on the site. */
	public static function for_plugins() {
		$plugins = self::active_plugins();
		$out     = array();
		foreach ( self::library() as $slug => $s ) {
			if ( array_intersect( $s['plugins'], $plugins ) ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	private static function active_plugins() {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return $plugins;
	}

	/** Cookies of the active services, optionally of one category. */
	public static function cookies( $category = null, $locale = null ) {
		$out = array();
		foreach ( self::active() as $slug => $s ) {
			if ( $category && $s['category'] !== $category ) {
				continue;
			}
			foreach ( $s['cookies'] as $c ) {
				$out[] = array(
					'name'     => $c['name'],
					'type'     => isset( $c['type'] ) ? $c['type'] : 'http',
					'duration' => self::duration( isset( $c['duration'] ) ? $c['duration'] : '', $locale ),
					'purpose'  => empty( $c['purpose'] ) ? self::purpose( $s, $locale ) : self::translate( $c['purpose'], $locale ),
					'service'  => $slug,
					'provider' => $s['provider'],
					'category' => $s['category'],
				);
			}
		}
		return $out;
	}

	/** Purpose of a service (slug or array) in a language. */
	public static function purpose( $service, $locale = null ) {
		$s = is_array( $service ) ? $service : self::get( $service );
		return $s ? self::translate( $s['purpose'], $locale ) : '';
	}

	/** Name of a service (slug or array) in a language. */
	public static function name( $service, $locale = null ) {
		$s = is_array( $service ) ? $service : self::get( $service );
		return $s ? self::translate( isset( $s['names'] ) ? $s['names'] : $s['name'], $locale ) : '';
	}

	private static function translate( $text, $locale ) {
		if ( ! is_array( $text ) ) {
			return (string) $text;
		}
		$text   = array_filter( $text, 'strlen' );
		$locale = $locale ? $locale : Liberonda_Privacy_Languages::current();
		if ( isset( $text[ $locale ] ) ) {
			return $text[ $locale ];
		}
		// Keys may be a language or a language with its country.
		foreach ( array( Liberonda_Privacy_Language::code( $locale ), 'en' ) as $lang ) {
			foreach ( $text as $key => $value ) {
				if ( Liberonda_Privacy_Language::code( $key ) === $lang ) {
					return 'en' === $lang ? Liberonda_Privacy_Language::translate( $value, $locale ) : $value;
				}
			}
		}
		return (string) reset( $text );
	}

	/** A text in every language of the site, for editing. Empty where it is not translated. */
	private static function per_locale( $text ) {
		$locales = Liberonda_Privacy_Texts::locales();
		if ( ! is_array( $text ) ) {
			$text = array( Liberonda_Privacy_Languages::owner() => (string) $text );
		}
		$out = array();
		foreach ( $locales as $locale ) {
			$lang  = Liberonda_Privacy_Language::code( $locale );
			$value = isset( $text[ $locale ] ) ? $text[ $locale ] : ( isset( $text[ $lang ] ) ? $text[ $lang ] : '' );
			if ( '' === $value && isset( $text['en'] ) ) {
				$known = Liberonda_Privacy_Language::translate( $text['en'], $locale );
				$value = $known === $text['en'] ? '' : $known;
			}
			$out[ $locale ] = $value;
		}
		foreach ( $locales as $locale ) {
			unset( $text[ $locale ] );
		}
		// Languages the site no longer uses are kept, unless one above replaces them.
		foreach ( $text as $key => $value ) {
			if ( ! array_filter( $locales, function ( $l ) use ( $key ) { return Liberonda_Privacy_Language::code( $l ) === (string) $key; } ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/** A text or a map of texts by language, from a form or an import. */
	private static function clean_purpose( $d ) {
		$text = isset( $d['purposes'] ) && is_array( $d['purposes'] ) ? $d['purposes'] : ( isset( $d['purpose'] ) ? $d['purpose'] : '' );
		if ( ! is_array( $text ) ) {
			return is_scalar( $text ) ? sanitize_text_field( $text ) : '';
		}
		$out = array();
		foreach ( $text as $locale => $value ) {
			if ( is_string( $value ) && preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9_]+)?$/', (string) $locale ) ) {
				$out[ $locale ] = sanitize_text_field( $value );
			}
		}
		return array_filter( $out, 'strlen' );
	}

	/** Durations are stored in English ("2 years"); free text passes through. */
	public static function duration( $text, $locale = null ) {
		$locale = $locale ? $locale : Liberonda_Privacy_Languages::current();
		if ( 'session' === $text ) {
			return Liberonda_Privacy_Language::pick( 'sessione', 'session', $locale );
		}
		if ( 'persistent' === $text ) {
			return Liberonda_Privacy_Language::pick( 'fino alla cancellazione', 'until deleted', $locale );
		}
		if ( 'en' === Liberonda_Privacy_Language::used( $locale ) || ! preg_match( '/^(\d+) (minute|hour|day|week|month|year)s?$/', $text, $m ) ) {
			return $text;
		}
		switch ( $m[2] ) {
			case 'minute':
				return Liberonda_Privacy_Language::plural( $m[1], array( '{n} minuto', '{n} minuti' ), array( '{n} minute', '{n} minutes' ), $locale );
			case 'hour':
				return Liberonda_Privacy_Language::plural( $m[1], array( '{n} ora', '{n} ore' ), array( '{n} hour', '{n} hours' ), $locale );
			case 'day':
				return Liberonda_Privacy_Language::plural( $m[1], array( '{n} giorno', '{n} giorni' ), array( '{n} day', '{n} days' ), $locale );
			case 'week':
				return Liberonda_Privacy_Language::plural( $m[1], array( '{n} settimana', '{n} settimane' ), array( '{n} week', '{n} weeks' ), $locale );
			case 'month':
				return Liberonda_Privacy_Language::plural( $m[1], array( '{n} mese', '{n} mesi' ), array( '{n} month', '{n} months' ), $locale );
		}
		return Liberonda_Privacy_Language::plural( $m[1], array( '{n} anno', '{n} anni' ), array( '{n} year', '{n} years' ), $locale );
	}

	/* ───────── Matching ───────── */

	/**
	 * Service that owns an address, or null. Addresses of this site match only
	 * '/path' rules. The address is read as browsers do. $base is the address in
	 * <base href>, when it leads to another site.
	 */
	public static function match_url( $url, $base = '' ) {
		$url = trim( (string) $url, "\x00..\x20" );
		if ( strpbrk( $url, "\t\r\n\\" ) ) {
			$cut = strcspn( $url, '?#' );
			$url = str_replace( array( "\t", "\r", "\n" ), '', strtr( substr( $url, 0, $cut ), '\\', '/' ) . substr( $url, $cut ) );
		}
		if ( ! preg_match( '#^(?:(?:https?|wss?):/*|//+)#i', $url, $m ) ) {
			if ( '' !== $base && ! preg_match( '/^[a-z][a-z0-9+.\-]*:/i', $url ) ) {
				preg_match( '#^(https?://[^/?\#]*)([^?\#]*/)?#i', $base, $b );
				$url = $b[1] . ( '/' === substr( $url, 0, 1 ) ? '' : ( isset( $b[2] ) ? $b[2] : '/' ) ) . $url;
				return self::match_url( $url );
			}
			$m = array( '' );
		}
		$own = '' === $m[0];
		if ( $own && '/' !== substr( $url, 0, 1 ) ) {
			return null;
		}
		$rules = self::rules();
		$rest  = substr( $url, strlen( $m[0] ) );
		$cut   = strcspn( $rest, '/?#' );
		$host  = $own ? '' : self::host( substr( $rest, 0, $cut ) );
		$path  = $own ? $url : (string) substr( $rest, $cut );
		$path  = '/' === substr( $path, 0, 1 ) ? $path : '/' . $path;

		if ( $own || in_array( $host, self::own_hosts(), true ) ) {
			foreach ( '' !== $rules['any'] && preg_match( $rules['any'], $path ) ? $rules['local'] : array() as $r ) {
				if ( false !== strpos( $path, $r[0] ) ) {
					return $r[1];
				}
			}
			return null;
		}
		$labels = explode( '.', $host );
		$count  = count( $labels );
		for ( $i = 0; $i < $count; $i++ ) {
			$keys = array( implode( '.', array_slice( $labels, $i ) ) );
			$left = $count - $i - 1;
			if ( 1 === $left || ( 2 === $left && strlen( $labels[ $i + 1 ] ) <= 3 ) ) {
				// Country domains: google.it, google.co.uk.
				$keys[] = $labels[ $i ] . '.*';
				if ( $i > 0 ) {
					array_unshift( $keys, $labels[ $i - 1 ] . '.' . $labels[ $i ] . '.*' );
				}
			}
			foreach ( $keys as $key ) {
				foreach ( isset( $rules['hosts'][ $key ] ) ? $rules['hosts'][ $key ] : array() as $r ) {
					if ( '' === $r[0] || self::path_matches( $path, $r[0] ) ) {
						return $r[1];
					}
				}
			}
		}
		return null;
	}

	/** Host name of "user@host:port", as a browser would contact it. */
	private static function host( $text ) {
		$host = strtolower( preg_replace( '/^.*@|:\d*$/', '', $text ) );
		if ( preg_match( '/%|[^\x00-\x7f]/', $host ) ) {
			$host = rawurldecode( $host );
			$idn  = function_exists( 'idn_to_ascii' ) ? idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 ) : false;
			$host = strtolower( $idn ? $idn : $host );
		}
		return '.' === substr( $host, -1 ) ? substr( $host, 0, -1 ) : $host;
	}

	private static function path_matches( $path, $rule ) {
		if ( false === strpos( $rule, '*' ) ) {
			return 0 === strpos( $path, $rule );
		}
		return (bool) preg_match( '#^' . str_replace( '\*', '[^/?]*', preg_quote( $rule, '#' ) ) . '#', $path );
	}

	/** Service recognised in an inline script, or null. The most specific fragment wins. */
	public static function match_inline( $code ) {
		$rules = self::rules();
		if ( '' === trim( (string) $code ) || ! $rules['inline'] ) {
			return null;
		}
		foreach ( $rules['inline'] as $needle => $slug ) {
			if ( false !== strpos( $code, (string) $needle ) ) {
				return $slug;
			}
		}
		return null;
	}

	/** Host names that belong to this site. */
	public static function own_hosts() {
		if ( ! isset( self::$cache['own'] ) ) {
			$hosts = array();
			foreach ( array( home_url(), site_url(), content_url(), includes_url() ) as $url ) {
				$hosts[] = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			}
			/** Lets a site declare its own media or CDN hosts. */
			self::$cache['own'] = array_values( array_unique( array_filter( apply_filters( 'liberonda_privacy_own_hosts', $hosts ) ) ) );
		}
		return self::$cache['own'];
	}

	/**
	 * Lookup tables built once per request:
	 * hosts  { host: [ [ path, slug ], … ] } with the longest path first
	 * local  [ [ path, slug ], … ]
	 * any    pattern that matches when one of the local paths does
	 * inline { fragment: slug } with the longest fragment first
	 */
	private static function rules() {
		if ( isset( self::$cache['rules'] ) ) {
			return self::$cache['rules'];
		}
		$hosts  = array();
		$local  = array();
		$inline = array();
		// Custom services go first, so that they win over a built-in rule of the same length.
		$all = self::merged();
		$all = array_filter( $all, function ( $s ) { return ! empty( $s['custom'] ); } ) + $all;
		foreach ( $all as $slug => $s ) {
			if ( ! empty( $s['custom'] ) && ! $s['active'] ) {
				continue;
			}
			foreach ( $s['domains'] as $rule ) {
				if ( '/' === substr( $rule, 0, 1 ) ) {
					$local[] = array( $rule, $slug );
					continue;
				}
				$cut                      = strcspn( $rule, '/' );
				$hosts[ substr( $rule, 0, $cut ) ][] = array( (string) substr( $rule, $cut ), $slug );
			}
			foreach ( $s['inline'] as $needle ) {
				if ( ! isset( $inline[ $needle ] ) ) {
					$inline[ $needle ] = $slug;
				}
			}
		}
		$longest = function ( $a, $b ) {
			return strlen( $b[0] ) - strlen( $a[0] );
		};
		foreach ( $hosts as $host => $list ) {
			usort( $list, $longest );
			$hosts[ $host ] = $list;
		}
		uksort( $inline, function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		} );
		// One pattern answers for all the paths at once: most addresses of a page match none.
		$any = $local ? '#' . implode( '|', array_map( function ( $r ) { return preg_quote( $r[0], '#' ); }, $local ) ) . '#' : '';
		self::$cache['rules'] = compact( 'hosts', 'local', 'any', 'inline' );
		return self::$cache['rules'];
	}

	/* ───────── Writing ───────── */

	private static function option( $name ) {
		$v = get_option( $name, array() );
		return is_array( $v ) ? $v : array();
	}

	private static function save( $name, $value ) {
		update_option( $name, $value );
		self::flush();
		/** Fires after the services in use, or their definitions, changed. */
		do_action( 'liberonda_privacy_services_updated' );
	}

	/** Merge a change into the stored choice of one service. */
	private static function choose( $slug, $change ) {
		if ( ! isset( self::library()[ $slug ] ) ) {
			return false;
		}
		$all  = self::option( self::OPTION );
		$old  = isset( $all[ $slug ] ) ? $all[ $slug ] : array();
		$next = array_merge( $old, $change );
		if ( $next !== $old ) {
			$all[ $slug ] = $next;
			self::save( self::OPTION, $all );
		}
		return true;
	}

	/**
	 * Mark a service as in use. Automatic sources never override an
	 * administrator who switched the service off. A connection does, because the
	 * administrator has just made it, but a service already in use keeps its source.
	 */
	public static function activate( $slug, $source = 'manual' ) {
		$s = self::get( $slug );
		if ( ! $s || ( 'manual' !== $source && $s['decided'] && ( 'connection' !== $source || $s['active'] ) ) ) {
			return (bool) $s && $s['active'];
		}
		return self::choose( $slug, array( 'active' => 1, 'source' => sanitize_key( $source ) ) );
	}

	public static function deactivate( $slug ) {
		return self::choose( $slug, array( 'active' => 0, 'source' => 'manual' ) );
	}

	/**
	 * Take back the decision that a service is in use, keeping category and note.
	 * Unlike a service switched off, it is still held back if a page loads it.
	 */
	public static function forget( $slug ) {
		$all = self::option( self::OPTION );
		if ( isset( $all[ $slug ] ) ) {
			unset( $all[ $slug ]['active'], $all[ $slug ]['source'] );
			self::save( self::OPTION, array_filter( $all ) );
		}
	}

	/** Attach a domain or cookie found on the site to a service. */
	public static function extend( $slug, $key, $value ) {
		$s = self::get( $slug );
		if ( ! $s || ! in_array( $key, array( 'domains', 'cookies' ), true ) ) {
			return false;
		}
		$value = 'domains' === $key ? self::clean_domains( array( $value ) ) : self::clean_cookies( array( $value ) );
		if ( ! $value || ! self::unlisted( $key, $value, $s[ $key ] ) ) {
			return (bool) $value;
		}
		$saved = self::option( self::OPTION );
		$extra = isset( $saved[ $slug ][ $key ] ) ? $saved[ $slug ][ $key ] : array();
		return self::choose( $slug, array( $key => array_merge( $extra, $value ) ) );
	}

	/** Create or replace a custom service. Returns its slug, or false. */
	public static function save_custom( $slug, $data ) {
		$slug    = sanitize_key( $slug );
		$builtin = self::library();
		if ( '' === $slug || ! is_array( $data ) || ( isset( $builtin[ $slug ] ) && empty( $builtin[ $slug ]['custom'] ) ) ) {
			return false;
		}
		$clean = self::clean_custom( $data );
		if ( '' === $clean['name'] ) {
			return false;
		}
		$all          = self::option( self::CUSTOM_OPTION );
		$all[ $slug ] = $clean;
		self::save( self::CUSTOM_OPTION, $all );
		if ( ! isset( $data['active'] ) || $data['active'] ) {
			self::activate( $slug );
		} else {
			self::deactivate( $slug );
		}
		return $slug;
	}

	public static function delete_custom( $slug ) {
		$all = self::option( self::CUSTOM_OPTION );
		if ( ! isset( $all[ $slug ] ) ) {
			return false;
		}
		unset( $all[ $slug ] );
		self::save( self::CUSTOM_OPTION, $all );
		$choices = self::option( self::OPTION );
		unset( $choices[ $slug ] );
		self::save( self::OPTION, $choices );
		return true;
	}

	private static function clean_custom( $d ) {
		$text = function ( $key ) use ( $d ) {
			return isset( $d[ $key ] ) && is_scalar( $d[ $key ] ) ? sanitize_text_field( $d[ $key ] ) : '';
		};
		return array(
			'name'        => $text( 'name' ),
			'provider'    => $text( 'provider' ),
			'country'     => strtoupper( substr( $text( 'country' ), 0, 2 ) ),
			'transfer'    => strtoupper( substr( $text( 'transfer' ), 0, 2 ) ),
			'dpf'         => isset( $d['dpf'] ) ? (bool) $d['dpf'] : null,
			'category'    => self::category( $text( 'category' ), 'marketing' ),
			'purpose'     => self::clean_purpose( $d ),
			'privacy_url' => esc_url_raw( $text( 'privacy_url' ), array( 'http', 'https' ) ),
			'domains'     => self::clean_domains( isset( $d['domains'] ) ? (array) $d['domains'] : array() ),
			'inline'      => array_values( array_filter( array_map( 'trim', array_filter( isset( $d['inline'] ) ? (array) $d['inline'] : array(), 'is_string' ) ), function ( $v ) {
				// A very short fragment would match unrelated scripts.
				return strlen( $v ) >= 4;
			} ) ),
			'cookies'     => self::clean_cookies( isset( $d['cookies'] ) ? (array) $d['cookies'] : array() ),
			'embed'       => ! empty( $d['embed'] ),
		);
	}

	public static function category( $value, $fallback ) {
		return in_array( $value, Liberonda_Privacy_Schema::CATEGORIES, true ) ? $value : $fallback;
	}

	private static function clean_domains( $domains ) {
		$out = array();
		foreach ( $domains as $d ) {
			$d = is_string( $d ) ? trim( $d ) : '';
			$d = preg_replace( '#^(https?:)?//(www\.)?#i', '', $d );
			if ( preg_match( '#^/[^\s"\'<>]{3,}$#', $d ) ) {
				$out[] = $d;
			} elseif ( preg_match( '#^([a-z0-9-]+\.)+([a-z0-9-]+|\*)(/[^\s"\'<>]*)?$#i', $d ) ) {
				$cut   = strcspn( $d, '/' );
				$path  = substr( $d, $cut );
				$out[] = strtolower( substr( $d, 0, $cut ) ) . ( '/' === $path ? '' : $path );
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function clean_cookies( $cookies ) {
		$out = array();
		foreach ( $cookies as $c ) {
			if ( is_array( $c ) && ! empty( $c['name'] ) && is_string( $c['name'] ) ) {
				$out[] = array(
					'name'     => sanitize_text_field( $c['name'] ),
					'duration' => isset( $c['duration'] ) ? sanitize_text_field( $c['duration'] ) : '',
					'type'     => isset( $c['type'] ) && in_array( $c['type'], array( 'local', 'session' ), true ) ? $c['type'] : 'http',
					'purpose'  => self::clean_purpose( $c ),
				);
			}
		}
		return $out;
	}

	public static function import( $options ) {
		foreach ( isset( $options[ self::CUSTOM_OPTION ] ) ? (array) $options[ self::CUSTOM_OPTION ] : array() as $slug => $data ) {
			self::save_custom( $slug, $data );
		}
		foreach ( isset( $options[ self::OPTION ] ) ? (array) $options[ self::OPTION ] : array() as $slug => $c ) {
			if ( ! is_array( $c ) || ! self::get( $slug ) ) {
				continue;
			}
			$clean = array( 'source' => isset( $c['source'] ) ? sanitize_key( $c['source'] ) : 'manual' );
			if ( isset( $c['active'] ) ) {
				$clean['active'] = empty( $c['active'] ) ? 0 : 1;
			}
			$clean['category'] = self::category( isset( $c['category'] ) ? $c['category'] : '', '' );
			$clean['note']     = isset( $c['note'] ) ? sanitize_text_field( $c['note'] ) : '';
			$clean['domains']  = self::clean_domains( isset( $c['domains'] ) ? (array) $c['domains'] : array() );
			$clean['cookies']  = self::clean_cookies( isset( $c['cookies'] ) ? (array) $c['cookies'] : array() );
			self::choose( $slug, array_filter( $clean, function ( $v ) { return '' !== $v && array() !== $v; } ) );
		}
	}

	/* ───────── REST ───────── */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/services', array( __CLASS__, 'payload' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/services/(?P<slug>[a-z0-9_-]+)', array( __CLASS__, 'rest_update' ) );
		Liberonda_Privacy_REST::admin( 'PUT', '/custom-services/(?P<slug>[a-z0-9_-]+)', array( __CLASS__, 'rest_save_custom' ) );
		Liberonda_Privacy_REST::admin( 'DELETE', '/custom-services/(?P<slug>[a-z0-9_-]+)', array( __CLASS__, 'rest_delete_custom' ) );
	}

	public static function payload() {
		$implied = self::for_plugins();
		$active  = array();
		$library = array();
		foreach ( self::merged() as $slug => $s ) {
			$summary = array(
				'slug'      => $slug,
				'name'      => $s['name'],
				'provider'  => $s['provider'],
				'category'  => $s['category'],
				'purpose'   => self::purpose( $s ),
				'embed'     => (bool) $s['embed'],
				'custom'    => ! empty( $s['custom'] ),
				'active'    => $s['active'],
				'suggested' => ! $s['active'] && in_array( $slug, $implied, true ),
			);
			$library[] = $summary;
			if ( $s['active'] ) {
				$cookies = array();
				foreach ( $s['cookies'] as $c ) {
					$c['purposes']       = self::per_locale( isset( $c['purpose'] ) ? $c['purpose'] : '' );
					$c['purpose']        = empty( $c['purpose'] ) ? '' : self::translate( $c['purpose'], null );
					$c['duration_label'] = self::duration( isset( $c['duration'] ) ? $c['duration'] : '' );
					$cookies[]           = $c;
				}
				$active[] = array_merge( $summary, array(
					'purposes'         => self::per_locale( $s['purpose'] ),
					'default_category' => $s['default_category'],
					'country'          => $s['country'],
					'transfer'         => $s['transfer'],
					'dpf'              => $s['dpf'],
					'dpf_checked'      => isset( $s['dpf_checked'] ) ? $s['dpf_checked'] : '',
					'privacy_url'      => $s['privacy_url'],
					'domains'          => $s['domains'],
					'inline'           => $s['inline'],
					'cookies'          => $cookies,
					'verified'         => (bool) $s['verified'],
					'source'           => $s['source'],
					'note'             => $s['note'],
				) );
			}
		}
		$categories = array();
		foreach ( Liberonda_Privacy_Schema::CATEGORIES as $id ) {
			$categories[] = array( 'id' => $id, 'label' => Liberonda_Privacy_Texts::get( 'cat_' . $id ), 'description' => Liberonda_Privacy_Texts::get( 'cat_' . $id . '_desc' ) );
		}
		return compact( 'active', 'library', 'categories' );
	}

	private static function missing() {
		return new WP_Error( 'liberonda_privacy_unknown_service', __( 'This service does not exist.', 'liberonda-privacy' ), array( 'status' => 404 ) );
	}

	public static function rest_update( WP_REST_Request $r ) {
		if ( ! self::get( $r['slug'] ) ) {
			return self::missing();
		}
		$change = array( 'source' => 'manual' );
		if ( null !== $r->get_param( 'active' ) ) {
			$change['active'] = rest_sanitize_boolean( $r['active'] ) ? 1 : 0;
		}
		if ( null !== $r->get_param( 'category' ) ) {
			$change['category'] = self::category( $r['category'], '' );
		}
		if ( null !== $r->get_param( 'note' ) ) {
			$change['note'] = sanitize_text_field( $r['note'] );
		}
		self::choose( $r['slug'], $change );
		return self::payload();
	}

	public static function rest_save_custom( WP_REST_Request $r ) {
		if ( ! self::save_custom( $r['slug'], (array) $r->get_json_params() ) ) {
			return new WP_Error( 'liberonda_privacy_bad_service', __( 'Give the service a name. The address of a built-in service cannot be reused.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		return self::payload();
	}

	public static function rest_delete_custom( WP_REST_Request $r ) {
		return self::delete_custom( $r['slug'] ) ? self::payload() : self::missing();
	}
}
