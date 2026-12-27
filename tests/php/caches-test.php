<?php
/** Purge of the page caches of other plugins. */

require __DIR__ . '/helpers.php';

$version = get_option( WPOG_Caches::VERSION, null );
$last    = get_option( WPOG_Caches::LAST, null );

$log = array();
add_filter( 'wpog_caches', function ( $products ) use ( &$log ) {
	$yes    = '__return_true';
	$broken = function () {
		throw new Error( 'disk full' );
	};
	return array(
		'broken' => array( 'name' => 'Broken', 'active' => $yes, 'purge' => $broken ),
		'odd'    => array( 'name' => 'Odd', 'active' => $broken, 'purge' => $yes ),
		'absent' => array( 'name' => 'Absent', 'active' => '__return_false', 'purge' => $broken ),
		'wrong'  => array( 'name' => 'No way to empty it', 'active' => $yes ),
		'good'   => array(
			'name'   => 'Good',
			'active' => $yes,
			'purge'  => function () use ( &$log ) {
				$log[] = 'good';
			},
		),
	);
}, 5 );

$done = WPOG_Caches::purge();
wpog_eq( array( 'good' ), $log, 'a cache that fails does not stop the ones after it' );
wpog_eq( false, $done['broken']['ok'], 'the failure is reported' );
wpog_ok( false !== strpos( $done['broken']['error'], 'disk full' ), 'with its message' );
wpog_eq( false, $done['odd']['ok'], 'a failure while looking for the cache is reported too' );
wpog_ok( ! isset( $done['absent'], $done['wrong'] ), 'caches not in use are left alone' );
wpog_eq( true, $done['good']['ok'], 'the good one is reported as emptied' );
wpog_eq( array( 'broken' => 'Broken', 'good' => 'Good' ), WPOG_Caches::active(), 'list of the caches in use' );
$l = WPOG_Caches::last();
wpog_ok( abs( time() - $l['at'] ) < 5 && isset( $l['caches']['good'] ), 'the last purge is remembered' );

/* What asks for a purge */

$planned = function () {
	$is = has_action( 'shutdown', array( 'WPOG_Caches', 'purge' ) );
	remove_action( 'shutdown', array( 'WPOG_Caches', 'purge' ), 5 );
	return false !== $is;
};
$planned();
foreach ( array( 'wpog_services_updated', 'wpog_settings_updated', 'wpog_document_published' ) as $hook ) {
	wpog_ok( false !== has_action( $hook, array( 'WPOG_Caches', 'schedule_purge' ) ), "$hook empties the caches" );
}
WPOG_Blocker::schedule_purge();
wpog_ok( $planned(), 'the old name still works' );

update_option( WPOG_Caches::VERSION, '1.0.0' );
WPOG_Caches::watch_version();
wpog_ok( $planned(), 'a new version of the plugin empties the caches' );
wpog_eq( WPOG_VERSION, get_option( WPOG_Caches::VERSION ), 'and is remembered' );
WPOG_Caches::watch_version();
wpog_ok( ! $planned(), 'only once' );

/* The included list */

remove_all_filters( 'wpog_caches' );
$fired = array();
foreach ( array( 'rt_nginx_helper_purge_all', 'cachify_flush_cache', 'swcfpc_purge_cache', 'litespeed_purge_all' ) as $hook ) {
	add_action( $hook, function () use ( &$fired, $hook ) {
		$fired[] = $hook;
	} );
}
$GLOBALS['cloudflareHooks'] = new class() {
	public $calls = 0;
	public function purgeCacheEverything() {
		$this->calls++;
	}
};
$done = WPOG_Caches::purge();
wpog_eq( array( 'litespeed_purge_all', 'rt_nginx_helper_purge_all', 'cachify_flush_cache', 'swcfpc_purge_cache' ), $fired, 'each cache is called through its own hook' );
wpog_eq( 1, $GLOBALS['cloudflareHooks']->calls, 'Cloudflare is asked once' );
$keys = array_keys( $done );
wpog_eq( 'cloudflare', end( $keys ), 'and last' );

foreach ( array( WPOG_Caches::VERSION => $version, WPOG_Caches::LAST => $last ) as $name => $value ) {
	null === $value ? delete_option( $name ) : update_option( $name, $value );
}
wpog_done();
