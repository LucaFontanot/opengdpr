<?php
/**
 * Single places for adverts, for the two advertising services that need them:
 *
 * [liberonda_privacy_ad slot="1234567890"]                                  Google AdSense
 * [liberonda_privacy_ad unit="/1234567/home" sizes="300x250,336x280"]       Google Ad Manager
 *
 * The account comes from the connection of the service.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Ads {

	/** Places printed on this page. */
	private static $count = 0;

	public static function init() {
		add_shortcode( 'liberonda_privacy_ad', array( __CLASS__, 'shortcode' ) );
	}

	/** Which of the two services can show adverts now. */
	public static function ready() {
		return array(
			'google-adsense'    => null !== Liberonda_Privacy_Connections::running( 'google-adsense' ),
			'google-ad-manager' => null !== Liberonda_Privacy_Connections::running( 'google-ad-manager' ),
		);
	}

	/** Network code of the connected Ad Manager account, or ''. */
	public static function network() {
		$account = Liberonda_Privacy_Connections::running( 'google-ad-manager' );
		return $account ? $account['id'] : '';
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'slot' => '', 'unit' => '', 'sizes' => '300x250' ), $atts, 'liberonda_privacy_ad' );
		if ( ! Liberonda_Privacy_Blocker::holds() ) {
			return '';
		}
		if ( preg_match( '/^\d{5,20}$/', $atts['slot'] ) ) {
			$account = Liberonda_Privacy_Connections::running( 'google-adsense' );
			return $account ? self::adsense( $account['id'], $atts['slot'] ) : '';
		}
		if ( preg_match( '#^/?(\d{3,20}(?:,\d{3,20})?/[\w.*/!:()-]{1,200})$#', $atts['unit'], $m ) && ! preg_match( Liberonda_Privacy_Connections::UNSAFE, $m[1] ) ) {
			// Only adverts of the connected network: an author could show, and be paid for, somebody else's.
			return self::network() === strtok( $m[1], '/' ) ? self::ad_manager( '/' . $m[1], $atts['sizes'] ) : '';
		}
		return '';
	}

	private static function adsense( $client, $slot ) {
		if ( ! preg_match( '/^ca-pub-\d+$/', $client ) ) {
			return '';
		}
		return '<ins class="adsbygoogle" style="display:block" data-ad-client="' . esc_attr( $client ) . '" data-ad-slot="' . esc_attr( $slot ) . '" data-ad-format="auto" data-full-width-responsive="true"></ins>'
			. Liberonda_Privacy_Connections::held( wp_get_inline_script_tag( '(window.adsbygoogle=window.adsbygoogle||[]).push({});' ), 'google-adsense' );
	}

	private static function ad_manager( $unit, $sizes ) {
		$list = array();
		foreach ( explode( ',', $sizes ) as $size ) {
			if ( preg_match( '/^\s*(\d{1,4})\s*x\s*(\d{1,4})\s*$/i', $size, $m ) ) {
				$list[] = array( (int) $m[1], (int) $m[2] );
			}
		}
		if ( ! $list ) {
			return '';
		}
		$id = 'lbp-ad-' . ( ++self::$count );
		$js = 'window.googletag=window.googletag||{cmd:[]};googletag.cmd.push(function(){var s=googletag.defineSlot(' . wp_json_encode( $unit, JSON_HEX_TAG ) . ',' . wp_json_encode( $list ) . ',"' . $id . '");if(s){s.addService(googletag.pubads());googletag.display("' . $id . '");}});';
		// Room for the smallest advert, so that the text below does not jump much.
		return '<div id="' . $id . '" style="min-height:' . min( wp_list_pluck( $list, 1 ) ) . 'px"></div>' . Liberonda_Privacy_Connections::held( wp_get_inline_script_tag( $js ), 'google-ad-manager' );
	}
}
