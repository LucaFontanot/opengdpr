<?php
/**
 * WooCommerce registration form in "My account". Accounts created while
 * ordering are handled by the checkout adapters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_WooCommerce_Register extends Liberonda_Privacy_Integration {

	/** @var bool The registration form was validated in this request. */
	private $submitted = false;

	public function key() {
		return Liberonda_Privacy_WooCommerce_Shop::REGISTER;
	}

	public function name() {
		return __( 'WooCommerce registration', 'liberonda-privacy' );
	}

	public function group() {
		return 'account';
	}

	public function available() {
		return class_exists( 'WooCommerce' );
	}

	public function register() {
		add_action( 'woocommerce_register_form', array( $this, 'replace_native' ), 1 );
		add_action( 'woocommerce_register_form', array( $this, 'render' ), 25 );
		add_filter( 'woocommerce_process_registration_errors', array( $this, 'validate' ) );
		add_action( 'woocommerce_created_customer', array( $this, 'record' ) );
	}

	private function items() {
		return Liberonda_Privacy_Consents::for_location( $this->key(), '', array( 'logged_in' => false ) );
	}

	public function replace_native() {
		if ( Liberonda_Privacy_WooCommerce_Shop::covers( $this->items() )['privacy'] ) {
			remove_action( 'woocommerce_register_form', 'wc_registration_privacy_policy_text', 20 );
		}
	}

	public function render() {
		echo Liberonda_Privacy_Consent_Renderer::html( $this->key(), '', array( 'logged_in' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
	}

	public function validate( $errors ) {
		$this->submitted = true;
		foreach ( Liberonda_Privacy_Consent_Renderer::errors( $this->items(), Liberonda_Privacy_Consent_Renderer::posted() ) as $id => $message ) {
			$errors->add( 'liberonda_privacy_' . $id, esc_html( $message ) );
		}
		return $errors;
	}

	public function record( $user_id ) {
		if ( $this->submitted ) {
			Liberonda_Privacy_WooCommerce_Shop::record_account( $user_id, $this->items(), Liberonda_Privacy_Consent_Renderer::posted() );
		}
	}
}
