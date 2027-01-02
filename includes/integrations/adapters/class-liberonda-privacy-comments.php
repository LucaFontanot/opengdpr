<?php
/**
 * WordPress comments, product reviews included.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Comments extends Liberonda_Privacy_Adapter {

	/** Post type of the comment sent through the public form. */
	private $type = '';

	public function key() {
		return 'comments';
	}

	public function name() {
		return __( 'Comments and reviews', 'liberonda-privacy' );
	}

	public function group() {
		return 'comments';
	}

	public function available() {
		return true;
	}

	public function forms() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name && post_type_supports( $type->name, 'comments' ) ) {
				$out[ $type->name ] = $type->labels->name;
			}
		}
		return $out;
	}

	public function register() {
		add_filter( 'comment_form_submit_field', array( $this, 'inject' ) );
		// Only the public form passes here; replies from the dashboard and the REST API do not.
		add_action( 'pre_comment_on_post', array( $this, 'arm' ) );
		add_filter( 'pre_comment_approved', array( $this, 'validate' ), 5 );
		add_action( 'comment_post', array( $this, 'save' ), 10, 3 );
	}

	public function inject( $field ) {
		return $this->html( get_post_type() ) . $field;
	}

	public function arm( $post_id ) {
		$this->type = (string) get_post_type( $post_id );
	}

	public function validate( $approved ) {
		if ( $this->type && ! is_wp_error( $approved ) ) {
			$errors = $this->errors( $this->type );
			if ( $errors ) {
				return new WP_Error( 'liberonda_privacy_consent', esc_html( implode( ' ', $errors ) ), 400 );
			}
		}
		return $approved;
	}

	public function save( $id, $approved, $data ) {
		if ( ! $this->type || 'spam' === $approved ) {
			return;
		}
		$this->record( $this->type, array(
			'source_title' => Liberonda_Privacy_Settings::title( $data['comment_post_ID'] ),
			'object_id'    => $id,
			'email'        => $data['comment_author_email'],
		) );
	}
}
