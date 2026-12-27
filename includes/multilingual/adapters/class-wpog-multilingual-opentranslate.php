<?php
/**
 * OpenTranslate: one page, with a stored version for each language.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use OpenTranslate\API;

class WPOG_Multilingual_Opentranslate extends WPOG_Multilingual {

	public function key() {
		return 'opentranslate';
	}

	public function name() {
		return 'OpenTranslate';
	}

	public function available() {
		return class_exists( 'OpenTranslate\API' ) && is_callable( array( 'OpenTranslate\API', 'get_languages' ) );
	}

	public function languages() {
		$out = array();
		foreach ( API::get_languages() as $code => $l ) {
			$out[ $code ] = array( 'locale' => $l['locale'], 'name' => $l['name'], 'public' => $l['live'] || $l['default'] );
		}
		return $out;
	}

	public function current() {
		return (string) API::get_current_language();
	}

	public function url( $page_id, $code ) {
		return 'publish' === get_post_status( $page_id ) ? (string) API::get_url( $page_id, $code ) : '';
	}

	public function home( $code ) {
		return (string) $this->in( $code, function () {
			return home_url( '/' );
		} );
	}

	public function content( $page_id, $code ) {
		$version = $this->is_default( $code ) ? null : API::get_translation( $page_id, $code );
		// An empty text means that visitors see the original.
		return $version && 'publish' === $version['status'] && '' !== $version['content'] ? $version['content'] : parent::content( $page_id, $code );
	}

	/** Our block writes in every language: a title is enough for the page to count as translated. */
	public function publish_page( $page_id, $code, $page ) {
		if ( $this->is_default( $code ) || API::get_translation( $page_id, $code ) ) {
			return $page_id;
		}
		$done = API::save_translation( $page_id, $code, array( 'title' => $page['title'], 'slug' => $page['title'], 'status' => 'publish' ) );
		return is_wp_error( $done ) ? $done : $page_id;
	}

	public function in( $code, $callback ) {
		return API::in_language( $code, $callback );
	}

	public function order( WC_Order $order ) {
		$code = (string) $order->get_meta( '_opentranslate_lang' );
		return '' !== $code ? $code : (string) API::get_default_language();
	}

	public function register() {
		add_action( 'opentranslate_languages_saved', array( 'WPOG_Languages', 'flush' ), 10, 0 );
		add_action( 'opentranslate_languages_saved', array( 'WPOG_Blocker', 'schedule_purge' ), 20, 0 );
	}

	private function is_default( $code ) {
		return (string) API::get_default_language() === (string) $code;
	}
}
