<?php
/**
 * The registration form of WordPress itself (wp-login.php?action=register).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Registration extends WPOG_Adapter {

	public function key() {
		return 'registration';
	}

	public function name() {
		return __( 'WordPress registration', 'opengdpr' );
	}

	public function group() {
		return 'account';
	}

	public function available() {
		return true;
	}

	public function note() {
		return get_option( 'users_can_register' ) ? '' : __( 'Registration is switched off in Settings, General.', 'opengdpr' );
	}

	public function register() {
		add_action( 'register_form', array( $this, 'render' ), 20 );
		add_filter( 'registration_errors', array( $this, 'validate' ) );
		add_action( 'register_new_user', array( $this, 'save' ) );
	}

	public function render() {
		echo $this->html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
	}

	/** Other plugins reuse these hooks for forms without our boxes. */
	private static function is_core_form() {
		return isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'];
	}

	public function validate( $errors ) {
		if ( self::is_core_form() ) {
			foreach ( $this->errors() as $id => $message ) {
				$errors->add( 'wpog_' . $id, esc_html( $message ) );
			}
		}
		return $errors;
	}

	public function save( $user_id ) {
		if ( self::is_core_form() ) {
			$user = get_userdata( $user_id );
			$this->record( '', array(
				'source_title' => $this->name(),
				'user_id'      => $user_id,
				'email'        => $user->user_email,
			) );
		}
	}
}
