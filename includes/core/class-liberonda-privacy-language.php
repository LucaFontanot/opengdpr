<?php
/**
 * Picks the language of the texts for visitors.
 *
 * Italian and English are written next to each other in the code. The other
 * languages are files in languages/visitors/, for example de.php, which return
 * { English text: translation }; a text with a number has one entry per plural
 * form. Regional variants use the file of their language, and a text without
 * a translation appears in English.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Language {

	const MONTHS = array(
		'gennaio' => 'January', 'febbraio' => 'February', 'marzo' => 'March', 'aprile' => 'April', 'maggio' => 'May', 'giugno' => 'June',
		'luglio' => 'July', 'agosto' => 'August', 'settembre' => 'September', 'ottobre' => 'October', 'novembre' => 'November', 'dicembre' => 'December',
	);

	/** @var array { language: texts } read in this request. */
	private static $texts = array();

	public static function init() {
		add_filter( 'load_textdomain_mofile', array( __CLASS__, 'mofile' ), 10, 2 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'script_file' ), 10, 3 );
	}

	/** 'de' for de_AT, de_CH and de_DE_formal. */
	public static function code( $locale ) {
		return preg_match( '/^([a-z]{2,3})(?![a-z])/i', (string) $locale, $m ) ? strtolower( $m[1] ) : 'en';
	}

	/** The language texts really appear in: English when there are no translations. */
	public static function used( $locale ) {
		$lang = self::code( $locale );
		return in_array( $lang, array( 'it', 'en' ), true ) || self::texts( $lang ) ? $lang : 'en';
	}

	private static function texts( $lang ) {
		if ( ! isset( self::$texts[ $lang ] ) ) {
			$file  = LIBERONDA_PRIVACY_PLUGIN_DIR . 'languages/visitors/' . $lang . '.php';
			$texts = is_readable( $file ) ? require $file : array();
			/** Lets extensions add a language or their own texts: { English text: translation }. */
			self::$texts[ $lang ] = (array) apply_filters( 'liberonda_privacy_visitor_texts', $texts, $lang );
		}
		return self::$texts[ $lang ];
	}

	/** Buttons whose words are set by law, in every language of the EU: { English text: { language: text } }. */
	public static function labels() {
		static $labels = null;
		if ( null === $labels ) {
			$labels = require LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/i18n/labels.php';
		}
		return $labels;
	}

	/** Forget what was read, for example after the filter above was added. */
	public static function flush() {
		self::$texts = array();
	}

	/** An English text in another language, or the text itself. */
	public static function translate( $en, $locale ) {
		$lang  = self::code( $locale );
		$texts = 'en' === $lang ? array() : self::texts( $lang );
		if ( ! empty( $texts[ $en ] ) && is_string( $texts[ $en ] ) ) {
			return $texts[ $en ];
		}
		return isset( self::labels()[ $en ][ $lang ] ) ? self::labels()[ $en ][ $lang ] : $en;
	}

	public static function pick( $it, $en, $locale ) {
		return 'it' === self::code( $locale ) ? $it : self::translate( $en, $locale );
	}

	/** Text with a number: $it and $en are array( one, many ), where {n} is the number. */
	public static function plural( $n, $it, $en, $locale ) {
		return str_replace( '{n}', (int) $n, self::plural_form( $n, $it, $en, $locale ) );
	}

	/** The form that goes with a number, still with its {n}. */
	public static function plural_form( $n, $it, $en, $locale ) {
		$lang  = self::code( $locale );
		$n     = (int) $n;
		$forms = 'it' === $lang ? $it : $en;
		$index = 1 === $n ? 0 : 1;
		$texts = in_array( $lang, array( 'it', 'en' ), true ) ? array() : self::texts( $lang );
		if ( ! empty( $texts[ $en[1] ] ) && is_array( $texts[ $en[1] ] ) ) {
			$forms = $texts[ $en[1] ];
			if ( 'fr' === $lang ) {
				$index = $n > 1 ? 1 : 0;
			} elseif ( 'pl' === $lang && 1 !== $n ) {
				$index = in_array( $n % 10, array( 2, 3, 4 ), true ) && ! in_array( $n % 100, array( 12, 13, 14 ), true ) ? 1 : 2;
			}
		}
		return isset( $forms[ $index ] ) ? $forms[ $index ] : end( $forms );
	}

	/** The same text as { locale: text } for the languages of the site, plus Italian and English. */
	public static function each( $it, $en ) {
		$out = array( 'it_IT' => $it, 'en_US' => $en );
		foreach ( Liberonda_Privacy_Texts::locales() as $locale ) {
			$text = self::translate( $en, $locale );
			if ( 'it' !== self::code( $locale ) && $text !== $en ) {
				$out[ $locale ] = $text;
			}
		}
		return $out;
	}

	/** "25 December 2026" from a date in the time zone of the site. */
	public static function date( DateTimeInterface $date, $locale ) {
		$month = (int) $date->format( 'n' ) - 1;
		$it    = array_keys( self::MONTHS )[ $month ];
		$en    = self::MONTHS[ $it ];
		$day   = $date->format( 'j' );
		return strtr( self::pick( '{day} {month} {year}', '{day} {month} {year}', $locale ), array(
			'{day}'   => '1' === $day && 'fr' === self::code( $locale ) ? '1er' : $day,
			'{month}' => self::pick( $it, $en, $locale ),
			'{year}'  => $date->format( 'Y' ),
		) );
	}

	/* ------------------------------------------ Files of the admin interface */

	/** Our file for a locale, or for another country with the same language; '' if there is none. */
	public static function file( $locale, $ending ) {
		$base = LIBERONDA_PRIVACY_PLUGIN_DIR . 'languages/liberonda-privacy-';
		if ( is_readable( $base . $locale . $ending ) ) {
			return $base . $locale . $ending;
		}
		$same = glob( $base . self::code( $locale ) . '_??' . $ending );
		return $same ? $same[0] : '';
	}

	public static function mofile( $file, $domain ) {
		if ( 'liberonda-privacy' !== $domain || is_readable( $file ) || ! preg_match( '/liberonda-privacy-([A-Za-z_0-9]+)\.mo$/', $file, $m ) ) {
			return $file;
		}
		$other = self::file( $m[1], '.mo' );
		return $other ? $other : $file;
	}

	public static function script_file( $file, $handle, $domain ) {
		if ( 'liberonda-privacy' !== $domain || ( $file && is_readable( $file ) ) ) {
			return $file;
		}
		$other = self::file( determine_locale(), '-' . $handle . '.json' );
		return $other ? $other : $file;
	}
}
