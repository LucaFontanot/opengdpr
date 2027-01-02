<?php
/**
 * Base class for host-plugin adapters.
 *
 * key() doubles as the location prefix stored in consent items: 'cf7:*' means
 * every Contact Form 7 form and 'cf7:12' only form 12.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Liberonda_Privacy_Integration {

	/** Location key, [a-z0-9_]+. */
	abstract public function key();

	/** Name of the host plugin as its users know it. */
	abstract public function name();

	/** Is the host plugin active and recent enough? */
	abstract public function available();

	/** Add hooks. Only called when available() is true. */
	abstract public function register();

	/** 'forms', 'shop', 'newsletter', 'account' or 'comments'. */
	public function group() {
		return 'forms';
	}

	/** Selectable forms, as { id: title }; empty when the place has no sub-items. */
	public function forms() {
		return array();
	}

	/**
	 * Mailing lists a consent can subscribe to, as { id: name }. Integrations
	 * that return lists must also implement subscribe() and unsubscribe().
	 */
	public function lists() {
		return array();
	}

	/**
	 * $ctx tells how sure we are: 'proved' (the person has proved to read the
	 * address), 'confirm' (add only after a confirmation by e-mail), 'asked' (a
	 * box was ticked). See Liberonda_Privacy_Adapter::subscribe().
	 */
	public function subscribe( $email, $list, $ctx = array() ) {
		return false;
	}

	public function unsubscribe( $email, $list, $ctx = array() ) {
		return false;
	}

	/** Sentence shown to the administrator when a manual step or limit applies. */
	public function note() {
		return '';
	}
}
