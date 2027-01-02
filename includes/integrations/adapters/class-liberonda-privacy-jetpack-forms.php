<?php
/**
 * Jetpack Forms. A form is known by the post it is in.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Jetpack_Forms extends Liberonda_Privacy_Adapter {

	public function key() {
		return 'jetpack_forms';
	}

	public function name() {
		return 'Jetpack Forms';
	}

	public function available() {
		return class_exists( 'Automattic\Jetpack\Forms\ContactForm\Contact_Form' );
	}

	public function forms() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- finds the pages that hold a form, read only in the administration.
		$rows = $wpdb->get_results( "SELECT ID, post_title FROM $wpdb->posts WHERE post_status IN ('publish','private') AND ( post_content LIKE '%<!-- wp:jetpack/contact-form%' OR post_content LIKE '%[contact-form]%' OR post_content LIKE '%[contact-form %' ) ORDER BY post_title LIMIT 300" );
		return wp_list_pluck( $rows, 'post_title', 'ID' );
	}

	public function note() {
		return __( 'A choice for one form applies to every Jetpack form on the same page.', 'liberonda-privacy' );
	}

	public function register() {
		add_filter( 'jetpack_contact_form_html', array( $this, 'inject' ) );
		// Last in line, because spam filters would replace the refusal by their own verdict.
		add_filter( 'jetpack_contact_form_is_spam', array( $this, 'validate' ), 999 );
		add_action( 'grunion_after_feedback_post_inserted', array( $this, 'save' ), 10, 3 );
	}

	private static function posted_id() {
		// phpcs:ignore WordPress.Security.NonceVerification -- the host verifies the submission.
		return isset( $_POST['contact-form-id'] ) && is_string( $_POST['contact-form-id'] ) ? self::base_id( sanitize_text_field( wp_unslash( $_POST['contact-form-id'] ) ) ) : null;
	}

	/** The second form of a page is called 5-2. The host only compares the number of the page. */
	private static function base_id( $id ) {
		return (int) $id > 0 ? (string) (int) $id : preg_replace( '/[^A-Za-z0-9_.\-]/', '', $id );
	}

	public function inject( $html ) {
		if ( ! preg_match( '/name=["\']contact-form-id["\'] value=["\']([A-Za-z0-9_.\-]+)/', $html, $m ) ) {
			return $html;
		}
		return self::before_submit( $html, $this->html( self::base_id( $m[1] ) ), '/<div class="wp-block-(?:jetpack-form-step-navigation__wrapper|jetpack-button|button)\b/' );
	}

	public function validate( $is_spam ) {
		$errors = is_wp_error( $is_spam ) || null === self::posted_id() ? array() : $this->errors( self::posted_id() );
		return $errors ? new WP_Error( 'liberonda_privacy_consent', esc_html( implode( ' ', $errors ) ) ) : $is_spam;
	}

	public function save( $post_id, $fields, $is_spam ) {
		if ( $is_spam || null === self::posted_id() ) {
			return;
		}
		$page = (int) self::posted_id();
		$this->record( self::posted_id(), array(
			'source_title' => $page ? Liberonda_Privacy_Settings::title( $page ) : $this->name(),
			'object_id'    => $post_id,
			'email'        => self::email_in( wp_unslash( $_POST ) ), // phpcs:ignore WordPress.Security.NonceVerification
		) );
	}
}
