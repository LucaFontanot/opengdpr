<?php
/**
 * MailPoet: its sign-up forms and its lists.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Mailpoet extends Liberonda_Privacy_Audience {

	/** Read before the host ends its CAPTCHA session. */
	private $ticks = array();

	/** Accepted sign-up whose proof is still to be stored: e-mail and form. */
	private $accepted = array();

	/** Lists of the form that is being sent. */
	private $form_lists = array();

	public function key() {
		return 'mailpoet';
	}

	public function name() {
		return 'MailPoet';
	}

	public function available() {
		return class_exists( 'MailPoet\API\API' ) && defined( 'MAILPOET_VERSION' );
	}

	public function forms() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- that plugin has no function for its list of forms.
		$rows = $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}mailpoet_forms WHERE deleted_at IS NULL ORDER BY name LIMIT 300" );
		return wp_list_pluck( $rows ? $rows : array(), 'name', 'id' );
	}

	protected function hooks() {
		add_filter( 'mailpoet_form_widget_post_process', array( $this, 'fill' ) );
		// Forms placed automatically below posts, as popup or as bar.
		add_filter( 'the_content', array( $this, 'fill' ), 9999 );
		add_action( 'wp_footer', array( $this, 'start_footer' ), 0 );
		add_action( 'wp_footer', array( $this, 'end_footer' ), 19 );
		add_action( 'mailpoet_subscription_before_subscribe', array( $this, 'validate' ), 10, 3 );
		add_action( 'mailpoet_subscription_after_subscribe', array( $this, 'save' ), 10, 4 );
		add_action( 'mailpoet_segment_unsubscribed', array( $this, 'left' ) );
		add_action( 'mailpoet_subscription_confirmed', array( $this, 'on_confirmed' ) );
		add_action( 'mailpoet_segment_subscribed', array( $this, 'on_list_confirmed' ) );
	}

	/** Add the boxes to every form in the markup that does not have them yet. */
	public function fill( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, 'mailpoet_form' ) ) {
			return $html;
		}
		return preg_replace_callback( '/<form\b[^>]*class="[^"]*\bmailpoet_form\b.*?<\/form>/s', function ( $m ) {
			if ( false !== strpos( $m[0], 'data-lbp-source' ) || ! preg_match( '/name="data\[form_id\]"[^>]*value="(\d+)"/', $m[0], $id ) ) {
				return $m[0];
			}
			$consents = $this->html( $id[1], array(
				'seen_name'   => 'data[' . Liberonda_Privacy_Consent_Renderer::FIELD . '][_seen][]',
				'input_attrs' => function ( $id ) {
					return array(
						// The host's script sends nothing but its own "data" fields.
						'name' => 'data[' . Liberonda_Privacy_Consent_Renderer::FIELD . '][' . $id . ']',
						// The host's own message would appear beside ours.
						'data-parsley-errors-messages-disabled' => 'true',
					);
				},
			) );
			return self::before_submit( $m[0], $consents ? '<div class="mailpoet_paragraph">' . $consents . '</div>' : '', '/<div class="mailpoet_paragraph[^"]*"[^>]*><input type="submit"/' );
		}, $html );
	}

	public function start_footer() {
		ob_start();
	}

	public function end_footer() {
		echo $this->fill( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput -- markup of the page itself.
	}

	/** Ticks of this submission. After a separate CAPTCHA page the host keeps the first request in its session. */
	private static function ticks() {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- the host verifies the submission; only keys are used.
		$data = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? $_POST['data'] : array();
		// phpcs:enable
		if ( ! isset( $data[ Liberonda_Privacy_Consent_Renderer::FIELD ] ) && ! empty( $data['captcha_session_id'] ) && is_string( $data['captcha_session_id'] ) && class_exists( 'MailPoet\Captcha\CaptchaSession' ) ) {
			$first = \MailPoet\DI\ContainerWrapper::getInstance()->get( \MailPoet\Captcha\CaptchaSession::class )->getFormData( $data['captcha_session_id'] );
			$data  = is_array( $first ) ? $first : array();
		}
		return Liberonda_Privacy_Consent_Renderer::posted( isset( $data[ Liberonda_Privacy_Consent_Renderer::FIELD ] ) ? $data[ Liberonda_Privacy_Consent_Renderer::FIELD ] : array() );
	}

	/** The host turns an exception of its own into the message below its form. */
	public function validate( $data, $lists, $form ) {
		$this->ticks = self::ticks();
		$errors      = $this->errors( $form->getId(), $this->ticks );
		if ( $errors ) {
			throw new \MailPoet\UnexpectedValueException( esc_html( implode( ' ', $errors ) ) );
		}
		$email            = isset( $data['email'] ) && is_string( $data['email'] ) ? $data['email'] : '';
		$this->accepted   = array( $email, $form );
		$this->form_lists = array_map( 'strval', (array) $lists );
		$this->known      = false;
		foreach ( $this->form_lists as $list ) {
			$this->known = $this->known || self::LEFT === $this->standing( $email, $list );
		}
		add_action( 'shutdown', array( $this, 'save_unconfirmed' ), 1 );
	}

	public function save( $subscriber, $data, $lists, $form ) {
		$this->store( $subscriber->getEmail(), $form );
	}

	/** When the confirmation message cannot be sent the host stops early, but the person is on the list. */
	public function save_unconfirmed() {
		if ( $this->accepted && self::find( $this->accepted[0] ) ) {
			$this->store( $this->accepted[0], $this->accepted[1] );
		}
	}

	private function store( $email, $form ) {
		$this->accepted = array();
		$this->record_signup( $form->getId(), array(
			'source_title' => $form->getName(),
			'email'        => $email,
		), $this->ticks );
	}

	public function left( $membership ) {
		if ( $membership->getSubscriber() && $membership->getSegment() ) {
			$this->withdrawn( $membership->getSubscriber()->getEmail(), array( $membership->getSegment()->getId() ) );
		}
	}

	public function on_confirmed( $subscriber ) {
		$this->confirmed( $subscriber->getEmail() );
	}

	/**
	 * When somebody who is subscribed already confirms one more list, the host
	 * only tells that the list was joined. The list is then still among those
	 * that wait, and the visitor is on the address of the confirmation.
	 */
	public function on_list_confirmed( $membership ) {
		// phpcs:disable WordPress.Security.NonceVerification -- the host has checked the token of the link.
		if ( ! isset( $_REQUEST['endpoint'], $_REQUEST['action'] ) || 'subscription' !== $_REQUEST['endpoint'] || 'confirm' !== $_REQUEST['action'] ) {
			return;
		}
		// phpcs:enable
		$person = $membership->getSubscriber();
		$list   = $membership->getSegment();
		$waits  = $person ? json_decode( (string) $person->getUnconfirmedData(), true ) : array();
		if ( $list && ! empty( $waits['segments_to_confirm'] ) && in_array( (int) $list->getId(), array_map( 'intval', (array) $waits['segments_to_confirm'] ), true ) ) {
			$this->confirmed( $person->getEmail() );
		}
	}

	private static function api() {
		return \MailPoet\API\API::MP( 'v1' );
	}

	protected function confirms() {
		return (bool) \MailPoet\Settings\SettingsController::getInstance()->get( 'signup_confirmation.enabled' );
	}

	public function lists() {
		$out = array();
		foreach ( self::api()->getLists() as $list ) {
			if ( empty( $list['deleted_at'] ) ) {
				$out[ $list['id'] ] = $list['name'];
			}
		}
		return $out;
	}

	private static function find( $email ) {
		try {
			return self::api()->getSubscriber( $email );
		} catch ( \Exception $e ) {
			return null; // Unknown address.
		}
	}

	public function standing( $email, $list ) {
		$person = is_email( $email ) ? self::find( $email ) : null;
		if ( ! $person ) {
			return self::UNKNOWN;
		}
		if ( ! in_array( $person['status'], array( 'subscribed', 'unconfirmed' ), true ) ) {
			return self::LEFT;
		}
		$sure = 'subscribed' === $person['status'];
		foreach ( $person['subscriptions'] as $s ) {
			if ( (string) $s['segment_id'] === (string) $list ) {
				if ( 'subscribed' !== $s['status'] ) {
					return self::LEFT;
				}
				return $sure ? self::ON : self::PENDING;
			}
		}
		return $sure ? self::NEVER : self::PENDING;
	}

	public function subscribe( $email, $list, $ctx = array() ) {
		if ( $this->signing_up ) {
			if ( in_array( (string) $list, $this->form_lists, true ) ) {
				return true;
			}
			$person = self::find( $email );
			// The host has just sent its question, and until the answer nothing is sent to any list.
			if ( $person && 'unconfirmed' === $person['status'] ) {
				self::api()->subscribeToList( $person['id'], (int) $list, array( 'send_confirmation_email' => false ) );
				return true;
			}
		}
		return parent::subscribe( $email, $list, $ctx );
	}

	/** An address that is not subscribed at all is still asked to confirm, when the settings of the host say so. */
	protected function add( $email, $list ) {
		$person = self::find( $email );
		if ( $person ) {
			self::api()->subscribeToList( $person['id'], (int) $list );
		} else {
			self::api()->addSubscriber( array( 'email' => $email ), array( (int) $list ) );
		}
		return true;
	}

	/** The interface for other plugins adds subscribers without asking, so take the way of the host's own forms. */
	protected function ask( $email, $list, $fresh ) {
		$way = 'MailPoet\Subscribers\SubscriberActions';
		if ( ! $this->confirms() || ! defined( $way . '::SEGMENTS_TO_CONFIRM' ) ) {
			// Older versions ask everybody but those who are subscribed to another list.
			$asks = $this->confirms() && ! self::is_subscriber( $email );
			return ( $fresh || $asks ) && $this->add( $email, $list );
		}
		\MailPoet\DI\ContainerWrapper::getInstance()->get( $way )->subscribe( array( 'email' => $email ), array( (int) $list ) );
		return true;
	}

	private static function is_subscriber( $email ) {
		$person = self::find( $email );
		return $person && 'subscribed' === $person['status'];
	}

	public function unsubscribe( $email, $list, $ctx = array() ) {
		$person = self::find( $email );
		if ( $person ) {
			self::api()->unsubscribeFromList( $person['id'], (int) $list );
		}
		return true;
	}
}
