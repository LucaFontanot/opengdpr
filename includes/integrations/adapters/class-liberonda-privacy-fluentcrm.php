<?php
/**
 * FluentCRM lists. It has no public forms of its own.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Fluentcrm extends Liberonda_Privacy_Adapter {

	/** Only the administrator lifts these. */
	const BLOCKED = array( 'bounced', 'complained', 'spammed' );

	public function key() {
		return 'fluentcrm';
	}

	public function name() {
		return 'FluentCRM';
	}

	public function group() {
		return 'newsletter';
	}

	public function available() {
		return defined( 'FLUENTCRM' ) && function_exists( 'FluentCrmApi' );
	}

	public function note() {
		return __( 'Used to add people to a list. Place your consents on the form they fill in.', 'liberonda-privacy' );
	}

	public function register() {
		foreach ( array( 'unsubscribed', 'complained' ) as $status ) {
			add_action( 'fluentcrm_subscriber_status_to_' . $status, array( $this, 'left' ) );
		}
		add_action( 'fluentcrm_contact_removed_from_lists', array( $this, 'left_lists' ), 10, 2 );
		add_action( 'fluent_crm/subscriber_confirmed_via_double_optin', array( $this, 'on_confirmed' ) );
	}

	public function left( $contact ) {
		$this->withdrawn( $contact->email );
	}

	public function on_confirmed( $contact ) {
		$this->confirmed( $contact->email, true );
	}

	public function left_lists( $lists, $contact ) {
		$this->withdrawn( $contact->email, (array) $lists );
	}

	public function lists() {
		$out = array();
		foreach ( FluentCrmApi( 'lists' )->all() as $list ) {
			$out[ $list->id ] = $list->title;
		}
		return $out;
	}

	/** The host keeps no trace of lists somebody left, so not being on one counts as having left. */
	public function standing( $email, $list ) {
		$contact = FluentCrmApi( 'contacts' )->getContact( $email );
		if ( ! $contact ) {
			return self::UNKNOWN;
		}
		if ( 'pending' === $contact->status ) {
			return self::PENDING;
		}
		$on = 'subscribed' === $contact->status && in_array( (int) $list, array_map( 'intval', $contact->lists()->get()->pluck( 'id' )->toArray() ), true );
		return $on ? self::ON : self::LEFT;
	}

	protected function add( $email, $list ) {
		$contact = FluentCrmApi( 'contacts' )->getContact( $email );
		if ( $contact && in_array( $contact->status, self::BLOCKED, true ) ) {
			return false;
		}
		return (bool) FluentCrmApi( 'contacts' )->createOrUpdate( array(
			'email'  => $email,
			'status' => 'subscribed',
			'lists'  => array( (int) $list ),
		), true );
	}

	/**
	 * The question of the host is about the person, not about a list: it cannot
	 * be put to somebody who receives other lists. The list of a contact who had
	 * left is added after the answer, see confirmed().
	 */
	protected function ask( $email, $list, $fresh ) {
		$contact = FluentCrmApi( 'contacts' )->getContact( $email );
		if ( ! $contact ) {
			$contact = FluentCrmApi( 'contacts' )->createOrUpdate( array(
				'email'  => $email,
				'status' => 'pending',
			), true );
		} elseif ( in_array( $contact->status, array_merge( self::BLOCKED, array( 'subscribed' ) ), true ) ) {
			return false;
		}
		if ( ! $contact ) {
			return false;
		}
		if ( 'pending' === $contact->status ) {
			$contact->attachLists( array( (int) $list ) );
		}
		return (bool) $contact->sendDoubleOptinEmail();
	}

	public function unsubscribe( $email, $list, $ctx = array() ) {
		$contact = FluentCrmApi( 'contacts' )->getContact( $email );
		if ( $contact ) {
			$contact->detachLists( array( (int) $list ) );
		}
		return true;
	}
}
