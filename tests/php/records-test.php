<?php
/**
 * Proofs recorded after the fact: a form accepted days after it was sent.
 * wp eval-file wp-content/plugins/liberonda-privacy/tests/php/records-test.php
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/sandbox.php';

global $wpdb;
$table = Liberonda_Privacy_Records::table();
liberonda_privacy_sandbox( array( Liberonda_Privacy_Consents::OPTION, Liberonda_Privacy_Consents::HISTORY, 'liberonda_privacy_general' ) );
liberonda_privacy_ok( liberonda_privacy_own_table( Liberonda_Privacy_Requests::table() ), 'requests of its own' );

liberonda_privacy_ok( liberonda_privacy_own_table( Liberonda_Privacy_Records::table() ), 'a register of its own' );

$item  = function ( $id, $more = array() ) {
	return Liberonda_Privacy_Consents::sanitize( $more + array( 'id' => $id, 'kind' => 'consent', 'purpose' => 'marketing', 'label' => array( 'it_IT' => "Testo $id", 'en_US' => "Text $id" ) ) );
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
	return Liberonda_Privacy_Records::for_subject( "$name@example.test" );
};
$now   = function ( $name, $id = 't_news' ) {
	$state = Liberonda_Privacy_Records::state( "$name@example.test" );
	return isset( $state[ $id ] ) ? $state[ $id ]['action'] : null;
};
// A row written on another day.
$dated = function ( $row, $date ) use ( $wpdb, $table ) {
	$wpdb->update( $table, array( 'created_at' => $date ), array( 'id' => $row ) );
};
$fired = array();
foreach ( array( 'given' => '+', 'withdrawn' => '-', 'unconfirmed' => '?' ) as $event => $sign ) {
	add_action( "liberonda_privacy_consent_$event", function ( $i ) use ( &$fired, $sign ) {
		$fired[] = $sign . $i['id'];
	} );
}
$tell  = function () use ( &$fired ) {
	$out   = $fired;
	$fired = array();
	return $out;
};


/* ---------- Dates ---------- */

$given = $ago( 3 * DAY_IN_SECONDS );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'tardi', $given ) );
$row = $rows( 'tardi' )[0];
liberonda_privacy_eq( array( 'given', $given ), array( $row['action'], $row['given_at'] ), 'the time of the person is in the proof' );
liberonda_privacy_ok( abs( strtotime( $row['created_at'] . ' UTC' ) - time() ) < 5, 'beside the time of the recording' );
liberonda_privacy_eq( $given, Liberonda_Privacy_Records::when( $row ), 'and is the one that counts' );
liberonda_privacy_eq( array( '+t_news' ), $tell(), 'nothing happened since: the consent has its effect' );
foreach ( array( 'the future' => gmdate( 'Y-m-d H:i:s', time() + 3600 ), 'no date' => 'yesterday', 'another type' => 12, 'zeros' => '0000-00-00 00:00:00' ) as $name => $bad ) {
	$sub = Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), array( 'given_at' => $bad ) + $who( 'futuro' ) );
	liberonda_privacy_eq( null, Liberonda_Privacy_Records::query( array( 'submission' => $sub ) )['rows'][0]['given_at'], "$name counts as now" );
}
$iso = Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'iso', str_replace( ' ', 'T', $given ) . 'Z' ) );
liberonda_privacy_eq( $given, Liberonda_Privacy_Records::query( array( 'submission' => $iso ) )['rows'][0]['given_at'], 'ISO 8601 in UTC is accepted' );
$tell();

/* ---------- A withdrawal after the form ---------- */

Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'via' ) );
$dated( $rows( 'via' )[0]['id'], $ago( 9 * DAY_IN_SECONDS ) );
$dated( Liberonda_Privacy_Records::withdraw( $news, $who( 'via' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'via', $given ) );
liberonda_privacy_eq( array( 'withdrawn', array() ), array( $now( 'via' ), $tell() ), 'the withdrawal stays in force and no list hears of the old consent' );
liberonda_privacy_eq( array( 'withdrawn', 'given', 'given' ), wp_list_pluck( $rows( 'via' ), 'action' ), 'the history tells what the person did, in order' );
liberonda_privacy_eq( array(), Liberonda_Privacy_Records::unconfirmed( 'via@example.test' ), 'nothing waits for a confirmation' );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'via' ) );
liberonda_privacy_eq( array( 'withdrawn', array( '?t_news' ) ), array( $now( 'via' ), $tell() ), 'a form sent today is asked to confirm, as before' );

// In the same second the withdrawal counts.
$same = $ago( 2 * DAY_IN_SECONDS );
$dated( Liberonda_Privacy_Records::withdraw( $news, $who( 'pari' ) ), $same );
$tell();
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'pari', $same ) );
liberonda_privacy_eq( array( 'withdrawn', array() ), array( $now( 'pari' ), $tell() ), 'in the same second the withdrawal wins' );

// The withdrawal was there before the form: the address has to confirm.
$dated( Liberonda_Privacy_Records::withdraw( $news, $who( 'torna' ) ), $ago( 9 * DAY_IN_SECONDS ) );
$tell();
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'torna', $given ) );
liberonda_privacy_eq( array( 'withdrawn', array( '?t_news' ) ), array( $now( 'torna' ), $tell() ), 'after an older withdrawal the address is asked' );
liberonda_privacy_eq( array( 't_news' ), array_keys( Liberonda_Privacy_Records::unconfirmed( 'torna@example.test' ) ), 'and can confirm' );
Liberonda_Privacy_Records::confirm( $news, Liberonda_Privacy_Records::unconfirmed( 'torna@example.test' )['t_news'], $who( 'torna' ) );
liberonda_privacy_eq( array( 'given', array( '+t_news' ), null ), array( $now( 'torna' ), $tell(), $rows( 'torna' )[0]['given_at'] ), 'the confirmation is of today' );

// The same person in an account with another address.
$dated( Liberonda_Privacy_Records::withdraw( $news, array( 'user_id' => 987654 ) + $who( 'conto' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), array( 'user_id' => 987654 ) + $who( 'altro', $given ) );
liberonda_privacy_eq( array(), $tell(), 'a withdrawal of the same account counts too' );

// The host plugin says that the address left, our register does not know when.
$left = function () { return true; };
add_filter( 'liberonda_privacy_consent_must_confirm', $left );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'ospite', $given ) );
liberonda_privacy_eq( array( '?t_news' ), $tell(), 'who left another plugin is only asked' );
remove_filter( 'liberonda_privacy_consent_must_confirm', $left );

/* ---------- Who is logged in when the form is accepted ---------- */

require_once ABSPATH . 'wp-admin/includes/user.php';
$staff = wp_insert_user( array( 'user_login' => 'liberonda_privacy_r_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'capo@example.test' ) );
update_user_meta( $staff, Liberonda_Privacy_Account::META_EMAIL, 'capo@example.test' );
$dated( Liberonda_Privacy_Records::withdraw( $news, $who( 'capo' ) ), $ago( 9 * DAY_IN_SECONDS ) );
wp_set_current_user( $staff );
$tell();
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'capo', $ago( 2 ) ) );
liberonda_privacy_eq( array( '+t_news' ), $tell(), 'a few seconds are not late: the person is still there' );
$wpdb->delete( $table, array( 'id' => $rows( 'capo' )[0]['id'] ) );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'capo', $given ) );
liberonda_privacy_eq( array( '?t_news' ), $tell(), 'who accepts the form is not who sent it, even with the same address' );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), array( 'proved' => false ) + $who( 'capo' ) );
liberonda_privacy_eq( array( '?t_news' ), $tell(), 'a request that proves nothing can say so' );
wp_set_current_user( 0 );
wp_delete_user( $staff );

/* ---------- Objections ---------- */

$dated( Liberonda_Privacy_Records::withdraw( $soft, $who( 'no' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
Liberonda_Privacy_Records::log( array( $soft ), array(), $who( 'no', $given ) );
liberonda_privacy_eq( array( 'objected', array() ), array( $now( 'no', 't_soft' ), $tell() ), 'an empty box of last week does not undo an objection' );
Liberonda_Privacy_Records::log( array( $soft ), array( 't_soft' => true ), $who( 'nuovo', $given ) );
liberonda_privacy_eq( array( 'objected', array( '-t_soft' ) ), array( $now( 'nuovo', 't_soft' ), $tell() ), 'a late objection has its effect' );
$dated( Liberonda_Privacy_Records::lift( $soft, $who( 'tolto' ) ), $ago( DAY_IN_SECONDS ) );
$tell();
Liberonda_Privacy_Records::log( array( $soft ), array( 't_soft' => true ), $who( 'tolto', $given ) );
liberonda_privacy_eq( array( 'lifted', array() ), array( $now( 'tolto', 't_soft' ), $tell() ), 'unless the person lifted it since' );
Liberonda_Privacy_Records::log( array( $soft ), array(), $who( 'vuoto' ) );
$tell();
Liberonda_Privacy_Records::log( array( $soft ), array( 't_soft' => true ), $who( 'vuoto', $given ) );
liberonda_privacy_eq( array( 'objected', array( '-t_soft' ) ), array( $now( 'vuoto', 't_soft' ), $tell() ), 'an empty box in a later form does not lift it' );

/* ---------- Requests to stop, made while the form was waiting ---------- */

$ask = function ( $name, $type, $message, $at, $status = 'new' ) {
	return Liberonda_Privacy_Requests::create( array( 'type' => $type, 'email' => "$name@example.test", 'message' => $message, 'status' => $status, 'channel' => 'phone', 'received_at' => $at ) );
};
$all = $ask( 'basta', 'withdraw_consent', '', $ago( DAY_IN_SECONDS ) );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'basta', $given ) );
liberonda_privacy_eq( array( 'withdrawn', array() ), array( $now( 'basta' ), $tell() ), 'who took back every consent since has none' );
$last = $rows( 'basta' )[0];
liberonda_privacy_eq( array( 'privacy_request', $all['reference'], $all['received_at'] ), array( $last['source'], $last['source_id'], $last['given_at'] ), 'the withdrawal names the request and its day' );
$ask( 'parola', 'withdraw_consent', 'Solo la newsletter', $ago( DAY_IN_SECONDS ) );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'parola', $given ) );
liberonda_privacy_eq( array(), $tell(), 'a request in words stops the lists too' );
$ask( 'finto', 'withdraw_consent', '', $ago( DAY_IN_SECONDS ), 'unverified' );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'finto', $given ) );
liberonda_privacy_eq( array( 'given', array( '+t_news' ) ), array( $now( 'finto' ), $tell() ), 'a request nobody confirmed does not' );
$ask( 'vecchia', 'withdraw_consent', '', $ago( 9 * DAY_IN_SECONDS ) );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'vecchia', $given ) );
liberonda_privacy_eq( array( 'given', array( '+t_news' ) ), array( $now( 'vecchia' ), $tell() ), 'nor one made before the form' );

/* ---------- Retention ---------- */

Liberonda_Privacy_Settings::update( 'general', array( 'records_retention_days' => 365 ) );
$day = DAY_IN_SECONDS;
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'anni', $ago( 366 * $day ) ) );
liberonda_privacy_eq( array(), $tell(), 'nobody is added on a word older than the register' );
$dated( Liberonda_Privacy_Records::withdraw( $news, $who( 'limite' ) ), $ago( 364 * $day ) );
Liberonda_Privacy_Records::log( array( $news ), array( 't_news' => true ), $who( 'limite', $ago( 366 * $day ) ) );
Liberonda_Privacy_Records::purge_old();
liberonda_privacy_eq( array( array(), array( 'withdrawn' ) ), array( $rows( 'anni' ), wp_list_pluck( $rows( 'limite' ), 'action' ) ), 'a late consent never outlives the withdrawal that followed it' );
liberonda_privacy_eq( 'given', $now( 'tardi' ), 'recent rows stay' );
$tell();

/* ---------- Kept with a form, recorded later ---------- */

$box = array( 'locations' => array( 'test' ), 'connect' => array( array( 'provider' => 'mailpoet', 'list' => '1' ), array( 'provider' => 'mailpoet', 'list' => '2' ) ) );
Liberonda_Privacy_Consents::save_all( array( $item( 't_box', $box + array( 'help' => array( 'it_IT' => 'Quando vuoi.' ) ) ), $item( 't_note', array( 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'text', 'label' => array( 'it_IT' => 'Leggi l’[informativa](privacy).', 'en_US' => 'Read the [policy](privacy).' ) ) ) ) );
$fingerprint = 'prima';
add_filter( 'liberonda_privacy_document_fingerprint', function () use ( &$fingerprint ) {
	return array( 'url' => 'https://example.test/', 'hash' => $fingerprint );
}, 99 );
$items = Liberonda_Privacy_Consents::all();
$kept  = Liberonda_Privacy_Records::snapshot( $items, Liberonda_Privacy_Consent_Renderer::posted( array( 't_box' => Liberonda_Privacy_Consents::token( $items[0], 'it_IT' ), '_seen' => array( 't_note=' . Liberonda_Privacy_Consents::token( $items[1], 'en_US' ) ) ) ) );
// What a database gives back.
$kept  = json_decode( wp_json_encode( $kept ), true );
$lists = null;
add_action( 'liberonda_privacy_consent_given', function ( $i ) use ( &$lists ) {
	$lists = wp_list_pluck( $i['connect'], 'list' );
} );
$fingerprint = 'dopo';
Liberonda_Privacy_Consents::save_all( array( $item( 't_box', array( 'label' => array( 'it_IT' => 'Tutt’altro' ), 'connect' => array( array( 'provider' => 'mailpoet', 'list' => '2' ), array( 'provider' => 'mailpoet', 'list' => '3' ) ) ) + $box ) ) );
$id  = wp_generate_uuid4();
$sub = Liberonda_Privacy_Records::log_snapshot( $kept, array( 'submission' => $id ) + $who( 'attesa', $given ) );
$got = array_column( Liberonda_Privacy_Records::query( array( 'submission' => $id ) )['rows'], null, 'item' );
liberonda_privacy_eq( $id, $sub, 'the submission keeps its number' );
liberonda_privacy_eq( array( "Testo t_box\nQuando vuoi.", 'it_IT', 'given', '1' ), array( $got['t_box']['text'], $got['t_box']['locale'], $got['t_box']['action'], $got['t_box']['item_version'] ), 'the text of that day, though the box changed' );
liberonda_privacy_eq( array( 'en_US', 'shown' ), array( $got['t_note']['locale'], $got['t_note']['action'] ), 'the notice too, though it was deleted' );
liberonda_privacy_ok( 0 === strpos( $got['t_note']['text'], 'Read the policy' ), 'in the language that was read' );
if ( Liberonda_Privacy_Settings::page_url( 'privacy' ) ) {
	liberonda_privacy_eq( 'prima', json_decode( $got['t_note']['documents'], true )['privacy']['hash'], 'with the document of that day' );
}
liberonda_privacy_eq( array( '2' ), $lists, 'only lists that were there then and still are' );
Liberonda_Privacy_Records::log_snapshot( $kept, array( 'submission' => $id ) + $who( 'attesa', $given ) );
liberonda_privacy_eq( 2, count( $rows( 'attesa' ) ), 'the same submission is recorded once' );
Liberonda_Privacy_Consents::save_all( array() );
Liberonda_Privacy_Records::log_snapshot( $kept, $who( 'cancellata', $given ) );
liberonda_privacy_eq( array( 'given', array() ), array( $now( 'cancellata', 't_box' ), $lists ), 'a deleted box leaves its proof and adds to no list' );
liberonda_privacy_eq( array( '', array() ), array( Liberonda_Privacy_Records::log_snapshot( 'x', $who( 'rotta' ) ), $rows( 'rotta' ) ), 'something else is not a snapshot, and that is said' );
liberonda_privacy_eq( array( '', 1 ), array( Liberonda_Privacy_Records::log_snapshot( array( $kept[0], array( 'id' => 'x' ) ), $who( 'mezza', $given ) ), count( $rows( 'mezza' ) ) ), 'a damaged part does not cost the rest' );

// A listener that fails.
$bad = function () {
	throw new Exception( 'list not reachable' );
};
foreach ( array( 'given', 'withdrawn' ) as $event ) {
	add_action( "liberonda_privacy_consent_$event", $bad, 99 );
}
$id  = wp_generate_uuid4();
$log = ini_set( 'error_log', '/dev/null' );
liberonda_privacy_eq( array( $id, 2 ), array( Liberonda_Privacy_Records::log( array( $news, $item( 't_two' ) ), array( 't_news' => true, 't_two' => true ), array( 'submission' => $id ) + $who( 'guasto' ) ), count( $rows( 'guasto' ) ) ), 'a listener that fails does not cost the boxes after it' );
liberonda_privacy_ok( Liberonda_Privacy_Records::withdraw( $news, $who( 'guasto' ) ) > 0, 'nor a withdrawal' );
ini_set( 'error_log', $log );
foreach ( array( 'given', 'withdrawn' ) as $event ) {
	remove_action( "liberonda_privacy_consent_$event", $bad, 99 );
}
$tell();

// Items of other plugins without lists.
Liberonda_Privacy_Records::log( array( array( 'connect' => '' ) + $item( 't_other' ) ), array( 't_other' => true ), $who( 'altri', $given ) );
liberonda_privacy_eq( array( '+t_other' ), $tell(), 'an item without a list of connections is recorded' );

/* ---------- Where people read it ---------- */

$rest = array_values( array_filter( Liberonda_Privacy_REST_Consents::records( new WP_REST_Request() )['rows'], function ( $r ) {
	return 't_box' === $r['item'];
} ) )[0];
liberonda_privacy_eq( str_replace( ' ', 'T', $given ) . 'Z', $rest['given_at'], 'in the register' );
$out = fopen( 'php://temp', 'w+' );
Liberonda_Privacy_REST_Consents::write_csv( $out, array( 'item' => 't_note' ) );
rewind( $out );
$csv = stream_get_contents( $out );
liberonda_privacy_ok( strpos( $csv, ',given_at' ) && strpos( $csv, $given ), 'in the file' );
$export = wp_list_pluck( Liberonda_Privacy_Privacy_Tools::export_consents( 'attesa@example.test' )['data'][0]['data'], 'value' );
liberonda_privacy_ok( in_array( $given, $export, true ), 'in the export of the person' );

liberonda_privacy_done();
