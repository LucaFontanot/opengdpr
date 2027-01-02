<?php
/**
 * Scripts of the theme do not wait for an outside library.
 *
 * Many themes have one script for everything, menus included, and list the maps
 * library among its dependencies. If it waited for the map, the menu would not
 * open until the visitor allows Google. Only the library waits.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Theme_Scripts {

	/** Theme scripts that run without a library they ask for: { handle: service }. */
	const OPTION = 'liberonda_privacy_theme_scripts';

	private static $met = array();

	public static function init() {
		add_filter( 'liberonda_privacy_block_dependent', array( __CLASS__, 'release' ), 5, 2 );
		add_action( 'shutdown', array( __CLASS__, 'remember' ) );
	}

	/** Only a script that would wait for its dependencies alone: one that belongs to a service itself still waits. */
	public static function release( $slug, $handle ) {
		$script = $slug && isset( wp_scripts()->registered[ $handle ] ) ? wp_scripts()->registered[ $handle ] : null;
		if ( ! $script || ! is_string( $script->src ) || ! self::is_theme( $script->src ) || Liberonda_Privacy_Services::match_url( $script->src ) ) {
			return $slug;
		}
		self::$met[ $handle ] = $slug;
		return null;
	}

	private static function is_theme( $src ) {
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		foreach ( array_unique( array( get_stylesheet_directory_uri(), get_template_directory_uri() ) ) as $theme ) {
			$own = trailingslashit( (string) wp_parse_url( $theme, PHP_URL_PATH ) );
			$url = wp_parse_url( $src, PHP_URL_HOST );
			if ( 0 === strpos( $path, $own ) && ( ! $url || in_array( strtolower( $url ), Liberonda_Privacy_Services::own_hosts(), true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** For the checks. Written once per script, not at every visit. */
	public static function remember() {
		if ( ! self::$met ) {
			return;
		}
		$known = self::known();
		$all   = array_slice( array_merge( $known, self::$met ), 0, 20 );
		if ( $all !== $known ) {
			update_option( self::OPTION, array( 'theme' => get_stylesheet(), 'scripts' => $all ), false );
		}
	}

	/** @return string[] { handle: service }, for the present theme. */
	public static function known() {
		$saved = get_option( self::OPTION );
		return is_array( $saved ) && isset( $saved['theme'], $saved['scripts'] ) && get_stylesheet() === $saved['theme'] ? (array) $saved['scripts'] : array();
	}
}
