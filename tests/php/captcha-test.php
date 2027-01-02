<?php
/**
 * Check against robots: when it applies, what it accepts, what happens when the
 * service does not answer. The service is simulated, with the answers it gives
 * for the keys its vendor publishes for tests.
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/sandbox.php';

global $wpdb;
$places = Liberonda_Privacy_Captcha::PLACES;
liberonda_privacy_sandbox( array( 'liberonda_privacy_captcha', Liberonda_Privacy_Captcha::SECRET, Liberonda_Privacy_Captcha::STATE, 'liberonda_privacy_services' ), array( 'liberonda_privacy_captcha', Liberonda_Privacy_Captcha::SECRET, Liberonda_Privacy_Captcha::STATE, 'liberonda_privacy_services' ) );
$fresh = function () {
	delete_transient( 'liberonda_privacy_captcha_down' );
	delete_transient( 'liberonda_privacy_captcha_up' );
};
$fresh();
register_shutdown_function( $fresh );
$_SERVER['REMOTE_ADDR'] = '198.18.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 );

$answer = array();
$sent   = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$answer, &$sent ) {
	$sent[] = array( 'url' => $url, 'body' => $args['body'], 'timeout' => $args['timeout'] );
	return is_array( $answer ) ? array( 'headers' => array(), 'cookies' => array(), 'response' => array( 'code' => 200, 'message' => '' ), 'body' => wp_json_encode( $answer ) ) : new WP_Error( 'http_request_failed', 'timeout' );
}, 10, 3 );
$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$good  = function ( $place, $extra = array() ) use ( $host ) {
	return $extra + array( 'success' => true, 'hostname' => $host, 'action' => 'liberonda_privacy_' . $place, 'error-codes' => array() );
};
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
$rest  = function ( $method, $path, $body = array() ) use ( $admin ) {
	wp_set_current_user( $admin->ID );
	$r = new WP_REST_Request( $method, '/liberonda-privacy/v1' . $path );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	$out = rest_do_request( $r )->get_data();
	wp_set_current_user( 0 );
	return $out;
};
// Every call stands for a request of its own.
$new_request = function () {
	$p = new ReflectionProperty( 'Liberonda_Privacy_Captcha', 'results' );
	$p->setAccessible( true );
	$p->setValue( null, array() );
};
$check = function ( $place, $token = null ) use ( $new_request ) {
	static $n = 0;
	$new_request();
	$_POST[ Liberonda_Privacy_Captcha::FIELD ] = null === $token ? 'token-' . wp_rand() . '-' . ++$n : $token;
	return Liberonda_Privacy_Captcha::check( $place );
};

/* ---------- off ---------- */

wp_set_current_user( 0 );
liberonda_privacy_eq( array( '', '', array() ), array( Liberonda_Privacy_Captcha::html( 'requests' ), $check( 'requests', '' ), $sent ), 'off by default, and nobody is contacted' );
$keys = array( 'provider' => 'turnstile', 'site_key' => '0xSITE', 'secret' => 'S3cret-key' );
$out  = $rest( 'POST', '/captcha', $keys );
liberonda_privacy_ok( $out['secret_set'] && ! $out['active'], 'saved keys do nothing before they are tried' );
liberonda_privacy_eq( '', Liberonda_Privacy_Captcha::html( 'requests' ), 'no box either' );

/* ---------- trying the keys ---------- */

$try     = function ( $a, $change = array() ) use ( &$answer, $rest, &$keys ) {
	$answer = $a;
	return $rest( 'POST', '/captcha/test', $change + array( 'token' => 't', 'mode' => 'checkbox' ) + $keys );
};
$wrong   = $try( array( 'success' => false, 'error-codes' => array( 'invalid-input-secret' ) ) );
$silent  = $try( null );
$foreign = $try( $good( 'test', array( 'hostname' => 'elsewhere.example' ) ) );
liberonda_privacy_ok( ! $wrong['ok'] && ! $silent['ok'] && ! $foreign['ok'] && 3 === count( array_unique( array( $wrong['message'], $silent['message'], $foreign['message'] ) ) ), 'each mistake has its own explanation' );
liberonda_privacy_ok( ! Liberonda_Privacy_Captcha::active(), 'still off' );
$try( $good( 'test' ), array( 'secret' => 'another' ) );
liberonda_privacy_ok( ! Liberonda_Privacy_Captcha::active(), 'other keys that work do not count for the saved ones' );
$out = $try( $good( 'test' ), array( 'secret' => '' ) );
liberonda_privacy_ok( $out['ok'] && Liberonda_Privacy_Captcha::active(), 'the saved keys work: the check is on' );

/* ---------- the secret ---------- */

$seen = wp_json_encode( array( $rest( 'GET', '/captcha' ), $rest( 'GET', '/settings' ), $rest( 'GET', '/export' ), $rest( 'GET', '/checks' ) ) ) . Liberonda_Privacy_Captcha::html( 'requests' );
liberonda_privacy_ok( false === strpos( $seen, 'S3cret-key' ) && false !== strpos( $seen, '0xSITE' ), 'the secret key is in no answer, export or page' );

/* ---------- the form ---------- */

wp_set_current_user( 0 );
$html = Liberonda_Privacy_Captcha::html( 'comments', 'Errore <b>' );
liberonda_privacy_ok( false === strpos( $html, '<script' ) && false === strpos( $html, 'challenges.cloudflare.com' ), 'the page asks nothing of the service' );
liberonda_privacy_ok( false !== strpos( $html, 'Errore &lt;b&gt;' ) && false !== strpos( $html, '<noscript>' ) && false !== strpos( $html, 'role="alert"' ), 'message, and a way without JavaScript' );
liberonda_privacy_ok( false !== strpos( $html, 'Consenti Cloudflare Turnstile' ), 'consent is asked next to the form' );

$sent   = array();
$answer = $good( 'requests' );
$once   = 'abc' . wp_rand();
liberonda_privacy_eq( '', $check( 'requests', $once ), 'a valid check passes' );
liberonda_privacy_eq( array( array( 'url' => Liberonda_Privacy_Captcha::VERIFY['turnstile'], 'body' => array( 'secret' => 'S3cret-key', 'response' => $once ), 'timeout' => 5 ) ), $sent, 'only the token is sent, not the address of the visitor' );
liberonda_privacy_ok( '' !== $check( 'requests', $once ), 'the same token does not pass again, even if the service would accept it' );
liberonda_privacy_ok( '' !== $check( 'withdrawal' ), 'a check done for another form' );
$answer = $good( 'requests', array( 'hostname' => 'elsewhere.example' ) );
liberonda_privacy_ok( '' !== $check( 'requests' ), 'or on another site' );
$answer = array( 'success' => false, 'error-codes' => array( 'timeout-or-duplicate' ) );
liberonda_privacy_ok( '' !== $check( 'requests' ), 'an old token' );
$answer = array( 'success' => false, 'error-codes' => array( 'invalid-input-response' ) );
liberonda_privacy_ok( '' !== $check( 'requests' ), 'a made-up token' );
$answer = array( 'success' => false, 'error-codes' => array( 'bad-request' ) );
liberonda_privacy_ok( '' !== $check( 'requests', str_repeat( 'x', 5000 ) ), 'nobody gets through by sending nonsense' );
$n      = count( $sent );
$answer = null;
foreach ( array( ' ', '%', 'à', '|', '"' ) as $odd ) {
	liberonda_privacy_ok( '' !== $check( 'requests', 'tok' . $odd . 'en' ), 'or characters that no token has' );
}
liberonda_privacy_ok( $n === count( $sent ) && ! get_transient( 'liberonda_privacy_captcha_down' ), 'and such a token does not reach the service' );
$n      = count( $sent );
$answer = array( 'success' => false, 'error-codes' => array( 'invalid-input-response' ) );
liberonda_privacy_ok( $check( 'requests', '' ) === $check( 'requests', '' ) && '' !== $check( 'requests', '' ) && $n + 1 === count( $sent ), 'no token: refused, and the service is asked only once whether it works' );
foreach ( $places as $place ) {
	liberonda_privacy_ok( '' !== $check( $place, '' ), "required: $place" );
}

/* ---------- people who are known ---------- */

$uid = wp_insert_user( array( 'user_login' => 'liberonda_privacy_c_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'c' . wp_rand() . '@captcha.test' ) );
wp_set_current_user( $uid );
liberonda_privacy_eq( array( false, true, true ), array( Liberonda_Privacy_Captcha::needed( 'comments' ), Liberonda_Privacy_Captcha::needed( 'requests' ), Liberonda_Privacy_Captcha::needed( 'withdrawal' ) ), 'an account with an address that is not proved' );
update_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, strtolower( wp_get_current_user()->user_email ) );
liberonda_privacy_eq( array( false, false ), array( Liberonda_Privacy_Captcha::needed( 'requests' ), Liberonda_Privacy_Captcha::needed( 'withdrawal' ) ), 'and with a proved one' );
wp_set_current_user( 0 );

/* ---------- the service does not work ---------- */

$fresh();
$answer = null;
$n      = count( $sent );
liberonda_privacy_eq( array( '', '', '' ), array( $check( 'requests' ), $check( 'withdrawal' ), $check( 'requests', '' ) ), 'no answer: people get through' );
liberonda_privacy_eq( $n + 1, count( $sent ), 'and only the first one waits' );
$row = function () use ( $rest ) {
	return current( wp_list_filter( $rest( 'GET', '/checks' )['items'], array( 'id' => 'captcha' ) ) );
};
liberonda_privacy_ok( 'warn' === $row()['status'] && false !== strpos( $row()['fix']['url'], '#spam' ), 'the administrator is told' );
$passed = 0;
for ( $i = 0; $i < 15; $i++ ) {
	$passed += '' === $check( 'comments' ) ? 1 : 0;
}
liberonda_privacy_eq( 10, $passed, 'comments then have a limit' );
$fresh();
$answer = array( 'success' => false, 'error-codes' => array( 'invalid-input-secret' ) );
liberonda_privacy_eq( '', $check( 'requests' ), 'keys that stopped working do not close the form' );
$silence = $row()['why'];
$fresh();
$answer = $good( 'requests' );
liberonda_privacy_eq( '', $check( 'requests' ), 'it works again' );
liberonda_privacy_ok( 'ok' === $row()['status'] && $silence !== $row()['why'], 'and the warning goes away' );
$_SERVER['REMOTE_ADDR'] = '198.19.1.' . wp_rand( 1, 250 );
$n = count( $sent );
for ( $i = 0; $i < 70; $i++ ) {
	$check( 'requests' );
}
liberonda_privacy_eq( $n + 60, count( $sent ), 'one visitor cannot make the site send requests without end' );
$_SERVER['REMOTE_ADDR'] = '198.19.2.' . wp_rand( 1, 250 );

/* ---------- comments and registration ---------- */

$errors = new WP_Error( 'empty_email', 'x' );
$n      = count( $sent );
Liberonda_Privacy_Captcha::shop_check( $errors );
liberonda_privacy_eq( $n, count( $sent ), 'the check is not used up while something else is wrong' );
$_POST[ Liberonda_Privacy_Captcha::FIELD ] = '';
liberonda_privacy_ok( Liberonda_Privacy_Captcha::shop_check( new WP_Error() )->has_errors(), 'shop registration without a check' );
liberonda_privacy_ok( ! Liberonda_Privacy_Captcha::registration_check( new WP_Error() )->has_errors(), 'forms of other plugins are left alone' );
$GLOBALS['pagenow'] = 'wp-login.php';
liberonda_privacy_ok( Liberonda_Privacy_Captcha::registration_check( new WP_Error() )->has_errors(), 'the form of WordPress is not' );
liberonda_privacy_eq( 1, Liberonda_Privacy_Captcha::comment_check( 1 ), 'comments from the dashboard and the REST API' );
Liberonda_Privacy_Captcha::comment_sent( 1 );
$new_request();
liberonda_privacy_ok( is_wp_error( Liberonda_Privacy_Captcha::comment_check( 1 ) ), 'comments from the page' );

// WordPress may ask twice whether the same comment is approved.
$fresh();
$answer = $good( 'comments' );
$post   = wp_insert_post( array( 'post_title' => 'Captcha', 'post_status' => 'publish', 'comment_status' => 'open' ) );
add_filter( 'wp_is_comment_flood', '__return_false', 99 );
add_filter( 'pre_wp_mail', '__return_false' );
$write = function ( $token ) use ( $post, $new_request ) {
	$new_request();
	$_POST[ Liberonda_Privacy_Captcha::FIELD ] = $token;
	do_action( 'pre_comment_on_post', $post );
	return wp_new_comment( array( 'comment_post_ID' => $post, 'comment_author' => 'Carla', 'comment_author_email' => 'carla@captcha.test', 'comment_author_url' => '', 'comment_content' => 'Commento ' . wp_rand(), 'comment_type' => 'comment', 'comment_parent' => 0, 'user_id' => 0 ), true );
};
$n     = count( $sent );
$runs  = 0;
add_filter( 'pre_comment_approved', function ( $a ) use ( &$runs ) {
	++$runs;
	return $a;
}, 1 );
$once = 'comment-' . wp_rand();
liberonda_privacy_ok( is_int( $write( $once ) ) && $n + 1 === count( $sent ), "a visitor can comment, and the service is asked once ($runs runs)" );
liberonda_privacy_ok( is_wp_error( $write( $once ) ), 'the same check does not pass for a second comment' );
wp_delete_post( $post, true );
$answer = $good( 'shop_registration' );
$new_request();
$_POST[ Liberonda_Privacy_Captcha::FIELD ] = 'shop-' . wp_rand();
liberonda_privacy_eq( array( false, false ), array( Liberonda_Privacy_Captcha::shop_check( new WP_Error() )->has_errors(), Liberonda_Privacy_Captcha::shop_check( new WP_Error() )->has_errors() ), 'the same for a registration checked twice' );

/* ---------- registration on a network ---------- */

$GLOBALS['pagenow'] = 'wp-signup.php';
$signup = function ( $token, $proof = '', $mail = 'rete@captcha.test' ) use ( $new_request ) {
	$new_request();
	$_POST[ Liberonda_Privacy_Captcha::FIELD ] = $token;
	$_POST[ Liberonda_Privacy_Captcha::PROOF ] = $proof;
	$out = apply_filters( 'wpmu_validate_user_signup', array( 'user_name' => 'rete', 'orig_username' => 'rete', 'user_email' => $mail, 'errors' => new WP_Error() ) );
	ob_start();
	do_action( 'signup_hidden_fields', 'validate-site' );
	preg_match( '/value="([^"]+)"/', ob_get_clean(), $m );
	return array( $out['errors']->get_error_message( 'liberonda_privacy_captcha' ), isset( $m[1] ) ? $m[1] : '' );
};
remove_filter( 'wpmu_validate_user_signup', 'signup_nonce_check' );
$answer = $good( 'registration' );
$_POST['stage'] = 'validate-user-signup';
liberonda_privacy_ok( '' !== $signup( '' )[0] && '' === $signup( '' )[1], 'not without the check' );
list( $error, $proof ) = $signup( 'net-' . wp_rand() );
liberonda_privacy_ok( '' === $error && '' !== $proof, 'the check opens the second step' );
$_POST['stage'] = 'validate-blog-signup';
$n = count( $sent );
liberonda_privacy_ok( '' === $signup( '', $proof )[0] && $proof === $signup( '', $proof )[1] && $n === count( $sent ), 'which does not ask again' );
liberonda_privacy_ok( '' !== $signup( '' )[0] && '' !== $signup( '', $proof, 'altra@captcha.test' )[0] && '' !== $signup( '', 'x' . $proof )[0], 'but cannot be reached directly, or with the proof of somebody else' );
ob_start();
do_action( 'signup_extra_fields', new WP_Error( 'liberonda_privacy_captcha', 'Ripeti' ) );
$html = ob_get_clean();
liberonda_privacy_ok( false !== strpos( $html, 'data-lbp-captcha' ) && false !== strpos( $html, 'Ripeti' ), 'the form has the box and the message' );
$GLOBALS['pagenow'] = 'user-new.php';
liberonda_privacy_eq( '', $signup( '' )[0], 'the dashboard is left alone' );

/* ---------- list of services and documents ---------- */

$s = Liberonda_Privacy_Services::get( 'turnstile' );
liberonda_privacy_ok( $s['active'] && Liberonda_Privacy_Services::needs_consent( 'turnstile' ), 'the service is in the list and waits for consent' );
$facts = new Liberonda_Privacy_Facts( 'it_IT' );
$block = current( wp_list_filter( Liberonda_Privacy_Document_Privacy::blocks( $facts ), array( 'id' => 'captcha' ) ) );
liberonda_privacy_ok( false !== strpos( $block['who'], 'Cloudflare, Inc.' ) && false !== strpos( $block['basis'], 'consenso' ) && false !== strpos( $block['purpose'], 'programmi automatici' ), 'privacy policy: provider, legal basis, purpose' );
liberonda_privacy_ok( in_array( 'Cloudflare, Inc.', wp_list_pluck( $facts->transfers(), 'provider' ), true ), 'and transfer' );

/* ---------- reCAPTCHA ---------- */

$keys = array( 'provider' => 'recaptcha', 'mode' => 'score', 'site_key' => '6Lx', 'secret' => 'G-secret' );
$rest( 'POST', '/captcha', $keys );
liberonda_privacy_ok( ! Liberonda_Privacy_Captcha::active() && ! Liberonda_Privacy_Services::get( 'turnstile' )['active'], 'another service: off again until its keys are tried' );
$out = $try( array( 'success' => true, 'hostname' => $host ), array( 'mode' => 'score' ) );
liberonda_privacy_ok( ! $out['ok'], 'keys of the other type' );
$try( $good( 'test', array( 'score' => 0.9 ) ), array( 'mode' => 'score' ) );
liberonda_privacy_ok( Liberonda_Privacy_Captcha::active() && Liberonda_Privacy_Services::needs_consent( 'recaptcha' ), 'on, and waits for consent' );
$answer = $good( 'requests', array( 'score' => 0.5 ) );
liberonda_privacy_eq( '', $check( 'requests' ), 'a sufficient score' );
$answer = $good( 'requests', array( 'score' => 0.4 ) );
liberonda_privacy_ok( '' !== $check( 'requests' ), 'a low one' );
$answer = $good( 'requests' );
liberonda_privacy_ok( '' !== $check( 'requests' ), 'none at all' );

$rest( 'POST', '/captcha', array( 'places' => array( 'comments', 'nonsense' ) ) );
liberonda_privacy_eq( array( true, false, array( 'comments' ) ), array( Liberonda_Privacy_Captcha::needed( 'comments' ), Liberonda_Privacy_Captcha::needed( 'requests' ), Liberonda_Privacy_Settings::get( 'captcha', 'places' ) ), 'only where it was chosen' );
$rest( 'POST', '/captcha', array( 'provider' => 'none' ) );
liberonda_privacy_eq( array( false, '' ), array( Liberonda_Privacy_Captcha::active(), (string) get_option( Liberonda_Privacy_Captcha::SECRET ) ), 'switched off, the secret key is forgotten' );

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $uid );
liberonda_privacy_done();
