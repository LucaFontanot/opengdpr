<?php
/**
 * Base for newsletter plugins with their own sign-up forms and lists. Like the
 * adapter base, its file name sorts before the classes that extend it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Liberonda_Privacy_Audience extends Liberonda_Privacy_Adapter {

	/** True while the host plugin itself is subscribing the person. */
	protected $signing_up = false;

	/** Whether the host knew the address of this sign-up and the person was not on the list. */
	protected $known = false;

	public function group() {
		return 'newsletter';
	}

	public function register() {
		add_filter( 'liberonda_privacy_consents_for_location', array( $this, 'require_signup_consent' ), 20, 2 );
		$this->hooks();
	}

	abstract protected function hooks();

	/**
	 * Receiving the newsletter is the very thing asked for on a sign-up form, so
	 * a marketing consent placed there has to be ticked to go on.
	 */
	public function require_signup_consent( $items, $source ) {
		if ( $source === $this->key() ) {
			foreach ( $items as $n => $item ) {
				if ( 'consent' === $item['kind'] && 'marketing' === $item['purpose'] ) {
					$items[ $n ]['required'] = true;
				}
			}
		}
		return $items;
	}

	protected function record_signup( $form_id, $ctx, $values = null ) {
		$this->signing_up = true;
		$this->record( $form_id, array_merge( $ctx, array( 'known' => $this->known ) ), $values );
		$this->signing_up = false;
		$this->known      = false;
	}

	/** Does the host ask new subscribers to confirm by e-mail? */
	protected function confirms() {
		return true;
	}

	public function note() {
		$note = __( 'On these sign-up forms a marketing consent must be ticked, because signing up is what it is about.', 'liberonda-privacy' );
		if ( $this->available() && ! $this->confirms() ) {
			$note .= ' ' . __( 'This plugin adds people without asking them to confirm by email. Turn confirmation (double opt-in) on in its settings, so nobody can sign up someone else.', 'liberonda-privacy' );
		}
		return $note;
	}
}
