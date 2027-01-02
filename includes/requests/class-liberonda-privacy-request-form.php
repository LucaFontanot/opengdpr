<?php
/**
 * Public side of the requests register: the form, the confirmation step, the
 * blocks and shortcodes, and an address that works even when the site owner
 * has not created a page yet.
 *
 * Everything is plain HTML forms processed by the server, so it works without
 * JavaScript. Guests get no nonce, because a cached page would carry a stale
 * one; a guest submission only ever produces an e-mail to be confirmed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Request_Form {

	const SHORTCODES = array(
		'requests'   => 'liberonda_privacy_requests',
		'withdrawal' => 'liberonda_privacy_withdrawal',
		'account'    => 'liberonda_privacy_account',
	);

	/** @var array Result of the submission handled in this page load. */
	private static $state = array( 'view' => 'form', 'errors' => array(), 'values' => array(), 'row' => null );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 5 );
		add_action( 'parse_query', array( __CLASS__, 'virtual_query' ) );
		add_filter( 'posts_pre_query', array( __CLASS__, 'virtual_post' ), 10, 2 );
		add_filter( 'liberonda_privacy_page_url', array( __CLASS__, 'page_url' ), 10, 3 );
	}

	/* ---------- shortcodes and blocks ---------- */

	public static function register() {
		$render = array(
			'requests'   => array( __CLASS__, 'render' ),
			'withdrawal' => array( 'Liberonda_Privacy_Withdrawal_Form', 'render' ),
			'account'    => array( 'Liberonda_Privacy_Account', 'render_shortcode' ),
		);
		$titles = array(
			'requests'   => __( 'Privacy requests form', 'liberonda-privacy' ),
			'withdrawal' => __( 'Online withdrawal from purchases', 'liberonda-privacy' ),
			'account'    => __( 'My privacy', 'liberonda-privacy' ),
		);
		wp_register_script( 'liberonda_privacy_request_blocks', false, array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render' ), LIBERONDA_PRIVACY_VERSION, true );
		wp_add_inline_script( 'liberonda_privacy_request_blocks', '(function(w,titles){Object.keys(titles).forEach(function(k){w.blocks.registerBlockType("liberonda-privacy/"+k,{apiVersion:3,title:titles[k],category:"widgets",icon:"shield",supports:{html:false},edit:function(){return w.element.createElement("div",w.blockEditor.useBlockProps({inert:""}),w.element.createElement(w.serverSideRender,{block:"liberonda-privacy/"+k}));},save:function(){return null;}});});})(window.wp,' . wp_json_encode( $titles ) . ');' );
		self::register_assets();
		foreach ( self::SHORTCODES as $which => $tag ) {
			$callback = $render[ $which ];
			add_shortcode( $tag, function () use ( $callback ) {
				return call_user_func( $callback );
			} );
			register_block_type( 'liberonda-privacy/' . $which, array(
				'api_version'           => 3,
				'title'                 => $titles[ $which ],
				'category'              => 'widgets',
				'supports'              => array( 'html' => false ),
				'editor_script_handles' => array( 'liberonda_privacy_request_blocks' ),
				'style_handles'         => array( 'liberonda_privacy_requests' ),
				'render_callback'       => function () use ( $callback ) {
					return call_user_func( $callback );
				},
			) );
		}
	}

	private static function register_assets() {
		wp_register_style( 'liberonda_privacy_requests', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/requests.css', array(), LIBERONDA_PRIVACY_VERSION );
		wp_register_script( 'liberonda_privacy_requests', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/requests.js', array(), LIBERONDA_PRIVACY_VERSION, true );
	}

	public static function enqueue() {
		static $done = false;
		wp_enqueue_style( 'liberonda_privacy_requests' );
		wp_enqueue_script( 'liberonda_privacy_requests' );
		if ( ! $done && class_exists( 'Liberonda_Privacy_Design' ) ) {
			Liberonda_Privacy_Design::attach( 'liberonda_privacy_requests' );
		}
		$done = true;
	}

	/* ---------- addresses ---------- */

	public static function enabled( $which ) {
		return 'withdrawal' === $which ? Liberonda_Privacy_Withdrawal::enabled() : (bool) Liberonda_Privacy_Settings::get( 'requests', 'enabled' );
	}

	/** Page set by the owner when it really contains the form, otherwise the built-in address. */
	public static function url( $which, $locale = null ) {
		$id = (int) Liberonda_Privacy_Settings::get( 'general', $which . '_page_id', 0 );
		if ( $id && self::contains_form( $id, $which ) ) {
			$code = Liberonda_Privacy_Languages::code( $locale ? $locale : Liberonda_Privacy_Languages::current() );
			$page = '' === $code ? $id : Liberonda_Privacy_Languages::adapter()->page( $id, $code );
			if ( $page === $id || self::contains_form( $page, $which ) ) {
				return Liberonda_Privacy_Settings::page_url( $which, $locale );
			}
		}
		return add_query_arg( 'liberonda_privacy_view', $which, Liberonda_Privacy_Languages::home( $locale ) );
	}

	private static function contains_form( $id, $which ) {
		$post = get_post( $id );
		return $post && 'publish' === $post->post_status
			&& ( has_shortcode( $post->post_content, self::SHORTCODES[ $which ] ) || has_block( 'liberonda-privacy/' . $which, $post ) );
	}

	/** Which public pages exist, for the admin app. */
	public static function pages() {
		$out = array();
		foreach ( array( 'requests', 'withdrawal' ) as $which ) {
			$id            = (int) Liberonda_Privacy_Settings::get( 'general', $which . '_page_id', 0 );
			$out[ $which ] = array(
				'enabled'   => self::enabled( $which ),
				'url'       => self::url( $which ),
				'page_id'   => $id,
				'has_form'  => $id && self::contains_form( $id, $which ),
				'shortcode' => '[' . self::SHORTCODES[ $which ] . ']',
			);
		}
		// The shop plugin has a similar function that is off by default; two at once would confuse customers.
		$out['withdrawal']['shop_function_active'] = Liberonda_Privacy_Withdrawal::shop_function_active();
		return $out;
	}

	public static function page_url( $url, $which, $locale = null ) {
		return '' === $url && in_array( $which, array( 'requests', 'withdrawal' ), true ) && self::enabled( $which )
			? add_query_arg( 'liberonda_privacy_view', $which, Liberonda_Privacy_Languages::home( $locale ) )
			: $url;
	}

	private static function virtual_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chooses a public page.
		$view = isset( $_GET['liberonda_privacy_view'] ) && is_string( $_GET['liberonda_privacy_view'] ) ? sanitize_key( $_GET['liberonda_privacy_view'] ) : '';
		return in_array( $view, array( 'requests', 'withdrawal' ), true ) && self::enabled( $view ) ? $view : '';
	}

	/** Turn the home query into a page, so that the theme uses its page template. */
	public static function virtual_query( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! self::virtual_view() ) {
			return;
		}
		$q->init_query_flags();
		$q->is_page     = true;
		$q->is_singular = true;
		remove_action( 'template_redirect', 'redirect_canonical' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	public static function virtual_post( $posts, $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! self::virtual_view() ) {
			return $posts;
		}
		$view = self::virtual_view();
		$post = new WP_Post( (object) array(
			'ID'             => 0,
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => Liberonda_Privacy_Texts::get( 'requests' === $view ? 'rq_title' : 'wd_title' ),
			'post_content'   => '[' . self::SHORTCODES[ $view ] . ']',
			'post_name'      => 'liberonda-privacy-' . $view,
			'post_date'      => current_time( 'mysql' ),
			'post_date_gmt'  => current_time( 'mysql', true ),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'filter'         => 'raw',
		) );
		$q->queried_object    = $post;
		$q->queried_object_id = 0;
		$q->found_posts       = 1;
		$q->max_num_pages     = 1;
		return array( $post );
	}

	/** Address of the page being shown, without the parameters of this module. */
	public static function here( $which ) {
		return is_singular() && get_queried_object_id() ? get_permalink( get_queried_object_id() ) : self::url( $which );
	}

	/** Personal or one-off output must never enter a page cache. */
	public static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- name read by cache plugins.
		}
		nocache_headers();
		header( 'Referrer-Policy: same-origin' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	/* ---------- form fields ---------- */

	/** One sanitised value from the submitted form, cut after $max characters (0: whole). */
	public static function input( $key, $multiline = false, $max = 0 ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- see the note at the top; sanitised below.
		$v = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
		// phpcs:enable
		$v = trim( $multiline ? sanitize_textarea_field( $v ) : sanitize_text_field( $v ) );
		return $max ? trim( mb_substr( $v, 0, $max ) ) : $v;
	}

	/**
	 * A labelled field with its help and error text.
	 *
	 * @param array $f { name, label, type?, value?, help?, error?, required?, autocomplete?, optional?, max? }
	 */
	public static function field( $f ) {
		$f    += array( 'type' => 'text', 'value' => '', 'help' => '', 'error' => '', 'required' => false, 'autocomplete' => '', 'optional' => false, 'max' => 'textarea' === ( isset( $f['type'] ) ? $f['type'] : '' ) ? 5000 : 190 );
		$id    = wp_unique_id( 'lbp-f-' );
		$desc  = trim( ( $f['help'] ? $id . '-h ' : '' ) . ( $f['error'] ? $id . '-e' : '' ) );
		$attrs = sprintf(
			' id="%s" name="%s"%s%s%s%s',
			esc_attr( $id ),
			esc_attr( $f['name'] ),
			$f['required'] ? ' required aria-required="true"' : '',
			$desc ? ' aria-describedby="' . esc_attr( $desc ) . '"' : '',
			$f['error'] ? ' aria-invalid="true"' : '',
			$f['autocomplete'] ? ' autocomplete="' . esc_attr( $f['autocomplete'] ) . '"' : ''
		);
		$input = 'textarea' === $f['type']
			? '<textarea rows="4" maxlength="' . (int) $f['max'] . '"' . $attrs . '>' . esc_textarea( $f['value'] ) . '</textarea>'
			: '<input type="' . esc_attr( $f['type'] ) . '" maxlength="' . (int) $f['max'] . '" value="' . esc_attr( $f['value'] ) . '"' . $attrs . '>';
		return '<div class="lbp-rq__field' . ( $f['error'] ? ' is-wrong' : '' ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] )
			. ( $f['optional'] ? ' <span class="lbp-rq__opt">(' . esc_html( Liberonda_Privacy_Texts::get( 'optional' ) ) . ')</span>' : '' ) . '</label>'
			. ( $f['help'] ? '<p class="lbp-rq__help" id="' . esc_attr( $id ) . '-h">' . esc_html( $f['help'] ) . '</p>' : '' )
			. $input
			. ( $f['error'] ? '<p class="lbp-rq__error" id="' . esc_attr( $id ) . '-e">' . esc_html( $f['error'] ) . '</p>' : '' ) . '</div>';
	}

	/** Field that people do not see and simple robots fill in. */
	public static function trap() {
		return '<div class="lbp-rq__trap" aria-hidden="true"><label>Leave empty <input type="text" name="liberonda_privacy_extra_note" value="" tabindex="-1" autocomplete="off"></label></div>';
	}

	public static function trapped() {
		return '' !== self::input( 'liberonda_privacy_extra_note' );
	}

	public static function notice( $kind, $title, $text = '' ) {
		return '<div class="lbp-rq__notice is-' . esc_attr( $kind ) . '" role="' . ( 'error' === $kind ? 'alert' : 'status' ) . '" tabindex="-1" data-lbp-focus><strong>' . esc_html( $title ) . '</strong>' . ( $text ? '<p>' . esc_html( $text ) . '</p>' : '' ) . '</div>';
	}

	public static function errors_notice( $errors ) {
		return $errors ? self::notice( 'error', Liberonda_Privacy_Texts::get( 'rq_err_summary' ), implode( ' ', array_unique( array_filter( $errors ) ) ) ) : '';
	}

	/* ---------- submission ---------- */

	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification -- guests have no nonce; logged-in senders are checked in submit().
		$action = self::input( 'liberonda_privacy_action' );
		if ( in_array( $action, array( 'request', 'verify' ), true ) && self::enabled( 'requests' ) ) {
			self::no_cache();
			if ( 'request' === $action ) {
				self::submit();
			} else {
				self::verify();
			}
		} elseif ( isset( $_GET['liberonda_privacy_verify'] ) || isset( $_GET['liberonda_privacy_sent'] ) || isset( $_GET['liberonda_privacy_done'] ) ) {
			self::no_cache();
			if ( isset( $_GET['liberonda_privacy_verify'] ) ) {
				$token                = sanitize_text_field( wp_unslash( (string) $_GET['liberonda_privacy_verify'] ) );
				self::$state['row']   = Liberonda_Privacy_Requests::by_token( $token );
				self::$state['view']  = self::$state['row'] ? 'verify' : 'form';
				self::$state['token'] = $token;
				if ( ! self::$state['row'] ) {
					self::$state['errors']['link'] = Liberonda_Privacy_Texts::get( 'rq_link_invalid' );
				}
			} elseif ( isset( $_GET['liberonda_privacy_done'] ) ) {
				self::$state['row']  = Liberonda_Privacy_Requests::by_receipt( wp_unslash( $_GET['liberonda_privacy_done'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- signed.
				self::$state['view'] = self::$state['row'] ? 'done' : 'form';
			} else {
				self::$state['view'] = 'sent';
			}
		}
		// phpcs:enable
	}

	private static function submit() {
		$v = array(
			'type'    => sanitize_key( self::input( 'liberonda_privacy_type' ) ),
			'name'    => self::input( 'liberonda_privacy_name', false, 190 ),
			'email'   => sanitize_email( self::input( 'liberonda_privacy_email', false, 190 ) ),
			'message' => self::input( 'liberonda_privacy_message', true, 5000 ),
		);
		$user   = is_user_logged_in() && wp_verify_nonce( self::input( 'liberonda_privacy_nonce' ), 'liberonda_privacy_request' ) ? wp_get_current_user() : null;
		$errors = array();
		if ( ! in_array( $v['type'], Liberonda_Privacy_Requests::types(), true ) ) {
			$errors['type'] = Liberonda_Privacy_Texts::get( 'rq_err_type' );
		}
		if ( '' === $v['name'] ) {
			$errors['name'] = Liberonda_Privacy_Texts::get( 'rq_err_name' );
		}
		if ( ! is_email( $v['email'] ) ) {
			$errors['email'] = Liberonda_Privacy_Texts::get( 'rq_err_email' );
			$v['email']      = self::input( 'liberonda_privacy_email', false, 190 );
		}
		if ( self::trapped() ) {
			$errors['form'] = Liberonda_Privacy_Texts::get( 'rq_err_trap' );
		}
		if ( ! $errors ) {
			$errors = array_filter( array( 'captcha' => Liberonda_Privacy_Captcha::check( 'requests' ) ) );
		}
		if ( ! $errors && ! Liberonda_Privacy_REST::throttle( 'request', 10 ) ) {
			$errors['form'] = Liberonda_Privacy_Request_Mail::text( 'rq_err_many', Liberonda_Privacy_Languages::current() );
		}
		if ( $errors ) {
			self::$state = array( 'view' => 'form', 'errors' => $errors, 'values' => $v, 'row' => null );
			return;
		}
		$own = $user && strtolower( $user->user_email ) === strtolower( $v['email'] );
		if ( $own && Liberonda_Privacy_Account::is_verified( $user ) ) {
			$row = Liberonda_Privacy_Requests::create( $v + array( 'channel' => 'account', 'identity' => 'account', 'user_id' => $user->ID, 'token' => Liberonda_Privacy_Requests::repeat_token( $user->ID, $v['type'], $v['message'] ) ) );
			if ( ! $row ) {
				self::$state = array( 'view' => 'form', 'errors' => array( 'form' => Liberonda_Privacy_Texts::get( 'ac_error' ) ), 'values' => $v, 'row' => null );
				return;
			}
			if ( empty( $row['existing'] ) ) {
				Liberonda_Privacy_Requests::start( $row );
			}
			self::go( 'liberonda_privacy_done', Liberonda_Privacy_Requests::receipt( $row ) );
		}
		self::ask_to_confirm( $v + ( $own ? array( 'channel' => 'account', 'user_id' => $user->ID ) : array() ) );
		self::go( 'liberonda_privacy_sent', '1' );
	}

	/**
	 * Store a request and send the link to confirm it. The page says the same
	 * whether or not the address is known here, and however often it was used.
	 * The limit per address stops the form from flooding a mailbox.
	 */
	public static function ask_to_confirm( $in ) {
		Liberonda_Privacy_Requests::create_unverified( $in, Liberonda_Privacy_Request_Mail::quota( 'request', $in['email'], 5 ) );
	}

	/** Show the result on an address of its own, so that reloading sends nothing again. */
	private static function go( $key, $value ) {
		wp_safe_redirect( add_query_arg( $key, $value, self::here( 'requests' ) ) . '#lbp-requests' );
		exit;
	}

	private static function verify() {
		$row = Liberonda_Privacy_Requests::by_token( self::input( 'liberonda_privacy_token' ) );
		$row = $row ? Liberonda_Privacy_Requests::verified( $row, 'email' ) : null;
		if ( $row ) {
			Liberonda_Privacy_Account::confirmed_by_mail( $row['email'], $row['user_id'] );
			self::go( 'liberonda_privacy_done', Liberonda_Privacy_Requests::receipt( $row ) );
		}
		self::$state['errors'] = array( 'link' => Liberonda_Privacy_Texts::get( 'rq_link_invalid' ) );
	}

	/* ---------- output ---------- */

	public static function render() {
		if ( ! self::enabled( 'requests' ) ) {
			return '';
		}
		self::enqueue();
		$s   = self::$state;
		$out = '';
		switch ( $s['view'] ) {
			case 'sent':
				$out = self::notice( 'info', Liberonda_Privacy_Texts::get( 'rq_sent_title' ), Liberonda_Privacy_Request_Mail::text( 'rq_sent_text', Liberonda_Privacy_Languages::current() ) );
				break;
			case 'verify':
				$out = '<h2>' . esc_html( Liberonda_Privacy_Texts::get( 'rq_verify_title' ) ) . '</h2><p>'
					. esc_html( Liberonda_Privacy_Request_Mail::text( 'rq_verify_text', Liberonda_Privacy_Languages::current(), array( 'type' => Liberonda_Privacy_Texts::get( 'rq_type_' . $s['row']['type'] ) ) ) ) . '</p>'
					. '<form method="post" action="' . esc_url( self::here( 'requests' ) ) . '#lbp-requests"><input type="hidden" name="liberonda_privacy_action" value="verify"><input type="hidden" name="liberonda_privacy_token" value="' . esc_attr( $s['token'] ) . '">'
					. '<button type="submit" class="lbp-rq__button">' . esc_html( Liberonda_Privacy_Texts::get( 'rq_verify_button' ) ) . '</button></form>';
				break;
			case 'done':
				$out = self::notice( 'ok', Liberonda_Privacy_Texts::get( 'rq_done_title' ), Liberonda_Privacy_Request_Mail::text( Liberonda_Privacy_Requests::COMPLAINT === $s['row']['type'] ? 'rq_done_complaint' : 'rq_done_text', Liberonda_Privacy_Languages::current(), array(
					'due' => Liberonda_Privacy_Request_Dates::format( $s['row']['due_at'] ),
					'ref' => $s['row']['reference'],
				) ) );
				break;
			default:
				$out = self::form( $s );
		}
		return '<div class="lbp-rq' . Liberonda_Privacy_Languages::mark_class() . '" id="lbp-requests"' . Liberonda_Privacy_Languages::mark() . '>' . $out . '</div>';
	}

	private static function form( $s ) {
		$user   = wp_get_current_user();
		$logged = $user->exists();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- preselects an option.
		$wanted = isset( $_GET['liberonda_privacy_type'] ) && is_string( $_GET['liberonda_privacy_type'] ) ? sanitize_key( $_GET['liberonda_privacy_type'] ) : '';
		$v      = $s['values'] + array( 'type' => $wanted, 'name' => $logged ? $user->display_name : '', 'email' => $logged ? $user->user_email : '', 'message' => '' );
		$e      = $s['errors'];

		$cards = '';
		foreach ( Liberonda_Privacy_Requests::types() as $type ) {
			$id     = wp_unique_id( 'lbp-t-' );
			$cards .= '<label class="lbp-rq__card" for="' . esc_attr( $id ) . '"><input type="radio" id="' . esc_attr( $id ) . '" name="liberonda_privacy_type" value="' . esc_attr( $type ) . '" required' . checked( $v['type'], $type, false ) . ' aria-describedby="' . esc_attr( $id ) . '-d">'
				. '<span><strong>' . esc_html( Liberonda_Privacy_Texts::get( 'rq_type_' . $type ) ) . '</strong><small id="' . esc_attr( $id ) . '-d">' . esc_html( Liberonda_Privacy_Texts::get( 'rq_type_' . $type . '_d' ) ) . '</small></span></label>';
		}
		return '<p class="lbp-rq__intro">' . esc_html( Liberonda_Privacy_Texts::get( 'rq_intro' ) ) . '</p>' . self::errors_notice( $e )
			. '<form method="post" action="' . esc_url( self::here( 'requests' ) ) . '#lbp-requests" class="lbp-rq__form">'
			. '<input type="hidden" name="liberonda_privacy_action" value="request">' . ( $logged ? '<input type="hidden" name="liberonda_privacy_nonce" value="' . esc_attr( wp_create_nonce( 'liberonda_privacy_request' ) ) . '">' : '' )
			. '<fieldset class="lbp-rq__types' . ( isset( $e['type'] ) ? ' is-wrong' : '' ) . '"><legend>' . esc_html( Liberonda_Privacy_Texts::get( 'rq_what' ) ) . '</legend>' . $cards . '</fieldset>'
			. '<div class="lbp-rq__pair">'
			. self::field( array( 'name' => 'liberonda_privacy_name', 'label' => Liberonda_Privacy_Texts::get( 'rq_name' ), 'value' => $v['name'], 'required' => true, 'autocomplete' => 'name', 'error' => isset( $e['name'] ) ? $e['name'] : '' ) )
			. self::field( array( 'name' => 'liberonda_privacy_email', 'type' => 'email', 'label' => Liberonda_Privacy_Texts::get( 'rq_email' ), 'value' => $v['email'], 'required' => true, 'autocomplete' => 'email', 'help' => $logged && Liberonda_Privacy_Account::is_verified( $user ) ? '' : Liberonda_Privacy_Texts::get( 'rq_email_help' ), 'error' => isset( $e['email'] ) ? $e['email'] : '' ) )
			. '</div>'
			. self::field( array( 'name' => 'liberonda_privacy_message', 'type' => 'textarea', 'label' => Liberonda_Privacy_Texts::get( 'rq_message' ), 'value' => $v['message'], 'help' => Liberonda_Privacy_Texts::get( 'rq_message_help' ), 'optional' => true ) )
			. self::trap() . Liberonda_Privacy_Captcha::html( 'requests', isset( $e['captcha'] ) ? $e['captcha'] : '' )
			. '<p class="lbp-rq__legal">' . Liberonda_Privacy_Label::html( Liberonda_Privacy_Texts::get( 'rq_privacy' ) ) . '</p>'
			. '<button type="submit" class="lbp-rq__button">' . esc_html( Liberonda_Privacy_Texts::get( 'rq_submit' ) ) . '</button></form>';
	}
}
