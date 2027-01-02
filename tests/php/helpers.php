<?php
/** Minimal assertions for the WP-CLI tests. */

$GLOBALS['liberonda_privacy_test'] = array( 'ok' => 0, 'failed' => 0 );

function liberonda_privacy_ok( $cond, $msg ) {
	$GLOBALS['liberonda_privacy_test'][ $cond ? 'ok' : 'failed' ]++;
	if ( ! $cond ) {
		echo "FAIL  $msg\n";
	}
}

function liberonda_privacy_eq( $exp, $act, $msg ) {
	liberonda_privacy_ok( $exp === $act, $exp === $act ? $msg : $msg . "\n      expected " . var_export( $exp, true ) . "\n      got      " . var_export( $act, true ) );
}

function liberonda_privacy_done() {
	$t = $GLOBALS['liberonda_privacy_test'];
	echo "{$t['ok']} passed, {$t['failed']} failed\n";
	exit( $t['failed'] ? 1 : 0 );
}
