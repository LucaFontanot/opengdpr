<?php
/**
 * Privacy area of a person: current consents, cookie choices, data requests,
 * withdrawals and history. A tab of the WooCommerce account and, on any other
 * site, the shortcode [liberonda_privacy_account].
 *
 * Anybody can register with somebody else's address. What was recorded under
 * an address without a login is therefore shown only after the account has
 * opened a link sent there; until then, only what the account itself did. For
 * the same reason consents can be changed only after that: every change counts
 * for the address, and lists connected to it follow.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Account {

	const ENDPOINT = 'privacy-consent';

	/** User meta: the address the person has proved to read. A new address has to be proved again. */
	const META_EMAIL = '_liberonda_privacy_verified_email';

	/** Requests offered as one-click buttons; the others have the full form. */
	const QUICK = array( 'access', 'erasure' );

	public static function init() {
		add_action( 'liberonda_privacy_register_endpoints', array( __CLASS__, 'add_endpoint' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_var' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'print_tab' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 5 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/* ---------- account tab ---------- */

	/** At activation the shop plugin has already registered its endpoints without ours. */
	public static function add_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public static function query_var( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public static function menu( $items ) {
		if ( ! Liberonda_Privacy_Settings::get( 'requests', 'account_tab' ) ) {
			return $items;
		}
		$tab    = array( self::ENDPOINT => Liberonda_Privacy_Texts::get( 'ac_tab' ) );
		$logout = array_search( 'customer-logout', array_keys( $items ), true );
		return false === $logout ? $items + $tab : array_slice( $items, 0, $logout, true ) + $tab + array_slice( $items, $logout, null, true );
	}

	public static function title() {
		return Liberonda_Privacy_Texts::get( 'ac_tab' );
	}

	public static function print_tab() {
		if ( Liberonda_Privacy_Settings::get( 'requests', 'account_tab' ) ) {
			echo self::render( wc_get_account_endpoint_url( self::ENDPOINT ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
		}
	}

	public static function render_shortcode() {
		$id = get_queried_object_id();
		return self::render( is_singular() && $id ? get_permalink( $id ) : home_url( '/' ) );
	}

	/* ---------- whose address ---------- */

	public static function is_verified( $user ) {
		$proved = (string) get_user_meta( $user->ID, self::META_EMAIL, true );
		return '' !== $proved && strtolower( $user->user_email ) === $proved;
	}

	/** Address to search records by, '' while it is not proved. */
	private static function proved_email( $user ) {
		return self::is_verified( $user ) ? $user->user_email : '';
	}

	/** Account that has proved to own an address, or 0. */
	public static function owner_of( $email ) {
		$user = is_email( $email ) ? get_user_by( 'email', $email ) : false;
		return $user && self::is_verified( $user ) ? $user->ID : 0;
	}

	/**
	 * A link sent to $email was opened. It proves the address of an account only
	 * if that account is logged in: otherwise the owner of a mailbox could be
	 * brought to approve an account somebody else opened with it.
	 */
	public static function confirmed_by_mail( $email, $user_id ) {
		$user = wp_get_current_user();
		if ( $user->exists() && $user->ID === (int) $user_id && strtolower( $user->user_email ) === strtolower( $email ) ) {
			update_user_meta( $user->ID, self::META_EMAIL, strtolower( $email ) );
			return true;
		}
		return false;
	}

	private static function address_token( $user, $expires ) {
		return $expires . '.' . hash_hmac( 'sha256', 'address|' . $user->ID . '|' . strtolower( $user->user_email ) . '|' . $expires, wp_salt( 'auth' ) );
	}

	private static function send_address_link( $user, $url ) {
		if ( ! Liberonda_Privacy_Request_Mail::quota( 'address', $user->user_email, 5 ) ) {
			return false;
		}
		$l    = Liberonda_Privacy_Languages::current();
		$link = add_query_arg( 'liberonda_privacy_confirm', self::address_token( $user, time() + DAY_IN_SECONDS ), $url );
		return Liberonda_Privacy_Request_Mail::send( $user->user_email, Liberonda_Privacy_Request_Mail::text( 'em_address_s', $l ), array(
			array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_hello_plain', $l ) ),
			array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_address_b', $l ) ),
			array( 'button', Liberonda_Privacy_Request_Mail::text( 'em_address_btn', $l ), $link ),
			array( 'small', Liberonda_Privacy_Request_Mail::text( 'em_verify_n', $l ) ),
		), $l );
	}

	private static function valid_token( $user, $token ) {
		// Not a cast of the whole: PHP would read a signature like "1e6…" as an exponent.
		$expires = (int) strtok( $token, '.' );
		return $expires > time() && hash_equals( self::address_token( $user, $expires ), $token );
	}

	/** Opened from the message. Logged-out people keep the address and log in first. */
	private static function confirm_address( $token ) {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			if ( function_exists( 'wc_add_notice' ) && function_exists( 'is_account_page' ) && is_account_page() ) {
				wc_add_notice( Liberonda_Privacy_Texts::get( 'ac_login' ), 'notice' );
			}
			return;
		}
		$ok = self::valid_token( $user, $token ) && self::confirmed_by_mail( $user->user_email, $user->ID );
		self::back( $ok ? 'confirmed' : 'bad_link' );
	}

	private static function back( $done ) {
		// The form posts to the page it is on, and the link opens it.
		wp_safe_redirect( add_query_arg( 'liberonda_privacy_ok', $done, remove_query_arg( 'liberonda_privacy_confirm' ) ) . '#lbp-account' );
		exit;
	}

	/* ---------- consents ---------- */

	/**
	 * Optional consents and objections of a person, with their present state.
	 *
	 * @return array[] { item, label, given: bool, date: UTC or '', user_id: account on the last entry }
	 */
	public static function optional_consents( $email, $user_id = 0 ) {
		$state = Liberonda_Privacy_Records::state( $email, $user_id );
		$out   = array();
		foreach ( Liberonda_Privacy_Consents::all() as $item ) {
			$row = isset( $state[ $item['id'] ] ) ? $state[ $item['id'] ] : null;
			unset( $state[ $item['id'] ] );
			// Consents tied to one situation are shown only to those who gave them.
			$general = $item['active'] && in_array( $item['purpose'], array( 'marketing', 'profiling', 'third_party', 'custom' ), true );
			if ( in_array( $item['kind'], array( 'consent', 'objection' ), true ) && ( $row || $general ) ) {
				$out[] = self::consent_entry( $item, $row, Liberonda_Privacy_Label::text( Liberonda_Privacy_Consents::localized( $item, 'label' ), false ) );
			}
		}
		// A consent given with an item that was deleted later must still be withdrawable.
		foreach ( $state as $id => $row ) {
			if ( 'consent' === $row['kind'] && 'given' === $row['action'] ) {
				$text  = self::without_urls( $row['text'] );
				$item  = Liberonda_Privacy_Consents::sanitize( array( 'id' => $id, 'kind' => 'consent', 'purpose' => $row['purpose'], 'label' => array( Liberonda_Privacy_Languages::current() => $text ) ) );
				$out[] = self::consent_entry( array( 'version' => (int) $row['item_version'] ) + $item, $row, $text );
			}
		}
		return $out;
	}

	private static function consent_entry( $item, $row, $label ) {
		return array(
			'item'    => $item,
			'label'   => $label,
			// For an objection, on means that the person said no.
			'given'   => $row && ( 'objection' === $item['kind'] ? 'objected' : 'given' ) === $row['action'],
			'date'    => $row ? Liberonda_Privacy_Records::when( $row ) : '',
			'user_id' => $row ? (int) $row['user_id'] : 0,
		);
	}

	private static function without_urls( $text ) {
		return trim( preg_replace( '/ \((?:https?:|mailto:)[^)\s]*\)/', '', (string) $text ) );
	}

	/**
	 * One switch for all items that say the same thing to the reader, such as the
	 * newsletter box of a form and that of the checkout. On when any of them stands.
	 *
	 * @return array[] { ids, item: the first of them, label, given, date }
	 */
	private static function switches( $user ) {
		$out = array();
		foreach ( self::optional_consents( self::proved_email( $user ), $user->ID ) as $c ) {
			$key = $c['item']['purpose'] . '|' . $c['item']['kind'] . '|' . mb_strtolower( trim( preg_replace( '/\s+/u', ' ', $c['label'] ) ) );
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array( 'ids' => array( $c['item']['id'] ) ) + $c;
				continue;
			}
			$s = &$out[ $key ];
			if ( $c['item']['active'] && ! $s['item']['active'] ) {
				$s['item'] = $c['item'];
				array_unshift( $s['ids'], $c['item']['id'] );
			} else {
				$s['ids'][] = $c['item']['id'];
			}
			if ( $c['given'] === $s['given'] ? $c['date'] > $s['date'] : $c['given'] ) {
				$s['date'] = $c['date'];
			}
			$s['given'] = $s['given'] || $c['given'];
			unset( $s );
		}
		return array_values( $out );
	}

	/**
	 * Turn a switch of the current user on or off.
	 *
	 * Off ends every item that stands. On gives the first one only: a consent must
	 * not reach further than needed. An objection is the opposite: it is recorded
	 * for all, so that no list goes on writing.
	 *
	 * @param string[] $ids Items behind the switch.
	 * @return array|null The first item, or null when they are not theirs to change.
	 */
	private static function set_consent( $ids, $given ) {
		$user  = wp_get_current_user();
		if ( ! self::is_verified( $user ) ) {
			return null;
		}
		$ctx   = array( 'source' => 'account', 'user_id' => $user->ID, 'email' => $user->user_email, 'page_url' => wp_get_raw_referer() );
		$found = array();
		foreach ( self::optional_consents( self::proved_email( $user ), $user->ID ) as $c ) {
			$at = array_search( $c['item']['id'], $ids, true );
			if ( false !== $at ) {
				$found[ $at ] = $c;
			}
		}
		if ( ! $found ) {
			return null;
		}
		ksort( $found );
		$first = reset( $found );
		$on    = array_filter( $found, function ( $c ) {
			return $c['given'];
		} );
		if ( ! $given ) {
			foreach ( $on as $c ) {
				if ( 'objection' === $c['item']['kind'] ) {
					Liberonda_Privacy_Records::lift( $c['item'], $ctx );
				} else {
					Liberonda_Privacy_Records::withdraw( $c['item'], $ctx );
				}
			}
		} elseif ( 'objection' === $first['item']['kind'] ) {
			foreach ( array_diff_key( $found, $on ) as $c ) {
				Liberonda_Privacy_Records::log( array( $c['item'] ), array( $c['item']['id'] => true ), $ctx );
			}
		} elseif ( ! $on ) {
			Liberonda_Privacy_Records::log( array( $first['item'] ), array( $first['item']['id'] => true ), $ctx );
		}
		return $first['item'];
	}

	private static function state_text( $item, $given, $utc ) {
		if ( 'objection' === $item['kind'] ) {
			return $given ? Liberonda_Privacy_Request_Mail::text( 'ac_on_since', Liberonda_Privacy_Languages::current(), array( 'date' => Liberonda_Privacy_Request_Dates::format( $utc ) ) ) : Liberonda_Privacy_Texts::get( 'ac_off' );
		}
		if ( ! $utc ) {
			return Liberonda_Privacy_Texts::get( 'ac_not_given' );
		}
		return Liberonda_Privacy_Request_Mail::text( $given ? 'ac_given_on' : 'ac_withdrawn_on', Liberonda_Privacy_Languages::current(), array( 'date' => Liberonda_Privacy_Request_Dates::format( $utc ) ) );
	}

	public static function routes() {
		// Open to the router only: the callback wants a logged-in person (so the nonce) with a verified address.
		Liberonda_Privacy_REST::open( 'POST', '/account/consent', array( __CLASS__, 'rest_consent' ) );
	}

	/** Body { item: ids separated by commas, given }. WordPress identifies the user only when the nonce is valid. */
	public static function rest_consent( WP_REST_Request $r ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'liberonda_privacy_login', Liberonda_Privacy_Texts::get( 'ac_login' ), array( 'status' => 401 ) );
		}
		if ( ! self::is_verified( wp_get_current_user() ) ) {
			return new WP_Error( 'liberonda_privacy_address', Liberonda_Privacy_Texts::get( 'ac_consents_locked' ), array( 'status' => 403 ) );
		}
		$ids   = is_string( $r['item'] ) ? array_map( 'sanitize_key', explode( ',', $r['item'] ) ) : array();
		$given = rest_sanitize_boolean( $r['given'] );
		$item  = Liberonda_Privacy_REST::throttle( 'account', 60 ) ? self::set_consent( $ids, $given ) : null;
		if ( ! $item ) {
			return new WP_Error( 'liberonda_privacy_consent', Liberonda_Privacy_Texts::get( 'ac_error' ), array( 'status' => 400 ) );
		}
		return array( 'given' => $given, 'state' => self::state_text( $item, $given, current_time( 'mysql', true ) ), 'message' => Liberonda_Privacy_Texts::get( 'ac_saved' ) );
	}

	/* ---------- forms ---------- */

	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- signed.
		$token = isset( $_GET['liberonda_privacy_confirm'] ) && is_string( $_GET['liberonda_privacy_confirm'] ) ? wp_unslash( $_GET['liberonda_privacy_confirm'] ) : '';
		if ( $token ) {
			Liberonda_Privacy_Request_Form::no_cache();
			self::confirm_address( $token );
			return;
		}
		$action = Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_action' );
		if ( ! in_array( $action, array( 'account_consents', 'account_request', 'account_address' ), true ) || ! is_user_logged_in()
			|| ! wp_verify_nonce( Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_nonce' ), 'liberonda_privacy_account' ) ) {
			return;
		}
		$done = self::act( $action, wp_get_current_user() );
		if ( $done ) {
			self::back( $done );
		}
	}

	/** @return string Which notice to show, '' for none. */
	private static function act( $action, $user ) {
		if ( ! Liberonda_Privacy_REST::throttle( 'account', 60 ) ) {
			return 'error';
		}
		$done = 'saved';
		if ( 'account_consents' === $action ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- verified above; only keys are used.
			$ticked = isset( $_POST['liberonda_privacy_give'] ) && is_array( $_POST['liberonda_privacy_give'] ) ? $_POST['liberonda_privacy_give'] : array();
			$done   = self::is_verified( $user ) ? 'saved' : 'error';
			foreach ( self::switches( $user ) as $c ) {
				self::set_consent( $c['ids'], isset( $ticked[ $c['ids'][0] ] ) );
			}
		} elseif ( 'account_address' === $action ) {
			$url  = function_exists( 'is_account_page' ) && is_account_page() ? wc_get_account_endpoint_url( self::ENDPOINT ) : ( is_singular() ? get_permalink( get_queried_object_id() ) : home_url( '/' ) );
			$done = self::send_address_link( $user, $url ) ? 'link' : 'error';
		} else {
			$type = sanitize_key( Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_type' ) );
			if ( ! in_array( $type, self::quick_types(), true ) ) {
				return '';
			}
			$new = array( 'type' => $type, 'name' => $user->display_name, 'email' => $user->user_email, 'user_id' => $user->ID, 'channel' => 'account' );
			if ( self::has_open( $type, $user ) ) {
				$done = 'already';
			} elseif ( ! self::is_verified( $user ) ) {
				Liberonda_Privacy_Request_Form::ask_to_confirm( $new );
				$done = 'check';
			} else {
				$row  = Liberonda_Privacy_Requests::create( $new + array( 'identity' => 'account', 'token' => Liberonda_Privacy_Requests::repeat_token( $user->ID, $type ) ) );
				$done = $row ? 'sent' : 'error';
				if ( $row && empty( $row['existing'] ) ) {
					Liberonda_Privacy_Requests::start( $row );
				}
			}
		}
		return $done;
	}

	private static function quick_types() {
		return Liberonda_Privacy_Request_Form::enabled( 'requests' ) ? array_values( array_intersect( self::QUICK, Liberonda_Privacy_Settings::get( 'requests', 'types' ) ) ) : array();
	}

	private static function has_open( $type, $user ) {
		foreach ( Liberonda_Privacy_Requests::for_person( self::proved_email( $user ), $user->ID ) as $row ) {
			if ( $row['type'] === $type && in_array( $row['status'], Liberonda_Privacy_Requests::OPEN, true ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- output ---------- */

	private static function section( $title, $body, $help = '' ) {
		return '<section class="lbp-rq__section"><h2>' . esc_html( $title ) . '</h2>' . ( $help ? '<p class="lbp-rq__help">' . esc_html( $help ) . '</p>' : '' ) . $body . '</section>';
	}

	private static function open_form( $action, $url, $class = '' ) {
		return '<form method="post" action="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '"><input type="hidden" name="liberonda_privacy_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="liberonda_privacy_nonce" value="' . esc_attr( wp_create_nonce( 'liberonda_privacy_account' ) ) . '">';
	}

	public static function render( $url ) {
		Liberonda_Privacy_Request_Form::enqueue();
		$cookies = self::section( Liberonda_Privacy_Texts::get( 'ac_cookies' ), '<button type="button" class="lbp-rq__button is-quiet" data-lbp-cookies hidden>' . esc_html( Liberonda_Privacy_Texts::get( 'launcher_label' ) ) . '</button>', Liberonda_Privacy_Texts::get( 'ac_cookies_help' ) );
		$user    = wp_get_current_user();
		if ( ! $user->exists() ) {
			$login = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url( $url );
			return '<div class="lbp-rq' . Liberonda_Privacy_Languages::mark_class() . '" id="lbp-account"' . Liberonda_Privacy_Languages::mark() . '><p class="lbp-rq__intro">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_login' ) ) . '</p><p class="lbp-rq__actions"><a class="lbp-rq__button" href="' . esc_url( $login ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_login_link' ) ) . '</a>' . self::other_link() . '</p>' . $cookies . '</div>';
		}
		$requests = Liberonda_Privacy_Requests::for_person( self::proved_email( $user ), $user->ID );
		$out      = '<p class="lbp-rq__intro">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_intro' ) ) . '</p>' . self::message() . self::address_html( $user, $url ) . self::consents_html( $user, $url ) . $cookies . self::data_html( $user, $url );
		if ( Liberonda_Privacy_Withdrawal::enabled() ) {
			$cards = Liberonda_Privacy_Withdrawal_Form::order_cards( $user->ID );
			$out  .= $cards ? self::section( Liberonda_Privacy_Texts::get( 'wd_title' ), $cards ) : '';
		}
		$out .= $requests ? self::section( Liberonda_Privacy_Texts::get( 'ac_requests' ), self::requests_html( $requests ) ) : '';
		$out .= self::section( Liberonda_Privacy_Texts::get( 'ac_history' ), self::history_html( $user ) );
		return '<div class="lbp-rq lbp-rq--account" id="lbp-account">' . $out . '</div>';
	}

	private static function message() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a fixed message.
		$ok = isset( $_GET['liberonda_privacy_ok'] ) && is_string( $_GET['liberonda_privacy_ok'] ) ? sanitize_key( $_GET['liberonda_privacy_ok'] ) : '';
		switch ( $ok ) {
			case 'saved':
				return Liberonda_Privacy_Request_Form::notice( 'ok', Liberonda_Privacy_Texts::get( 'ac_saved' ) );
			case 'sent':
				return Liberonda_Privacy_Request_Form::notice( 'ok', Liberonda_Privacy_Texts::get( 'rq_done_title' ) );
			case 'check':
				return Liberonda_Privacy_Request_Form::notice( 'info', Liberonda_Privacy_Texts::get( 'rq_sent_title' ), Liberonda_Privacy_Request_Mail::text( 'rq_sent_text', Liberonda_Privacy_Languages::current() ) );
			case 'link':
				return Liberonda_Privacy_Request_Form::notice( 'info', Liberonda_Privacy_Texts::get( 'rq_sent_title' ), Liberonda_Privacy_Texts::get( 'ac_address_sent' ) );
			case 'confirmed':
				return Liberonda_Privacy_Request_Form::notice( 'ok', Liberonda_Privacy_Texts::get( 'ac_address_ok' ) );
			case 'bad_link':
				return Liberonda_Privacy_Request_Form::notice( 'error', Liberonda_Privacy_Texts::get( 'ac_address_bad' ) );
			case 'already':
				return Liberonda_Privacy_Request_Form::notice( 'info', Liberonda_Privacy_Texts::get( 'ac_already' ) );
			case 'error':
				return Liberonda_Privacy_Request_Form::notice( 'error', Liberonda_Privacy_Texts::get( 'ac_error' ) );
		}
		return '';
	}

	private static function address_html( $user, $url ) {
		if ( self::is_verified( $user ) ) {
			return '';
		}
		return '<div class="lbp-rq__notice is-info"><p>' . esc_html( Liberonda_Privacy_Request_Mail::text( 'ac_address', Liberonda_Privacy_Languages::current(), array( 'address' => $user->user_email ) ) ) . '</p>'
			. self::open_form( 'account_address', $url ) . '<button type="submit" class="lbp-rq__button is-quiet">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_address_btn' ) ) . '</button></form></div>';
	}

	private static function consents_html( $user, $url ) {
		$rows   = '';
		$locked = ! self::is_verified( $user );
		foreach ( self::switches( $user ) as $c ) {
			$id    = wp_unique_id( 'lbp-s-' );
			$rows .= '<li><label class="lbp-rq__name" for="' . esc_attr( $id ) . '">' . esc_html( $c['label'] ) . '<small id="' . esc_attr( $id ) . '-d" data-lbp-state>' . esc_html( self::state_text( $c['item'], $c['given'], $c['date'] ) ) . '</small></label>'
				. '<input type="checkbox" role="switch" class="lbp-rq__switch" id="' . esc_attr( $id ) . '" name="liberonda_privacy_give[' . esc_attr( $c['ids'][0] ) . ']" value="1" data-lbp-consent="' . esc_attr( implode( ',', $c['ids'] ) ) . '" aria-describedby="' . esc_attr( $id ) . '-d"' . checked( $c['given'], true, false ) . disabled( $locked, true, false ) . '></li>';
		}
		if ( ! $rows ) {
			return self::section( Liberonda_Privacy_Texts::get( 'ac_consents' ), '<p>' . esc_html( Liberonda_Privacy_Texts::get( 'ac_consents_none' ) ) . '</p>' );
		}
		if ( $locked ) {
			return self::section( Liberonda_Privacy_Texts::get( 'ac_consents' ), '<ul class="lbp-rq__list">' . $rows . '</ul>', Liberonda_Privacy_Texts::get( 'ac_consents_locked' ) );
		}
		$form = str_replace( '<form ', '<form data-lbp-consents="' . esc_url( rest_url( Liberonda_Privacy_REST::NS . '/account/consent' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '" data-error="' . esc_attr( Liberonda_Privacy_Texts::get( 'ac_error' ) ) . '" ', self::open_form( 'account_consents', $url ) );
		return self::section( Liberonda_Privacy_Texts::get( 'ac_consents' ), $form . '<ul class="lbp-rq__list">' . $rows . '</ul><p class="lbp-rq__live" role="status"></p><button type="submit" class="lbp-rq__button">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_save' ) ) . '</button></form>', Liberonda_Privacy_Texts::get( 'ac_consents_help' ) );
	}

	private static function other_link() {
		return Liberonda_Privacy_Request_Form::enabled( 'requests' ) ? '<a class="lbp-rq__button is-quiet" href="' . esc_url( Liberonda_Privacy_Request_Form::url( 'requests' ) ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_other' ) ) . '</a>' : '';
	}

	private static function data_html( $user, $url ) {
		$quick = self::quick_types();
		$out   = '';
		if ( in_array( 'access', $quick, true ) ) {
			$out .= self::open_form( 'account_request', $url ) . '<input type="hidden" name="liberonda_privacy_type" value="access"><button type="submit" class="lbp-rq__button is-quiet">' . esc_html( Liberonda_Privacy_Texts::get( 'rq_type_access' ) ) . '</button></form>';
		}
		$out .= self::other_link();
		$out  = $out ? '<div class="lbp-rq__actions">' . $out . '</div>' : '';
		if ( in_array( 'erasure', $quick, true ) ) {
			$out .= '<details class="lbp-rq__more"><summary>' . esc_html( Liberonda_Privacy_Texts::get( 'rq_type_erasure' ) ) . '</summary><p>' . esc_html( Liberonda_Privacy_Texts::get( 'rq_type_erasure_d' ) . ' ' . Liberonda_Privacy_Texts::get( 'ac_erase_warning' ) ) . '</p>'
				. self::open_form( 'account_request', $url ) . '<input type="hidden" name="liberonda_privacy_type" value="erasure"><button type="submit" class="lbp-rq__button is-danger">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_erase_confirm' ) ) . '</button></form></details>';
		}
		return $out ? self::section( Liberonda_Privacy_Texts::get( 'ac_data' ), $out, self::is_verified( $user ) ? Liberonda_Privacy_Texts::get( 'ac_data_help' ) : Liberonda_Privacy_Request_Mail::text( 'ac_data_mail', Liberonda_Privacy_Languages::current(), array( 'address' => $user->user_email ) ) ) : '';
	}

	private static function requests_html( $requests ) {
		$out = '';
		foreach ( array_slice( $requests, 0, 20 ) as $row ) {
			$open  = in_array( $row['status'], Liberonda_Privacy_Requests::OPEN, true );
			$title = Liberonda_Privacy_Texts::get( 'rq_type_' . $row['type'] ) . ( empty( $row['data']['number'] ) ? '' : ' – ' . Liberonda_Privacy_Request_Mail::text( 'ac_order', Liberonda_Privacy_Languages::current(), array( 'number' => $row['data']['number'] ) ) );
			$due   = $open && ! in_array( $row['type'], array( 'withdrawal', Liberonda_Privacy_Requests::COMPLAINT ), true ) ? ' · ' . Liberonda_Privacy_Request_Mail::text( 'ac_due', Liberonda_Privacy_Languages::current(), array( 'date' => Liberonda_Privacy_Request_Dates::format( $row['due_at'] ) ) ) : '';
			$out  .= '<li><span class="lbp-rq__name">' . esc_html( $title ) . '<small>' . esc_html( Liberonda_Privacy_Request_Dates::format( $row['received_at'] ) . ' · ' . $row['reference'] . $due ) . '</small></span><span class="lbp-rq__badge is-' . esc_attr( $row['status'] ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'st_' . $row['status'] ) ) . '</span></li>';
		}
		return '<ul class="lbp-rq__list">' . $out . '</ul>';
	}

	private static function history_html( $user ) {
		$rows = array_slice( Liberonda_Privacy_Records::for_subject( self::proved_email( $user ), $user->ID ), 0, 50 );
		if ( ! $rows ) {
			return '<p>' . esc_html( Liberonda_Privacy_Texts::get( 'ac_history_none' ) ) . '</p>';
		}
		$lines = array();
		foreach ( $rows as $row ) {
			$where   = $row['source_title'] ? ' · ' . $row['source_title'] : '';
			$lines[] = '<li><span class="lbp-rq__name">' . esc_html( self::without_urls( $row['text'] ) ) . '<small>' . esc_html( Liberonda_Privacy_Request_Dates::format( Liberonda_Privacy_Records::when( $row ) ) . $where ) . '</small></span><span class="lbp-rq__badge is-' . esc_attr( $row['action'] ) . '">' . esc_html( Liberonda_Privacy_Texts::get( 'ac_act_' . $row['action'] ) ) . '</span></li>';
		}
		$older = array_splice( $lines, 5 );
		return '<ul class="lbp-rq__list">' . implode( '', $lines ) . '</ul>'
			. ( $older ? '<details class="lbp-rq__more"><summary>' . esc_html( Liberonda_Privacy_Texts::get( 'ac_older' ) ) . ' (' . count( $older ) . ')</summary><ul class="lbp-rq__list">' . implode( '', $older ) . '</ul></details>' : '' );
	}
}
