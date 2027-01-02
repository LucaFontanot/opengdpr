<?php
/**
 * WPML: one page for each language.
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hooks of WPML.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Multilingual_Wpml extends Liberonda_Privacy_Multilingual {

	public function key() {
		return 'wpml';
	}

	public function name() {
		return 'WPML';
	}

	public function available() {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	public function languages() {
		$out = array();
		foreach ( (array) apply_filters( 'wpml_active_languages', null, 'skip_missing=0' ) as $code => $l ) {
			if ( ! empty( $l['default_locale'] ) ) {
				$out[ isset( $l['language_code'] ) ? $l['language_code'] : $code ] = array( 'locale' => $l['default_locale'], 'name' => isset( $l['native_name'] ) ? $l['native_name'] : '', 'public' => true );
			}
		}
		$default = $this->default_code();
		return isset( $out[ $default ] ) ? array( $default => $out[ $default ] ) + $out : $out;
	}

	private function default_code() {
		return (string) apply_filters( 'wpml_default_language', null );
	}

	public function current() {
		$code = (string) apply_filters( 'wpml_current_language', null );
		return 'all' === $code ? $this->default_code() : $code;
	}

	public function page( $page_id, $code ) {
		return (int) apply_filters( 'wpml_object_id', $page_id, 'page', false, $code );
	}

	public function original( $page_id ) {
		return (int) apply_filters( 'wpml_object_id', $page_id, 'page', true, $this->default_code() );
	}

	public function url( $page_id, $code ) {
		$url = parent::url( $page_id, $code );
		return '' === $url ? '' : (string) apply_filters( 'wpml_permalink', $url, $code );
	}

	public function home( $code ) {
		return trailingslashit( (string) apply_filters( 'wpml_permalink', home_url( '/' ), $code ) );
	}

	public function publish_page( $page_id, $code, $page ) {
		$found = $this->page( $page_id, $code );
		if ( $found ) {
			return $found;
		}
		$original = apply_filters( 'wpml_element_language_details', null, array( 'element_id' => $page_id, 'element_type' => 'page' ) );
		if ( ! is_object( $original ) || empty( $original->trid ) ) {
			return new WP_Error( 'liberonda_privacy_no_group', __( 'WPML does not know the original page yet. Save the page once and try again.', 'liberonda-privacy' ) );
		}
		$id = self::insert( $page_id, $page );
		if ( ! is_wp_error( $id ) ) {
			do_action( 'wpml_set_element_language_details', array(
				'element_id'           => $id,
				'element_type'         => apply_filters( 'wpml_element_type', 'page' ),
				'trid'                 => $original->trid,
				'language_code'        => $code,
				'source_language_code' => $original->language_code,
			) );
		}
		return $id;
	}

	public function in( $code, $callback ) {
		$before = $this->current();
		if ( $before === $code ) {
			return $callback();
		}
		do_action( 'wpml_switch_language', $code );
		try {
			return $callback();
		} finally {
			// Null closes this switch. The previous code would open another one.
			do_action( 'wpml_switch_language', null );
		}
	}

	public function order( WC_Order $order ) {
		return (string) $order->get_meta( 'wpml_language' );
	}
}
