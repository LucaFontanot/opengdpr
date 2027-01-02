<?php
/**
 * Services the site loads through this plugin: the owner types an identifier,
 * the plugin prints the provider's code and Liberonda_Privacy_Blocker holds it back until
 * the visitor allows that service.
 *
 * What each service asks for and the code it gets are in connections/*.php:
 * { slug: { group, fields, code, place, link, note } }. A slug is always one of
 * the library, which knows category, cookies and company.
 *
 * liberonda_privacy_connections: { slug: { active, values: { field: value } } }
 *
 * Values end up inside scripts. Each one must match the pattern of its field,
 * and no pattern accepts quotes, brackets, backslashes or spaces.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Connections {

	const OPTION = 'liberonda_privacy_connections';

	/** { slug: address } of pages that load a connected service a second time. */
	const TWICE  = 'liberonda_privacy_connections_twice';

	const GROUPS = array( 'analytics', 'ads', 'chat', 'newsletter', 'tools' );

	/** Characters that could end the string or the attribute a value is printed in. */
	const UNSAFE = '/[\s"\'`<>&\\\\\x00-\x1f\x7f]/';

	/** @var array|null */
	private static $catalogue = null;

	public static function init() {
		add_action( 'wp_head', function () { self::output( 'head' ); }, 98 );
		add_action( 'wp_footer', function () { self::output( 'footer' ); }, 98 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'liberonda_privacy_import', array( __CLASS__, 'import' ) );
		add_action( 'liberonda_privacy_services_met', array( __CLASS__, 'met' ) );
		add_action( 'change_locale', array( __CLASS__, 'flush' ) );
	}

	public static function flush() {
		self::$catalogue = null;
	}

	/** Every service that can be connected. */
	public static function catalogue() {
		if ( null === self::$catalogue ) {
			$all = array();
			foreach ( (array) glob( LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/services/connections/*.php' ) as $file ) {
				$all += require $file;
			}
			/** Lets extensions add services that need only an identifier. */
			self::$catalogue = array_filter( (array) apply_filters( 'liberonda_privacy_connections_catalogue', $all ), function ( $slug ) {
				return null !== Liberonda_Privacy_Services::get( $slug );
			}, ARRAY_FILTER_USE_KEY );
		}
		return self::$catalogue;
	}

	/** Saved connections: { slug: { active, values } }. */
	public static function saved() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/** Values of a connection that runs now, or null. A service taken off the list does not run. */
	public static function running( $slug ) {
		$all = self::saved();
		$s   = Liberonda_Privacy_Services::get( $slug );
		return $s && $s['active'] && ! empty( $all[ $slug ]['active'] ) ? $all[ $slug ]['values'] : null;
	}

	/* ───────── In the page ───────── */

	private static function output( $place ) {
		$saved = self::saved();
		if ( ! $saved || ! Liberonda_Privacy_Blocker::holds() ) {
			return;
		}
		foreach ( self::catalogue() as $slug => $c ) {
			if ( isset( $saved[ $slug ] ) && $place === $c['place'] ) {
				$values = self::running( $slug );
				if ( null !== $values ) {
					echo self::held( self::code( $slug, $values ), $slug ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed code; the values were checked by code().
				}
			}
		}
	}

	/** The provider's code with the values in place, or nothing when a value is not what it should be. */
	public static function code( $slug, $values ) {
		$catalogue = self::catalogue();
		if ( ! isset( $catalogue[ $slug ] ) ) {
			return '';
		}
		// Also what comes from the database is checked: the patterns may have changed since.
		$checked = self::check( $slug, $values );
		if ( $checked['errors'] ) {
			return '';
		}
		$code  = $catalogue[ $slug ]['code'];
		$code  = is_string( $code ) ? $code : call_user_func( $code, $checked['values'] );
		$marks = array();
		foreach ( $checked['values'] as $key => $value ) {
			$marks[ '{' . $key . '}' ] = $value;
		}
		return strtr( $code, $marks );
	}

	/** Mark code of a service, so that it waits for the visitor even where the address says nothing. */
	public static function held( $code, $slug ) {
		$s = Liberonda_Privacy_Services::get( $slug );
		return ! $s || 'necessary' === $s['category'] || Liberonda_Privacy_Signals::is_free( $slug ) ? $code : Liberonda_Privacy_Scripts::mark( $code, $slug );
	}

	/**
	 * A page loads a connected service also by itself: visits would count twice.
	 * Only for tools that count, because chats and forms have more than one part.
	 */
	public static function met( $slugs ) {
		$saved = self::saved();
		$known = (array) get_option( self::TWICE, array() );
		$next  = $known;
		foreach ( $saved ? $slugs : array() as $slug ) {
			$c = self::catalogue();
			if ( ! isset( $known[ $slug ] ) && isset( $c[ $slug ] ) && in_array( $c[ $slug ]['group'], array( 'analytics', 'ads' ), true ) && null !== self::running( $slug ) ) {
				$path          = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/';
				$next[ $slug ] = substr( (string) $path, 0, 200 );
			}
		}
		if ( $next !== $known ) {
			update_option( self::TWICE, $next );
		}
	}

	/* ───────── Writing ───────── */

	/**
	 * Read what the owner typed. A whole snippet may be pasted in any field: the
	 * values are found in it.
	 *
	 * @return array { values, errors: { field: message } }
	 */
	public static function check( $slug, $in ) {
		$catalogue = self::catalogue();
		$in        = array_map( function ( $v ) {
			return is_scalar( $v ) ? substr( trim( (string) $v ), 0, 20000 ) : '';
		}, is_array( $in ) ? $in : array() );
		// Only code is searched for the other fields: an identifier must not fill two of them.
		$pasted = implode( "\n", array_filter( $in, function ( $v ) {
			return false !== strpbrk( $v, '<(={' );
		} ) );
		$values = array();
		$errors = array();
		foreach ( $catalogue[ $slug ]['fields'] as $key => $f ) {
			$typed = isset( $in[ $key ] ) ? $in[ $key ] : '';
			if ( ! empty( $f['options'] ) ) {
				$values[ $key ] = isset( $f['options'][ $typed ] ) ? $typed : ( isset( $f['default'] ) ? $f['default'] : (string) key( $f['options'] ) );
				// { option: expression }: the pasted code knows better than the menu.
				foreach ( '' !== $pasted && isset( $f['find'] ) ? $f['find'] : array() as $option => $find ) {
					if ( 1 === preg_match( '~' . $find . '~i', $pasted ) ) {
						$values[ $key ] = (string) $option;
					}
				}
				continue;
			}
			$value = '';
			foreach ( array( $typed, preg_replace( '#^https?://|/+$#i', '', $typed ), self::find( $f, $typed ), self::find( $f, $pasted ) ) as $try ) {
				$case = isset( $f['case'] ) ? $f['case'] : '';
				if ( 'host' === $case ) {
					$cut = strcspn( $try, '/' );
					$try = strtolower( substr( $try, 0, $cut ) ) . substr( $try, $cut );
				} elseif ( $case ) {
					$try = 'upper' === $case ? strtoupper( $try ) : strtolower( $try );
				}
				if ( '' !== $try && ! preg_match( self::UNSAFE, $try ) && 1 === preg_match( '~^(?:' . $f['pattern'] . ')$~D', $try ) ) {
					$value = $try;
					break;
				}
			}
			if ( '' === $value && '' === $typed && isset( $f['default'] ) ) {
				$value = $f['default'];
			}
			if ( '' === $value && ( '' !== $typed || empty( $f['optional'] ) ) ) {
				/* translators: %s: example of an identifier */
				$errors[ $key ] = '' === $typed ? __( 'Fill in this field.', 'liberonda-privacy' ) : sprintf( __( 'This does not look right. It should look like %s.', 'liberonda-privacy' ), $f['example'] );
			}
			$values[ $key ] = $value;
		}
		return compact( 'values', 'errors' );
	}

	private static function find( $field, $text ) {
		return '' !== $text && ! empty( $field['find'] ) && 1 === preg_match( '~' . $field['find'] . '~i', $text, $m ) && isset( $m[1] ) ? $m[1] : '';
	}

	/** Save one connection. Returns true or the errors by field. */
	public static function save( $slug, $values, $active = true ) {
		$all     = self::saved();
		$checked = self::check( $slug, $values );
		// What is saved already can always be paused, also if a pattern has changed since.
		if ( $checked['errors'] && ( $active || ! isset( $all[ $slug ] ) || (array) $values !== $all[ $slug ]['values'] ) ) {
			return $checked['errors'];
		}
		$all[ $slug ] = array( 'active' => $active ? 1 : 0, 'values' => $checked['errors'] ? $all[ $slug ]['values'] : $checked['values'] );
		self::store( $all, $slug );
		if ( $active ) {
			Liberonda_Privacy_Services::activate( $slug, 'connection' );
		} else {
			self::release( $slug );
		}
		return true;
	}

	public static function remove( $slug ) {
		$all = self::saved();
		if ( isset( $all[ $slug ] ) ) {
			unset( $all[ $slug ] );
			self::store( $all, $slug );
			self::release( $slug );
		}
	}

	/**
	 * Take the service off the list, if the connection had put it there. Not
	 * "switched off": if the site loads it by another way, it must still wait.
	 */
	private static function release( $slug ) {
		$s = Liberonda_Privacy_Services::get( $slug );
		if ( $s && 'connection' === $s['source'] ) {
			Liberonda_Privacy_Services::forget( $slug );
		}
	}

	private static function store( $all, $slug ) {
		$twice = (array) get_option( self::TWICE, array() );
		if ( isset( $twice[ $slug ] ) ) {
			unset( $twice[ $slug ] );
			update_option( self::TWICE, $twice );
		}
		update_option( self::OPTION, $all );
		do_action( 'liberonda_privacy_services_updated' );
	}

	/** Some of these services run any code their account holds, as an own snippet does. */
	private static function may_write() {
		return current_user_can( 'unfiltered_html' );
	}

	public static function import( $options ) {
		if ( empty( $options[ self::OPTION ] ) || ! is_array( $options[ self::OPTION ] ) || ! self::may_write() ) {
			return;
		}
		foreach ( array_intersect_key( $options[ self::OPTION ], self::catalogue() ) as $slug => $row ) {
			if ( is_array( $row ) ) {
				$s = Liberonda_Privacy_Services::get( $slug );
				self::save( $slug, isset( $row['values'] ) ? $row['values'] : array(), ! empty( $row['active'] ) );
				if ( $s['decided'] && ! $s['active'] ) {
					// The imported list of services says that it is switched off.
					Liberonda_Privacy_Services::deactivate( $slug );
				}
			}
		}
	}

	/* ───────── REST ───────── */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/connections', array( __CLASS__, 'payload' ) );
		Liberonda_Privacy_REST::admin( 'PUT', '/connections/(?P<slug>[a-z0-9_-]+)', array( __CLASS__, 'rest_save' ) );
		Liberonda_Privacy_REST::admin( 'DELETE', '/connections/(?P<slug>[a-z0-9_-]+)', array( __CLASS__, 'rest_remove' ) );
	}

	public static function payload() {
		$saved = self::saved();
		$twice = (array) get_option( self::TWICE, array() );
		$items = array();
		foreach ( self::catalogue() as $slug => $c ) {
			$s      = Liberonda_Privacy_Services::get( $slug );
			$fields = array();
			foreach ( $c['fields'] as $key => $f ) {
				$options = array();
				foreach ( isset( $f['options'] ) ? $f['options'] : array() as $value => $label ) {
					$options[] = array( 'value' => (string) $value, 'label' => $label );
				}
				$fields[] = array(
					'key'      => $key,
					'label'    => $f['label'],
					'help'     => isset( $f['help'] ) ? $f['help'] : '',
					'example'  => isset( $f['example'] ) ? $f['example'] : '',
					'optional' => ! empty( $f['optional'] ),
					'default'  => isset( $f['default'] ) ? (string) $f['default'] : ( $options ? $options[0]['value'] : '' ),
					'options'  => $options,
				);
			}
			$items[] = array(
				'slug'      => $slug,
				'name'      => $s['name'],
				'provider'  => $s['provider'],
				'purpose'   => Liberonda_Privacy_Services::purpose( $s ),
				'category'  => $s['category'],
				'waits'     => 'necessary' !== $s['category'] && ! Liberonda_Privacy_Signals::is_free( $slug ),
				'group'     => $c['group'],
				'fields'    => $fields,
				'note'      => isset( $c['note'] ) ? $c['note'] : '',
				'link'      => isset( $c['link'] ) ? $c['link'] : '',
				'connected' => isset( $saved[ $slug ] ),
				'active'    => null !== self::running( $slug ),
				'values'    => (object) ( isset( $saved[ $slug ]['values'] ) ? $saved[ $slug ]['values'] : array() ),
				'elsewhere' => self::elsewhere( $slug, $s ),
				'twice'     => isset( $twice[ $slug ] ) ? preg_replace( '#^(https?://[^/]+).*$#i', '$1', home_url() ) . $twice[ $slug ] : '',
			);
		}
		$categories = array();
		foreach ( Liberonda_Privacy_Schema::CATEGORIES as $id ) {
			$categories[ $id ] = Liberonda_Privacy_Texts::get( 'cat_' . $id );
		}
		return array( 'items' => $items, 'categories' => $categories, 'editable' => self::may_write(), 'adsense' => Liberonda_Privacy_Ads::ready() );
	}

	/** Who already loads this service on the site: names of plugins and of own scripts. */
	private static function elsewhere( $slug, $s ) {
		$out    = array();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( array_intersect( $s['plugins'], $active ) as $file ) {
			$path  = WP_PLUGIN_DIR . '/' . $file;
			$data  = is_readable( $path ) ? get_file_data( $path, array( 'name' => 'Plugin Name' ) ) : array();
			$out[] = empty( $data['name'] ) ? dirname( $file ) : $data['name'];
		}
		foreach ( Liberonda_Privacy_Scripts::running() as $own ) {
			preg_match_all( '#https?://[^\s"\'<>]+#', $own['content'], $m );
			$met = array_merge( array( Liberonda_Privacy_Services::match_inline( $own['content'] ) ), array_map( array( 'Liberonda_Privacy_Services', 'match_url' ), $m[0] ) );
			if ( in_array( $slug, $met, true ) ) {
				$out[] = $own['name'];
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	private static function refuse( $slug ) {
		if ( ! self::may_write() ) {
			return new WP_Error( 'liberonda_privacy_no_code', __( 'Your account is not allowed to add code to this site.', 'liberonda-privacy' ), array( 'status' => 403 ) );
		}
		return isset( self::catalogue()[ $slug ] ) ? null : new WP_Error( 'liberonda_privacy_unknown_service', __( 'This service does not exist.', 'liberonda-privacy' ), array( 'status' => 404 ) );
	}

	public static function rest_save( WP_REST_Request $r ) {
		$error = self::refuse( $r['slug'] );
		if ( $error ) {
			return $error;
		}
		$body   = (array) $r->get_json_params();
		$result = self::save( $r['slug'], isset( $body['values'] ) ? $body['values'] : array(), ! isset( $body['active'] ) || rest_sanitize_boolean( $body['active'] ) );
		if ( true !== $result ) {
			return new WP_Error( 'liberonda_privacy_bad_values', __( 'Check the highlighted fields.', 'liberonda-privacy' ), array( 'status' => 400, 'fields' => $result ) );
		}
		return self::payload();
	}

	public static function rest_remove( WP_REST_Request $r ) {
		$error = self::refuse( $r['slug'] );
		if ( $error ) {
			return $error;
		}
		self::remove( $r['slug'] );
		return self::payload();
	}
}
