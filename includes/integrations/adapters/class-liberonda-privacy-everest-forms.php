<?php
/**
 * Everest Forms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Everest_Forms extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'everest_forms';
	}

	public function name() {
		return 'Everest Forms';
	}

	public function available() {
		return function_exists( 'evf' ) && defined( 'EVF_VERSION' ) && version_compare( EVF_VERSION, '1.6', '>=' );
	}

	public function forms() {
		return self::posts( 'everest_form' );
	}

	public function register() {
		add_action( 'everest_forms_display_submit_before', array( $this, 'render' ) );
		add_action( 'everest_forms_process', array( $this, 'validate' ), 5, 3 );
		add_action( 'everest_forms_process_complete', array( $this, 'save' ), 10, 4 );
	}

	public function render( $form_data ) {
		// phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
		echo $this->html( $form_data['id'], array(
			'item_class'  => 'evf-field',
			'input_attrs' => array( __CLASS__, 'required_message' ),
		) );
	}

	public function validate( $fields, $entry, $form_data ) {
		$errors = $this->errors( $form_data['id'] );
		if ( $errors ) {
			evf()->task->errors[ $form_data['id'] ]['header'] = esc_html( implode( ' ', $errors ) );
		}
	}

	public function save( $fields, $entry, $form_data, $entry_id ) {
		$this->record( $form_data['id'], array(
			'source_title' => isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : '',
			'object_id'    => $entry_id,
			'email'        => self::email_in( $fields ),
		) );
	}
}
