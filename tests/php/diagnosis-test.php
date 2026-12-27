<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/diagnosis-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

global $wpdb;
wp_set_current_user( 1 );
switch_to_locale( 'en_US' );
wpog_sandbox( array( 'wpog_general', 'wpog_services', 'wpog_custom_services', 'wpog_setup', 'wpog_scan_state', WPOG_Scan_Weekly::STATE, WPOG_Server_Cookies::NOTES, WPOG_First_Visit::OPTION ), array( 'wpog_services', 'wpog_custom_services', WPOG_Scan_Weekly::STATE, WPOG_Server_Cookies::NOTES, WPOG_First_Visit::OPTION ) );
WPOG_Services::flush();
WPOG_Settings::flush();

/* Weekly scan */

$table = WPOG_Scanner::table();
wpog_ok( wpog_own_table( $table ), 'the list of the site is left alone' );
$sent = array();
add_filter( 'pre_wp_mail', function ( $no, $mail ) use ( &$sent ) {
	$sent[] = $mail;
	return true;
}, 10, 2 );
$pages = array();
for ( $i = 0; $i < 12; $i++ ) {
	$pages[] = home_url( "/weekly-$i/" );
}
add_filter( 'wpog_scan_urls', $plan = function () use ( &$pages ) {
	return $pages;
} );
$body = '';
$code = 200;
$hits = 0;
add_filter( 'pre_http_request', function () use ( &$body, &$code, &$hits ) {
	$hits++;
	return $code ? array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null ) : new WP_Error( 'x', 'x' );
} );
$due  = function () {
	return wp_next_scheduled( WPOG_Scan_Weekly::STEP );
};
$week = function () use ( $due ) {
	$s = WPOG_Scan_Weekly::state();
	update_option( WPOG_Scan_Weekly::STATE, array( 'at' => 1 ) + $s );
	WPOG_Scan_Weekly::maybe_start();
	WPOG_Scan_Weekly::stop();
	WPOG_Scan_Weekly::step();
	$again = $due();
	WPOG_Scan_Weekly::stop();
	WPOG_Scan_Weekly::step();
	return $again;
};
$was = $due();
WPOG_Settings::update( 'setup', array( 'last_scan' => '' ) );
WPOG_Scan_Weekly::maybe_start();
wpog_ok( ! WPOG_Scan_Weekly::state()['at'], 'nothing before a person has scanned' );
WPOG_Settings::update( 'setup', array( 'last_scan' => '2026-01-01T00:00:00+00:00' ) );
WPOG_Settings::update( 'general', array( 'scan_weekly' => 0 ) );
WPOG_Scan_Weekly::maybe_start();
wpog_ok( ! WPOG_Scan_Weekly::state()['at'], 'nor when it is switched off' );
WPOG_Settings::update( 'general', array( 'scan_weekly' => 1 ) );

wpog_ok( $week(), 'twelve pages need a second round' );
wpog_eq( array( 12, 0, array() ), array( $hits, count( $sent ), WPOG_Scan_Weekly::state()['left'] ), 'pages without news send no message' );
WPOG_Scan_Weekly::maybe_start();
wpog_ok( ! $due(), 'and the next look is a week later' );

$body = '<img src="https://pics.unknown.example/a.png"><iframe src="https://www.youtube.com/embed/a"></iframe>';
$week();
wpog_eq( 1, count( $sent ), 'news send one message' );
wpog_ok( false !== strpos( $sent[0]['message'], 'pics.unknown.example' ) && false !== strpos( $sent[0]['message'], 'YouTube' ), 'which names the host and the service' );
$week();
wpog_eq( 1, count( $sent ), 'each item is told once' );
$body = '';
$week();
wpog_eq( array( 1, 'new' ), array( count( $sent ), $wpdb->get_var( "SELECT status FROM $table WHERE value = 'pics.unknown.example'" ) ), 'what is not met any more is left alone' );
WPOG_Services::activate( 'vimeo', 'page' );
$week();
wpog_ok( 2 === count( $sent ) && false !== strpos( $sent[1]['message'], 'Vimeo' ), 'a service that a visitor met is told too' );
$code = 0;
$body = '<img src="https://other.unknown.example/a.png">';
$week();
wpog_eq( 2, count( $sent ), 'a server that cannot open its pages says nothing' );
remove_filter( 'wpog_scan_urls', $plan );
if ( $was ) {
	wp_schedule_single_event( $was, WPOG_Scan_Weekly::STEP );
}

/* Cookies of the server */

update_option( 'wpog_services', array() );
WPOG_Services::flush();
WPOG_Services::activate( 'google-analytics' );
WPOG_Services::activate( 'recaptcha' );
$sort = function ( $lines, $fresh = false ) {
	return array_keys( WPOG_Server_Cookies::sort( (array) $lines, $fresh )['dropped'] );
};
$wild = 'Expires=Thu, 01 Jan 1970 00:00:01 GMT';
wpog_eq( array( '_ga', '_ga_ABC' ), $sort( array( '_ga=1; Max-Age=100', '_ga_ABC=1' ) ), 'cookies of a service in use wait, names with a variable part too' );
wpog_eq( array(), $sort( array( '_ga=; Max-Age=0', "_ga=x; $wild" ) ), 'a deletion passes' );
wpog_eq( array(), $sort( array( 'unknown=1', '_fbp=1', 'wordpress_logged_in_x=1', 'PHPSESSID=1', 'woocommerce_cart_hash=1', 'wp_woocommerce_session_x=1', 'wpog_consent=1', '__cf_bm=1', '_GRECAPTCHA=1' ) ), 'unknown names, services not in use, logins, carts and protection pass' );
wpog_eq( array( 'a=1; Path=/', 'b=2' ), WPOG_Server_Cookies::sort( array( 'a=1; Path=/', '_ga=1', 'b=2' ), false )['kept'], 'the others leave as they are' );
$_COOKIE[ WPOG_Consent::cookie_name() ] = wp_slash( WPOG_Consent::pack( array( 'id' => wp_generate_uuid4(), 'date' => gmdate( 'Y-m-d\TH:i:s.000\Z' ), 'version' => (string) WPOG_Settings::get( 'general', 'policy_version' ), 'categories' => array( 'necessary' => true, 'functional' => true, 'analytics' => true, 'marketing' => true ), 'services' => array( 'google-analytics' => true ), 'action' => 'accept_all' ) ) );
wpog_ok( WPOG_Consent::allowed( 'google-analytics' ), 'the visitor of this test has allowed it' );
wpog_eq( array(), $sort( '_ga=1', true ), 'then it passes in an answer that no cache keeps' );
wpog_eq( array( '_ga' ), $sort( '_ga=1' ), 'and not in one that a cache may give to others' );
unset( $_COOKIE[ WPOG_Consent::cookie_name() ] );

/* Notices shown */

$stats = WPOG_Notice_Stats::table();
wpog_own_table( $stats );
WPOG_Settings::update( 'general', array( 'count_notices' => 1 ) );
$seen = function ( $body ) {
	$r = new WP_REST_Request( 'POST', '/wpog/v2/seen' );
	$r->set_body( $body );
	return rest_do_request( $r )->get_status();
};
wpog_eq( array( 204, 204, 204, 204 ), array( $seen( 'visit' ), $seen( 'visit' ), $seen( 'page' ), $seen( '<script>' ) ), 'the answer is always the same' );
$s = WPOG_Notice_Stats::summary();
wpog_eq( array( 3, 2, false ), array( $s['shown'], $s['visits'], $s['enough'] ), 'known events are counted, few say nothing' );
wpog_eq( array( 'day', 'event', 'n' ), $wpdb->get_col( "SHOW COLUMNS FROM $stats" ), 'nothing about people is stored' );
wpog_ok( isset( WPOG_Notice_Stats::config( array() )['count'] ) && ! isset( WPOG_Notice_Stats::config( array(), true )['count'] ), 'the preview does not count' );
WPOG_Settings::update( 'general', array( 'count_notices' => 0 ) );
$seen( 'visit' );
wpog_ok( 3 === WPOG_Notice_Stats::summary()['shown'] && ! isset( WPOG_Notice_Stats::config( array() )['count'] ), 'switched off, nothing is counted' );
$wpdb->query( "INSERT INTO $stats VALUES ( '2020-01-01', 'visit', 5 )" );
WPOG_Notice_Stats::purge_old();
wpog_eq( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM $stats WHERE day = '2020-01-01'" ), 'old days are deleted' );

/* Roles without the notice */

WPOG_Settings::update( 'general', array( 'hidden_roles' => array( 'administrator' ) ) );
wpog_eq( array( false, true ), array( WPOG_Public::config()['auto'], WPOG_Public::config( true )['auto'] ), 'the notice does not open for the chosen role, the preview does' );
wp_set_current_user( 0 );
wpog_eq( true, WPOG_Public::config()['auto'], 'visitors are asked' );
wp_set_current_user( 1 );
WPOG_Settings::update( 'general', array( 'hidden_roles' => array() ) );

/* Evidence */

WPOG_Public::config();
$notice = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . WPOG_Notices::table_name() );
WPOG_Logger::log( array( 'id' => 'evidence-test', 'categories' => array( 'necessary' => true ), 'services' => array(), 'action' => 'reject_all', 'version' => '1.0' ), array( 'notice' => $notice, 'method' => 'refuse' ) );
$file = WPOG_Evidence::build( current_time( 'Y-m-d' ), '' );
$wpdb->delete( WPOG_Logger::table_name(), array( 'consent_id' => 'evidence-test' ) );
if ( is_wp_error( $file ) ) {
	wpog_ok( ! class_exists( 'ZipArchive' ), 'without the extension the owner is told: ' . $file->get_error_message() );
} else {
	$zip = new ZipArchive();
	$zip->open( $file );
	$sums = $zip->getFromName( 'SHA256SUMS.txt' );
	wpog_ok( false !== strpos( $zip->getFromName( 'cookie-choices.csv' ), 'evidence-test' ), 'the choice is in the list' );
	$bad = 0;
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$name = $zip->getNameIndex( $i );
		$bad += 'SHA256SUMS.txt' !== $name && false === strpos( $sums, hash( 'sha256', $zip->getFromIndex( $i ) ) . '  ' . $name ) ? 1 : 0;
	}
	wpog_eq( 0, $bad, 'every file has its fingerprint' );
	$page = $notice ? (string) $zip->getFromName( "notices/$notice.html" ) : '';
	wpog_ok( ! $notice || ( false !== strpos( $page, '<h1>' ) && false === strpos( $page, '{purposes}' ) ), 'the notice can be read' );
	wpog_ok( is_array( json_decode( $zip->getFromName( 'today.json' ), true )['services'] ), 'the services of today are there' );
	$zip->close();
	unlink( $file );
}

/* Site Health and report */

$tests = apply_filters( 'site_status_tests', array( 'direct' => array(), 'async' => array() ) );
wpog_ok( is_callable( $tests['direct']['opengdpr']['test'] ), 'Site Health has our test' );
wpog_ok( in_array( WPOG_Site_Health::summary()['status'], array( 'good', 'critical' ), true ), 'it answers' );
$text = WPOG_Site_Health::text();
wpog_ok( false !== strpos( $text, 'wpog_consent_log=' ) && false === strpos( $text, 'MISSING' ), 'the report counts the rows' );
wpog_ok( ! preg_match( '/[^\s@]+@[^\s@]+\.[a-z]+/i', $text ) && false === strpos( $text, home_url() ) && false === strpos( $text, WPOG_Secret::class ), 'and has no address of a person or of the site' );
wpog_eq( array(), WPOG_Site_Health::missing_tables(), 'no table is missing' );

$found = function ( $id ) {
	$row = wp_list_filter( WPOG_Checks::run()['items'], array( 'id' => $id ) );
	return $row ? current( $row )['status'] : '';
};
wpog_eq( array( '', '', '' ), array( $found( 'tables' ), $found( 'cron' ), $found( 'cache_plugin' ) ), 'nothing to say when all is well' );
add_filter( 'query', $hide = function ( $sql ) {
	return 0 === strpos( $sql, 'SHOW TABLES LIKE' ) && false !== strpos( $sql, 'records' ) ? "SHOW TABLES LIKE 'none'" : $sql;
} );
wpog_eq( 'fail', $found( 'tables' ), 'a missing table is a fault' );
remove_filter( 'query', $hide );
add_filter( 'pre_get_scheduled_event', $late = function ( $pre, $hook ) {
	return 'wpog_daily_event' === $hook ? (object) array( 'hook' => $hook, 'timestamp' => time() - 3 * DAY_IN_SECONDS, 'schedule' => 'daily', 'args' => array(), 'interval' => DAY_IN_SECONDS ) : $pre;
}, 10, 2 );
wpog_eq( 'warn', $found( 'cron' ), 'maintenance that is three days late is noticed' );
remove_filter( 'pre_get_scheduled_event', $late );
add_filter( 'pre_option_' . WPOG_Caches::LAST, $stuck = function () {
	return array( 'at' => time(), 'caches' => array( array( 'name' => 'A cache', 'ok' => false ) ) );
}, 99 );
wpog_eq( 'warn', $found( 'cache_plugin' ), 'a cache that was not emptied is noticed' );
remove_filter( 'pre_option_' . WPOG_Caches::LAST, $stuck, 99 );
wpog_done();
