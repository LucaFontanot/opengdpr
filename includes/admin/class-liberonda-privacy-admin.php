<?php
/**
 * Administration pages. Each section is a regular submenu page whose content
 * is drawn by assets/admin/app.js. Order and visibility of the entries are a
 * personal preference of every administrator.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Admin {

	const CAP  = 'manage_options';
	const META = 'liberonda_privacy_menu';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'open_setup' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'quiet' ), PHP_INT_MAX );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'plugin_action_links_' . LIBERONDA_PRIVACY_PLUGIN_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/** { slug: title }; the overview comes first and cannot be hidden. */
	public static function sections() {
		return array(
			'liberonda-privacy'           => __( 'Overview', 'liberonda-privacy' ),
			'liberonda-privacy-design'    => __( 'Banner & design', 'liberonda-privacy' ),
			'liberonda-privacy-services'  => __( 'Cookies & services', 'liberonda-privacy' ),
			'liberonda-privacy-connect'   => __( 'Connect services', 'liberonda-privacy' ),
			'liberonda-privacy-advertising' => __( 'Advertising', 'liberonda-privacy' ),
			'liberonda-privacy-codes'     => __( 'Buttons & codes', 'liberonda-privacy' ),
			'liberonda-privacy-consents'  => __( 'Consent boxes', 'liberonda-privacy' ),
			'liberonda-privacy-documents' => __( 'Legal documents', 'liberonda-privacy' ),
			'liberonda-privacy-requests'  => __( 'Requests', 'liberonda-privacy' ),
			'liberonda-privacy-records'   => __( 'Proof of consent', 'liberonda-privacy' ),
			'liberonda-privacy-settings'  => __( 'Settings', 'liberonda-privacy' ),
		);
	}

	/** Entries in the order the current user wants: list of { slug, title, hidden }. */
	public static function ordered_sections() {
		$all    = self::sections();
		$prefs  = get_user_meta( get_current_user_id(), self::META, true );
		$prefs  = is_array( $prefs ) ? $prefs : array();
		$order  = isset( $prefs['order'] ) ? array_intersect( $prefs['order'], array_keys( $all ) ) : array();
		$hidden = isset( $prefs['hidden'] ) ? $prefs['hidden'] : array();
		$order  = array_values( array_unique( array_merge( array( 'liberonda-privacy' ), $order ) ) );
		// Entries born after the order was saved go next to their neighbour, not to the end.
		$before = 'liberonda-privacy';
		foreach ( array_keys( $all ) as $slug ) {
			if ( ! in_array( $slug, $order, true ) ) {
				array_splice( $order, array_search( $before, $order, true ) + 1, 0, array( $slug ) );
			}
			$before = $slug;
		}
		$out = array();
		foreach ( $order as $slug ) {
			$out[] = array(
				'slug'   => $slug,
				'title'  => $all[ $slug ],
				'hidden' => in_array( $slug, $hidden, true ),
			);
		}
		return $out;
	}

	public static function menu() {
		$badge = (int) apply_filters( 'liberonda_privacy_menu_badge', 0 );
		$count = $badge ? ' <span class="awaiting-mod">' . number_format_i18n( $badge ) . '</span>' : '';
		$icon  = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M11.930 4.100A3.200 3.200 0 0 0 15.900 8.070A7.500 7.500 0 1 1 11.930 4.100zM5.900 10.300L4.500 11.700L8.200 15.400L13.300 10.200L11.900 8.800L8.200 12.600zM16.300 2.500a1.200 1.200 0 1 0 .001 0z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		add_menu_page( 'Liberonda Privacy', 'Liberonda Privacy' . $count, self::CAP, 'liberonda-privacy', array( __CLASS__, 'render' ), $icon, 58 );
		foreach ( self::ordered_sections() as $s ) {
			// A hidden entry keeps its page: links to it go on working.
			$hook = add_submenu_page( 'liberonda-privacy', $s['title'], $s['title'], self::CAP, $s['slug'], array( __CLASS__, 'render' ) );
			if ( $s['hidden'] && 'liberonda-privacy-settings' !== $s['slug'] ) {
				add_action( 'admin_head', function () use ( $s ) {
					remove_submenu_page( 'liberonda-privacy', $s['slug'] );
				} );
			}
		}
		add_submenu_page( 'options.php', __( 'Guided setup', 'liberonda-privacy' ), __( 'Guided setup', 'liberonda-privacy' ), self::CAP, 'liberonda-privacy-setup', array( __CLASS__, 'render' ) );
	}

	public static function current() {
		// phpcs:ignore WordPress.Security.NonceVerification -- only selects a page.
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		return isset( self::sections()[ $page ] ) || 'liberonda-privacy-setup' === $page ? $page : '';
	}

	/** Notices from elsewhere stay on the other screens, where they are still shown. */
	public static function quiet() {
		if ( self::current() ) {
			foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
				remove_all_actions( $hook );
			}
		}
	}

	public static function body_class( $classes ) {
		return self::current() ? $classes . ' lbp-screen' : $classes;
	}

	public static function render() {
		echo '<div class="wp-header-end"></div><div id="lbp-app" class="lbp-ui-app"></div>';
		echo '<noscript><p>' . esc_html__( 'This page needs JavaScript.', 'liberonda-privacy' ) . '</p></noscript>';
	}

	/** Go to the guided setup right after a first, single activation. */
	public static function open_setup() {
		// A redirect would silently end the next command of WP-CLI.
		if ( ! get_transient( 'liberonda_privacy_open_setup' ) || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		delete_transient( 'liberonda_privacy_open_setup' );
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $_GET['activate-multi'] ) && ! is_network_admin() && current_user_can( self::CAP ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=liberonda-privacy-setup' ) );
			exit;
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=liberonda-privacy' ) ) . '">' . esc_html__( 'Open', 'liberonda-privacy' ) . '</a>' );
		return $links;
	}

	public static function enqueue() {
		$page = self::current();
		if ( ! $page ) {
			return;
		}
		$ver = function ( $file ) {
			return LIBERONDA_PRIVACY_VERSION . '.' . filemtime( LIBERONDA_PRIVACY_PLUGIN_DIR . $file );
		};
		wp_enqueue_media();
		wp_enqueue_style( 'liberonda_privacy_admin', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/admin/style.css', array(), $ver( 'assets/admin/style.css' ) );
		wp_enqueue_script( 'liberonda_privacy_admin', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/admin/app.js', array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ), $ver( 'assets/admin/app.js' ), true );
		wp_add_inline_script( 'liberonda_privacy_admin', 'window.liberondaPrivacyAdmin=' . wp_json_encode( array(
			'page'      => $page,
			'rest'      => esc_url_raw( rest_url() ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'adminUrl'  => admin_url( 'admin.php' ),
			'siteUrl'   => home_url( '/' ),
			'siteName'  => Liberonda_Privacy_Settings::site_name(),
			'sections'  => self::ordered_sections(),
			'locales'   => Liberonda_Privacy_Texts::locales(),
			'setup'     => Liberonda_Privacy_Settings::get( 'setup' ),
			'shop'      => class_exists( 'WooCommerce' ),
			'css'       => current_user_can( 'edit_css' ),
			'code'      => Liberonda_Privacy_Scripts::may_write(),
			'advanced'  => Liberonda_Privacy_Scripts::enabled(),
			'blocking'  => Liberonda_Privacy_Settings::get( 'general', 'enabled' ) && Liberonda_Privacy_Settings::get( 'general', 'blocking' ),
			'roles'     => array_map( 'translate_user_role', wp_roles()->get_names() ),
			'scripts'   => (bool) Liberonda_Privacy_Scripts::all(),
			'presets'   => is_callable( array( 'Liberonda_Privacy_Design', 'presets' ) ) ? Liberonda_Privacy_Design::presets() : array(),
		) ) . ';', 'before' );

		$messages = Liberonda_Privacy_Language::file( determine_locale(), '.json' );
		if ( $messages ) {
			wp_add_inline_script( 'liberonda_privacy_admin', 'wp.i18n.setLocaleData(' . wp_json_encode( json_decode( file_get_contents( $messages ), true )['locale_data']['liberonda-privacy'] ) . ',"liberonda-privacy");', 'before' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'POST', '/menu', function ( WP_REST_Request $r ) {
			$clean = function ( $list ) {
				return array_values( array_intersect( array_map( 'sanitize_key', (array) $list ), array_keys( self::sections() ) ) );
			};
			update_user_meta( get_current_user_id(), self::META, array(
				'order'  => $clean( $r['order'] ),
				'hidden' => array_values( array_diff( $clean( $r['hidden'] ), array( 'liberonda-privacy', 'liberonda-privacy-settings' ) ) ),
			) );
			return self::ordered_sections();
		} );
	}
}
