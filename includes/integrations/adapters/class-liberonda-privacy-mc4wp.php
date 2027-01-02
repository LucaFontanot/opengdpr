<?php
/**
 * MC4WP: Mailchimp forms and audiences.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Mc4wp extends Liberonda_Privacy_Audience {

	/** Our error code; the host looks messages up by code. */
	const ERROR = 'liberonda_privacy_consent';

	/** Answers of Mailchimp in this request, { list|address: standing }. */
	private $standing = array();

	public function key() {
		return 'mc4wp';
	}

	public function name() {
		return 'Mailchimp for WordPress';
	}

	public function available() {
		return defined( 'MC4WP_VERSION' ) && class_exists( 'MC4WP_MailChimp' ) && version_compare( MC4WP_VERSION, '4.8', '>=' );
	}

	public function forms() {
		return self::posts( 'mc4wp-form' );
	}

	protected function hooks() {
		add_filter( 'mc4wp_form_content', array( $this, 'inject' ), 20, 2 );
		add_filter( 'mc4wp_form_ignored_field_names', array( $this, 'ignore_field' ) );
		add_filter( 'mc4wp_form_errors', array( $this, 'validate' ), 20, 2 );
		add_filter( 'mc4wp_form_subscriber_data', array( $this, 'prepare' ), 20, 2 );
		add_action( 'mc4wp_form_subscribed', array( $this, 'save' ), 10, 2 );
	}

	public function inject( $html, $form ) {
		return self::before_submit( $html, $this->html( $form->ID ) );
	}

	/** Our field is not a Mailchimp field. */
	public function ignore_field( $names ) {
		$names[] = Liberonda_Privacy_Consent_Renderer::FIELD;
		$names[] = strtoupper( Liberonda_Privacy_Consent_Renderer::FIELD );
		return $names;
	}

	public function validate( $errors, $form ) {
		$missing = $this->errors( $form->ID );
		if ( $missing ) {
			$errors[]                      = self::ERROR;
			$form->messages[ self::ERROR ] = esc_html( implode( ' ', $missing ) );
		}
		return $errors;
	}

	/** With confirmation switched off the form would put back people who had left. */
	public function prepare( $subscriber, $list ) {
		$standing = $subscriber ? $this->standing( $subscriber->email_address, $list ) : self::UNKNOWN;
		if ( in_array( $standing, array( self::LEFT, self::PENDING ), true ) ) {
			$this->known        = self::LEFT === $standing;
			$subscriber->status = 'pending';
		}
		return $subscriber;
	}

	public function save( $form, $email ) {
		$this->record_signup( $form->ID, array(
			'source_title' => $form->name,
			'email'        => $email,
		) );
	}

	public function lists() {
		if ( ! mc4wp_get_api_key() ) {
			return array();
		}
		$out = array();
		foreach ( ( new MC4WP_MailChimp() )->get_lists() as $list ) {
			$out[ $list->id ] = $list->name;
		}
		return $out;
	}

	public function standing( $email, $list ) {
		$key = $list . '|' . strtolower( $email );
		if ( ! isset( $this->standing[ $key ] ) ) {
			try {
				$member                 = mc4wp_get_api_v3()->get_list_member( $list, $email );
				$known                  = array( 'subscribed' => self::ON, 'pending' => self::PENDING );
				$this->standing[ $key ] = isset( $known[ $member->status ] ) ? $known[ $member->status ] : self::LEFT;
			} catch ( MC4WP_API_Resource_Not_Found_Exception $e ) {
				$this->standing[ $key ] = self::UNKNOWN;
			} catch ( MC4WP_API_Exception $e ) {
				// Without an answer, take the careful way.
				$this->standing[ $key ] = self::LEFT;
			}
		}
		return $this->standing[ $key ];
	}

	public function subscribe( $email, $list, $ctx = array() ) {
		return $this->signing_up || parent::subscribe( $email, $list, $ctx );
	}

	protected function add( $email, $list ) {
		return $this->ask( $email, $list, true );
	}

	/** Mailchimp sends its own confirmation e-mail to a pending address. */
	protected function ask( $email, $list, $fresh ) {
		return (bool) ( new MC4WP_MailChimp() )->list_subscribe( $list, $email, array( 'status' => 'pending' ) );
	}

	public function unsubscribe( $email, $list, $ctx = array() ) {
		return (bool) ( new MC4WP_MailChimp() )->list_unsubscribe( $list, $email );
	}

	public function note() {
		return ! $this->available() || mc4wp_get_api_key() ? parent::note() : __( 'Enter your Mailchimp key in that plugin to choose an audience here.', 'liberonda-privacy' );
	}
}
