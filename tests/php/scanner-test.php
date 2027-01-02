<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/scanner-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

global $wpdb;
$table   = Liberonda_Privacy_Scanner::table();
liberonda_privacy_sandbox( array( 'liberonda_privacy_services', 'liberonda_privacy_custom_services', 'liberonda_privacy_setup', Liberonda_Privacy_Scanner::STATE ), array( 'liberonda_privacy_services', 'liberonda_privacy_custom_services' ) );
liberonda_privacy_own_table( $table );

$call = function ( $method, $path, $body = array() ) {
	$r = new WP_REST_Request( $method, '/liberonda-privacy/v1' . $path );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	return rest_do_request( $r );
};
$by = function ( $value ) {
	foreach ( Liberonda_Privacy_Scanner::findings() as $f ) {
		if ( $value === $f['value'] ) {
			return $f;
		}
	}
	return null;
};

wp_set_current_user( 0 );
foreach ( array( array( 'GET', '/scan' ), array( 'POST', '/scan/start' ), array( 'POST', '/scan/ingest' ), array( 'POST', '/scan/url' ) ) as $route ) {
	liberonda_privacy_eq( 401, $call( $route[0], $route[1] )->get_status(), 'closed to visitors: ' . $route[1] );
}
wp_set_current_user( 1 );

// Plan.
$post  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Scan', 'post_content' => '<iframe src="https://www.youtube.com/embed/a"></iframe>' ) );
$start = $call( 'POST', '/scan/start' )->get_data();
liberonda_privacy_ok( home_url( '/' ) === $start['urls'][0] && in_array( get_permalink( $post ), $start['urls'], true ), 'home first, page with a frame included' );
liberonda_privacy_ok( count( $start['urls'] ) <= 30 && count( $start['urls'] ) === count( array_unique( $start['urls'] ) ), 'short list without repeats' );
liberonda_privacy_ok( ! function_exists( 'wc_get_page_permalink' ) || in_array( wc_get_page_permalink( 'checkout' ), $start['urls'], true ), 'checkout included' );
liberonda_privacy_ok( false !== strpos( $start['frames'][0], 'liberonda_privacy_scan=' . $start['token'] ), 'frame addresses' );
liberonda_privacy_eq( 'running', $call( 'GET', '/scan' )->get_data()['status'], 'status' );

// Page read by the server.
$html = Liberonda_Privacy_Blocker::rewrite( '<html><head><link rel="stylesheet" href="https://fonts.googleapis.com/css?family=A"><style>@import "https://use.typekit.net/a.css";</style></head><body><script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script><script>fbq("init","1")</script><script src="https://cdn.unknown.example/a.js?x=1"></script><img src="https://pics.unknown.example/1.jpg"><iframe src="https://player.vimeo.com/video/1"></iframe></body></html>' );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $html ) {
	return 0 === strpos( $url, home_url() ) ? array( 'headers' => array(), 'body' => $html, 'response' => array( 'code' => false !== strpos( $url, 'missing' ) ? 404 : 200, 'message' => '' ), 'cookies' => array( new WP_Http_Cookie( array( 'name' => 'PHPSESSID', 'value' => 'x' ) ) ), 'filename' => '' ) : $pre;
}, 10, 3 );
$r = $call( 'POST', '/scan/url', array( 'url' => home_url( '/x/' ) ) )->get_data();
liberonda_privacy_ok( $r['read'] && $r['found'] >= 7, 'page is read' );
foreach ( array( 'google-fonts', 'google-analytics', 'meta-pixel', 'vimeo', 'adobe-fonts' ) as $slug ) {
	liberonda_privacy_ok( isset( Liberonda_Privacy_Services::active()[ $slug ] ), "$slug is switched on although its element is blocked" );
}
$u = $by( 'cdn.unknown.example' );
liberonda_privacy_ok( $u && 'new' === $u['status'] && array( home_url( '/x/' ) ) === $u['pages'], 'unknown host is listed with its page' );
liberonda_privacy_eq( false, $call( 'POST', '/scan/url', array( 'url' => home_url( '/missing/' ) ) )->get_data()['read'], 'missing page is not an error' );
liberonda_privacy_eq( 400, $call( 'POST', '/scan/url', array( 'url' => 'https://example.net/' ) )->get_status(), 'other sites are refused' );
liberonda_privacy_eq( 400, $call( 'POST', '/scan/ingest', array( 'url' => 'http://169.254.169.254/', 'items' => array() ) )->get_status(), 'other sites are refused in reports too' );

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
$call( 'POST', '/scan/ingest', array( 'url' => home_url( '/y/?liberonda_privacy_scan=abc' ), 'items' => $items ) );
liberonda_privacy_eq( 'google-analytics', $by( '_ga_ABC123' )['service'], 'cookie belongs to its service' );
liberonda_privacy_ok( isset( Liberonda_Privacy_Services::active()['hotjar'] ), 'service found by the browser' );
liberonda_privacy_ok( 'new' === $by( 'something_odd' )['status'] && 'localStorage' === $by( 'odd_key' )['type'], 'unknown names are listed' );
$f = $by( 'wpforms_field_group_payment' );
liberonda_privacy_ok( $f && 'new' === $f['status'] && 'WPForms' === $f['hint'] && '' === $f['category'], 'the service is named also when the category is not known' );
liberonda_privacy_ok( null === $by( 'wordpress_test_cookie' ), 'cookies of the administrator are left out' );
liberonda_privacy_eq( 2, count( $by( 'cdn.unknown.example' )['pages'] ), 'one row for a host, with all its pages' );
liberonda_privacy_ok( false === strpos( wp_json_encode( Liberonda_Privacy_Scanner::findings() ), 'script>' ) && false === strpos( wp_json_encode( Liberonda_Privacy_Scanner::findings() ), 'liberonda_privacy_scan=' ), 'values are cleaned' );

// Decisions.
$call( 'POST', '/scan/findings/' . $by( 'something_odd' )['id'], array( 'action' => 'ignore' ) );
liberonda_privacy_eq( 'ignored', $by( 'something_odd' )['status'], 'ignored' );
$call( 'POST', '/scan/findings/' . $by( 'cdn.unknown.example' )['id'], array( 'action' => 'assign', 'category' => 'analytics' ) );
$f = $by( 'cdn.unknown.example' );
liberonda_privacy_ok( 'resolved' === $f['status'] && 'analytics' === $f['category'] && $f['service'] === Liberonda_Privacy_Services::match_url( 'https://cdn.unknown.example/z.js' ), 'a new service is created and blocks the host' );
$call( 'POST', '/scan/findings/' . $by( 'odd_key' )['id'], array( 'action' => 'assign', 'service' => 'vimeo' ) );
liberonda_privacy_ok( in_array( 'odd_key', wp_list_pluck( Liberonda_Privacy_Services::get( 'vimeo' )['cookies'], 'name' ), true ), 'added to an existing service' );
liberonda_privacy_eq( 400, $call( 'POST', '/scan/findings/' . $f['id'], array( 'action' => 'assign' ) )->get_status(), 'incomplete decision' );
liberonda_privacy_eq( 404, $call( 'POST', '/scan/findings/99999999', array( 'action' => 'ignore' ) )->get_status(), 'unknown item' );
Liberonda_Privacy_Services::deactivate( 'hotjar' );
Liberonda_Privacy_Scanner::ingest( home_url( '/y/' ), $items );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Services::active()['hotjar'] ) && 'ignored' === $by( 'something_odd' )['status'], 'a new scan respects decisions' );

$end = $call( 'POST', '/scan/finish' )->get_data();
liberonda_privacy_ok( 'done' === $end['status'] && $end['last_scan'] && in_array( 'vimeo', $end['services'], true ) && $end['unknown'] >= 1, 'summary' );


/* ───────── Evidence ───────── */

$lines = array(
	'_ga_X=1; Max-Age=63072000; Path=/; HttpOnly; Secure'   => array( 63072000, false, true ),
	'gone=deleted; expires=Thu, 01 Jan 1970 00:00:00 GMT'    => array( 0, true, false ),
	'gone2=x; Expires=Wed, 01 Jan 2070 00:00:00 GMT; max-age=0' => array( 0, true, false ),
	'plain=1'                                               => array( 0, false, false ),
	'odd=1; Max-Age=abc'                                    => array( 0, false, false ),
);
foreach ( $lines as $line => $want ) {
	$c = Liberonda_Privacy_Set_Cookie::parse( $line );
	liberonda_privacy_eq( $want, array( $c['seconds'], $c['deleted'], $c['http_only'] ), $line );
}
liberonda_privacy_eq( null, Liberonda_Privacy_Set_Cookie::parse( 'nothing' ), 'a header without a pair is no cookie' );

$answer = null;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$answer ) {
	return is_callable( $answer ) ? $answer( $url, $args ) : $pre;
}, 20, 3 );
$page = function ( $cookies = array(), $code = 200, $extra = array() ) {
	return array( 'headers' => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array( 'set-cookie' => $cookies ) + $extra ), 'body' => '<html><head></head><body></body></html>', 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
};
$state = function () {
	return get_option( Liberonda_Privacy_Scanner::STATE );
};
$run = function ( $items = array(), $browser = true ) use ( $call, $wpdb, $table ) {
	// As if the scan before had been some time ago.
	$wpdb->query( "UPDATE $table SET last_seen = last_seen - INTERVAL 1 MINUTE" );
	// The largest size: with the others, a site with many kinds of pages is never read completely.
	foreach ( $call( 'POST', '/scan/start', array( 'size' => 'all' ) )->get_data()['urls'] as $url ) {
		$call( 'POST', '/scan/url', array( 'url' => $url ) );
		$call( 'POST', '/scan/ingest', array( 'url' => $url ) + ( $browser ? array( 'items' => $items ) : array() ) );
	}
	return $call( 'POST', '/scan/finish' )->get_data();
};
add_filter( 'liberonda_privacy_scan_urls', $two = function () {
	return array( home_url( '/' ), home_url( '/a/' ) );
} );
$answer = function () use ( $page ) {
	return $page( array( 'removed_by_site=x; Max-Age=0', 'lasting_thing=1; Max-Age=2592000; HttpOnly' ) );
};
$wpdb->query( "DELETE FROM $table" );
$end = $run( array( array( 'type' => 'cookie', 'value' => 'old_in_browser', 'aside' => true ), array( 'type' => 'cookie', 'value' => 'written_now', 'detail' => array( 'seconds' => 3600, 'by' => 'https://shop.example/a.js?x=1', 'evil' => '<b>' ) ) ) );
liberonda_privacy_eq( true, $end['complete'], 'a scan that read every page both ways is complete' );
liberonda_privacy_eq( null, $by( 'removed_by_site' ), 'a cookie the server deletes is not in use' );
$f = $by( 'lasting_thing' );
liberonda_privacy_ok( $f && 2592000 === $f['detail']->seconds && $f['detail']->http_only && 'anyone' === $f['detail']->who, 'lifetime, flag and audience are kept' );
liberonda_privacy_eq( 'aside', $by( 'old_in_browser' )['status'], 'what was already in the browser is set aside' );
liberonda_privacy_eq( array( 'seconds' => 3600, 'by' => 'https://shop.example/a.js' ), (array) $by( 'written_now' )['detail'], 'the browser says who wrote it' );
$call( 'POST', '/scan/findings/' . $by( 'old_in_browser' )['id'], array( 'action' => 'declare' ) );
liberonda_privacy_eq( 'new', $by( 'old_in_browser' )['status'], 'one click puts it among the things to sort' );

$answer = function ( $url ) use ( $page ) {
	return $page( array(), false !== strpos( $url, '/a/' ) ? 500 : 200 );
};
$run();
$run();
liberonda_privacy_eq( false, $end = $state()['complete'], 'a page that cannot be read makes the scan incomplete' );
$run( array(), false );
liberonda_privacy_eq( 'new', $by( 'lasting_thing' )['status'], 'and an incomplete scan forgets nothing' );
$answer = function ( $url ) use ( $page ) {
	return $page( array(), false !== strpos( $url, '/a/' ) ? 404 : 200 );
};
$run();
liberonda_privacy_eq( 'new', $by( 'lasting_thing' )['status'], 'one complete scan is not enough' );
$run();
liberonda_privacy_eq( 'gone', $by( 'lasting_thing' )['status'], 'two are, and a deleted page counts as read' );
$answer = function () use ( $page ) {
	return $page( array( 'lasting_thing=1' ) );
};
$run();
liberonda_privacy_eq( 'new', $by( 'lasting_thing' )['status'], 'it comes back when it is met again' );
$answer = function () use ( $page ) {
	return $page();
};
$run();
$run();
$call( 'POST', '/scan/findings/' . $by( 'lasting_thing' )['id'], array( 'action' => 'keep' ) );
$run();
$run();
liberonda_privacy_eq( 'kept', $by( 'lasting_thing' )['status'], 'the administrator can say that it is still in use' );
Liberonda_Privacy_Scanner::ingest( home_url( '/' ), array( array( 'type' => 'script', 'value' => 'https://static.criteo.net/js/ld/ld.js' ) ) );
liberonda_privacy_ok( isset( Liberonda_Privacy_Services::active()['criteo'] ), 'service found' );
$run();
$run();
$call( 'POST', '/scan/findings/' . $by( 'https://static.criteo.net/js/ld/ld.js' )['id'], array( 'action' => 'remove' ) );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Services::active()['criteo'] ) && ! Liberonda_Privacy_Services::get( 'criteo' )['decided'], 'a removed service is undecided, not switched off' );

/* Interrupted */

$first = $call( 'POST', '/scan/start', array( 'size' => 'normal' ) )->get_data()['urls'];
$call( 'POST', '/scan/url', array( 'url' => $first[0] ) );
$call( 'POST', '/scan/ingest', array( 'url' => $first[0], 'items' => array() ) );
liberonda_privacy_eq( 1, $call( 'GET', '/scan' )->get_data()['left'], 'the pages left are known' );
$again = $call( 'POST', '/scan/start', array( 'resume' => true ) )->get_data();
liberonda_privacy_eq( array( array( $first[1] ), 1 ), array( $again['urls'], $again['done'] ), 'a scan goes on where it stopped' );
$call( 'POST', '/scan/finish' );
liberonda_privacy_eq( 0, count( Liberonda_Privacy_Scanner::left() ), 'a finished scan has nothing left' );

/* Requests in the background */

$known = Liberonda_Privacy_Set_Cookie::parse( 'ajax_only=1; HttpOnly' );
$asked = array();
$answer = function ( $url, $args ) use ( $page, &$asked ) {
	$asked[] = array( $url, $args['cookies'] );
	return $page( false !== strpos( $url, 'public' ) ? array( 'ajax_public=1' ) : array() );
};
$call( 'POST', '/scan/start' );
Liberonda_Privacy_Scanner::note_cookies( array( $known ), home_url( '/' ), home_url( '/wp-json/x?members=1' ) );
Liberonda_Privacy_Scanner::note_cookies( array( array( 'name' => 'ajax_public' ) + $known, array( 'name' => 'ajax_dead', 'deleted' => true ) + $known ), home_url( '/' ), home_url( '/wp-json/x?public=1' ) );
$call( 'POST', '/scan/finish' );
liberonda_privacy_eq( 'member', $by( 'ajax_only' )['detail']->who, 'a cookie that only members get says so' );
liberonda_privacy_eq( 'anyone', $by( 'ajax_public' )['detail']->who, 'the same request without a login tells the others' );
liberonda_privacy_eq( null, $by( 'ajax_dead' ), 'deletions in the background do not count' );
liberonda_privacy_ok( $asked && ! array_filter( wp_list_pluck( $asked, 1 ) ), 'the server asks without cookies' );
liberonda_privacy_ok( false === strpos( implode( '', $wpdb->get_col( "SELECT detail FROM $table" ) ), 'request' ), 'the addresses of the requests are not kept' );
$answer = null;
remove_filter( 'liberonda_privacy_scan_urls', $two );

/* Short names */

Liberonda_Privacy_Scanner::ingest( home_url( '/' ), array( array( 'type' => 'cookie', 'value' => 'pid' ), array( 'type' => 'cookie', 'value' => 'g' ), array( 'type' => 'cookie', 'value' => '_ym_uid' ) ) );
liberonda_privacy_ok( $by( 'pid' ) && $by( 'g' ), 'short names are listed' );
liberonda_privacy_eq( array( false, false, true, true ), array_map( function ( $name ) {
	return Liberonda_Privacy_Scanner::is_proof( array( 'type' => 'cookie', 'value' => $name ) );
}, array( 'pid', 'g', '_ga', '_ym_uid' ) ), 'but switch no service on, because many vendors use them' );
liberonda_privacy_ok( isset( Liberonda_Privacy_Services::active()['yandex-metrica'] ), 'a long name does' );

/* Plan */

$plan = Liberonda_Privacy_Scan_Plan::build( 'normal' );
liberonda_privacy_ok( count( $plan['urls'] ) <= 100 && count( $plan['urls'] ) >= count( Liberonda_Privacy_Scan_Plan::build( 'quick' )['urls'] ), 'a larger scan reads more' );
$term = get_terms( array( 'taxonomy' => 'category', 'number' => 1, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC' ) );
liberonda_privacy_ok( ! $term || in_array( get_term_link( $term[0] ), $plan['urls'], true ), 'archives are in the plan' );
liberonda_privacy_ok( count( Liberonda_Privacy_Scan_Plan::build( 'all' )['urls'] ) >= count( $plan['urls'] ) - 20, 'the largest reads everything the site announces' );
wp_delete_post( $post, true );
// Proxies the site does not know about.
$real  = $_SERVER;
$proxy = function ( $set ) use ( $real ) {
	$_SERVER = array_merge( $real, $set );
	$out     = Liberonda_Privacy_Scanner::is_proxy_undeclared();
	$_SERVER = $real;
	return $out;
};
liberonda_privacy_ok( ! $proxy( array( 'REMOTE_ADDR' => '172.18.0.1' ) ), 'a private address alone is no proxy' );
liberonda_privacy_ok( $proxy( array( 'REMOTE_ADDR' => '10.0.0.4', 'HTTP_X_FORWARDED_FOR' => '93.184.216.34' ) ), 'a private address that forwards is' );
liberonda_privacy_ok( ! $proxy( array( 'REMOTE_ADDR' => '93.184.216.34', 'HTTP_X_FORWARDED_FOR' => '10.1.1.1' ) ), 'the proxy of a visitor is not ours' );
liberonda_privacy_ok( $proxy( array( 'REMOTE_ADDR' => '104.16.0.1', 'HTTP_CF_CONNECTING_IP' => '93.184.216.34' ) ), 'a shared proxy is' );
liberonda_privacy_ok( ! $proxy( array( 'REMOTE_ADDR' => '93.184.216.34', 'HTTP_CF_CONNECTING_IP' => '93.184.216.34' ) ), 'unless the server puts the address right' );
add_filter( 'liberonda_privacy_trust_proxy_headers', '__return_true' );
liberonda_privacy_ok( ! $proxy( array( 'REMOTE_ADDR' => '10.0.0.4', 'HTTP_X_FORWARDED_FOR' => '93.184.216.34' ) ), 'a declared proxy is fine' );
remove_filter( 'liberonda_privacy_trust_proxy_headers', '__return_true' );

liberonda_privacy_done();
