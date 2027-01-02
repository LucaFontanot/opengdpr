<?php
/**
 * Requests, withdrawal, account and privacy tools.
 * Run: wp eval-file wp-content/plugins/liberonda-privacy/tests/php/requests-test.php
 * Creates its own user, products and orders and removes them at the end.
 */

require __DIR__ . '/helpers.php';

global $wpdb;

// Limits, plans and options are written to a copy of the table that only this connection sees.
$wpdb->query( "CREATE TEMPORARY TABLE lbpt_options LIKE $wpdb->options" );
$wpdb->query( "INSERT INTO lbpt_options SELECT * FROM $wpdb->options WHERE option_name NOT LIKE 'liberonda_privacy\\_n\\_%'" );
$wpdb->query( "ALTER TABLE lbpt_options RENAME $wpdb->options" );

// Register: an index from before the token was unique is converted, with its rows.
$real = Liberonda_Privacy_Requests::table();
$pre  = $wpdb->prefix;
$wpdb->prefix = 'lbpt' . wp_rand( 100, 999 ) . '_';
$tmp  = Liberonda_Privacy_Requests::table();
$wpdb->query( "CREATE TABLE $tmp LIKE $real" );
$wpdb->query( "ALTER TABLE $tmp DROP INDEX token, MODIFY token varchar(64) NOT NULL DEFAULT '', ADD KEY token (token)" );
foreach ( array( '', '', 'same', 'same' ) as $i => $token ) {
	$wpdb->insert( $tmp, array( 'reference' => "T$i", 'token' => $token, 'received_at' => '2026-01-01 00:00:00', 'due_at' => '2026-01-01 00:00:00' ) );
}
foreach ( array( 'converted', 'left alone the second time' ) as $what ) {
	Liberonda_Privacy_Requests::install();
	liberonda_privacy_eq( array( null, null, 'same', null ), $wpdb->get_col( "SELECT token FROM $tmp ORDER BY id" ), "tokens $what" );
	liberonda_privacy_eq( '0', $wpdb->get_row( "SHOW INDEX FROM $tmp WHERE Key_name = 'token'" )->Non_unique, "index $what" );
}
$wpdb->query( "DROP TABLE $tmp" );
Liberonda_Privacy_Requests::install();
liberonda_privacy_eq( 'token', $wpdb->get_row( "SHOW INDEX FROM $tmp WHERE Key_name = 'token' AND Non_unique = 0" )->Column_name, 'a new table has the unique index' );
$wpdb->query( "DROP TABLE $tmp" );
$wpdb->prefix = $pre;
Liberonda_Privacy_Requests::install();

$mails   = array();
$mail_ok = true;
add_filter( 'pre_wp_mail', function ( $skip, $mail ) use ( &$mails, &$mail_ok ) {
	$mails[] = $mail;
	return $mail_ok;
}, 10, 2 );
$last_to = function ( $to ) use ( &$mails ) {
	foreach ( array_reverse( $mails ) as $m ) {
		if ( $m['to'] === $to ) {
			return $m;
		}
	}
	return array( 'subject' => '', 'message' => '' );
};
$rest = function ( $method, $path, $body = array(), $query = array() ) {
	$r = new WP_REST_Request( $method, '/liberonda-privacy/v1' . $path );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	$r->set_query_params( $query );
	return rest_do_request( $r );
};

// The settings of the site stay untouched, even if a test stops half way.
$stored = array(
	'liberonda_privacy_requests'   => array(),
	'liberonda_privacy_profile'    => array(),
	'liberonda_privacy_consents'   => array(),
	'liberonda_privacy_texts'      => array(),
	'timezone_string' => 'Europe/Rome',
);
foreach ( array_keys( $stored ) as $name ) {
	add_filter( "pre_option_$name", function () use ( &$stored, $name ) {
		return $stored[ $name ];
	} );
	add_filter( "pre_update_option_$name", function ( $new, $old ) use ( &$stored, $name ) {
		$stored[ $name ] = $new;
		return $old;
	}, 10, 2 );
}
Liberonda_Privacy_Settings::flush();
$locale  = 'it_IT';
add_filter( 'locale', function () use ( &$locale ) {
	return $locale;
} );
add_filter( 'determine_locale', function () use ( &$locale ) {
	return $locale;
} );
Liberonda_Privacy_Settings::update( 'requests', array( 'notify_email' => 'owner@example.test' ) );
Liberonda_Privacy_Settings::update( 'profile', array( 'country' => 'IT', 'returns_days' => 14, 'sells_to' => 'consumers', 'returns_address' => 'Via Roma 1, Trieste' ) );
$first_id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . Liberonda_Privacy_Requests::table() );
$person   = 'lbp-test-' . wp_rand() . '@example.test';
$admin    = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];

/* ---------- dates ---------- */

$D = 'Liberonda_Privacy_Request_Dates';
liberonda_privacy_eq( '2026-09-30 21:59:59', $D::add_months( '2026-08-31 10:00:00', 1 ), 'one month from 31 August is 30 September' );
liberonda_privacy_eq( '2027-03-01 22:59:59', $D::add_months( '2027-01-31 10:00:00', 1 ), 'end of February on a Sunday moves to Monday' );
liberonda_privacy_eq( '2026-12-28 22:59:59', $D::add_months( '2026-11-25 10:00:00', 1 ), 'Christmas, St Stephen and the weekend are skipped' );
liberonda_privacy_eq( '2027-03-29', $D::easter( 2027 )->modify( '+1 day' )->format( 'Y-m-d' ), 'Easter Monday 2027' );
liberonda_privacy_eq( '2027-03-30 21:59:59', $D::add_days( '2027-03-15 09:00:00', 14 ), 'fourteen days ending on Easter Monday' );
liberonda_privacy_eq( '2026-07-15 21:59:59', $D::add_days( '2026-06-30 22:30:00', 14 ), 'the local day counts, not the UTC one' );
liberonda_privacy_eq( '25/12/2026, 11:05:09 (CET)', $D::format( '2026-12-25 10:05:09', 'it_IT', true ), 'Italian date with time and zone' );

/* ---------- texts ---------- */

foreach ( require LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/requests/texts.php' as $key => $t ) {
	preg_match_all( '/\{\w+\}/', $t['en'], $en );
	preg_match_all( '/\{\w+\}/', $t['it'], $it );
	sort( $en[0] );
	sort( $it[0] );
	liberonda_privacy_ok( '' !== $t['en'] && '' !== $t['it'] && $en[0] === $it[0], "both languages of $key use the same placeholders" );
	liberonda_privacy_eq( $t['it'], Liberonda_Privacy_Texts::builtin( $key, 'it' ), "$key is in the catalogue" );
}
liberonda_privacy_eq( 'recedere dal contratto qui', mb_strtolower( Liberonda_Privacy_Texts::get( 'wd_button', 'it_IT' ) ), 'statutory first label' );
liberonda_privacy_eq( 'conferma recesso', mb_strtolower( Liberonda_Privacy_Texts::get( 'wd_confirm', 'it_IT' ) ), 'statutory second label' );
liberonda_privacy_eq( 'withdraw from contract here', mb_strtolower( Liberonda_Privacy_Texts::get( 'wd_button', 'en_US' ) ), 'statutory first label in English' );
liberonda_privacy_eq( 'confirm withdrawal', mb_strtolower( Liberonda_Privacy_Texts::get( 'wd_confirm', 'en_US' ) ), 'statutory second label in English' );

/* ---------- request life cycle ---------- */

wp_set_current_user( 0 );
$row = Liberonda_Privacy_Requests::create_unverified( array( 'type' => 'access', 'name' => 'Anna <b>Neri</b>', 'email' => $person, 'message' => '', 'locale' => 'it_IT' ) );
liberonda_privacy_eq( 'unverified', $row['status'], 'a web request waits for the link' );
$m = $last_to( $person );
liberonda_privacy_ok( false !== strpos( $m['subject'], 'Conferma la tua richiesta' ), 'confirmation e-mail in Italian' );
liberonda_privacy_ok( false === strpos( $m['message'], 'Anna' ) && false === strpos( $m['message'], 'Neri' ), 'the message to an unproved address repeats nothing the sender typed' );
preg_match( '/liberonda_privacy_verify=(\w+)/', $m['message'], $token );
liberonda_privacy_ok( ! empty( $token[1] ), 'the e-mail carries the link' );
liberonda_privacy_ok( null === Liberonda_Privacy_Requests::by_token( 'wrong' ), 'a wrong token finds nothing' );
liberonda_privacy_ok( false === strpos( wp_json_encode( Liberonda_Privacy_Requests::get( $row['id'] ) ), $token[1] ), 'the token itself is not stored' );
$found = Liberonda_Privacy_Requests::by_token( $token[1] );
liberonda_privacy_eq( $row['id'], $found['id'], 'the token finds the request' );
$done = Liberonda_Privacy_Requests::verified( $found, 'email' );
liberonda_privacy_eq( 'new', $done['status'], 'verified request is new' );
liberonda_privacy_ok( null === Liberonda_Privacy_Requests::by_token( $token[1] ) && null === Liberonda_Privacy_Requests::verified( $found, 'email' ), 'the link works once' );
liberonda_privacy_eq( 'request-confirmed', get_post_status( $done['wp_request'] ), 'WordPress export job is ready and confirmed' );
liberonda_privacy_ok( false !== strpos( $last_to( 'owner@example.test' )['subject'], $done['reference'] ), 'the owner is told' );
liberonda_privacy_ok( false !== strpos( $last_to( $person )['subject'], $done['reference'] ), 'the person gets an acknowledgement' );
liberonda_privacy_ok( false === strpos( $last_to( $person )['message'], '<b>Neri' ), 'names are escaped in e-mails' );
liberonda_privacy_eq( Liberonda_Privacy_Request_Dates::add_months( $done['received_at'], 1 ), $done['due_at'], 'due in one month' );

$again = Liberonda_Privacy_Requests::create( array( 'type' => 'portability', 'name' => 'Anna', 'email' => $person, 'channel' => 'account' ) );
Liberonda_Privacy_Requests::start( $again );
liberonda_privacy_eq( $done['wp_request'], Liberonda_Privacy_Requests::get( $again['id'] )['wp_request'], 'an existing WordPress job is reused' );

liberonda_privacy_eq( 401, $rest( 'GET', '/requests' )->get_status(), 'the register is closed to visitors' );
wp_set_current_user( $admin->ID );
$bad = $rest( 'POST', '/requests/' . $done['id'], array( 'status' => 'refused' ) );
liberonda_privacy_eq( 400, $bad->get_status(), 'a refusal needs a reason' );
liberonda_privacy_eq( 400, $rest( 'POST', '/requests/' . $done['id'], array( 'status' => 'unverified' ) )->get_status(), 'an impossible move is rejected' );
$ext = $rest( 'POST', '/requests/' . $done['id'], array( 'status' => 'extended', 'reply' => 'Dati in più archivi.', 'note' => 'chiesto al fornitore' ) )->get_data();
liberonda_privacy_eq( 'extended', $ext['status'], 'extended' );
liberonda_privacy_eq( $D::iso( $D::add_months( $done['received_at'], 3 ) ), $ext['due_at'], 'two more months' );
liberonda_privacy_ok( false !== strpos( $last_to( $person )['message'], 'Dati in più archivi.' ), 'the reason is sent' );
liberonda_privacy_ok( false === strpos( $last_to( $person )['message'], 'chiesto al fornitore' ), 'the internal note is not sent' );
liberonda_privacy_eq( true, $ext['mail_sent'], 'the answer says the mail left' );
liberonda_privacy_ok( false !== strpos( $last_to( $person )['message'], '(Garante per la protezione dei dati personali, <a href="https://www.garanteprivacy.it"' ), 'the authority of the owner is named, with a link' );
$end = $rest( 'POST', '/requests/' . $done['id'], array( 'status' => 'done' ) )->get_data();
liberonda_privacy_ok( null !== $end['closed_at'] && array( 'in_progress' ) === $end['next'], 'done, can only be reopened' );
liberonda_privacy_ok( count( $end['log'] ) >= 6, 'every step is in the log' );

$manual = $rest( 'POST', '/requests', array( 'type' => 'erasure', 'name' => 'Lettera', 'email' => $person, 'channel' => 'letter', 'received_at' => '2026-08-31' ) );
$manual = $manual->get_data();
liberonda_privacy_eq( '2026-09-30T21:59:59Z', $manual['due_at'], 'the clock starts on the day the letter arrived' );
liberonda_privacy_ok( $manual['overdue'] && ! in_array( 'extended', $manual['next'], true ), 'overdue requests cannot be extended' );
liberonda_privacy_ok( ! empty( $manual['tool']['url'] ), 'link to the erase tool' );
liberonda_privacy_eq( 400, $rest( 'POST', '/requests', array( 'type' => 'erasure', 'name' => 'X', 'received_at' => '2999-01-01' ) )->get_status(), 'future dates are rejected' );
$list = $rest( 'GET', '/requests', array(), array( 'status' => 'overdue', 'search' => $person ) )->get_data();
liberonda_privacy_eq( array( $manual['id'] ), wp_list_pluck( $list['rows'], 'id' ), 'filter by overdue and search' );

$mails = array();
// The digest covers every open request, so the marks of the others are put back.
$marks = $wpdb->get_results( 'SELECT id, reminded FROM ' . Liberonda_Privacy_Requests::table() );
Liberonda_Privacy_Requests::remind();
liberonda_privacy_ok( false !== strpos( $last_to( 'owner@example.test' )['message'], $manual['reference'] ), 'reminder for the overdue request' );
$mails = array();
Liberonda_Privacy_Requests::remind();
liberonda_privacy_eq( 0, count( $mails ), 'one reminder is enough' );
foreach ( $marks as $m ) {
	Liberonda_Privacy_Requests::change( $m->id, array( 'reminded' => $m->reminded ) );
}

// The authority follows the country, in the language of the person. A country we do not know has none.
foreach ( array( 'ES' => 'https://www.aepd.es', 'FR' => 'https://www.cnil.fr', 'DE' => 'https://www.bfdi.bund.de', 'ZZ' => 'of your country' ) as $country => $says ) {
	Liberonda_Privacy_Settings::update( 'profile', array( 'country' => $country ) );
	$r = Liberonda_Privacy_Requests::create( array( 'type' => 'access', 'name' => 'Ann', 'email' => $person, 'locale' => 'en_US' ) );
	$rest( 'POST', '/requests/' . $r['id'], array( 'status' => 'refused', 'reply' => 'No.' ) );
	$text = $last_to( $person )['message'];
	liberonda_privacy_ok( false !== strpos( $text, $says ) && false === strpos( $text, 'garanteprivacy' ) && false === strpos( $text, '{authority}' ) && false === strpos( $text, '&lt;a' ), "right to complain in $country" );
}
liberonda_privacy_eq( array( 'x (https://a.example/?a=1&b=2)' ), array_slice( explode( "\n\n", Liberonda_Privacy_Request_Mail::plain( array( array( 'small', 'x (https://a.example/?a=1&b=2)', 'https://a.example/?a=1&b=2' ) ) ) ), 0, 1 ), 'plain text has the address as it is' );

/* ---------- complaints, United Kingdom ---------- */

$offers = function () use ( $rest ) {
	return array( in_array( 'complaint', Liberonda_Privacy_Requests::types(), true ), isset( ( (array) $rest( 'GET', '/requests' )->get_data()['types'] )['complaint'] ), false !== strpos( Liberonda_Privacy_Request_Form::render(), 'value="complaint"' ) );
};
Liberonda_Privacy_Settings::update( 'profile', array( 'country' => 'IT' ) );
liberonda_privacy_eq( array( false, false, false ), $offers(), 'complaints are not offered elsewhere' );
liberonda_privacy_eq( 400, $rest( 'POST', '/requests', array( 'type' => 'complaint', 'name' => 'X' ) )->get_status(), 'nor accepted' );
Liberonda_Privacy_Settings::update( 'profile', array( 'country' => 'GB' ) );
liberonda_privacy_eq( array( true, true, true ), $offers(), 'owners in the United Kingdom offer them everywhere' );
liberonda_privacy_eq( '2026-02-14 10:00:00', Liberonda_Privacy_Requests::due( 'complaint', '2026-01-15 10:00:00' ), 'thirty days, also when they end on a Saturday' );
$locale = 'en_GB';
$c      = Liberonda_Privacy_Requests::create( array( 'type' => 'complaint', 'name' => 'Ann', 'email' => $person, 'message' => 'Too many letters.', 'locale' => 'en_GB' ) );
Liberonda_Privacy_Requests::start( $c );
$ack = $last_to( $person )['message'];
liberonda_privacy_ok( false !== strpos( $ack, 'we received your complaint' ) && false === strpos( $ack, 'will reply by' ) && false !== strpos( $ack, 'Too many letters.' ), 'the complaint is acknowledged, without promising a date' );
liberonda_privacy_ok( false !== strpos( $last_to( 'owner@example.test' )['message'], 'presenta un reclamo' ) || false !== strpos( $last_to( 'owner@example.test' )['message'], 'complains about how you use' ), 'the owner reads what the law wants' );
$shape = $rest( 'GET', '/requests/' . $c['id'] )->get_data();
liberonda_privacy_ok( ! in_array( 'extended', $shape['next'], true ) && in_array( 'done', $shape['next'], true ), 'no more time for a complaint' );
liberonda_privacy_eq( 400, $rest( 'POST', '/requests/' . $c['id'], array( 'status' => 'extended', 'reply' => 'x' ) )->get_status(), 'not even by asking' );
$rest( 'POST', '/requests/' . $c['id'], array( 'status' => 'refused', 'reply' => 'No.' ) );
liberonda_privacy_ok( false !== strpos( $last_to( $person )['message'], 'ico.org.uk' ), 'the outcome names the authority' );
$locale = 'it_IT';
Liberonda_Privacy_Settings::update( 'profile', array( 'country' => 'IT' ) );
liberonda_privacy_ok( '' !== $rest( 'GET', '/requests/' . $c['id'] )->get_data()['type_label'] && 'complaint' !== $rest( 'GET', '/requests/' . $c['id'] )->get_data()['type_label'], 'an old complaint keeps its name after a move' );

/* ---------- consents ---------- */

$items = array(
	array( 'id' => 'liberonda_privacy_t_news', 'kind' => 'consent', 'purpose' => 'marketing', 'label' => array( 'it_IT' => 'Voglio la newsletter.' ), 'locations' => array( 'test' ) ),
	array( 'id' => 'liberonda_privacy_t_terms', 'kind' => 'agreement', 'purpose' => 'terms', 'label' => array( 'it_IT' => 'Accetto le condizioni.' ), 'locations' => array( 'test' ) ),
	array( 'id' => 'liberonda_privacy_t_old', 'kind' => 'consent', 'purpose' => 'third_party', 'label' => array( 'it_IT' => 'Cedi i dati a terzi.' ), 'locations' => array( 'test' ) ),
);
Liberonda_Privacy_Consents::save_all( $items );
wp_set_current_user( 0 );
Liberonda_Privacy_Records::log( Liberonda_Privacy_Consents::all(), array( 'liberonda_privacy_t_news' => true, 'liberonda_privacy_t_terms' => true, 'liberonda_privacy_t_old' => true ), array( 'source' => 'test_requests', 'email' => $person ) );
Liberonda_Privacy_Consents::delete( 'liberonda_privacy_t_old' );
$optional = Liberonda_Privacy_Account::optional_consents( $person );
liberonda_privacy_eq( array( 'liberonda_privacy_t_news', 'liberonda_privacy_t_old' ), array_map( function ( $c ) {
	return $c['item']['id'];
}, $optional ), 'optional consents include one whose item was deleted, not the terms' );
$w = Liberonda_Privacy_Requests::create( array( 'type' => 'withdraw_consent', 'name' => 'Anna', 'email' => $person ) );
Liberonda_Privacy_Requests::start( $w );
$state = Liberonda_Privacy_Records::state( $person );
liberonda_privacy_ok( 'withdrawn' === $state['liberonda_privacy_t_news']['action'] && 'withdrawn' === $state['liberonda_privacy_t_old']['action'] && 'given' === $state['liberonda_privacy_t_terms']['action'], 'an empty request withdraws all optional consents only' );
liberonda_privacy_ok( false !== strpos( $last_to( $person )['message'], 'Voglio la newsletter.' ), 'the person is told which' );

$uid = wp_insert_user( array( 'user_login' => 'liberonda_privacy_t_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'u' . $person, 'role' => 'subscriber' ) );
liberonda_privacy_eq( 401, $rest( 'POST', '/account/consent', array( 'item' => 'liberonda_privacy_t_news', 'given' => true ) )->get_status(), 'visitors cannot change consents' );
wp_set_current_user( $uid );
liberonda_privacy_eq( 403, $rest( 'POST', '/account/consent', array( 'item' => 'liberonda_privacy_t_news', 'given' => true ) )->get_status(), 'not before the address is proved' );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Records::state( 'u' . $person, $uid )['liberonda_privacy_t_news'] ), 'and nothing is recorded' );
update_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, 'u' . $person );
liberonda_privacy_eq( 200, $rest( 'POST', '/account/consent', array( 'item' => 'liberonda_privacy_t_news', 'given' => true ) )->get_status(), 'a user gives a consent' );
liberonda_privacy_eq( 'given', Liberonda_Privacy_Records::state( 'u' . $person, $uid )['liberonda_privacy_t_news']['action'], 'recorded as given' );
$rest( 'POST', '/account/consent', array( 'item' => 'liberonda_privacy_t_news', 'given' => false ) );
liberonda_privacy_eq( 'withdrawn', Liberonda_Privacy_Records::state( 'u' . $person, $uid )['liberonda_privacy_t_news']['action'], 'recorded as withdrawn' );
liberonda_privacy_eq( 400, $rest( 'POST', '/account/consent', array( 'item' => 'liberonda_privacy_t_terms', 'given' => false ) )->get_status(), 'terms cannot be withdrawn as a consent' );
$html = Liberonda_Privacy_Account::render( 'http://localhost/' );
liberonda_privacy_ok( false !== strpos( $html, 'Voglio la newsletter.' ) && false !== strpos( $html, 'Revocato' ), 'the account shows state and history' );

/* ---------- someone else's address ---------- */

// $uid has registered with the address of a person who used the site as a guest.
$victim = 'u' . $person;
Liberonda_Privacy_Records::log( Liberonda_Privacy_Consents::all(), array( 'liberonda_privacy_t_news' => true, 'liberonda_privacy_t_terms' => true ), array( 'source' => 'test_requests', 'source_title' => 'Segreto', 'email' => $victim, 'user_id' => 0 ) );
$secret = Liberonda_Privacy_Requests::create( array( 'type' => 'objection', 'name' => 'Vittima', 'email' => $victim ) );
delete_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL );
$user   = get_user_by( 'id', $uid );
$html   = Liberonda_Privacy_Account::render( 'http://localhost/' );
liberonda_privacy_ok( false === strpos( $html, 'Segreto' ) && false === strpos( $html, $secret['reference'] ), 'an account does not see what was recorded under its address without a login' );
liberonda_privacy_ok( false !== strpos( $html, 'account_address' ), 'and is told how to prove the address' );
liberonda_privacy_ok( false === strpos( $html, 'account_consents' ) && preg_match_all( '/role="switch"/', $html ) === preg_match_all( '/ disabled=/', $html ), 'the switches are locked until then' );
liberonda_privacy_eq( 0, Liberonda_Privacy_Account::owner_of( $victim ), 'the account does not own the address' );
wp_set_current_user( 0 );
liberonda_privacy_ok( ! Liberonda_Privacy_Account::confirmed_by_mail( $victim, $uid ), 'a link opened by somebody who is not logged in proves nothing for the account' );
wp_set_current_user( $uid );
liberonda_privacy_ok( Liberonda_Privacy_Account::confirmed_by_mail( $victim, $uid ), 'opened by the account itself it does' );
$html = Liberonda_Privacy_Account::render( 'http://localhost/' );
liberonda_privacy_ok( false !== strpos( $html, 'Segreto' ) && false !== strpos( $html, $secret['reference'] ), 'now everything is shown' );
wp_update_user( array( 'ID' => $uid, 'user_email' => 'new' . $victim ) );
wp_set_current_user( 0 );
wp_set_current_user( $uid );
liberonda_privacy_ok( ! Liberonda_Privacy_Account::is_verified( wp_get_current_user() ) && false === strpos( Liberonda_Privacy_Account::render( 'http://localhost/' ), 'Segreto' ), 'a changed address has to be proved again' );
wp_update_user( array( 'ID' => $uid, 'user_email' => $victim ) );
wp_set_current_user( 0 );
wp_set_current_user( $uid );

/* ---------- objection ---------- */

Liberonda_Privacy_Consents::save_all( array_merge( Liberonda_Privacy_Consents::all(), array( array( 'id' => 'liberonda_privacy_t_soft', 'kind' => 'objection', 'purpose' => 'marketing', 'label' => array( 'it_IT' => 'Non voglio e-mail su prodotti simili.' ), 'locations' => array( 'test' ) ) ) ) );
$events = array();
foreach ( array( 'given', 'withdrawn' ) as $event ) {
	add_action( "liberonda_privacy_consent_$event", function ( $item ) use ( &$events, $event ) {
		$events[] = $item['id'] . ' ' . $event;
	} );
}
$soft = function () use ( $uid ) {
	foreach ( Liberonda_Privacy_Account::optional_consents( '', $uid ) as $c ) {
		if ( 'liberonda_privacy_t_soft' === $c['item']['id'] ) {
			return $c['given'];
		}
	}
};
$switch = function ( $on ) use ( $rest ) {
	return $rest( 'POST', '/account/consent', array( 'item' => 'liberonda_privacy_t_soft', 'given' => $on ) )->get_status();
};
liberonda_privacy_ok( 200 === $switch( true ) && true === $soft(), 'an objection made in the account shows as on' );
delete_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL );
liberonda_privacy_ok( 403 === $switch( false ) && true === $soft() && ! in_array( 'liberonda_privacy_t_soft given', $events, true ), 'an unproved account cannot lift it' );
update_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, $victim );
Liberonda_Privacy_Records::log( array( Liberonda_Privacy_Consents::get( 'liberonda_privacy_t_soft' ) ), array( 'liberonda_privacy_t_soft' => false ), array( 'source' => 'test_requests', 'email' => $victim, 'user_id' => $uid ) );
liberonda_privacy_ok( true === $soft() && array( 'liberonda_privacy_t_soft withdrawn' ) === $events, 'an order with the box left empty does not undo it' );
liberonda_privacy_ok( 200 === $switch( false ) && false === $soft() && 'liberonda_privacy_t_soft given' === end( $events ), 'switching it off lifts it' );
liberonda_privacy_eq( 'lifted', Liberonda_Privacy_Records::state( '', $uid )['liberonda_privacy_t_soft']['action'], 'recorded as lifted' );
liberonda_privacy_ok( false !== strpos( Liberonda_Privacy_Account::render( 'http://localhost/' ), Liberonda_Privacy_Texts::get( 'ac_act_lifted' ) ), 'and named in the history' );

/* ---------- one switch for items that say the same ---------- */

$twin = function ( $id, $kind, $text, $more = array() ) {
	return $more + array( 'id' => $id, 'kind' => $kind, 'purpose' => 'marketing', 'label' => array( 'it_IT' => $text ), 'locations' => array( 'test' ) );
};
$before = Liberonda_Privacy_Consents::all();
Liberonda_Privacy_Consents::save_all( array(
	$twin( 'liberonda_privacy_t_off', 'consent', 'Mandami le novità.', array( 'active' => false ) ),
	$twin( 'liberonda_privacy_t_a', 'consent', 'Mandami le novità.' ),
	$twin( 'liberonda_privacy_t_b', 'consent', 'Mandami  le NOVITÀ.' ),
	$twin( 'liberonda_privacy_t_c', 'consent', 'Mandami gli sconti.' ),
	$twin( 'liberonda_privacy_t_d', 'consent', 'Mandami le novità.', array( 'purpose' => 'profiling' ) ),
	$twin( 'liberonda_privacy_t_x', 'objection', 'Niente e-mail.' ),
	$twin( 'liberonda_privacy_t_y', 'objection', 'Niente e-mail.' ),
) );
$tick = function ( $id ) use ( $victim, $uid ) {
	Liberonda_Privacy_Records::log( array( Liberonda_Privacy_Consents::get( $id ) ), array( $id => true ), array( 'source' => 'test_requests', 'source_title' => "da $id", 'email' => $victim, 'user_id' => $uid ) );
};
$shown = function () {
	preg_match_all( '/data-lbp-consent="([^"]+)"[^>]*>/', Liberonda_Privacy_Account::render( 'http://localhost/' ), $m );
	return array_combine( $m[1], array_map( function ( $tag ) {
		return false !== strpos( $tag, 'checked' );
	}, $m[0] ) );
};
$press = function ( $ids, $on ) use ( $rest, &$events ) {
	$events = array();
	$rest( 'POST', '/account/consent', array( 'item' => $ids, 'given' => $on ) );
	return $events;
};
$off = array( 'liberonda_privacy_t_a,liberonda_privacy_t_b' => false, 'liberonda_privacy_t_c' => false, 'liberonda_privacy_t_d' => false, 'liberonda_privacy_t_x,liberonda_privacy_t_y' => false );
liberonda_privacy_eq( $off, array_intersect_key( $shown(), $off ), 'same purpose, kind and text share a switch, others do not' );
$tick( 'liberonda_privacy_t_b' );
liberonda_privacy_eq( array( 'liberonda_privacy_t_a,liberonda_privacy_t_b' => true ) + $off, array_intersect_key( $shown(), $off ), 'on when any of them stands' );
$tick( 'liberonda_privacy_t_a' );
$tick( 'liberonda_privacy_t_off' );
$group = 'liberonda_privacy_t_a,liberonda_privacy_t_off,liberonda_privacy_t_b';
liberonda_privacy_ok( true === $shown()[ $group ], 'the item in use comes first, one that is switched off but stands is included' );
liberonda_privacy_eq( array( 'liberonda_privacy_t_a withdrawn', 'liberonda_privacy_t_off withdrawn', 'liberonda_privacy_t_b withdrawn' ), $press( $group, false ), 'off withdraws each one that stands, with its own event' );
$state = Liberonda_Privacy_Records::state( $victim, $uid );
liberonda_privacy_eq( array( 'withdrawn', 'withdrawn', 'withdrawn' ), array( $state['liberonda_privacy_t_a']['action'], $state['liberonda_privacy_t_b']['action'], $state['liberonda_privacy_t_off']['action'] ), 'and its own record' );
liberonda_privacy_eq( array(), $press( $group, false ), 'nothing is recorded twice' );
liberonda_privacy_eq( array( 'liberonda_privacy_t_a given' ), $press( $group, true ), 'on records the item shown, only' );
liberonda_privacy_eq( array( 'liberonda_privacy_t_a withdrawn' ), $press( $group, false ), 'off again ends that one only' );
liberonda_privacy_ok( false !== strpos( Liberonda_Privacy_Account::render( 'http://localhost/' ), 'da liberonda_privacy_t_a' ) && false !== strpos( Liberonda_Privacy_Account::render( 'http://localhost/' ), 'da liberonda_privacy_t_b' ), 'the history shows every record' );
$pair = 'liberonda_privacy_t_x,liberonda_privacy_t_y';
$tick( 'liberonda_privacy_t_y' );
liberonda_privacy_ok( true === $shown()[ $pair ], 'an objection to one of them shows as on' );
liberonda_privacy_eq( array( 'liberonda_privacy_t_y given' ), $press( $pair, false ), 'off lifts the one that stands' );
liberonda_privacy_eq( array( 'liberonda_privacy_t_x withdrawn', 'liberonda_privacy_t_y withdrawn' ), $press( $pair, true ), 'on objects to all, so no list goes on writing' );
liberonda_privacy_eq( array( 'liberonda_privacy_t_x given', 'liberonda_privacy_t_y given' ), $press( $pair, false ), 'off lifts all' );
Liberonda_Privacy_Consents::save_all( $before );

/* ---------- withdrawal ---------- */

if ( function_exists( 'wc_get_order' ) ) {
	WC()->mailer();
	$product = function ( $name, $virtual = false ) {
		$p = new WC_Product_Simple();
		$p->set_name( $name );
		$p->set_regular_price( '10' );
		$p->set_virtual( $virtual );
		$p->save();
		return $p;
	};
	$mug     = $product( 'Tazza di prova' );
	$cheese  = $product( 'Formaggio di prova' );
	$engrave = $product( 'Targa di prova' );
	$pdf     = $product( 'PDF di prova', true );
	$cat     = wp_insert_term( 'lbp-freschi-' . wp_rand(), 'product_cat' )['term_id'];
	$sub     = wp_insert_term( 'lbp-formaggi-' . wp_rand(), 'product_cat', array( 'parent' => $cat ) )['term_id'];
	update_term_meta( $cat, Liberonda_Privacy_Withdrawal::META, 'perishable' );
	wp_set_object_terms( $cheese->get_id(), array( $sub ), 'product_cat' );
	update_post_meta( $engrave->get_id(), Liberonda_Privacy_Withdrawal::META, 'custom_made' );
	update_post_meta( $pdf->get_id(), Liberonda_Privacy_Withdrawal::META, 'digital' );

	$orders = array();
	$order  = function ( $lines, $status = 'processing', $email = null ) use ( &$orders, $person ) {
		$o = wc_create_order();
		foreach ( $lines as $l ) {
			$o->add_product( $l[0], $l[1] );
		}
		$o->set_billing_first_name( 'Anna' );
		$o->set_billing_last_name( 'Neri' );
		$o->set_billing_email( $email ? $email : $person );
		$o->calculate_totals();
		$o->set_status( $status );
		$o->save();
		$orders[] = $o;
		return $o;
	};
	$record = function ( $o, $items, $extra = array() ) use ( $person ) {
		$_SERVER['REMOTE_ADDR'] = isset( $extra['ip'] ) ? $extra['ip'] : long2ip( wp_rand( 167772160, 184549375 ) );
		$row = Liberonda_Privacy_Withdrawal::store( $extra + array( 'order' => $o, 'number' => '', 'name' => 'Anna Neri', 'email' => $person, 'items' => $items, 'items_text' => '', 'via' => 'link', 'uuid' => wp_generate_uuid4() ) );
		Liberonda_Privacy_Withdrawal::deliver( $row['id'] );
		return Liberonda_Privacy_Requests::get( $row['id'] );
	};

	liberonda_privacy_eq( 'perishable', Liberonda_Privacy_Withdrawal::reason( $cheese->get_id() ), 'exception inherited from the parent category' );
	update_post_meta( $cheese->get_id(), Liberonda_Privacy_Withdrawal::META, 'none' );
	liberonda_privacy_eq( '', Liberonda_Privacy_Withdrawal::reason( $cheese->get_id() ), 'the product can override its category' );
	delete_post_meta( $cheese->get_id(), Liberonda_Privacy_Withdrawal::META );

	$o = $order( array( array( $mug, 3 ), array( $cheese, 1 ) ) );
	liberonda_privacy_eq( '', Liberonda_Privacy_Withdrawal::deadline( $o ), 'no deadline before delivery' );
	liberonda_privacy_ok( Liberonda_Privacy_Withdrawal::available( $o ), 'open from the moment of the order' );
	$o->set_status( 'completed' );
	$o->set_date_completed( '2026-06-01T10:00:00' );
	$o->save();
	liberonda_privacy_eq( $D::add_days( gmdate( 'Y-m-d H:i:s', $o->get_date_completed()->getTimestamp() ), 28 ), Liberonda_Privacy_Withdrawal::deadline( $o ), 'completed plus transit plus fourteen days' );
	liberonda_privacy_ok( Liberonda_Privacy_Withdrawal::is_late( $o ) && ! Liberonda_Privacy_Withdrawal::available( $o ), 'closed after the period' );
	$o->update_meta_data( Liberonda_Privacy_Withdrawal::META_DELIVERED, gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ) );
	$o->save();
	liberonda_privacy_ok( Liberonda_Privacy_Withdrawal::available( $o ), 'the delivery date has priority' );

	$digital = $order( array( array( $pdf, 1 ) ) );
	liberonda_privacy_ok( '' !== Liberonda_Privacy_Withdrawal::deadline( $digital ), 'digital content counts from the order' );
	liberonda_privacy_ok( Liberonda_Privacy_Withdrawal::available( $digital ), 'digital content without waiver can be withdrawn' );
	$waiver = Liberonda_Privacy_Consents::sanitize( array( 'id' => 'digital_content_waiver', 'kind' => 'declaration', 'label' => array( 'it_IT' => 'Subito' ) ) );
	Liberonda_Privacy_Records::log( array( $waiver ), array( 'digital_content_waiver' => true ), array( 'source' => 'test_requests', 'object_id' => $digital->get_id(), 'email' => $person ) );
	liberonda_privacy_ok( Liberonda_Privacy_Withdrawal::available( $digital ), 'an entry of another form with the same number does not count' );
	Liberonda_Privacy_Records::log( array( $waiver ), array( 'digital_content_waiver' => true ), array( 'source' => 'woocommerce_checkout', 'object_id' => $digital->get_id(), 'email' => $person ) );
	liberonda_privacy_ok( ! Liberonda_Privacy_Withdrawal::available( $digital ), 'with the waiver on record it cannot' );
	liberonda_privacy_ok( ! Liberonda_Privacy_Withdrawal::available( $order( array( array( $engrave, 1 ) ) ) ), 'personalised goods are excluded' );
	liberonda_privacy_ok( ! Liberonda_Privacy_Withdrawal::available( $order( array( array( $mug, 1 ) ), 'cancelled' ) ), 'cancelled orders are closed' );

	parse_str( wp_parse_url( Liberonda_Privacy_Withdrawal::link( $o ), PHP_URL_QUERY ), $q );
	liberonda_privacy_eq( $o->get_id(), Liberonda_Privacy_Withdrawal::from_link( $q['liberonda_privacy_order'] )->get_id(), 'signed link opens the order' );
	liberonda_privacy_ok( null === Liberonda_Privacy_Withdrawal::from_link( $digital->get_id() . strstr( $q['liberonda_privacy_order'], '.' ) ), 'a signature works for one order only' );

	$lines  = array_keys( $o->get_items() );
	$total  = $o->get_total();
	$mails  = array();
	$r      = $record( $o, array( $lines[0] => 2, $lines[1] => 1 ) );
	liberonda_privacy_eq( array( 2 ), wp_list_pluck( $r['data']['items'], 'qty' ), 'partial quantity recorded, excluded product ignored' );
	$ack = $last_to( $person );
	liberonda_privacy_ok( false !== strpos( $ack['subject'], 'Avviso di ricevimento' ), 'acknowledgement sent at once' );
	liberonda_privacy_ok( false !== strpos( $ack['message'], '2 × Tazza di prova' ) && false !== strpos( $ack['message'], $D::format( $r['received_at'], 'it_IT', true ) ), 'with content, date and time' );
	liberonda_privacy_eq( $D::add_days( $r['received_at'], 14 ), $r['due_at'], 'refund due in fourteen days' );
	liberonda_privacy_eq( hash( 'sha256', $r['statement'] ), $r['statement_hash'], 'the statement is sealed with a hash' );
	$o = wc_get_order( $o->get_id() );
	liberonda_privacy_eq( $r['reference'], $o->get_meta( Liberonda_Privacy_Withdrawal::META_REQUEST ), 'order flagged' );
	liberonda_privacy_ok( $o->get_total() === $total && 0 === count( $o->get_refunds() ) && 'completed' === $o->get_status(), 'no refund and no status change' );
	liberonda_privacy_eq( 1, Liberonda_Privacy_Withdrawal::items( $o )[ $lines[0] ]['left'], 'one piece is left' );
	Liberonda_Privacy_Settings::update( 'requests', array( 'withdrawal_status' => 1 ) );
	$record( $o, array( $lines[0] => 9 ) );
	$o = wc_get_order( $o->get_id() );
	liberonda_privacy_eq( 0, Liberonda_Privacy_Withdrawal::items( $o )[ $lines[0] ]['left'], 'never more than what is left' );

	$whole = $order( array( array( $mug, 1 ) ) );
	$record( $whole, array( key( $whole->get_items() ) => 1 ) );
	liberonda_privacy_eq( 'withdrawal', wc_get_order( $whole->get_id() )->get_status(), 'optional status when the whole order is withdrawn' );
	wc_create_refund( array( 'order_id' => $whole->get_id(), 'amount' => 5 ) );
	liberonda_privacy_ok( false !== strpos( Liberonda_Privacy_Requests::get( Liberonda_Privacy_Requests::for_order( $whole->get_id() )[0]['id'] )['log'], '"refund"' ), 'a refund appears in the request log' );

	$guest = $order( array( array( $mug, 2 ) ) );
	$ok    = $record( null, array(), array( 'number' => '#' . $guest->get_order_number(), 'via' => 'guest' ) );
	liberonda_privacy_eq( $guest->get_id(), (int) $ok['order_id'], 'guest matched by number and e-mail' );
	liberonda_privacy_ok( false === strpos( $ok['statement'], 'Tazza di prova' ), 'nothing about the order is revealed to a guest' );

	// What happens next depends on the products, but only for who has proved to be the customer.
	$next = function ( $row ) {
		return Liberonda_Privacy_Withdrawal::next_text( $row );
	};
	$engraving = $product( 'Corso di prova', true );
	$both      = $order( array( array( $mug, 1 ), array( $engraving, 1 ) ) );
	$ids       = array_keys( $both->get_items() );
	liberonda_privacy_eq( 'wd_next_no_goods', $next( $record( $both, array( $ids[1] => 1 ) ) ), 'only a service: nothing to send back' );
	$sent = $last_to( $person )['message'];
	liberonda_privacy_ok( false !== strpos( $sent, 'tratteniamo solo la parte già svolta' ) && false === strpos( $sent, 'Rispedisci' ) && false === strpos( $sent, 'Via Roma 1' ), 'its message has no return and no address' );
	liberonda_privacy_eq( 'wd_next', $next( $record( $both, array( $ids[0] => 1 ) ) ), 'the product has to come back' );
	liberonda_privacy_ok( false !== strpos( $last_to( $person )['message'], 'Rispedisci i prodotti' ) && false !== strpos( $last_to( $person )['message'], 'Via Roma 1' ), 'its message says where' );
	liberonda_privacy_eq( 'wd_next_any', $next( $ok ), 'a guest who matches an order reads the neutral text' );
	$stranger = $record( null, array(), array( 'number' => '99999996', 'via' => 'guest', 'email' => 'next' . $person ) );
	liberonda_privacy_eq( 'wd_next_any', $next( $stranger ), 'and so does one who matches none' );
	liberonda_privacy_ok( false !== strpos( $last_to( 'next' . $person )['message'], 'Se hai ricevuto dei prodotti' ), 'in the message too' );
	liberonda_privacy_eq( 'wd_next', $next( array( 'identity' => 'link', 'data' => array( 'items' => array( array( 'id' => 1, 'qty' => 1 ) ) ) ) ), 'rows of earlier versions count as products' );

	$other = $order( array( array( $mug, 1 ) ), 'processing', 'other' . $person );
	$mails = array();
	$claim = $record( null, array(), array( 'number' => (string) $other->get_id(), 'via' => 'guest' ) );
	liberonda_privacy_eq( array( 'other_email' ), $claim['data']['flags'], 'wrong address is flagged' );
	liberonda_privacy_ok( 0 === (int) $claim['order_id'] && '' === wc_get_order( $other->get_id() )->get_meta( Liberonda_Privacy_Withdrawal::META_REQUEST ), 'the order is not marked as withdrawn' );
	liberonda_privacy_ok( '' === $last_to( 'other' . $person )['subject'] && '' !== $last_to( $person )['subject'], 'the customer of the order gets no message from a stranger' );
	$notes = function () use ( $other ) {
		return count( wc_get_order_notes( array( 'order_id' => $other->get_id() ) ) );
	};
	$n     = $notes();
	$record( null, array(), array( 'number' => (string) $other->get_id(), 'via' => 'guest' ) );
	liberonda_privacy_eq( $n, $notes(), 'one note per order and day' );

	// Hostile text.
	$evil  = 'evil' . $person;
	$bad   = $record( null, array(), array( 'number' => '99999997', 'via' => 'guest', 'email' => $evil, 'name' => 'Vinci su https://premi.example/x ' . str_repeat( 'a', 100 ), 'items_text' => 'Vai su www.premi.example e http://premi.example/y ' . str_repeat( 'b', 500 ) ) );
	$sent  = $last_to( $evil )['message'];
	liberonda_privacy_ok( '' !== $sent && false === strpos( $sent, 'premi.example' ) && substr_count( $sent, 'a' ) + substr_count( $sent, 'b' ) < 900 && false !== strpos( $sent, 'Ciao,' ), 'no usable links, no long texts and no name in the greeting' );
	liberonda_privacy_ok( false !== strpos( $bad['statement'], 'https://premi.example/x' ) && hash( 'sha256', $bad['statement'] ) === $bad['statement_hash'], 'the register keeps the statement as it was sent' );
	liberonda_privacy_ok( false !== strpos( $sent, $evil ), 'the address of the recipient stays readable' );
	$mails = array();
	for ( $i = 0; $i < 6; $i++ ) {
		$last = $record( null, array(), array( 'number' => '9999990' . $i, 'via' => 'guest', 'email' => $evil ) );
	}
	liberonda_privacy_eq( 4, count( wp_list_filter( $mails, array( 'to' => $evil ) ) ), 'five messages a day to one address' );
	liberonda_privacy_ok( $last && in_array( 'mail_later', $last['data']['flags'], true ), 'the statement is accepted anyway, and the owner knows that no message left' );
	for ( $i = 0; $i < 25; $i++ ) {
		$record( null, array(), array( 'number' => '888' . $i, 'via' => 'guest', 'email' => "m$i$person" ) );
	}
	$mails = array();
	$record( null, array(), array( 'number' => '777', 'via' => 'guest', 'email' => 'm25' . $person ) );
	liberonda_privacy_ok( '' === $last_to( 'owner@example.test' )['subject'] && '' !== $last_to( 'm25' . $person )['subject'], 'statements without an order cannot flood the owner' );
	$real_one = $order( array( array( $mug, 1 ) ) );
	$record( null, array(), array( 'number' => $real_one->get_order_number(), 'via' => 'guest' ) );
	liberonda_privacy_ok( '' !== $last_to( 'owner@example.test' )['subject'], 'a real withdrawal is always reported' );

	// A shop with its own numbers: the ID in the database is not the number of the order.
	$own_number = function ( $number, $o ) use ( $other, $real_one ) {
		return in_array( $o->get_id(), array( $other->get_id(), $real_one->get_id() ), true ) ? 'A-' . $o->get_id() : $number;
	};
	add_filter( 'woocommerce_order_number', $own_number, 10, 2 );
	liberonda_privacy_eq( array( 'no_match' ), $record( null, array(), array( 'number' => (string) $other->get_id(), 'via' => 'guest', 'email' => 'id' . $person ) )['data']['flags'], 'the ID alone finds nothing' );
	liberonda_privacy_eq( $real_one->get_id(), (int) $record( null, array(), array( 'number' => '#a-' . $real_one->get_id(), 'via' => 'guest' ) )['order_id'], 'the number on the order does' );
	remove_filter( 'woocommerce_order_number', $own_number, 10 );

	// The same confirmation twice, and a server that stopped before the messages left.
	$uuid = wp_generate_uuid4();
	$in   = array( 'order' => null, 'number' => '1', 'name' => 'A', 'email' => 'twice' . $person, 'items' => array(), 'items_text' => '', 'via' => 'guest', 'uuid' => $uuid );
	$one  = Liberonda_Privacy_Withdrawal::store( $in );
	$two  = Liberonda_Privacy_Withdrawal::store( $in );
	liberonda_privacy_ok( $one['id'] === $two['id'] && ! empty( $two['existing'] ) && empty( $one['existing'] ), 'one confirmation is one statement' );
	liberonda_privacy_ok( wp_next_scheduled( Liberonda_Privacy_Withdrawal::HOOK, array( (int) $one['id'] ) ) > time(), 'a second attempt is planned' );
	$mails = array();
	do_action( Liberonda_Privacy_Withdrawal::HOOK, (int) $one['id'] );
	do_action( Liberonda_Privacy_Withdrawal::HOOK, (int) $one['id'] );
	liberonda_privacy_eq( 1, count( wp_list_filter( $mails, array( 'to' => 'twice' . $person ) ) ), 'and sends one acknowledgement' );
	liberonda_privacy_ok( ! wp_next_scheduled( Liberonda_Privacy_Withdrawal::HOOK, array( (int) $one['id'] ) ), 'the plan is cancelled afterwards' );
	liberonda_privacy_eq( $one['reference'], Liberonda_Privacy_Requests::by_receipt( Liberonda_Privacy_Requests::receipt( $one ) )['reference'], 'the receipt opens its statement' );
	liberonda_privacy_ok( null === Liberonda_Privacy_Requests::by_receipt( $one['reference'] . '.' . str_repeat( '0', 32 ) ) && null === Liberonda_Privacy_Requests::by_receipt( $one['reference'] ), 'a receipt needs its signature' );

	$none = $record( null, array(), array( 'number' => '99999999', 'via' => 'guest', 'email' => $claim['email'] ) );
	$none['data']['flags'] = array_values( array_diff( $none['data']['flags'], array( 'mail_later' ) ) ); // Over the daily limit by now.
	liberonda_privacy_eq( array( 'no_match' ), $none['data']['flags'], 'an unknown order is accepted and flagged' );
	$clean = function ( $text ) {
		return preg_replace( '/\d+/', 'N', $text );
	};
	liberonda_privacy_eq( $clean( $claim['statement'] ), $clean( $none['statement'] ), 'the visitor sees the same in both cases' );

	$mail_ok = false;
	$failed  = $record( null, array(), array( 'number' => '99999998', 'via' => 'guest', 'email' => 'failed' . $person ) );
	$mail_ok = true;
	liberonda_privacy_ok( in_array( 'mail_failed', $failed['data']['flags'], true ), 'a failed acknowledgement is flagged' );

	/* What a stranger can do with the public form. */

	$fresh = function () use ( &$mails, $wpdb ) {
		$mails = array();
		$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\_n\\_%'" );
	};
	$to    = function ( $email ) use ( &$mails ) {
		return count( wp_list_filter( $mails, array( 'to' => $email ) ) );
	};
	$guest_says = function ( $email, $number, $extra = array() ) use ( $record ) {
		return $record( null, array(), $extra + array( 'number' => (string) $number, 'via' => 'guest', 'email' => $email ) );
	};
	$page  = new ReflectionMethod( 'Liberonda_Privacy_Withdrawal_Form', 'receipt_html' );
	$page->setAccessible( true );
	$says  = function ( $row ) use ( $page ) {
		preg_match( '/role="status".*?<\/div>/s', $page->invoke( null, $row ), $m );
		return preg_replace( '/\d+/', 'N', $m[0] );
	};

	// Links: whatever is joined, no mail program can find one.
	foreach ( array(
		'http:www.//203.0.113.5/login', 'http:www.//evil.example/x', 'hthttp://tp://evil.example', '//evil.example/x', '//203.0.113.5', '203.0.113.5/login', 'HTTPS:\\\\evil.example',
		'www.www.evil.example', 'www.3com.example', 'ftp://evil.example', 'mailto:x@evil.example', 'tel:+39123', "evil\u{200B}.example", "evil.\u{2060}example", "evil\u{3002}example", 'javascript:alert(1)', 'a.example.a.example',
	) as $text ) {
		$safe = Liberonda_Privacy_Request_Mail::harmless( $text );
		liberonda_privacy_ok( ! preg_match( '~//|\\\\\\\\|\b[a-z][a-z0-9+.-]*:\S|\bwww\.\S|\S[.\x{3002}]\p{L}{2}|(\d+\.){3}\d~iu', $safe ), "no link is left of $text: $safe" );
		liberonda_privacy_eq( $safe, Liberonda_Privacy_Request_Mail::harmless( $safe ), 'and a second pass changes nothing' );
	}
	foreach ( array( "evil.\u{0915}\u{0949}\u{092E}", "evil.\u{092D}\u{093E}\u{0930}\u{0924}", "evil.c\u{0301}om", "evil.\u{034F}com", "evil.\u{180E}com", "evil.\u{FE0F}com", "evil\u{034F}.\u{3164}com", "evil\u{2024}com", "evil\u{FE52}com", "evil.\x01com" ) as $text ) {
		$safe = Liberonda_Privacy_Request_Mail::harmless( $text );
		liberonda_privacy_ok( (bool) preg_match( '/^evil[.\x{2024}\x{FE52}] [\p{L}\p{M}]+$/u', $safe ), 'also with other scripts and invisible signs: ' . rawurlencode( $text ) );
	}
	liberonda_privacy_eq( 'a@shop.example, a@shop. example. evil. example', Liberonda_Privacy_Request_Mail::harmless( 'a@shop.example, a@shop.example.evil.example', 'a@shop.example' ), 'the address of the recipient is kept only on its own' );
	liberonda_privacy_eq( 'Taglia 2.5, ore 10:30, 1/2', Liberonda_Privacy_Request_Mail::harmless( 'Taglia 2.5, ore 10:30, 1/2' ), 'ordinary text stays as it is' );

	$fresh();
	$big = $guest_says( 'big' . $person, str_repeat( '9', 5000 ), array( 'name' => str_repeat( 'n', 100000 ), 'items_text' => str_repeat( 'i', 100000 ) ) );
	liberonda_privacy_ok( strlen( $big['statement'] ) < 1200 && false !== strpos( $last_to( 'big' . $person )['message'], str_repeat( 'i', 500 ) ), 'the statement is short, and all of it is in the acknowledgement' );
	$got = 0;
	for ( $i = 0; $i < 25; $i++ ) {
		$guest_says( "one$i$person", 'X', array( 'ip' => '198.51.100.7' ) );
		$got += $to( "one$i$person" );
	}
	liberonda_privacy_eq( 10, $got, 'one sender reaches ten strangers a day' );
	for ( $i = 0; $i < 50; $i++ ) {
		$guest_says( "all$i$person", 'X' );
		$got += $to( "all$i$person" );
	}
	liberonda_privacy_eq( 49, $got, 'all senders together fifty, with the first statement above' );

	// Whether an order exists, also when the limits are reached.
	$known = $order( array( array( $mug, 2 ) ), 'processing', 'known' . $person );
	$fresh();
	$seen  = array();
	for ( $i = 0; $i < 7; $i++ ) {
		$seen[] = $says( $guest_says( 'known' . $person, '88888' . $i ) );
		$seen[] = $says( $guest_says( 'known' . $person, $known->get_order_number(), array( 'items_text' => 'x' ) ) );
	}
	liberonda_privacy_ok( 1 === count( array_unique( $seen ) ) && 10 === $to( 'known' . $person ), 'the page is the same with and without the order, before and after the limit' );

	// The customer comes after the stranger.
	$left = function ( $o ) {
		return array_sum( wp_list_pluck( Liberonda_Privacy_Withdrawal::items( wc_get_order( $o->get_id() ) ), 'left' ) );
	};
	$guest_says( 'known' . $person, $known->get_order_number(), array( 'name' => 'Chiunque' ) );
	liberonda_privacy_ok( 2 === $left( $known ) && 'processing' === wc_get_order( $known->get_id() )->get_status(), 'a stranger takes nothing away and does not change the status' );
	$before = $to( 'known' . $person );
	$theirs = $record( $known, array( key( $known->get_items() ) => 2 ), array( 'email' => 'known' . $person ) );
	liberonda_privacy_ok( $before + 1 === $to( 'known' . $person ) && false !== strpos( $theirs['log'], '"acknowledged"' ), 'the customer gets the acknowledgement all the same' );
	liberonda_privacy_ok( 0 === $left( $known ) && 'withdrawal' === wc_get_order( $known->get_id() )->get_status(), 'and the statement counts' );
	$closed = $order( array( array( $mug, 1 ) ), 'cancelled', 'known' . $person );
	$record( $closed, array( key( $closed->get_items() ) => 1 ), array( 'email' => 'known' . $person ) );
	liberonda_privacy_eq( 'cancelled', wc_get_order( $closed->get_id() )->get_status(), 'a closed order is not opened again' );
	$mine = $order( array( array( $mug, 1 ) ), 'processing', 'known' . $person );
	$mine->set_customer_id( $uid );
	$mine->save();
	wp_set_current_user( $uid );
	liberonda_privacy_eq( 'account', $guest_says( 'known' . $person, $mine->get_order_number() )['identity'], 'a customer who types the number while logged in is known' );
	wp_set_current_user( 0 );

	// Only the customer, or who has the key of the order, gets the personal link.
	$shown = function ( $o, $key = null ) {
		$entry = new ReflectionProperty( 'Liberonda_Privacy_Withdrawal_Form', 'shown' );
		$entry->setAccessible( true );
		$entry->setValue( null, array() );
		unset( $_GET['key'] );
		if ( null !== $key ) {
			$_GET['key'] = $key;
		}
		ob_start();
		do_action( 'woocommerce_order_details_after_order_table', $o );
		unset( $_GET['key'] );
		return ob_get_clean();
	};
	$actions = function ( $o ) {
		return apply_filters( 'woocommerce_my_account_my_orders_actions', array(), $o );
	};
	$mine = $order( array( array( $mug, 1 ) ), 'processing', 'known' . $person );
	$mine->set_customer_id( $uid );
	$mine->save();
	liberonda_privacy_ok( false !== strpos( $shown( $mine ), 'lbp-rq__button' ) && false === strpos( $shown( $mine ), 'liberonda_privacy_order' ) && ! $actions( $mine ), 'order tracking page: a button, but not the personal link' );
	liberonda_privacy_ok( false === strpos( $shown( $mine, 'wc_order_wrong' ), 'liberonda_privacy_order' ) && false === strpos( $shown( $mine, array( $mine->get_order_key() ) ), 'liberonda_privacy_order' ), 'nor with a wrong key' );
	liberonda_privacy_ok( false !== strpos( $shown( $mine, $mine->get_order_key() ), 'liberonda_privacy_order' ), 'the order received page of a guest has it' );
	wp_set_current_user( $admin->ID );
	liberonda_privacy_ok( false === strpos( $shown( $mine ), 'liberonda_privacy_order' ), 'another account does not' );
	wp_set_current_user( $uid );
	liberonda_privacy_ok( false !== strpos( $shown( $mine ), 'liberonda_privacy_order' ) && $actions( $mine ), 'the account of the customer does' );
	wp_set_current_user( 0 );

	// One order gives as many statements as it has pieces, and not too many in a day.
	$fresh();
	$state = function ( $o ) {
		return Liberonda_Privacy_Withdrawal::store( array( 'order' => $o, 'number' => '', 'name' => 'A', 'email' => 'x@example.test', 'items' => array( key( $o->get_items() ) => 1 ), 'items_text' => '', 'via' => 'link', 'uuid' => wp_generate_uuid4() ) );
	};
	$few   = $order( array( array( $mug, 2 ) ), 'processing', 'few' . $person );
	$again = array( 'order' => $few, 'number' => '', 'name' => 'A', 'email' => 'x@example.test', 'items' => array( key( $few->get_items() ) => 1 ), 'items_text' => '', 'via' => 'link', 'uuid' => wp_generate_uuid4() );
	$one   = Liberonda_Privacy_Withdrawal::store( $again );
	$rest_ = $state( $few );
	liberonda_privacy_ok( is_array( $one ) && is_array( $rest_ ) && 0 === $left( $few ), 'a piece today and the rest later' );
	liberonda_privacy_ok( is_wp_error( $state( $few ) ) && 2 === count( Liberonda_Privacy_Requests::for_order( $few->get_id() ) ), 'nothing left: no further statement' );
	liberonda_privacy_eq( $one['id'], Liberonda_Privacy_Withdrawal::store( $again )['id'], 'pressing the button twice still shows the first' );
	$lots = $order( array( array( $mug, 40 ) ), 'processing', 'lots' . $person );
	$took = 0;
	for ( $i = 0; $i < 35; $i++ ) {
		$took += is_array( $state( $lots ) ) ? 1 : 0;
	}
	liberonda_privacy_eq( 30, $took, 'thirty statements a day for one order' );
	$fresh();
	liberonda_privacy_ok( is_array( $state( $lots ) ), 'and more the next day' );

	// How many acknowledgements a sender still gets must not depend on whether an order matched.
	$after = array();
	foreach ( array( $lots->get_order_number(), 'nothing' ) as $number ) {
		$fresh();
		$guest_says( 'lots' . $person, $number, array( 'ip' => '198.51.100.9' ) );
		for ( $i = 0; $i < 12; $i++ ) {
			$guest_says( "orac$i$person", 'X', array( 'ip' => '198.51.100.9' ) );
		}
		$after[] = count( $mails ) - $to( 'owner@example.test' ) - $to( 'lots' . $person );
	}
	liberonda_privacy_eq( array( 9, 9 ), $after, 'the limit of a sender says nothing about orders' );

	// The shop could not be written to.
	$fresh();
	$mail_ok = false;
	$few2    = $order( array( array( $mug, 1 ) ), 'processing', 'few2' . $person );
	$untold  = $record( $few2, array( key( $few2->get_items() ) => 1 ), array( 'email' => 'few2' . $person ) );
	$mail_ok = true;
	liberonda_privacy_eq( 3, (int) $untold['owed'], 'both messages stay due' );
	$mails = array();
	Liberonda_Privacy_Withdrawal::tell_held();
	liberonda_privacy_ok( 1 === $to( 'owner@example.test' ) && 1 === (int) Liberonda_Privacy_Requests::get( $untold['id'] )['owed'], 'the shop learns it from the summary' );
	Liberonda_Privacy_Requests::owe( $untold['id'], Liberonda_Privacy_Withdrawal::OWES_RECEIPT, false );

	// The plain form of a logged-in customer has the same limit for the notes of the order.
	$fresh();
	$mine2 = $order( array( array( $mug, 1 ) ), 'processing', 'own' . $person );
	$mine2->set_customer_id( $uid );
	$mine2->save();
	wp_set_current_user( $uid );
	$last = null;
	for ( $i = 0; $i < 34; $i++ ) {
		$last = $record( null, array(), array( 'number' => (string) $mine2->get_order_number(), 'via' => 'guest', 'items_text' => 'Tazza', 'email' => 'own' . $person ) );
	}
	wp_set_current_user( 0 );
	$ours = array_filter( wc_get_order_notes( array( 'order_id' => $mine2->get_id() ) ), function ( $note ) {
		return (bool) preg_match( '/[A-Z0-9]{4}-[A-Z0-9]{4}/', $note->content );
	} );
	liberonda_privacy_eq( array( 'account', true ), array( $last['identity'], 30 === count( $ours ) ), 'the notes of an order have a limit (' . count( $ours ) . ')' );

	// Statements over a limit do not stand in the way of others.
	$fresh();
	$crowd = array();
	for ( $i = 0; $i < 60; $i++ ) {
		$crowd[] = Liberonda_Privacy_Requests::create( array( 'type' => 'withdrawal', 'name' => 'A', 'email' => 'x@example.test', 'identity' => 'link', 'order_id' => $lots->get_id(), 'statement' => 'x', 'data' => array( 'number' => '1', 'items' => array(), 'flags' => array( 'mail_later' ) ) ) )['id'];
	}
	$waits = $order( array( array( $mug, 1 ) ), 'processing', 'waits' . $person );
	$crowd[] = Liberonda_Privacy_Requests::create( array( 'type' => 'withdrawal', 'name' => 'A', 'email' => 'waits' . $person, 'identity' => 'link', 'order_id' => $waits->get_id(), 'statement' => 'x', 'data' => array( 'number' => '1', 'items' => array(), 'flags' => array( 'mail_failed' ) ) ) )['id'];
	foreach ( $crowd as $id ) {
		Liberonda_Privacy_Requests::owe( $id, Liberonda_Privacy_Withdrawal::OWES_RECEIPT );
	}
	Liberonda_Privacy_Withdrawal::retry();
	liberonda_privacy_ok( 30 === $to( 'x@example.test' ) && false !== strpos( Liberonda_Privacy_Requests::get( end( $crowd ) )['log'], 'acknowledged' ), 'the next customer is served all the same' );
	$wpdb->query( 'DELETE FROM ' . Liberonda_Privacy_Requests::table() . ' WHERE id IN (' . implode( ',', $crowd ) . ')' );

	// Acknowledgements that did not leave.
	$fresh();
	wp_clear_scheduled_hook( Liberonda_Privacy_Withdrawal::RETRY );
	$mail_ok = false;
	$late    = $order( array( array( $mug, 1 ) ), 'processing', 'late' . $person );
	$late    = $record( $late, array( key( $late->get_items() ) => 1 ), array( 'email' => 'late' . $person ) );
	$mail_ok = true;
	for ( $i = 0; $i < 6; $i++ ) {
		$held = $guest_says( 'held' . $person, '7777' . $i );
	}
	liberonda_privacy_ok( wp_next_scheduled( Liberonda_Privacy_Withdrawal::RETRY ) > time() && 1 & $late['owed'], 'a new attempt is planned' );
	$mails = array();
	Liberonda_Privacy_Withdrawal::retry();
	$late = Liberonda_Privacy_Requests::get( $late['id'] );
	liberonda_privacy_ok( 1 === $to( 'late' . $person ) && array() === $late['data']['flags'] && ! ( 1 & $late['owed'] ), 'what failed is sent by the next attempt' );
	liberonda_privacy_eq( 0, $to( 'held' . $person ), 'what a limit held back waits for the next day' );
	$fresh();
	Liberonda_Privacy_Requests::change( $held['id'], array( 'received_at' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	Liberonda_Privacy_Withdrawal::retry();
	Liberonda_Privacy_Withdrawal::retry();
	liberonda_privacy_eq( 1, $to( 'held' . $person ), 'and is then sent, once' );

	// The owner: a limit for each order and one summary.
	$fresh();
	$busy = $order( array( array( $mug, 1 ) ), 'processing', 'busy' . $person );
	$note = count( wc_get_order_notes( array( 'order_id' => $busy->get_id() ) ) );
	for ( $i = 0; $i < 40; $i++ ) {
		$guest_says( 'busy' . $person, $busy->get_order_number(), array( 'items_text' => "n$i" ) );
	}
	liberonda_privacy_eq( 5, $to( 'owner@example.test' ), 'five messages a day for one order' );
	liberonda_privacy_eq( $note + 5, count( wc_get_order_notes( array( 'order_id' => $busy->get_id() ) ) ), 'and five notes' );
	$record( $busy, array( key( $busy->get_items() ) => 1 ), array( 'email' => 'busy' . $person ) );
	liberonda_privacy_eq( 6, $to( 'owner@example.test' ), 'the customer is still reported' );
	Liberonda_Privacy_Withdrawal::tell_held();
	liberonda_privacy_ok( preg_match( '/Altre dichiarazioni di recesso ricevute: (\d+)/', $last_to( 'owner@example.test' )['subject'], $m ) && $m[1] >= 35, 'the others are in one summary' );
	$mails = array();
	Liberonda_Privacy_Withdrawal::tell_held();
	liberonda_privacy_eq( 0, $to( 'owner@example.test' ), 'each of them once' );

	// The register keeps them apart.
	$loose = (int) $guest_says( 'loose' . $person, 'BOH' )['id'];
	wp_set_current_user( $admin->ID );
	delete_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL );
	$typed = array( 'type' => 'access', 'name' => 'Al telefono', 'email' => $person, 'channel' => 'phone' );
	liberonda_privacy_eq( 0, (int) Liberonda_Privacy_Requests::get( $rest( 'POST', '/requests', array( 'email' => $victim ) + $typed )->get_data()['id'] )['user_id'], 'what staff enters is not shown to an account that did not prove the address' );
	update_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, strtolower( $victim ) );
	liberonda_privacy_eq( $uid, (int) Liberonda_Privacy_Requests::get( $rest( 'POST', '/requests', array( 'email' => $victim ) + $typed )->get_data()['id'] )['user_id'], 'and is shown when it did' );
	$rows  = function ( $query ) use ( $rest ) {
		return $rest( 'GET', '/requests', array(), $query + array( 'per_page' => 100 ) )->get_data();
	};
	$has   = function ( $list ) use ( $loose ) {
		return in_array( $loose, wp_list_pluck( $list['rows'], 'id' ), true );
	};
	$open  = $rows( array( 'status' => 'open' ) );
	$apart = $rows( array( 'status' => 'loose', 'search' => 'loose' . $person ) );
	liberonda_privacy_ok( ! $has( $open ) && ! $has( $rows( array() ) ), 'a statement without an order is not among the others' );
	liberonda_privacy_ok( $has( $apart ) && $apart['counts']['loose'] > 0 && $open['total'] === $open['counts']['open'], 'it has a list of its own, with a count' );
	liberonda_privacy_ok( $has( $rows( array( 'status' => 'open', 'search' => 'loose' . $person ) ) ), 'a search finds it' );
	$rest( 'POST', '/requests/' . $loose, array( 'status' => 'in_progress' ) );
	liberonda_privacy_ok( $has( $rows( array( 'status' => 'in_progress' ) ) ), 'and it joins the others when somebody takes care of it' );
	$queries = array();
	$spy     = function ( $sql ) use ( &$queries ) {
		$queries[] = $sql;
		return $sql;
	};
	add_filter( 'query', $spy );
	$rows( array( 'status' => 'open' ) );
	Liberonda_Privacy_Requests::remind();
	Liberonda_Privacy_Requests::for_order( $busy->get_id() );
	Liberonda_Privacy_Requests::for_person( 'busy' . $person );
	remove_filter( 'query', $spy );
	liberonda_privacy_eq( array(), array_values( array_filter( $queries, function ( $sql ) {
		return false !== strpos( $sql, Liberonda_Privacy_Requests::table() ) && preg_match( '/SELECT \*|\bstatement\b|\bmessage\b/', $sql );
	} ) ), 'lists and reminders never load the long texts' );
	foreach ( $marks as $m ) {
		Liberonda_Privacy_Requests::change( $m->id, array( 'reminded' => $m->reminded ) );
	}
	wp_set_current_user( 0 );

	Liberonda_Privacy_Settings::update( 'profile', array( 'sells_to' => 'business' ) );
	liberonda_privacy_ok( ! Liberonda_Privacy_Withdrawal::enabled(), 'no function for business-only shops' );
	Liberonda_Privacy_Settings::update( 'profile', array( 'sells_to' => 'consumers' ) );

	wp_set_current_user( $admin->ID );
	$typed = function ( $number ) use ( $rest, $person ) {
		return $rest( 'POST', '/requests', array( 'type' => 'withdrawal', 'name' => 'Telefonata', 'email' => $person, 'channel' => 'phone', 'order_id' => $number ) )->get_data();
	};
	$own_number = function ( $number, $o ) use ( $whole ) {
		return $o->get_id() === $whole->get_id() ? 'B-7' : $number;
	};
	add_filter( 'woocommerce_order_number', $own_number, 10, 2 );
	liberonda_privacy_eq( $whole->get_id(), (int) Liberonda_Privacy_Requests::get( $typed( 'B-7' )['id'] )['order_id'], 'staff: the typed number finds the order' );
	$miss = Liberonda_Privacy_Requests::get( $typed( (string) $whole->get_id() )['id'] );
	liberonda_privacy_ok( 0 === (int) $miss['order_id'] && array( 'no_match' ) === $miss['data']['flags'] && (string) $whole->get_id() === $miss['data']['number'], 'staff: a number is not taken for an ID' );
	remove_filter( 'woocommerce_order_number', $own_number, 10 );

	$ex = $rest( 'PUT', '/withdrawal/exceptions', array( 'categories' => array( array( 'id' => $cat, 'reason' => 'bogus' ), array( 'id' => $sub, 'reason' => 'mixed' ) ) ) )->get_data();
	liberonda_privacy_eq( '', get_term_meta( $cat, Liberonda_Privacy_Withdrawal::META, true ), 'unknown reasons are removed' );
	liberonda_privacy_eq( 'mixed', get_term_meta( $sub, Liberonda_Privacy_Withdrawal::META, true ), 'category exception saved from the app' );
	liberonda_privacy_eq( array_keys( Liberonda_Privacy_Withdrawal::REASONS ), array_keys( $ex['reasons'] ), 'every reason has a label' );
	foreach ( array_keys( Liberonda_Privacy_Withdrawal::REASONS ) as $reason ) {
		liberonda_privacy_ok( '' !== Liberonda_Privacy_Texts::get( 'wx_' . $reason, 'it_IT' ), "visitor text for $reason" );
	}
}

/* ---------- an account is the person only with proof ---------- */

delete_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL );
$wpdb->insert( Liberonda_Privacy_Records::table(), array( 'item' => 'test_proof', 'action' => 'given', 'user_id' => $uid, 'ip' => '1.2.3.0', 'user_agent' => 'X', 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
$row  = $wpdb->insert_id;
$kept = function () use ( $wpdb, $row ) {
	return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ip FROM %i WHERE id = %d', Liberonda_Privacy_Records::table(), $row ) );
};
Liberonda_Privacy_Privacy_Tools::erase_consents( $victim );
liberonda_privacy_eq( '1.2.3.0', $kept(), 'an account with an unproved address is not taken for the person' );
$job = wp_create_user_request( $victim, 'remove_personal_data', array(), 'pending' );
Liberonda_Privacy_Privacy_Tools::erase_consents( $victim );
liberonda_privacy_eq( '1.2.3.0', $kept(), 'a request that was not confirmed proves nothing' );
wp_update_post( array( 'ID' => $job, 'post_status' => 'request-confirmed' ) );
$erased = Liberonda_Privacy_Privacy_Tools::erase_consents( $victim );
liberonda_privacy_ok( $erased['items_removed'] && '' === $kept(), 'a request confirmed from the mailbox erases them' );
$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'id' => $row ) );
wp_delete_post( $job, true );

/* ---------- limits of the account forms ---------- */

// Signatures that look like a number, such as "1e6…", are as good as others.
$token = new ReflectionMethod( 'Liberonda_Privacy_Account', 'address_token' );
$valid = new ReflectionMethod( 'Liberonda_Privacy_Account', 'valid_token' );
$token->setAccessible( true );
$valid->setAccessible( true );
$who   = get_userdata( $uid );
$wrong = 0;
for ( $i = 1; $i <= 500; $i++ ) {
	$wrong += $valid->invoke( null, $who, $token->invoke( null, $who, time() + $i * 60 ) ) ? 0 : 1;
}
liberonda_privacy_eq( 0, $wrong, 'every link to confirm an address works' );
liberonda_privacy_ok( ! $valid->invoke( null, $who, $token->invoke( null, $who, time() - 5 ) ) && ! $valid->invoke( null, $who, '9999999999.x' ), 'except old and altered ones' );

$act = new ReflectionMethod( 'Liberonda_Privacy_Account', 'act' );
$act->setAccessible( true );
wp_set_current_user( $uid );
$_SERVER['REMOTE_ADDR'] = '198.19.3.' . wp_rand( 1, 250 );
$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\_n\\_%'" );
$proved = get_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, true );
update_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, strtolower( wp_get_current_user()->user_email ) );
$got = array();
for ( $i = 0; $i < 62; $i++ ) {
	$got[] = $act->invoke( null, 'account_consents', wp_get_current_user() );
}
liberonda_privacy_eq( array( 'saved', 'error', 60 ), array( $got[0], $got[61], count( array_keys( $got, 'saved', true ) ) ), 'sixty changes an hour, by form as by script' );
update_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, $proved );
wp_set_current_user( 0 );

/* ---------- export, erasure, retention ---------- */

$export = Liberonda_Privacy_Privacy_Tools::export_requests( $person );
liberonda_privacy_ok( count( $export['data'] ) >= 3 && $export['done'], 'requests are exported' );
liberonda_privacy_ok( count( Liberonda_Privacy_Privacy_Tools::export_consents( $person )['data'] ) >= 3, 'consents are exported' );
$erase = Liberonda_Privacy_Privacy_Tools::erase_requests( $person );
$gone  = Liberonda_Privacy_Requests::get( $done['id'] );
liberonda_privacy_ok( $erase['items_removed'] && $erase['items_retained'] && '' === $gone['email'] && '' === $gone['name'], 'closed requests are anonymised' );
liberonda_privacy_eq( $person, Liberonda_Privacy_Requests::get( $manual['id'] )['email'], 'open requests stay complete' );
Liberonda_Privacy_Privacy_Tools::erase_consents( $person );
liberonda_privacy_eq( '', Liberonda_Privacy_Records::state( $person )['liberonda_privacy_t_terms']['ip'], 'consent proof keeps no address' );

Liberonda_Privacy_Requests::change( $done['id'], array( 'closed_at' => '2010-01-01 00:00:00' ) );
$loose = array();
foreach ( array( '2010-01-01 00:00:00', gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) as $date ) {
	$loose[] = Liberonda_Privacy_Requests::create( array( 'type' => 'withdrawal', 'name' => 'A', 'email' => $person, 'statement' => 'x', 'data' => array( 'number' => '1' ), 'received_at' => $date ) )['id'];
}
Liberonda_Privacy_Requests::purge_old();
liberonda_privacy_ok( null === Liberonda_Privacy_Requests::get( $loose[0] ) && null !== Liberonda_Privacy_Requests::get( $loose[1] ), 'statements without an order go after the same period' );
liberonda_privacy_ok( null === Liberonda_Privacy_Requests::get( $done['id'] ), 'old closed requests are deleted' );
liberonda_privacy_ok( null !== Liberonda_Privacy_Requests::get( $manual['id'] ), 'open requests are never deleted' );

/* ---------- clean up ---------- */

foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT wp_request FROM ' . Liberonda_Privacy_Requests::table() . ' WHERE id > %d AND wp_request > 0', $first_id ) ) as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_post( $done['wp_request'], true );
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Liberonda_Privacy_Requests::table() . ' WHERE id > %d', $first_id ) );
foreach ( array( $person, 'u' . $person ) as $email ) {
	$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'subject' => Liberonda_Privacy_Records::subject( $email ) ) );
}
foreach ( isset( $orders ) ? $orders : array() as $o ) {
	wc_get_order( $o->get_id() )->delete( true );
}
if ( isset( $mug ) ) {
	foreach ( array( $mug, $cheese, $engrave, $pdf ) as $p ) {
		$p->delete( true );
	}
	wp_delete_term( $sub, 'product_cat' );
	wp_delete_term( $cat, 'product_cat' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $uid );
wp_clear_scheduled_hook( Liberonda_Privacy_Withdrawal::RETRY );
liberonda_privacy_done();
