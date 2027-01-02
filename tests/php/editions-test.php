<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/editions-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

liberonda_privacy_sandbox( array( 'liberonda_privacy_general', 'liberonda_privacy_profile', 'liberonda_privacy_documents', 'liberonda_privacy_editions', 'liberonda_privacy_geo', 'liberonda_privacy_texts' ), array( 'liberonda_privacy_documents', 'liberonda_privacy_editions', 'liberonda_privacy_geo' ) );
function liberonda_privacy_is( $now, $want, $msg ) {
	liberonda_privacy_eq( $want, $now, $msg );
}
global $wpdb;
$last = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Liberonda_Privacy_Documents::table() ) );
register_shutdown_function( function () use ( $last ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', Liberonda_Privacy_Documents::table(), $last ) );
} );
$flush = function () {
	Liberonda_Privacy_Settings::flush();
	Liberonda_Privacy_Documents::flush();
	Liberonda_Privacy_Geo::flush();
};
$flush();
wp_set_current_user( 1 );
$call = function ( $method, $path, $params = array() ) {
	$r = new WP_REST_Request( $method, '/liberonda-privacy/v1' . $path );
	if ( 'GET' === $method ) {
		$r->set_query_params( $params );
	} else {
		$r->set_header( 'Content-Type', 'application/json' );
		$r->set_body( wp_json_encode( $params ) );
	}
	return rest_do_request( $r );
};

$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Editions test', 'post_content' => '<!-- wp:liberonda-privacy/document /-->' ) );
register_shutdown_function( function () use ( $page ) {
	wp_delete_post( $page, true );
} );
Liberonda_Privacy_Settings::update( 'general', array( 'privacy_page_id' => $page ) );
$owner = Liberonda_Privacy_Languages::owner();

/* Country and list */
$db = Liberonda_Privacy_Geo::database( 'country' );
liberonda_privacy_ok( $db->intact() && Liberonda_Privacy_Geo::database( 'region' )->intact(), 'the lists are whole' );
foreach ( array( '151.68.36.0' => 'IT', '8.8.8.0' => 'US', '91.0.0.0' => 'DE', '2a00:1450:4001::' => '*', '10.0.0.1' => '', '127.0.0.1' => '', '' => '', 'x' => '', '::ffff:151.68.36.0' => 'IT' ) as $ip => $want ) {
	$got = $db->find( $ip );
	liberonda_privacy_ok( '*' === $want ? 2 === strlen( $got ) : $got === $want, "country of $ip: $got" );
}
$where = function ( $server, $ip, $set = array() ) use ( $db ) {
	return implode( '|', Liberonda_Privacy_Geo::locate( $server, $ip, $set, $db, Liberonda_Privacy_Geo::database( 'region' ) ) );
};
liberonda_privacy_is( $where( array(), '8.8.8.0' ), 'US|US-CA|database', 'states of the USA' );
liberonda_privacy_is( $where( array( 'HTTP_X_FORWARDED_FOR' => '151.68.36.1' ), '104.16.0.0' ), '||proxy', 'a proxy nobody declared answers nothing' );
liberonda_privacy_is( $where( array( 'HTTP_CF_IPCOUNTRY' => 'US' ), '151.68.36.0' ), 'IT||database', 'a header the owner did not choose is not believed' );
liberonda_privacy_is( $where( array( 'HTTP_CF_IPCOUNTRY' => 'CA', 'HTTP_CF_REGION_CODE' => 'QC' ), '104.16.0.0', array( 'source' => 'cloudflare' ) ), 'CA|CA-QC|cloudflare', 'country from the chosen network' );
foreach ( array( 'T1', 'XX', '', 'EU', 'usa', '<b', array( 'US' ) ) as $v ) {
	liberonda_privacy_is( $where( array( 'HTTP_CF_IPCOUNTRY' => $v ), '8.8.8.0', array( 'source' => 'cloudflare' ) ), '||unknown', 'no country: ' . wp_json_encode( $v ) );
}

/* The route */
$here = array( 'country' => 'DE', 'region' => '', 'by' => 'database' );
add_filter( 'liberonda_privacy_geo_location', function () use ( &$here ) {
	return $here;
} );
$r = $call( 'POST', '/where', array( 'n' => 'abcdefgh12' ) );
liberonda_privacy_is( $r->get_data(), array( 'n' => 'abcdefgh12', 'country' => 'DE', 'region' => '', 'by' => 'database' ), 'answer to the browser' );
liberonda_privacy_ok( false !== strpos( $r->get_headers()['Cache-Control'], 'no-store' ), 'nobody keeps the answer' );
liberonda_privacy_is( $call( 'POST', '/where', array( 'n' => '<script>' ) )->get_data()['n'], '', 'only a plain word is repeated' );

/* General document, then an edition */
Liberonda_Privacy_Documents::publish( 'privacy' );
$html = do_shortcode( '[liberonda_privacy_document type="privacy"]' );
liberonda_privacy_ok( false === strpos( $html, 'data-lbp-editions' ), 'without editions the page says nothing about countries' );
remove_all_filters( 'liberonda_privacy_geo_needed' ); // The signals for the USA ask too, when they are on.
liberonda_privacy_ok( ! Liberonda_Privacy_Geo::needed(), 'and no browser asks' );
$r = $call( 'PUT', '/editions/DE', array( 'types' => array( 'privacy', 'nonsense' ), 'languages' => array( 'de_DE', 'xx_XX', $owner ) ) );
liberonda_privacy_is( $r->get_status(), 200, 'edition added' );
liberonda_privacy_is( Liberonda_Privacy_Editions::all(), array( 'DE' => array( 'types' => array( 'privacy' ), 'languages' => array( 'de_DE' ) ) ), 'only known documents and languages' );
liberonda_privacy_is( Liberonda_Privacy_Editions::published( 'privacy' ), array(), 'nobody reads it before it is published' );
liberonda_privacy_is( Liberonda_Privacy_Editions::for_proof( 'privacy' ), '', 'and no proof names it' );
$d = Liberonda_Privacy_Documents::describe( 'privacy' );
liberonda_privacy_is( $d['editions']->DE['status'], 'none', 'the panel says it is not published' );
Liberonda_Privacy_Documents::publish( 'privacy' );
$general = Liberonda_Privacy_Documents::current_version( 'privacy', $owner );
Liberonda_Privacy_Documents::publish( 'privacy' );
liberonda_privacy_is( Liberonda_Privacy_Documents::current_version( 'privacy', $owner ), $general, 'the general document did not change, so it keeps its version' );
liberonda_privacy_is( Liberonda_Privacy_Documents::current_version( 'privacy', $owner, 'DE' ), '1.0', 'each edition counts its own versions' );
liberonda_privacy_is( Liberonda_Privacy_Documents::current_version( 'privacy', 'de_DE', 'DE' ), '1.0', 'also in the language added for it' );
liberonda_privacy_is( Liberonda_Privacy_Editions::nearest( 'privacy', 'DE' ), 'DE', 'edition for Germany' );
liberonda_privacy_is( Liberonda_Privacy_Editions::nearest( 'privacy', 'FR' ), '', 'general document elsewhere' );
liberonda_privacy_is( Liberonda_Privacy_Editions::nearest( 'cookie', 'DE' ), '', 'only for the documents chosen' );

/* Page */
$html = do_shortcode( '[liberonda_privacy_document type="privacy"]' );
liberonda_privacy_ok( false !== strpos( $html, 'data-lbp-editions' ) && false !== strpos( $html, 'liberonda_privacy_country=de' ), 'the page leads to the edition' );
$here = array( 'country' => 'FR', 'region' => '', 'by' => 'database' );
Liberonda_Privacy_Geo::flush();
liberonda_privacy_is( do_shortcode( '[liberonda_privacy_document type="privacy"]' ), $html, 'the page is the same for everybody' );
$_GET = array( 'liberonda_privacy_country' => 'de', 'liberonda_privacy_lang' => 'de_DE' );
$html = do_shortcode( '[liberonda_privacy_document type="privacy"]' );
liberonda_privacy_ok( preg_match( '/class="lbp-doc lbp-doc--privacy[^"]*" lang="de"/', $html ) && false !== strpos( $html, 'Version für: Deutschland' ), 'edition in its own language' );
foreach ( array( 'fr', '<script>alert(1)</script>', 'any' ) as $bad ) {
	$_GET = array( 'liberonda_privacy_country' => $bad, 'liberonda_privacy_lang' => $bad );
	$html = do_shortcode( '[liberonda_privacy_document type="privacy"]' );
	liberonda_privacy_ok( false === strpos( $html, 'alert(1)' ) && ! preg_match( '/class="lbp-doc lbp-doc--privacy[^"]*" lang="de"/', $html ), 'unknown edition: the general document' );
}
$_GET = array();

/* The owner's words for one country */
$first = function ( $country ) use ( $owner ) {
	$p = Liberonda_Privacy_Documents::preview( 'privacy', $owner, $country );
	foreach ( (array) $p['phrases']['texts'] as $id => $t ) {
		if ( ! $t['head'] && ! $t['plain'] && false === strpos( $t['text'], '{' ) && 1 === $t['times'] ) {
			return array( $id, $t['text'] );
		}
	}
};
list( $id, $text ) = $first( '' );
$has = function ( $words, $country ) use ( $owner ) {
	return false !== strpos( Liberonda_Privacy_Facts::plain( implode( ' ', wp_list_pluck( Liberonda_Privacy_Documents::sections( 'privacy', $owner, $country ), 'body' ) ) ), $words );
};
liberonda_privacy_is( $call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'country' => 'DE', 'texts' => array( $id => 'Words for Germany only' ) ) )->get_status(), 200, 'sentence changed in the edition' );
liberonda_privacy_ok( $has( 'Words for Germany only', 'DE' ) && ! $has( 'Words for Germany only', '' ), 'only there' );
$call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'texts' => array( $id => 'Words for everybody' ) ) );
liberonda_privacy_ok( $has( 'Words for Germany only', 'DE' ) && $has( 'Words for everybody', '' ), 'the edition keeps its own words' );
$call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'country' => 'DE', 'reset' => true ) );
liberonda_privacy_ok( $has( 'DB-IP', '' ), 'the policy says that the country is looked up' );
liberonda_privacy_ok( $has( 'Words for everybody', 'DE' ), 'and goes back to those of the general document' );
$call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'country' => 'DE', 'texts' => array( $id => null ) ) );
liberonda_privacy_ok( ! $has( 'Words for everybody', 'DE' ) && $has( 'Words for everybody', '' ), 'the built-in words can come back in one edition' );
$call( 'POST', '/documents/privacy/sections', array( 'locale' => $owner, 'country' => 'DE', 'custom' => array( 'custom-a' => array( 'title' => 'Only Germany', 'text' => 'Section for Germany' ) ) ) );
liberonda_privacy_ok( $has( 'Section for Germany', 'DE' ) && ! $has( 'Section for Germany', '' ), 'section of one country' );
$call( 'POST', '/documents/privacy/sections', array( 'locale' => $owner, 'custom' => array( 'custom-b' => array( 'title' => 'All', 'text' => 'Section for all' ) ) ) );
liberonda_privacy_ok( $has( 'Section for all', 'DE' ), 'a section added later to the general document reaches the edition' );
$call( 'POST', '/documents/privacy/sections', array( 'locale' => $owner, 'country' => 'DE', 'custom' => array( 'custom-b' => array( 'text' => '' ) ) ) );
liberonda_privacy_ok( ! $has( 'Section for all', 'DE' ) && $has( 'Section for all', '' ), 'and can be taken away there' );

/* What the law of the reader's country adds */
$of = function ( $type, $country, $locale ) {
	return Liberonda_Privacy_Facts::plain( implode( ' ', wp_list_pluck( Liberonda_Privacy_Documents::sections( $type, $locale, $country ), 'body' ) ) );
};
$shop = function ( $facts ) {
	$facts['site']['shop'] = true;
	$facts['site']['sells'] = array( 'physical' );
	$facts['profile'] = array_merge( $facts['profile'], array( 'country' => 'IT', 'sells_to' => 'consumers', 'minors' => 'yes', 'min_age' => 14 ) );
	return $facts;
};
add_filter( 'liberonda_privacy_document_facts', $shop );
Liberonda_Privacy_Documents::flush();
liberonda_privacy_ok( false !== strpos( $of( 'terms', 'ES', 'en_US' ), 'within 3 years of delivery' ) && false !== strpos( $of( 'terms', 'ES', 'en_US' ), 'within two years of delivery (Articles 128' ), 'terms for Spain: the Italian shop stays Italian, the buyer keeps three years' );
liberonda_privacy_ok( false !== strpos( $of( 'terms', 'FR', 'en_US' ), 'twelve months longer, once only' ), 'France: twelve months after a repair' );
liberonda_privacy_ok( false === strpos( $of( 'terms', 'BG', 'en_US' ), 'In particular' ) && false !== strpos( $of( 'terms', 'BG', 'en_US' ), 'more favourable to you' ), 'Bulgaria: nothing that was not read in the law' );
liberonda_privacy_ok( $of( 'terms', 'IT', 'en_US' ) === $of( 'terms', '', 'en_US' ), 'nothing to add for the country of the owner' );
liberonda_privacy_ok( false !== strpos( $of( 'withdrawal', 'CH', 'en_US' ), 'Swiss law gives no right of withdrawal' ), 'Switzerland: withdrawal granted by the shop' );
liberonda_privacy_ok( false !== strpos( $of( 'privacy', 'AT', 'en_US' ), 'Österreichische Datenschutzbehörde' ) && false !== strpos( $of( 'privacy', 'AT', 'en_US' ), 'Garante' ), 'both authorities' );
liberonda_privacy_ok( false !== strpos( $of( 'privacy', 'DE', 'en_US' ), 'under 16' ) && false !== strpos( $of( 'privacy', '', 'en_US' ), 'under 14' ), 'the higher age of the two countries' );
liberonda_privacy_ok( false !== strpos( $of( 'privacy', 'FR', 'en_US' ), 'instructions for after your death' ), 'France: instructions for after death' );
liberonda_privacy_ok( false !== strpos( $of( 'cookie', 'DE', 'en_US' ), '§ 25 TDDDG' ), 'national rule on cookies' );

/* Outside Europe */
$ca = $of( 'privacy', 'US-CA', 'en_US' );
liberonda_privacy_ok( false !== strpos( $ca, 'California Consumer Privacy Act' ) && false !== strpos( $ca, 'commercial information' ) && false !== strpos( $ca, 'under 16' ), 'California: categories, sale, minors' );
liberonda_privacy_ok( false === strpos( $ca, 'you can appeal' ) && false !== strpos( $of( 'privacy', 'US-CO', 'en_US' ), 'within 45 days and explain why' ), 'appeal where the law has one' );
liberonda_privacy_ok( false !== strpos( $of( 'privacy', 'US-WY', 'en_US' ), 'the law of your state' ), 'a state without a law of its own: the rules for the whole country' );
liberonda_privacy_ok( false !== strpos( $of( 'privacy', 'BR', 'en_US' ), 'within 15 days' ) && false !== strpos( $of( 'privacy', 'BR', 'en_US' ), 'anonymise' ), 'Brazil: time and rights' );
liberonda_privacy_ok( false !== strpos( $of( 'privacy', 'CA-QC', 'en_US' ), 'Québec' ) && false === strpos( $of( 'privacy', 'CA-QC', 'en_US' ), 'another 30 days' ), 'Québec replaces what Canada says' );
liberonda_privacy_ok( false !== strpos( $of( 'privacy', 'KR', 'en_US' ), 'under 14' ) && false !== strpos( $of( 'privacy', 'CO', 'en_US' ), 'under 18' ), 'age of the country outside Europe' );
liberonda_privacy_is( $of( 'privacy', 'KZ', 'en_US' ), $of( 'privacy', '', 'en_US' ), 'nothing is said of a country whose law was not read' );
liberonda_privacy_is( array_keys( Liberonda_Privacy_World::rules( 'CL', '2027-10-14' ) ), array(), 'a law still to come says nothing' );
liberonda_privacy_ok( isset( Liberonda_Privacy_World::rules( 'CL', '2027-10-15' )['days'] ), 'and counts from its first day' );
foreach ( Liberonda_Privacy_World::LAWS as $code => $law ) {
	$name = Liberonda_Privacy_Editions::name( $code, 'en_US' );
	liberonda_privacy_ok( Liberonda_Privacy_Editions::is_code( $code ) && '' !== $name && $code !== $name, "$code is a place: $name" );
	liberonda_privacy_ok( empty( $law['authority'] ) || 0 === strpos( $law['authority'][1], 'https://' ), "$code: address of the authority" );
	liberonda_privacy_ok( empty( $law['rights'] ) || isset( $law['law'] ), "$code: rights come from a law" );
	foreach ( isset( $law['rights'] ) ? $law['rights'] : array() as $right ) {
		liberonda_privacy_ok( preg_match( "/case '$right':/", file_get_contents( LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/documents/class-liberonda-privacy-world.php' ) ), "$code: right $right has a text" );
	}
}

/* Deadlines of the requests */
liberonda_privacy_is( Liberonda_Privacy_World::due( 'UY', '2026-12-23 10:00:00' ), '2026-12-30 10:00:00', 'five working days' );
liberonda_privacy_is( Liberonda_Privacy_World::due( 'US-TX', '2026-01-01 00:00:00', true ), '2026-04-01 00:00:00', 'forty-five days, twice' );
liberonda_privacy_is( Liberonda_Privacy_Requests::due( 'access', '2026-03-02 10:00:00', false, 'KR' ), '2026-03-12 10:00:00', 'the shorter time of the place' );
liberonda_privacy_is( Liberonda_Privacy_Requests::due( 'access', '2026-03-02 10:00:00', false, 'US-CA' ), Liberonda_Privacy_Requests::due( 'access', '2026-03-02 10:00:00' ), 'a longer one changes nothing' );
remove_filter( 'liberonda_privacy_document_facts', $shop );
Liberonda_Privacy_Documents::flush();

/* Proofs */
$proof = function ( $place = array() ) use ( $owner ) {
	return apply_filters( 'liberonda_privacy_document_fingerprint', array( 'url' => 'x' ), 'privacy', $owner, $place );
};
$here = array( 'country' => 'DE', 'region' => '', 'by' => 'database' );
Liberonda_Privacy_Geo::flush();
$p = $proof();
liberonda_privacy_is( isset( $p['country'] ) ? $p['country'] : '', 'DE', 'the proof names the edition' );
liberonda_privacy_is( $p['hash'], Liberonda_Privacy_Documents::latest( 'privacy', $owner, false, 'DE' )['hash'], 'with its hash' );
$p = $proof( array( 'country' => 'FR', 'region' => '' ) );
liberonda_privacy_ok( ! isset( $p['country'] ), 'the country of the order counts more than the connection' );
liberonda_privacy_is( $p['hash'], Liberonda_Privacy_Documents::latest( 'privacy', $owner )['hash'], 'general document for the others' );
Liberonda_Privacy_Settings::update( 'geo', array( 'suggest' => 'offer' ) );
liberonda_privacy_ok( ! isset( $proof()['country'] ), 'an edition that is only offered is not taken as read' );
Liberonda_Privacy_Settings::update( 'geo', array( 'suggest' => 'show', 'source' => 'nonsense' ) );
liberonda_privacy_is( Liberonda_Privacy_Settings::get( 'geo', 'source' ), 'database', 'unknown sources are refused' );

/* Language wanted by the law */
$row = function () {
	return in_array( 'edition_language', wp_list_pluck( Liberonda_Privacy_Editions::checks( array() ), 'id' ), true );
};
$call( 'PUT', '/editions/PL', array( 'types' => array( 'terms' ) ) );
liberonda_privacy_ok( $row(), 'terms for Poland without Polish: warned' );
$call( 'PUT', '/editions/PL', array( 'types' => array( 'terms' ), 'languages' => array( 'pl_PL' ) ) );
liberonda_privacy_ok( ! $row(), 'with Polish: in order' );
$call( 'DELETE', '/editions/PL' );

/* Yearly review for the United States */
$review = function () {
	return in_array( 'edition_review', wp_list_pluck( Liberonda_Privacy_Editions::checks( array() ), 'id' ), true );
};
$call( 'PUT', '/editions/US', array( 'types' => array( 'privacy' ) ) );
Liberonda_Privacy_Documents::publish( 'privacy', array( 'reason' => 'review' ) );
Liberonda_Privacy_Editions::flush();
liberonda_privacy_ok( in_array( 'US', Liberonda_Privacy_Editions::published( 'privacy' ), true ) && ! $review(), 'a version just published needs no review' );
$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->prefix}liberonda_privacy_document_versions SET created_at = '2020-01-01 00:00:00' WHERE country = 'US'" );
liberonda_privacy_ok( $review(), 'after a year it does' );
$call( 'DELETE', '/editions/US' );

/* States, removal, export */
$call( 'PUT', '/editions/US-CA', array( 'types' => array( 'privacy' ) ) );
$call( 'PUT', '/editions/US', array( 'types' => array( 'privacy' ) ) );
Liberonda_Privacy_Documents::publish( 'privacy' );
liberonda_privacy_is( Liberonda_Privacy_Editions::nearest( 'privacy', 'US', 'US-CA' ), 'US-CA', 'the state comes before the country' );
liberonda_privacy_is( Liberonda_Privacy_Editions::nearest( 'privacy', 'US', 'US-TX' ), 'US', 'other states read the one of the country' );
liberonda_privacy_ok( false !== strpos( Liberonda_Privacy_Editions::name( 'US-CA', 'en_US' ), 'California' ), 'name of a state' );
$rows = wp_list_pluck( Liberonda_Privacy_Documents::versions( 'privacy' ), 'country' );
liberonda_privacy_ok( in_array( 'US-CA', $rows, true ) && in_array( '', $rows, true ), 'the history says for which country' );
$export = Liberonda_Privacy_REST::export();
$call( 'DELETE', '/editions/DE' );
liberonda_privacy_ok( ! in_array( 'DE', Liberonda_Privacy_Editions::published( 'privacy' ), true ), 'a removed edition is no longer shown' );
liberonda_privacy_ok( (bool) Liberonda_Privacy_Documents::latest( 'privacy', $owner, true, 'DE' ), 'but its versions stay' );
update_option( 'liberonda_privacy_editions', array() );
update_option( 'liberonda_privacy_documents', array() );
Liberonda_Privacy_Documents::flush();
do_action( 'liberonda_privacy_import', $export['options'] );
liberonda_privacy_ok( isset( Liberonda_Privacy_Editions::all()['DE'], Liberonda_Privacy_Editions::all()['US-CA'] ), 'editions are imported' );
liberonda_privacy_ok( $has( 'Section for Germany', 'DE' ) && ! $has( 'Section for all', 'DE' ) && $has( 'Section for all', '' ), 'with their words' );
do_action( 'liberonda_privacy_import', array( 'liberonda_privacy_editions' => array( 'xx' => array(), 'FR' => 'text', 'GB' => array( 'types' => array( 'evil' ) ) ) ) );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Editions::all()['xx'] ) && ! isset( Liberonda_Privacy_Editions::all()['FR'] ) && array() === Liberonda_Privacy_Editions::all()['GB']['types'], 'a bad file changes nothing' );
liberonda_privacy_done();
