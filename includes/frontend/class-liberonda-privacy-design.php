<?php
/**
 * Turns the design settings into CSS custom properties, and offers presets.
 *
 * tokens() is the only description of how a setting becomes a property. The
 * live preview receives the same table, so both produce the same CSS.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Design {

	/** Colours of a palette that also become custom properties, name for name. */
	private static function palette_keys() {
		return array_keys( Liberonda_Privacy_Schema::defaults( 'design' )['colors'] );
	}

	/**
	 * { property: [ path, unit | { value: css } ] }. A value that maps to ''
	 * leaves the property unset, so the stylesheet's own fallback applies.
	 */
	public static function tokens() {
		return array(
			'font'          => array( 'type.family', array(
				'inherit' => '',
				'system'  => 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
				'serif'   => '"Iowan Old Style","Palatino Linotype",Palatino,"Book Antiqua",Georgia,serif',
				'rounded' => 'ui-rounded,"SF Pro Rounded","Hiragino Maru Gothic ProN",Quicksand,Nunito,"Arial Rounded MT Bold",system-ui,sans-serif',
				'custom'  => '@type.custom',
			) ),
			'size'          => array( 'type.size', 'px' ),
			'title-size'    => array( 'type.title_size', 'px' ),
			'title-weight'  => array( 'type.title_weight', '' ),
			'radius'        => array( 'shape.radius', 'px' ),
			'button-radius' => array( 'shape.button_radius', 'px' ),
			'border-width'  => array( 'shape.border', 'px' ),
			'shadow'        => array( 'shape.shadow', array(
				'none'   => 'none',
				'soft'   => '0 1px 2px #0f172a14,0 12px 32px -8px #0f172a33',
				'strong' => '0 2px 6px #0f172a26,0 28px 64px -12px #0f172a73',
				'hard'   => '6px 6px 0 var(--lbp-text)',
			) ),
			'space'         => array( 'shape.spacing', array( 'compact' => '15px', 'regular' => '22px', 'roomy' => '32px' ) ),
			'width'         => array( 'banner.width', 'px' ),
			'offset'        => array( 'banner.offset', 'px' ),
			'logo-width'    => array( 'banner.logo_width', 'px' ),
			'prefs-width'   => array( 'preferences.width', 'px' ),
			'launcher-size' => array( 'launcher.size', 'px' ),
			'launcher-x'    => array( 'launcher.offset_x', 'px' ),
			'launcher-y'    => array( 'launcher.offset_y', 'px' ),
			'check-size'    => array( 'checkbox.size', 'px' ),
			'check-gap'     => array( 'checkbox.gap', 'px' ),
			'check-font'    => array( 'checkbox.font', 'px?' ),
		);
	}

	/** The custom properties for a design (default: the saved one) as a stylesheet. */
	public static function css( $design = null ) {
		$d    = Liberonda_Privacy_Settings::merge( Liberonda_Privacy_Schema::defaults( 'design' ), null === $design ? Liberonda_Privacy_Settings::get( 'design' ) : Liberonda_Privacy_Schema::sanitize( 'design', $design ) );
		$rest = '';
		foreach ( self::tokens() as $name => $t ) {
			list( $group, $key ) = explode( '.', $t[0] );
			$v                   = $d[ $group ][ $key ];
			if ( is_array( $t[1] ) ) {
				$v = isset( $t[1][ $v ] ) ? $t[1][ $v ] : '';
				$v = '@type.custom' === $v ? self::font_stack( $d['type']['custom'] ) : $v;
			} elseif ( 'px?' === $t[1] ) {
				$v = $v ? $v . 'px' : '';
			} else {
				$v .= $t[1];
			}
			if ( '' !== $v ) {
				$rest .= '--lbp-' . $name . ':' . $v . ';';
			}
		}
		$light = self::palette_css( $d['colors'], 'light' );
		$dark  = self::palette_css( $d['colors_dark'], 'dark' );
		$css   = ':root{' . ( 'dark' === $d['scheme'] ? $dark : $light ) . $rest . '}';
		if ( 'auto' === $d['scheme'] ) {
			$css .= '@media (prefers-color-scheme:dark){:root{' . $dark . '}}';
		}
		return $css;
	}

	private static function palette_css( $colors, $scheme ) {
		$css = '--lbp-scheme:' . $scheme . ';';
		foreach ( self::palette_keys() as $key ) {
			$css .= '--lbp-' . str_replace( '_', '-', $key ) . ':' . $colors[ $key ] . ';';
		}
		return $css;
	}

	/** Keep only what a font-family list can contain. */
	private static function font_stack( $v ) {
		return trim( preg_replace( '/[^\p{L}\p{N} ,"\'\-_]/u', '', (string) $v ) );
	}

	/** Add the properties and the administrator's CSS to an enqueued stylesheet. */
	public static function attach( $handle ) {
		static $done = false;
		if ( ! $done ) {
			$done = true;
			wp_register_style( 'liberonda_privacy_design', false, array(), LIBERONDA_PRIVACY_VERSION );
			wp_add_inline_style( 'liberonda_privacy_design', self::css() . self::custom_css() );
		}
		$style = wp_styles()->query( $handle );
		if ( $style && 'liberonda_privacy_design' !== $handle && ! in_array( 'liberonda_privacy_design', $style->deps, true ) ) {
			$style->deps[] = 'liberonda_privacy_design';
		}
		if ( 'liberonda_privacy_forms' === $handle ) {
			Liberonda_Privacy_Public::form_data();
		}
	}

	public static function custom_css() {
		// Also sanitised on save; repeated because the option may have been written elsewhere.
		return str_replace( '<', '', (string) Liberonda_Privacy_Settings::get( 'design', 'custom_css' ) );
	}

	/* ---------- Presets ---------- */

	/**
	 * Ready-made designs: list of { id, name, description, design }. A design
	 * holds every group except the logo and the custom CSS, which are the
	 * site's own and must survive a change of preset.
	 */
	public static function presets() {
		$out = array(
			self::theme_preset(),
			self::preset(
				'harbour', __( 'Harbour', 'liberonda-privacy' ), __( 'A calm card in the corner. Fits almost any site.', 'liberonda-privacy' ),
				array( '#ffffff', '#1c2333', '#5b6478', '#d9dee8', '#2348c7', '#1c2333', '#ffffff', '#eef1f7', '#1c2333', '#1f7a4d', '#8791a7', '#1c233399' ),
				array( '#171c28', '#f2f4f9', '#a7b0c3', '#343c4f', '#9db4ff', '#f2f4f9', '#171c28', '#2a3142', '#f2f4f9', '#4cc38a', '#7a849c', '#00000099' ),
				array()
			),
			self::preset(
				'ledger', __( 'Ledger', 'liberonda-privacy' ), __( 'A sober full-width strip with serif type, for publishers and studios.', 'liberonda-privacy' ),
				array( '#fbfbf9', '#20211f', '#5d605a', '#20211f', '#7a1f2b', '#7a1f2b', '#ffffff', '#e9e9e3', '#20211f', '#7a1f2b', '#85887f', '#20211f99' ),
				array( '#1d1e1b', '#f0efe8', '#b3b4aa', '#5d5f56', '#f0a3ac', '#f0a3ac', '#2a0b10', '#33352f', '#f0efe8', '#f0a3ac', '#85887f', '#00000099' ),
				array(
					'type'        => array( 'family' => 'serif', 'size' => 16, 'title_size' => 21, 'title_weight' => '400' ),
					'shape'       => array( 'radius' => 0, 'button_radius' => 0, 'border' => 1, 'shadow' => 'none' ),
					'banner'      => array( 'layout' => 'bar', 'position' => 'bottom', 'width' => 1180, 'offset' => 0, 'customize_as' => 'link', 'animation' => 'fade' ),
					'preferences' => array( 'layout' => 'drawer-right', 'width' => 520 ),
					'launcher'    => array( 'style' => 'text', 'position' => 'bottom-right' ),
				)
			),
			self::preset(
				'night-shift', __( 'Night shift', 'liberonda-privacy' ), __( 'A dark window in the centre over a blurred page.', 'liberonda-privacy' ),
				array( '#1a1630', '#f4f1ff', '#b7aedb', '#3b3363', '#c3b1ff', '#c3b1ff', '#1a1630', '#2d2650', '#f4f1ff', '#7be0c3', '#8279ab', '#0b0818b3' ),
				array( '#1a1630', '#f4f1ff', '#b7aedb', '#3b3363', '#c3b1ff', '#c3b1ff', '#1a1630', '#2d2650', '#f4f1ff', '#7be0c3', '#8279ab', '#0b0818b3' ),
				array(
					'type'        => array( 'family' => 'system', 'title_size' => 24, 'title_weight' => '700' ),
					'shape'       => array( 'radius' => 22, 'button_radius' => 12, 'shadow' => 'strong', 'spacing' => 'roomy' ),
					'banner'      => array( 'layout' => 'modal', 'position' => 'center', 'width' => 560, 'overlay' => 1, 'blur' => 1, 'animation' => 'scale' ),
					'launcher'    => array( 'icon' => 'shield', 'position' => 'bottom-right' ),
				)
			),
			self::preset(
				'poster', __( 'Poster', 'liberonda-privacy' ), __( 'Thick outlines, a flat colour and a hard shadow. Impossible to miss.', 'liberonda-privacy' ),
				array( '#ffd84d', '#17130a', '#4a3f1c', '#17130a', '#17130a', '#17130a', '#ffffff', '#ffffff', '#17130a', '#17130a', '#7d6a1f', '#17130a99' ),
				array( '#26210f', '#ffe27a', '#d8c37a', '#ffe27a', '#ffe27a', '#ffd84d', '#17130a', '#40381c', '#ffe27a', '#ffd84d', '#9c8b4c', '#000000a6' ),
				array(
					'type'        => array( 'family' => 'system', 'size' => 16, 'title_size' => 26, 'title_weight' => '800' ),
					'shape'       => array( 'radius' => 0, 'button_radius' => 0, 'border' => 3, 'shadow' => 'hard' ),
					'banner'      => array( 'position' => 'bottom-right', 'width' => 460, 'offset' => 28, 'buttons' => 'grid' ),
					'preferences' => array( 'toggle' => 'checkbox' ),
					'launcher'    => array( 'style' => 'icon_text', 'icon' => 'sliders', 'position' => 'bottom-right' ),
				)
			),
			self::preset(
				'pebble', __( 'Pebble', 'liberonda-privacy' ), __( 'Round shapes and soft colour, for shops, schools and families.', 'liberonda-privacy' ),
				array( '#fdf3f6', '#46202f', '#7d4f60', '#f0cfd9', '#a01f55', '#a01f55', '#ffffff', '#f8dde5', '#46202f', '#a01f55', '#a5798a', '#46202f8c' ),
				array( '#33172a', '#ffe9f0', '#dcadc0', '#5b3049', '#ffb0ca', '#ffb0ca', '#3b0f22', '#4d2740', '#ffe9f0', '#ffb0ca', '#a57990', '#0000008c' ),
				array(
					'type'        => array( 'family' => 'rounded', 'size' => 16, 'title_size' => 21, 'title_weight' => '700' ),
					'shape'       => array( 'radius' => 30, 'button_radius' => 40, 'border' => 0 ),
					'banner'      => array( 'position' => 'bottom-right', 'width' => 420, 'align' => 'center', 'buttons' => 'grid', 'animation' => 'scale' ),
					'preferences' => array( 'layout' => 'sheet' ),
					'launcher'    => array( 'size' => 54, 'position' => 'bottom-right' ),
				)
			),
			self::preset(
				'civic', __( 'Civic', 'liberonda-privacy' ), __( 'High contrast at the top of the page, for public bodies and associations.', 'liberonda-privacy' ),
				array( '#0b3b7a', '#ffffff', '#cddcf2', '#4d76ad', '#ffffff', '#ffffff', '#0b3b7a', '#1f529a', '#ffffff', '#ffffff', '#9db8dc', '#06224999' ),
				array( '#0a2a55', '#ffffff', '#c3d4ee', '#41659a', '#ffffff', '#ffffff', '#0a2a55', '#1c4682', '#ffffff', '#ffffff', '#8fabd2', '#00000099' ),
				array(
					'type'        => array( 'family' => 'system', 'size' => 16, 'title_size' => 20, 'title_weight' => '700' ),
					'shape'       => array( 'radius' => 4, 'button_radius' => 4, 'border' => 0, 'shadow' => 'none' ),
					'banner'      => array( 'layout' => 'bar', 'position' => 'top', 'width' => 1140, 'offset' => 0 ),
					'preferences' => array( 'layout' => 'drawer-left', 'width' => 560, 'toggle' => 'checkbox' ),
					'launcher'    => array( 'style' => 'icon_text', 'icon' => 'lock' ),
				)
			),
			self::preset(
				'conservatory', __( 'Conservatory', 'liberonda-privacy' ), __( 'Deep green with a serif title, for food, travel and wellness.', 'liberonda-privacy' ),
				array( '#17382f', '#eef6ec', '#b5cfc0', '#3a5f52', '#cbe7a6', '#cbe7a6', '#17382f', '#25493e', '#eef6ec', '#cbe7a6', '#86a899', '#0b1f1999' ),
				array( '#102821', '#eef6ec', '#abc7b7', '#33554a', '#cbe7a6', '#cbe7a6', '#102821', '#1f4036', '#eef6ec', '#cbe7a6', '#7d9f90', '#00000099' ),
				array(
					'type'        => array( 'family' => 'serif', 'size' => 16, 'title_size' => 25, 'title_weight' => '500' ),
					'shape'       => array( 'radius' => 3, 'button_radius' => 3, 'border' => 0, 'shadow' => 'strong', 'spacing' => 'roomy' ),
					'banner'      => array( 'position' => 'bottom-left', 'width' => 480, 'buttons' => 'stack', 'animation' => 'fade' ),
					'preferences' => array( 'layout' => 'drawer-left', 'width' => 540 ),
					'launcher'    => array( 'icon' => 'cookie' ),
				)
			),
			self::preset(
				'gallery', __( 'Gallery', 'liberonda-privacy' ), __( 'White space, centred text and nothing else, for fashion and portfolios.', 'liberonda-privacy' ),
				array( '#ffffff', '#000000', '#595959', '#e2e2e2', '#000000', '#000000', '#ffffff', '#ffffff', '#000000', '#000000', '#8a8a8a', '#ffffffb8' ),
				array( '#000000', '#ffffff', '#b0b0b0', '#3a3a3a', '#ffffff', '#ffffff', '#000000', '#000000', '#ffffff', '#ffffff', '#8a8a8a', '#000000b8' ),
				array(
					'type'        => array( 'size' => 14, 'title_size' => 28, 'title_weight' => '400' ),
					'shape'       => array( 'radius' => 0, 'button_radius' => 0, 'border' => 1, 'shadow' => 'none', 'spacing' => 'roomy' ),
					'banner'      => array( 'layout' => 'modal', 'position' => 'center', 'width' => 640, 'align' => 'center', 'overlay' => 1, 'customize_as' => 'link', 'animation' => 'fade' ),
					'launcher'    => array( 'style' => 'text', 'position' => 'middle-right' ),
				)
			),
			self::preset(
				'pocket', __( 'Pocket', 'liberonda-privacy' ), __( 'Small and dense, for apps, forums and members’ areas.', 'liberonda-privacy' ),
				array( '#f3f6f7', '#13272e', '#4b626a', '#bccbd0', '#006a80', '#006a80', '#ffffff', '#dfe8ea', '#13272e', '#006a80', '#738c95', '#13272e80' ),
				array( '#13252b', '#e6f1f4', '#9fb8c0', '#2f4850', '#7fd6ea', '#7fd6ea', '#0b2229', '#22393f', '#e6f1f4', '#7fd6ea', '#6f8a93', '#00000099' ),
				array(
					'type'        => array( 'family' => 'system', 'size' => 13, 'title_size' => 15, 'title_weight' => '700' ),
					'shape'       => array( 'radius' => 8, 'button_radius' => 6, 'spacing' => 'compact' ),
					'banner'      => array( 'position' => 'bottom-right', 'width' => 340, 'offset' => 12 ),
					'preferences' => array( 'layout' => 'drawer-right', 'width' => 420 ),
					'launcher'    => array( 'icon' => 'sliders', 'size' => 38, 'position' => 'bottom-right', 'offset_x' => 12, 'offset_y' => 12 ),
				)
			),
		);
		return apply_filters( 'liberonda_privacy_design_presets', $out );
	}

	private static function preset( $id, $name, $description, $light, $dark, $over, $scheme = 'light' ) {
		$base = Liberonda_Privacy_Schema::defaults( 'design' );
		unset( $base['banner']['logo'], $base['banner']['logo_width'], $base['custom_css'] );
		$keys   = self::palette_keys();
		$design = array_merge( $over, array(
			'scheme'      => $scheme,
			'colors'      => array_combine( $keys, $light ),
			'colors_dark' => array_combine( $keys, $dark ),
		) );
		return array(
			'id'          => $id,
			'name'        => $name,
			'description' => $description,
			'design'      => Liberonda_Privacy_Settings::merge( $base, $design ),
		);
	}

	/** Colours and type of the active theme, corrected where they would be unreadable. */
	private static function theme_preset() {
		$styles = wp_get_global_styles( array(), array( 'transforms' => array( 'resolve-variables' ) ) );
		$at     = function ( $path ) use ( $styles ) {
			$v = $styles;
			foreach ( $path as $k ) {
				$v = is_array( $v ) && isset( $v[ $k ] ) ? $v[ $k ] : '';
			}
			return self::hex( $v );
		};
		$surface = $at( array( 'color', 'background' ) );
		$text    = $at( array( 'color', 'text' ) );
		if ( ! $surface ) {
			$surface = self::hex( '#' . ltrim( (string) get_background_color(), '#' ) );
			$surface = $surface ? $surface : '#ffffff';
		}
		$ink  = self::contrast( '#ffffff', $surface ) > self::contrast( '#111111', $surface ) ? '#ffffff' : '#111111';
		$text = $text && self::contrast( $text, $surface ) >= 4.5 ? $text : $ink;

		$button = $at( array( 'elements', 'button', 'color', 'background' ) );
		$button = $button ? $button : self::hex( get_theme_mod( 'storefront_button_alt_background_color', '' ) );
		// The button must stand out from the surface as well as carry its label.
		$button = $button && self::contrast( $button, $surface ) >= 3 ? $button : $text;
		$label  = $at( array( 'elements', 'button', 'color', 'text' ) );
		if ( ! $label || self::contrast( $label, $button ) < 4.5 ) {
			$label = self::contrast( '#ffffff', $button ) >= self::contrast( '#000000', $button ) ? '#ffffff' : '#000000';
		}
		$link    = $at( array( 'elements', 'link', 'color', 'text' ) );
		$link    = $link && self::contrast( $link, $surface ) >= 4.5 ? $link : $text;
		$button2 = self::mix( $text, $surface, 0.08 );
		$muted   = self::mix( $text, $surface, 0.72 );
		$muted   = self::contrast( $muted, $surface ) >= 4.5 ? $muted : $text;
		$colors  = array( $surface, $text, $muted, self::mix( $text, $surface, 0.2 ), $link, $button, $label, $button2, $text, $button, self::mix( $text, $surface, 0.55 ), '#00000080' );

		$radius = isset( $styles['elements']['button']['border']['radius'] ) ? $styles['elements']['button']['border']['radius'] : '';
		$over   = array( 'type' => array( 'family' => 'inherit' ) );
		if ( is_string( $radius ) && preg_match( '/^([\d.]+)(px|r?em)?$/', $radius, $m ) ) {
			$px            = (float) $m[1] * ( isset( $m[2] ) && 'px' !== $m[2] ? 16 : 1 );
			$over['shape'] = array( 'button_radius' => (int) min( 40, $px ), 'radius' => (int) min( 18, $px ) );
		}
		// The theme has one palette, so both schemes use it and neither surprises.
		return self::preset( 'theme', __( 'Your theme', 'liberonda-privacy' ), __( 'Takes colours, type and button shape from the active theme.', 'liberonda-privacy' ), $colors, $colors, $over );
	}

	/** #rrggbb from a CSS colour, or '' for anything that is not a plain opaque colour. */
	private static function hex( $v ) {
		$v = strtolower( trim( is_string( $v ) ? $v : '' ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $v, $m ) ) {
			return "#$m[1]$m[1]$m[2]$m[2]$m[3]$m[3]";
		}
		if ( preg_match( '/^rgb\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)\s*\)$/', $v, $m ) ) {
			return sprintf( '#%02x%02x%02x', min( 255, $m[1] ), min( 255, $m[2] ), min( 255, $m[3] ) );
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $v ) ? $v : '';
	}

	private static function rgb( $hex ) {
		return array_map( 'hexdec', str_split( substr( $hex, 1, 6 ), 2 ) );
	}

	private static function mix( $a, $b, $share ) {
		$a = self::rgb( $a );
		$b = self::rgb( $b );
		$c = array();
		foreach ( $a as $i => $v ) {
			$c[] = (int) round( $v * $share + $b[ $i ] * ( 1 - $share ) );
		}
		return vsprintf( '#%02x%02x%02x', $c );
	}

	/** WCAG contrast ratio of two opaque #rrggbb colours. */
	public static function contrast( $a, $b ) {
		$l = array();
		foreach ( array( $a, $b ) as $hex ) {
			$c = array_map( function ( $v ) {
				$v /= 255;
				return $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			}, self::rgb( $hex ) );
			$l[] = 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		}
		return ( max( $l ) + 0.05 ) / ( min( $l ) + 0.05 );
	}
}
