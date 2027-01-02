<?php
/**
 * Weglot: an outside service translates the finished page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Multilingual_Weglot extends Liberonda_Privacy_Multilingual {

	public function key() {
		return 'weglot';
	}

	public function name() {
		return 'Weglot';
	}

	public function available() {
		return function_exists( 'weglot_get_current_language' ) && function_exists( 'weglot_get_original_language' );
	}

	public function languages() {
		$codes = array( weglot_get_original_language() );
		foreach ( function_exists( 'weglot_get_destination_languages' ) ? (array) weglot_get_destination_languages() : array() as $l ) {
			$codes[] = is_array( $l ) ? ( isset( $l['language_to'] ) ? $l['language_to'] : '' ) : $l;
		}
		$out = array();
		foreach ( array_filter( $codes, 'is_string' ) as $code ) {
			if ( '' !== $code ) {
				$out[ $code ] = array( 'locale' => self::to_locale( $code ), 'name' => '', 'public' => true );
			}
		}
		return $out;
	}

	public function current() {
		return (string) weglot_get_current_language();
	}

	public function rewrites() {
		return true;
	}
}
