<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/cookies-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

global $wpdb;
liberonda_privacy_sandbox( array( Liberonda_Privacy_Cookie_Database::OPTION_LAST_FETCH ) );
add_filter( 'pre_transient_liberonda_privacy_cookie_db_failed', function () {
	return 0;
} );

// A table of its own: the other suites use the real one at the same time.
$prefix       = $wpdb->prefix;
$wpdb->prefix = $prefix . 'cookietest_';
$table        = Liberonda_Privacy_Cookie_Database::table_name();
Liberonda_Privacy_Cookie_Database::install();

$calls  = 0;
$answer = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$calls, &$answer ) {
	if ( Liberonda_Privacy_Cookie_Database::SOURCE_URL !== $url ) {
		return $pre;
	}
	$calls++;
	return is_wp_error( $answer ) ? $answer : array( 'headers' => array(), 'body' => wp_json_encode( $answer ), 'response' => array( 'code' => 200, 'message' => '' ), 'cookies' => array(), 'filename' => '' );
}, 10, 3 );
$count = function () use ( $table ) {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
};

// The included list.
$file = json_decode( file_get_contents( Liberonda_Privacy_Cookie_Database::FILE ), true );
$all  = array_merge( ...array_values( $file['cookies'] ) );
$ids  = array_column( $all, 'id' );
liberonda_privacy_ok( count( $all ) > 2500 && count( $ids ) === count( array_unique( $ids ) ), 'the file is complete, every id once' );
liberonda_privacy_ok( max( array_map( 'strlen', $ids ) ) <= 40, 'every id fits in the table' );
liberonda_privacy_ok( strtotime( $file['date'] ) > 0 && strtotime( $file['date'] ) <= time() + DAY_IN_SECONDS, 'the file has a date' );
liberonda_privacy_eq( array(), array_values( array_diff( array_unique( array_map( 'strtolower', array_column( $all, 'category' ) ) ), array_keys( Liberonda_Privacy_Cookie_Database::CATEGORY ), array( 'marketing' ) ) ), 'every category is known' );

// Installation. This option is the real one, because the sandbox hides whether a change was saved.
delete_option( Liberonda_Privacy_Cookie_Database::OPTION_LOADED );
Liberonda_Privacy_Cookie_Database::maybe_load();
liberonda_privacy_eq( count( $all ), $count(), 'installing loads every cookie' );
liberonda_privacy_eq( 0, $calls, 'without the network' );
liberonda_privacy_eq( strtotime( $file['date'] . ' UTC' ), get_option( Liberonda_Privacy_Cookie_Database::OPTION_LAST_FETCH ), 'the list is as old as the file' );
liberonda_privacy_eq( LIBERONDA_PRIVACY_VERSION, get_option( Liberonda_Privacy_Cookie_Database::OPTION_LOADED ), 'the version is remembered' );

// Reading.
liberonda_privacy_eq( 'necessary', Liberonda_Privacy_Cookie_Database::lookup( 'CookieConsent' )->category, 'a cookie of the Open Cookie Database' );
$extra = Liberonda_Privacy_Cookie_Database::lookup( 'arcki2_ddp2' );
liberonda_privacy_ok( $extra && 0 === strpos( $extra->source_id, Liberonda_Privacy_Cookie_Database::EXTRA ) && 'marketing' === $extra->category, 'a cookie of another list' );
$bare = Liberonda_Privacy_Cookie_Database::lookup( 'wpforms_field_group_payment' );
liberonda_privacy_ok( $bare && 'WPForms' === $bare->platform && '' === $bare->category && '' === $bare->description, 'a cookie of which only the service is known' );
liberonda_privacy_eq( 'SSPR_', Liberonda_Privacy_Cookie_Database::lookup( 'SSPR_12' )->cookie_name, 'an asterisk in the name counts' );
liberonda_privacy_eq( '', Liberonda_Privacy_Cookie_Database::lookup( 'firebase:host:x' )->category, 'an unknown category stays unknown' );
liberonda_privacy_eq( null, Liberonda_Privacy_Cookie_Database::lookup( 'something_odd' ), 'unknown name' );

// Once for each version.
$wpdb->query( "DELETE FROM $table WHERE cookie_name = 'CookieConsent'" );
Liberonda_Privacy_Cookie_Database::maybe_load();
liberonda_privacy_eq( null, Liberonda_Privacy_Cookie_Database::lookup( 'CookieConsent' ), 'the same version does not load again' );
update_option( Liberonda_Privacy_Cookie_Database::OPTION_LOADED, '1.9.9' );
Liberonda_Privacy_Cookie_Database::maybe_load();
liberonda_privacy_eq( count( $all ), $count(), 'an update of the plugin loads the file again' );

// News.
update_option( Liberonda_Privacy_Cookie_Database::OPTION_LAST_FETCH, time() );
liberonda_privacy_eq( 0, Liberonda_Privacy_Cookie_Database::refresh_if_old(), 'a recent list' );
liberonda_privacy_eq( 0, $calls, 'is not looked up' );
$same   = $file['cookies']['Cookiebot'][0];
$answer = array(
	'Cookiebot' => array( $same ),
	'New'       => array( array( 'id' => 'test-new', 'category' => 'Necessary', 'cookie' => 'liberonda_privacy_new_', 'description' => 'New', 'wildcardMatch' => '1' ), 'text' ),
	'Adform'    => array( array( 'id' => 'test-twice', 'category' => 'Analytics', 'cookie' => 'arcki2_ddp2' ) ),
);
update_option( Liberonda_Privacy_Cookie_Database::OPTION_LAST_FETCH, time() - 91 * DAY_IN_SECONDS );
liberonda_privacy_eq( 2, Liberonda_Privacy_Cookie_Database::refresh_if_old(), 'an old list takes only what is new' );
liberonda_privacy_eq( count( $all ) + 2, $count(), 'and loses nothing' );
liberonda_privacy_eq( 'necessary', Liberonda_Privacy_Cookie_Database::lookup( 'liberonda_privacy_new_1' )->category, 'a new cookie' );
liberonda_privacy_eq( 'test-twice', Liberonda_Privacy_Cookie_Database::lookup( 'arcki2_ddp2' )->source_id, 'the Open Cookie Database goes first' );
liberonda_privacy_ok( time() - get_option( Liberonda_Privacy_Cookie_Database::OPTION_LAST_FETCH ) < 60, 'the date is updated' );
$same['description'] = 'Changed';
$answer              = array( 'Cookiebot' => array( $same ) );
liberonda_privacy_ok( Liberonda_Privacy_Cookie_Database::refresh() > 0 && 'Changed' === Liberonda_Privacy_Cookie_Database::lookup( $same['cookie'] )->description, 'a changed description' );
liberonda_privacy_eq( 0, Liberonda_Privacy_Cookie_Database::refresh(), 'nothing new' );

// Failures.
foreach ( array( array(), array( 'message' => 'x' ), new WP_Error( 'x', 'x' ) ) as $answer ) {
	liberonda_privacy_ok( is_wp_error( Liberonda_Privacy_Cookie_Database::refresh() ), 'a wrong answer is an error' );
}
liberonda_privacy_eq( count( $all ) + 2, $count(), 'and leaves the list alone' );
$wpdb->query( "DELETE FROM $table" );
update_option( Liberonda_Privacy_Cookie_Database::OPTION_LAST_FETCH, time() );
$calls = 0;
Liberonda_Privacy_Cookie_Database::refresh_if_old();
liberonda_privacy_ok( count( $all ) === $count() && 0 === $calls, 'an empty table is filled from the file' );

$wpdb->query( "DROP TABLE $table" );
$wpdb->prefix = $prefix;
liberonda_privacy_done();
