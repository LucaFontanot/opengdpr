<?php
/**
 * Polylang: one page for each language.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Multilingual_Polylang extends Liberonda_Privacy_Multilingual {

	public function key() {
		return 'polylang';
	}

	public function name() {
		return 'Polylang';
	}

	public function available() {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_default_language' );
	}

	public function languages() {
		$codes   = (array) pll_languages_list( array( 'fields' => 'slug' ) );
		$locales = (array) pll_languages_list( array( 'fields' => 'locale' ) );
		$names   = (array) pll_languages_list( array( 'fields' => 'name' ) );
		$out     = array();
		foreach ( $codes as $i => $code ) {
			$out[ $code ] = array( 'locale' => $locales[ $i ], 'name' => $names[ $i ], 'public' => true );
		}
		$default = (string) pll_default_language();
		return isset( $out[ $default ] ) ? array( $default => $out[ $default ] ) + $out : $out;
	}

	public function current() {
		return function_exists( 'pll_current_language' ) ? (string) pll_current_language() : '';
	}

	public function page( $page_id, $code ) {
		if ( ! function_exists( 'pll_get_post' ) ) {
			return $page_id;
		}
		$found = (int) pll_get_post( $page_id, $code );
		// A page without a language is the same for everybody.
		return $found || pll_get_post_language( $page_id ) ? $found : $page_id;
	}

	public function original( $page_id ) {
		$found = function_exists( 'pll_get_post' ) ? (int) pll_get_post( $page_id, pll_default_language() ) : 0;
		return $found ? $found : $page_id;
	}

	public function home( $code ) {
		return function_exists( 'pll_home_url' ) ? trailingslashit( pll_home_url( $code ) ) : parent::home( $code );
	}

	public function publish_page( $page_id, $code, $page ) {
		if ( ! function_exists( 'pll_save_post_translations' ) ) {
			return $page_id;
		}
		if ( ! pll_get_post_language( $page_id ) ) {
			pll_set_post_language( $page_id, pll_default_language() );
		}
		$found = (int) pll_get_post( $page_id, $code );
		if ( $found ) {
			return $found;
		}
		$id = self::insert( $page_id, $page );
		if ( ! is_wp_error( $id ) ) {
			pll_set_post_language( $id, $code );
			pll_save_post_translations( array( $code => $id ) + pll_get_post_translations( $page_id ) );
		}
		return $id;
	}

	public function order( WC_Order $order ) {
		return function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $order->get_id() ) : '';
	}
}
