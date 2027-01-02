<?php
/**
 * Public side of the withdrawal function: every place that leads to it, the
 * statement, the separate confirmation and the acknowledgement page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Withdrawal_Form {

	const TOKEN_LIFE = 2 * HOUR_IN_SECONDS;

	/** Longest texts. The acknowledgement repeats them and may reach somebody else, so they are short. */
	const MAX_NAME   = 100;
	const MAX_NUMBER = 60;
	const MAX_ITEMS  = 500;

	/** E-mails about orders that no longer have anything to withdraw from. */
	const SKIP_EMAILS = array( 'customer_refunded_order', 'customer_partially_refunded_order', 'customer_cancelled_order', 'customer_failed_order' );

	/** Orders whose button is on the page. */
	private static $shown = array();

	private static $state = array( 'view' => 'form', 'errors' => array(), 'values' => array(), 'order' => null );

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 5 );
		add_shortcode( 'liberonda_privacy_withdrawal_link', array( __CLASS__, 'footer_link' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_footer_link' ), 5 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_entry' ), 5 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou_entry' ), 20 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'list_action' ), 10, 2 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_entry' ), 20, 4 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_note' ), 35 );
	}

	/* ---------- entry points ---------- */

	public static function footer_link() {
		return Liberonda_Privacy_Withdrawal::enabled()
			? '<a class="lbp-withdraw-link" href="' . esc_url( Liberonda_Privacy_Request_Form::url( 'withdrawal' ) ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_button' ) ) . '</a>'
			: '';
	}

	public static function print_footer_link() {
		// The row of all links already holds this one.
		if ( Liberonda_Privacy_Withdrawal::enabled() && Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_footer' ) && ! ( Liberonda_Privacy_Links::shown_in_footer() && Liberonda_Privacy_Blocker::runs() ) ) {
			echo '<div style="padding:14px 20px;text-align:center;font-size:.9em">' . self::footer_link() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
		}
	}

	/**
	 * Whether this visitor may have the personal link: the customer, or somebody
	 * with the key of the order in the address. The details of an order are also
	 * shown to who only knows its number and e-mail address.
	 */
	private static function holds( $order ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- compared only.
		$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wp_unslash( $_GET['key'] ) : '';
		return ( is_user_logged_in() && $order->get_customer_id() === get_current_user_id() )
			|| ( '' !== $key && hash_equals( (string) $order->get_order_key(), $key ) );
	}

	public static function order_entry( $order ) {
		if ( ! $order instanceof WC_Order || isset( self::$shown[ $order->get_id() ] ) || ! Liberonda_Privacy_Withdrawal::available( $order ) ) {
			return;
		}
		self::$shown[ $order->get_id() ] = true;
		Liberonda_Privacy_Request_Form::enqueue();
		echo '<div class="lbp-rq lbp-rq--entry"><p>' . esc_html( self::period_text( $order ) ) . '</p><a class="lbp-rq__button is-quiet" href="' . esc_url( self::holds( $order ) ? Liberonda_Privacy_Withdrawal::link( $order ) : Liberonda_Privacy_Request_Form::url( 'withdrawal' ) ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_button' ) ) . '</a></div>';
	}

	public static function thankyou_entry( $order_id ) {
		self::order_entry( wc_get_order( $order_id ) );
	}

	/** The details of an order use the same list of actions, but have order_entry() already. */
	public static function list_action( $actions, $order ) {
		if ( ! is_view_order_page() && ! is_order_received_page() && self::holds( $order ) && Liberonda_Privacy_Withdrawal::available( $order ) ) {
			$actions['lbp-withdraw'] = array(
				'url'        => Liberonda_Privacy_Withdrawal::link( $order ),
				'name'       => Liberonda_Privacy_Texts::get( 'wd_button' ),
				/* translators: %s: order number. */
				'aria-label' => Liberonda_Privacy_Texts::get( 'wd_button' ) . ' – ' . $order->get_order_number(),
			);
		}
		return $actions;
	}

	public static function email_entry( $order, $sent_to_admin, $plain_text = false, $email = null ) {
		if ( $sent_to_admin || ! Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_emails' ) || ( $email && in_array( $email->id, self::SKIP_EMAILS, true ) ) || ! Liberonda_Privacy_Withdrawal::available( $order ) ) {
			return;
		}
		$label = Liberonda_Privacy_Texts::get( 'wd_button' );
		$link  = Liberonda_Privacy_Withdrawal::link( $order );
		if ( $plain_text ) {
			echo "\n" . esc_html( self::period_text( $order ) . "\n" . $label ) . ': ' . esc_url_raw( $link ) . "\n\n";
			return;
		}
		echo '<p style="margin:16px 0">' . esc_html( self::period_text( $order ) ) . '<br><a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/** Exceptions must be known before the purchase (art. 49(1)(m) of the consumer code). */
	public static function product_note() {
		global $product;
		if ( ! $product instanceof WC_Product || ! Liberonda_Privacy_Withdrawal::enabled() || ! Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_product_note' ) ) {
			return;
		}
		$reason = Liberonda_Privacy_Withdrawal::reason( $product->get_id() );
		if ( $reason ) {
			echo '<p class="lbp-withdraw-note"><small>' . esc_html( Liberonda_Privacy_Request_Mail::text( 'wd_product_note', Liberonda_Privacy_Languages::current(), array( 'reason' => Liberonda_Privacy_Texts::get( 'wx_' . $reason ) ) ) ) . '</small></p>';
		}
	}

	private static function period_text( $order ) {
		$end    = Liberonda_Privacy_Withdrawal::deadline( $order );
		$locale = Liberonda_Privacy_Languages::current();
		if ( '' === $end ) {
			return Liberonda_Privacy_Request_Mail::text( 'wd_open', $locale, array( 'days' => Liberonda_Privacy_Withdrawal::days() ) );
		}
		return Liberonda_Privacy_Request_Mail::text( Liberonda_Privacy_Withdrawal::is_late( $order ) ? 'wd_late' : 'wd_until', $locale, array( 'date' => Liberonda_Privacy_Request_Dates::format( $end ) ) );
	}

	/* ---------- signed data ---------- */

	/** The summary travels in the page, signed, so nothing is stored before the confirmation. */
	private static function seal( $data ) {
		$body = rtrim( strtr( base64_encode( wp_json_encode( $data ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- transport encoding.
		return $body . '.' . hash_hmac( 'sha256', 'wd|' . $body, wp_salt( 'auth' ) );
	}

	/** @return array|null Null when altered or made for somebody else. */
	private static function unseal( $token ) {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', 'wd|' . $parts[0], wp_salt( 'auth' ) ), $parts[1] ) ) {
			return null;
		}
		$data = json_decode( base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- transport encoding.
		return is_array( $data ) && get_current_user_id() === $data['uid'] ? $data : null;
	}

	/* ---------- steps ---------- */

	public static function handle() {
		if ( ! Liberonda_Privacy_Withdrawal::enabled() ) {
			return;
		}
		$action = Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_action' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- both values carry their own signature.
		$link    = isset( $_GET['liberonda_privacy_order'] ) && is_string( $_GET['liberonda_privacy_order'] ) ? wp_unslash( $_GET['liberonda_privacy_order'] ) : '';
		$receipt = isset( $_GET['liberonda_privacy_receipt'] ) && is_string( $_GET['liberonda_privacy_receipt'] ) ? wp_unslash( $_GET['liberonda_privacy_receipt'] ) : '';
		// phpcs:enable
		if ( 'withdraw_review' === $action ) {
			Liberonda_Privacy_Request_Form::no_cache();
			self::review();
		} elseif ( 'withdraw_confirm' === $action || 'withdraw_edit' === $action ) {
			Liberonda_Privacy_Request_Form::no_cache();
			self::confirm( 'withdraw_edit' === $action );
		} elseif ( $receipt ) {
			Liberonda_Privacy_Request_Form::no_cache();
			$row = Liberonda_Privacy_Requests::by_receipt( $receipt );
			if ( $row && 'withdrawal' === $row['type'] ) {
				self::$state = array( 'view' => 'receipt', 'row' => $row ) + self::$state;
			}
		} elseif ( $link ) {
			Liberonda_Privacy_Request_Form::no_cache();
			self::$state['order'] = Liberonda_Privacy_Withdrawal::from_link( $link );
		}
	}

	/** Step 1 sent: check the statement and show the summary. */
	private static function review() {
		$order  = Liberonda_Privacy_Withdrawal::from_link( Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_order' ) );
		$v      = array(
			'name'       => Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_name', false, self::MAX_NAME ),
			'email'      => Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_email', false, 191 ),
			'number'     => $order ? (string) $order->get_order_number() : Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_number', false, self::MAX_NUMBER ),
			'items_text' => $order || ! Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_partial' ) ? '' : Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_items_text', true, self::MAX_ITEMS ),
			'items'      => $order ? self::posted_items( $order ) : array(),
		);
		$errors = array();
		if ( '' === $v['name'] ) {
			$errors['name'] = Liberonda_Privacy_Texts::get( 'rq_err_name' );
		}
		if ( ! is_email( $v['email'] ) || strlen( $v['email'] ) > 190 ) {
			$errors['email'] = Liberonda_Privacy_Texts::get( 'rq_err_email' );
		}
		if ( '' === $v['number'] ) {
			$errors['number'] = Liberonda_Privacy_Texts::get( 'wd_err_order' );
		}
		if ( $order && ! $v['items'] ) {
			$errors['items'] = Liberonda_Privacy_Texts::get( 'wd_err_items' );
		}
		if ( Liberonda_Privacy_Request_Form::trapped() ) {
			$errors['form'] = Liberonda_Privacy_Texts::get( 'rq_err_trap' );
		}
		// A signed link already shows who is writing.
		if ( ! $order && ! $errors ) {
			$errors = array_filter( array( 'captcha' => Liberonda_Privacy_Captcha::check( 'withdrawal' ) ) );
		}
		self::$state = array( 'view' => $errors ? 'form' : 'review', 'errors' => $errors, 'values' => $v, 'order' => $order );
	}

	/** { line id: quantity } chosen for an order, limited to what can be withdrawn. */
	private static function posted_items( $order ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- used as integers only.
		$ticked  = isset( $_POST['liberonda_privacy_item'] ) && is_array( $_POST['liberonda_privacy_item'] ) ? $_POST['liberonda_privacy_item'] : array();
		$numbers = isset( $_POST['liberonda_privacy_qty'] ) && is_array( $_POST['liberonda_privacy_qty'] ) ? $_POST['liberonda_privacy_qty'] : array();
		// phpcs:enable
		$out     = array();
		$partial = Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_partial' );
		foreach ( Liberonda_Privacy_Withdrawal::items( $order ) as $id => $item ) {
			if ( $item['blocked'] || ! $item['left'] || ( $partial && empty( $ticked[ $id ] ) ) ) {
				continue;
			}
			$qty        = $partial && isset( $numbers[ $id ] ) && is_scalar( $numbers[ $id ] ) ? (int) $numbers[ $id ] : $item['left'];
			$out[ $id ] = max( 1, min( $item['left'], $qty ) );
		}
		return $out;
	}

	/** Step 2: the statement counts from the moment this button is pressed. */
	private static function confirm( $edit ) {
		$data = self::unseal( Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_token' ) );
		if ( ! $data ) {
			self::$state['errors']['form'] = Liberonda_Privacy_Texts::get( 'wd_err_expired' );
			return;
		}
		$order  = $data['order'] ? Liberonda_Privacy_Withdrawal::from_link( $data['order'] ) : null;
		$values = array_intersect_key( $data, array_flip( array( 'name', 'email', 'number', 'items_text', 'items' ) ) );
		$back   = function ( $error ) use ( $order, $values ) {
			self::$state = array( 'view' => 'form', 'errors' => array_filter( array( 'form' => $error ) ), 'values' => $values, 'order' => $order );
		};
		if ( $edit ) {
			$back( '' );
			return;
		}
		// Pressing the button twice shows the first statement; store() settles a tie.
		$row = Liberonda_Privacy_Requests::find( 'token', hash( 'sha256', $data['uuid'] ) );
		$new = false;
		if ( ! $row ) {
			if ( $data['exp'] < time() ) {
				$back( Liberonda_Privacy_Texts::get( 'wd_err_expired' ) );
				return;
			}
			// Written before the check was switched on.
			if ( ! $order && empty( $data['checked'] ) && Liberonda_Privacy_Captcha::needed( 'withdrawal' ) ) {
				$back( Liberonda_Privacy_Texts::get( 'wd_err_expired' ) );
				return;
			}
			// The register has room for every customer, not for everything a robot can send.
			if ( ! $order && ! Liberonda_Privacy_REST::throttle( 'withdrawal', 60 ) ) {
				$back( Liberonda_Privacy_Request_Mail::text( 'rq_err_many', Liberonda_Privacy_Languages::current() ) );
				return;
			}
			$own = $order && get_current_user_id() && $order->get_customer_id() === get_current_user_id();
			$row = Liberonda_Privacy_Withdrawal::store( $values + array( 'order' => $order, 'uuid' => $data['uuid'], 'via' => $own ? 'account' : ( $order ? 'link' : 'guest' ) ) );
			if ( is_wp_error( $row ) ) {
				$back( $row->get_error_message() );
				return;
			}
			$new = $row && empty( $row['existing'] );
		}
		if ( ! $row ) {
			$back( Liberonda_Privacy_Texts::get( 'wd_err_expired' ) );
			return;
		}
		wp_safe_redirect( add_query_arg( 'liberonda_privacy_receipt', Liberonda_Privacy_Requests::receipt( $row ), Liberonda_Privacy_Request_Form::here( 'withdrawal' ) ) . '#lbp-withdrawal' );
		// Only the click that stored the statement sends the messages.
		if ( $new ) {
			self::end_response();
			Liberonda_Privacy_Withdrawal::deliver( $row['id'] );
		}
		exit;
	}

	/** Give the visitor the answer and go on working: how long the rest takes says something about the order. */
	private static function end_response() {
		ignore_user_abort( true );
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
			return;
		}
		if ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
			return;
		}
		while ( ob_get_level() && ob_end_clean() ) {
			continue;
		}
		if ( ! headers_sent() ) {
			header( 'Content-Encoding: none' );
			header( 'Content-Length: 0' );
			header( 'Connection: close' );
		}
		flush();
	}

	/* ---------- output ---------- */

	public static function render() {
		if ( ! Liberonda_Privacy_Withdrawal::enabled() ) {
			return '';
		}
		Liberonda_Privacy_Request_Form::enqueue();
		$s = self::$state;
		if ( 'review' === $s['view'] ) {
			$out = self::review_html( $s );
		} elseif ( 'receipt' === $s['view'] ) {
			$out = self::receipt_html( $s['row'] );
		} elseif ( $s['order'] ) {
			$out = self::order_form( $s );
		} else {
			$out = self::start( $s );
		}
		return '<div class="lbp-rq' . Liberonda_Privacy_Languages::mark_class() . '" id="lbp-withdrawal"' . Liberonda_Privacy_Languages::mark() . '>' . $out . '</div>';
	}

	private static function open_form( $action, $class = '' ) {
		return '<form method="post" action="' . esc_url( Liberonda_Privacy_Request_Form::here( 'withdrawal' ) ) . '#lbp-withdrawal" class="lbp-rq__form' . esc_attr( $class ) . '"><input type="hidden" name="liberonda_privacy_action" value="' . esc_attr( $action ) . '">';
	}

	/** No order chosen yet: the customer's own orders, and a form for any order. */
	private static function start( $s ) {
		$user  = wp_get_current_user();
		$cards = $user->exists() ? self::order_cards( $user->ID ) : '';
		$form  = self::open_form( 'withdraw_review' ) . self::person_fields( $s, $user->display_name, $user->user_email, self::number_field( $s ) )
			. ( Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_partial' ) ? Liberonda_Privacy_Request_Form::field( array( 'name' => 'liberonda_privacy_items_text', 'type' => 'textarea', 'label' => Liberonda_Privacy_Texts::get( 'wd_items_text' ), 'help' => Liberonda_Privacy_Texts::get( 'wd_items_text_help' ), 'max' => self::MAX_ITEMS, 'value' => isset( $s['values']['items_text'] ) ? $s['values']['items_text'] : '', 'optional' => true ) ) : '' )
			. Liberonda_Privacy_Captcha::html( 'withdrawal', isset( $s['errors']['captcha'] ) ? $s['errors']['captcha'] : '' ) . self::submit_html();
		$out   = '<p class="lbp-rq__intro">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_intro' ) ) . '</p>' . Liberonda_Privacy_Request_Form::errors_notice( $s['errors'] );
		if ( $cards ) {
			$open = $s['errors'] || $s['values'] ? ' open' : '';
			return $out . '<h2>' . esc_html( Liberonda_Privacy_Texts::get( 'wd_your_orders' ) ) . '</h2>' . $cards . '<details class="lbp-rq__more"' . $open . '><summary>' . esc_html( Liberonda_Privacy_Texts::get( 'wd_other_order' ) ) . '</summary>' . $form . '</details>';
		}
		return $out . $form;
	}

	/** Orders of a customer that can be withdrawn from, each with its button. */
	public static function order_cards( $user_id ) {
		$out = '';
		foreach ( Liberonda_Privacy_Withdrawal::open_orders( $user_id ) as $order ) {
			$names = array();
			foreach ( Liberonda_Privacy_Withdrawal::items( $order ) as $item ) {
				$names[] = $item['name'];
			}
			$out .= '<li class="lbp-rq__order"><div><strong>' . esc_html( self::order_title( $order ) ) . '</strong><span>' . esc_html( implode( ', ', $names ) ) . '</span><small>' . esc_html( self::period_text( $order ) ) . '</small></div>'
				. '<a class="lbp-rq__button is-quiet" href="' . esc_url( Liberonda_Privacy_Withdrawal::link( $order ) ) . '" aria-label="' . esc_attr( Liberonda_Privacy_Texts::get( 'wd_button' ) . ' – ' . self::order_title( $order ) ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_button' ) ) . '</a></li>';
		}
		return $out ? '<ul class="lbp-rq__orders">' . $out . '</ul>' : '';
	}

	private static function order_title( $order ) {
		$created = $order->get_date_created();
		return Liberonda_Privacy_Request_Mail::text( 'wd_order_line', Liberonda_Privacy_Languages::current(), array(
			'number' => $order->get_order_number(),
			'date'   => $created ? Liberonda_Privacy_Request_Dates::format( gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ) ) : '',
		) );
	}

	private static function number_field( $s ) {
		return Liberonda_Privacy_Request_Form::field( array( 'name' => 'liberonda_privacy_number', 'label' => Liberonda_Privacy_Texts::get( 'wd_order' ), 'help' => Liberonda_Privacy_Texts::get( 'wd_order_help' ), 'max' => self::MAX_NUMBER, 'value' => isset( $s['values']['number'] ) ? $s['values']['number'] : '', 'required' => true, 'error' => isset( $s['errors']['number'] ) ? $s['errors']['number'] : '' ) );
	}

	/** Only what the law allows to ask: name, contract and address for the acknowledgement. */
	private static function person_fields( $s, $name, $email, $before = '' ) {
		$v = $s['values'] + array( 'name' => $name, 'email' => $email );
		$e = $s['errors'];
		return $before . '<div class="lbp-rq__pair">'
			. Liberonda_Privacy_Request_Form::field( array( 'name' => 'liberonda_privacy_name', 'label' => Liberonda_Privacy_Texts::get( 'rq_name' ), 'value' => $v['name'], 'max' => self::MAX_NAME, 'required' => true, 'autocomplete' => 'name', 'error' => isset( $e['name'] ) ? $e['name'] : '' ) )
			. Liberonda_Privacy_Request_Form::field( array( 'name' => 'liberonda_privacy_email', 'type' => 'email', 'label' => Liberonda_Privacy_Texts::get( 'rq_email' ), 'value' => $v['email'], 'required' => true, 'autocomplete' => 'email', 'help' => Liberonda_Privacy_Texts::get( 'wd_email_help' ), 'error' => isset( $e['email'] ) ? $e['email'] : '' ) )
			. '</div>';
	}

	private static function submit_html() {
		return Liberonda_Privacy_Request_Form::trap()
			. ( 'both' === Liberonda_Privacy_Settings::get( 'profile', 'sells_to' ) ? '<p class="lbp-rq__legal">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_consumers' ) ) . '</p>' : '' )
			. '<button type="submit" class="lbp-rq__button">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_continue' ) ) . '</button></form>';
	}

	private static function order_form( $s ) {
		$order   = $s['order'];
		$items   = Liberonda_Privacy_Withdrawal::items( $order );
		$partial = Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_partial' );
		$out     = '<h2>' . esc_html( self::order_title( $order ) ) . '</h2>';
		$free    = array_filter( $items, function ( $i ) {
			return ! $i['blocked'] && $i['left'] > 0;
		} );
		if ( $free && ! in_array( $order->get_status(), Liberonda_Privacy_Withdrawal::CLOSED_STATUSES, true ) ) {
			$late = Liberonda_Privacy_Withdrawal::is_late( $order );
			$out .= $late ? Liberonda_Privacy_Request_Form::notice( 'info', self::period_text( $order ) ) : '<p class="lbp-rq__intro">' . esc_html( self::period_text( $order ) ) . '</p>';
		} else {
			return $out . Liberonda_Privacy_Request_Form::notice( 'info', Liberonda_Privacy_Texts::get( 'wd_none_left' ) ) . self::items_html( array_filter( $items, function ( $i ) {
				return $i['blocked'];
			} ), array(), false );
		}
		$chosen = isset( $s['values']['items'] ) ? $s['values']['items'] : wp_list_pluck( $free, 'left' );
		return $out . Liberonda_Privacy_Request_Form::errors_notice( $s['errors'] ) . self::open_form( 'withdraw_review' )
			. '<input type="hidden" name="liberonda_privacy_order" value="' . esc_attr( self::order_token( $order ) ) . '">'
			. '<fieldset class="lbp-rq__items' . ( isset( $s['errors']['items'] ) ? ' is-wrong' : '' ) . '"><legend>' . esc_html( Liberonda_Privacy_Texts::get( 'wd_items' ) ) . '</legend>'
			. ( $partial ? '<p class="lbp-rq__help">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_items_help' ) ) . '</p>' : '' )
			. self::items_html( $items, $chosen, $partial ) . '</fieldset>'
			. self::person_fields( $s, trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ), $order->get_billing_email() )
			. self::submit_html();
	}

	private static function order_token( $order ) {
		parse_str( (string) wp_parse_url( Liberonda_Privacy_Withdrawal::link( $order ), PHP_URL_QUERY ), $query );
		return $query['liberonda_privacy_order'];
	}

	private static function items_html( $items, $chosen, $selectable ) {
		$out = '';
		foreach ( $items as $id => $item ) {
			$uid  = wp_unique_id( 'lbp-i-' );
			$note = $item['reason'] ? '<small>' . esc_html( Liberonda_Privacy_Request_Mail::text( 'wd_product_note', Liberonda_Privacy_Languages::current(), array( 'reason' => Liberonda_Privacy_Texts::get( 'wx_' . $item['reason'] ) ) ) ) . '</small>' : '';
			if ( $item['blocked'] || ! $item['left'] ) {
				if ( $item['blocked'] ) {
					$out .= '<li class="is-off"><span class="lbp-rq__name">' . esc_html( $item['name'] ) . $note . '</span></li>';
				}
				continue;
			}
			if ( ! $selectable ) {
				$out .= '<li><span class="lbp-rq__name">' . esc_html( $item['left'] . ' × ' . $item['name'] ) . $note . '</span></li>';
				continue;
			}
			$qty  = isset( $chosen[ $id ] ) ? $chosen[ $id ] : $item['left'];
			$out .= '<li><input type="checkbox" id="' . esc_attr( $uid ) . '" name="liberonda_privacy_item[' . (int) $id . ']" value="1"' . checked( isset( $chosen[ $id ] ), true, false ) . '><label class="lbp-rq__name" for="' . esc_attr( $uid ) . '">' . esc_html( $item['name'] ) . $note . '</label>'
				. ( $item['left'] > 1 ? '<span class="lbp-rq__qty"><label for="' . esc_attr( $uid ) . '-q">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_quantity' ) ) . '<span class="lbp-rq__sr"> ' . esc_html( $item['name'] ) . '</span></label><input type="number" id="' . esc_attr( $uid ) . '-q" name="liberonda_privacy_qty[' . (int) $id . ']" min="1" max="' . (int) $item['left'] . '" value="' . (int) $qty . '"><span aria-hidden="true">/ ' . (int) $item['left'] . '</span></span>' : '' ) . '</li>';
		}
		return $out ? '<ul class="lbp-rq__list">' . $out . '</ul>' : '';
	}

	private static function review_html( $s ) {
		$v     = $s['values'];
		$order = $s['order'];
		$lines = array();
		if ( $order ) {
			$items = Liberonda_Privacy_Withdrawal::items( $order );
			foreach ( $v['items'] as $id => $qty ) {
				$lines[] = $qty . ' × ' . $items[ $id ]['name'];
			}
		} else {
			$lines[] = $v['items_text'] ? $v['items_text'] : Liberonda_Privacy_Texts::get( 'wd_whole' );
		}
		$facts = array(
			'wd_order' => $order ? self::order_title( $order ) : $v['number'],
			'wd_items' => implode( "\n", $lines ),
			'rq_name'  => $v['name'],
			'rq_email' => $v['email'],
		);
		$rows  = '';
		foreach ( $facts as $key => $value ) {
			$rows .= '<div><dt>' . esc_html( Liberonda_Privacy_Texts::get( $key ) ) . '</dt><dd>' . nl2br( esc_html( $value ) ) . '</dd></div>';
		}
		$token = '<input type="hidden" name="liberonda_privacy_token" value="' . esc_attr( self::seal( $v + array(
			'order' => $order ? self::order_token( $order ) : '',
			'uuid'  => wp_generate_uuid4(),
			'uid'   => get_current_user_id(),
			'exp'   => time() + self::TOKEN_LIFE,
			'checked' => ! $order && Liberonda_Privacy_Captcha::needed( 'withdrawal' ), // The summary appears only after the check.
		) ) ) . '">';
		return '<h2 tabindex="-1" data-lbp-focus>' . esc_html( Liberonda_Privacy_Texts::get( 'wd_summary' ) ) . '</h2><p>' . esc_html( Liberonda_Privacy_Texts::get( 'wd_statement' ) ) . '</p><dl class="lbp-rq__facts">' . $rows . '</dl>'
			. '<div class="lbp-rq__actions">'
			. self::open_form( 'withdraw_confirm', ' is-inline' ) . $token . '<button type="submit" class="lbp-rq__button">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_confirm' ) ) . '</button></form>'
			. self::open_form( 'withdraw_edit', ' is-inline' ) . $token . '<button type="submit" class="lbp-rq__button is-quiet">' . esc_html( Liberonda_Privacy_Texts::get( 'wd_back' ) ) . '</button></form></div>';
	}

	private static function receipt_html( $row ) {
		// Whether a message left depends on the order, and a stranger must not learn that it exists.
		$failed = Liberonda_Privacy_Withdrawal::is_proven( $row ) && array_intersect( array( 'mail_failed', 'mail_later' ), $row['data']['flags'] );
		$text   = Liberonda_Privacy_Request_Mail::text( $failed ? 'wd_receipt_nomail' : 'wd_receipt_text', Liberonda_Privacy_Languages::current(), array( 'date' => Liberonda_Privacy_Request_Dates::format( $row['received_at'], '', true ) ) );
		return Liberonda_Privacy_Request_Form::notice( $failed ? 'info' : 'ok', Liberonda_Privacy_Texts::get( 'wd_receipt_title' ), $text )
			. '<div class="lbp-rq__receipt"><p><strong>' . esc_html( Liberonda_Privacy_Texts::get( 'wd_ref' ) . ': ' . $row['reference'] ) . '</strong></p><p>' . nl2br( esc_html( $row['statement'] ) ) . '</p></div>'
			. '<p>' . esc_html( Liberonda_Privacy_Texts::get( Liberonda_Privacy_Withdrawal::next_text( $row ) ) ) . '</p>'
			. '<button type="button" class="lbp-rq__button is-quiet" data-lbp-print hidden>' . esc_html( Liberonda_Privacy_Texts::get( 'wd_print' ) ) . '</button>';
	}
}
