<?php
/** Purge of the page caches of other plugins. */

require __DIR__ . '/helpers.php';

$version = get_option( Liberonda_Privacy_Caches::VERSION, null );
$last    = get_option( Liberonda_Privacy_Caches::LAST, null );

$log = array();
add_filter( 'liberonda_privacy_caches', function ( $products ) use ( &$log ) {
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

$done = Liberonda_Privacy_Caches::purge();
liberonda_privacy_eq( array( 'good' ), $log, 'a cache that fails does not stop the ones after it' );
liberonda_privacy_eq( false, $done['broken']['ok'], 'the failure is reported' );
liberonda_privacy_ok( false !== strpos( $done['broken']['error'], 'disk full' ), 'with its message' );
liberonda_privacy_eq( false, $done['odd']['ok'], 'a failure while looking for the cache is reported too' );
liberonda_privacy_ok( ! isset( $done['absent'], $done['wrong'] ), 'caches not in use are left alone' );
liberonda_privacy_eq( true, $done['good']['ok'], 'the good one is reported as emptied' );
liberonda_privacy_eq( array( 'broken' => 'Broken', 'good' => 'Good' ), Liberonda_Privacy_Caches::active(), 'list of the caches in use' );
$l = Liberonda_Privacy_Caches::last();
liberonda_privacy_ok( abs( time() - $l['at'] ) < 5 && isset( $l['caches']['good'] ), 'the last purge is remembered' );

/* What asks for a purge */

$planned = function () {
	$is = has_action( 'shutdown', array( 'Liberonda_Privacy_Caches', 'purge' ) );
	remove_action( 'shutdown', array( 'Liberonda_Privacy_Caches', 'purge' ), 5 );
	return false !== $is;
};
$planned();
foreach ( array( 'liberonda_privacy_services_updated', 'liberonda_privacy_settings_updated', 'liberonda_privacy_document_published' ) as $hook ) {
	liberonda_privacy_ok( false !== has_action( $hook, array( 'Liberonda_Privacy_Caches', 'schedule_purge' ) ), "$hook empties the caches" );
}
Liberonda_Privacy_Blocker::schedule_purge();
liberonda_privacy_ok( $planned(), 'the old name still works' );

update_option( Liberonda_Privacy_Caches::VERSION, '0.9.0' );
Liberonda_Privacy_Caches::watch_version();
liberonda_privacy_ok( $planned(), 'a new version of the plugin empties the caches' );
liberonda_privacy_eq( LIBERONDA_PRIVACY_VERSION, get_option( Liberonda_Privacy_Caches::VERSION ), 'and is remembered' );
Liberonda_Privacy_Caches::watch_version();
liberonda_privacy_ok( ! $planned(), 'only once' );

/* The included list */

remove_all_filters( 'liberonda_privacy_caches' );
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
$done = Liberonda_Privacy_Caches::purge();
liberonda_privacy_eq( array( 'litespeed_purge_all', 'rt_nginx_helper_purge_all', 'cachify_flush_cache', 'swcfpc_purge_cache' ), $fired, 'each cache is called through its own hook' );
liberonda_privacy_eq( 1, $GLOBALS['cloudflareHooks']->calls, 'Cloudflare is asked once' );
$keys = array_keys( $done );
liberonda_privacy_eq( 'cloudflare', end( $keys ), 'and last' );

foreach ( array( Liberonda_Privacy_Caches::VERSION => $version, Liberonda_Privacy_Caches::LAST => $last ) as $name => $value ) {
	null === $value ? delete_option( $name ) : update_option( $name, $value );
}
liberonda_privacy_done();
