<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/checks-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wp_set_current_user( 1 );
Liberonda_Privacy_Documents::install();
global $wpdb;
liberonda_privacy_sandbox( array( 'liberonda_privacy_general', 'liberonda_privacy_design', 'liberonda_privacy_profile', 'liberonda_privacy_requests', 'liberonda_privacy_setup', 'liberonda_privacy_services', 'liberonda_privacy_consents' ) );
$request = 0;
$post    = 0;
register_shutdown_function( function () use ( &$request, &$post ) {
	global $wpdb;
	if ( $request ) {
		$wpdb->delete( Liberonda_Privacy_Requests::table(), array( 'id' => $request ) );
	}
	if ( $post ) {
		wp_delete_post( $post, true );
	}
} );

$status = function ( $id ) {
	foreach ( Liberonda_Privacy_Checks::run()['items'] as $i ) {
		if ( $id === $i['id'] ) {
			return $i['status'];
		}
	}
	return '';
};
$fix    = function ( $id ) {
	return rest_do_request( new WP_REST_Request( 'POST', "/liberonda-privacy/v1/checks/$id/fix" ) );
};

$run = Liberonda_Privacy_Checks::run();
foreach ( $run['items'] as $i ) {
	liberonda_privacy_ok( $i['title'] && in_array( $i['status'], array( 'ok', 'warn', 'fail', 'info' ), true ), "{$i['id']} has a title and a status" );
	liberonda_privacy_ok( 'ok' === $i['status'] || '' !== $i['why'], "{$i['id']} explains why" );
	liberonda_privacy_ok( ! isset( $i['fix']['action'] ) || method_exists( 'Liberonda_Privacy_Checks', 'fix_' . $i['id'] ), "{$i['id']} offers a fix that exists" );
}
liberonda_privacy_ok( $run['score'] <= Liberonda_Privacy_Checks::MAX_SCORE, 'the score never promises everything' );
liberonda_privacy_ok( ! preg_match( '/100 ?%|fully compliant|guaranteed/i', wp_json_encode( $run ) ), 'no promise of compliance' );

// Break one thing at a time, see it reported, repair it.
Liberonda_Privacy_Services::activate( 'google-analytics' );
$design = Liberonda_Privacy_Settings::get( 'design' );
$breaks = array(
	'banner_on'        => array( 'general', array( 'enabled' => 0 ), 'fail' ),
	'blocking'         => array( 'general', array( 'blocking' => 0 ), 'fail' ),
	'consent_duration' => array( 'general', array( 'consent_duration' => 30 ), '' ),
	'advanced_mode'    => array( 'general', array( 'consent_mode_advanced' => 1 ), 'warn' ),
	'proof'            => array( 'general', array( 'log_enabled' => 0 ), 'warn' ),
	'retention'        => array( 'general', array( 'records_retention_days' => 0 ), 'warn' ),
	'close'            => array( 'design', array( 'banner' => array( 'show_close' => 0 ) ), '' ),
	'reopen'           => array( 'design', array( 'launcher' => array( 'style' => 'hidden' ) ), 'warn' ),
	'requests_page'    => array( 'requests', array( 'enabled' => 0 ), 'info' ),
);
if ( class_exists( 'WooCommerce' ) ) {
	$breaks['order_button'] = array( 'general', array( 'order_button' => 0 ), 'warn' );
	$breaks['withdrawal_function'] = array( 'requests', array( 'withdrawal_enabled' => 0 ), 'fail' );
}
Liberonda_Privacy_Settings::update( 'profile', array( 'country' => 'IT', 'sells_to' => 'consumers' ) );
foreach ( $breaks as $id => $b ) {
	Liberonda_Privacy_Settings::update( $b[0], $b[1] );
	if ( 'consent_duration' === $id ) {
		// Too short to be saved today, but an older version may have left it.
		update_option( 'liberonda_privacy_general', $b[1] + get_option( 'liberonda_privacy_general' ) );
		Liberonda_Privacy_Settings::flush();
	}
	$now = $status( $id );
	liberonda_privacy_ok( $b[2] ? $b[2] === $now : in_array( $now, array( 'warn', 'info' ), true ), "$id is noticed (got $now)" );
	if ( 'fail' === $b[2] ) {
		liberonda_privacy_ok( Liberonda_Privacy_Checks::run()['score'] <= Liberonda_Privacy_Checks::FAIL_SCORE, "$id keeps the score low" );
	}
	liberonda_privacy_eq( 200, $fix( $id )->get_status(), "$id can be fixed" );
	liberonda_privacy_ok( in_array( $status( $id ), array( 'ok', '' ), true ), "$id is in order after the fix" );
}
liberonda_privacy_eq( $design['colors'], Liberonda_Privacy_Settings::get( 'design' )['colors'], 'fixing the banner leaves its colours alone' );

Liberonda_Privacy_Settings::update( 'design', array( 'custom_css' => '.lbp-btn--alt { opacity: .4 }' ) );
liberonda_privacy_eq( 'warn', $status( 'reject' ), 'own styles on the buttons are pointed out' );

// Consents.
Liberonda_Privacy_Consents::save_all( array( array( 'id' => 't_forced', 'kind' => 'declaration', 'purpose' => 'marketing', 'title' => 'News', 'required' => true, 'label' => array( 'en_US' => 'I want news.' ), 'locations' => array( 'cf7:*' ) ) ) );
liberonda_privacy_eq( 'fail', $status( 'mandatory_consent' ), 'a mandatory marketing box is noticed, whatever its kind' );
$fix( 'mandatory_consent' );
liberonda_privacy_eq( false, Liberonda_Privacy_Consents::get( 't_forced' )['required'], 'it becomes optional' );
if ( Liberonda_Privacy_Documents::applies( 'terms' ) ) {
	liberonda_privacy_eq( 'warn', $status( 'checkout_terms' ), 'missing acceptance of the terms is noticed' );
	$fix( 'checkout_terms' );
	liberonda_privacy_eq( 'ok', $status( 'checkout_terms' ), 'the acceptance is added' );
}
foreach ( array( 'forms', 'registration' ) as $id ) {
	if ( 'warn' === $status( $id ) ) {
		$fix( $id );
		liberonda_privacy_eq( 'ok', $status( $id ), "$id is covered after the fix" );
	}
}
liberonda_privacy_eq( 't_forced', Liberonda_Privacy_Consents::get( 't_forced' )['id'], 'the existing items are still there' );

// A box that was switched off does not come back in its old places.
$box = Liberonda_Privacy_Consents::get( 'privacy_forms' );
if ( $box ) {
	Liberonda_Privacy_Consents::save( array_merge( $box, array( 'active' => false, 'locations' => array( 'woocommerce_checkout' ) ) ) );
	$fix( 'forms' );
	$box = Liberonda_Privacy_Consents::get( 'privacy_forms' );
	liberonda_privacy_ok( $box['active'] && ! in_array( 'woocommerce_checkout', $box['locations'], true ), 'only the forms that need it get the text back' );
}

// Deleting old proofs is announced, with their number.
$old = array( 'item' => 't_old', 'kind' => 'consent', 'purpose' => 'marketing', 'action' => 'given', 'created_at' => '2001-01-01 00:00:00' );
$wpdb->insert( Liberonda_Privacy_Records::table(), $old );
$old_id = $wpdb->insert_id;
Liberonda_Privacy_Settings::update( 'general', array( 'records_retention_days' => 0 ) );
$why = wp_list_pluck( Liberonda_Privacy_Checks::run()['items'], 'why', 'id' )['retention'];
liberonda_privacy_ok( preg_match( '/\d/', $why ), 'the correction says how many records it deletes' );
Liberonda_Privacy_Settings::update( 'general', array( 'records_retention_days' => 1825 ) );
$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'id' => $old_id ) );

// A proxy the site does not know.
liberonda_privacy_eq( '', (string) $status( 'proxy' ), 'without a proxy there is nothing to say' );
$_SERVER['REMOTE_ADDR'] = '10.0.0.5';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7';
liberonda_privacy_eq( 'warn', $status( 'proxy' ), 'visitors behind one address are noticed' );
unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );

// Other banners, payments, captcha and the theme, as the scan met them.
$scan = Liberonda_Privacy_Scanner::table();
liberonda_privacy_own_table( $scan );
$base = $status( 'other_plugins' );
Liberonda_Privacy_Services::activate( 'cookiebot', 'scan' );
$row = array_column( Liberonda_Privacy_Checks::run()['items'], null, 'id' )['other_plugins'];
liberonda_privacy_ok( 'warn' === $row['status'] && false !== strpos( $row['why'], 'Cookiebot' ), 'a second banner met by the scan is noticed' );
Liberonda_Privacy_Services::forget( 'cookiebot' );
Liberonda_Privacy_Services::activate( 'iubenda', 'scan' );
liberonda_privacy_eq( $base, $status( 'other_plugins' ), 'a policy kept at iubenda is no banner' );
Liberonda_Privacy_Scanner::ingest( home_url( '/' ), array( array( 'type' => 'inline', 'value' => 'iubenda' ) ) );
liberonda_privacy_eq( 'warn', $status( 'other_plugins' ), 'its code in the page is' );
Liberonda_Privacy_Services::forget( 'iubenda' );
if ( class_exists( 'WooCommerce' ) ) {
	liberonda_privacy_eq( array( '', '' ), array( (string) $status( 'captcha_checkout' ), (string) $status( 'payment_everywhere' ) ), 'nothing to say about payments' );
	Liberonda_Privacy_Scanner::ingest( wc_get_page_permalink( 'checkout' ), array( array( 'type' => 'script', 'value' => 'https://www.google.com/recaptcha/api.js' ), array( 'type' => 'script', 'value' => 'https://js.stripe.com/v3/' ) ) );
	liberonda_privacy_eq( array( 'warn', '' ), array( $status( 'captcha_checkout' ), (string) $status( 'payment_everywhere' ) ), 'a captcha that waits at the checkout' );
	$plain = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Chi siamo', 'post_content' => 'x' ) );
	Liberonda_Privacy_Scanner::ingest( get_permalink( $plain ), array( array( 'type' => 'script', 'value' => 'https://js.stripe.com/v3/' ) ) );
	liberonda_privacy_eq( 'info', $status( 'payment_everywhere' ), 'a payment service on a page that sells nothing' );
	wp_delete_post( $plain, true );
}
$wpdb->query( "DELETE FROM $scan" );
add_filter( 'pre_option_' . Liberonda_Privacy_Theme_Scripts::OPTION, $theme = function () {
	return array( 'theme' => get_stylesheet(), 'scripts' => array( 'theme-main' => 'google-maps' ) );
} );
liberonda_privacy_eq( 'info', $status( 'theme_scripts' ), 'a theme script that expects a map' );
remove_filter( 'pre_option_' . Liberonda_Privacy_Theme_Scripts::OPTION, $theme );

// Scripts of the theme do not wait only because of a library.
$s = wp_scripts();
wp_register_script( 't-maps', 'https://maps.googleapis.com/maps/api/js?key=x', array(), null );
wp_register_script( 't-main', get_stylesheet_directory_uri() . '/main.js', array( 't-maps' ), null );
wp_register_script( 't-other', plugins_url( 'x/other.js' ), array( 't-maps' ), null );
liberonda_privacy_eq( array( null, 'google-maps', 'google-maps', null ), array( Liberonda_Privacy_Theme_Scripts::release( 'google-maps', 't-main' ), Liberonda_Privacy_Theme_Scripts::release( 'google-maps', 't-other' ), Liberonda_Privacy_Theme_Scripts::release( 'google-maps', 't-maps' ), Liberonda_Privacy_Theme_Scripts::release( null, 't-main' ) ), 'only the script of the theme is let through' );
remove_action( 'shutdown', array( 'Liberonda_Privacy_Theme_Scripts', 'remember' ) );
foreach ( array( 't-maps', 't-main', 't-other' ) as $h ) {
	wp_deregister_script( $h );
}

// Late requests and old links.
$wpdb->insert( Liberonda_Privacy_Requests::table(), array( 'reference' => 'TEST-CHECK', 'type' => 'access', 'status' => 'new', 'received_at' => '2026-01-01 00:00:00', 'due_at' => '2026-02-01 00:00:00' ) );
$request = $wpdb->insert_id;
liberonda_privacy_eq( 'fail', $status( 'requests_overdue' ), 'a late request is noticed' );
$post = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Old', 'post_content' => '<a href="https://ec.europa.eu/consumers/odr">ODR</a>' ) );
liberonda_privacy_eq( 'warn', $status( 'odr_link' ), 'a link to the closed platform is noticed' );

// Duties of single countries and sectors.
if ( class_exists( 'WooCommerce' ) ) {
	$with = function ( $profile ) {
		Liberonda_Privacy_Settings::update( 'profile', $profile + array( 'country' => 'IT', 'sells_to' => 'consumers', 'sells' => array( 'physical' ), 'guarantee_notice' => 'unknown', 'small_business' => 'unknown', 'accessibility_url' => '', 'adr_takes_part' => 'unknown', 'retention' => array() ) );
		return wp_list_pluck( Liberonda_Privacy_Checks::run()['items'], 'status', 'id' );
	};
	$is   = function ( $expected, $profile, $why ) use ( $with ) {
		$now = $with( $profile );
		foreach ( $expected as $id => $want ) {
			liberonda_privacy_eq( $want, isset( $now[ $id ] ) ? $now[ $id ] : '', "$id: $why" );
		}
	};
	$is( array( 'guarantee_notice' => 'info', 'guarantee_period' => '', 'cancel_button' => '', 'mediator' => '', 'accessibility' => 'info', 'order_retention' => '' ), array(), 'Italy, nothing answered' );
	$is( array( 'guarantee_notice' => 'ok', 'accessibility' => 'ok' ), array( 'guarantee_notice' => 'yes', 'small_business' => 'no', 'accessibility_url' => 'https://example.test/a' ), 'done' );
	$is( array( 'guarantee_notice' => 'warn', 'accessibility' => 'warn' ), array( 'guarantee_notice' => 'no', 'small_business' => 'no' ), 'not done' );
	$is( array( 'accessibility' => '' ), array( 'small_business' => 'yes' ), 'very small businesses are exempt' );
	$is( array( 'cancel_button' => 'warn', 'mediator' => 'info', 'guarantee_period' => '' ), array( 'country' => 'DE', 'sells' => array( 'subscriptions' ) ), 'German subscriptions' );
	$is( array( 'cancel_button' => '', 'mediator' => '' ), array( 'country' => 'DE', 'adr_takes_part' => 'no' ), 'German shop without subscriptions that answered' );
	$is( array( 'guarantee_period' => 'info', 'order_retention' => 'info', 'mediator' => '' ), array( 'country' => 'GR' ), 'periods we do not know' );
	$is( array( 'order_retention' => '' ), array( 'country' => 'AT', 'retention' => array( 'orders' => 84 ) ), 'period entered by the owner' );
	$is( array( 'guarantee_notice' => '', 'guarantee_period' => '', 'cancel_button' => '', 'mediator' => '', 'accessibility' => '' ), array( 'country' => 'DE', 'sells_to' => 'business', 'sells' => array( 'physical', 'subscriptions' ) ), 'a shop for companies' );
	$with( array( 'country' => 'FR', 'adr_name' => '', 'adr_address' => '', 'adr_url' => '' ) );
	$row = array_column( Liberonda_Privacy_Checks::run()['items'], null, 'id' )['details'];
	liberonda_privacy_ok( 'fail' === $row['status'] && false !== strpos( $row['why'], Liberonda_Privacy_Setup::label( 'adr_name' ) ), 'the mediator of a French shop is among the missing details' );
	$cancel = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Verträge hier kündigen', 'post_content' => 'x' ) );
	$is( array( 'cancel_button' => 'ok' ), array( 'country' => 'DE', 'sells' => array( 'subscriptions' ) ), 'a page with the button is recognised' );
	wp_delete_post( $cancel, true );
	$with( array() );
}

// The order button: the whole text has to match.
foreach ( array( 'Ordine con obbligo di pagare', 'Acquista ora', ' paga ora! ', 'Buy now', 'Pay now', 'Jetzt kaufen', 'Payer', 'Comprar ahora', 'Nu kopen', 'Kupuję i płacę', 'Encomenda com obrigação de pagar' ) as $text ) {
	liberonda_privacy_ok( Liberonda_Privacy_Order_Button::is_clear( $text ), "“$text” is clear" );
}
foreach ( array( '', 'Invia ordine', 'Place order', 'Continua al pagamento', 'Acquisti', 'Pagina successiva', 'Kaufen oder später entscheiden', 'Payment details', 'Vai a PayPal', 'Bestellung abschicken', 'Commander', 'Buyer area' ) as $text ) {
	liberonda_privacy_ok( ! Liberonda_Privacy_Order_Button::is_clear( $text ), "“$text” has to be read by a person" );
}

// Access.
liberonda_privacy_eq( 400, $fix( 'beyond_checks' )->get_status(), 'what has no fix says so' );
liberonda_privacy_eq( 400, $fix( 'nothing' )->get_status(), 'unknown ids are refused' );
wp_set_current_user( 0 );
liberonda_privacy_ok( in_array( $fix( 'banner_on' )->get_status(), array( 401, 403 ), true ), 'visitors cannot run a fix' );
wp_set_current_user( 1 );
liberonda_privacy_done();
