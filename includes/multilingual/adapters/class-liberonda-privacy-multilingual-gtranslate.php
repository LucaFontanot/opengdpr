<?php
/**
 * GTranslate: the browser, or in the paid version a proxy, translates the finished page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Multilingual_Gtranslate extends Liberonda_Privacy_Multilingual {

	public function key() {
		return 'gtranslate';
	}

	public function name() {
		return 'GTranslate';
	}

	public function available() {
		return defined( 'GTRANSLATE_VERSION' );
	}

	private static function settings() {
		return (array) get_option( 'GTranslate', array() );
	}

	private static function has_proxy() {
		$s = self::settings();
		return ! empty( $s['pro_version'] ) || ! empty( $s['enterprise_version'] );
	}

	/** Without the proxy the server never learns the language of the visitor. */
	public function languages() {
		$s     = self::settings();
		$codes = array( ! empty( $s['default_language'] ) ? (string) $s['default_language'] : 'en' );
		if ( self::has_proxy() ) {
			$codes = array_merge( $codes, ! empty( $s['incl_langs'] ) ? (array) $s['incl_langs'] : array(), ! empty( $s['fincl_langs'] ) ? (array) $s['fincl_langs'] : array() );
		}
		$out = array();
		foreach ( array_filter( $codes, 'is_string' ) as $i => $code ) {
			$out[ $code ] = array( 'locale' => $i ? self::to_locale( $code ) : self::site_locale(), 'name' => '', 'public' => true );
		}
		return $out;
	}

	/** Anybody can send this header, so it only chooses among the languages of the list. */
	public function current() {
		return self::has_proxy() && isset( $_SERVER['HTTP_X_GT_LANG'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_GT_LANG'] ) ) : '';
	}

	/** Its translation of a page that holds our text replaces ours only if ours is not marked. */
	public function rewrites() {
		return true;
	}
}
