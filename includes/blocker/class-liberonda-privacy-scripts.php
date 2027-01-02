<?php
/**
 * The administrator's own snippets, always tied to a category.
 *
 * Each snippet is printed as normal markup carrying a mark that is valid for
 * this request only; Liberonda_Privacy_Blocker recognises the mark and blocks the element.
 *
 * liberonda_privacy_scripts: [ { id, name, category, type (inline|src|iframe), content,
 * position (head|body-top|body-bottom), active } ]
 *
 * They run and can be changed only while the setting general.advanced is on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Scripts {

	const OPTION = 'liberonda_privacy_scripts';

	/** @var string Random value proving that markup comes from this class. */
	private static $secret = '';

	public static function init() {
		add_action( 'wp_head', function () { self::output( 'head' ); }, 99 );
		add_action( 'wp_body_open', function () { self::output( 'body-top' ); }, 1 );
		add_action( 'wp_footer', function () { self::output( 'body-bottom' ); }, 99 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'liberonda_privacy_import', array( __CLASS__, 'import' ) );
	}

	public static function all() {
		$out = array();
		$raw = get_option( self::OPTION, array() );
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $i => $s ) {
			$out[] = array_merge( array( 'id' => 'snippet-' . ( $i + 1 ), 'name' => '', 'category' => 'marketing', 'type' => 'inline', 'content' => '', 'position' => 'head', 'active' => 0 ), $s );
		}
		return $out;
	}

	public static function enabled() {
		return (bool) Liberonda_Privacy_Settings::get( 'general', 'advanced' );
	}

	/** The snippets that are in the pages now. */
	public static function running() {
		return self::enabled() ? array_filter( self::all(), function ( $s ) { return $s['active']; } ) : array();
	}

	/** Id of the snippet or service carried by a mark, or null when the mark is not genuine. */
	public static function owner( $mark ) {
		if ( ! is_string( $mark ) || '' === self::$secret ) {
			return null;
		}
		$parts = explode( ':', $mark, 2 );
		return 2 === count( $parts ) && hash_equals( self::$secret, $parts[0] ) ? $parts[1] : null;
	}

	public static function category( $id ) {
		foreach ( self::all() as $s ) {
			if ( $s['id'] === $id ) {
				return $s['category'];
			}
		}
		return 'marketing';
	}

	private static function output( $position ) {
		if ( ! Liberonda_Privacy_Blocker::runs() ) {
			return;
		}
		foreach ( self::running() as $s ) {
			if ( $s['position'] === $position && ( 'necessary' === $s['category'] || Liberonda_Privacy_Blocker::holds() ) ) {
				echo self::markup( $s ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- code written by an administrator with unfiltered_html.
			}
		}
	}

	// Not enqueued: this is the owner's code, printed byte for byte where they chose, and marked so that it waits.
	private static function markup( $s ) {
		if ( 'src' === $s['type'] ) {
			$html = '<script src="' . esc_url( $s['content'] ) . '"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- the owner chooses the position, and the tag is marked below.
		} elseif ( 'iframe' === $s['type'] ) {
			$html = '<iframe src="' . esc_url( $s['content'] ) . '" title="' . esc_attr( $s['name'] ) . '" style="border:0;width:100%"></iframe>';
		} elseif ( preg_match( '#<(script|noscript|iframe|img|link|style)\b#i', $s['content'] ) ) {
			// Providers hand out complete snippets, tags included.
			$html = $s['content'];
		} else {
			$html = '<script>' . $s['content'] . '</script>';
		}
		return 'necessary' === $s['category'] ? $html : self::mark( $html, $s['id'] );
	}

	/** The same markup, recognised by the blocker as belonging to a snippet or to a service. */
	public static function mark( $html, $id ) {
		if ( '' === self::$secret ) {
			self::$secret = wp_generate_password( 20, false );
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			if ( in_array( $tags->get_tag(), array( 'SCRIPT', 'IFRAME', 'IMG', 'LINK', 'EMBED', 'OBJECT' ), true ) ) {
				$tags->set_attribute( 'data-lbp-own', self::$secret . ':' . $id );
			}
		}
		return $tags->get_updated_html();
	}

	/* ───────── Writing ───────── */

	public static function save_all( $rows ) {
		$out = array();
		$ids = array();
		foreach ( (array) $rows as $row ) {
			$type    = isset( $row['type'] ) && in_array( $row['type'], array( 'src', 'iframe' ), true ) ? $row['type'] : 'inline';
			$content = isset( $row['content'] ) && is_string( $row['content'] ) ? trim( $row['content'] ) : '';
			if ( '' === $content ) {
				continue;
			}
			$id = isset( $row['id'] ) && is_string( $row['id'] ) ? sanitize_key( $row['id'] ) : '';
			if ( 0 !== strpos( $id, 'snippet-' ) || isset( $ids[ $id ] ) ) {
				$id = 'snippet-' . strtolower( wp_generate_password( 8, false ) );
			}
			$ids[ $id ] = true;
			$out[]      = array(
				'id'       => $id,
				'name'     => isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '',
				'category' => Liberonda_Privacy_Services::category( isset( $row['category'] ) ? $row['category'] : '', 'marketing' ),
				'type'     => $type,
				'content'  => 'inline' === $type ? $content : esc_url_raw( $content, array( 'http', 'https' ) ),
				'position' => isset( $row['position'] ) && in_array( $row['position'], array( 'body-top', 'body-bottom' ), true ) ? $row['position'] : 'head',
				'active'   => empty( $row['active'] ) ? 0 : 1,
			);
		}
		update_option( self::OPTION, $out );
		do_action( 'liberonda_privacy_services_updated' );
		return $out;
	}

	/** On multisite, site administrators may not write raw code. */
	public static function may_write() {
		return current_user_can( 'unfiltered_html' );
	}

	public static function import( $options ) {
		if ( isset( $options[ self::OPTION ] ) && self::may_write() ) {
			self::save_all( $options[ self::OPTION ] );
		}
	}

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/scripts', array( __CLASS__, 'payload' ) );
		Liberonda_Privacy_REST::admin( 'PUT', '/scripts', array( __CLASS__, 'rest_save' ) );
	}

	public static function payload() {
		return array( 'items' => self::all(), 'editable' => self::may_write() );
	}

	public static function rest_save( WP_REST_Request $r ) {
		if ( ! self::may_write() ) {
			return new WP_Error( 'liberonda_privacy_no_code', __( 'Your account is not allowed to add code to this site.', 'liberonda-privacy' ), array( 'status' => 403 ) );
		}
		if ( ! self::enabled() ) {
			return new WP_Error( 'liberonda_privacy_advanced_off', __( 'Turn on the advanced settings first.', 'liberonda-privacy' ), array( 'status' => 403 ) );
		}
		$body = $r->get_json_params();
		self::save_all( isset( $body['items'] ) ? $body['items'] : $body );
		return self::payload();
	}
}
