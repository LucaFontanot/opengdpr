<?php
/** What a first visit really receives: rules of the evidence, seen from server and browser. */

require __DIR__ . '/helpers.php';
require __DIR__ . '/sandbox.php';

global $wpdb;
$table = WPOG_Scanner::table();
wpog_own_table( $table );
wpog_sandbox( array( 'wpog_general', 'wpog_services', 'wpog_custom_services', WPOG_First_Visit::OPTION, WPOG_Caches::LAST ), array( 'wpog_services', 'wpog_custom_services', WPOG_First_Visit::OPTION ) );
wp_set_current_user( 1 );
WPOG_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode_advanced' => 0 ) );

$body    = '';
$old     = null;
$cookies = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$body, &$old, &$cookies ) {
	if ( 0 !== strpos( $url, home_url() ) ) {
		return new WP_Error( 'offline', 'No requests to others' );
	}
	$html = null !== $old && false === strpos( $url, 'wpog_fresh' ) ? $old : $body;
	return array( 'headers' => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array( 'set-cookie' => $cookies ) ), 'body' => $html, 'response' => array( 'code' => 200, 'message' => '' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
$check = function () {
	foreach ( WPOG_Checks::run()['items'] as $i ) {
		if ( 'first_visit' === $i['id'] ) {
			return $i;
		}
	}
};
$url  = home_url( '/' );
$gate = '<script id="wpog-gate">window.WPOG_GATE={config:{}};' . "\n" . WPOG_Blocker::file( 'gate.min.js' ) . '</script><script>window.WPOG_CONFIG={};</script>';
$try  = function ( $html, $served = null, $set = array() ) use ( &$body, &$old, &$cookies, $url ) {
	list( $body, $old, $cookies ) = array( $html, $served, $set );
	WPOG_First_Visit::start();
	WPOG_First_Visit::read( $url );
	return WPOG_First_Visit::result();
};

wpog_eq( array( 'never', 'info' ), array( WPOG_First_Visit::result()['state'], $check()['status'] ), 'without a trial nothing is said to be wrong' );

/* Server */

$clean = "<html><head>$gate</head><body><img src=\"/a.png\"><a href=\"https://www.youtube.com/\">x</a></body></html>";
$r     = $try( $clean );
wpog_eq( array( 'ok', array(), array() ), array( $r['state'], $r['items'], $r['faults'] ), 'a clean page' );
wpog_eq( 'ok', $check()['status'], 'the check is happy' );

$r = $try( str_replace( '</body>', '<script type="text/plain" data-wpog-url="https://www.googletagmanager.com/gtag/js"></script><script type="text/plain">fbq("init","1")</script></body>', $clean ) );
wpog_eq( 'ok', $r['state'], 'what waits for the choice does not count' );

$r = $try( str_replace( '</body>', '<iframe src="https://www.youtube.com/embed/a"></iframe><img src="https://pics.unknown.example/1.jpg"></body>', $clean ), null, array( '_ga=1; Max-Age=100', 'gone=1; Max-Age=0', 'PHPSESSID=1' ) );
$level = wp_list_pluck( $r['items'], 'level', 'value' );
wpog_eq( 'fail', $r['state'], 'a video that loads at once is a failure' );
wpog_ok( 'fail' === $level['https://www.youtube.com/embed/a'] && 'fail' === $level['_ga'], 'known services and cookies fail' );
wpog_eq( 'info', $level['pics.unknown.example'], 'an unknown host is only reported' );
wpog_ok( ! isset( $level['gone'], $level['PHPSESSID'] ), 'deletions and necessary cookies do not count' );
$c = $check();
wpog_ok( 'fail' === $c['status'] && false !== strpos( $c['why'], 'YouTube' ), 'the check names the service' );

$r = $try( str_replace( '</body>', '<img src="https://pics.unknown.example/1.jpg"></body>', $clean ) );
wpog_eq( array( 'info', 'info' ), array( $r['state'], $check()['status'] ), 'unknown things alone are never a failure' );

foreach ( array(
	'none'   => '<html><head></head><body></body></html>',
	'twice'  => "<html><head>$gate$gate</head></html>",
	'late'   => "<html><head><script src=\"/x.js\"></script>$gate</head></html>",
	'notice' => str_replace( 'window.WPOG_CONFIG', 'window.other', $clean ),
) as $fault => $html ) {
	$r = $try( $html );
	wpog_eq( array( 'fail', $fault ), array( $r['state'], $r['faults'] ? $r['faults'][0]['fault'] : '' ), "our script: $fault" );
	wpog_eq( 'fail', $check()['status'], "check: $fault" );
}
$r = $try( str_replace( '<script id="wpog-gate">', '<script id="wpog-gate" type="rocketlazyloadscript">', $clean ) );
wpog_eq( 'late', $r['faults'][0]['fault'], 'a plugin that delays our script is noticed' );

$before = str_replace( trim( WPOG_Blocker::file( 'gate.min.js' ) ), '/* of last year */', $clean );
$r      = $try( $clean, $before );
wpog_eq( 'stale', $r['state'], 'an old copy in the cache' );
$c = $check();
wpog_ok( 'fail' === $c['status'] && 'fix' === $c['fix']['action'], 'with a button to empty the caches' );
$old = null;
WPOG_Checks::fix( 'first_visit' );
wpog_eq( 'ok', $check()['status'], 'after which the page is read again' );
$r = $try( $before, $before );
wpog_eq( 'ok', $r['state'], 'an optimiser that rewrites our script everywhere is not an old copy' );

/* Browser */

$see = function ( $report ) use ( $clean, $try, $url ) {
	$try( $clean );
	WPOG_First_Visit::report( $url, $report + array( 'mode' => 'first', 'notice' => array( 'expected' => true, 'ran' => true, 'shown' => true ) ) );
	return WPOG_First_Visit::result();
};
wpog_eq( 'ok', $see( array( 'items' => array() ) )['state'], 'a quiet page' );
$r = $see( array(
	'items' => array( array( 'type' => 'cookie', 'value' => '_ga', 'at' => 4200, 'detail' => array( 'by' => 'https://shop.example/late.js?a' ) ), array( 'type' => 'bad' ), 'x' ),
	'after' => array( array( 'type' => 'request', 'value' => 'https://static.hotjar.com/c/x.js' ) ),
) );
wpog_eq( array( array( 'first', 4 ), array( 'refused', 0 ) ), array_map( function ( $i ) {
	return array( $i['when'], $i['at'] );
}, $r['items'] ), 'before the choice and after the refusal are told apart' );
wpog_eq( 'fail', $r['state'], 'both are failures' );
wpog_eq( 'hidden', $see( array( 'items' => array(), 'notice' => array( 'expected' => true, 'ran' => true ) ) )['faults'][0]['fault'], 'a covered notice is noticed' );
wpog_eq( 'missing', $see( array( 'items' => array(), 'notice' => array( 'expected' => true ) ) )['faults'][0]['fault'], 'a notice that never ran too' );
wpog_eq( 'ok', $see( array( 'items' => array(), 'notice' => array( 'ran' => true ) ) )['state'], 'no notice where none is due' );
WPOG_Settings::update( 'general', array( 'consent_mode_advanced' => 1 ) );
wpog_eq( 'ok', $see( array( 'items' => array( array( 'type' => 'script', 'value' => 'https://www.googletagmanager.com/gtag/js?id=G-1' ) ) ) )['state'], 'the advanced mode of Google has a check of its own' );
WPOG_Settings::update( 'general', array( 'consent_mode_advanced' => 0 ) );

$e       = get_option( WPOG_First_Visit::OPTION );
$e['at'] = time() - 40 * DAY_IN_SECONDS;
update_option( WPOG_First_Visit::OPTION, $e );
wpog_eq( array( 'old', 'info' ), array( WPOG_First_Visit::result()['state'], $check()['status'] ), 'old evidence says nothing' );
WPOG_Settings::update( 'general', array( 'blocking' => 0 ) );
wpog_eq( null, $check(), 'with blocking off another check speaks' );

/* Routes */

$call = function ( $method, $path, $params = array() ) {
	$q = new WP_REST_Request( $method, '/wpog/v2' . $path );
	$q->set_body_params( $params );
	return rest_do_request( $q );
};
$pages = $call( 'POST', '/first-visit/start' )->get_data()['pages'];
wpog_ok( home_url( '/' ) === $pages[0]['url'] && count( $pages ) <= 4 && false !== strpos( $pages[0]['refused']['src'], 'wpog_first=refused-' ), 'a few pages, home first' );
wpog_eq( 400, $call( 'POST', '/first-visit/server', array( 'url' => 'https://example.net/' ) )->get_status(), 'other sites are refused' );
wpog_eq( 400, $call( 'POST', '/first-visit/browser', array( 'url' => 'https://example.net/', 'report' => array( 'items' => array() ) ) )->get_status(), 'in reports too' );
wp_set_current_user( 0 );
wpog_eq( 401, $call( 'GET', '/first-visit' )->get_status(), 'closed to visitors' );

wpog_done();
