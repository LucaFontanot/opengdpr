<?php
/** What a first visit really receives: rules of the evidence, seen from server and browser. */

require __DIR__ . '/helpers.php';
require __DIR__ . '/sandbox.php';

global $wpdb;
$table = Liberonda_Privacy_Scanner::table();
liberonda_privacy_own_table( $table );
liberonda_privacy_sandbox( array( 'liberonda_privacy_general', 'liberonda_privacy_services', 'liberonda_privacy_custom_services', Liberonda_Privacy_First_Visit::OPTION, Liberonda_Privacy_Caches::LAST ), array( 'liberonda_privacy_services', 'liberonda_privacy_custom_services', Liberonda_Privacy_First_Visit::OPTION ) );
wp_set_current_user( 1 );
Liberonda_Privacy_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode_advanced' => 0 ) );

$body    = '';
$old     = null;
$cookies = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$body, &$old, &$cookies ) {
	if ( 0 !== strpos( $url, home_url() ) ) {
		return new WP_Error( 'offline', 'No requests to others' );
	}
	$html = null !== $old && false === strpos( $url, 'liberonda_privacy_fresh' ) ? $old : $body;
	return array( 'headers' => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( array( 'set-cookie' => $cookies ) ), 'body' => $html, 'response' => array( 'code' => 200, 'message' => '' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
$check = function () {
	foreach ( Liberonda_Privacy_Checks::run()['items'] as $i ) {
		if ( 'first_visit' === $i['id'] ) {
			return $i;
		}
	}
};
$url  = home_url( '/' );
$gate = '<script id="lbp-gate">window.liberondaPrivacyGate={config:{}};' . "\n" . Liberonda_Privacy_Blocker::file( 'gate.min.js' ) . '</script><script>window.liberondaPrivacyConfig={};</script>';
$try  = function ( $html, $served = null, $set = array() ) use ( &$body, &$old, &$cookies, $url ) {
	list( $body, $old, $cookies ) = array( $html, $served, $set );
	Liberonda_Privacy_First_Visit::start();
	Liberonda_Privacy_First_Visit::read( $url );
	return Liberonda_Privacy_First_Visit::result();
};

liberonda_privacy_eq( array( 'never', 'info' ), array( Liberonda_Privacy_First_Visit::result()['state'], $check()['status'] ), 'without a trial nothing is said to be wrong' );

/* Server */

$clean = "<html><head>$gate</head><body><img src=\"/a.png\"><a href=\"https://www.youtube.com/\">x</a></body></html>";
$r     = $try( $clean );
liberonda_privacy_eq( array( 'ok', array(), array() ), array( $r['state'], $r['items'], $r['faults'] ), 'a clean page' );
liberonda_privacy_eq( 'ok', $check()['status'], 'the check is happy' );

$r = $try( str_replace( '</body>', '<script type="text/plain" data-lbp-url="https://www.googletagmanager.com/gtag/js"></script><script type="text/plain">fbq("init","1")</script></body>', $clean ) );
liberonda_privacy_eq( 'ok', $r['state'], 'what waits for the choice does not count' );

$r = $try( str_replace( '</body>', '<iframe src="https://www.youtube.com/embed/a"></iframe><img src="https://pics.unknown.example/1.jpg"></body>', $clean ), null, array( '_ga=1; Max-Age=100', 'gone=1; Max-Age=0', 'PHPSESSID=1' ) );
$level = wp_list_pluck( $r['items'], 'level', 'value' );
liberonda_privacy_eq( 'fail', $r['state'], 'a video that loads at once is a failure' );
liberonda_privacy_ok( 'fail' === $level['https://www.youtube.com/embed/a'] && 'fail' === $level['_ga'], 'known services and cookies fail' );
liberonda_privacy_eq( 'info', $level['pics.unknown.example'], 'an unknown host is only reported' );
liberonda_privacy_ok( ! isset( $level['gone'], $level['PHPSESSID'] ), 'deletions and necessary cookies do not count' );
$c = $check();
liberonda_privacy_ok( 'fail' === $c['status'] && false !== strpos( $c['why'], 'YouTube' ), 'the check names the service' );

$r = $try( str_replace( '</body>', '<img src="https://pics.unknown.example/1.jpg"></body>', $clean ) );
liberonda_privacy_eq( array( 'info', 'info' ), array( $r['state'], $check()['status'] ), 'unknown things alone are never a failure' );

foreach ( array(
	'none'   => '<html><head></head><body></body></html>',
	'twice'  => "<html><head>$gate$gate</head></html>",
	'late'   => "<html><head><script src=\"/x.js\"></script>$gate</head></html>",
	'notice' => str_replace( 'window.liberondaPrivacyConfig', 'window.other', $clean ),
) as $fault => $html ) {
	$r = $try( $html );
	liberonda_privacy_eq( array( 'fail', $fault ), array( $r['state'], $r['faults'] ? $r['faults'][0]['fault'] : '' ), "our script: $fault" );
	liberonda_privacy_eq( 'fail', $check()['status'], "check: $fault" );
}
$r = $try( str_replace( '<script id="lbp-gate">', '<script id="lbp-gate" type="rocketlazyloadscript">', $clean ) );
liberonda_privacy_eq( 'late', $r['faults'][0]['fault'], 'a plugin that delays our script is noticed' );

$before = str_replace( trim( Liberonda_Privacy_Blocker::file( 'gate.min.js' ) ), '/* of last year */', $clean );
$r      = $try( $clean, $before );
liberonda_privacy_eq( 'stale', $r['state'], 'an old copy in the cache' );
$c = $check();
liberonda_privacy_ok( 'fail' === $c['status'] && 'fix' === $c['fix']['action'], 'with a button to empty the caches' );
$old = null;
Liberonda_Privacy_Checks::fix( 'first_visit' );
liberonda_privacy_eq( 'ok', $check()['status'], 'after which the page is read again' );
$r = $try( $before, $before );
liberonda_privacy_eq( 'ok', $r['state'], 'an optimiser that rewrites our script everywhere is not an old copy' );

/* Browser */

$see = function ( $report ) use ( $clean, $try, $url ) {
	$try( $clean );
	Liberonda_Privacy_First_Visit::report( $url, $report + array( 'mode' => 'first', 'notice' => array( 'expected' => true, 'ran' => true, 'shown' => true ) ) );
	return Liberonda_Privacy_First_Visit::result();
};
liberonda_privacy_eq( 'ok', $see( array( 'items' => array() ) )['state'], 'a quiet page' );
$r = $see( array(
	'items' => array( array( 'type' => 'cookie', 'value' => '_ga', 'at' => 4200, 'detail' => array( 'by' => 'https://shop.example/late.js?a' ) ), array( 'type' => 'bad' ), 'x' ),
	'after' => array( array( 'type' => 'request', 'value' => 'https://static.hotjar.com/c/x.js' ) ),
) );
liberonda_privacy_eq( array( array( 'first', 4 ), array( 'refused', 0 ) ), array_map( function ( $i ) {
	return array( $i['when'], $i['at'] );
}, $r['items'] ), 'before the choice and after the refusal are told apart' );
liberonda_privacy_eq( 'fail', $r['state'], 'both are failures' );
liberonda_privacy_eq( 'hidden', $see( array( 'items' => array(), 'notice' => array( 'expected' => true, 'ran' => true ) ) )['faults'][0]['fault'], 'a covered notice is noticed' );
liberonda_privacy_eq( 'missing', $see( array( 'items' => array(), 'notice' => array( 'expected' => true ) ) )['faults'][0]['fault'], 'a notice that never ran too' );
liberonda_privacy_eq( 'ok', $see( array( 'items' => array(), 'notice' => array( 'ran' => true ) ) )['state'], 'no notice where none is due' );
Liberonda_Privacy_Settings::update( 'general', array( 'consent_mode_advanced' => 1 ) );
liberonda_privacy_eq( 'ok', $see( array( 'items' => array( array( 'type' => 'script', 'value' => 'https://www.googletagmanager.com/gtag/js?id=G-1' ) ) ) )['state'], 'the advanced mode of Google has a check of its own' );
Liberonda_Privacy_Settings::update( 'general', array( 'consent_mode_advanced' => 0 ) );

$e       = get_option( Liberonda_Privacy_First_Visit::OPTION );
$e['at'] = time() - 40 * DAY_IN_SECONDS;
update_option( Liberonda_Privacy_First_Visit::OPTION, $e );
liberonda_privacy_eq( array( 'old', 'info' ), array( Liberonda_Privacy_First_Visit::result()['state'], $check()['status'] ), 'old evidence says nothing' );
Liberonda_Privacy_Settings::update( 'general', array( 'blocking' => 0 ) );
liberonda_privacy_eq( null, $check(), 'with blocking off another check speaks' );

/* Routes */

$call = function ( $method, $path, $params = array() ) {
	$q = new WP_REST_Request( $method, '/liberonda-privacy/v1' . $path );
	$q->set_body_params( $params );
	return rest_do_request( $q );
};
$pages = $call( 'POST', '/first-visit/start' )->get_data()['pages'];
liberonda_privacy_ok( home_url( '/' ) === $pages[0]['url'] && count( $pages ) <= 4 && false !== strpos( $pages[0]['refused']['src'], 'liberonda_privacy_first=refused-' ), 'a few pages, home first' );
liberonda_privacy_eq( 400, $call( 'POST', '/first-visit/server', array( 'url' => 'https://example.net/' ) )->get_status(), 'other sites are refused' );
liberonda_privacy_eq( 400, $call( 'POST', '/first-visit/browser', array( 'url' => 'https://example.net/', 'report' => array( 'items' => array() ) ) )->get_status(), 'in reports too' );
wp_set_current_user( 0 );
liberonda_privacy_eq( 401, $call( 'GET', '/first-visit' )->get_status(), 'closed to visitors' );

liberonda_privacy_done();
