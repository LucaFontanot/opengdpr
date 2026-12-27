<?php
/**
 * Access to the plugin options. Defaults and sanitising come from WPOG_Schema.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Settings {

	const DB_VERSION = '2.0.4';

	/** @var array Values merged with defaults, per group, for this request. */
	private static $cache = array();

	/** WordPress stores and returns names with some characters encoded for HTML. Here they are plain text, escaped where they are printed. */
	public static function site_name() {
		return html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
	}

	public static function title( $post ) {
		return wp_strip_all_tags( html_entity_decode( (string) get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) );
	}

	public static function get( $group, $key = null, $fallback = null ) {
		$blog = get_current_blog_id();
		if ( ! isset( self::$cache[ $blog ][ $group ] ) ) {
			$saved = get_option( 'wpog_' . $group, array() );
			self::$cache[ $blog ][ $group ] = self::merge( WPOG_Schema::defaults( $group ), is_array( $saved ) ? $saved : array() );
		}
		$all = self::$cache[ $blog ][ $group ];
		if ( null === $key ) {
			return $all;
		}
		return isset( $all[ $key ] ) ? $all[ $key ] : $fallback;
	}

	/** Merge a partial change into a group, sanitised by the schema. */
	public static function update( $group, $values ) {
		$saved = get_option( 'wpog_' . $group, array() );
		$next  = self::merge( is_array( $saved ) ? $saved : array(), WPOG_Schema::sanitize( $group, $values ) );
		update_option( 'wpog_' . $group, $next );
		self::flush( $group );
		/** Fires after a settings group was saved. */
		do_action( 'wpog_settings_updated', $group, self::get( $group ) );
		return self::get( $group );
	}

	public static function reset( $group ) {
		update_option( 'wpog_' . $group, array() );
		self::flush( $group );
		do_action( 'wpog_settings_updated', $group, self::get( $group ) );
	}

	public static function flush( $group = null ) {
		if ( null === $group ) {
			self::$cache = array();
			return;
		}
		unset( self::$cache[ get_current_blog_id() ][ $group ] );
	}

	/** Recursive merge that replaces lists instead of appending to them. */
	public static function merge( $base, $over ) {
		foreach ( $over as $k => $v ) {
			$nested     = is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) && self::is_map( $base[ $k ] ) && self::is_map( $v );
			$base[ $k ] = $nested ? self::merge( $base[ $k ], $v ) : $v;
		}
		return $base;
	}

	private static function is_map( $a ) {
		return array() !== $a && array_keys( $a ) !== range( 0, count( $a ) - 1 );
	}

	/** Address of a legal page: 'privacy', 'cookie', 'terms', 'withdrawal' or 'requests'. In the language being written, or in another one. */
	public static function page_url( $which, $locale = null ) {
		$locale = $locale ? $locale : WPOG_Languages::current();
		$id     = (int) self::get( 'general', $which . '_page_id', 0 );
		$url    = $id ? WPOG_Languages::page_url( $id, $locale ) : '';
		if ( '' !== $url ) {
			return $url;
		}
		$url = (string) self::get( 'general', $which . '_url', '' );
		if ( '' === $url && 'privacy' === $which ) {
			$id  = (int) get_option( 'wp_page_for_privacy_policy' );
			$url = $id ? WPOG_Languages::page_url( $id, $locale ) : '';
		}
		return (string) apply_filters( 'wpog_page_url', $url, $which, $locale );
	}
}
