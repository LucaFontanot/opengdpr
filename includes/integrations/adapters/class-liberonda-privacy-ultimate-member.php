<?php
/**
 * Registration forms of Ultimate Member.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Ultimate_Member extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'ultimate_member';
	}

	public function name() {
		return 'Ultimate Member';
	}

	public function group() {
		return 'account';
	}

	public function available() {
		return function_exists( 'UM' ) && defined( 'UM_VERSION' ) && version_compare( UM_VERSION, '2.6', '>=' );
	}

	public function forms() {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a site has a handful of these forms.
		return self::posts( 'um_form', array( 'meta_key' => '_um_mode', 'meta_value' => 'register' ) );
	}

	public function register() {
		add_action( 'um_after_register_fields', array( $this, 'render' ), 900 );
		add_action( 'um_submit_form_errors_hook__registration', array( $this, 'validate' ), 20, 2 );
		add_filter( 'um_before_save_filter_submitted', array( $this, 'strip' ) );
		// Before the host redirects the new member.
		add_action( 'um_registration_complete', array( $this, 'save' ), 20, 3 );
	}

	public function render( $args ) {
		echo $this->html( $args['form_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
	}

	public function validate( $data, $form_data ) {
		foreach ( $this->errors( $form_data['form_id'] ) as $id => $message ) {
			UM()->form()->add_error( 'liberonda_privacy_' . $id, $message );
		}
	}

	/** The proof is kept by us, not among the profile details. */
	public function strip( $submitted ) {
		unset( $submitted[ Liberonda_Privacy_Consent_Renderer::FIELD ] );
		return $submitted;
	}

	public function save( $user_id, $args, $form_data = array() ) {
		$form_id = isset( $form_data['form_id'] ) ? $form_data['form_id'] : $args['form_id'];
		$user    = get_userdata( $user_id );
		$this->record( $form_id, array(
			'source_title' => Liberonda_Privacy_Settings::title( $form_id ),
			'user_id'      => $user_id,
			'email'        => $user ? $user->user_email : '',
		) );
	}
}
