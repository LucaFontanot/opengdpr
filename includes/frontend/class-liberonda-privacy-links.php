<?php
/**
 * Links and buttons to the cookie preferences, the legal pages and the forms:
 *
 * [liberonda_privacy_link to="settings|privacy|cookie|terms|withdrawal|requests" label="" type="link|button" class=""]
 * [liberonda_privacy_links]   all of them in a row, for a footer. Shops in Portugal also have the complaints book there
 *
 * The same as a block (liberonda-privacy/link), as a row the plugin prints at the bottom of
 * every page, and as entries added to a menu of the site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Links {

	/** Text of each link when the owner gives none. */
	const TEXTS = array(
		'settings'   => 'settings_link',
		'privacy'    => 'link_privacy',
		'cookie'     => 'link_cookie',
		'terms'      => 'link_terms',
		'withdrawal' => 'wd_button',
		'requests'   => 'link_requests',
	);

	public static function init() {
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
		add_shortcode( 'liberonda_privacy_link', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'liberonda_privacy_links', array( __CLASS__, 'row' ) );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function texts( $c ) {
		return $c + array(
			'link_requests'   => array( 'section' => 'launcher', 'label' => 'Link to the privacy requests form', 'en' => 'Your data', 'it' => 'I tuoi dati' ),
			// The law gives the name in Portuguese.
			'link_complaints' => array( 'section' => 'launcher', 'label' => 'Link to the complaints book (Portugal)', 'en' => 'Electronic complaints book', 'it' => 'Libro dei reclami elettronico', 'pt' => 'Livro de Reclamações Eletrónico' ),
		);
	}

	/** Where a link leads; empty when its page does not exist. */
	public static function url( $to ) {
		if ( 'settings' === $to ) {
			return '#lbp-settings';
		}
		if ( 'withdrawal' === $to && ! Liberonda_Privacy_Withdrawal::enabled() ) {
			return '';
		}
		if ( in_array( $to, array( 'requests', 'withdrawal' ), true ) ) {
			return Liberonda_Privacy_Request_Form::enabled( $to ) ? Liberonda_Privacy_Request_Form::url( $to ) : '';
		}
		return isset( self::TEXTS[ $to ] ) ? Liberonda_Privacy_Settings::page_url( $to ) : '';
	}

	public static function text( $to, $locale = null ) {
		return Liberonda_Privacy_Texts::get( self::TEXTS[ $to ], $locale );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'to' => 'settings', 'label' => '', 'type' => 'link', 'class' => '' ), $atts, 'liberonda_privacy_link' );
		if ( ! is_string( $atts['to'] ) || ! isset( self::TEXTS[ $atts['to'] ] ) ) {
			return '';
		}
		if ( 'settings' === $atts['to'] ) {
			return Liberonda_Privacy_Public::settings_shortcode( $atts );
		}
		$url = self::url( $atts['to'] );
		if ( '' === $url ) {
			return '';
		}
		$class = implode( ' ', array_map( 'sanitize_html_class', explode( ' ', $atts['class'] ) ) );
		$class = trim( ( 'button' === $atts['type'] ? 'wp-element-button button ' : '' ) . $class );
		return '<a href="' . esc_url( $url ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $atts['label'] ? $atts['label'] : self::text( $atts['to'] ) ) . '</a>';
	}

	/** Links that work on this site, in the order of a footer. */
	private static function available() {
		return array_values( array_filter( array( 'privacy', 'cookie', 'terms', 'withdrawal', 'requests', 'settings' ), array( __CLASS__, 'url' ) ) );
	}

	public static function row() {
		$out = '';
		foreach ( self::available() as $to ) {
			$out .= '<li style="margin:0">' . self::shortcode( array( 'to' => $to ) ) . '</li>';
		}
		if ( self::needs_complaints_book() ) {
			$out .= '<li style="margin:0"><a href="' . esc_url( Liberonda_Privacy_National::COMPLAINTS_BOOK ) . '" target="_blank" rel="noopener">' . esc_html( Liberonda_Privacy_Texts::get( 'link_complaints' ) ) . '</a></li>';
		}
		return '<ul class="lbp-links" style="display:flex;flex-wrap:wrap;justify-content:center;gap:6px 22px;margin:0;padding:0;list-style:none">' . $out . '</ul>';
	}

	/** Shops in Portugal that sell to consumers must link to it from their site (DL 156/2005). */
	private static function needs_complaints_book() {
		$p = Liberonda_Privacy_Settings::get( 'profile' );
		return 'PT' === strtoupper( $p['country'] ) && 'business' !== $p['sells_to'] && class_exists( 'WooCommerce' );
	}

	public static function shown_in_footer() {
		return (bool) Liberonda_Privacy_Settings::get( 'general', 'footer_links' );
	}

	public static function footer() {
		if ( self::shown_in_footer() && Liberonda_Privacy_Blocker::runs() ) {
			echo '<div style="padding:14px 20px;font-size:.9em">' . self::row() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
		}
	}

	/* ---------- Block ---------- */

	public static function register() {
		wp_register_script( 'liberonda_privacy_link_block', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/link-block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), LIBERONDA_PRIVACY_VERSION, true );
		$names = self::names();
		wp_localize_script( 'liberonda_privacy_link_block', 'liberondaPrivacyLinkBlock', array(
			'title'  => __( 'Privacy link', 'liberonda-privacy' ),
			'to'     => __( 'What it opens', 'liberonda-privacy' ),
			'type'   => __( 'Look', 'liberonda-privacy' ),
			'label'  => __( 'Text', 'liberonda-privacy' ),
			'link'   => __( 'Link', 'liberonda-privacy' ),
			'button' => __( 'Button', 'liberonda-privacy' ),
			'empty'  => __( 'This page does not exist yet, so nothing is shown here.', 'liberonda-privacy' ),
			'names'  => array_map( function ( $to ) use ( $names ) {
				return array( 'value' => $to, 'label' => $names[ $to ] );
			}, array_keys( $names ) ),
		) );
		register_block_type( 'liberonda-privacy/link', array(
			'api_version'           => 3,
			'title'                 => __( 'Privacy link', 'liberonda-privacy' ),
			'category'              => 'widgets',
			'attributes'            => array(
				'to'    => array( 'type' => 'string', 'enum' => array_keys( self::TEXTS ), 'default' => 'settings' ),
				'type'  => array( 'type' => 'string', 'enum' => array( 'link', 'button' ), 'default' => 'link' ),
				'label' => array( 'type' => 'string', 'default' => '' ),
			),
			'supports'              => array( 'html' => false ),
			'editor_script_handles' => array( 'liberonda_privacy_link_block' ),
			'render_callback'       => function ( $atts ) {
				$link = self::shortcode( $atts );
				return $link ? '<div class="wp-block-liberonda-privacy-link">' . $link . '</div>' : '';
			},
		) );
	}

	/** Names for the administrator. */
	private static function names() {
		return array(
			'settings'   => __( 'Cookie preferences', 'liberonda-privacy' ),
			'privacy'    => __( 'Privacy policy', 'liberonda-privacy' ),
			'cookie'     => __( 'Cookie policy', 'liberonda-privacy' ),
			'terms'      => __( 'Terms and conditions of sale', 'liberonda-privacy' ),
			'withdrawal' => __( 'Online withdrawal from purchases', 'liberonda-privacy' ),
			'requests'   => __( 'Privacy requests form', 'liberonda-privacy' ),
		);
	}

	/* ---------- REST ---------- */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/codes', array( __CLASS__, 'payload' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/codes/menu', array( __CLASS__, 'add_to_menu' ) );
	}

	public static function payload() {
		$links = array();
		foreach ( self::names() as $to => $name ) {
			$links[] = array( 'to' => $to, 'name' => $name, 'text' => self::text( $to, Liberonda_Privacy_Languages::owner() ), 'url' => self::url( $to ) );
		}
		$menus = array();
		foreach ( current_user_can( 'edit_theme_options' ) ? wp_get_nav_menus() : array() as $menu ) {
			$menus[] = array( 'id' => (int) $menu->term_id, 'name' => html_entity_decode( $menu->name, ENT_QUOTES, 'UTF-8' ) );
		}
		return array(
			'links'       => $links,
			'menus'       => $menus,
			'block_theme' => wp_is_block_theme(),
			'footer'      => self::shown_in_footer(),
			'ads'         => Liberonda_Privacy_Ads::ready(),
			'network'     => Liberonda_Privacy_Ads::network(),
			'shop'        => class_exists( 'WooCommerce' ),
		);
	}

	public static function add_to_menu( WP_REST_Request $r ) {
		$to   = is_string( $r['to'] ) ? $r['to'] : '';
		$menu = wp_get_nav_menu_object( (int) $r['menu'] );
		$url  = self::url( $to );
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'liberonda_privacy_no_menus', __( 'Your account is not allowed to change the menus of this site.', 'liberonda-privacy' ), array( 'status' => 403 ) );
		}
		if ( ! $menu || '' === $url ) {
			return new WP_Error( 'liberonda_privacy_bad_menu', __( 'The menu or the page no longer exists. Reload this page.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
			if ( $item && $item->url === $url ) {
				return new WP_Error( 'liberonda_privacy_in_menu', __( 'This link is already in the menu.', 'liberonda-privacy' ), array( 'status' => 409 ) );
			}
		}
		$label = is_string( $r['label'] ) ? sanitize_text_field( $r['label'] ) : '';
		$done  = wp_update_nav_menu_item( $menu->term_id, 0, array(
			'menu-item-type'   => 'custom',
			'menu-item-title'  => wp_slash( $label ? $label : self::text( $to, Liberonda_Privacy_Languages::owner() ) ),
			'menu-item-url'    => $url,
			'menu-item-status' => 'publish',
		) );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		Liberonda_Privacy_Blocker::schedule_purge();
		return array( 'ok' => true );
	}
}
