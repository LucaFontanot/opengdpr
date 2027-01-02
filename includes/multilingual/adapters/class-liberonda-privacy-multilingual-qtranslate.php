<?php
/**
 * qTranslate-XT: every language in the same field of the page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Multilingual_Qtranslate extends Liberonda_Privacy_Multilingual {

	public function key() {
		return 'qtranslate';
	}

	public function name() {
		return 'qTranslate-XT';
	}

	public function available() {
		return defined( 'QTRANSLATE_FILE' ) && function_exists( 'qtranxf_getLanguage' ) && function_exists( 'qtranxf_getSortedLanguages' );
	}

	public function languages() {
		global $q_config;
		$out = array();
		foreach ( (array) qtranxf_getSortedLanguages() as $code ) {
			$out[ $code ] = array(
				'locale' => ! empty( $q_config['locale'][ $code ] ) ? $q_config['locale'][ $code ] : self::to_locale( $code ),
				'name'   => function_exists( 'qtranxf_getLanguageName' ) ? (string) qtranxf_getLanguageName( $code ) : '',
				'public' => true,
			);
		}
		$default = function_exists( 'qtranxf_getLanguageDefault' ) ? (string) qtranxf_getLanguageDefault() : '';
		return isset( $out[ $default ] ) ? array( $default => $out[ $default ] ) + $out : $out;
	}

	public function current() {
		return (string) qtranxf_getLanguage();
	}

	public function url( $page_id, $code ) {
		$url = parent::url( $page_id, $code );
		return '' !== $url && function_exists( 'qtranxf_convertURL' ) ? (string) qtranxf_convertURL( $url, $code, false, true ) : $url;
	}

	public function home( $code ) {
		return function_exists( 'qtranxf_convertURL' ) ? (string) qtranxf_convertURL( home_url( '/' ), $code, false, true ) : home_url( '/' );
	}
}
