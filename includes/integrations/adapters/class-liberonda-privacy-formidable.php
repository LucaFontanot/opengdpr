<?php
/**
 * Formidable Forms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Formidable extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'formidable';
	}

	public function name() {
		return 'Formidable Forms';
	}

	public function available() {
		return class_exists( 'FrmForm' ) && class_exists( 'FrmAppHelper' ) && version_compare( FrmAppHelper::$plug_version, '5.0', '>=' );
	}

	public function forms() {
		return wp_list_pluck( FrmForm::get_published_forms( array(), 300 ), 'name', 'id' );
	}

	public function register() {
		add_action( 'frm_before_submit_btn', array( $this, 'render' ) );
		add_filter( 'frm_validate_entry', array( $this, 'validate' ), 20, 2 );
		add_action( 'frm_after_create_entry', array( $this, 'save' ), 20, 3 );
	}

	/** Browser script and server agree on a field by this key. */
	private static function field( $id ) {
		return 'liberonda_privacy_' . $id;
	}

	public function render( $args ) {
		$html = $this->html( $args['form']->id, array( 'item_class' => 'frm_form_field' ) );
		// phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
		echo preg_replace_callback( '/<div (class="[^"]*") data-lbp-item="([^"]+)"/', function ( $m ) {
			return '<div id="frm_field_' . esc_attr( self::field( $m[2] ) ) . '_container" ' . $m[1] . ' data-lbp-item="' . $m[2] . '"';
		}, $html );
	}

	public function validate( $errors, $values ) {
		// Entries edited in the dashboard or made by code never showed the boxes.
		$action = isset( $values['frm_action'] ) && is_string( $values['frm_action'] ) ? sanitize_title( $values['frm_action'] ) : 'create';
		if ( empty( $values['form_id'] ) || ( is_admin() && ! wp_doing_ajax() ) || 'create' !== $action ) {
			return $errors;
		}
		foreach ( $this->errors( $values['form_id'] ) as $id => $message ) {
			$errors[ 'field' . self::field( $id ) ] = esc_html( $message );
		}
		return $errors;
	}

	public function save( $entry_id, $form_id, $args = array() ) {
		if ( ! empty( $args['is_child'] ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		$form = FrmForm::getOne( $form_id );
		$this->record( $form_id, array(
			'source_title' => $form ? $form->name : '',
			'object_id'    => $entry_id,
			// phpcs:ignore WordPress.Security -- sanitised in email_in().
			'email'        => self::email_in( isset( $_POST['item_meta'] ) ? wp_unslash( $_POST['item_meta'] ) : array() ),
		) );
	}
}
