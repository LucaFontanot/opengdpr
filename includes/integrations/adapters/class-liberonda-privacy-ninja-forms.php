<?php
/**
 * Ninja Forms. The form is drawn in the browser from JSON, so a small script
 * adds the ticks to the submission.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Ninja_Forms extends Liberonda_Privacy_Adapter {

	/** Form being prepared for display. */
	private $form_id = '';

	/** Ticks of the current submission. */
	private $values = array();

	public function key() {
		return 'ninja_forms';
	}

	public function name() {
		return 'Ninja Forms';
	}

	public function available() {
		return function_exists( 'Ninja_Forms' ) && class_exists( 'Ninja_Forms' ) && version_compare( Ninja_Forms::VERSION, '3.4', '>=' );
	}

	public function forms() {
		$out = array();
		foreach ( Ninja_Forms()->form()->get_forms() as $form ) {
			$out[ $form->get_id() ] = $form->get_setting( 'title' );
		}
		return $out;
	}

	public function register() {
		add_action( 'nf_get_form_id', array( $this, 'remember_form' ) );
		add_filter( 'ninja_forms_display_before_field_type_submit', array( $this, 'render' ) );
		add_filter( 'ninja_forms_submit_data', array( $this, 'validate' ) );
		add_action( 'ninja_forms_after_submission', array( $this, 'save' ) );
	}

	/** A form shown twice gets ids like 3_1. The host also takes 03 or 3.0 for form 3. */
	private static function base_id( $id ) {
		return (string) (int) strtok( (string) $id, '_' );
	}

	public function remember_form( $id ) {
		$this->form_id = self::base_id( $id );
	}

	public function render( $html ) {
		$consents = $this->html( $this->form_id );
		if ( $consents ) {
			wp_enqueue_script( 'liberonda_privacy_ninja_forms', LIBERONDA_PRIVACY_PLUGIN_URL . 'includes/integrations/adapters/js/ninja-forms.js', array( 'nf-front-end' ), LIBERONDA_PRIVACY_VERSION, true );
		}
		return $html . $consents;
	}

	public function validate( $data ) {
		$sent         = isset( $data['extra'][ Liberonda_Privacy_Consent_Renderer::FIELD ] ) ? $data['extra'][ Liberonda_Privacy_Consent_Renderer::FIELD ] : array();
		$this->values = Liberonda_Privacy_Consent_Renderer::posted( $sent );
		// Keep the ticks out of the stored entry; the proof lives in our register.
		unset( $data['extra'][ Liberonda_Privacy_Consent_Renderer::FIELD ] );

		$form_id = self::base_id( $data['id'] );
		$errors  = $this->errors( $form_id, $this->values );
		if ( $errors ) {
			$error = array( 'slug' => 'liberonda_privacy_consent', 'message' => esc_html( implode( ' ', $errors ) ) );
			$at    = $this->submit_field( $form_id );
			if ( $at ) {
				$data['errors']['fields'][ $at ] = $error;
			} else {
				$data['errors']['form']['liberonda_privacy_consent'] = $error['message'];
			}
		}
		return $data;
	}

	private function submit_field( $form_id ) {
		foreach ( Ninja_Forms()->form( $form_id )->get_fields() as $field ) {
			if ( 'submit' === $field->get_setting( 'type' ) ) {
				return $field->get_id();
			}
		}
		return 0;
	}

	public function save( $data ) {
		$fields = array();
		foreach ( isset( $data['fields'] ) ? $data['fields'] : array() as $f ) {
			$fields[ ( isset( $f['type'] ) ? $f['type'] : '' ) . '-' . ( isset( $f['key'] ) ? $f['key'] : '' ) ] = isset( $f['value'] ) ? $f['value'] : '';
		}
		$this->record( self::base_id( $data['form_id'] ), array(
			'source_title' => isset( $data['settings']['title'] ) ? $data['settings']['title'] : '',
			'object_id'    => isset( $data['actions']['save']['sub_id'] ) ? $data['actions']['save']['sub_id'] : 0,
			'email'        => self::email_in( $fields ),
		), $this->values );
	}
}
