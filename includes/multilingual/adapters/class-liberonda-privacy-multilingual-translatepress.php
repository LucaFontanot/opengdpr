<?php
/**
 * TranslatePress: translates the finished page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Multilingual_Translatepress extends Liberonda_Privacy_Multilingual {

	public function key() {
		return 'translatepress';
	}

	public function name() {
		return 'TranslatePress';
	}

	public function available() {
		return class_exists( 'TRP_Translate_Press' );
	}

	/** Its codes are locales. */
	public function languages() {
		$s       = (array) get_option( 'trp_settings', array() );
		$default = isset( $s['default-language'] ) ? (string) $s['default-language'] : '';
		$public  = isset( $s['publish-languages'] ) ? (array) $s['publish-languages'] : array();
		$out     = array();
		foreach ( array_filter( array_merge( array( $default ), isset( $s['translation-languages'] ) ? (array) $s['translation-languages'] : array() ), 'is_string' ) as $code ) {
			if ( '' !== $code ) {
				$out[ $code ] = array( 'locale' => $code, 'name' => '', 'public' => $code === $default || in_array( $code, $public, true ) );
			}
		}
		return $out;
	}

	public function current() {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- name of TranslatePress.
		return is_string( $TRP_LANGUAGE ) ? $TRP_LANGUAGE : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
	}

	public function url( $page_id, $code ) {
		return $this->translated( parent::url( $page_id, $code ), $code );
	}

	public function home( $code ) {
		return $this->translated( home_url( '/' ), $code );
	}

	private function translated( $url, $code ) {
		$converter = '' !== $url && is_callable( array( 'TRP_Translate_Press', 'get_trp_instance' ) ) ? TRP_Translate_Press::get_trp_instance()->get_component( 'url_converter' ) : null;
		// With an empty third argument it does not add its own mark to the address.
		return $converter ? (string) $converter->get_url_for_language( $code, $url, '' ) : $url;
	}

	public function rewrites() {
		return true;
	}
}
