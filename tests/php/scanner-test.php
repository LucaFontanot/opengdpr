<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/scanner-test.php */
require_once __DIR__ . '/helpers.php';

global $wpdb;
$table   = WPOG_Scanner::table();
$options = array( 'wpog_services', 'wpog_custom_services', 'wpog_setup', WPOG_Scanner::STATE );
$keep    = array_map( 'get_option', array_combine( $options, $options ) );
$rows    = $wpdb->get_results( "SELECT * FROM $table", ARRAY_A );
$wpdb->query( "DELETE FROM $table" );
update_option( 'wpog_services', array() );
update_option( 'wpog_custom_services', array() );
WPOG_Services::flush();

$call = function ( $method, $path, $body = array() ) {
	$r = new WP_REST_Request( $method, '/wpog/v2' . $path );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	return rest_do_request( $r );
};
$by = function ( $value ) {
	foreach ( WPOG_Scanner::findings() as $f ) {
		if ( $value === $f['value'] ) {
			return $f;
		}
	}
	return null;
};

wp_set_current_user( 0 );
foreach ( array( array( 'GET', '/scan' ), array( 'POST', '/scan/start' ), array( 'POST', '/scan/ingest' ), array( 'POST', '/scan/url' ) ) as $route ) {
	wpog_eq( 401, $call( $route[0], $route[1] )->get_status(), 'closed to visitors: ' . $route[1] );
}
wp_set_current_user( 1 );

// Plan.
$post  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Scan', 'post_content' => '<iframe src="https://www.youtube.com/embed/a"></iframe>' ) );
$start = $call( 'POST', '/scan/start' )->get_data();
wpog_ok( home_url( '/' ) === $start['urls'][0] && in_array( get_permalink( $post ), $start['urls'], true ), 'home first, page with a frame included' );
wpog_ok( count( $start['urls'] ) <= 30 && count( $start['urls'] ) === count( array_unique( $start['urls'] ) ), 'short list without repeats' );
wpog_ok( ! function_exists( 'wc_get_page_permalink' ) || in_array( wc_get_page_permalink( 'checkout' ), $start['urls'], true ), 'checkout included' );
wpog_ok( false !== strpos( $start['frames'][0], 'wpog_scan=' . $start['token'] ), 'frame addresses' );
wpog_eq( 'running', $call( 'GET', '/scan' )->get_data()['status'], 'status' );

// Page read by the server.
$html = WPOG_Blocker::rewrite( '<html><head><link rel="stylesheet" href="https://fonts.googleapis.com/css?family=A"><style>@import "https://use.typekit.net/a.css";</style></head><body><script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script><script>fbq("init","1")</script><script src="https://cdn.unknown.example/a.js?x=1"></script><img src="https://pics.unknown.example/1.jpg"><iframe src="https://player.vimeo.com/video/1"></iframe></body></html>' );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $html ) {
	return 0 === strpos( $url, home_url() ) ? array( 'headers' => array(), 'body' => $html, 'response' => array( 'code' => false !== strpos( $url, 'missing' ) ? 404 : 200, 'message' => '' ), 'cookies' => array( new WP_Http_Cookie( array( 'name' => 'PHPSESSID', 'value' => 'x' ) ) ), 'filename' => '' ) : $pre;
}, 10, 3 );
$r = $call( 'POST', '/scan/url', array( 'url' => home_url( '/x/' ) ) )->get_data();
wpog_ok( $r['read'] && $r['found'] >= 7, 'page is read' );
foreach ( array( 'google-fonts', 'google-analytics', 'meta-pixel', 'vimeo', 'adobe-fonts' ) as $slug ) {
	wpog_ok( isset( WPOG_Services::active()[ $slug ] ), "$slug is switched on although its element is blocked" );
}
$u = $by( 'cdn.unknown.example' );
wpog_ok( $u && 'new' === $u['status'] && array( home_url( '/x/' ) ) === $u['pages'], 'unknown host is listed with its page' );
wpog_eq( false, $call( 'POST', '/scan/url', array( 'url' => home_url( '/missing/' ) ) )->get_data()['read'], 'missing page is not an error' );
wpog_eq( 400, $call( 'POST', '/scan/url', array( 'url' => 'https://example.net/' ) )->get_status(), 'other sites are refused' );
wpog_eq( 400, $call( 'POST', '/scan/ingest', array( 'url' => 'http://169.254.169.254/', 'items' => array() ) )->get_status(), 'other sites are refused in reports too' );

// Report of the browser.
$items = array(
	array( 'type' => 'cookie', 'value' => '_ga_ABC123' ),
	array( 'type' => 'cookie', 'value' => 'something_odd' ),
	array( 'type' => 'cookie', 'value' => 'wordpress_test_cookie' ),
	array( 'type' => 'localStorage', 'value' => 'odd_key' ),
	array( 'type' => 'localStorage', 'value' => 'wpforms_field_group_payment' ),
	array( 'type' => 'script', 'value' => 'https://cdn.unknown.example/b.js' ),
	array( 'type' => 'request', 'value' => 'https://static.hotjar.com/c/x.js' ),
	array( 'type' => 'evil', 'value' => 'x' ),
	array( 'type' => 'cookie', 'value' => array( 'x' ) ),
	array( 'type' => 'cookie', 'value' => '<script>alert(1)</script>' ),
	'text',
);
$call( 'POST', '/scan/ingest', array( 'url' => home_url( '/y/?wpog_scan=abc' ), 'items' => $items ) );
wpog_eq( 'google-analytics', $by( '_ga_ABC123' )['service'], 'cookie belongs to its service' );
wpog_ok( isset( WPOG_Services::active()['hotjar'] ), 'service found by the browser' );
wpog_ok( 'new' === $by( 'something_odd' )['status'] && 'localStorage' === $by( 'odd_key' )['type'], 'unknown names are listed' );
$f = $by( 'wpforms_field_group_payment' );
wpog_ok( $f && 'new' === $f['status'] && 'WPForms' === $f['hint'] && '' === $f['category'], 'the service is named also when the category is not known' );
wpog_ok( null === $by( 'wordpress_test_cookie' ), 'cookies of the administrator are left out' );
wpog_eq( 2, count( $by( 'cdn.unknown.example' )['pages'] ), 'one row for a host, with all its pages' );
wpog_ok( false === strpos( wp_json_encode( WPOG_Scanner::findings() ), 'script>' ) && false === strpos( wp_json_encode( WPOG_Scanner::findings() ), 'wpog_scan=' ), 'values are cleaned' );

// Decisions.
$call( 'POST', '/scan/findings/' . $by( 'something_odd' )['id'], array( 'action' => 'ignore' ) );
wpog_eq( 'ignored', $by( 'something_odd' )['status'], 'ignored' );
$call( 'POST', '/scan/findings/' . $by( 'cdn.unknown.example' )['id'], array( 'action' => 'assign', 'category' => 'analytics' ) );
$f = $by( 'cdn.unknown.example' );
wpog_ok( 'resolved' === $f['status'] && 'analytics' === $f['category'] && $f['service'] === WPOG_Services::match_url( 'https://cdn.unknown.example/z.js' ), 'a new service is created and blocks the host' );
$call( 'POST', '/scan/findings/' . $by( 'odd_key' )['id'], array( 'action' => 'assign', 'service' => 'vimeo' ) );
wpog_ok( in_array( 'odd_key', wp_list_pluck( WPOG_Services::get( 'vimeo' )['cookies'], 'name' ), true ), 'added to an existing service' );
wpog_eq( 400, $call( 'POST', '/scan/findings/' . $f['id'], array( 'action' => 'assign' ) )->get_status(), 'incomplete decision' );
wpog_eq( 404, $call( 'POST', '/scan/findings/99999999', array( 'action' => 'ignore' ) )->get_status(), 'unknown item' );
WPOG_Services::deactivate( 'hotjar' );
WPOG_Scanner::ingest( home_url( '/y/' ), $items );
wpog_ok( ! isset( WPOG_Services::active()['hotjar'] ) && 'ignored' === $by( 'something_odd' )['status'], 'a new scan respects decisions' );

$end = $call( 'POST', '/scan/finish' )->get_data();
wpog_ok( 'done' === $end['status'] && $end['last_scan'] && in_array( 'vimeo', $end['services'], true ) && $end['unknown'] >= 1, 'summary' );

wp_delete_post( $post, true );
$wpdb->query( "DELETE FROM $table" );
foreach ( $rows as $row ) {
	$wpdb->insert( $table, $row );
}
foreach ( $keep as $name => $value ) {
	false === $value ? delete_option( $name ) : update_option( $name, $value );
}
// Proxies the site does not know about.
$real  = $_SERVER;
$proxy = function ( $set ) use ( $real ) {
	$_SERVER = array_merge( $real, $set );
	$out     = WPOG_Scanner::is_proxy_undeclared();
	$_SERVER = $real;
	return $out;
};
wpog_ok( ! $proxy( array( 'REMOTE_ADDR' => '172.18.0.1' ) ), 'a private address alone is no proxy' );
wpog_ok( $proxy( array( 'REMOTE_ADDR' => '10.0.0.4', 'HTTP_X_FORWARDED_FOR' => '93.184.216.34' ) ), 'a private address that forwards is' );
wpog_ok( ! $proxy( array( 'REMOTE_ADDR' => '93.184.216.34', 'HTTP_X_FORWARDED_FOR' => '10.1.1.1' ) ), 'the proxy of a visitor is not ours' );
wpog_ok( $proxy( array( 'REMOTE_ADDR' => '104.16.0.1', 'HTTP_CF_CONNECTING_IP' => '93.184.216.34' ) ), 'a shared proxy is' );
wpog_ok( ! $proxy( array( 'REMOTE_ADDR' => '93.184.216.34', 'HTTP_CF_CONNECTING_IP' => '93.184.216.34' ) ), 'unless the server puts the address right' );
add_filter( 'wpog_trust_proxy_headers', '__return_true' );
wpog_ok( ! $proxy( array( 'REMOTE_ADDR' => '10.0.0.4', 'HTTP_X_FORWARDED_FOR' => '93.184.216.34' ) ), 'a declared proxy is fine' );
remove_filter( 'wpog_trust_proxy_headers', '__return_true' );

wpog_done();
