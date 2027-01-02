<?php
/**
 * List of advertising vendors of IAB Europe (Global Vendor List).
 *
 * It is not part of the plugin. The server downloads it when the owner has
 * switched on the signal, and again when the time given by its publisher is
 * over. A visitor never causes a download and never contacts IAB Europe.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_GVL {

	const LIST_URL  = 'https://vendor-list.consensu.org/v3/vendor-list.json';
	const WORDS_URL = 'https://vendor-list.consensu.org/v3/purposes-%s.json';
	const CMPS_URL  = 'https://cmplist.consensu.org/v2/cmp-list.json';

	/** { data, words: { language: data }, version, policy, fetched, until }. Large, so it is not loaded on every page. */
	const OPTION = 'liberonda_privacy_gvl';

	/** A new list comes every week: after this time ours is no longer good enough. */
	const TOO_OLD = 21 * DAY_IN_SECONDS;

	/** Names of the translations that are not the code of the language. */
	const NAMES = array( 'pt' => 'pt-pt', 'nb' => 'no', 'nn' => 'no', 'sr' => 'sr-cyrl' );

	private static $list = null;

	/* --------------------------------------------------------- Download */

	/** @return array|WP_Error { data, seconds for which it may be kept }. */
	private static function download( $url ) {
		$r = wp_safe_remote_get( $url, array( 'timeout' => 25, 'redirection' => 2, 'user-agent' => 'Liberonda Privacy', 'limit_response_size' => 12 * MB_IN_BYTES ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$data = 200 === (int) wp_remote_retrieve_response_code( $r ) ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'liberonda_privacy_gvl_answer', __( 'IAB Europe did not answer as expected. Try again later.', 'liberonda-privacy' ), array( 'status' => 502 ) );
		}
		$keep = preg_match( '/max-age=(\d{1,9})/', (string) wp_remote_retrieve_header( $r, 'cache-control' ), $m ) ? (int) $m[1] : WEEK_IN_SECONDS;
		return array( $data, max( HOUR_IN_SECONDS, min( 4 * WEEK_IN_SECONDS, $keep ) ) );
	}

	/** Take the list again. A damaged or older one never replaces ours. True or WP_Error. */
	public static function refresh() {
		$got = self::download( self::LIST_URL );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		list( $data, $keep ) = $got;
		$old = self::stored();
		if ( ! self::is_valid( $data ) || ( $old && $data['vendorListVersion'] < $old['version'] ) ) {
			return new WP_Error( 'liberonda_privacy_gvl_damaged', __( 'The list of vendors arrived damaged. The last good one stays in use.', 'liberonda-privacy' ), array( 'status' => 502 ) );
		}
		$data['vendors'] = array_filter( $data['vendors'], function ( $v ) {
			return empty( $v['deletedDate'] );
		} );
		$words = array();
		foreach ( self::languages() as $lang ) {
			$got = self::download( sprintf( self::WORDS_URL, isset( self::NAMES[ $lang ] ) ? self::NAMES[ $lang ] : $lang ) );
			if ( ! is_wp_error( $got ) && self::has_words( $got[0] ) ) {
				$words[ $lang ] = $got[0];
			} elseif ( isset( $old['words'][ $lang ] ) ) {
				$words[ $lang ] = $old['words'][ $lang ];
			}
		}
		update_option( self::OPTION, array(
			'data'    => self::squeeze( $data ),
			'words'   => $words,
			'version' => $data['vendorListVersion'],
			'policy'  => $data['tcfPolicyVersion'],
			'fetched' => time(),
			'until'   => time() + $keep,
		), false );
		self::$list = null;
		return true;
	}

	/** Languages of the site, without English, which is in the list itself. */
	private static function languages() {
		$codes = array_map( array( 'Liberonda_Privacy_Language', 'code' ), array_merge( Liberonda_Privacy_Texts::locales(), array( Liberonda_Privacy_Languages::owner() ) ) );
		return array_values( array_diff( array_unique( $codes ), array( 'en' ) ) );
	}

	public static function forget() {
		update_option( self::OPTION, array(), false );
		self::$list = null;
	}

	/** About a megabyte of text, which shrinks to a fifth. */
	private static function squeeze( $data ) {
		$json = wp_json_encode( $data );
		return function_exists( 'gzcompress' ) ? 'z' . base64_encode( gzcompress( $json, 6 ) ) : $json; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- compressed data is not text.
	}

	private static function stretch( $text ) {
		return json_decode( 'z' === substr( $text, 0, 1 ) ? (string) gzuncompress( base64_decode( substr( $text, 1 ) ) ) : $text, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- see squeeze().
	}

	/* ------------------------------------------------------- Validation */

	public static function is_valid( $d ) {
		if ( ! is_array( $d ) || 3 !== ( isset( $d['gvlSpecificationVersion'] ) ? $d['gvlSpecificationVersion'] : 0 ) || ! self::has_words( $d ) || empty( $d['vendors'] ) || ! is_array( $d['vendors'] ) ) {
			return false;
		}
		foreach ( array( 'vendorListVersion', 'tcfPolicyVersion' ) as $key ) {
			if ( ! isset( $d[ $key ] ) || ! is_int( $d[ $key ] ) || $d[ $key ] < 1 || $d[ $key ] > 4095 ) {
				return false;
			}
		}
		foreach ( $d['vendors'] as $id => $v ) {
			if ( ! is_array( $v ) || ! isset( $v['id'], $v['name'] ) || (int) $id !== $v['id'] || $v['id'] < 1 || $v['id'] > 65535 || ! is_string( $v['name'] ) ) {
				return false;
			}
			foreach ( array( 'purposes', 'legIntPurposes', 'specialPurposes', 'features', 'specialFeatures' ) as $key ) {
				if ( ! isset( $v[ $key ] ) || ! is_array( $v[ $key ] ) || $v[ $key ] !== array_filter( $v[ $key ], 'is_int' ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/** Names and descriptions of purposes and features. */
	private static function has_words( $d ) {
		foreach ( array( 'purposes', 'specialPurposes', 'features', 'specialFeatures', 'dataCategories' ) as $group ) {
			if ( ! is_array( $d ) || empty( $d[ $group ] ) || ! is_array( $d[ $group ] ) ) {
				return false;
			}
			foreach ( $d[ $group ] as $row ) {
				if ( ! isset( $row['id'], $row['name'], $row['description'] ) || ! is_int( $row['id'] ) || ! is_string( $row['name'] ) || ! is_string( $row['description'] ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/* ---------------------------------------------------------- Reading */

	/** What is stored, without unpacking the list; array() when there is none. */
	public static function stored() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) && isset( $all['data'], $all['version'], $all['policy'], $all['fetched'], $all['until'] ) ? $all : array();
	}

	public static function all() {
		if ( null === self::$list ) {
			$stored     = self::stored();
			$list       = $stored ? self::stretch( $stored['data'] ) : null;
			self::$list = is_array( $list ) ? $list : array();
		}
		return self::$list;
	}

	/** Vendors of the list among these numbers, in order. */
	public static function vendors( $ids ) {
		$all  = self::all();
		$list = $all ? array_intersect_key( $all['vendors'], array_flip( array_map( 'absint', $ids ) ) ) : array();
		ksort( $list );
		return $list;
	}

	/** Mark of what the visitor is asked. It changes with a vendor, a purpose, a legal basis or the policies, and then people are asked again. */
	public static function mark( $vendors ) {
		$stored = self::stored();
		$rows   = array();
		foreach ( $vendors as $v ) {
			$rows[] = array( $v['id'], $v['purposes'], $v['legIntPurposes'], $v['specialFeatures'], $v['specialPurposes'], $v['features'] );
		}
		return substr( md5( wp_json_encode( array( $stored ? $stored['policy'] : 0, $rows ) ) ), 0, 16 );
	}

	/** The list as the window needs it: only the chosen vendors, in one language. */
	public static function reduced( $ids, $lang ) {
		$all    = self::all();
		$stored = self::stored();
		if ( ! $all ) {
			return null;
		}
		$words   = isset( $stored['words'][ $lang ] ) ? $stored['words'][ $lang ] : $all;
		$out     = array( 'version' => $stored['version'], 'policy' => $stored['policy'], 'lang' => $words === $all ? 'en' : $lang, 'vendors' => array() );
		foreach ( array( 'purposes', 'specialPurposes', 'features', 'specialFeatures', 'dataCategories' ) as $group ) {
			$out[ $group ] = array_map( function ( $row ) {
				return array(
					'id'       => $row['id'],
					'name'     => $row['name'],
					'text'     => $row['description'],
					'examples' => isset( $row['illustrations'] ) ? array_values( array_filter( (array) $row['illustrations'], 'is_string' ) ) : array(),
				);
			}, array_values( $words[ $group ] ) );
		}
		$out['about_features'] = isset( $words['standardTexts']['features'] ) && is_string( $words['standardTexts']['features'] ) ? $words['standardTexts']['features'] : '';
		foreach ( self::vendors( $ids ) as $v ) {
			$out['vendors'][] = self::vendor( $v, $out['lang'] );
		}
		return $out;
	}

	private static function vendor( $v, $lang ) {
		$urls = array();
		foreach ( isset( $v['urls'] ) ? (array) $v['urls'] : array() as $u ) {
			if ( isset( $u['langId'] ) && ( ! $urls || $lang === $u['langId'] || ( 'en' === $u['langId'] && $lang !== $urls['langId'] ) ) ) {
				$urls = $u;
			}
		}
		$url  = function ( $value ) {
			return is_string( $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
		};
		$kept = isset( $v['dataRetention'] ) ? (array) $v['dataRetention'] : array();
		$days = array();
		foreach ( array( 'purposes', 'specialPurposes' ) as $group ) {
			$days[ $group ] = (object) array_map( 'absint', isset( $kept[ $group ] ) ? (array) $kept[ $group ] : array() );
		}
		return array(
			'id'              => $v['id'],
			'name'            => $v['name'],
			'purposes'        => $v['purposes'],
			// These purposes can never rest on a legitimate interest.
			'interests'       => array_values( array_diff( $v['legIntPurposes'], array( 1, 3, 4, 5, 6 ) ) ),
			'specialPurposes' => $v['specialPurposes'],
			'features'        => $v['features'],
			'specialFeatures' => $v['specialFeatures'],
			'data'            => isset( $v['dataDeclaration'] ) ? array_values( array_map( 'absint', (array) $v['dataDeclaration'] ) ) : array(),
			'kept'            => array( 'days' => isset( $kept['stdRetention'] ) ? absint( $kept['stdRetention'] ) : null ) + $days,
			'cookies'         => ! empty( $v['usesCookies'] ),
			'seconds'         => isset( $v['cookieMaxAgeSeconds'] ) ? (int) $v['cookieMaxAgeSeconds'] : 0,
			'renews'          => ! empty( $v['cookieRefresh'] ),
			'storage'         => ! empty( $v['usesNonCookieAccess'] ),
			'privacy'         => $url( isset( $urls['privacy'] ) ? $urls['privacy'] : '' ),
			'claim'           => $url( isset( $urls['legIntClaim'] ) ? $urls['legIntClaim'] : '' ),
			'details'         => $url( isset( $v['deviceStorageDisclosureUrl'] ) ? $v['deviceStorageDisclosureUrl'] : '' ),
		);
	}

	/* ------------------------------------------------- Consent platforms */

	/** Name of a registered consent platform, or WP_Error when the number is not in the public list. */
	public static function platform( $id ) {
		$got = self::download( self::CMPS_URL );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$cmp = isset( $got[0]['cmps'][ $id ] ) ? $got[0]['cmps'][ $id ] : null;
		if ( ! is_array( $cmp ) || ! isset( $cmp['id'], $cmp['name'] ) || (int) $cmp['id'] !== (int) $id || ! is_string( $cmp['name'] ) || ! empty( $cmp['deletedDate'] ) ) {
			return new WP_Error( 'liberonda_privacy_cmp_unknown', __( 'This number is not in the public list of registered consent platforms of IAB Europe.', 'liberonda-privacy' ), array( 'status' => 400, 'fields' => array( 'cmp_id' => __( 'Not in the public list of IAB Europe.', 'liberonda-privacy' ) ) ) );
		}
		return sanitize_text_field( $cmp['name'] );
	}
}
