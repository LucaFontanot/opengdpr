<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/advertising-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

$names = array( 'liberonda_privacy_advertising', 'liberonda_privacy_tcf_state', 'liberonda_privacy_gvl', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice', 'liberonda_privacy_services', 'liberonda_privacy_general', 'liberonda_privacy_profile' );
liberonda_privacy_sandbox( $names, array( 'liberonda_privacy_advertising', 'liberonda_privacy_tcf_state', 'liberonda_privacy_gvl', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice', 'liberonda_privacy_services' ) );
switch_to_locale( 'en_US' );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );
Liberonda_Privacy_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0 ) );
$flush = function () {
	Liberonda_Privacy_Settings::flush();
	Liberonda_Privacy_Services::flush();
	Liberonda_Privacy_Connections::flush();
};
$flush();
$set  = function ( $values ) use ( $flush ) {
	Liberonda_Privacy_Settings::update( 'advertising', $values );
	$flush();
};
$rest = function ( $method, $route, $body = array(), $query = array() ) {
	$r = new WP_REST_Request( $method, '/liberonda-privacy/v1' . $route );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	$r->set_query_params( $query );
	return rest_do_request( $r );
};
$connect = function ( $slug, $values ) use ( $rest, $flush ) {
	$answer = $rest( 'PUT', '/connections/' . $slug, array( 'values' => $values, 'active' => true ) );
	liberonda_privacy_eq( 200, $answer->get_status(), "$slug connected" );
	$flush();
};
$code = function ( $slug ) {
	return Liberonda_Privacy_Connections::catalogue()[ $slug ]['code'];
};

/* Everything off: nothing changes. */
liberonda_privacy_eq( 'x', Liberonda_Privacy_Opt_Out::script( Liberonda_Privacy_GPP::script( Liberonda_Privacy_TCF::stub( Liberonda_Privacy_Vendor_Signals::script( 'x' ) ) ) ), 'nothing is added to the gate' );
liberonda_privacy_eq( '', do_shortcode( '[liberonda_privacy_optout]' ), 'no link to an opt-out that is off' );
liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::on_this_page(), 'no purchase' );
liberonda_privacy_eq( false, strpos( Liberonda_Privacy_Signals::script( '' ), 'url_passthrough' ), 'no passthrough' );
liberonda_privacy_ok( false === strpos( $code( 'google-adsense' ), 'requestNonPersonalizedAds' ) && false === strpos( $code( 'google-ad-manager' ), 'setPrivacySettings' ), 'adverts as Google decides' );
$storage = array_column( Liberonda_Privacy_Services::library()['liberonda-privacy']['cookies'], 'name' );
liberonda_privacy_eq( array(), array_values( array_intersect( array( 'liberonda_privacy_optout', 'liberonda_privacy_sent', 'liberonda_privacy_tcf', 'liberonda_privacy_region' ), $storage ) ), 'no cookie in the policy' );
liberonda_privacy_eq( 403, ( function () use ( $rest ) {
	wp_set_current_user( 0 );
	$s = array( $rest( 'GET', '/advertising' )->get_status(), $rest( 'POST', '/advertising' )->get_status(), $rest( 'GET', '/tcf' )->get_status(), $rest( 'POST', '/tcf' )->get_status(), $rest( 'POST', '/tcf/refresh' )->get_status() );
	return array( 401 ) === array_values( array_unique( $s ) ) ? 403 : $s;
} )(), 'the settings are for administrators' );
wp_set_current_user( (int) $admin[0] );

/* Google signals. */
$set( array( 'consent_regions' => 'europe', 'url_passthrough' => 1 ) );
$js = Liberonda_Privacy_Signals::script( '' );
liberonda_privacy_ok( false !== strpos( $js, '"IT"' ) && false !== strpos( $js, '"CH"' ) && false !== strpos( $js, '"GB"' ) && false === strpos( $js, '"US"' ), 'denied first in Europe' );
liberonda_privacy_ok( false !== strpos( $js, "'url_passthrough',true" ), 'passthrough when asked' );
$set( array( 'consent_regions' => 'everywhere', 'url_passthrough' => 0 ) );
$set( array( 'ads_mode' => 'plain' ) );
liberonda_privacy_ok( 0 === strpos( $code( 'google-adsense' ), '<script>(window.adsbygoogle=window.adsbygoogle||[]).requestNonPersonalizedAds=1' ), 'AdSense without personalisation' );
liberonda_privacy_ok( strpos( $code( 'google-ad-manager' ), 'nonPersonalizedAds:true' ) < strpos( $code( 'google-ad-manager' ), 'enableServices' ) && false !== strpos( $code( 'google-ad-manager' ), 'nonPersonalizedAds:true' ), 'Ad Manager without personalisation' );
$set( array( 'ads_mode' => 'limited' ) );
liberonda_privacy_ok( false !== strpos( $code( 'google-ad-manager' ), 'limitedAds:true' ) && false !== strpos( $code( 'google-ad-manager' ), 'pagead2.googlesyndication.com/tag/js/gpt.js' ), 'limited adverts from the address that allows them' );
$set( array( 'ads_mode' => 'normal' ) );

/* Calls of the providers: only for those in use. */
$connect( 'google-analytics', array( 'id' => 'G-TEST123456' ) );
$connect( 'google-ads', array( 'id' => 'AW-123456789' ) );
$connect( 'meta-pixel', array( 'id' => '1234567890123456' ) );
$js = Liberonda_Privacy_Vendor_Signals::script( '' );
liberonda_privacy_ok( false !== strpos( $js, "'meta-pixel':['fbq'" ) && false === strpos( $js, 'pintrk' ), 'signals only for the services in use' );
liberonda_privacy_ok( in_array( 'Google Analytics', array_map( 'strval', Liberonda_Privacy_Vendor_Signals::payload()['told'] ), true ) || (bool) Liberonda_Privacy_Vendor_Signals::payload()['told'], 'the page says who is told' );

/* Opt-out. */
$set( array( 'us_optout' => 1, 'us_mode' => 'limit' ) );
liberonda_privacy_ok( false !== strpos( do_shortcode( '[liberonda_privacy_optout label="<b>x</b>" type="button" class="a&quot;b"]' ), 'href="#lbp-optout"' ), 'link of the opt-out' );
liberonda_privacy_eq( false, strpos( do_shortcode( '[liberonda_privacy_optout label="<img src=x>"]' ), '<img' ), 'the label is text' );
liberonda_privacy_eq( array( 'meta-pixel', 'google-ads' ), Liberonda_Privacy_Opt_Out::limits(), 'connected services that can be limited' );
liberonda_privacy_ok( strpos( $code( 'meta-pixel' ), "dataProcessingOptions',['LDU'],0,0" ) < strpos( $code( 'meta-pixel' ), "fbq('init'" ), 'Meta hears the limit before it starts' );
liberonda_privacy_ok( false !== strpos( $code( 'google-ads' ), "gtag('config','{id}',window.liberondaPrivacyOptout&&liberondaPrivacyOptout.opted()?{restricted_data_processing:true}:{}" ), 'Google Ads hears the limit' );
liberonda_privacy_ok( false !== strpos( $code( 'pinterest-tag' ), "opt_out_type:'LDP'" ) && strpos( $code( 'pinterest-tag' ), "opt_out_type:'LDP'" ) < strpos( $code( 'pinterest-tag' ), "pintrk('load'" ), 'Pinterest hears the limit' );
liberonda_privacy_ok( false !== strpos( $code( 'google-ad-manager' ), 'restrictDataProcessing:true' ), 'Ad Manager hears the limit' );
liberonda_privacy_eq( 1, substr_count( Liberonda_Privacy_Opt_Out::script( '' ), 'limited=["meta-pixel","google-ads"]' ), 'the page knows what may go on' );
$set( array( 'us_label' => 'choices' ) );
liberonda_privacy_ok( is_readable( LIBERONDA_PRIVACY_PLUGIN_DIR . Liberonda_Privacy_Opt_Out::ICON ) || false !== strpos( do_shortcode( '[liberonda_privacy_optout]' ), 'Do Not Sell or Share My Personal Information' ), 'the words of the law, and the other name only with its icon' );
$set( array( 'us_mode' => 'block' ) );
liberonda_privacy_eq( array(), Liberonda_Privacy_Opt_Out::limits(), 'nothing goes on when everything stops' );
liberonda_privacy_eq( false, strpos( $code( 'meta-pixel' ), 'LDU' ), 'and the code is the usual one' );
liberonda_privacy_ok( in_array( 'liberonda_privacy_optout', array_column( Liberonda_Privacy_Services::library()['liberonda-privacy']['cookies'], 'name' ), true ), 'the cookie is in the policy' );
wp_set_current_user( 0 );
$r = new WP_REST_Request( 'POST', '/liberonda-privacy/v1/opt-out' );
$r->set_header( 'origin', 'https://elsewhere.example' );
$r->set_body( '{"state":"1"}' );
liberonda_privacy_eq( 403, rest_do_request( $r )->get_status(), 'another site cannot opt out for the visitor' );
$r->set_header( 'origin', home_url() );
liberonda_privacy_eq( array( 'state' => '1' ), rest_do_request( $r )->get_data(), 'the opt-out is kept' );
wp_set_current_user( (int) $admin[0] );
$set( array( 'us_optout' => 0, 'gpp' => 1 ) );
liberonda_privacy_eq( false, Liberonda_Privacy_GPP::on(), 'no signal without a way to opt out' );

/* Purchases. */
liberonda_privacy_eq( 'AbC-D_efG-h12_34', Liberonda_Privacy_Conversions::clean_name( 'google-ads', "gtag('event', 'conversion', {'send_to': 'AW-123456789/AbC-D_efG-h12_34'});" ), 'label out of a snippet' );
liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::clean_name( 'google-ads', "x');alert(1);('" ), 'no code in a label' );
liberonda_privacy_eq( 'tw-abc12-def34', Liberonda_Privacy_Conversions::clean_name( 'x-ads', "twq('event', 'tw-abc12-def34', {})" ), 'event of X' );
$answer = $rest( 'POST', '/advertising', array( 'google_ads_label' => '<script>', 'tcf' => 1, 'tcf_cmp_id' => 4000 ) );
liberonda_privacy_ok( 400 === $answer->get_status() && isset( $answer->get_data()['data']['fields']['google_ads_label'] ), 'a bad label is refused' );
$answer = $rest( 'POST', '/advertising', array( 'conversions' => array( 'google-analytics', 'meta-pixel', 'google-ads', 'nobody' ), 'tcf' => 1, 'tcf_cmp_id' => 4000 ) );
liberonda_privacy_eq( array( 'google-analytics', 'meta-pixel', 'google-ads' ), array_values( $answer->get_data()['settings']->conversions ), 'only known services' );
liberonda_privacy_eq( array( 0, 0 ), array( Liberonda_Privacy_Advertising::get( 'tcf' ), Liberonda_Privacy_Advertising::get( 'tcf_cmp_id' ) ), 'this route never starts the signal of IAB Europe' );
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
	liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::on_this_page(), 'nothing without the key of the order' );
	$_GET['key'] = 'wc_order_wrong';
	liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::on_this_page(), 'nothing with a wrong key' );
	$_GET['key'] = array( $order->get_order_key() );
	liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::on_this_page(), 'nothing with a key that is no text' );
	$_GET['key'] = $order->get_order_key();
	$data = Liberonda_Privacy_Conversions::on_this_page();
	$text = wp_json_encode( $data );
	liberonda_privacy_eq( array( 'google-analytics', 'meta-pixel' ), array_keys( $data['to'] ), 'Google Ads waits for its label' );
	liberonda_privacy_eq( array( 'G-TEST123456', 20.0, 2.0, 10.0, get_woocommerce_currency() ), array( $data['to']['google-analytics']['id'], $data['order']['value'], $data['order']['items'][0]['quantity'], $data['order']['items'][0]['price'], $data['order']['currency'] ), 'numbers of the order' );
	liberonda_privacy_ok( ! preg_match( '/Xaverius|Zzyzx|example\.test|5550123|Hidden|Secret product/', $text ) && false === strpos( $text, $order->get_order_key() ), 'no personal data, no name of a product, no key' );
	liberonda_privacy_eq( $data['order']['event'], Liberonda_Privacy_Conversions::on_this_page()['order']['event'], 'the same event every time' );
	$set( array( 'conversions_names' => 1, 'google_ads_label' => 'AbC-D_efG-h12', 'conversions_when' => 'paid' ) );
	liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::on_this_page(), 'an unpaid order waits' );
	$set( array( 'conversions_when' => 'placed' ) );
	$data = Liberonda_Privacy_Conversions::on_this_page();
	liberonda_privacy_ok( 'Secret product name' === $data['order']['items'][0]['name'] && 'AbC-D_efG-h12' === $data['to']['google-ads']['name'], 'names and label when the owner wants them' );
	$order->set_date_created( time() - 3 * DAY_IN_SECONDS );
	$order->save();
	liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::on_this_page(), 'an old order is not counted again' );
	$order->set_date_created( time() );
	$order->set_status( 'failed' );
	$order->save();
	liberonda_privacy_eq( null, Liberonda_Privacy_Conversions::on_this_page(), 'a failed order is not a purchase' );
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
liberonda_privacy_ok( Liberonda_Privacy_GVL::is_valid( $list ), 'a good list' );
foreach ( array(
	'another format'    => array( 'gvlSpecificationVersion' => 2 ) + $list,
	'no vendors'        => array( 'vendors' => array() ) + $list,
	'no words'          => array( 'purposes' => array() ) + $list,
	'a strange version' => array( 'vendorListVersion' => '200' ) + $list,
	'a wrong number'    => array( 'vendors' => array( 5 => $vendor( 6 ) ) ) + $list,
	'a wrong purpose'   => array( 'vendors' => array( 5 => $vendor( 5, array( 'purposes' => array( '<b>' ) ) ) ) ) + $list,
) as $what => $bad ) {
	liberonda_privacy_ok( ! Liberonda_Privacy_GVL::is_valid( $bad ), "a list with $what is refused" );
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
liberonda_privacy_eq( 0, count( $asked ), 'nothing was downloaded while it is off' );
Liberonda_Privacy_TCF::daily();
liberonda_privacy_eq( 0, count( $asked ), 'not even by the daily work' );
liberonda_privacy_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 1, 'confirmed' => true ) )->get_status(), 'number 1 is nobody' );
liberonda_privacy_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4000 ) )->get_status(), 'the owner must confirm' );
liberonda_privacy_eq( 0, count( $asked ), 'and nothing was asked for that' );
liberonda_privacy_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4002, 'confirmed' => true ) )->get_status(), 'an unknown number' );
liberonda_privacy_eq( 400, $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4001, 'confirmed' => true ) )->get_status(), 'a platform that is no longer registered' );
$set( array( 'tcf' => 1, 'tcf_cmp_id' => 4000, 'tcf_confirmed' => 1, 'tcf_vendors' => array( '755' ) ) );
liberonda_privacy_eq( false, Liberonda_Privacy_TCF::on(), 'settings from an import do not start it' );
$answer = $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => '4000', 'confirmed' => true, 'vendors' => array() ) )->get_data();
$flush();
liberonda_privacy_eq( array( 'Test CMP', 200, false ), array( $answer['cmp_name'], $answer['version'], $answer['on'] ), 'verified, but without vendors' );
liberonda_privacy_eq( array( 755, 91 ), array_values( array_intersect( array( 755, 91, 7 ), array_column( $answer['vendors'], 'id' ) ) ), 'vendors that left the list are not offered' );
liberonda_privacy_ok( in_array( 755, $answer['suggested'], true ), 'Google is suggested because it is on the site' );
$answer = $rest( 'POST', '/tcf', array( 'on' => true, 'cmp_id' => 4000, 'confirmed' => true, 'vendors' => array( 755, 91, 7, 'x' ) ) )->get_data();
$flush();
liberonda_privacy_eq( array( true, array( 91, 755 ), 1 ), array( $answer['on'], $answer['chosen'], $answer['gone'] ), 'it runs with the vendors of the list' );
$first = get_option( 'liberonda_privacy_tcf_state' )['set'];

wp_set_current_user( 0 );
$public = $rest( 'GET', '/tcf/vendors', array(), array( 'lang' => 'it', 'v' => $first ) );
$data   = $public->get_data();
liberonda_privacy_eq( array( 'public, max-age=86400', $first, 200, 5 ), array( $public->get_headers()['Cache-Control'], $data['set'], $data['version'], $data['policy'] ), 'the window gets the list' );
liberonda_privacy_eq( array( 'it', 'it name 1', 'it about' ), array( $data['lang'], $data['purposes'][0]['name'], $data['about_features'] ), 'in the language of the page' );
liberonda_privacy_eq( array( array( 2 ), 'https://v.test/it', '' ), array( $data['vendors'][0]['interests'], $data['vendors'][0]['privacy'], $data['vendors'][0]['claim'] ), 'no legitimate interest for profiles, no address that runs code' );
liberonda_privacy_eq( 'en', $rest( 'GET', '/tcf/vendors', array(), array( 'lang' => 'xx' ) )->get_data()['lang'], 'English for the others' );
$before = count( $asked );
wp_set_current_user( (int) $admin[0] );

// A change of the vendors asks again; a new number of the list alone does not.
$list['vendorListVersion'] = 201;
liberonda_privacy_eq( 200, $rest( 'POST', '/tcf/refresh' )->get_status(), 'list taken again' );
liberonda_privacy_ok( count( $asked ) > $before, 'by the server' );
liberonda_privacy_eq( array( 201, $first ), array( get_option( 'liberonda_privacy_tcf_state' )['version'], get_option( 'liberonda_privacy_tcf_state' )['set'] ), 'same vendors, same question' );
$list['vendors'][91]['purposes'][] = 4;
$rest( 'POST', '/tcf/refresh' );
liberonda_privacy_ok( get_option( 'liberonda_privacy_tcf_state' )['set'] !== $first, 'a new purpose is a new question' );
$list['vendorListVersion'] = 150;
liberonda_privacy_eq( 502, $rest( 'POST', '/tcf/refresh' )->get_status(), 'an older list does not replace ours' );
$good = $list;
$list = '{"vendors":';
liberonda_privacy_eq( 502, $rest( 'POST', '/tcf/refresh' )->get_status(), 'nor does a cut one' );
liberonda_privacy_eq( 201, get_option( 'liberonda_privacy_tcf_state' )['version'], 'the last good list stays' );

// The daily work respects the time given by IAB Europe.
$list                      = $good;
$list['vendorListVersion'] = 202;
$before                    = count( $asked );
Liberonda_Privacy_TCF::daily();
liberonda_privacy_eq( $before, count( $asked ), 'not before the time' );
$stored          = get_option( 'liberonda_privacy_gvl' );
$stored['until'] = time() - 1;
update_option( 'liberonda_privacy_gvl', $stored );
Liberonda_Privacy_TCF::daily();
liberonda_privacy_eq( 202, get_option( 'liberonda_privacy_tcf_state' )['version'], 'after it' );
$state            = get_option( 'liberonda_privacy_tcf_state' );
$state['fetched'] = time() - Liberonda_Privacy_GVL::TOO_OLD - 1;
update_option( 'liberonda_privacy_tcf_state', $state );
liberonda_privacy_eq( false, Liberonda_Privacy_TCF::on(), 'a list that is too old stops the signal' );
liberonda_privacy_ok( in_array( 'tcf_stopped', array_column( Liberonda_Privacy_Advertising::checks( array() ), 'id' ), true ), 'and the owner hears it' );
$rest( 'POST', '/tcf/refresh' );
$body = Liberonda_Privacy_TCF::section( array(), 'cookie', 'en_US' )[0]['body'];
liberonda_privacy_ok( false !== strpos( $body, 'Test CMP' ) && false !== strpos( $body, '4000' ), 'the policy names the platform' );

liberonda_privacy_eq( false, $rest( 'POST', '/tcf', array( 'on' => false ) )->get_data()['wanted'], 'switched off' );
$flush();
liberonda_privacy_eq( array( false, array() ), array( Liberonda_Privacy_TCF::on(), Liberonda_Privacy_GVL::stored() ), 'and the list is gone' );
liberonda_privacy_eq( 404, $rest( 'GET', '/tcf/vendors' )->get_status(), 'with its address' );

/* No promise that we cannot keep. */
foreach ( Liberonda_Privacy_Texts::catalog() as $key => $t ) {
	if ( in_array( $t['section'], array( 'optout', 'tcf' ), true ) ) {
		liberonda_privacy_ok( '' !== $t['en'] && '' !== $t['it'] && ! preg_match( '/certif/i', $t['en'] . $t['it'] ), "text $key" );
	}
}
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%liberonda_privacy\_tcf\_%'" );
liberonda_privacy_done();
