<?php
/**
 * Visitor-facing texts. Order of preference: the administrator's text for the
 * exact locale, for the language, the built-in translation, then English.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Texts {

	const OPTION = 'wpog_texts';

	/** { key: { section, label, en, it } }. For the other languages see WPOG_Language. */
	public static function catalog() {
		static $catalog = null;
		if ( null === $catalog ) {
			$catalog = apply_filters( 'wpog_texts_catalog', require WPOG_PLUGIN_DIR . 'includes/i18n/texts.php' );
		}
		return $catalog;
	}

	public static function get( $key, $locale = null ) {
		$locale = $locale ? $locale : determine_locale();
		$lang   = WPOG_Language::code( $locale );
		$saved  = get_option( self::OPTION, array() );
		if ( ! empty( $saved[ $locale ][ $key ] ) ) {
			return $saved[ $locale ][ $key ];
		}
		foreach ( is_array( $saved ) ? $saved : array() as $loc => $texts ) {
			if ( WPOG_Language::code( $loc ) === $lang && ! empty( $texts[ $key ] ) ) {
				return $texts[ $key ];
			}
		}
		return self::builtin( $key, $lang );
	}

	public static function builtin( $key, $lang = 'en' ) {
		$c = self::catalog();
		if ( ! isset( $c[ $key ] ) ) {
			return '';
		}
		if ( isset( $c[ $key ][ $lang ] ) ) {
			return $c[ $key ][ $lang ];
		}
		return WPOG_Language::translate( $c[ $key ]['en'], $lang );
	}

	/** Save the texts of one locale; an empty text goes back to the built-in one. */
	public static function save( $locale, $texts ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( (array) $texts as $key => $text ) {
			if ( ! isset( self::catalog()[ $key ] ) || ! is_string( $text ) ) {
				continue;
			}
			$text = WPOG_Label::sanitize( $text );
			if ( '' === $text || self::builtin( $key, WPOG_Language::code( $locale ) ) === $text ) {
				unset( $saved[ $locale ][ $key ] );
			} else {
				$saved[ $locale ][ $key ] = $text;
			}
		}
		update_option( self::OPTION, array_filter( $saved ) );
		do_action( 'wpog_settings_updated', 'texts', $saved );
	}

	/** Site languages: WPML, Polylang, or the WordPress locale. */
	public static function locales() {
		$out = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$out = (array) pll_languages_list( array( 'fields' => 'locale' ) );
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			foreach ( (array) apply_filters( 'wpml_active_languages', null ) as $l ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of WPML.
				$out[] = $l['default_locale'];
			}
		}
		$out[] = get_locale();
		return array_values( array_unique( array_filter( $out ) ) );
	}
}
