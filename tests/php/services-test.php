<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/services-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wpog_sandbox( array( 'wpog_services', 'wpog_custom_services' ), array( 'wpog_services', 'wpog_custom_services' ) );
switch_to_locale( 'en_US' );

// Library quality.
$slugs = array();
foreach ( WPOG_Services::library() as $slug => $s ) {
	wpog_ok( preg_match( '/^[a-z0-9-]+$/', $slug ), "$slug: slug" );
	wpog_ok( in_array( $s['category'], WPOG_Schema::CATEGORIES, true ), "$slug: category" );
	wpog_ok( '' !== $s['purpose']['it'] && '' !== $s['purpose']['en'], "$slug: purposes" );
	wpog_ok( ! empty( $s['first_party'] ) || preg_match( '#^https://#', $s['privacy_url'] ), "$slug: privacy address" );
	foreach ( $s['cookies'] as $c ) {
		wpog_ok( (bool) preg_match( '/^(session|persistent|\d+ (minute|hour|day|month|year)s?)$/', $c['duration'] ), "$slug: duration of {$c['name']}: {$c['duration']}" );
	}
	foreach ( $s['domains'] as $d ) {
		$sample = '/' === $d[0] ? $d : 'https://' . str_replace( array( '.*', '*' ), array( '.it', 'zz' ), $d );
		wpog_ok( null !== WPOG_Services::match_url( $sample ), "$slug: $d is matched" );
	}
}

// Addresses.
foreach ( array(
	'https://www.googletagmanager.com/gtag/js?id=G-ABC'     => 'google-analytics',
	'https://www.googletagmanager.com/gtag/js?id=AW-123'    => 'google-ads',
	'https://www.googletagmanager.com/gtm.js?id=GTM-1'      => 'google-tag-manager',
	'//connect.facebook.net/en_US/fbevents.js'              => 'meta-pixel',
	'https://connect.facebook.net/it_IT/sdk.js'             => 'facebook',
	'https://www.facebook.com/tr?id=1&ev=PageView'          => 'meta-pixel',
	'https://www.youtube-nocookie.com/embed/x'              => 'youtube',
	'https://www.google.com/maps/embed?pb=1'                => 'google-maps',
	'https://www.google.co.uk/maps/embed?pb=1'              => 'google-maps',
	'https://maps.google.it/maps?q=trieste&output=embed'    => 'google-maps',
	'https://www.google.com/recaptcha/api.js'               => 'recaptcha',
	'https://www.gstatic.com/recaptcha/releases/x.js'       => 'recaptcha',
	'https://fonts.googleapis.com/css2?family=Inter'        => 'google-fonts',
	'https://js.stripe.com/v3/'                             => 'stripe',
	'https://notyoutube.com/embed/x'                        => null,
	'https://youtube.com.evil.example/x'                    => null,
	'https://example.org/youtube.com/x'                     => null,
	'javascript:alert(1)//youtube.com'                      => null,
	'https://user@www.youtube.com:443/embed/x'              => 'youtube',
	home_url( '/wp-content/themes/a/youtube.com.js' )       => null,
	home_url( '/wp-content/plugins/woocommerce/assets/js/sourcebuster/sourcebuster.min.js' ) => 'woocommerce-attribution',
) as $url => $slug ) {
	wpog_eq( $slug, WPOG_Services::match_url( $url ), $url );
}

// Inline code.
wpog_eq( 'google-analytics', WPOG_Services::match_inline( "gtag('js', new Date()); gtag('config', 'G-1');" ), 'inline analytics' );
wpog_eq( 'google-ads', WPOG_Services::match_inline( "gtag('js', new Date()); gtag('config', 'AW-1');" ), 'inline ads' );
wpog_eq( 'google-tag-manager', WPOG_Services::match_inline( "w[l].push({'gtm.start':new Date()});" ), 'inline tag manager' );
wpog_eq( 'meta-pixel', WPOG_Services::match_inline( "fbq('init','1')" ), 'inline pixel' );
wpog_eq( null, WPOG_Services::match_inline( 'jQuery(function(){ console.log(1) })' ), 'plain code' );

// Choices.
wpog_ok( WPOG_Services::needs_consent( 'youtube' ), 'an unlisted service needs consent' );
WPOG_Services::activate( 'youtube', 'scan' );
wpog_eq( 'scan', WPOG_Services::active()['youtube']['source'], 'source of an automatic activation' );
WPOG_Services::deactivate( 'youtube' );
WPOG_Services::activate( 'youtube', 'scan' );
wpog_ok( ! isset( WPOG_Services::active()['youtube'] ), 'a scan does not undo a manual choice' );
wpog_ok( ! WPOG_Services::needs_consent( 'youtube' ), 'a service switched off is left alone' );
wpog_ok( ! WPOG_Services::activate( 'nothing' ), 'unknown slug' );
WPOG_Services::activate( 'google-analytics' );
wpog_ok( in_array( '_ga', wp_list_pluck( WPOG_Services::cookies( 'analytics' ), 'name' ), true ), 'cookies of a category' );
wpog_eq( '2 anni', WPOG_Services::duration( '2 years', 'it_IT' ), 'duration in Italian' );
wpog_eq( '1 anno', WPOG_Services::duration( '1 year', 'it_IT' ), 'singular duration' );
wpog_ok( WPOG_Services::purpose( 'youtube', 'it_IT' ) !== WPOG_Services::purpose( 'youtube', 'en_US' ), 'purposes per language' );

// Custom services.
wpog_ok( false === WPOG_Services::save_custom( 'youtube', array( 'name' => 'x' ) ), 'built-in slugs are protected' );
WPOG_Services::save_custom( 'custom-a', array( 'name' => '<b>A</b>', 'category' => 'analytics', 'domains' => array( 'https://www.Stats.example/js/', 'bad domain', 'javascript:x' ), 'inline' => array( 'ab' ), 'privacy_url' => 'javascript:alert(1)', 'cookies' => array( array( 'name' => 'aa' ) ) ) );
$a = WPOG_Services::get( 'custom-a' );
wpog_eq( array( 'stats.example/js/' ), $a['domains'], 'domains are cleaned' );
wpog_eq( array( 'A', array(), '' ), array( $a['name'], $a['inline'], $a['privacy_url'] ), 'other fields are cleaned' );
wpog_eq( 'custom-a', WPOG_Services::match_url( 'https://cdn.stats.example/js/a.js' ), 'custom service matches' );
wpog_eq( null, WPOG_Services::match_url( 'https://stats.example/css/a.css' ), 'outside its path' );
WPOG_Services::extend( 'custom-a', 'domains', 'more.example' );
wpog_eq( 'custom-a', WPOG_Services::match_url( 'https://more.example/' ), 'extended service' );
// Texts in several languages survive editing.
wp_set_current_user( 1 );
$put = function ( $body ) {
	$r = new WP_REST_Request( 'PUT', '/wpog/v2/custom-services/custom-a' );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	foreach ( rest_do_request( $r )->get_data()['active'] as $s ) {
		if ( 'custom-a' === $s['slug'] ) {
			return $s;
		}
	}
};
$form = array( 'name' => 'A', 'purposes' => array( 'it_IT' => 'Mappe', 'en_US' => 'Maps', 'de_DE' => 'Karten', '<x>' => 'no' ), 'cookies' => array( array( 'name' => 'aa', 'purposes' => array( 'it_IT' => 'Uno', 'en_US' => '' ) ) ) );
$back = $put( $form );
$back = $put( $back );
wpog_eq( array( 'Mappe', 'Maps', 'Karten' ), array( WPOG_Services::purpose( 'custom-a', 'it_IT' ), WPOG_Services::purpose( 'custom-a', 'en_US' ), WPOG_Services::purpose( 'custom-a', 'de_DE' ) ), 'every language is kept' );
wpog_ok( ! isset( $back['purposes']['<x>'] ) && ! array_diff( WPOG_Texts::locales(), array_keys( $back['purposes'] ) ), 'one entry for each language of the site' );
wpog_eq( 'Maps', WPOG_Services::purpose( 'custom-a', 'fr_FR' ), 'other languages fall back to English' );
wpog_eq( 'Uno', WPOG_Services::get( 'custom-a' )['cookies'][0]['purpose']['it_IT'], 'texts of cookies too' );
WPOG_Services::delete_custom( 'custom-a' );
wpog_eq( null, WPOG_Services::get( 'custom-a' ), 'deleted' );

// REST and import.
wp_set_current_user( 0 );
$req = new WP_REST_Request( 'GET', '/wpog/v2/services' );
wpog_eq( 401, rest_do_request( $req )->get_status(), 'closed to visitors' );
wp_set_current_user( 1 );
$data = rest_do_request( $req )->get_data();
wpog_eq( array( 'active', 'library', 'categories' ), array_keys( $data ), 'services payload' );
$req = new WP_REST_Request( 'POST', '/wpog/v2/services/vimeo' );
$req->set_header( 'content-type', 'application/json' );
$req->set_body( wp_json_encode( array( 'active' => true, 'category' => 'marketing', 'note' => '<i>n</i>' ) ) );
rest_do_request( $req );
$v = WPOG_Services::active()['vimeo'];
wpog_eq( array( 'marketing', 'functional', 'n' ), array( $v['category'], $v['default_category'], $v['note'] ), 'override saved' );
do_action( 'wpog_import', array( 'wpog_services' => array( 'vimeo' => array( 'active' => 0, 'category' => 'nonsense' ), 'hack' => array( 'active' => 1 ) ) ) );
wpog_ok( ! isset( WPOG_Services::active()['vimeo'] ) && 'marketing' === WPOG_Services::get( 'vimeo' )['category'], 'import is sanitised' );

$t = microtime( true );
for ( $i = 0; $i < 10000; $i++ ) {
	WPOG_Services::match_url( 'https://cdn.sub.example.com/assets/file.js?ver=1' );
}
printf( "match_url: %.1f µs\n", ( microtime( true ) - $t ) * 100 );

// A cookie the library lists already is not added again, nor shown twice if it was saved before.
$count = function () {
	return count( array_filter( WPOG_Services::get( 'woocommerce' )['cookies'], function ( $c ) { return 'storeApiNonce' === $c['name']; } ) );
};
wpog_ok( WPOG_Services::extend( 'woocommerce', 'cookies', array( 'name' => 'storeApiNonce', 'type' => 'local' ) ), 'a listed cookie is accepted' );
wpog_eq( 1, $count(), 'and not repeated' );
$saved = get_option( 'wpog_services' );
$saved['woocommerce']['cookies'] = array( array( 'name' => 'storeApiNonce', 'type' => 'local', 'duration' => '', 'purpose' => '' ) );
update_option( 'wpog_services', $saved );
WPOG_Services::flush();
wpog_eq( 1, $count(), 'also when it was saved earlier' );

// Paying is necessary, measuring is not.
wpog_eq( array( 'paypal', 'paypal-marketing', 'paypal-marketing', 'paypal' ), array_map( array( 'WPOG_Services', 'match_url' ), array( 'https://www.paypal.com/sdk/js?client-id=x', 'https://www.paypal.com/tagmanager/pptm.js?id=x', 'https://www.paypalobjects.com/muse/noop.js', 'https://www.paypalobjects.com/api/checkout.js' ) ), 'PayPal: buttons and marketing are told apart' );
wpog_ok( ! WPOG_Services::needs_consent( 'paypal' ) && WPOG_Services::needs_consent( 'paypal-marketing' ), 'and only the second waits' );
wpog_done();
