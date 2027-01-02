<?php
/**
 * The Newsletter plugin: its sign-up forms and its lists.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Newsletter extends Liberonda_Privacy_Audience {

	/** Being a subscriber at all, whatever the lists. */
	const EVERYTHING = 'all';

	/** Id of the subscriber the host knew before this sign-up. */
	private $former = 0;

	/** Questions sent in this request, per address and form: array( entry of the host, subscription ). */
	private $asked = array();

	/** Form the present sign-up comes from. */
	private $form = '';

	public function key() {
		return 'newsletter';
	}

	public function name() {
		return 'Newsletter';
	}

	public function available() {
		return class_exists( 'Newsletter' ) && class_exists( 'TNP' ) && defined( 'NEWSLETTER_VERSION' ) && version_compare( NEWSLETTER_VERSION, '8.0', '>=' );
	}

	protected function hooks() {
		add_filter( 'do_shortcode_tag', array( $this, 'fill' ) );
		add_filter( 'render_block', array( $this, 'fill' ) );
		add_filter( 'the_content', array( $this, 'fill' ), 9999 );
		add_filter( 'widget_display_callback', array( $this, 'fill_widget' ), 99, 3 );
		add_action( 'wp_enqueue_scripts', array( $this, 'prepare_popup' ), 99 );
		add_action( 'newsletter_action', array( $this, 'before_action' ), 1 );
		add_filter( 'newsletter_subscription', array( $this, 'prepare' ), 10, 2 );
		add_action( 'newsletter_user_subscribed', array( $this, 'save' ) );
		add_action( 'newsletter_user_confirmed', array( $this, 'on_confirmed' ) );
		add_action( 'newsletter_user_unsubscribed', array( $this, 'left' ) );
		add_action( 'newsletter_unsubscribed', array( $this, 'left' ) );
	}

	/** Add the boxes to every sign-up form in the markup that does not have them yet. */
	public function fill( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, '<form' ) || ! preg_match( '/[?;&](?:amp;|#038;)?na=(?:s|sa|subscribe|ajaxsub)\b/', $html ) ) {
			return $html;
		}
		return preg_replace_callback( '/<form\b[^>]*[?;&](?:amp;|#038;)?na=(?:s|sa|subscribe|ajaxsub)["\'].*?<\/form>/s', function ( $m ) {
			return false !== strpos( $m[0], 'data-lbp-source' ) ? $m[0]
				: self::before_submit( $m[0], $this->markup(), '/<div class="tnp-field tnp-field-button/' );
		}, $html );
	}

	/** The host's anti-spam page sends the form again and breaks on lists inside lists. */
	private function markup() {
		return $this->html( '', array( 'seen_name' => Liberonda_Privacy_Consent_Renderer::FIELD . '[_seen]' ) );
	}

	/** Classic widgets print directly, so print them here instead. */
	public function fill_widget( $settings, $widget, $args ) {
		if ( false === $settings || 0 !== strpos( $widget->id_base, 'newsletterwidget' ) ) {
			return $settings;
		}
		ob_start();
		$widget->widget( $args, $settings );
		echo $this->fill( ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput -- markup of the widget itself.
		return false;
	}

	/** The popup form is fetched later, without its styles. */
	public function prepare_popup() {
		if ( wp_script_is( 'newsletter-popup' ) && Liberonda_Privacy_Consents::for_location( $this->key() ) ) {
			Liberonda_Privacy_Consent_Renderer::enqueue();
		}
	}

	public function before_action( $action ) {
		if ( 'popup' === $action ) {
			ob_start( array( $this, 'fill' ) );
			return;
		}
		if ( ! in_array( $action, array( 's', 'subscribe', 'sa', 'ajaxsub' ), true ) ) {
			return;
		}
		$errors = $this->errors();
		if ( ! $errors ) {
			return;
		}
		$message = esc_html( implode( ' ', $errors ) );
		if ( in_array( $action, array( 'sa', 'ajaxsub' ), true ) ) {
			status_header( 400 );
			echo '<p role="alert">' . $message . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			exit;
		}
		wp_die( $message, '', array( 'response' => 400, 'back_link' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	}

	/**
	 * Before the host acts on its own form: add the lists of the ticked boxes, so
	 * that they wait for the confirmation together with the rest.
	 */
	public function prepare( $subscription, $existing = null ) {
		if ( ! $subscription || ! $this->is_own_form() ) {
			return $subscription;
		}
		$this->former = $existing && TNP_User::STATUS_NOT_CONFIRMED !== $existing->status ? (int) $existing->id : 0;
		$state        = Liberonda_Privacy_Records::state( $subscription->data->email );
		$values       = Liberonda_Privacy_Consent_Renderer::posted();
		foreach ( Liberonda_Privacy_Consents::for_location( $this->key() ) as $item ) {
			if ( empty( $values[ $item['id'] ] ) || 'consent' !== $item['kind'] ) {
				continue;
			}
			foreach ( wp_list_filter( $item['connect'], array( 'provider' => $this->key() ) ) as $c ) {
				if ( self::EVERYTHING !== $c['list'] ) {
					$subscription->data->lists[ (string) (int) $c['list'] ] = 1;
				}
			}
			if ( isset( $state[ $item['id'] ] ) && 'withdrawn' === $state[ $item['id'] ]['action'] ) {
				$subscription->optin = 'double';
			}
		}
		return $subscription;
	}

	public function on_confirmed( $user ) {
		if ( is_object( $user ) ) {
			$this->confirmed( $user->email );
		}
	}

	public function save( $user ) {
		// The host fires the same event for people added by code.
		if ( $this->is_own_form() ) {
			// A subscriber the host does not recognise gets a second, temporary entry.
			$this->known = $this->former && (int) $user->id !== $this->former;
			$this->record_signup( '', array(
				'source_title' => $this->name(),
				'email'        => $user->email,
				// phpcs:ignore WordPress.Security.NonceVerification -- public form without nonce.
				'page_url'     => isset( $_POST['nhr'] ) ? esc_url_raw( wp_unslash( $_POST['nhr'] ) ) : '',
			) );
		}
	}

	private function is_own_form() {
		// phpcs:ignore WordPress.Security.NonceVerification -- public form without nonce.
		return ! $this->signing_up && isset( $_REQUEST['na'] ) && in_array( $_REQUEST['na'], array( 's', 'subscribe', 'sa', 'ajaxsub' ), true );
	}

	public function left( $user ) {
		if ( is_object( $user ) ) {
			$this->withdrawn( $user->email );
		}
	}

	protected function confirms() {
		return (bool) NewsletterSubscription::instance()->is_double_optin();
	}

	public function lists() {
		$out = array( self::EVERYTHING => __( 'Subscribers, no particular list', 'liberonda-privacy' ) );
		foreach ( Newsletter::instance()->get_lists() as $list ) {
			$out[ $list->id ] = $list->name;
		}
		return $out;
	}

	/** The host keeps no trace of lists somebody left, so not being on one counts as having left. */
	public function standing( $email, $list ) {
		$user = is_email( $email ) ? Newsletter::instance()->get_user( $email ) : null;
		if ( ! $user ) {
			return self::UNKNOWN;
		}
		if ( TNP_User::STATUS_NOT_CONFIRMED === $user->status ) {
			return self::PENDING;
		}
		$field = 'list_' . (int) $list;
		$on    = TNP_User::STATUS_CONFIRMED === $user->status && ( self::EVERYTHING === $list || ! empty( $user->$field ) );
		return $on ? self::ON : self::LEFT;
	}

	public function subscribe( $email, $list, $ctx = array() ) {
		// See prepare().
		$this->form = isset( $ctx['submission'] ) ? (string) $ctx['submission'] : '';
		return $this->signing_up || parent::subscribe( $email, $list, $ctx );
	}

	protected function add( $email, $list ) {
		$user = Newsletter::instance()->get_user( $email );
		if ( ! $user || TNP_User::STATUS_CONFIRMED !== $user->status ) {
			return $this->ask( $email, $list, true );
		}
		if ( self::EVERYTHING !== $list ) {
			Newsletter::instance()->set_user_list( $user, (int) $list, 1 );
		}
		return true;
	}

	protected function ask( $email, $list, $fresh ) {
		$key = strtolower( $email ) . '|' . $this->form;
		if ( '' !== $this->form && isset( $this->asked[ $key ] ) ) {
			return $this->ask_also( $this->asked[ $key ], $list );
		}
		$new              = NewsletterSubscription::instance()->get_default_subscription();
		$new->data->email = $email;
		$new->if_exists   = TNP_Subscription::EXISTING_DOUBLE_OPTIN;
		$new->optin       = 'double';
		$new->send_emails = true;
		$new->spamcheck   = false;
		if ( self::EVERYTHING !== $list ) {
			$new->data->lists[ (string) (int) $list ] = 1;
		}
		$user = TNP::subscribe( $new );
		if ( ! is_object( $user ) || is_wp_error( $user ) ) {
			return false;
		}
		$this->asked[ $key ] = array( $user, $new );
		return true;
	}

	/** One form, one message: a further list joins the question already sent. */
	private function ask_also( $asked, $list ) {
		list( $entry, $subscription ) = $asked;
		if ( self::EVERYTHING === $list ) {
			return true;
		}
		$host = NewsletterSubscription::instance();
		$user = $host->get_user( $entry->id );
		if ( ! $user ) {
			return false;
		}
		if ( TNP_User::STATUS_NOT_CONFIRMED === $user->status ) {
			$host->set_user_list( $user, (int) $list, 1 );
			return true;
		}
		// The host keeps what somebody it already knows has asked for next to the entry, until the click.
		$subscription->data->lists[ (string) (int) $list ] = 1;
		$host->save_user_subscription( $user->id, $subscription );
		return true;
	}

	public function unsubscribe( $email, $list, $ctx = array() ) {
		if ( self::EVERYTHING === $list ) {
			TNP::unsubscribe( array( 'email' => $email ) );
			return true;
		}
		$user = Newsletter::instance()->get_user( $email );
		if ( $user ) {
			Newsletter::instance()->set_user_list( $user, (int) $list, 0 );
		}
		return true;
	}
}
