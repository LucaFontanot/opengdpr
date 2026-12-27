<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/editions-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wpog_sandbox( array( 'wpog_general', 'wpog_profile', 'wpog_documents', 'wpog_editions', 'wpog_geo', 'wpog_texts' ), array( 'wpog_documents', 'wpog_editions', 'wpog_geo' ) );
function wpog_is( $now, $want, $msg ) {
	wpog_eq( $want, $now, $msg );
}
global $wpdb;
$last = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', WPOG_Documents::table() ) );
register_shutdown_function( function () use ( $last ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', WPOG_Documents::table(), $last ) );
} );
$flush = function () {
	WPOG_Settings::flush();
	WPOG_Documents::flush();
	WPOG_Geo::flush();
};
$flush();
wp_set_current_user( 1 );
$call = function ( $method, $path, $params = array() ) {
	$r = new WP_REST_Request( $method, '/wpog/v2' . $path );
	if ( 'GET' === $method ) {
		$r->set_query_params( $params );
	} else {
		$r->set_header( 'Content-Type', 'application/json' );
		$r->set_body( wp_json_encode( $params ) );
	}
	return rest_do_request( $r );
};

$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Editions test', 'post_content' => '<!-- wp:wpog/document /-->' ) );
register_shutdown_function( function () use ( $page ) {
	wp_delete_post( $page, true );
} );
WPOG_Settings::update( 'general', array( 'privacy_page_id' => $page ) );
$owner = WPOG_Languages::owner();

/* Country and list */
$db = WPOG_Geo::database( 'country' );
wpog_ok( $db->intact() && WPOG_Geo::database( 'region' )->intact(), 'the lists are whole' );
foreach ( array( '151.68.36.0' => 'IT', '8.8.8.0' => 'US', '91.0.0.0' => 'DE', '2a00:1450:4001::' => '*', '10.0.0.1' => '', '127.0.0.1' => '', '' => '', 'x' => '', '::ffff:151.68.36.0' => 'IT' ) as $ip => $want ) {
	$got = $db->find( $ip );
	wpog_ok( '*' === $want ? 2 === strlen( $got ) : $got === $want, "country of $ip: $got" );
}
$where = function ( $server, $ip, $set = array() ) use ( $db ) {
	return implode( '|', WPOG_Geo::locate( $server, $ip, $set, $db, WPOG_Geo::database( 'region' ) ) );
};
wpog_is( $where( array(), '8.8.8.0' ), 'US|US-CA|database', 'states of the USA' );
wpog_is( $where( array( 'HTTP_X_FORWARDED_FOR' => '151.68.36.1' ), '104.16.0.0' ), '||proxy', 'a proxy nobody declared answers nothing' );
wpog_is( $where( array( 'HTTP_CF_IPCOUNTRY' => 'US' ), '151.68.36.0' ), 'IT||database', 'a header the owner did not choose is not believed' );
wpog_is( $where( array( 'HTTP_CF_IPCOUNTRY' => 'CA', 'HTTP_CF_REGION_CODE' => 'QC' ), '104.16.0.0', array( 'source' => 'cloudflare' ) ), 'CA|CA-QC|cloudflare', 'country from the chosen network' );
foreach ( array( 'T1', 'XX', '', 'EU', 'usa', '<b', array( 'US' ) ) as $v ) {
	wpog_is( $where( array( 'HTTP_CF_IPCOUNTRY' => $v ), '8.8.8.0', array( 'source' => 'cloudflare' ) ), '||unknown', 'no country: ' . wp_json_encode( $v ) );
}

/* The route */
$here = array( 'country' => 'DE', 'region' => '', 'by' => 'database' );
add_filter( 'wpog_geo_location', function () use ( &$here ) {
	return $here;
} );
$r = $call( 'POST', '/where', array( 'n' => 'abcdefgh12' ) );
wpog_is( $r->get_data(), array( 'n' => 'abcdefgh12', 'country' => 'DE', 'region' => '', 'by' => 'database' ), 'answer to the browser' );
wpog_ok( false !== strpos( $r->get_headers()['Cache-Control'], 'no-store' ), 'nobody keeps the answer' );
wpog_is( $call( 'POST', '/where', array( 'n' => '<script>' ) )->get_data()['n'], '', 'only a plain word is repeated' );

/* General document, then an edition */
WPOG_Documents::publish( 'privacy' );
$html = do_shortcode( '[wpog_document type="privacy"]' );
wpog_ok( false === strpos( $html, 'data-wpog-editions' ), 'without editions the page says nothing about countries' );
remove_all_filters( 'wpog_geo_needed' ); // The signals for the USA ask too, when they are on.
wpog_ok( ! WPOG_Geo::needed(), 'and no browser asks' );
$r = $call( 'PUT', '/editions/DE', array( 'types' => array( 'privacy', 'nonsense' ), 'languages' => array( 'de_DE', 'xx_XX', $owner ) ) );
wpog_is( $r->get_status(), 200, 'edition added' );
wpog_is( WPOG_Editions::all(), array( 'DE' => array( 'types' => array( 'privacy' ), 'languages' => array( 'de_DE' ) ) ), 'only known documents and languages' );
wpog_is( WPOG_Editions::published( 'privacy' ), array(), 'nobody reads it before it is published' );
wpog_is( WPOG_Editions::for_proof( 'privacy' ), '', 'and no proof names it' );
$d = WPOG_Documents::describe( 'privacy' );
wpog_is( $d['editions']->DE['status'], 'none', 'the panel says it is not published' );
WPOG_Documents::publish( 'privacy' );
$general = WPOG_Documents::current_version( 'privacy', $owner );
WPOG_Documents::publish( 'privacy' );
wpog_is( WPOG_Documents::current_version( 'privacy', $owner ), $general, 'the general document did not change, so it keeps its version' );
wpog_is( WPOG_Documents::current_version( 'privacy', $owner, 'DE' ), '1.0', 'each edition counts its own versions' );
wpog_is( WPOG_Documents::current_version( 'privacy', 'de_DE', 'DE' ), '1.0', 'also in the language added for it' );
wpog_is( WPOG_Editions::nearest( 'privacy', 'DE' ), 'DE', 'edition for Germany' );
wpog_is( WPOG_Editions::nearest( 'privacy', 'FR' ), '', 'general document elsewhere' );
wpog_is( WPOG_Editions::nearest( 'cookie', 'DE' ), '', 'only for the documents chosen' );

/* Page */
$html = do_shortcode( '[wpog_document type="privacy"]' );
wpog_ok( false !== strpos( $html, 'data-wpog-editions' ) && false !== strpos( $html, 'wpog_country=de' ), 'the page leads to the edition' );
$here = array( 'country' => 'FR', 'region' => '', 'by' => 'database' );
WPOG_Geo::flush();
wpog_is( do_shortcode( '[wpog_document type="privacy"]' ), $html, 'the page is the same for everybody' );
$_GET = array( 'wpog_country' => 'de', 'wpog_lang' => 'de_DE' );
$html = do_shortcode( '[wpog_document type="privacy"]' );
wpog_ok( preg_match( '/class="wpog-doc wpog-doc--privacy[^"]*" lang="de"/', $html ) && false !== strpos( $html, 'Version für: Deutschland' ), 'edition in its own language' );
foreach ( array( 'fr', '<script>alert(1)</script>', 'any' ) as $bad ) {
	$_GET = array( 'wpog_country' => $bad, 'wpog_lang' => $bad );
	$html = do_shortcode( '[wpog_document type="privacy"]' );
	wpog_ok( false === strpos( $html, 'alert(1)' ) && ! preg_match( '/class="wpog-doc wpog-doc--privacy[^"]*" lang="de"/', $html ), 'unknown edition: the general document' );
}
$_GET = array();

/* The owner's words for one country */
$first = function ( $country ) use ( $owner ) {
	$p = WPOG_Documents::preview( 'privacy', $owner, $country );
	foreach ( (array) $p['phrases']['texts'] as $id => $t ) {
		if ( ! $t['head'] && ! $t['plain'] && false === strpos( $t['text'], '{' ) && 1 === $t['times'] ) {
			return array( $id, $t['text'] );
		}
	}
};
list( $id, $text ) = $first( '' );
$has = function ( $words, $country ) use ( $owner ) {
	return false !== strpos( WPOG_Facts::plain( implode( ' ', wp_list_pluck( WPOG_Documents::sections( 'privacy', $owner, $country ), 'body' ) ) ), $words );
};
wpog_is( $call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'country' => 'DE', 'texts' => array( $id => 'Words for Germany only' ) ) )->get_status(), 200, 'sentence changed in the edition' );
wpog_ok( $has( 'Words for Germany only', 'DE' ) && ! $has( 'Words for Germany only', '' ), 'only there' );
$call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'texts' => array( $id => 'Words for everybody' ) ) );
wpog_ok( $has( 'Words for Germany only', 'DE' ) && $has( 'Words for everybody', '' ), 'the edition keeps its own words' );
$call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'country' => 'DE', 'reset' => true ) );
wpog_ok( $has( 'DB-IP', '' ), 'the policy says that the country is looked up' );
wpog_ok( $has( 'Words for everybody', 'DE' ), 'and goes back to those of the general document' );
$call( 'POST', '/documents/privacy/texts', array( 'locale' => $owner, 'country' => 'DE', 'texts' => array( $id => null ) ) );
wpog_ok( ! $has( 'Words for everybody', 'DE' ) && $has( 'Words for everybody', '' ), 'the built-in words can come back in one edition' );
$call( 'POST', '/documents/privacy/sections', array( 'locale' => $owner, 'country' => 'DE', 'custom' => array( 'custom-a' => array( 'title' => 'Only Germany', 'text' => 'Section for Germany' ) ) ) );
wpog_ok( $has( 'Section for Germany', 'DE' ) && ! $has( 'Section for Germany', '' ), 'section of one country' );
$call( 'POST', '/documents/privacy/sections', array( 'locale' => $owner, 'custom' => array( 'custom-b' => array( 'title' => 'All', 'text' => 'Section for all' ) ) ) );
wpog_ok( $has( 'Section for all', 'DE' ), 'a section added later to the general document reaches the edition' );
$call( 'POST', '/documents/privacy/sections', array( 'locale' => $owner, 'country' => 'DE', 'custom' => array( 'custom-b' => array( 'text' => '' ) ) ) );
wpog_ok( ! $has( 'Section for all', 'DE' ) && $has( 'Section for all', '' ), 'and can be taken away there' );

/* What the law of the reader's country adds */
$of = function ( $type, $country, $locale ) {
	return WPOG_Facts::plain( implode( ' ', wp_list_pluck( WPOG_Documents::sections( $type, $locale, $country ), 'body' ) ) );
};
$shop = function ( $facts ) {
	$facts['site']['shop'] = true;
	$facts['site']['sells'] = array( 'physical' );
	$facts['profile'] = array_merge( $facts['profile'], array( 'country' => 'IT', 'sells_to' => 'consumers', 'minors' => 'yes', 'min_age' => 14 ) );
	return $facts;
};
add_filter( 'wpog_document_facts', $shop );
WPOG_Documents::flush();
wpog_ok( false !== strpos( $of( 'terms', 'ES', 'en_US' ), 'within 3 years of delivery' ) && false !== strpos( $of( 'terms', 'ES', 'en_US' ), 'within two years of delivery (Articles 128' ), 'terms for Spain: the Italian shop stays Italian, the buyer keeps three years' );
wpog_ok( false !== strpos( $of( 'terms', 'FR', 'en_US' ), 'twelve months longer, once only' ), 'France: twelve months after a repair' );
wpog_ok( false === strpos( $of( 'terms', 'BG', 'en_US' ), 'In particular' ) && false !== strpos( $of( 'terms', 'BG', 'en_US' ), 'more favourable to you' ), 'Bulgaria: nothing that was not read in the law' );
wpog_ok( $of( 'terms', 'IT', 'en_US' ) === $of( 'terms', '', 'en_US' ), 'nothing to add for the country of the owner' );
wpog_ok( false !== strpos( $of( 'withdrawal', 'CH', 'en_US' ), 'Swiss law gives no right of withdrawal' ), 'Switzerland: withdrawal granted by the shop' );
wpog_ok( false !== strpos( $of( 'privacy', 'AT', 'en_US' ), 'Österreichische Datenschutzbehörde' ) && false !== strpos( $of( 'privacy', 'AT', 'en_US' ), 'Garante' ), 'both authorities' );
wpog_ok( false !== strpos( $of( 'privacy', 'DE', 'en_US' ), 'under 16' ) && false !== strpos( $of( 'privacy', '', 'en_US' ), 'under 14' ), 'the higher age of the two countries' );
wpog_ok( false !== strpos( $of( 'privacy', 'FR', 'en_US' ), 'instructions for after your death' ), 'France: instructions for after death' );
wpog_ok( false !== strpos( $of( 'cookie', 'DE', 'en_US' ), '§ 25 TDDDG' ), 'national rule on cookies' );

/* Outside Europe */
$ca = $of( 'privacy', 'US-CA', 'en_US' );
wpog_ok( false !== strpos( $ca, 'California Consumer Privacy Act' ) && false !== strpos( $ca, 'commercial information' ) && false !== strpos( $ca, 'under 16' ), 'California: categories, sale, minors' );
wpog_ok( false === strpos( $ca, 'you can appeal' ) && false !== strpos( $of( 'privacy', 'US-CO', 'en_US' ), 'within 45 days and explain why' ), 'appeal where the law has one' );
wpog_ok( false !== strpos( $of( 'privacy', 'US-WY', 'en_US' ), 'the law of your state' ), 'a state without a law of its own: the rules for the whole country' );
wpog_ok( false !== strpos( $of( 'privacy', 'BR', 'en_US' ), 'within 15 days' ) && false !== strpos( $of( 'privacy', 'BR', 'en_US' ), 'anonymise' ), 'Brazil: time and rights' );
wpog_ok( false !== strpos( $of( 'privacy', 'CA-QC', 'en_US' ), 'Québec' ) && false === strpos( $of( 'privacy', 'CA-QC', 'en_US' ), 'another 30 days' ), 'Québec replaces what Canada says' );
wpog_ok( false !== strpos( $of( 'privacy', 'KR', 'en_US' ), 'under 14' ) && false !== strpos( $of( 'privacy', 'CO', 'en_US' ), 'under 18' ), 'age of the country outside Europe' );
wpog_is( $of( 'privacy', 'KZ', 'en_US' ), $of( 'privacy', '', 'en_US' ), 'nothing is said of a country whose law was not read' );
wpog_is( array_keys( WPOG_World::rules( 'CL', '2027-10-14' ) ), array(), 'a law still to come says nothing' );
wpog_ok( isset( WPOG_World::rules( 'CL', '2027-10-15' )['days'] ), 'and counts from its first day' );
foreach ( WPOG_World::LAWS as $code => $law ) {
	$name = WPOG_Editions::name( $code, 'en_US' );
	wpog_ok( WPOG_Editions::is_code( $code ) && '' !== $name && $code !== $name, "$code is a place: $name" );
	wpog_ok( empty( $law['authority'] ) || 0 === strpos( $law['authority'][1], 'https://' ), "$code: address of the authority" );
	wpog_ok( empty( $law['rights'] ) || isset( $law['law'] ), "$code: rights come from a law" );
	foreach ( isset( $law['rights'] ) ? $law['rights'] : array() as $right ) {
		wpog_ok( preg_match( "/case '$right':/", file_get_contents( WPOG_PLUGIN_DIR . 'includes/documents/class-wpog-world.php' ) ), "$code: right $right has a text" );
	}
}

/* Deadlines of the requests */
wpog_is( WPOG_World::due( 'UY', '2026-12-23 10:00:00' ), '2026-12-30 10:00:00', 'five working days' );
wpog_is( WPOG_World::due( 'US-TX', '2026-01-01 00:00:00', true ), '2026-04-01 00:00:00', 'forty-five days, twice' );
wpog_is( WPOG_Requests::due( 'access', '2026-03-02 10:00:00', false, 'KR' ), '2026-03-12 10:00:00', 'the shorter time of the place' );
wpog_is( WPOG_Requests::due( 'access', '2026-03-02 10:00:00', false, 'US-CA' ), WPOG_Requests::due( 'access', '2026-03-02 10:00:00' ), 'a longer one changes nothing' );
remove_filter( 'wpog_document_facts', $shop );
WPOG_Documents::flush();

/* Proofs */
$proof = function ( $place = array() ) use ( $owner ) {
	return apply_filters( 'wpog_document_fingerprint', array( 'url' => 'x' ), 'privacy', $owner, $place );
};
$here = array( 'country' => 'DE', 'region' => '', 'by' => 'database' );
WPOG_Geo::flush();
$p = $proof();
wpog_is( isset( $p['country'] ) ? $p['country'] : '', 'DE', 'the proof names the edition' );
wpog_is( $p['hash'], WPOG_Documents::latest( 'privacy', $owner, false, 'DE' )['hash'], 'with its hash' );
$p = $proof( array( 'country' => 'FR', 'region' => '' ) );
wpog_ok( ! isset( $p['country'] ), 'the country of the order counts more than the connection' );
wpog_is( $p['hash'], WPOG_Documents::latest( 'privacy', $owner )['hash'], 'general document for the others' );
WPOG_Settings::update( 'geo', array( 'suggest' => 'offer' ) );
wpog_ok( ! isset( $proof()['country'] ), 'an edition that is only offered is not taken as read' );
WPOG_Settings::update( 'geo', array( 'suggest' => 'show', 'source' => 'nonsense' ) );
wpog_is( WPOG_Settings::get( 'geo', 'source' ), 'database', 'unknown sources are refused' );

/* Language wanted by the law */
$row = function () {
	return in_array( 'edition_language', wp_list_pluck( WPOG_Editions::checks( array() ), 'id' ), true );
};
$call( 'PUT', '/editions/PL', array( 'types' => array( 'terms' ) ) );
wpog_ok( $row(), 'terms for Poland without Polish: warned' );
$call( 'PUT', '/editions/PL', array( 'types' => array( 'terms' ), 'languages' => array( 'pl_PL' ) ) );
wpog_ok( ! $row(), 'with Polish: in order' );
$call( 'DELETE', '/editions/PL' );

/* Yearly review for the United States */
$review = function () {
	return in_array( 'edition_review', wp_list_pluck( WPOG_Editions::checks( array() ), 'id' ), true );
};
$call( 'PUT', '/editions/US', array( 'types' => array( 'privacy' ) ) );
WPOG_Documents::publish( 'privacy', array( 'reason' => 'review' ) );
WPOG_Editions::flush();
wpog_ok( in_array( 'US', WPOG_Editions::published( 'privacy' ), true ) && ! $review(), 'a version just published needs no review' );
$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->prefix}wpog_document_versions SET created_at = '2020-01-01 00:00:00' WHERE country = 'US'" );
wpog_ok( $review(), 'after a year it does' );
$call( 'DELETE', '/editions/US' );

/* States, removal, export */
$call( 'PUT', '/editions/US-CA', array( 'types' => array( 'privacy' ) ) );
$call( 'PUT', '/editions/US', array( 'types' => array( 'privacy' ) ) );
WPOG_Documents::publish( 'privacy' );
wpog_is( WPOG_Editions::nearest( 'privacy', 'US', 'US-CA' ), 'US-CA', 'the state comes before the country' );
wpog_is( WPOG_Editions::nearest( 'privacy', 'US', 'US-TX' ), 'US', 'other states read the one of the country' );
wpog_ok( false !== strpos( WPOG_Editions::name( 'US-CA', 'en_US' ), 'California' ), 'name of a state' );
$rows = wp_list_pluck( WPOG_Documents::versions( 'privacy' ), 'country' );
wpog_ok( in_array( 'US-CA', $rows, true ) && in_array( '', $rows, true ), 'the history says for which country' );
$export = WPOG_REST::export();
$call( 'DELETE', '/editions/DE' );
wpog_ok( ! in_array( 'DE', WPOG_Editions::published( 'privacy' ), true ), 'a removed edition is no longer shown' );
wpog_ok( (bool) WPOG_Documents::latest( 'privacy', $owner, true, 'DE' ), 'but its versions stay' );
update_option( 'wpog_editions', array() );
update_option( 'wpog_documents', array() );
WPOG_Documents::flush();
do_action( 'wpog_import', $export['options'] );
wpog_ok( isset( WPOG_Editions::all()['DE'], WPOG_Editions::all()['US-CA'] ), 'editions are imported' );
wpog_ok( $has( 'Section for Germany', 'DE' ) && ! $has( 'Section for all', 'DE' ) && $has( 'Section for all', '' ), 'with their words' );
do_action( 'wpog_import', array( 'wpog_editions' => array( 'xx' => array(), 'FR' => 'text', 'GB' => array( 'types' => array( 'evil' ) ) ) ) );
wpog_ok( ! isset( WPOG_Editions::all()['xx'] ) && ! isset( WPOG_Editions::all()['FR'] ) && array() === WPOG_Editions::all()['GB']['types'], 'a bad file changes nothing' );
wpog_done();
