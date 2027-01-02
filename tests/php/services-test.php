<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/services-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

liberonda_privacy_sandbox( array( 'liberonda_privacy_services', 'liberonda_privacy_custom_services' ), array( 'liberonda_privacy_services', 'liberonda_privacy_custom_services' ) );
switch_to_locale( 'en_US' );

// Library quality.
$slugs = array();
foreach ( Liberonda_Privacy_Services::library() as $slug => $s ) {
	liberonda_privacy_ok( preg_match( '/^[a-z0-9-]+$/', $slug ), "$slug: slug" );
	liberonda_privacy_ok( in_array( $s['category'], Liberonda_Privacy_Schema::CATEGORIES, true ), "$slug: category" );
	liberonda_privacy_ok( '' !== $s['purpose']['it'] && '' !== $s['purpose']['en'], "$slug: purposes" );
	liberonda_privacy_ok( ! empty( $s['first_party'] ) || preg_match( '#^https://#', $s['privacy_url'] ), "$slug: privacy address" );
	foreach ( $s['cookies'] as $c ) {
		liberonda_privacy_ok( (bool) preg_match( '/^(session|persistent|\d+ (minute|hour|day|month|year)s?)$/', $c['duration'] ), "$slug: duration of {$c['name']}: {$c['duration']}" );
	}
	foreach ( $s['domains'] as $d ) {
		$sample = '/' === $d[0] ? $d : 'https://' . str_replace( array( '.*', '*' ), array( '.it', 'zz' ), $d );
		liberonda_privacy_ok( null !== Liberonda_Privacy_Services::match_url( $sample ), "$slug: $d is matched" );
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
	liberonda_privacy_eq( $slug, Liberonda_Privacy_Services::match_url( $url ), $url );
}

// Inline code.
liberonda_privacy_eq( 'google-analytics', Liberonda_Privacy_Services::match_inline( "gtag('js', new Date()); gtag('config', 'G-1');" ), 'inline analytics' );
liberonda_privacy_eq( 'google-ads', Liberonda_Privacy_Services::match_inline( "gtag('js', new Date()); gtag('config', 'AW-1');" ), 'inline ads' );
liberonda_privacy_eq( 'google-tag-manager', Liberonda_Privacy_Services::match_inline( "w[l].push({'gtm.start':new Date()});" ), 'inline tag manager' );
liberonda_privacy_eq( 'meta-pixel', Liberonda_Privacy_Services::match_inline( "fbq('init','1')" ), 'inline pixel' );
liberonda_privacy_eq( null, Liberonda_Privacy_Services::match_inline( 'jQuery(function(){ console.log(1) })' ), 'plain code' );

// Choices.
liberonda_privacy_ok( Liberonda_Privacy_Services::needs_consent( 'youtube' ), 'an unlisted service needs consent' );
Liberonda_Privacy_Services::activate( 'youtube', 'scan' );
liberonda_privacy_eq( 'scan', Liberonda_Privacy_Services::active()['youtube']['source'], 'source of an automatic activation' );
Liberonda_Privacy_Services::deactivate( 'youtube' );
Liberonda_Privacy_Services::activate( 'youtube', 'scan' );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Services::active()['youtube'] ), 'a scan does not undo a manual choice' );
liberonda_privacy_ok( ! Liberonda_Privacy_Services::needs_consent( 'youtube' ), 'a service switched off is left alone' );
liberonda_privacy_ok( ! Liberonda_Privacy_Services::activate( 'nothing' ), 'unknown slug' );
Liberonda_Privacy_Services::activate( 'google-analytics' );
liberonda_privacy_ok( in_array( '_ga', wp_list_pluck( Liberonda_Privacy_Services::cookies( 'analytics' ), 'name' ), true ), 'cookies of a category' );
liberonda_privacy_eq( '2 anni', Liberonda_Privacy_Services::duration( '2 years', 'it_IT' ), 'duration in Italian' );
liberonda_privacy_eq( '1 anno', Liberonda_Privacy_Services::duration( '1 year', 'it_IT' ), 'singular duration' );
liberonda_privacy_ok( Liberonda_Privacy_Services::purpose( 'youtube', 'it_IT' ) !== Liberonda_Privacy_Services::purpose( 'youtube', 'en_US' ), 'purposes per language' );

// Custom services.
liberonda_privacy_ok( false === Liberonda_Privacy_Services::save_custom( 'youtube', array( 'name' => 'x' ) ), 'built-in slugs are protected' );
Liberonda_Privacy_Services::save_custom( 'custom-a', array( 'name' => '<b>A</b>', 'category' => 'analytics', 'domains' => array( 'https://www.Stats.example/js/', 'bad domain', 'javascript:x' ), 'inline' => array( 'ab' ), 'privacy_url' => 'javascript:alert(1)', 'cookies' => array( array( 'name' => 'aa' ) ) ) );
$a = Liberonda_Privacy_Services::get( 'custom-a' );
liberonda_privacy_eq( array( 'stats.example/js/' ), $a['domains'], 'domains are cleaned' );
liberonda_privacy_eq( array( 'A', array(), '' ), array( $a['name'], $a['inline'], $a['privacy_url'] ), 'other fields are cleaned' );
liberonda_privacy_eq( 'custom-a', Liberonda_Privacy_Services::match_url( 'https://cdn.stats.example/js/a.js' ), 'custom service matches' );
liberonda_privacy_eq( null, Liberonda_Privacy_Services::match_url( 'https://stats.example/css/a.css' ), 'outside its path' );
Liberonda_Privacy_Services::extend( 'custom-a', 'domains', 'more.example' );
liberonda_privacy_eq( 'custom-a', Liberonda_Privacy_Services::match_url( 'https://more.example/' ), 'extended service' );
// Texts in several languages survive editing.
wp_set_current_user( 1 );
$put = function ( $body ) {
	$r = new WP_REST_Request( 'PUT', '/liberonda-privacy/v1/custom-services/custom-a' );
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
liberonda_privacy_eq( array( 'Mappe', 'Maps', 'Karten' ), array( Liberonda_Privacy_Services::purpose( 'custom-a', 'it_IT' ), Liberonda_Privacy_Services::purpose( 'custom-a', 'en_US' ), Liberonda_Privacy_Services::purpose( 'custom-a', 'de_DE' ) ), 'every language is kept' );
liberonda_privacy_ok( ! isset( $back['purposes']['<x>'] ) && ! array_diff( Liberonda_Privacy_Texts::locales(), array_keys( $back['purposes'] ) ), 'one entry for each language of the site' );
liberonda_privacy_eq( 'Maps', Liberonda_Privacy_Services::purpose( 'custom-a', 'fr_FR' ), 'other languages fall back to English' );
liberonda_privacy_eq( 'Uno', Liberonda_Privacy_Services::get( 'custom-a' )['cookies'][0]['purpose']['it_IT'], 'texts of cookies too' );
Liberonda_Privacy_Services::delete_custom( 'custom-a' );
liberonda_privacy_eq( null, Liberonda_Privacy_Services::get( 'custom-a' ), 'deleted' );

// REST and import.
wp_set_current_user( 0 );
$req = new WP_REST_Request( 'GET', '/liberonda-privacy/v1/services' );
liberonda_privacy_eq( 401, rest_do_request( $req )->get_status(), 'closed to visitors' );
wp_set_current_user( 1 );
$data = rest_do_request( $req )->get_data();
liberonda_privacy_eq( array( 'active', 'library', 'categories' ), array_keys( $data ), 'services payload' );
$req = new WP_REST_Request( 'POST', '/liberonda-privacy/v1/services/vimeo' );
$req->set_header( 'content-type', 'application/json' );
$req->set_body( wp_json_encode( array( 'active' => true, 'category' => 'marketing', 'note' => '<i>n</i>' ) ) );
rest_do_request( $req );
$v = Liberonda_Privacy_Services::active()['vimeo'];
liberonda_privacy_eq( array( 'marketing', 'functional', 'n' ), array( $v['category'], $v['default_category'], $v['note'] ), 'override saved' );
do_action( 'liberonda_privacy_import', array( 'liberonda_privacy_services' => array( 'vimeo' => array( 'active' => 0, 'category' => 'nonsense' ), 'hack' => array( 'active' => 1 ) ) ) );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Services::active()['vimeo'] ) && 'marketing' === Liberonda_Privacy_Services::get( 'vimeo' )['category'], 'import is sanitised' );

$t = microtime( true );
for ( $i = 0; $i < 10000; $i++ ) {
	Liberonda_Privacy_Services::match_url( 'https://cdn.sub.example.com/assets/file.js?ver=1' );
}
printf( "match_url: %.1f µs\n", ( microtime( true ) - $t ) * 100 );

// A cookie the library lists already is not added again, nor shown twice if it was saved before.
$count = function () {
	return count( array_filter( Liberonda_Privacy_Services::get( 'woocommerce' )['cookies'], function ( $c ) { return 'storeApiNonce' === $c['name']; } ) );
};
liberonda_privacy_ok( Liberonda_Privacy_Services::extend( 'woocommerce', 'cookies', array( 'name' => 'storeApiNonce', 'type' => 'local' ) ), 'a listed cookie is accepted' );
liberonda_privacy_eq( 1, $count(), 'and not repeated' );
$saved = get_option( 'liberonda_privacy_services' );
$saved['woocommerce']['cookies'] = array( array( 'name' => 'storeApiNonce', 'type' => 'local', 'duration' => '', 'purpose' => '' ) );
update_option( 'liberonda_privacy_services', $saved );
Liberonda_Privacy_Services::flush();
liberonda_privacy_eq( 1, $count(), 'also when it was saved earlier' );

// Paying is necessary, measuring is not.
liberonda_privacy_eq( array( 'paypal', 'paypal-marketing', 'paypal-marketing', 'paypal' ), array_map( array( 'Liberonda_Privacy_Services', 'match_url' ), array( 'https://www.paypal.com/sdk/js?client-id=x', 'https://www.paypal.com/tagmanager/pptm.js?id=x', 'https://www.paypalobjects.com/muse/noop.js', 'https://www.paypalobjects.com/api/checkout.js' ) ), 'PayPal: buttons and marketing are told apart' );
liberonda_privacy_ok( ! Liberonda_Privacy_Services::needs_consent( 'paypal' ) && Liberonda_Privacy_Services::needs_consent( 'paypal-marketing' ), 'and only the second waits' );
// Names of active plugins come from WordPress, so any folder of plugins works.
$active = function () {
	return array( 'moved/moved.php' );
};
add_filter( 'pre_option_active_plugins', $active );
wp_cache_set( 'plugins', array( '' => array( 'moved/moved.php' => array( 'Name' => 'A plugin somewhere else' ) ) ), 'plugins' );
liberonda_privacy_eq( array( 'A plugin somewhere else' ), Liberonda_Privacy_Services::plugin_names( Liberonda_Privacy_Services::running_plugins( array( 'moved/moved.php', 'other/other.php' ) ) ), 'name of an active plugin' );
remove_filter( 'pre_option_active_plugins', $active );
wp_cache_delete( 'plugins', 'plugins' );

// A content folder with another name.
$moved = function ( $url ) {
	return str_replace( '/wp-content/', '/app/', $url );
};
add_filter( 'plugins_url', $moved );
Liberonda_Privacy_Services::flush();
liberonda_privacy_eq( 'woocommerce-attribution', Liberonda_Privacy_Services::match_url( home_url( '/app/plugins/woocommerce/assets/js/sourcebuster/sourcebuster.min.js' ) ), 'a script of a plugin in a moved folder' );
remove_filter( 'plugins_url', $moved );
Liberonda_Privacy_Services::flush();
liberonda_privacy_done();
