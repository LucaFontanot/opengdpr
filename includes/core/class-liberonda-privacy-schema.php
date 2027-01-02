<?php
/**
 * Declarative description of every settings group.
 *
 * One place defines the type, default and limits of each value. The settings
 * wrapper reads defaults from it, the REST API sanitises with it and the admin
 * app receives it to build its controls.
 *
 * Field: array( type, default, extra ) where type is one of
 * bool, int, enum, color, text, textarea, url, email, key, css, id, order,
 * list (of text), group (nested fields) and any (sanitised by its own class).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Schema {

	const CATEGORIES = array( 'necessary', 'functional', 'analytics', 'marketing' );

	public static function groups() {
		static $groups = null;
		if ( null !== $groups ) {
			return $groups;
		}

		$palette = function ( $c ) {
			return array(
				'surface'       => array( 'color', $c[0] ),
				'text'          => array( 'color', $c[1] ),
				'muted'         => array( 'color', $c[2] ),
				'border'        => array( 'color', $c[3] ),
				'link'          => array( 'color', $c[4] ),
				'button'        => array( 'color', $c[5] ),
				'button_text'   => array( 'color', $c[6] ),
				'button2'       => array( 'color', $c[7] ),
				'button2_text'  => array( 'color', $c[8] ),
				'toggle_on'     => array( 'color', $c[9] ),
				'toggle_off'    => array( 'color', $c[10] ),
				'overlay'       => array( 'color', $c[11] ),
			);
		};

		$groups = array(
			'general'  => array(
				'enabled'            => array( 'bool', 1 ),
				'consent_duration'   => array( 'int', 184, array( 'min' => 184, 'max' => 395 ) ),
				'policy_version'     => array( 'version', '1.0' ),
				'privacy_page_id'    => array( 'id', 0 ),
				'privacy_url'        => array( 'url', '' ),
				'cookie_page_id'     => array( 'id', 0 ),
				'cookie_url'         => array( 'url', '' ),
				'terms_page_id'      => array( 'id', 0 ),
				'terms_url'          => array( 'url', '' ),
				'withdrawal_page_id' => array( 'id', 0 ),
				'requests_page_id'   => array( 'id', 0 ),
				'log_enabled'        => array( 'bool', 1 ),
				'log_retention_days' => array( 'int', 365, array( 'min' => 0, 'max' => 3650 ) ),
				'records_retention_days' => array( 'int', 1825, array( 'min' => 0, 'max' => 7300 ) ),
				'reload_on_change'   => array( 'bool', 0 ),
				'blocking'           => array( 'bool', 1 ),
				'placeholders'       => array( 'bool', 1 ),
				'consent_mode'       => array( 'bool', 1 ),
				'consent_mode_advanced' => array( 'bool', 0 ),
				'wp_consent_api'     => array( 'bool', 1 ),
				'respect_gpc'        => array( 'bool', 1 ),
				'hide_for_bots'      => array( 'bool', 1 ),
				'excluded_pages'     => array( 'list', array() ),
				'hidden_roles'       => array( 'list', array() ),
				'count_notices'      => array( 'bool', 1 ),
				'scan_weekly'        => array( 'bool', 1 ),
				'server_cookies'     => array( 'bool', 0 ),
				'persistent_notice'  => array( 'bool', 0 ),
				'detections'         => array( 'bool', 1 ),
				'footer_links'       => array( 'bool', 0 ),
				'advanced'           => array( 'bool', 0 ),
				'delete_on_uninstall' => array( 'bool', 0 ),
			),
			'design'   => array(
				'scheme'      => array( 'enum', 'light', array( 'light', 'dark', 'auto' ) ),
				'colors'      => array( 'group', $palette( array( '#ffffff', '#1c2333', '#5b6478', '#d9dee8', '#2348c7', '#1c2333', '#ffffff', '#eef1f7', '#1c2333', '#1f7a4d', '#a9b1c2', '#1c233399' ) ) ),
				'colors_dark' => array( 'group', $palette( array( '#171c28', '#f2f4f9', '#a7b0c3', '#343c4f', '#9db4ff', '#f2f4f9', '#171c28', '#2a3142', '#f2f4f9', '#4cc38a', '#59627a', '#00000099' ) ) ),
				'type'        => array( 'group', array(
					'family'       => array( 'enum', 'inherit', array( 'inherit', 'system', 'serif', 'rounded', 'custom' ) ),
					'custom'       => array( 'text', '' ),
					'size'         => array( 'int', 15, array( 'min' => 12, 'max' => 22 ) ),
					'title_size'   => array( 'int', 19, array( 'min' => 14, 'max' => 36 ) ),
					'title_weight' => array( 'enum', '600', array( '400', '500', '600', '700', '800' ) ),
				) ),
				'shape'       => array( 'group', array(
					'radius'        => array( 'int', 14, array( 'min' => 0, 'max' => 40 ) ),
					'button_radius' => array( 'int', 8, array( 'min' => 0, 'max' => 40 ) ),
					'border'        => array( 'int', 1, array( 'min' => 0, 'max' => 6 ) ),
					'shadow'        => array( 'enum', 'soft', array( 'none', 'soft', 'strong', 'hard' ) ),
					'spacing'       => array( 'enum', 'regular', array( 'compact', 'regular', 'roomy' ) ),
				) ),
				'banner'      => array( 'group', array(
					'layout'        => array( 'enum', 'box', array( 'bar', 'box', 'modal' ) ),
					'position'      => array( 'enum', 'bottom-left', array( 'top', 'bottom', 'bottom-left', 'bottom-right', 'top-left', 'top-right', 'center' ) ),
					'width'         => array( 'int', 440, array( 'min' => 280, 'max' => 1400 ) ),
					'offset'        => array( 'int', 20, array( 'min' => 0, 'max' => 80 ) ),
					'align'         => array( 'enum', 'left', array( 'left', 'center' ) ),
					'animation'     => array( 'enum', 'slide', array( 'none', 'fade', 'slide', 'scale' ) ),
					'overlay'       => array( 'bool', 0 ),
					'blur'          => array( 'bool', 0 ),
					'logo'          => array( 'url', '' ),
					'logo_width'    => array( 'int', 96, array( 'min' => 24, 'max' => 320 ) ),
					'show_title'    => array( 'bool', 1 ),
					'show_close'    => array( 'bool', 1 ),
					'show_categories' => array( 'bool', 0 ),
					'buttons'       => array( 'enum', 'inline', array( 'inline', 'stack', 'grid' ) ),
					'button_order'  => array( 'order', array( 'accept', 'reject', 'customize' ) ),
					'customize_as'  => array( 'enum', 'button', array( 'button', 'link' ) ),
					'links'         => array( 'order', array( 'cookie', 'privacy' ), array( 'cookie', 'privacy', 'terms' ) ),
				) ),
				'preferences' => array( 'group', array(
					'layout'        => array( 'enum', 'modal', array( 'modal', 'drawer-left', 'drawer-right', 'sheet' ) ),
					'width'         => array( 'int', 640, array( 'min' => 320, 'max' => 1200 ) ),
					'show_services' => array( 'bool', 1 ),
					'show_cookies'  => array( 'bool', 1 ),
					'toggle'        => array( 'enum', 'switch', array( 'switch', 'checkbox' ) ),
					'order'         => array( 'order', self::CATEGORIES ),
				) ),
				'launcher'    => array( 'group', array(
					'style'    => array( 'enum', 'icon', array( 'icon', 'text', 'icon_text', 'hidden' ) ),
					'icon'     => array( 'enum', 'cookie', array( 'cookie', 'shield', 'sliders', 'lock', 'fingerprint' ) ),
					'position' => array( 'enum', 'bottom-left', array( 'bottom-left', 'bottom-right', 'middle-left', 'middle-right' ) ),
					'size'     => array( 'int', 46, array( 'min' => 32, 'max' => 80 ) ),
					'offset_x' => array( 'int', 18, array( 'min' => 0, 'max' => 200 ) ),
					'offset_y' => array( 'int', 18, array( 'min' => 0, 'max' => 300 ) ),
				) ),
				'checkbox'    => array( 'group', array(
					'style'  => array( 'enum', 'theme', array( 'theme', 'plugin' ) ),
					'box'    => array( 'enum', 'none', array( 'none', 'outline', 'filled' ) ),
					'size'   => array( 'int', 18, array( 'min' => 14, 'max' => 32 ) ),
					'gap'    => array( 'int', 10, array( 'min' => 0, 'max' => 40 ) ),
					'font'   => array( 'int', 0, array( 'min' => 0, 'max' => 24 ) ),
				) ),
				'custom_css'  => array( 'css', '' ),
			),
			'profile'  => array(
				'country'         => array( 'text', 'IT' ),
				'language'        => array( 'text', '' ),
				'entity'          => array( 'enum', 'company', array( 'company', 'sole', 'professional', 'association', 'public', 'person' ) ),
				'company'         => array( 'text', '' ),
				'legal_rep'       => array( 'text', '' ),
				'address'         => array( 'text', '' ),
				'postcode'        => array( 'text', '' ),
				'city'            => array( 'text', '' ),
				'province'        => array( 'text', '' ),
				'vat'             => array( 'text', '' ),
				'tax_code'        => array( 'text', '' ),
				'register'        => array( 'text', '' ),
				'share_capital'   => array( 'text', '' ),
				'email'           => array( 'email', '' ),
				'pec'             => array( 'email', '' ),
				'phone'           => array( 'text', '' ),
				'has_dpo'         => array( 'bool', 0 ),
				'dpo_name'        => array( 'text', '' ),
				'dpo_email'       => array( 'email', '' ),
				'eu_rep'          => array( 'text', '' ),
				'hosting_name'    => array( 'text', '' ),
				'hosting_country' => array( 'text', '' ),
				'activities'      => array( 'list', array() ),
				'data_types'      => array( 'list', array() ),
				'recipients'      => array( 'list', array() ),
				'retention'       => array( 'any', array() ),
				'minors'          => array( 'enum', 'no', array( 'no', 'yes', 'only_adults' ) ),
				'min_age'         => array( 'int', 14, array( 'min' => 0, 'max' => 21 ) ),
				'special_data'    => array( 'bool', 0 ),
				'profiling'       => array( 'bool', 0 ),
				'automated'       => array( 'bool', 0 ),
				'ai_features'     => array( 'bool', 0 ),
				'soft_optin'      => array( 'bool', 0 ),
				'sells'           => array( 'list', array() ),
				'sells_to'        => array( 'enum', 'consumers', array( 'consumers', 'business', 'both' ) ),
				'ships_to'        => array( 'list', array() ),
				'delivery_days'   => array( 'int', 5, array( 'min' => 0, 'max' => 120 ) ),
				'returns_days'    => array( 'int', 14, array( 'min' => 14, 'max' => 365 ) ),
				'returns_paid_by' => array( 'enum', 'customer', array( 'customer', 'seller' ) ),
				'returns_address' => array( 'textarea', '' ),
				'withdrawal_exceptions' => array( 'list', array() ),
				'extra_privacy'   => array( 'textarea', '' ),
				'extra_cookie'    => array( 'textarea', '' ),
				'extra_terms'     => array( 'textarea', '' ),
			),
			'setup'    => array(
				'status'       => array( 'enum', 'new', array( 'new', 'started', 'done' ) ),
				'step'         => array( 'key', '' ),
				'completed_at' => array( 'text', '' ),
				'last_scan'    => array( 'text', '' ),
			),
		);

		/** Lets extensions add fields to a settings group. */
		$groups = apply_filters( 'liberonda_privacy_schema', $groups );
		return $groups;
	}

	public static function defaults( $group ) {
		$groups = self::groups();
		return isset( $groups[ $group ] ) ? self::field_defaults( $groups[ $group ] ) : array();
	}

	private static function field_defaults( $fields ) {
		$out = array();
		foreach ( $fields as $key => $f ) {
			$out[ $key ] = 'group' === $f[0] ? self::field_defaults( $f[1] ) : $f[1];
		}
		return $out;
	}

	/**
	 * Sanitise a partial or complete group. Unknown keys are dropped; keys that
	 * are absent stay absent, so callers can merge partial updates.
	 */
	public static function sanitize( $group, $in ) {
		$groups = self::groups();
		return isset( $groups[ $group ] ) && is_array( $in ) ? self::sanitize_fields( $groups[ $group ], $in ) : array();
	}

	private static function sanitize_fields( $fields, $in ) {
		$out = array();
		foreach ( $fields as $key => $f ) {
			if ( array_key_exists( $key, $in ) ) {
				$out[ $key ] = 'group' === $f[0]
					? self::sanitize_fields( $f[1], (array) $in[ $key ] )
					: self::value( $f, $in[ $key ] );
			}
		}
		return $out;
	}

	private static function value( $f, $v ) {
		$extra = isset( $f[2] ) ? $f[2] : array();
		if ( is_array( $v ) !== in_array( $f[0], array( 'list', 'order', 'any' ), true ) ) {
			return $f[1];
		}
		switch ( $f[0] ) {
			case 'bool':
				return empty( $v ) || 'false' === $v ? 0 : 1;
			case 'int':
				return max( $extra['min'], min( $extra['max'], (int) $v ) );
			case 'id':
				return absint( $v );
			case 'enum':
				return in_array( (string) $v, $extra, true ) ? (string) $v : $f[1];
			case 'color':
				return self::color( $v, $f[1] );
			case 'url':
				return esc_url_raw( trim( $v ) );
			case 'email':
				return sanitize_email( $v );
			case 'key':
				return sanitize_key( $v );
			case 'version':
				// Travels in the visitor's cookie, so plain characters only.
				$v = substr( trim( preg_replace( '/[^A-Za-z0-9_.\-]+/', '-', remove_accents( (string) $v ) ), '-' ), 0, 20 );
				return '' === $v ? $f[1] : $v;
			case 'textarea':
				return sanitize_textarea_field( $v );
			case 'css':
				// No tag can close the <style> element this ends up in.
				return trim( str_replace( '<', '', (string) $v ) );
			case 'list':
				return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_filter( $v, 'is_scalar' ) ), 'strlen' ) ) );
			case 'order':
				$allowed = $extra ? $extra : $f[1];
				$out     = array_values( array_unique( array_intersect( array_filter( $v, 'is_string' ), $allowed ) ) );
				// Without an explicit allowed list every default item must stay.
				return $extra ? $out : array_values( array_unique( array_merge( $out, $f[1] ) ) );
			case 'any':
				return map_deep( $v, 'sanitize_text_field' );
			default:
				return sanitize_text_field( $v );
		}
	}

	/** Accepts #rgb, #rrggbb and #rrggbbaa. */
	public static function color( $v, $default = '' ) {
		$v = strtolower( trim( (string) $v ) );
		return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/', $v ) ? $v : $default;
	}
}
