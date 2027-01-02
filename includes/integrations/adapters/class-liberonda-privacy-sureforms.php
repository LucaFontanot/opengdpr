<?php
/**
 * SureForms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Sureforms extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'sureforms';
	}

	public function name() {
		return 'SureForms';
	}

	public function available() {
		// Earlier versions do not report accepted submissions.
		return defined( 'SRFM_VER' ) && version_compare( SRFM_VER, '2.12.9', '>=' );
	}

	public function forms() {
		return self::posts( 'sureforms_form' );
	}

	public function register() {
		add_action( 'srfm_before_submit_button', array( $this, 'render' ) );
		add_filter( 'srfm_additional_restriction_check', array( $this, 'validate' ), 10, 3 );
		add_action( 'srfm_submission_accepted', array( $this, 'save' ), 10, 3 );
	}

	public function render( $form_id ) {
		echo $this->html( $form_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
	}

	/** Submissions come without a login nonce, so ask the host who is sending. */
	private static function user_id() {
		return is_callable( array( 'SRFM\Inc\Helper', 'get_submitting_user_id' ) ) ? (int) \SRFM\Inc\Helper::get_submitting_user_id() : get_current_user_id();
	}

	private static function values( $data ) {
		return Liberonda_Privacy_Consent_Renderer::posted( isset( $data[ Liberonda_Privacy_Consent_Renderer::FIELD ] ) ? $data[ Liberonda_Privacy_Consent_Renderer::FIELD ] : array() );
	}

	public function validate( $blocked, $form_id, $data ) {
		$errors = $blocked ? array() : $this->errors( $form_id, self::values( $data ), array( 'logged_in' => self::user_id() > 0 ) );
		if ( $errors ) {
			wp_send_json_error( array( 'message' => esc_html( implode( ' ', $errors ) ) ) );
		}
		return $blocked;
	}

	public function save( $entry_id, $form_id, $data ) {
		$this->record( $form_id, array(
			'source_title' => Liberonda_Privacy_Settings::title( $form_id ),
			'object_id'    => $entry_id,
			'user_id'      => self::user_id(),
			'logged_in'    => self::user_id() > 0,
			'email'        => self::email_in( $data ),
		), self::values( $data ) );
	}
}
