<?php
/**
 * Forms made by hand, by a theme or by a plugin without its own adapter.
 *
 * Without programming: put [liberonda_privacy_consents form="quote"] inside a form that is
 * sent to this site. A signed hidden field marks the submission, mandatory
 * boxes are checked before the site handles it and the proof is stored after.
 * Somebody who sends the form without that field is not noticed, so code that
 * handles the form should call liberonda_privacy_consents_errors() itself.
 *
 * In code, for full control over errors and timing:
 *   echo liberonda_privacy_consents_html( 'quote' );
 *   $errors = liberonda_privacy_consents_errors( 'quote' );            // { item id: message }
 *   liberonda_privacy_consents_record( 'quote', array( 'email' => $email, 'source_title' => 'Quote' ) );
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Custom_Form extends Liberonda_Privacy_Adapter {

	const MARK = 'liberonda_privacy_form';

	/** Forms per hour from one network; beyond that they are refused, never accepted without proof. */
	const MAX_PER_HOUR = 300;

	/** Items chosen in the shortcode of the form in hand, whatever their locations. */
	private $chosen = array();

	public function key() {
		return 'custom';
	}

	public function name() {
		return __( 'Other forms', 'liberonda-privacy' );
	}

	public function available() {
		return true;
	}

	/** Names of custom forms, { id: title }, so that each can be chosen on its own. */
	public function forms() {
		return (array) apply_filters( 'liberonda_privacy_custom_forms', array() );
	}

	public function note() {
		return __( 'Put [liberonda_privacy_consents] inside any form that is sent to this site.', 'liberonda-privacy' );
	}

	public function register() {
		add_shortcode( 'liberonda_privacy_consents', array( $this, 'shortcode' ) );
		add_filter( 'liberonda_privacy_consents_for_location', array( $this, 'add_chosen' ), 10, 3 );
		add_action( 'init', array( $this, 'intercept' ), 0 );
	}

	/** [liberonda_privacy_consents form="quote" items="privacy_forms,marketing_forms"] */
	public function shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'form' => 'form', 'items' => '' ), $atts, 'liberonda_privacy_consents' );
		$id    = self::clean_id( $atts['form'] );
		$items = implode( ',', array_filter( array_map( 'sanitize_key', explode( ',', $atts['items'] ) ) ) );

		$this->choose( $id, $items );
		$html = $this->html( $id, array(), $items ? explode( ',', $items ) : null );
		return $html ? $html . '<input type="hidden" name="' . self::MARK . '" value="' . esc_attr( self::token( $id, $items ) ) . '">' : '';
	}

	private static function clean_id( $id ) {
		return preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $id );
	}

	private static function token( $id, $items ) {
		return $id . '|' . $items . '|' . substr( Liberonda_Privacy_Secret::hash( 'liberonda_privacy_form|' . $id . '|' . $items ), 0, 20 );
	}

	private function choose( $id, $items ) {
		$this->chosen[ $id ] = $items ? explode( ',', $items ) : array();
	}

	public function add_chosen( $items, $source, $form_id ) {
		if ( 'custom' !== $source || empty( $this->chosen[ $form_id ] ) ) {
			return $items;
		}
		$out = array();
		foreach ( $this->chosen[ $form_id ] as $id ) {
			$item = Liberonda_Privacy_Consents::get( $id );
			if ( $item && $item['active'] ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/** Check a marked submission before the site handles it. */
	public function intercept() {
		// phpcs:disable WordPress.Security.NonceVerification -- works for any form; nothing is changed on behalf of the sender.
		if ( ! isset( $_POST[ self::MARK ] ) ) {
			return;
		}
		$token = is_string( $_POST[ self::MARK ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::MARK ] ) ) : '';
		$parts = explode( '|', $token );
		if ( 3 !== count( $parts ) || ! hash_equals( self::token( $parts[0], $parts[1] ), $token ) ) {
			self::refuse( Liberonda_Privacy_Texts::get( 'consent_changed' ) );
		}
		$this->choose( $parts[0], $parts[1] );
		$errors = $this->errors( $parts[0] );
		if ( $errors ) {
			self::refuse( implode( ' ', $errors ), $errors );
		}
		if ( ! Liberonda_Privacy_REST::throttle( 'custom_form', self::MAX_PER_HOUR ) ) {
			self::refuse( Liberonda_Privacy_Texts::get( 'forms_too_many' ), array(), 429 );
		}
		$email = self::email_in( wp_unslash( $_POST ) );
		$page  = self::page_url();
		$ticks = Liberonda_Privacy_Consent_Renderer::posted();
		// phpcs:enable
		add_action( 'shutdown', function () use ( $parts, $email, $page, $ticks ) {
			// The site refused the submission itself, or its author records the proof in code.
			if ( http_response_code() >= 400 || did_action( 'liberonda_privacy_custom_form_recorded' ) ) {
				return;
			}
			$this->record( $parts[0], array( 'source_title' => $parts[0], 'email' => $email, 'page_url' => $page ), $ticks );
		}, 1 );
	}

	/** Stop before the site handles the form. */
	private static function refuse( $message, $fields = array(), $status = 400 ) {
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
		if ( wp_doing_ajax() || false !== strpos( $accept, 'application/json' ) ) {
			wp_send_json_error( array( 'message' => $message, 'fields' => (object) $fields ), $status );
		}
		wp_die( esc_html( $message ), '', array( 'response' => (int) $status, 'back_link' => true ) );
	}

	public function api_html( $form ) {
		return $this->html( self::clean_id( $form ) );
	}

	public function api_errors( $form, $values ) {
		return $this->errors( self::clean_id( $form ), $values );
	}

	public function api_record( $form, $ctx, $values ) {
		$id = $this->record( self::clean_id( $form ), $ctx, $values );
		do_action( 'liberonda_privacy_custom_form_recorded', $id );
		return $id;
	}
}

/** Markup of the consents placed on a custom form. */
function liberonda_privacy_consents_html( $form = 'form' ) {
	$adapter = Liberonda_Privacy_Integrations::get( 'custom' );
	return $adapter ? $adapter->api_html( $form ) : '';
}

/** Messages for mandatory boxes left empty, { item id: message }. $values: { item id: bool }, default the current POST. */
function liberonda_privacy_consents_errors( $form = 'form', $values = null ) {
	$adapter = Liberonda_Privacy_Integrations::get( 'custom' );
	return $adapter ? $adapter->api_errors( $form, $values ) : array();
}

/** Store the proof after a successful submission. $ctx: email, source_title, page_url, object_id. */
function liberonda_privacy_consents_record( $form = 'form', $ctx = array(), $values = null ) {
	$adapter = Liberonda_Privacy_Integrations::get( 'custom' );
	return $adapter ? $adapter->api_record( $form, $ctx, $values ) : '';
}
