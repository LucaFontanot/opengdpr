<?php
/**
 * Visitor-facing texts. Order of preference: the administrator's text for the
 * exact locale, for the language, the built-in translation, then English.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Texts {

	const OPTION = 'liberonda_privacy_texts';

	/** { key: { section, label, en, it } }. For the other languages see Liberonda_Privacy_Language. */
	public static function catalog() {
		static $catalog = null;
		if ( null === $catalog ) {
			$catalog = apply_filters( 'liberonda_privacy_texts_catalog', require LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/i18n/texts.php' );
		}
		return $catalog;
	}

	public static function get( $key, $locale = null ) {
		$locale = $locale ? $locale : Liberonda_Privacy_Languages::current();
		$lang   = Liberonda_Privacy_Language::code( $locale );
		$saved  = get_option( self::OPTION, array() );
		if ( ! empty( $saved[ $locale ][ $key ] ) ) {
			return $saved[ $locale ][ $key ];
		}
		foreach ( is_array( $saved ) ? $saved : array() as $loc => $texts ) {
			if ( Liberonda_Privacy_Language::code( $loc ) === $lang && ! empty( $texts[ $key ] ) ) {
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
		return Liberonda_Privacy_Language::translate( $c[ $key ]['en'], $lang );
	}

	/** Save the texts of one locale; an empty text goes back to the built-in one. */
	public static function save( $locale, $texts ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( (array) $texts as $key => $text ) {
			if ( ! isset( self::catalog()[ $key ] ) || ! is_string( $text ) ) {
				continue;
			}
			$text = Liberonda_Privacy_Label::sanitize( $text );
			if ( '' === $text || self::builtin( $key, Liberonda_Privacy_Language::code( $locale ) ) === $text ) {
				unset( $saved[ $locale ][ $key ] );
			} else {
				$saved[ $locale ][ $key ] = $text;
			}
		}
		update_option( self::OPTION, array_filter( $saved ) );
		do_action( 'liberonda_privacy_settings_updated', 'texts', $saved );
	}

	/** Locales of the site, the default one first. */
	public static function locales() {
		return Liberonda_Privacy_Languages::locales();
	}
}
