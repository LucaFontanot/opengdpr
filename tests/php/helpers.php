<?php
/** Minimal assertions for the WP-CLI tests. */

$GLOBALS['wpog_test'] = array( 'ok' => 0, 'failed' => 0 );

function wpog_ok( $cond, $msg ) {
	$GLOBALS['wpog_test'][ $cond ? 'ok' : 'failed' ]++;
	if ( ! $cond ) {
		echo "FAIL  $msg\n";
	}
}

function wpog_eq( $exp, $act, $msg ) {
	wpog_ok( $exp === $act, $exp === $act ? $msg : $msg . "\n      expected " . var_export( $exp, true ) . "\n      got      " . var_export( $act, true ) );
}

function wpog_done() {
	$t = $GLOBALS['wpog_test'];
	echo "{$t['ok']} passed, {$t['failed']} failed\n";
	exit( $t['failed'] ? 1 : 0 );
}
