<?php
/**
 * Proofs recorded after the fact: a form accepted days after it was sent.
 * wp eval-file wp-content/plugins/opengdpr/tests/php/records-test.php
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/sandbox.php';

global $wpdb;
$table = WPOG_Records::table();
wpog_sandbox( array( WPOG_Consents::OPTION, WPOG_Consents::HISTORY, 'wpog_general' ) );
wpog_ok( wpog_own_table( WPOG_Requests::table() ), 'requests of its own' );

/* ---------- Upgrade from 2.2.0 ---------- */

// The table as 2.2.0 made it, seen only by this connection.
$wpdb->query( "CREATE TEMPORARY TABLE {$table}_t LIKE $table" );
$wpdb->query( "ALTER TABLE {$table}_t DROP COLUMN given_at" );
$wpdb->query( "ALTER TABLE {$table}_t RENAME TO $table" );
$columns = function () use ( $wpdb, $table ) {
	return $wpdb->get_col( "DESCRIBE $table" );
};
wpog_ok( ! in_array( 'given_at', $columns(), true ), 'the table of 2.2.0' );

$item  = function ( $id, $more = array() ) {
	return WPOG_Consents::sanitize( $more + array( 'id' => $id, 'kind' => 'consent', 'purpose' => 'marketing', 'label' => array( 'it_IT' => "Testo $id", 'en_US' => "Text $id" ) ) );
};
$news  = $item( 't_news' );
$soft  = $item( 't_soft', array( 'kind' => 'objection' ) );
$ago   = function ( $seconds ) {
	return gmdate( 'Y-m-d H:i:s', time() - $seconds );
};
$who   = function ( $name, $given = '' ) {
	return array( 'source' => 'test', 'email' => "$name@example.test", 'user_id' => 0 ) + ( $given ? array( 'given_at' => $given ) : array() );
};
$rows  = function ( $name ) {
	return WPOG_Records::for_subject( "$name@example.test" );
};
$now   = function ( $name, $id = 't_news' ) {
	$state = WPOG_Records::state( "$name@example.test" );
	return isset( $state[ $id ] ) ? $state[ $id ]['action'] : null;
};
// A row written on another day.
$dated = function ( $row, $date ) use ( $wpdb, $table ) {
	$wpdb->update( $table, array( 'created_at' => $date ), array( 'id' => $row ) );
};
$fired = array();
foreach ( array( 'given' => '+', 'withdrawn' => '-', 'unconfirmed' => '?' ) as $event => $sign ) {
	add_action( "wpog_consent_$event", function ( $i ) use ( &$fired, $sign ) {
		$fired[] = $sign . $i['id'];
	} );
}
$tell  = function () use ( &$fired ) {
	$out   = $fired;
	$fired = array();
	return $out;
};

// While the column is missing (a long upgrade), nothing breaks and nothing old looks new.
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'prima' ) );
wpog_eq( 'given', $now( 'prima' ), 'without the column proofs are written and read' );
WPOG_Records::withdraw( $news, $who( 'presto' ) );
$tell();
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'presto', $ago( 3 * DAY_IN_SECONDS ) ) );
wpog_eq( array( 'withdrawn', array() ), array( $now( 'presto' ), $tell() ), 'a late one takes its place by date' );

$before = $wpdb->get_results( "SELECT * FROM $table ORDER BY id", ARRAY_A );
WPOG_Records::install();
wpog_ok( in_array( 'given_at', $columns(), true ), 'the upgrade adds the column' );
wpog_eq( 1, count( $wpdb->get_results( "SHOW INDEX FROM $table WHERE Key_name = 'given_at'" ) ), 'and its index' );
$after = $wpdb->get_results( "SELECT * FROM $table ORDER BY id", ARRAY_A );
wpog_eq( $before, array_map( function ( $r ) {
	unset( $r['given_at'] );
	return $r;
}, $after ), 'the proofs stay as they were' );
wpog_eq( array( null, null, null ), wp_list_pluck( $after, 'given_at' ), 'old rows have no second date' );
$changes = array();
$listen  = function ( $sql ) use ( &$changes ) {
	if ( preg_match( '/^\s*(ALTER|CREATE|UPDATE|DROP)/i', $sql ) ) {
		$changes[] = $sql;
	}
	return $sql;
};
add_filter( 'query', $listen );
WPOG_Records::install();
remove_filter( 'query', $listen );
wpog_eq( array(), $changes, 'a second run changes nothing' );
wpog_eq( $after, $wpdb->get_results( "SELECT * FROM $table ORDER BY id", ARRAY_A ), 'and loses nothing' );
$tell();

/* ---------- Dates ---------- */

$given = $ago( 3 * DAY_IN_SECONDS );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'tardi', $given ) );
$row = $rows( 'tardi' )[0];
wpog_eq( array( 'given', $given ), array( $row['action'], $row['given_at'] ), 'the time of the person is in the proof' );
wpog_ok( abs( strtotime( $row['created_at'] . ' UTC' ) - time() ) < 5, 'beside the time of the recording' );
wpog_eq( $given, WPOG_Records::when( $row ), 'and is the one that counts' );
wpog_eq( array( '+t_news' ), $tell(), 'nothing happened since: the consent has its effect' );
foreach ( array( 'the future' => gmdate( 'Y-m-d H:i:s', time() + 3600 ), 'no date' => 'yesterday', 'another type' => 12, 'zeros' => '0000-00-00 00:00:00' ) as $name => $bad ) {
	$sub = WPOG_Records::log( array( $news ), array( 't_news' => true ), array( 'given_at' => $bad ) + $who( 'futuro' ) );
	wpog_eq( null, WPOG_Records::query( array( 'submission' => $sub ) )['rows'][0]['given_at'], "$name counts as now" );
}
$iso = WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'iso', str_replace( ' ', 'T', $given ) . 'Z' ) );
wpog_eq( $given, WPOG_Records::query( array( 'submission' => $iso ) )['rows'][0]['given_at'], 'ISO 8601 in UTC is accepted' );
$tell();

/* ---------- A withdrawal after the form ---------- */

WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'via' ) );
$dated( $rows( 'via' )[0]['id'], $ago( 9 * DAY_IN_SECONDS ) );
$dated( WPOG_Records::withdraw( $news, $who( 'via' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'via', $given ) );
wpog_eq( array( 'withdrawn', array() ), array( $now( 'via' ), $tell() ), 'the withdrawal stays in force and no list hears of the old consent' );
wpog_eq( array( 'withdrawn', 'given', 'given' ), wp_list_pluck( $rows( 'via' ), 'action' ), 'the history tells what the person did, in order' );
wpog_eq( array(), WPOG_Records::unconfirmed( 'via@example.test' ), 'nothing waits for a confirmation' );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'via' ) );
wpog_eq( array( 'withdrawn', array( '?t_news' ) ), array( $now( 'via' ), $tell() ), 'a form sent today is asked to confirm, as before' );

// In the same second the withdrawal counts.
$same = $ago( 2 * DAY_IN_SECONDS );
$dated( WPOG_Records::withdraw( $news, $who( 'pari' ) ), $same );
$tell();
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'pari', $same ) );
wpog_eq( array( 'withdrawn', array() ), array( $now( 'pari' ), $tell() ), 'in the same second the withdrawal wins' );

// The withdrawal was there before the form: the address has to confirm.
$dated( WPOG_Records::withdraw( $news, $who( 'torna' ) ), $ago( 9 * DAY_IN_SECONDS ) );
$tell();
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'torna', $given ) );
wpog_eq( array( 'withdrawn', array( '?t_news' ) ), array( $now( 'torna' ), $tell() ), 'after an older withdrawal the address is asked' );
wpog_eq( array( 't_news' ), array_keys( WPOG_Records::unconfirmed( 'torna@example.test' ) ), 'and can confirm' );
WPOG_Records::confirm( $news, WPOG_Records::unconfirmed( 'torna@example.test' )['t_news'], $who( 'torna' ) );
wpog_eq( array( 'given', array( '+t_news' ), null ), array( $now( 'torna' ), $tell(), $rows( 'torna' )[0]['given_at'] ), 'the confirmation is of today' );

// The same person in an account with another address.
$dated( WPOG_Records::withdraw( $news, array( 'user_id' => 987654 ) + $who( 'conto' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
WPOG_Records::log( array( $news ), array( 't_news' => true ), array( 'user_id' => 987654 ) + $who( 'altro', $given ) );
wpog_eq( array(), $tell(), 'a withdrawal of the same account counts too' );

// The host plugin says that the address left, our register does not know when.
$left = function () { return true; };
add_filter( 'wpog_consent_must_confirm', $left );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'ospite', $given ) );
wpog_eq( array( '?t_news' ), $tell(), 'who left another plugin is only asked' );
remove_filter( 'wpog_consent_must_confirm', $left );

/* ---------- Who is logged in when the form is accepted ---------- */

require_once ABSPATH . 'wp-admin/includes/user.php';
$staff = wp_insert_user( array( 'user_login' => 'wpog_r_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'capo@example.test' ) );
update_user_meta( $staff, WPOG_Account::META_EMAIL, 'capo@example.test' );
$dated( WPOG_Records::withdraw( $news, $who( 'capo' ) ), $ago( 9 * DAY_IN_SECONDS ) );
wp_set_current_user( $staff );
$tell();
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'capo', $ago( 2 ) ) );
wpog_eq( array( '+t_news' ), $tell(), 'a few seconds are not late: the person is still there' );
$wpdb->delete( $table, array( 'id' => $rows( 'capo' )[0]['id'] ) );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'capo', $given ) );
wpog_eq( array( '?t_news' ), $tell(), 'who accepts the form is not who sent it, even with the same address' );
WPOG_Records::log( array( $news ), array( 't_news' => true ), array( 'proved' => false ) + $who( 'capo' ) );
wpog_eq( array( '?t_news' ), $tell(), 'a request that proves nothing can say so' );
wp_set_current_user( 0 );
wp_delete_user( $staff );

/* ---------- Objections ---------- */

$dated( WPOG_Records::withdraw( $soft, $who( 'no' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
WPOG_Records::log( array( $soft ), array(), $who( 'no', $given ) );
wpog_eq( array( 'objected', array() ), array( $now( 'no', 't_soft' ), $tell() ), 'an empty box of last week does not undo an objection' );
WPOG_Records::log( array( $soft ), array( 't_soft' => true ), $who( 'nuovo', $given ) );
wpog_eq( array( 'objected', array( '-t_soft' ) ), array( $now( 'nuovo', 't_soft' ), $tell() ), 'a late objection has its effect' );
$dated( WPOG_Records::lift( $soft, $who( 'tolto' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
WPOG_Records::log( array( $soft ), array( 't_soft' => true ), $who( 'tolto', $given ) );
wpog_eq( array( 'lifted', array() ), array( $now( 'tolto', 't_soft' ), $tell() ), 'unless the person lifted it since' );
WPOG_Records::log( array( $soft ), array(), $who( 'vuoto' ) );
$tell();
WPOG_Records::log( array( $soft ), array( 't_soft' => true ), $who( 'vuoto', $given ) );
wpog_eq( array( 'objected', array( '-t_soft' ) ), array( $now( 'vuoto', 't_soft' ), $tell() ), 'an empty box in a later form does not lift it' );

/* ---------- Requests to stop, made while the form was waiting ---------- */

$ask = function ( $name, $type, $message, $at, $status = 'new' ) {
	return WPOG_Requests::create( array( 'type' => $type, 'email' => "$name@example.test", 'message' => $message, 'status' => $status, 'channel' => 'phone', 'received_at' => $at ) );
};
$all = $ask( 'basta', 'withdraw_consent', '', $ago( DAY_IN_SECONDS ) );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'basta', $given ) );
wpog_eq( array( 'withdrawn', array() ), array( $now( 'basta' ), $tell() ), 'who took back every consent since has none' );
$last = $rows( 'basta' )[0];
wpog_eq( array( 'privacy_request', $all['reference'], $all['received_at'] ), array( $last['source'], $last['source_id'], $last['given_at'] ), 'the withdrawal names the request and its day' );
$ask( 'parola', 'withdraw_consent', 'Solo la newsletter', $ago( DAY_IN_SECONDS ) );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'parola', $given ) );
wpog_eq( array(), $tell(), 'a request in words stops the lists too' );
$ask( 'finto', 'withdraw_consent', '', $ago( DAY_IN_SECONDS ), 'unverified' );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'finto', $given ) );
wpog_eq( array( 'given', array( '+t_news' ) ), array( $now( 'finto' ), $tell() ), 'a request nobody confirmed does not' );
$ask( 'vecchia', 'withdraw_consent', '', $ago( 9 * DAY_IN_SECONDS ) );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'vecchia', $given ) );
wpog_eq( array( 'given', array( '+t_news' ) ), array( $now( 'vecchia' ), $tell() ), 'nor one made before the form' );

/* ---------- Retention ---------- */

WPOG_Settings::update( 'general', array( 'records_retention_days' => 365 ) );
$day = DAY_IN_SECONDS;
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'anni', $ago( 366 * $day ) ) );
wpog_eq( array(), $tell(), 'nobody is added on a word older than the register' );
$dated( WPOG_Records::withdraw( $news, $who( 'limite' ) ), $ago( 364 * $day ) );
WPOG_Records::log( array( $news ), array( 't_news' => true ), $who( 'limite', $ago( 366 * $day ) ) );
WPOG_Records::purge_old();
wpog_eq( array( array(), array( 'withdrawn' ) ), array( $rows( 'anni' ), wp_list_pluck( $rows( 'limite' ), 'action' ) ), 'a late consent never outlives the withdrawal that followed it' );
wpog_eq( 'given', $now( 'tardi' ), 'recent rows stay' );
$tell();

/* ---------- Kept with a form, recorded later ---------- */

$box = array( 'locations' => array( 'test' ), 'connect' => array( array( 'provider' => 'mailpoet', 'list' => '1' ), array( 'provider' => 'mailpoet', 'list' => '2' ) ) );
WPOG_Consents::save_all( array( $item( 't_box', $box + array( 'help' => array( 'it_IT' => 'Quando vuoi.' ) ) ), $item( 't_note', array( 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'text', 'label' => array( 'it_IT' => 'Leggi l’[informativa](privacy).', 'en_US' => 'Read the [policy](privacy).' ) ) ) ) );
$fingerprint = 'prima';
add_filter( 'wpog_document_fingerprint', function () use ( &$fingerprint ) {
	return array( 'url' => 'https://example.test/', 'hash' => $fingerprint );
}, 99 );
$items = WPOG_Consents::all();
$kept  = WPOG_Records::snapshot( $items, WPOG_Consent_Renderer::posted( array( 't_box' => WPOG_Consents::token( $items[0], 'it_IT' ), '_seen' => array( 't_note=' . WPOG_Consents::token( $items[1], 'en_US' ) ) ) ) );
// What a database gives back.
$kept  = json_decode( wp_json_encode( $kept ), true );
$lists = null;
add_action( 'wpog_consent_given', function ( $i ) use ( &$lists ) {
	$lists = wp_list_pluck( $i['connect'], 'list' );
} );
$fingerprint = 'dopo';
WPOG_Consents::save_all( array( $item( 't_box', array( 'label' => array( 'it_IT' => 'Tutt’altro' ), 'connect' => array( array( 'provider' => 'mailpoet', 'list' => '2' ), array( 'provider' => 'mailpoet', 'list' => '3' ) ) ) + $box ) ) );
$id  = wp_generate_uuid4();
$sub = WPOG_Records::log_snapshot( $kept, array( 'submission' => $id ) + $who( 'attesa', $given ) );
$got = array_column( WPOG_Records::query( array( 'submission' => $id ) )['rows'], null, 'item' );
wpog_eq( $id, $sub, 'the submission keeps its number' );
wpog_eq( array( "Testo t_box\nQuando vuoi.", 'it_IT', 'given', '1' ), array( $got['t_box']['text'], $got['t_box']['locale'], $got['t_box']['action'], $got['t_box']['item_version'] ), 'the text of that day, though the box changed' );
wpog_eq( array( 'en_US', 'shown' ), array( $got['t_note']['locale'], $got['t_note']['action'] ), 'the notice too, though it was deleted' );
wpog_ok( 0 === strpos( $got['t_note']['text'], 'Read the policy' ), 'in the language that was read' );
if ( WPOG_Settings::page_url( 'privacy' ) ) {
	wpog_eq( 'prima', json_decode( $got['t_note']['documents'], true )['privacy']['hash'], 'with the document of that day' );
}
wpog_eq( array( '2' ), $lists, 'only lists that were there then and still are' );
WPOG_Records::log_snapshot( $kept, array( 'submission' => $id ) + $who( 'attesa', $given ) );
wpog_eq( 2, count( $rows( 'attesa' ) ), 'the same submission is recorded once' );
WPOG_Consents::save_all( array() );
WPOG_Records::log_snapshot( $kept, $who( 'cancellata', $given ) );
wpog_eq( array( 'given', array() ), array( $now( 'cancellata', 't_box' ), $lists ), 'a deleted box leaves its proof and adds to no list' );
wpog_eq( array( '', array() ), array( WPOG_Records::log_snapshot( 'x', $who( 'rotta' ) ), $rows( 'rotta' ) ), 'something else is not a snapshot, and that is said' );
wpog_eq( array( '', 1 ), array( WPOG_Records::log_snapshot( array( $kept[0], array( 'id' => 'x' ) ), $who( 'mezza', $given ) ), count( $rows( 'mezza' ) ) ), 'a damaged part does not cost the rest' );

// A listener that fails.
$bad = function () {
	throw new Exception( 'list not reachable' );
};
foreach ( array( 'given', 'withdrawn' ) as $event ) {
	add_action( "wpog_consent_$event", $bad, 99 );
}
$id  = wp_generate_uuid4();
$log = ini_set( 'error_log', '/dev/null' );
wpog_eq( array( $id, 2 ), array( WPOG_Records::log( array( $news, $item( 't_two' ) ), array( 't_news' => true, 't_two' => true ), array( 'submission' => $id ) + $who( 'guasto' ) ), count( $rows( 'guasto' ) ) ), 'a listener that fails does not cost the boxes after it' );
wpog_ok( WPOG_Records::withdraw( $news, $who( 'guasto' ) ) > 0, 'nor a withdrawal' );
ini_set( 'error_log', $log );
foreach ( array( 'given', 'withdrawn' ) as $event ) {
	remove_action( "wpog_consent_$event", $bad, 99 );
}
$tell();

// Items of other plugins without lists.
WPOG_Records::log( array( array( 'connect' => '' ) + $item( 't_other' ) ), array( 't_other' => true ), $who( 'altri', $given ) );
wpog_eq( array( '+t_other' ), $tell(), 'an item without a list of connections is recorded' );

/* ---------- Where people read it ---------- */

$rest = array_values( array_filter( WPOG_REST_Consents::records( new WP_REST_Request() )['rows'], function ( $r ) {
	return 't_box' === $r['item'];
} ) )[0];
wpog_eq( str_replace( ' ', 'T', $given ) . 'Z', $rest['given_at'], 'in the register' );
$out = fopen( 'php://temp', 'w+' );
WPOG_REST_Consents::write_csv( $out, array( 'item' => 't_note' ) );
rewind( $out );
$csv = stream_get_contents( $out );
wpog_ok( strpos( $csv, ',given_at' ) && strpos( $csv, $given ), 'in the file' );
$export = wp_list_pluck( WPOG_Privacy_Tools::export_consents( 'attesa@example.test' )['data'][0]['data'], 'value' );
wpog_ok( in_array( $given, $export, true ), 'in the export of the person' );

wpog_done();
