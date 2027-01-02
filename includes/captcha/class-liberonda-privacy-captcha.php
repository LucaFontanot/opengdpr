<?php
/**
 * Optional check against robots by an outside service, for the forms of this
 * plugin, comments and registration.
 *
 * It becomes active only after the administrator tried the keys, so wrong keys
 * never close a form. A form is let through without a valid check only when this
 * server itself finds that the service does not answer or refuses the keys; what
 * a browser says about it proves nothing. The secret key has an option of its
 * own, outside the settings that are shown, sent to the browser and exported.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Captcha {

	const FIELD  = 'liberonda_privacy_captcha';
	const SECRET = 'liberonda_privacy_captcha_secret';
	const STATE  = 'liberonda_privacy_captcha_state';
	const PLACES = array( 'requests', 'withdrawal', 'comments', 'registration', 'shop_registration' );

	const VERIFY = array(
		'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- address the server asks whether an answer is valid; the owner switches this service on.
		'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify',
	);

	/** Keys published for tests: every robot passes. */
	const TEST_KEYS = '/^([123]x0{10,}|6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI$)/';

	/** Proof of a passed check, for the second step of a registration. */
	const PROOF  = 'liberonda_privacy_captcha_proof';

	/** What check() answered in this request: some forms are checked twice, but a token is good only once. */
	private static $results = array();

	/** Proof for the person whose first step was just accepted. */
	private static $proof = '';

	/** Post id of the comment sent through the public form. */
	private static $comment = 0;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'liberonda_privacy_services_library', array( __CLASS__, 'service' ) );
		add_filter( 'liberonda_privacy_checks', array( __CLASS__, 'checks' ) );
		add_action( 'liberonda_privacy_settings_updated', array( __CLASS__, 'saved' ) );

		add_filter( 'comment_form_submit_field', array( __CLASS__, 'comment_field' ), 20 );
		add_action( 'pre_comment_on_post', array( __CLASS__, 'comment_sent' ) );
		add_filter( 'pre_comment_approved', array( __CLASS__, 'comment_check' ), 20 );

		add_action( 'register_form', array( __CLASS__, 'registration_field' ), 30 );
		add_filter( 'registration_errors', array( __CLASS__, 'registration_check' ), 99 );
		add_action( 'signup_extra_fields', array( __CLASS__, 'signup_field' ), 30 );
		add_action( 'signup_hidden_fields', array( __CLASS__, 'signup_proof' ) );
		add_filter( 'wpmu_validate_user_signup', array( __CLASS__, 'signup_check' ), 99 );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'shop_field' ), 30 );
		add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'shop_check' ), 99 );
	}

	public static function schema( $groups ) {
		$groups['captcha'] = array(
			'provider'  => array( 'enum', 'none', array( 'none', 'turnstile', 'recaptcha' ) ),
			'mode'      => array( 'enum', 'checkbox', array( 'checkbox', 'score' ) ),
			'threshold' => array( 'int', 50, array( 'min' => 10, 'max' => 90 ) ),
			'site_key'  => array( 'text', '' ),
			'places'    => array( 'order', self::PLACES, self::PLACES ),
		);
		return $groups;
	}

	public static function texts( $catalog ) {
		$t = function ( $label, $en, $it ) {
			return array( 'section' => 'forms', 'label' => $label, 'en' => $en, 'it' => $it );
		};
		return $catalog + array(
			'cp_label'    => $t( 'Check against robots: name', 'Check against robots', 'Controllo contro i robot' ),
			'cp_consent'  => $t( 'Check against robots: before consent', 'To keep robots out, this form uses {service}, which reads technical data of your browser.', 'Per tenere lontani i robot questo modulo usa {service}, che legge alcuni dati tecnici del tuo browser.' ),
			'cp_allow'    => $t( 'Check against robots: button to allow it', 'Allow {service}', 'Consenti {service}' ),
			'cp_wait'     => $t( 'Check against robots: in progress', 'Checking…', 'Controllo in corso…' ),
			'cp_missing'  => $t( 'Check against robots: not done', 'Complete the check against robots, then send again.', 'Completa il controllo contro i robot, poi invia di nuovo.' ),
			'cp_failed'   => $t( 'Check against robots: not accepted', 'The check against robots did not succeed. Repeat it and send again. If it keeps failing, write to {email}.', 'Il controllo contro i robot non è riuscito. Ripetilo e invia di nuovo. Se continua a non riuscire, scrivi a {email}.' ),
			'cp_load'     => $t( 'Check against robots: does not load', 'The check against robots does not load. Try again in a moment, or write to {email}.', 'Il controllo contro i robot non si carica. Riprova tra poco, oppure scrivi a {email}.' ),
			'cp_noscript' => $t( 'Check against robots: without JavaScript', 'This form needs JavaScript. Switch it on, or write to {email}.', 'Questo modulo richiede JavaScript. Attivalo, oppure scrivi a {email}.' ),
		);
	}

	private static function text( $key ) {
		$locale = Liberonda_Privacy_Languages::current();
		return Liberonda_Privacy_Request_Mail::text( $key, $locale, array( 'service' => Liberonda_Privacy_Services::name( self::get( 'provider' ), $locale ) ) );
	}

	/* ---------- State ---------- */

	private static function get( $key ) {
		return Liberonda_Privacy_Settings::get( 'captcha', $key );
	}

	private static function state() {
		$state = get_option( self::STATE, array() );
		return ( is_array( $state ) ? $state : array() ) + array( 'tried' => '', 'trouble' => '', 'since' => 0 );
	}

	private static function remember( $change ) {
		update_option( self::STATE, $change + self::state() );
	}

	/** Marks a set of keys, so that the ones in use can be compared with the ones that were tried. */
	private static function fingerprint( $provider, $mode, $site_key, $secret ) {
		return Liberonda_Privacy_Secret::hash( implode( '|', array( 'captcha', $provider, 'recaptcha' === $provider ? $mode : '', $site_key, $secret ) ) );
	}

	public static function active() {
		$s = Liberonda_Privacy_Settings::get( 'captcha' );
		if ( 'none' === $s['provider'] || '' === $s['site_key'] ) {
			return false;
		}
		$secret = (string) get_option( self::SECRET, '' );
		return '' !== $secret && hash_equals( self::fingerprint( $s['provider'], $s['mode'], $s['site_key'], $secret ), self::state()['tried'] );
	}

	/** Does the person sending this form have to pass the check? */
	public static function needed( $place ) {
		if ( ! in_array( $place, self::get( 'places' ), true ) || ! self::active() ) {
			return false;
		}
		return ! is_user_logged_in() || ( 'comments' !== $place && ! Liberonda_Privacy_Account::is_verified( wp_get_current_user() ) );
	}

	/* ---------- Form ---------- */

	/** The box, '' when the form does not need one. captcha.js contacts the service only when the form is used. */
	public static function html( $place, $error = '' ) {
		if ( ! self::needed( $place ) ) {
			return '';
		}
		$provider = self::get( 'provider' );
		$service  = Liberonda_Privacy_Services::get( $provider );
		$id       = wp_unique_id( 'lbp-captcha-' );
		wp_enqueue_style( 'liberonda_privacy_captcha', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/captcha.css', array(), LIBERONDA_PRIVACY_VERSION );
		Liberonda_Privacy_Design::attach( 'liberonda_privacy_captcha' );
		wp_enqueue_script( 'liberonda_privacy_captcha', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/captcha.js', array(), LIBERONDA_PRIVACY_VERSION, true );
		$config = array(
			'provider' => $provider,
			'mode'     => self::get( 'mode' ),
			'key'      => self::get( 'site_key' ),
			'action'   => 'liberonda_privacy_' . $place,
			'lang'     => self::language(),
			'theme'    => Liberonda_Privacy_Settings::get( 'design', 'scheme' ),
			'consent'  => Liberonda_Privacy_Services::needs_consent( $provider ),
			'texts'    => array(),
		);
		foreach ( array( 'wait', 'missing', 'load' ) as $key ) {
			$config['texts'][ $key ] = self::text( 'cp_' . $key );
		}
		return '<div class="lbp-captcha" role="group" aria-label="' . esc_attr( Liberonda_Privacy_Texts::get( 'cp_label' ) ) . '" aria-describedby="' . esc_attr( $id ) . '" data-lbp-captcha="' . esc_attr( wp_json_encode( $config ) ) . '">'
			. '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="">'
			. '<noscript><p>' . esc_html( self::text( 'cp_noscript' ) ) . '</p></noscript>'
			. ( $config['consent'] ? '<div class="lbp-captcha__ask" hidden><p>' . esc_html( self::text( 'cp_consent' ) ) . ' <a href="' . esc_url( $service['privacy_url'] ) . '" target="_blank" rel="noopener">' . esc_html( Liberonda_Privacy_Texts::get( 'link_privacy' ) ) . '</a></p><button type="button">' . esc_html( self::text( 'cp_allow' ) ) . '</button></div>' : '' )
			. '<div class="lbp-captcha__box"></div>'
			. '<p class="lbp-captcha__say' . ( $error ? ' is-error' : '' ) . '" id="' . esc_attr( $id ) . '" role="alert">' . esc_html( $error ) . '</p></div>';
	}

	/** Two letters, except where the services have texts for each country. */
	private static function language() {
		$parts = explode( '_', Liberonda_Privacy_Languages::current() );
		return $parts[0] . ( isset( $parts[1] ) && in_array( $parts[0], array( 'pt', 'zh' ), true ) ? '-' . $parts[1] : '' );
	}

	/**
	 * Check a submitted form. Call it when everything else is in order, because
	 * the answer of the service can be used only once.
	 *
	 * @return string '' when the form may go on, otherwise what to tell the person.
	 */
	public static function check( $place ) {
		if ( ! self::needed( $place ) ) {
			return '';
		}
		$token = Liberonda_Privacy_Request_Form::input( self::FIELD );
		$key   = $place . '|' . $token;
		if ( ! isset( self::$results[ $key ] ) ) {
			self::$results[ $key ] = self::decide( $place, $token );
		}
		return self::$results[ $key ];
	}

	private static function decide( $place, $token ) {
		// Each check costs a request to the service.
		if ( ! Liberonda_Privacy_REST::throttle( 'captcha', 60 ) ) {
			return self::text( 'cp_failed' );
		}
		$result = '' === $token ? ( self::is_down() ? 'down' : 'missing' ) : self::verify( $token, $place );
		if ( 'down' === $result ) {
			// The other two forms have limits of their own.
			return in_array( $place, array( 'requests', 'withdrawal' ), true ) || Liberonda_Privacy_REST::throttle( 'captcha_down', 10 ) ? '' : self::text( 'cp_load' );
		}
		return 'ok' === $result ? '' : self::text( 'missing' === $result ? 'cp_missing' : 'cp_failed' );
	}

	/** @return string 'ok', 'bad', or 'down' when the service or the keys do not work. */
	private static function verify( $token, $place ) {
		// Only what a token can look like is sent, so that nobody can provoke an answer that seems a failure.
		if ( ! preg_match( '/^[A-Za-z0-9._-]{1,8192}$/D', $token ) ) {
			return 'bad';
		}
		if ( get_transient( 'liberonda_privacy_captcha_down' ) ) {
			return 'down';
		}
		$s      = Liberonda_Privacy_Settings::get( 'captcha' );
		$answer = self::ask( $s['provider'], (string) get_option( self::SECRET, '' ), $token );
		$result = self::judge( $answer, $s['provider'], $s['mode'], 'liberonda_privacy_' . $place );
		if ( 'ok' === $result && self::state()['trouble'] ) {
			self::remember( array( 'trouble' => '', 'since' => 0 ) );
		}
		if ( 'ok' === $result && ! self::is_test( $answer ) ) {
			$low  = 'recaptcha' === $s['provider'] && 'score' === $s['mode'] && ( ! isset( $answer['score'] ) || $answer['score'] * 100 < $s['threshold'] );
			// The services may accept a token twice within a few seconds.
			$used = Liberonda_Privacy_REST::hit( 'captcha_token|' . $token, HOUR_IN_SECONDS ) > 1;
			return $low || $used ? 'bad' : 'ok';
		}
		if ( 'down' === $result ) {
			self::report( $answer );
		}
		return $result;
	}

	/** Ask the service whether it works, without data of anybody, at most once in five minutes. */
	private static function is_down() {
		if ( get_transient( 'liberonda_privacy_captcha_down' ) ) {
			return true;
		}
		if ( get_transient( 'liberonda_privacy_captcha_up' ) ) {
			return false;
		}
		$provider = self::get( 'provider' );
		$answer   = self::ask( $provider, (string) get_option( self::SECRET, '' ), 'none' );
		if ( 'down' === self::judge( $answer, $provider, '', '' ) ) {
			self::report( $answer );
			return true;
		}
		set_transient( 'liberonda_privacy_captcha_up', 1, 5 * MINUTE_IN_SECONDS );
		return false;
	}

	/** Only the token is sent: the address of the visitor is optional for both services. */
	private static function ask( $provider, $secret, $token ) {
		$response = wp_remote_post( self::VERIFY[ $provider ], array( 'timeout' => 5, 'redirection' => 0, 'user-agent' => 'Liberonda Privacy', 'body' => array( 'secret' => $secret, 'response' => $token ) ) );
		$answer   = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $answer ) && isset( $answer['success'] ) ? $answer : null;
	}

	private static function codes( $answer ) {
		return isset( $answer['error-codes'] ) ? (array) $answer['error-codes'] : array();
	}

	private static function refuses_keys( $answer ) {
		return (bool) array_intersect( array( 'invalid-input-secret', 'missing-input-secret' ), self::codes( $answer ) );
	}

	private static function is_test( $answer ) {
		return ! empty( $answer['metadata']['result_with_testing_key'] ) || ( isset( $answer['hostname'] ) && 'testkey.google.com' === $answer['hostname'] );
	}

	private static function judge( $answer, $provider, $mode, $action ) {
		if ( null === $answer || self::refuses_keys( $answer ) || in_array( 'internal-error', self::codes( $answer ), true ) ) {
			return 'down';
		}
		if ( true !== $answer['success'] ) {
			return 'bad';
		}
		if ( self::is_test( $answer ) ) {
			return 'ok';
		}
		// Solved on this site, and for this form. The reCAPTCHA box has no action.
		$here = isset( $answer['hostname'] ) && in_array( strtolower( $answer['hostname'] ), Liberonda_Privacy_Services::own_hosts(), true );
		$same = ( 'recaptcha' === $provider && 'score' !== $mode ) || ( isset( $answer['action'] ) && $action === $answer['action'] );
		return $here && $same ? 'ok' : 'bad';
	}

	/** Tell the administrator, and spare the next visitors the wait. */
	private static function report( $answer ) {
		set_transient( 'liberonda_privacy_captcha_down', 1, MINUTE_IN_SECONDS );
		self::remember( array( 'trouble' => self::refuses_keys( $answer ) ? 'keys' : 'silent', 'since' => time() ) );
	}

	/* ---------- Comments and registration ---------- */

	public static function comment_field( $field ) {
		return self::html( 'comments' ) . $field;
	}

	/** Only the public form passes here. */
	public static function comment_sent( $post_id ) {
		self::$comment = $post_id;
	}

	public static function comment_check( $approved ) {
		if ( ! self::$comment || is_wp_error( $approved ) ) {
			return $approved;
		}
		$error = self::check( 'comments' );
		return $error ? new WP_Error( 'liberonda_privacy_captcha', esc_html( $error ), 400 ) : $approved;
	}

	public static function registration_field() {
		echo self::html( 'registration' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}

	/** Other plugins use the same filter for forms that do not have the box. */
	public static function registration_check( $errors ) {
		return isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ? self::add_error( $errors, 'registration' ) : $errors;
	}

	/** Registration on a network, where a second step may ask for the address of a new site. */
	public static function signup_field( $errors ) {
		echo self::html( 'registration', is_wp_error( $errors ) ? $errors->get_error_message( 'liberonda_privacy_captcha' ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}

	/** The dashboard and other plugins use the same filter. */
	public static function signup_check( $result ) {
		if ( ! isset( $GLOBALS['pagenow'] ) || 'wp-signup.php' !== $GLOBALS['pagenow'] || ! self::needed( 'registration' ) ) {
			return $result;
		}
		$proof = self::signup_hash( $result['user_name'], $result['user_email'] );
		if ( 'validate-blog-signup' !== Liberonda_Privacy_Request_Form::input( 'stage' ) || ! hash_equals( $proof, Liberonda_Privacy_Request_Form::input( self::PROOF ) ) ) {
			self::add_error( $result['errors'], 'registration' );
		}
		self::$proof = $result['errors']->has_errors() ? '' : $proof;
		return $result;
	}

	public static function signup_proof( $step ) {
		if ( 'validate-site' === $step && self::$proof ) {
			echo '<input type="hidden" name="' . esc_attr( self::PROOF ) . '" value="' . esc_attr( self::$proof ) . '">';
		}
	}

	private static function signup_hash( $name, $email ) {
		return Liberonda_Privacy_Secret::hash( implode( '|', array( 'signup', strtolower( $name ), strtolower( $email ) ) ) );
	}

	public static function shop_field() {
		echo self::html( 'shop_registration' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}

	public static function shop_check( $errors ) {
		return self::add_error( $errors, 'shop_registration' );
	}

	private static function add_error( $errors, $place ) {
		$error = $errors->has_errors() ? '' : self::check( $place );
		if ( $error ) {
			$errors->add( 'liberonda_privacy_captcha', esc_html( $error ) );
		}
		return $errors;
	}

	/* ---------- Cookie list and documents ---------- */

	/** The service in use lists itself, among those that wait for consent. */
	public static function service( $all ) {
		$slug = self::active() ? self::get( 'provider' ) : '';
		if ( ! isset( $all[ $slug ] ) ) {
			return $all;
		}
		$change = array( 'auto' => true, 'plugins' => array(), 'category' => 'functional' );
		if ( 'turnstile' === $slug ) {
			$change['cookies'] = array();
		} else {
			// Since April 2026 Google works on behalf of the site, under the terms of Google Cloud.
			$change['privacy_url'] = 'https://cloud.google.com/terms/data-processing-addendum';
		}
		$all[ $slug ] = array_merge( $all[ $slug ], $change );
		return $all;
	}

	/** The service in use, null when there is none. */
	public static function in_use() {
		return self::active() ? Liberonda_Privacy_Services::get( self::get( 'provider' ) ) : null;
	}

	public static function saved( $group ) {
		if ( 'captcha' === $group ) {
			delete_transient( 'liberonda_privacy_captcha_down' );
			delete_transient( 'liberonda_privacy_captcha_up' );
			Liberonda_Privacy_Services::flush();
		}
	}

	/* ---------- Administration ---------- */

	public static function checks( $items ) {
		$provider = self::get( 'provider' );
		if ( 'none' === $provider ) {
			return $items;
		}
		$row = array(
			'id'     => 'captcha',
			'area'   => 'site',
			'status' => 'warn',
			'law'    => '',
			'fix'    => array( 'label' => __( 'Open the settings', 'liberonda-privacy' ), 'url' => admin_url( 'admin.php?page=liberonda-privacy-settings#spam' ) ),
		);
		$name  = Liberonda_Privacy_Services::name( $provider );
		$state = self::state();
		if ( ! self::active() ) {
			/* translators: %s: name of a service. */
			$row['title'] = sprintf( __( '%s is chosen but not active', 'liberonda-privacy' ), $name );
			$row['why']   = __( 'It starts working after you try the keys. Until then only the built-in protection is at work.', 'liberonda-privacy' );
		} elseif ( $state['trouble'] && $state['since'] > time() - WEEK_IN_SECONDS ) {
			/* translators: %s: name of a service. */
			$row['title'] = sprintf( __( '%s did not work in the last days', 'liberonda-privacy' ), $name );
			$row['why']   = 'keys' === $state['trouble']
				? __( 'It refuses your keys. Forms still arrive, protected only by the built-in limits. Enter the keys again and try them.', 'liberonda-privacy' )
				: __( 'It did not answer your server. Forms still arrived, protected only by the built-in limits. If it happens often, ask your hosting company whether outgoing connections are blocked.', 'liberonda-privacy' );
		} elseif ( preg_match( self::TEST_KEYS, self::get( 'site_key' ) ) ) {
			/* translators: %s: name of a service. */
			$row['title'] = sprintf( __( '%s uses test keys', 'liberonda-privacy' ), $name );
			$row['why']   = __( 'With these keys everybody passes, robots too. Replace them with your own.', 'liberonda-privacy' );
		} else {
			/* translators: %s: name of a service. */
			$row = array( 'status' => 'ok', 'fix' => null, 'title' => sprintf( __( '%s keeps robots out of your forms', 'liberonda-privacy' ), $name ), 'why' => '' ) + $row;
		}
		$items[] = $row;
		return $items;
	}

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/captcha', array( __CLASS__, 'describe' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/captcha', array( __CLASS__, 'rest_save' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/captcha/test', array( __CLASS__, 'rest_test' ) );
	}

	/** The state for the settings page. Of the secret only that there is one. */
	public static function describe() {
		$others = array();
		$active = (array) get_option( 'active_plugins', array() );
		foreach ( array( 'turnstile', 'recaptcha', 'hcaptcha', 'friendly-captcha' ) as $slug ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			if ( $s && array_intersect( $s['plugins'], $active ) ) {
				$others[] = $s['name'];
			}
		}
		return array(
			'values'     => Liberonda_Privacy_Settings::get( 'captcha' ),
			'secret_set' => '' !== (string) get_option( self::SECRET, '' ),
			'active'     => self::active(),
			'others'     => $others,
			'script'     => LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/captcha.js?ver=' . LIBERONDA_PRIVACY_VERSION,
			'lang'       => self::language(),
			'places'     => array_merge(
				Liberonda_Privacy_Settings::get( 'requests', 'enabled' ) ? array( 'requests' => __( 'Privacy requests', 'liberonda-privacy' ) ) : array(),
				Liberonda_Privacy_Withdrawal::enabled() ? array( 'withdrawal' => __( 'Withdrawal from purchases', 'liberonda-privacy' ) ) : array(),
				array( 'comments' => __( 'Comments and reviews', 'liberonda-privacy' ) ),
				get_option( 'users_can_register' ) ? array( 'registration' => __( 'WordPress registration', 'liberonda-privacy' ) ) : array(),
				class_exists( 'WooCommerce' ) ? array( 'shop_registration' => __( 'WooCommerce registration', 'liberonda-privacy' ) ) : array()
			),
		);
	}

	private static function key( $in, $name ) {
		return isset( $in[ $name ] ) && is_string( $in[ $name ] ) ? substr( preg_replace( '/[^A-Za-z0-9_.-]/', '', $in[ $name ] ), 0, 200 ) : '';
	}

	public static function rest_save( WP_REST_Request $r ) {
		$in     = (array) $r->get_json_params();
		$secret = self::key( $in, 'secret' );
		if ( '' !== $secret ) {
			update_option( self::SECRET, $secret, false );
		}
		if ( isset( $in['site_key'] ) ) {
			$in['site_key'] = self::key( $in, 'site_key' );
		}
		if ( isset( $in['provider'] ) && 'none' === $in['provider'] ) {
			update_option( self::SECRET, '', false );
		}
		Liberonda_Privacy_Settings::update( 'captcha', $in );
		return self::describe();
	}

	/** Verify a check that the administrator has just done with the keys in the form. */
	public static function rest_test( WP_REST_Request $r ) {
		$in       = (array) $r->get_json_params();
		$provider = self::key( $in, 'provider' );
		$mode     = 'score' === self::key( $in, 'mode' ) ? 'score' : 'checkbox';
		$secret   = self::key( $in, 'secret' );
		$secret   = '' === $secret ? (string) get_option( self::SECRET, '' ) : $secret;
		$token    = isset( $in['token'] ) && is_string( $in['token'] ) ? $in['token'] : '';
		if ( ! isset( self::VERIFY[ $provider ] ) || '' === $token || '' === $secret ) {
			return new WP_Error( 'liberonda_privacy_bad_request', __( 'Enter both keys first.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		$answer = self::ask( $provider, $secret, $token );
		$result = self::judge( $answer, $provider, $mode, 'liberonda_privacy_test' );
		if ( 'recaptcha' === $provider && 'ok' === $result && ! self::is_test( $answer ) && isset( $answer['score'] ) !== ( 'score' === $mode ) ) {
			return array( 'ok' => false, 'message' => __( 'The keys work, but they are for the other type of reCAPTCHA. Change the type above.', 'liberonda-privacy' ) );
		}
		if ( 'ok' === $result ) {
			self::remember( array( 'tried' => self::fingerprint( $provider, $mode, self::key( $in, 'site_key' ), $secret ), 'trouble' => '', 'since' => 0 ) );
			// These may be the keys already saved: the forms change now.
			do_action( 'liberonda_privacy_settings_updated', 'captcha', Liberonda_Privacy_Settings::get( 'captcha' ) );
			return array( 'ok' => true, 'message' => __( 'The keys work.', 'liberonda-privacy' ) );
		}
		if ( null === $answer ) {
			$message = __( 'Your server could not reach the service. Ask your hosting company whether outgoing connections are blocked.', 'liberonda-privacy' );
		} elseif ( self::refuses_keys( $answer ) || in_array( 'invalid-input-response', self::codes( $answer ), true ) ) {
			$message = __( 'The secret key is wrong, or belongs to another site key.', 'liberonda-privacy' );
		} elseif ( true === $answer['success'] ) {
			$message = __( 'The keys belong to another site. Add the address of this site where you created them.', 'liberonda-privacy' );
		} else {
			$message = __( 'The check was not accepted. Try again.', 'liberonda-privacy' );
		}
		return array( 'ok' => false, 'message' => $message );
	}
}

// Added when the file loads: settings and texts may be read before init() runs.
add_filter( 'liberonda_privacy_schema', array( 'Liberonda_Privacy_Captcha', 'schema' ) );
add_filter( 'liberonda_privacy_texts_catalog', array( 'Liberonda_Privacy_Captcha', 'texts' ) );
