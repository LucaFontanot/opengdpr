<?php
/**
 * Gravity Forms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Gravity_Forms extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'gravity_forms';
	}

	public function name() {
		return 'Gravity Forms';
	}

	public function available() {
		return class_exists( 'GFForms' ) && class_exists( 'GFAPI' ) && version_compare( GFForms::$version, '2.5', '>=' );
	}

	public function forms() {
		return wp_list_pluck( GFAPI::get_forms(), 'title', 'id' );
	}

	public function register() {
		add_filter( 'gform_submit_button', array( $this, 'inject' ), 20, 2 );
		add_filter( 'gform_validation', array( $this, 'validate' ), 20 );
		add_action( 'gform_after_submission', array( $this, 'save' ), 10, 2 );
	}

	public function inject( $button, $form ) {
		return $this->html( $form['id'], array( 'item_class' => 'gfield' ) ) . $button;
	}

	public function validate( $result ) {
		$id = $result['form']['id'];
		// phpcs:disable WordPress.Security.NonceVerification -- the host handles the submission.
		$target = isset( $_POST[ 'gform_target_page_number_' . $id ] ) ? absint( $_POST[ 'gform_target_page_number_' . $id ] ) : 0;
		$values = isset( $_POST['gform_field_values'] ) && is_string( $_POST['gform_field_values'] ) ? wp_parse_args( sanitize_text_field( wp_unslash( $_POST['gform_field_values'] ) ) ) : array();
		$page   = isset( $_POST[ 'gform_source_page_number_' . $id ] ) ? absint( $_POST[ 'gform_source_page_number_' . $id ] ) : 1;
		// phpcs:enable
		// A page that does not exist, or with only hidden pages after it, ends the form too.
		if ( is_callable( array( 'GFFormDisplay', 'get_target_page' ) ) ) {
			$target = (int) GFFormDisplay::get_target_page( $result['form'], $page, $values );
		} elseif ( $target > max( array_merge( array( 1 ), array_map( 'intval', wp_list_pluck( $result['form']['fields'], 'pageNumber' ) ) ) ) ) {
			$target = 0;
		}
		// Moving between pages is not a submission; the boxes are on the last page.
		if ( 0 === $target && $this->errors( $id ) ) {
			if ( $result['is_valid'] ) {
				$result['failed_validation_page'] = $page;
			}
			$result['is_valid'] = false;
		}
		return $result;
	}

	public function save( $entry, $form ) {
		if ( isset( $entry['status'] ) && 'spam' === $entry['status'] ) {
			return;
		}
		$fields = array();
		foreach ( $form['fields'] as $field ) {
			$fields[ $field->type . '-' . $field->id ] = isset( $entry[ (string) $field->id ] ) ? $entry[ (string) $field->id ] : '';
		}
		$this->record( $form['id'], array(
			'source_title' => $form['title'],
			'object_id'    => isset( $entry['id'] ) ? $entry['id'] : 0,
			'email'        => self::email_in( $fields ),
			'page_url'     => isset( $entry['source_url'] ) ? $entry['source_url'] : '',
		) );
	}
}
