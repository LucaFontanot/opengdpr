<?php
/**
 * WPForms, Lite and Pro.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Wpforms extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'wpforms';
	}

	public function name() {
		return 'WPForms';
	}

	public function available() {
		return function_exists( 'wpforms' ) && defined( 'WPFORMS_VERSION' ) && version_compare( WPFORMS_VERSION, '1.6', '>=' );
	}

	public function forms() {
		return self::posts( 'wpforms' );
	}

	public function register() {
		// The submit area of a multi-page form is only visible on its last page.
		add_action( 'wpforms_display_submit_before', array( $this, 'render' ) );
		add_action( 'wpforms_process', array( $this, 'validate' ), 5, 3 );
		add_filter( 'wpforms_ajax_submit_errors_response', array( $this, 'ajax_errors' ), 10, 2 );
		add_action( 'wpforms_process_complete', array( $this, 'save' ), 10, 4 );
	}

	private static function field( $id ) {
		return Liberonda_Privacy_Consent_Renderer::FIELD . '[' . $id . ']';
	}

	public function render( $form_data ) {
		// phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
		echo $this->html( $form_data['id'], array(
			'item_class'  => 'wpforms-field',
			'input_attrs' => array( __CLASS__, 'required_message' ),
		) );
	}

	public function validate( $fields, $entry, $form_data ) {
		$errors = $this->errors( $form_data['id'] );
		if ( ! $errors ) {
			return;
		}
		$process = wpforms()->obj( 'process' );
		if ( wp_doing_ajax() ) {
			foreach ( $errors as $id => $message ) {
				$process->errors[ $form_data['id'] ][ self::field( $id ) ] = esc_html( $message );
			}
		} elseif ( empty( $process->errors[ $form_data['id'] ]['header'] ) ) {
			$process->errors[ $form_data['id'] ]['header'] = esc_html( implode( ' ', $errors ) );
		}
	}

	/** The host only returns errors of its own fields. */
	public function ajax_errors( $response, $form_id ) {
		$errors = isset( wpforms()->obj( 'process' )->errors[ $form_id ] ) ? wpforms()->obj( 'process' )->errors[ $form_id ] : array();
		foreach ( $errors as $name => $message ) {
			if ( 0 === strpos( $name, Liberonda_Privacy_Consent_Renderer::FIELD . '[' ) ) {
				$response['errors']['field'][ $name ] = $message;
			}
		}
		return $response;
	}

	public function save( $fields, $entry, $form_data, $entry_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- the host has verified the submission.
		$page = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : '';
		$this->record( $form_data['id'], array(
			'source_title' => $form_data['settings']['form_title'],
			'object_id'    => $entry_id,
			'email'        => self::email_in( $fields ),
			'page_url'     => $page,
		) );
	}
}
