<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/core-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wp_set_current_user( 1 );
wpog_sandbox( array( 'wpog_secret', 'wpog_general', 'wpog_design', 'wpog_migrated_v2', 'wpog_migrate_records', 'wpog_scripts' ) );

/* Only known groups can be reset: the signature key must survive */
$key    = get_option( 'wpog_secret' );
$delete = function ( $group ) {
	return rest_do_request( new WP_REST_Request( 'DELETE', "/wpog/v2/settings/$group" ) )->get_status();
};
wpog_eq( 404, $delete( 'secret' ), 'the key is not a group of settings' );
wpog_eq( $key, get_option( 'wpog_secret' ), 'and it is still there' );
wpog_eq( 200, $delete( 'general' ), 'a real group goes back to its defaults' );

/* Deleting version 1.x must not delete the data */
$make = function ( $folder, $main ) {
	$dir = WP_PLUGIN_DIR . '/' . $folder;
	wp_mkdir_p( $dir );
	file_put_contents( "$dir/uninstall.php", '<?php // test' );
	do_action( 'pre_uninstall_plugin', "$folder/$main", array() );
	$left = file_exists( "$dir/uninstall.php" );
	if ( $left ) {
		unlink( "$dir/uninstall.php" );
	}
	rmdir( $dir );
	return $left;
};
$name = 'wpog-test-' . wp_generate_password( 8, false );
wpog_eq( false, $make( $name, 'wp-opengdpr.php' ), 'the old version loses its uninstall file' );
wpog_eq( true, $make( $name, 'other.php' ), 'other plugins keep theirs' );

/* Deleting this version must not touch the data of a copy that is still active */
$active = array( 'copy/opengdpr.php' );
$list   = function () use ( &$active ) {
	return $active;
};
add_filter( 'pre_option_active_plugins', $list );
defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'opengdpr/opengdpr.php' );
require_once WPOG_PLUGIN_DIR . 'uninstall.php'; // The active copy makes it stop at once.
wpog_eq( true, wpog_in_use(), 'another copy is in use' );
$active = array( 'wp-opengdpr/wp-opengdpr.php' );
wpog_eq( true, wpog_in_use(), 'version 1 is in use' );
$active = array( 'opengdpr/opengdpr.php', 'other/other.php' );
wpog_eq( false, wpog_in_use(), 'the plugin being deleted does not count' );
remove_filter( 'pre_option_active_plugins', $list );

/* CSS needs its own right, which administrators of a network site do not have */
$post = function ( $css ) {
	$r = new WP_REST_Request( 'POST', '/wpog/v2/settings/design' );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( array( 'custom_css' => $css ) ) );
	rest_do_request( $r );
	return WPOG_Settings::get( 'design', 'custom_css' );
};
wpog_eq( '.a{color:red}', $post( '.a{color:red}' ), 'an administrator adds CSS' );
$deny = function ( $caps, $cap ) {
	return 'edit_css' === $cap ? array( 'do_not_allow' ) : $caps;
};
add_filter( 'map_meta_cap', $deny, 10, 2 );
wpog_eq( '.a{color:red}', $post( '.b{color:blue}' ), 'without the right it stays as it was' );
remove_filter( 'map_meta_cap', $deny, 10 );

/* The owner's code: off on a new site, and only for who may add code */
$call = function ( $method, $path, $body = null ) {
	$r = new WP_REST_Request( $method, '/wpog/v2' . $path );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	return rest_do_request( $r )->get_status();
};
$own    = function ( $code ) {
	return array( array( 'id' => 'snippet-t', 'name' => 'T', 'content' => $code, 'active' => 1 ) );
};
$import = function ( $on, $code ) use ( $call, $own ) {
	return $call( 'POST', '/import', array( 'plugin' => 'opengdpr', 'options' => array( 'wpog_general' => array( 'advanced' => $on ), 'wpog_scripts' => $own( $code ) ) ) );
};
$state  = function () {
	return array( WPOG_Scripts::enabled(), implode( wp_list_pluck( WPOG_Scripts::all(), 'content' ) ) );
};
$upgrade = function ( $general, $scripts ) {
	update_option( 'wpog_general', $general );
	update_option( 'wpog_scripts', $scripts );
	WPOG_Settings::flush();
	WPOG_Migrate::keep_scripts();
	return WPOG_Scripts::enabled();
};
$code = function ( $caps ) {
	unset( $caps['unfiltered_html'] );
	return $caps;
};
wpog_eq( false, $upgrade( array(), array() ), 'off by default, also after an upgrade without snippets' );
wpog_eq( 403, $call( 'PUT', '/scripts', array( 'items' => $own( 'a' ) ) ), 'off: nothing can be written' );
wpog_eq( array( false, '' ), $state(), 'and nothing was' );
wpog_eq( 200, $call( 'POST', '/settings/general', array( 'advanced' => 1 ) ), 'an administrator turns it on' );
wpog_eq( 200, $call( 'PUT', '/scripts', array( 'items' => $own( 'a' ) ) ), 'on: the snippet is saved' );
wpog_eq( array( true, 'a' ), $state(), 'and kept' );
add_filter( 'user_has_cap', $code );
$call( 'POST', '/settings/general', array( 'advanced' => 0 ) );
$call( 'DELETE', '/settings/general' );
$import( 0, 'b' );
wpog_eq( array( true, 'a' ), $state(), 'without the right it stays on' );
remove_filter( 'user_has_cap', $code );
$call( 'DELETE', '/settings/general' );
wpog_eq( array( false, 'a' ), $state(), 'the defaults turn it off and keep the snippets' );
add_filter( 'user_has_cap', $code );
$call( 'POST', '/settings/general', array( 'advanced' => 1 ) );
$call( 'DELETE', '/settings/general' );
$import( 1, 'b' );
wpog_eq( array( false, 'a' ), $state(), 'without the right it stays off and nothing is imported' );
remove_filter( 'user_has_cap', $code );
$import( 0, 'b' );
wpog_eq( array( false, 'b' ), $state(), 'an import that is off brings snippets that do not run' );
$import( 1, 'c' );
wpog_eq( array( true, 'c' ), $state(), 'with the right an import turns it on' );
wpog_eq( true, $upgrade( array( 'enabled' => 1 ), array( array( 'name' => 'old', 'content' => 'x', 'active' => 1 ) ) ), 'snippets of before go on running' );
wpog_eq( false, $upgrade( array( 'advanced' => 0 ), $own( 'x' ) ), 'who turned it off is not contradicted' );

/* The daily job comes back by itself */
$next = wp_next_scheduled( 'wpog_daily_event' );
wp_clear_scheduled_hook( 'wpog_daily_event' );
WPOG_Core::maybe_upgrade();
wpog_ok( wp_next_scheduled( 'wpog_daily_event' ), 'the daily job is scheduled again' );

/* Back from 1.x: the copy of the proofs starts again where it had stopped */
update_option( 'wpog_migrated_v2', 'x' );
update_option( WPOG_Migrate::COPY, array( 'form' => 7, 'shop' => 3, 'done' => 5 ) );
WPOG_Migrate::from_v1();
wpog_eq( array( 'form' => 7, 'shop' => 3, 'done' => 0 ), get_option( WPOG_Migrate::COPY ), 'only the new proofs are copied' );

/* More rows than one page */
global $wpdb;
$email = 'many-' . wp_generate_password( 6, false ) . '@example.test';
$who   = WPOG_Records::subject( $email );
$row   = $wpdb->prepare( "( 'test_many', 'consent', 'marketing', 'given', 'x', %s, '10.0.0.0', 'UA', '2026-01-01 00:00:00' )", $who );
$wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( item, kind, purpose, action, text, subject, ip, user_agent, created_at ) VALUES ', WPOG_Records::table() ) . implode( ',', array_fill( 0, 1200, $row ) ) );
wpog_eq( false, WPOG_Privacy_Tools::export_consents( $email, 1 )['done'], 'the export goes on' );
$last = WPOG_Privacy_Tools::export_consents( $email, 2 );
wpog_eq( array( 200, true ), array( count( $last['data'] ), $last['done'] ), 'to the last row' );
WPOG_Privacy_Tools::erase_consents( $email );
wpog_eq( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE subject = %s AND ( ip <> '' OR user_agent <> '' )", WPOG_Records::table(), $who ) ), 'erasure reaches every row' );
$wpdb->delete( WPOG_Records::table(), array( 'item' => 'test_many', 'subject' => $who ) );

/* The scan stays on this site */
$asked = array();
$serve = function ( $pre, $args, $url ) use ( &$asked ) {
	$asked[] = $url;
	return array( 'headers' => array( 'location' => 'http://127.0.0.9/secret' ), 'body' => '', 'response' => array( 'code' => 302, 'message' => '' ), 'cookies' => array(), 'filename' => null );
};
add_filter( 'pre_http_request', $serve, 10, 3 );
$host = wp_parse_url( home_url(), PHP_URL_HOST );
wpog_ok( is_wp_error( WPOG_Scanner::scan_url( "http://$host:6379/" ) ), 'no other ports' );
WPOG_Scanner::scan_url( home_url( '/' ) );
wpog_eq( array( home_url( '/' ) ), $asked, 'no redirect to other hosts' );
remove_filter( 'pre_http_request', $serve, 10 );

wpog_done();
