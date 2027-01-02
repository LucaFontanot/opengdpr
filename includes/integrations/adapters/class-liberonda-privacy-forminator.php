<?php
/**
 * Forminator.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Forminator extends Liberonda_Privacy_Adapter {

	/** Id of the form being printed; the page-break filter does not pass it. */
	private $form_id = '';

	public function key() {
		return 'forminator';
	}

	public function name() {
		return 'Forminator';
	}

	public function available() {
		return class_exists( 'Forminator_API' ) && defined( 'FORMINATOR_VERSION' ) && version_compare( FORMINATOR_VERSION, '1.15', '>=' );
	}

	public function forms() {
		$out = array();
		foreach ( (array) Forminator_API::get_forms( null, 1, 300 ) as $form ) {
			$out[ $form->id ] = isset( $form->settings['formName'] ) ? $form->settings['formName'] : $form->name;
		}
		return $out;
	}

	public function register() {
		add_action( 'forminator_before_form_render', array( $this, 'remember_form' ) );
		add_filter( 'forminator_render_form_submit_markup', array( $this, 'render' ), 10, 2 );
		add_filter( 'forminator_pagination_submit_markup', array( $this, 'mark_last_page' ) );
		add_filter( 'forminator_render_fields_markup', array( $this, 'render_paged' ), 10, 1 );
		add_filter( 'forminator_custom_form_submit_errors', array( $this, 'validate' ), 10, 2 );
		add_action( 'forminator_form_after_save_entry', array( $this, 'save' ), 10, 2 );
		add_action( 'forminator_form_after_handle_submit', array( $this, 'save' ), 10, 2 );
	}

	public function remember_form( $id ) {
		$this->form_id = (string) $id;
	}

	private function markup( $id ) {
		return $this->html( $id, array(
			'item_class'  => 'forminator-field',
			// The host would otherwise report the missing tick with its own generic text.
			'input_attrs' => array( __CLASS__, 'required_message' ),
		) );
	}

	public function render( $html, $id ) {
		if ( false === strpos( $html, 'forminator-button-submit' ) ) {
			return $html;
		}
		return self::before_submit( $html, $this->markup( $id ), '/<div class="forminator-row forminator-row-last/' );
	}

	/** Paged forms print the button apart from the last page, so remember the spot. */
	public function mark_last_page( $html ) {
		return '<i data-lbp-spot></i>' . $html;
	}

	public function render_paged( $html ) {
		$spot = strpos( $html, '<i data-lbp-spot></i>' );
		if ( false === $spot ) {
			return $html;
		}
		$pages = substr( $html, 0, $spot );
		$end   = strrpos( $pages, '</div>' );
		return substr( $pages, 0, $end ) . $this->markup( $this->form_id ) . substr( $pages, $end ) . substr( $html, $spot + 22 );
	}

	/** Drafts are complete submissions unless the form offers to save them, whatever the request says. */
	private static function is_draft( $form_id ) {
		// phpcs:ignore WordPress.Security -- the host verifies the submission; the value is only compared.
		if ( ! isset( $_POST['save_draft'] ) || ! filter_var( $_POST['save_draft'], FILTER_VALIDATE_BOOLEAN ) ) {
			return false;
		}
		$form = Forminator_API::get_form( $form_id );
		return ! is_wp_error( $form ) && ! empty( $form->settings['use_save_and_continue'] ) && filter_var( $form->settings['use_save_and_continue'], FILTER_VALIDATE_BOOLEAN );
	}

	public function validate( $errors, $form_id ) {
		if ( self::is_draft( $form_id ) ) {
			return $errors;
		}
		foreach ( $this->errors( $form_id ) as $id => $message ) {
			$errors[] = array( Liberonda_Privacy_Consent_Renderer::FIELD . '[' . $id . ']' => esc_html( $message ) );
		}
		return $errors;
	}

	public function save( $form_id, $response, $entry_id = 0 ) {
		if ( empty( $response['success'] ) || self::is_draft( $form_id ) ) {
			return;
		}
		$titles = $this->forms();
		// phpcs:disable WordPress.Security -- the host verified the submission; both values are sanitised below.
		$this->record( $form_id, array(
			'source_title' => isset( $titles[ $form_id ] ) ? $titles[ $form_id ] : '',
			'object_id'    => $entry_id,
			'email'        => self::email_in( wp_unslash( $_POST ) ),
			'page_url'     => isset( $_POST['current_url'] ) ? esc_url_raw( wp_unslash( $_POST['current_url'] ) ) : '',
		) );
		// phpcs:enable
	}
}
