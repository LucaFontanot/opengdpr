<?php
/**
 * Fluent Forms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Fluentform extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'fluentform';
	}

	public function name() {
		return 'Fluent Forms';
	}

	public function available() {
		return defined( 'FLUENTFORM_VERSION' ) && version_compare( FLUENTFORM_VERSION, '5.0', '>=' );
	}

	public function forms() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- that plugin has no function for its list of forms.
		$rows = $wpdb->get_results( "SELECT id, title FROM {$wpdb->prefix}fluentform_forms ORDER BY title LIMIT 300" );
		return wp_list_pluck( $rows ? $rows : array(), 'title', 'id' );
	}

	public function note() {
		return __( 'Conversational forms show one question at a time and have no place for these boxes. Use the standard form style.', 'liberonda-privacy' );
	}

	public function register() {
		add_action( 'fluentform/render_item_submit_button', array( $this, 'render' ), 5, 2 );
		add_action( 'fluentform/render_item_custom_submit_button', array( $this, 'render' ), 5, 2 );
		// Multi-step forms: the last step carries the button inside its closing markup.
		add_action( 'fluentform/render_item_step_end', array( $this, 'start_step' ), 1 );
		add_action( 'fluentform/render_item_step_end', array( $this, 'end_step' ), 999, 2 );
		add_filter( 'fluentform/validation_errors', array( $this, 'validate' ), 10, 3 );
		add_action( 'fluentform/submission_inserted', array( $this, 'save' ), 10, 3 );
	}

	private function markup( $form ) {
		return $this->html( $form->id, array(
			'item_class' => 'ff-el-group',
			'body_class' => 'ff-el-input--content',
			// Where the host's script puts the message.
			'body_attrs' => function ( $id ) {
				return array( 'data-name' => Liberonda_Privacy_Consent_Renderer::FIELD . '[' . $id . ']' );
			},
		) );
	}

	public function render( $item, $form ) {
		echo $this->markup( $form ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
	}

	public function start_step() {
		ob_start();
	}

	public function end_step( $item, $form ) {
		$nav = '/<div class=["\'][^"\']*(?:step-nav|ff_submit_btn_wrapper)[^"\']*["\']/i';
		echo self::before_submit( ob_get_clean(), $this->markup( $form ), $nav ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/** The whole form arrives as one encoded string. */
	private static function values() {
		// phpcs:ignore WordPress.Security -- the host verifies the request; only keys are used.
		parse_str( isset( $_POST['data'] ) && is_string( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '', $data );
		return Liberonda_Privacy_Consent_Renderer::posted( isset( $data[ Liberonda_Privacy_Consent_Renderer::FIELD ] ) ? $data[ Liberonda_Privacy_Consent_Renderer::FIELD ] : array() );
	}

	public function validate( $errors, $data, $form ) {
		foreach ( $this->errors( $form->id, self::values() ) as $id => $message ) {
			$errors[ Liberonda_Privacy_Consent_Renderer::FIELD . '[' . $id . ']' ] = array( $message );
		}
		return $errors;
	}

	public function save( $entry_id, $data, $form ) {
		$this->record( $form->id, array(
			'source_title' => $form->title,
			'object_id'    => $entry_id,
			'email'        => self::email_in( $data ),
		), self::values() );
	}
}
