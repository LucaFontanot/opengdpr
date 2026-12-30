<?php
/**
 * OpenForms, with the real plugin: boxes, errors, proofs now and later.
 * wp eval-file wp-content/plugins/opengdpr/tests/php/openforms-test.php
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/sandbox.php';

$of = WPOG_Integrations::get( 'openforms' );
wpog_ok( is_object( $of ), 'the adapter is loaded' );
if ( ! $of || ! $of->available() ) {
	echo "OpenForms is not active: only its absence was tested.\n";
	wpog_eq( '', $of->note(), 'without the plugin there is nothing to say' );
	wpog_done();
	return;
}

use OpenForms\Api\Forms;
use OpenForms\Entries;

global $wpdb;
wpog_sandbox( array( WPOG_Consents::OPTION, WPOG_Consents::HISTORY, 'wpog_general' ) );
wpog_ok( wpog_own_table( WPOG_Records::table() ), 'a register of its own' );
wpog_own_table( WPOG_Requests::table() );
add_filter( 'openforms_send_after_response', '__return_false' );
add_filter( 'pre_wp_mail', '__return_true' );

$make = function ( $title, $more = array() ) {
	$form = Forms::create( array( 'title' => $title, 'language' => 'it_IT', 'languages' => array( 'it_IT', 'en_US' ), 'fields' => array_merge( array(
		array( 'key' => 'name', 'type' => 'text', 'label' => 'Nome', 'required' => true ),
		array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true ),
	), $more ) ) );
	Forms::publish( $form['id'] );
	return $form['id'];
};
$id    = $make( 'WPOG prova' );
$other = $make( 'WPOG con privacy', array( array( 'key' => 'letta', 'type' => 'privacy', 'label' => 'Ho letto' ) ) );
$draft = Forms::create( array( 'title' => 'WPOG bozza', 'fields' => array( array( 'key' => 'letta', 'type' => 'privacy', 'label' => 'Ho letto' ) ) ) )['id'];

$box = function ( $id, $more = array() ) {
	return WPOG_Consents::sanitize( $more + array( 'id' => $id, 'title' => $id, 'kind' => 'consent', 'purpose' => 'marketing', 'locations' => array( 'openforms:*' ), 'label' => array( 'it_IT' => "Testo $id", 'en_US' => "Text $id" ) ) );
};
$items = array(
	$box( 'p', array( 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'checkbox', 'required' => true, 'error' => array( 'it_IT' => 'MANCA', 'en_US' => 'MISSING' ) ) ),
	$box( 'news' ),
	$box( 'note', array( 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'text' ) ),
	$box( 'one', array( 'locations' => array( "openforms:$other" ) ) ),
);
WPOG_Consents::save_all( $items );
$items = WPOG_Consents::all();

/* ---------- Forms and boxes ---------- */

$list = $of->forms();
wpog_eq( array( 'WPOG prova', 'WPOG bozza' ), array( $list[ $id ], $list[ $draft ] ), 'the list has published forms and drafts' );

$ids = function ( $html ) {
	preg_match_all( '/ id="([^"]*wpog[^"]*)"/', $html, $m );
	return $m[1];
};
$html = do_shortcode( "[openforms id=\"$id\"]" ) . do_shortcode( "[openforms id=\"$id\"]" );
wpog_eq( count( array_unique( $ids( $html ) ) ), count( $ids( $html ) ), 'two copies on a page share no id' );
preg_match_all( '/<label for="([^"]*-wpog-p)"/', $html, $labels );
wpog_ok( 2 === count( $labels[1] ) && ! array_diff( $labels[1], $ids( $html ) ), 'each label names its own box' );
wpog_ok( false === strpos( $html, 'Testo one' ), 'a box for another form stays away' );
$render = function ( $lang, $instance = 'opf-7' ) use ( $of, $id ) {
	return $of->render( '<b>x</b>', $id, array( 'lang' => $lang, 'instance' => $instance, 'preview' => false ) );
};
wpog_ok( false !== strpos( $render( 'en_US' ), 'Text p' ) && false !== strpos( $render( 'it_IT' ), 'Testo p' ), 'the boxes speak the language of the form' );
wpog_ok( 0 === strpos( $render( 'it_IT' ), '<b>x</b>' ), 'boxes of others stay' );
$_POST = array( 'opf_instance' => 'opf-7', 'wpog_consent' => array( 'news' => WPOG_Consents::token( $items[1], 'it_IT' ) ) );
wpog_ok( false !== strpos( $render( 'it_IT' ), ' checked' ) && false === strpos( $render( 'it_IT', 'opf-7-2' ), ' checked' ), 'after an error only the copy that was sent keeps its ticks' );
$_POST = array( 'opf_instance' => array( 'x' ) );
wpog_ok( false === strpos( $render( 'it_IT' ), ' checked' ), 'nonsense in the request is ignored' );
$_POST = array();

/* ---------- Sending ---------- */

$quarantine = false;
add_filter( 'openforms_spam_reasons', function () use ( &$quarantine ) {
	return $quarantine ? array( array( 'code' => 'test', 'points' => 100, 'text' => 'Test' ) ) : array();
}, 99 );
// The answers as the page sends them.
$answers = function ( $ticked, $lang = 'it_IT', $seen = array( 'p', 'news', 'note' ) ) use ( &$items ) {
	$out = array( '_seen' => array() );
	foreach ( array_column( $items, null, 'id' ) as $key => $item ) {
		if ( in_array( $key, $seen, true ) ) {
			$out['_seen'][] = $key . '=' . WPOG_Consents::token( $item, $lang );
		}
		if ( in_array( $key, $ticked, true ) ) {
			$out[ $key ] = WPOG_Consents::token( $item, $lang );
		}
	}
	return $out;
};
$send = function ( $email, $boxes, $lang = 'it_IT', $form = 0, $more = array(), $post = array() ) use ( $id, $wpdb ) {
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%opf\\_%'" );
	wp_cache_flush();
	$form    = $form ? $form : $id;
	$request = new WP_REST_Request( 'POST', "/openforms/v1/submit/$form" );
	$request->set_body_params( $post + array(
		'opf_form'     => (string) $form,
		'opf_lang'     => $lang,
		'opf_instance' => "opf-$form",
		'opf_token'    => OpenForms\Submission::token( $form ),
		'opf_signals'  => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
		'opf'          => $more + array( 'name' => 'Anna', 'email' => $email ),
		'wpog_consent' => $boxes,
	) );
	return rest_do_request( $request )->get_data();
};
$rows  = function ( $email ) {
	return array_column( WPOG_Records::for_subject( $email ), null, 'item' );
};
$entry = function ( $form = 0 ) use ( $id ) {
	return Entries::query( array( 'form' => $form ? $form : $id, 'status' => 'all', 'per_page' => 1 ) )['items'][0];
};
$given = array();
add_action( 'wpog_consent_given', function ( $item, $ctx ) use ( &$given ) {
	if ( 'consent' === $item['kind'] && 0 !== strpos( $item['id'], 'openforms_' ) ) {
		$given[] = $item['id'] . ':' . $ctx['email'];
	}
}, 10, 2 );

$answer = $send( 'a@example.test', $answers( array( 'news' ) ) );
wpog_eq( array( 'invalid', array( "opf-$id-wpog-p" => 'MANCA' ) ), array( $answer['status'], isset( $answer['extra'] ) ? (array) $answer['extra'] : null ), 'refused without the mandatory tick, beside the right box' );
wpog_eq( array( "opf-$id-wpog-p" => 'MISSING' ), (array) $send( 'a@example.test', $answers( array(), 'en_US' ), 'en_US' )['extra'], 'in the language of the form' );
wpog_eq( array(), $rows( 'a@example.test' ), 'a refused form leaves no proof' );
$answer = $send( 'a@example.test', 'nonsense' );
wpog_eq( 'invalid', $answer['status'], 'nonsense instead of the boxes is a missing tick' );

$answer = $send( 'a@example.test', $answers( array( 'p', 'news' ), 'en_US' ) );
$got    = $rows( 'a@example.test' );
$last   = $entry();
wpog_eq( array( 'ok', array( 'given', 'given', 'shown' ) ), array( $answer['status'], array( $got['p']['action'], $got['news']['action'], $got['note']['action'] ) ), 'accepted and recorded' );
wpog_eq( array( 'openforms', (string) $id, 'WPOG prova', (string) $last['id'], null ), array( $got['p']['source'], $got['p']['source_id'], $got['p']['source_title'], (string) $got['p']['object_id'], $got['p']['given_at'] ), 'with the form and the message' );
wpog_eq( array( 'Text news', 'en_US' ), array( $got['news']['text'], $got['news']['locale'] ), 'the text that was read, not the one of the request' );
wpog_eq( array( 'news:a@example.test' ), $given, 'the lists are told once' );
wpog_eq( 3, count( WPOG_Records::for_subject( 'a@example.test' ) ), 'nothing is recorded twice' );
do_action( 'openforms_entry_created', $last, Entries::doc( $last ) );
wpog_eq( 3, count( WPOG_Records::for_subject( 'a@example.test' ) ), 'not even when the event comes again' );

// An old copy of the page, from a cache, with a box less.
$send( 'b@example.test', $answers( array( 'p' ), 'it_IT', array( 'p' ) ) );
wpog_eq( array( 'p' ), array_keys( $rows( 'b@example.test' ) ), 'a box that was not in the page is not recorded' );
$send( 'b2@example.test', $answers( array( 'p', 'one' ) ) );
wpog_ok( ! isset( $rows( 'b2@example.test' )['one'] ), 'nor one that does not belong to the form' );

// The consent field of OpenForms and our box.
$send( 'c@example.test', $answers( array( 'p' ) ), 'it_IT', $other, array( 'letta' => '1' ) );
$own = "openforms_{$other}_letta";
wpog_eq( array( 'given', 'given', 4 ), array( $rows( 'c@example.test' )['p']['action'], $rows( 'c@example.test' )[ $own ]['action'], count( WPOG_Records::for_subject( 'c@example.test' ) ) ), 'the field of OpenForms and our boxes, each once' );
$before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . WPOG_Records::table() );
if ( class_exists( 'OpenForms\Api\Entries' ) ) {
	$done = OpenForms\Api\Entries::submit( $id, array( 'name' => 'Codice', 'email' => 'api@example.test' ) );
	wpog_ok( ! is_wp_error( $done ), 'code can send without boxes' );
	wpog_eq( $before, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . WPOG_Records::table() ), 'and nobody is said to have seen them' );
}

// An instance that no page has must not make the missing tick unsayable.
$answer = $send( 'forged@example.test', $answers( array() ), 'it_IT', 0, array(), array( 'opf_instance' => '1' ) );
wpog_eq( array( 'invalid', array( "opf-$id-wpog-p" ) ), array( $answer['status'], array_keys( isset( $answer['extra'] ) ? (array) $answer['extra'] : array() ) ), 'a forged instance does not skip the mandatory tick' );
foreach ( array( '1', '_x', str_repeat( 'a', 64 ), 'opf-999', array( 'x' ), '' ) as $forged ) {
	$said = $of->validate( array(), $id, array(), array( 'source' => 'rest', 'lang' => 'it_IT', 'instance' => $forged, 'user_id' => 0 ) );
	wpog_eq( array( "opf-$id-wpog-p" ), array_keys( $said ), 'nor here: ' . wp_json_encode( $forged ) );
}
wpog_eq( array( "opf-$id-2-wpog-p" ), array_keys( $of->validate( array(), $id, array(), array( 'source' => 'rest', 'lang' => 'it_IT', 'instance' => "opf-$id-2", 'user_id' => 0 ) ) ), 'the second copy keeps its own' );

/* ---------- Quarantine ---------- */

// What another request, days later, knows: only the message.
$forget = function () use ( $of ) {
	$own = new ReflectionProperty( $of, 'own' );
	$own->setAccessible( true );
	$own->setValue( $of, array() );
	$last = new ReflectionProperty( $of, 'last' );
	$last->setAccessible( true );
	$last->setValue( $of, array() );
};
$wait   = function ( $email, $boxes ) use ( $send, $entry, $forget, &$quarantine, $wpdb ) {
	$quarantine = true;
	$send( $email, $boxes );
	$quarantine = false;
	$forget();
	$row  = $entry();
	$meta = OpenForms\Extras::read( $row['id'] );
	// Sent three days ago.
	$meta['opengdpr']['given_at'] = gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS );
	$wpdb->update( OpenForms\Install::table( 'notes' ), array( 'text' => wp_json_encode( $meta ) ), array( 'entry_id' => $row['id'], 'kind' => 'meta' ) );
	return array( $row['id'], $row['status'], $meta['opengdpr'] );
};
$given = array();
list( $late, $status, $kept ) = $wait( 'late@example.test', $answers( array( 'p', 'news' ) ) );
wpog_eq( array( 'quarantine', array() ), array( $status, $rows( 'late@example.test' ) ), 'a message in quarantine has no proof yet' );
list( $refused ) = $wait( 'spam@example.test', $answers( array( 'p', 'news' ) ) );
list( $left )    = $wait( 'left@example.test', $answers( array( 'p', 'news' ) ) );
// Meanwhile the person withdraws, and the texts change and disappear.
WPOG_Records::withdraw( $items[1], array( 'source' => 'test', 'email' => 'left@example.test', 'user_id' => 0 ) );
WPOG_Consents::save_all( array( $box( 'p', array( 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'checkbox', 'required' => true, 'label' => array( 'it_IT' => 'Cambiato' ) ) ) ) );
Entries::release( $late );
$got = $rows( 'late@example.test' );
wpog_eq( array( 'Testo p', 'Testo news', 'Testo note' ), array( $got['p']['text'], $got['news']['text'], $got['note']['text'] ), 'once accepted, the texts of that day' );
wpog_eq( array( $kept['given_at'], $kept['submission'] ), array( $got['p']['given_at'], $got['p']['submission'] ), 'and the time of that day' );
wpog_eq( array( '', '' ), array( (string) $got['p']['ip'], (string) $got['p']['user_agent'] ), 'without the device of the staff' );
Entries::release( $late );
wpog_eq( 3, count( WPOG_Records::for_subject( 'late@example.test' ) ), 'once' );
$given = array();
Entries::release( $left );
wpog_eq( array( 'withdrawn', array() ), array( WPOG_Records::state( 'left@example.test' )['news']['action'], $given ), 'who withdrew meanwhile stays out' );
Entries::reject( $refused );
wpog_eq( array(), $rows( 'spam@example.test' ), 'a refused message leaves no proof' );
Entries::delete( $refused );
wpog_eq( array(), OpenForms\Extras::read( $refused ), 'and an erased one keeps nothing of ours' );

/* ---------- Long texts ---------- */

$long = array();
foreach ( array( 'l1', 'l2', 'l3', 'l4' ) as $key ) {
	$text   = '';
	while ( strlen( $text ) < 6000 ) {
		$text .= wp_generate_password( 6, false ) . ' è così ';
	}
	$long[] = $box( $key, array( 'label' => array( 'it_IT' => $text ) ) );
}
WPOG_Consents::save_all( $long );
$items = WPOG_Consents::all();
$all   = wp_list_pluck( $items, 'id' );
list( $big ) = $wait( 'long@example.test', $answers( $all, 'it_IT', $all ) );
Entries::release( $big );
$got = $rows( 'long@example.test' );
wpog_eq( array( 4, trim( $items[3]['label']['it_IT'] ) ), array( count( $got ), isset( $got['l4'] ) ? $got['l4']['text'] : null ), 'long texts survive the quarantine whole' );

// Another plugin fills the space, so OpenForms keeps nothing of anybody.
$fat = function ( $meta ) {
	return $meta + array( 'other' => array( 'x' => str_repeat( 'x', 17000 ) ) );
};
add_filter( 'openforms_entry_meta', $fat, 20 );
$send( 'fat@example.test', $answers( $all, 'it_IT', $all ) );
remove_filter( 'openforms_entry_meta', $fat, 20 );
wpog_eq( array( array(), 4 ), array( OpenForms\Extras::read( $entry()['id'] ), count( $rows( 'fat@example.test' ) ) ), 'a message accepted at once has its proof also when nothing could be kept' );
// A visitor in quarantine, then in the same request a message sent by code for somebody else.
$given      = array();
$quarantine = true;
$send( 'visitor@example.test', $answers( $all, 'it_IT', $all ) );
$quarantine = false;
$held       = $entry();
OpenForms\Api\Entries::submit( $id, array( 'name' => 'Amico', 'email' => 'friend@example.test' ) );
wpog_eq( array( array(), array() ), array( $rows( 'friend@example.test' ), $given ), 'a message sent by code never takes the consent of the visitor before it' );
Entries::release( $held['id'] );
wpog_eq( 4, count( $rows( 'visitor@example.test' ) ), 'who keeps the proof' );
$send( 'fat2@example.test', $answers( $all, 'it_IT', $all ) );
$old = $entry();
$forget();
do_action( 'openforms_entry_created', array( 'data' => array( 'email' => 'none@example.test' ) ) + $old, Entries::doc( $old ) );
wpog_eq( array(), $rows( 'none@example.test' ), 'and none is made up for another message' );

/* ---------- A register that does not take the proof ---------- */

$notes_of = function ( $row ) {
	return implode( "\n", wp_list_pluck( Entries::notes( $row['id'] ), 'text' ) );
};
// The second box of the message cannot be written.
$break = function ( $sql ) use ( $all ) {
	return 0 === stripos( ltrim( $sql ), 'INSERT INTO `' . WPOG_Records::table() . '`' ) && false !== strpos( $sql, "'{$all[1]}'" ) ? 'INSERT INTO nowhere VALUES ( 1 )' : $sql;
};
$quiet = $wpdb->suppress_errors( true );
add_filter( 'query', $break );
$answer = $send( 'half@example.test', $answers( $all, 'it_IT', $all ) );
remove_filter( 'query', $break );
$wpdb->suppress_errors( $quiet );
$held = $entry();
wpog_eq( array( 'ok', 3 ), array( $answer['status'], count( $rows( 'half@example.test' ) ) ), 'one box is lost, the message and the other boxes are not' );
wpog_ok( false !== strpos( $notes_of( $held ), 'OpenGDPR' ), 'and the entry says so' );
do_action( 'openforms_entry_created', $held, Entries::doc( $held ) );
wpog_eq( array( 4, 4 ), array( count( $rows( 'half@example.test' ) ), count( WPOG_Records::for_subject( 'half@example.test' ) ) ), 'trying again writes only what is missing' );
$send( 'whole@example.test', $answers( $all, 'it_IT', $all ) );
wpog_ok( false === strpos( $notes_of( $entry() ), 'OpenGDPR' ), 'nothing is said when all went well' );

/* ---------- The same question twice ---------- */

WPOG_Consents::save_all( array( $box( 'news' ) ) );
wpog_eq( '', $of->note(), 'a newsletter box beside a privacy field is fine' );
WPOG_Consents::save_all( array( $box( 'p', array( 'title' => 'Informativa', 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'checkbox' ) ) ) );
wpog_ok( false !== strpos( $of->note(), 'WPOG con privacy' ) && false !== strpos( $of->note(), 'Informativa' ), 'the owner is told which form asks twice' );
wpog_ok( false === strpos( $of->note(), 'WPOG prova' ) && false === strpos( $of->note(), 'WPOG bozza' ), 'and not about others' );
$found = array_column( $of->checks( array() ), null, 'id' );
wpog_eq( 'warn', $found['openforms_twice']['status'], 'also among the checks' );
$notes = function ( $form ) {
	return apply_filters( 'openforms_form_notices', array(), Forms::get( $form )['doc'], $form );
};
wpog_ok( 1 === count( $notes( $other ) ) && false !== strpos( $notes( $other )[0]['message'], 'Informativa' ) && ! $notes( $id ), 'and in the editor of that form' );
if ( class_exists( 'OpenForms\Form_Notices' ) ) {
	wpog_eq( 0, strpos( $notes( $other )[0]['url'], admin_url() ), 'with a link that OpenForms accepts' );
}
WPOG_Consents::save_all( array( $box( 'p', array( 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'checkbox', 'locations' => array( "openforms:$id" ) ) ) ) );
wpog_eq( array( '', array() ), array( $of->note(), $of->checks( array() ) ), 'solved, it is silent' );

foreach ( array( $id, $other, $draft ) as $form ) {
	OpenForms\Forms::delete( $form );
}
wpog_done();
