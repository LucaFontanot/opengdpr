<?php
/**
 * Shared rendering, validation and recording for every integration.
 *
 * An integration only decides where the markup goes and how its host plugin
 * reports an error. Field name: liberonda_privacy_consent[<item id>]. The value of a box is
 * a token that names the text beside it; liberonda_privacy_consent[_seen][] names all texts
 * of a group, also those without a tick.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Consent_Renderer {

	const FIELD = 'liberonda_privacy_consent';

	/** @var array Times each item was printed in this request, for unique ids. */
	private static $printed = array();

	/** Markup for all items placed at a location; '' when there are none. */
	public static function html( $source, $source_id = '', $ctx = array() ) {
		return self::items( Liberonda_Privacy_Consents::for_location( $source, $source_id, $ctx ), $source );
	}

	/** Markup for a given list of items. */
	public static function items( $items, $source ) {
		if ( ! $items ) {
			return '';
		}
		self::enqueue();
		$html   = '';
		$seen   = '';
		$posted = self::posted();
		foreach ( $items as $item ) {
			$token = Liberonda_Privacy_Consents::token( $item );
			$seen .= ' ' . $item['id'] . '=' . $token;
			// A form that comes back with an error keeps the ticks, unless the text is another one now.
			$html .= self::item_html( $item, ! empty( $posted[ $item['id'] ] ) && isset( $posted['_seen'][ $item['id'] ] ) && $posted['_seen'][ $item['id'] ] === $token );
		}
		return self::wrap( $html . '<input type="hidden" class="lbp-consents__seen" name="' . esc_attr( self::FIELD ) . '[_seen][]" value="' . esc_attr( trim( $seen ) ) . '">', $source );
	}

	public static function wrap( $html, $source ) {
		$design = Liberonda_Privacy_Settings::get( 'design' );
		return sprintf(
			'<div class="lbp-consents lbp-consents--%1$s lbp-consents--box-%2$s%6$s"%7$s data-lbp-source="%3$s" data-lbp-time="%5$d">%4$s</div>',
			esc_attr( $design['checkbox']['style'] ),
			esc_attr( $design['checkbox']['box'] ),
			esc_attr( $source ),
			$html,
			time(),
			Liberonda_Privacy_Languages::mark_class(),
			Liberonda_Privacy_Languages::mark()
		);
	}

	/** Element id of an item's box. Predictable, so that errors can point to it. */
	public static function element_id( $item_id, $copy = 1 ) {
		return 'lbp-consent-' . $item_id . ( $copy > 1 ? '-' . $copy : '' );
	}

	public static function item_html( $item, $ticked = false, $locale = null ) {
		$label = Liberonda_Privacy_Label::html( Liberonda_Privacy_Consents::localized( $item, 'label', $locale ), $item['link_mode'] );
		$help  = Liberonda_Privacy_Consents::localized( $item, 'help', $locale );
		$help  = $help ? Liberonda_Privacy_Label::html( $help, $item['link_mode'] ) : '';

		if ( 'text' === $item['display'] ) {
			return '<div class="lbp-consent lbp-consent--text" data-lbp-notice="' . esc_attr( $item['id'] ) . '">' . $label . ( $help ? ' <span class="lbp-consent__help">' . $help . '</span>' : '' ) . '</div>';
		}
		$n   = isset( self::$printed[ $item['id'] ] ) ? self::$printed[ $item['id'] ] + 1 : 1;
		$uid = self::element_id( $item['id'], $n );
		self::$printed[ $item['id'] ] = $n;
		return sprintf(
			'<div class="lbp-consent" data-lbp-item="%1$s"><input type="checkbox" id="%2$s" name="%3$s[%1$s]" value="%9$s" class="lbp-consent__input"%4$s><div class="lbp-consent__body"><label for="%2$s" class="lbp-consent__label">%5$s%6$s</label>%7$s<span class="lbp-consent__error" id="%2$s-e" role="alert" hidden>%8$s</span></div></div>',
			esc_attr( $item['id'] ),
			esc_attr( $uid ),
			esc_attr( self::FIELD ),
			( $item['required'] ? ' required' : '' ) . checked( $ticked, true, false )
				. ( $help ? ' aria-describedby="' . esc_attr( $uid ) . '-h"' : '' ) . ' aria-errormessage="' . esc_attr( $uid ) . '-e"',
			$label,
			$item['required'] ? ' <span class="lbp-consent__required" aria-hidden="true">*</span>' : '',
			$help ? '<span class="lbp-consent__help" id="' . esc_attr( $uid ) . '-h">' . $help . '</span>' : '',
			esc_html( Liberonda_Privacy_Label::text( Liberonda_Privacy_Consents::localized( $item, 'error', $locale ), false ) ),
			esc_attr( Liberonda_Privacy_Consents::token( $item, $locale ) )
		);
	}

	/**
	 * Ticked items from the current request: { id: bool }, plus '_seen' with the
	 * tokens of the texts that were shown: { id: token }.
	 */
	public static function posted( $raw = null ) {
		if ( null === $raw ) {
			// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- the host form verifies its nonce; only keys are used.
			$raw = isset( $_POST[ self::FIELD ] ) ? $_POST[ self::FIELD ] : array();
		}
		$raw  = (array) $raw;
		$out  = array();
		$seen = array();
		foreach ( isset( $raw['_seen'] ) ? (array) $raw['_seen'] : array() as $group ) {
			foreach ( is_string( $group ) ? array_slice( explode( ' ', $group ), 0, 100 ) : array() as $pair ) {
				$pair                          = explode( '=', $pair, 2 );
				$seen[ sanitize_key( $pair[0] ) ] = isset( $pair[1] ) ? $pair[1] : '';
			}
		}
		unset( $raw['_seen'] );
		foreach ( $raw as $id => $v ) {
			$id    = sanitize_key( $id );
			$token = is_string( $v ) && strpos( $v, '.' );
			if ( $token ) {
				$seen[ $id ] = $v;
			}
			$out[ $id ] = $token || in_array( $v, array( '1', 1, true, 'true', 'on' ), true );
		}
		$out['_seen'] = $seen;
		return $out;
	}

	/** Errors for the items placed at a location: { id: message }. */
	public static function validate( $source, $source_id = '', $ctx = array(), $values = null ) {
		return self::errors( Liberonda_Privacy_Consents::for_location( $source, $source_id, $ctx ), null === $values ? self::posted() : $values );
	}

	/** Missing mandatory items, and ticks on a text that is not known (any more). */
	public static function errors( $items, $values ) {
		$errors = array();
		foreach ( $items as $item ) {
			if ( ! Liberonda_Privacy_Consents::as_seen( $item, $values ) ) {
				$errors[ $item['id'] ] = Liberonda_Privacy_Texts::get( 'consent_changed' );
			} elseif ( $item['required'] && 'checkbox' === $item['display'] && empty( $values[ $item['id'] ] ) ) {
				$errors[ $item['id'] ] = Liberonda_Privacy_Label::text( Liberonda_Privacy_Consents::localized( $item, 'error' ), false );
			}
		}
		return $errors;
	}

	/**
	 * Store the proof for one submission. $ctx takes the keys of
	 * Liberonda_Privacy_Records::log() plus those of Liberonda_Privacy_Consents::for_location().
	 */
	public static function record( $source, $source_id = '', $ctx = array(), $values = null ) {
		$items = Liberonda_Privacy_Consents::for_location( $source, $source_id, $ctx );
		if ( ! $items ) {
			return '';
		}
		$ctx['source']    = $source;
		$ctx['source_id'] = $source_id;
		return Liberonda_Privacy_Records::log( $items, null === $values ? self::posted() : $values, $ctx );
	}

	public static function enqueue() {
		wp_enqueue_style( 'liberonda_privacy_forms', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/forms.css', array(), LIBERONDA_PRIVACY_VERSION );
		wp_enqueue_script( 'liberonda_privacy_forms', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/forms.js', array(), LIBERONDA_PRIVACY_VERSION, true );
		if ( ! wp_script_is( 'liberonda_privacy_boxes', 'enqueued' ) ) {
			wp_enqueue_script( 'liberonda_privacy_boxes', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/boxes.js', array(), LIBERONDA_PRIVACY_VERSION, true );
			wp_add_inline_script( 'liberonda_privacy_boxes', 'window.liberondaPrivacyBoxes=' . wp_json_encode( rest_url( 'liberonda-privacy/v1/consents/current' ) ) . ';', 'before' );
		}
		if ( class_exists( 'Liberonda_Privacy_Design' ) ) {
			Liberonda_Privacy_Design::attach( 'liberonda_privacy_forms' );
		}
	}
}
