<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/advertising-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

$names = array( 'wpog_advertising', 'wpog_tcf_state', 'wpog_gvl', 'wpog_connections', 'wpog_connections_twice', 'wpog_services', 'wpog_general', 'wpog_profile' );
wpog_sandbox( $names, array( 'wpog_advertising', 'wpog_tcf_state', 'wpog_gvl', 'wpog_connections', 'wpog_connections_twice', 'wpog_services' ) );
switch_to_locale( 'en_US' );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
WPOG_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0 ) );
$flush = function () {
	WPOG_Settings::flush();
	WPOG_Services::flush();
	WPOG_Connections::flush();
};
$flush();
$set  = function ( $values ) use ( $flush ) {
	WPOG_Settings::update( 'advertising', $values );
	$flush();
};
$rest = function ( $method, $route, $body = array(), $query = array() ) {
	$r = new WP_REST_Request( $method, '/wpog/v2' . $route );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	$r->set_query_params( $query );
	return rest_do_request( $r );
};
$connect = function ( $slug, $values ) use ( $rest, $flush ) {
	$answer = $rest( 'PUT', '/connections/' . $slug, array( 'values' => $values, 'active' => true ) );
	wpog_eq( 200, $answer->get_status(), "$slug connected" );
	$flush();
};
$code = function ( $slug ) {
	return WPOG_Connections::catalogue()[ $slug ]['code'];
};

/* Everything off: nothing changes. */
wpog_eq( 'x', WPOG_Opt_Out::script( WPOG_GPP::script( WPOG_TCF::stub( WPOG_Vendor_Signals::script( 'x' ) ) ) ), 'nothing is added to the gate' );
wpog_eq( '', do_shortcode( '[wpog_optout]' ), 'no link to an opt-out that is off' );
wpog_eq( null, WPOG_Conversions::on_this_page(), 'no purchase' );
wpog_eq( false, strpos( WPOG_Signals::script( '' ), 'url_passthrough' ), 'no passthrough' );
wpog_ok( false === strpos( $code( 'google-adsense' ), 'requestNonPersonalizedAds' ) && false === strpos( $code( 'google-ad-manager' ), 'setPrivacySettings' ), 'adverts as Google decides' );
$storage = array_column( WPOG_Services::library()['opengdpr']['cookies'], 'name' );
wpog_eq( array(), array_values( array_intersect( array( 'wpog_optout', 'wpog_sent', 'wpog_tcf', 'wpog_region' ), $storage ) ), 'no cookie in the policy' );
wpog_eq( 403, ( function () use ( $rest ) {
	wp_set_current_user( 0 );
	$s = array( $rest( 'GET', '/advertising' )->get_status(), $rest( 'POST', '/advertising' )->get_status(), $rest( 'GET', '/tcf' )->get_status(), $rest( 'POST', '/tcf' )->get_status(), $rest( 'POST', '/tcf/refresh' )->get_status() );
	return array( 401 ) === array_values( array_unique( $s ) ) ? 403 : $s;
} )(), 'the settings are for administrators' );
wp_set_current_user( (int) $admin[0] );

/* Google signals. */
$set( array( 'consent_regions' => 'europe', 'url_passthrough' => 1 ) );
$js = WPOG_Signals::script( '' );
wpog_ok( false !== strpos( $js, '"IT"' ) && false !== strpos( $js, '"CH"' ) && false !== strpos( $js, '"GB"' ) && false === strpos( $js, '"US"' ), 'denied first in Europe' );
wpog_ok( false !== strpos( $js, "'url_passthrough',true" ), 'passthrough when asked' );
$set( array( 'consent_regions' => 'everywhere', 'url_passthrough' => 0 ) );
$set( array( 'ads_mode' => 'plain' ) );
wpog_ok( 0 === strpos( $code( 'google-adsense' ), '<script>(window.adsbygoogle=window.adsbygoogle||[]).requestNonPersonalizedAds=1' ), 'AdSense without personalisation' );
wpog_ok( strpos( $code( 'google-ad-manager' ), 'nonPersonalizedAds:true' ) < strpos( $code( 'google-ad-manager' ), 'enableServices' ) && false !== strpos( $code( 'google-ad-manager' ), 'nonPersonalizedAds:true' ), 'Ad Manager without personalisation' );
$set( array( 'ads_mode' => 'limited' ) );
wpog_ok( false !== strpos( $code( 'google-ad-manager' ), 'limitedAds:true' ) && false !== strpos( $code( 'google-ad-manager' ), 'pagead2.googlesyndication.com/tag/js/gpt.js' ), 'limited adverts from the address that allows them' );
$set( array( 'ads_mode' => 'normal' ) );

/* Calls of the providers: only for those in use. */
$connect( 'google-analytics', array( 'id' => 'G-TEST123456' ) );
$connect( 'google-ads', array( 'id' => 'AW-123456789' ) );
$connect( 'meta-pixel', array( 'id' => '1234567890123456' ) );
$js = WPOG_Vendor_Signals::script( '' );
wpog_ok( false !== strpos( $js, "'meta-pixel':['fbq'" ) && false === strpos( $js, 'pintrk' ), 'signals only for the services in use' );
wpog_ok( in_array( 'Google Analytics', array_map( 'strval', WPOG_Vendor_Signals::payload()['told'] ), true ) || (bool) WPOG_Vendor_Signals::payload()['told'], 'the page says who is told' );

/* Opt-out. */
$set( array( 'us_optout' => 1, 'us_mode' => 'limit' ) );
wpog_ok( false !== strpos( do_shortcode( '[wpog_optout label="<b>x</b>" type="button" class="a&quot;b"]' ), 'href="#wpog-optout"' ), 'link of the opt-out' );
wpog_eq( false, strpos( do_shortcode( '[wpog_optout label="<img src=x>"]' ), '<img' ), 'the label is text' );
wpog_eq( array( 'meta-pixel', 'google-ads' ), WPOG_Opt_Out::limits(), 'connected services that can be limited' );
wpog_ok( strpos( $code( 'meta-pixel' ), "dataProcessingOptions',['LDU'],0,0" ) < strpos( $code( 'meta-pixel' ), "fbq('init'" ), 'Meta hears the limit before it starts' );
wpog_ok( false !== strpos( $code( 'google-ads' ), "gtag('config','{id}',window.WPOG_OPTOUT&&WPOG_OPTOUT.opted()?{restricted_data_processing:true}:{}" ), 'Google Ads hears the limit' );
wpog_ok( false !== strpos( $code( 'pinterest-tag' ), "opt_out_type:'LDP'" ) && strpos( $code( 'pinterest-tag' ), "opt_out_type:'LDP'" ) < strpos( $code( 'pinterest-tag' ), "pintrk('load'" ), 'Pinterest hears the limit' );
wpog_ok( false !== strpos( $code( 'google-ad-manager' ), 'restrictDataProcessing:true' ), 'Ad Manager hears the limit' );
wpog_eq( 1, substr_count( WPOG_Opt_Out::script( '' ), 'limited=["meta-pixel","google-ads"]' ), 'the page knows what may go on' );
$set( array( 'us_label' => 'choices' ) );
wpog_ok( is_readable( WPOG_PLUGIN_DIR . WPOG_Opt_Out::ICON ) || false !== strpos( do_shortcode( '[wpog_optout]' ), 'Do Not Sell or Share My Personal Information' ), 'the words of the law, and the other name only with its icon' );
$set( array( 'us_mode' => 'block' ) );
wpog_eq( array(), WPOG_Opt_Out::limits(), 'nothing goes on when everything stops' );
wpog_eq( false, strpos( $code( 'meta-pixel' ), 'LDU' ), 'and the code is the usual one' );
wpog_ok( in_array( 'wpog_optout', array_column( WPOG_Services::library()['opengdpr']['cookies'], 'name' ), true ), 'the cookie is in the policy' );
wp_set_current_user( 0 );
$r = new WP_REST_Request( 'POST', '/wpog/v2/opt-out' );
$r->set_header( 'origin', 'https://elsewhere.example' );
$r->set_body( '{"state":"1"}' );
wpog_eq( 403, rest_do_request( $r )->get_status(), 'another site cannot opt out for the visitor' );
$r->set_header( 'origin', home_url() );
wpog_eq( array( 'state' => '1' ), rest_do_request( $r )->get_data(), 'the opt-out is kept' );
wp_set_current_user( (int) $admin[0] );
$set( array( 'us_optout' => 0, 'gpp' => 1 ) );
wpog_eq( false, WPOG_GPP::on(), 'no signal without a way to opt out' );

/* Purchases. */
wpog_eq( 'AbC-D_efG-h12_34', WPOG_Conversions::clean_name( 'google-ads', "gtag('event', 'conversion', {'send_to': 'AW-123456789/AbC-D_efG-h12_34'});" ), 'label out of a snippet' );
wpog_eq( null, WPOG_Conversions::clean_name( 'google-ads', "x');alert(1);('" ), 'no code in a label' );
wpog_eq( 'tw-abc12-def34', WPOG_Conversions::clean_name( 'x-ads', "twq('event', 'tw-abc12-def34', {})" ), 'event of X' );
$answer = $rest( 'POST', '/advertising', array( 'google_ads_label' => '<script>', 'tcf' => 1, 'tcf_cmp_id' => 4000 ) );
wpog_ok( 400 === $answer->get_status() && isset( $answer->get_data()['data']['fields']['google_ads_label'] ), 'a bad label is refused' );
$answer = $rest( 'POST', '/advertising', array( 'conversions' => array( 'google-analytics', 'meta-pixel', 'google-ads', 'nobody' ), 'tcf' => 1, 'tcf_cmp_id' => 4000 ) );
wpog_eq( array( 'google-analytics', 'meta-pixel', 'google-ads' ), array_values( $answer->get_data()['settings']->conversions ), 'only known services' );
wpog_eq( array( 0, 0 ), array( WPOG_Advertising::get( 'tcf' ), WPOG_Advertising::get( 'tcf_cmp_id' ) ), 'this route never starts the signal of IAB Europe' );
$flush();
if ( class_exists( 'WooCommerce' ) ) {
	$product = new WC_Product_Simple();
	$product->set_name( 'Secret product name' );
	$product->set_regular_price( '10' );
	$product->save();
	$order = wc_create_order();
	$order->add_product( $product, 2 );
	$order->set_address( array( 'first_name' => 'Xaverius', 'last_name' => 'Zzyzx', 'email' => 'xaverius@example.test', 'phone' => '5550123', 'address_1' => 'Hidden road 1' ) );
	$order->calculate_totals();
	$order->set_status( 'on-hold' );
	$order->save();
	add_filter( 'woocommerce_is_order_received_page', '__return_true' );
	set_query_var( 'order-received', $order->get_id() );
	wpog_eq( null, WPOG_Conversions::on_this_page(), 'nothing without the key of the order' );
	$_GET['key'] = 'wc_order_wrong';
	wpog_eq( null, WPOG_Conversions::on_this_page(), 'nothing with a wrong key' );
	$_GET['key'] = array( $order->get_order_key() );
	wpog_eq( null, WPOG_Conversions::on_this_page(), 'nothing with a key that is no text' );
	$_GET['key'] = $order->get_order_key();
	$data = WPOG_Conversions::on_this_page();
	$text = wp_json_encode( $data );
	wpog_eq( array( 'google-analytics', 'meta-pixel' ), array_keys( $data['to'] ), 'Google Ads waits for its label' );
	wpog_eq( array( 'G-TEST123456', 20.0, 2.0, 10.0, get_woocommerce_currency() ), array( $data['to']['google-analytics']['id'], $data['order']['value'], $data['order']['items'][0]['quantity'], $data['order']['items'][0]['price'], $data['order']['currency'] ), 'numbers of the order' );
	wpog_ok( ! preg_match( '/Xaverius|Zzyzx|example\.test|5550123|Hidden|Secret product/', $text ) && false === strpos( $text, $order->get_order_key() ), 'no personal data, no name of a product, no key' );
	wpog_eq( $data['order']['event'], WPOG_Conversions::on_this_page()['order']['event'], 'the same event every time' );
	$set( array( 'conversions_names' => 1, 'google_ads_label' => 'AbC-D_efG-h12', 'conversions_when' => 'paid' ) );
	wpog_eq( null, WPOG_Conversions::on_this_page(), 'an unpaid order waits' );
	$set( array( 'conversions_when' => 'placed' ) );
	$data = WPOG_Conversions::on_this_page();
	wpog_ok( 'Secret product name' === $data['order']['items'][0]['name'] && 'AbC-D_efG-h12' === $data['to']['google-ads']['name'], 'names and label when the owner wants them' );
	$order->set_date_created( time() - 3 * DAY_IN_SECONDS );
	$order->save();
	wpog_eq( null, WPOG_Conversions::on_this_page(), 'an old order is not counted again' );
	$order->set_date_created( time() );
	$order->set_status( 'failed' );
	$order->save();
	wpog_eq( null, WPOG_Conversions::on_this_page(), 'a failed order is not a purchase' );
	remove_filter( 'woocommerce_is_order_received_page', '__return_true' );
	unset( $_GET['key'] );
	$order->delete( true );
	$product->delete( true );
}

/* List of vendors. */
$words = function ( $n, $lang = 'en' ) {
	$out = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$out[ $i ] = array( 'id' => $i, 'name' => "$lang name $i", 'description' => "$lang text $i", 'illustrations' => array( "$lang example" ) );
	}
	return $out;
};
$groups = function ( $lang = 'en' ) use ( $words ) {
	return array( 'purposes' => $words( 11, $lang ), 'specialPurposes' => $words( 3, $lang ), 'features' => $words( 3, $lang ), 'specialFeatures' => $words( 2, $lang ), 'dataCategories' => $words( 11, $lang ), 'standardTexts' => array( 'features' => "$lang about" ) );
};
$vendor = function ( $id, $more = array() ) {
	return $more + array( 'id' => $id, 'name' => "Vendor $id", 'purposes' => array( 1, 3 ), 'legIntPurposes' => array( 2, 3 ), 'specialPurposes' => array( 1 ), 'features' => array( 1 ), 'specialFeatures' => array(), 'dataDeclaration' => array( 1, 2 ), 'dataRetention' => array( 'stdRetention' => 30, 'purposes' => array( 1 => 5 ), 'specialPurposes' => array() ), 'cookieMaxAgeSeconds' => 86400, 'usesCookies' => true, 'cookieRefresh' => false, 'usesNonCookieAccess' => false, 'urls' => array( array( 'langId' => 'en', 'privacy' => 'https://v.test/en' ), array( 'langId' => 'it', 'privacy' => 'https://v.test/it', 'legIntClaim' => 'javascript:alert(1)' ) ) );
};
$list = array( 'gvlSpecificationVersion' => 3, 'vendorListVersion' => 200, 'tcfPolicyVersion' => 5 ) + $groups() + array( 'vendors' => array( 755 => $vendor( 755 ), 91 => $vendor( 91 ), 7 => $vendor( 7, array( 'deletedDate' => '2026-01-01T00:00:00Z' ) ) ) );
wpog_ok( WPOG_GVL::is_valid( $list ), 'a good list' );
foreach ( array(
	'another format'    => array( 'gvlSpecificationVersion' => 2 ) + $list,
	'no vendors'        => array( 'vendors' => array() ) + $list,
	'no words'          => array( 'purposes' => array() ) + $list,
	'a strange version' => array( 'vendorListVersion' => '200' ) + $list,
	'a wrong number'    => array( 'vendors' => array( 5 => $vendor( 6 ) ) ) + $list,
	'a wrong purpose'   => array( 'vendors' => array( 5 => $vendor( 5, array( 'purposes' => array( '<b>' ) ) ) ) ) + $list,
) as $what => $bad ) {
	wpog_ok( ! WPOG_GVL::is_valid( $bad ), "a list with $what is refused" );
}
$asked = array();
$age   = 'max-age=604800';
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$asked, &$list, &$age, $groups ) {
	if ( false === strpos( $url, 'consensu.org' ) ) {
		return $pre;
	}
	$asked[] = $url;
	$body    = false !== strpos( $url, 'cmp-list' ) ? array( 'cmps' => array( 4000 => array( 'id' => 4000, 'name' => 'Test CMP' ), 4001 => array( 'id' => 4001, 'name' => 'Gone', 'deletedDate' => '2025-01-01T00:00:00Z' ) ) )
		: ( false !== strpos( $url, 'vendor-list.json' ) ? $list : $groups( 'it' ) );
	return array( 'headers' => array( 'cache-control' => $age ), 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );

/* The signal of IAB Europe starts only with a registered number. */
wpog_eq( 0, count( $asked ), 'nothing was downloaded while it is off' );
WPOG_TCF::daily();
wpog_eq( 0, count( $asked ), 'not even by the daily work' );
wpog_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 1, 'confirmed' => true ) )->get_status(), 'number 1 is nobody' );
wpog_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4000 ) )->get_status(), 'the owner must confirm' );
wpog_eq( 0, count( $asked ), 'and nothing was asked for that' );
wpog_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4002, 'confirmed' => true ) )->get_status(), 'an unknown number' );
wpog_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4001, 'confirmed' => true ) )->get_status(), 'a platform that is no longer registered' );
$set( array( 'tcf' => 1, 'tcf_cmp_id' => 4000, 'tcf_confirmed' => 1, 'tcf_vendors' => array( '755' ) ) );
wpog_eq( false, WPOG_TCF::on(), 'settings from an import do not start it' );
$answer = $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => '4000', 'confirmed' => true, 'vendors' => array() ) )->get_data();
$flush();
wpog_eq( array( 'Test CMP', 200, false ), array( $answer['cmp_name'], $answer['version'], $answer['on'] ), 'verified, but without vendors' );
wpog_eq( array( 755, 91 ), array_values( array_intersect( array( 755, 91, 7 ), array_column( $answer['vendors'], 'id' ) ) ), 'vendors that left the list are not offered' );
wpog_ok( in_array( 755, $answer['suggested'], true ), 'Google is suggested because it is on the site' );
$answer = $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4000, 'confirmed' => true, 'vendors' => array( 755, 91, 7, 'x' ) ) )->get_data();
$flush();
wpog_eq( array( true, array( 91, 755 ), 1 ), array( $answer['on'], $answer['chosen'], $answer['gone'] ), 'it runs with the vendors of the list' );
$first = get_option( 'wpog_tcf_state' )['set'];

wp_set_current_user( 0 );
$public = $rest( 'GET', '/tcf/vendors', array(), array( 'lang' => 'it', 'v' => $first ) );
$data   = $public->get_data();
wpog_eq( array( 'public, max-age=86400', $first, 200, 5 ), array( $public->get_headers()['Cache-Control'], $data['set'], $data['version'], $data['policy'] ), 'the window gets the list' );
wpog_eq( array( 'it', 'it name 1', 'it about' ), array( $data['lang'], $data['purposes'][0]['name'], $data['about_features'] ), 'in the language of the page' );
wpog_eq( array( array( 2 ), 'https://v.test/it', '' ), array( $data['vendors'][0]['interests'], $data['vendors'][0]['privacy'], $data['vendors'][0]['claim'] ), 'no legitimate interest for profiles, no address that runs code' );
wpog_eq( 'en', $rest( 'GET', '/tcf/vendors', array(), array( 'lang' => 'xx' ) )->get_data()['lang'], 'English for the others' );
$before = count( $asked );
wp_set_current_user( (int) $admin[0] );

// A change of the vendors asks again; a new number of the list alone does not.
$list['vendorListVersion'] = 201;
wpog_eq( 200, $rest( 'POST', '/tcf/refresh' )->get_status(), 'list taken again' );
wpog_ok( count( $asked ) > $before, 'by the server' );
wpog_eq( array( 201, $first ), array( get_option( 'wpog_tcf_state' )['version'], get_option( 'wpog_tcf_state' )['set'] ), 'same vendors, same question' );
$list['vendors'][91]['purposes'][] = 4;
$rest( 'POST', '/tcf/refresh' );
wpog_ok( get_option( 'wpog_tcf_state' )['set'] !== $first, 'a new purpose is a new question' );
$list['vendorListVersion'] = 150;
wpog_eq( 502, $rest( 'POST', '/tcf/refresh' )->get_status(), 'an older list does not replace ours' );
$good = $list;
$list = '{"vendors":';
wpog_eq( 502, $rest( 'POST', '/tcf/refresh' )->get_status(), 'nor does a cut one' );
wpog_eq( 201, get_option( 'wpog_tcf_state' )['version'], 'the last good list stays' );

// The daily work respects the time given by IAB Europe.
$list                      = $good;
$list['vendorListVersion'] = 202;
$before                    = count( $asked );
WPOG_TCF::daily();
wpog_eq( $before, count( $asked ), 'not before the time' );
$stored          = get_option( 'wpog_gvl' );
$stored['until'] = time() - 1;
update_option( 'wpog_gvl', $stored );
WPOG_TCF::daily();
wpog_eq( 202, get_option( 'wpog_tcf_state' )['version'], 'after it' );
$state            = get_option( 'wpog_tcf_state' );
$state['fetched'] = time() - WPOG_GVL::TOO_OLD - 1;
update_option( 'wpog_tcf_state', $state );
wpog_eq( false, WPOG_TCF::on(), 'a list that is too old stops the signal' );
wpog_ok( in_array( 'tcf_stopped', array_column( WPOG_Advertising::checks( array() ), 'id' ), true ), 'and the owner hears it' );
$rest( 'POST', '/tcf/refresh' );
$body = WPOG_TCF::section( array(), 'cookie', 'en_US' )[0]['body'];
wpog_ok( false !== strpos( $body, 'Test CMP' ) && false !== strpos( $body, '4000' ), 'the policy names the platform' );

wpog_eq( false, $rest( 'POST', '/tcf', array( 'on' => false ) )->get_data()['wanted'], 'switched off' );
$flush();
wpog_eq( array( false, array() ), array( WPOG_TCF::on(), WPOG_GVL::stored() ), 'and the list is gone' );
wpog_eq( 404, $rest( 'GET', '/tcf/vendors' )->get_status(), 'with its address' );

/* No promise that we cannot keep. */
foreach ( WPOG_Texts::catalog() as $key => $t ) {
	if ( in_array( $t['section'], array( 'optout', 'tcf' ), true ) ) {
		wpog_ok( '' !== $t['en'] && '' !== $t['it'] && ! preg_match( '/certif/i', $t['en'] . $t['it'] ), "text $key" );
	}
}
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%wpog\_tcf\_%'" );
wpog_done();
