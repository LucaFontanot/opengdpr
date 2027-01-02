<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/consents-test.php */
require_once __DIR__ . '/helpers.php';

// The site's own list stays untouched, even if a test stops half way.
$stored = array();
add_filter( 'pre_option_liberonda_privacy_consents', function () use ( &$stored ) { return $stored; } );
add_filter( 'pre_update_option_liberonda_privacy_consents', function ( $new, $old ) use ( &$stored ) { $stored = $new; return $old; }, 10, 2 );
$history = array();
add_filter( 'pre_option_liberonda_privacy_consents_history', function () use ( &$history ) { return $history; } );
add_filter( 'pre_update_option_liberonda_privacy_consents_history', function ( $new, $old ) use ( &$history ) { $history = $new; return $old; }, 10, 2 );

global $wpdb;
$wpdb->query( 'DELETE FROM ' . Liberonda_Privacy_Records::table() . " WHERE source = 'test'" );

// Labels.
$privacy = Liberonda_Privacy_Settings::page_url( 'privacy' );
$seg     = Liberonda_Privacy_Label::segments( 'Leggi l’[informativa](privacy) e [altro](https://example.test/a%20b).' );
liberonda_privacy_eq( 5, count( $seg ), 'label splits into five segments' );
liberonda_privacy_eq( $privacy, $seg[1]['href'], 'known target resolves to the page' );
liberonda_privacy_eq( 'https://example.test/a%20b', $seg[3]['href'], 'free address is kept' );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Label::segments( '[x](javascript:alert(1))' )[0]['href'] ), 'javascript address is not a link' );
liberonda_privacy_ok( false === strpos( Liberonda_Privacy_Label::html( '[<b>x</b>](privacy) <img src=x onerror=alert(1)>' ), '<img' ), 'markup is escaped' );
liberonda_privacy_eq( 'Vedi [qui](https://example.test/caff%C3%A8)', Liberonda_Privacy_Label::sanitize( 'Vedi [qui](https://example.test/caff%C3%A8)' ), 'encoded addresses survive saving' );

// Presets.
$ids = array( 'privacy_forms', 'marketing_forms', 'privacy_shop', 'terms_shop', 'marketing_shop', 'soft_optin_shop', 'age_shop', 'privacy_comments', 'privacy_register', 'profiling', 'third_party', 'special_data', 'minors', 'digital_content_waiver' );
foreach ( $ids as $id ) {
	$p = Liberonda_Privacy_Presets::get( $id );
	liberonda_privacy_ok( $p && $p['label']['it_IT'] && $p['label']['en_US'] && $p['when'], "preset $id is complete in both languages" );
	liberonda_privacy_ok( $p && ! ( 'consent' === $p['kind'] && $p['required'] ), "preset $id does not force a consent" );
	if ( $p && 'privacy' === $p['purpose'] ) {
		liberonda_privacy_ok( 'notice' === $p['kind'] && ! preg_match( '/accett|acconsent|accept|consent/i', implode( ' ', $p['label'] ) ), "preset $id informs, it does not ask for consent" );
	}
}

// Sanitising.
$s = Liberonda_Privacy_Consents::sanitize( array( 'id' => 'X y', 'kind' => 'consent', 'required' => true, 'display' => 'text', 'locations' => array( 'cf7:*', 'bad place', 5 ) ) );
liberonda_privacy_eq( false, $s['required'], 'a consent can never be required' );
liberonda_privacy_eq( 'checkbox', $s['display'], 'a consent always has a box' );
liberonda_privacy_eq( array( 'cf7:*' ), $s['locations'], 'invalid places are dropped' );
liberonda_privacy_eq( false, Liberonda_Privacy_Consents::sanitize( array( 'kind' => 'objection', 'required' => true ) )['required'], 'an objection can never be required' );

// Saving and versions.
$base = array( 'id' => 't_terms', 'kind' => 'agreement', 'required' => true, 'label' => array( 'it_IT' => 'Accetto.', 'en_US' => 'I accept.' ), 'locations' => array( 'test' ) );
Liberonda_Privacy_Consents::save_all( array( $base ) );
$same = $base;
$same['title'] = 'Altro titolo';
$same['label'] = array_reverse( $base['label'], true );
liberonda_privacy_eq( 1, Liberonda_Privacy_Consents::save_all( array( $same ) )[0]['version'], 'a new title keeps the version' );
$same['help'] = array( 'it_IT' => 'Nuova spiegazione' );
liberonda_privacy_eq( 2, Liberonda_Privacy_Consents::save_all( array( $same ) )[0]['version'], 'a new explanation raises the version' );

// Conditions.
$cond = function ( $c, $ctx ) use ( $base ) {
	Liberonda_Privacy_Consents::save_all( array( array_merge( $base, array( 'conditions' => $c ) ) ) );
	return count( Liberonda_Privacy_Consents::for_location( 'test', '', $ctx ) );
};
liberonda_privacy_eq( 0, $cond( array( 'audience' => 'guest' ), array( 'logged_in' => true ) ), 'guest item is hidden from customers' );
liberonda_privacy_eq( 1, $cond( array( 'countries' => array( 'it' ) ), array( 'country' => 'IT' ) ), 'country matches' );
liberonda_privacy_eq( 0, $cond( array( 'countries' => array( 'it' ) ), array( 'country' => 'FR' ) ), 'country does not match' );
liberonda_privacy_eq( 1, $cond( array( 'countries' => array( 'it' ) ), array() ), 'unknown country does not hide' );
liberonda_privacy_eq( 0, $cond( array( 'product_cats' => array( 7 ) ), array( 'product_cats' => array( 8 ) ) ), 'category does not match' );
liberonda_privacy_eq( 0, $cond( array( 'products' => 'digital' ), array( 'products' => array( 'physical' ) ) ), 'digital item is hidden for goods' );
liberonda_privacy_eq( 1, $cond( array( 'products' => 'digital' ), array( 'products' => array( 'physical', 'digital' ) ) ), 'digital item is shown in a mixed cart' );

// Rendering.
Liberonda_Privacy_Consents::save_all( array( array_merge( $base, array( 'label' => array( 'it_IT' => 'Accetto le [condizioni](terms).' ) ) ), array_merge( Liberonda_Privacy_Presets::get( 'soft_optin_shop' ), array( 'locations' => array( 'test' ) ) ), array_merge( Liberonda_Privacy_Presets::get( 'privacy_forms' ), array( 'locations' => array( 'test' ) ) ) ) );
$_POST = array();
$html  = Liberonda_Privacy_Consent_Renderer::html( 'test' );
liberonda_privacy_ok( strpos( $html, '<a href="' . esc_url( Liberonda_Privacy_Settings::page_url( 'terms' ) ) . '" target="_blank" rel="noopener">condizioni</a>' ), 'link is rendered' );
liberonda_privacy_ok( ! strpos( $html, 'checked' ), 'nothing is ticked in advance' );
liberonda_privacy_eq( 2, substr_count( $html, 'type="checkbox"' ), 'text notice has no box' );
liberonda_privacy_ok( strpos( Liberonda_Privacy_Consent_Renderer::html( 'test' ), 'id="lbp-consent-t_terms-2"' ), 'second copy gets its own id' );
$_POST = array( 'liberonda_privacy_consent' => array( 't_terms' => Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 't_terms' ) ) ) );
liberonda_privacy_eq( 1, substr_count( Liberonda_Privacy_Consent_Renderer::html( 'test' ), "checked='checked'" ), 'a returned form keeps the tick' );
liberonda_privacy_eq( array(), Liberonda_Privacy_Consent_Renderer::validate( 'test' ), 'ticked form is valid' );
liberonda_privacy_eq( array( 't_terms' ), array_keys( Liberonda_Privacy_Consent_Renderer::validate( 'test', '', array(), array() ) ), 'missing mandatory item is reported' );

// Records.
$given = $withdrawn = array();
add_action( 'liberonda_privacy_consent_given', function ( $i ) use ( &$given ) { $given[] = $i['id']; } );
add_action( 'liberonda_privacy_consent_withdrawn', function ( $i ) use ( &$withdrawn ) { $withdrawn[] = $i['id']; } );
$sub  = Liberonda_Privacy_Consent_Renderer::record( 'test', '9', array( 'email' => 'Persona@Example.test', 'page_url' => 'https://example.test/x?token=1' ) );
$rows = Liberonda_Privacy_Records::query( array( 'submission' => $sub ) )['rows'];
$act  = wp_list_pluck( $rows, 'action', 'item' );
liberonda_privacy_eq( array( 'privacy_forms' => 'shown', 'soft_optin_shop' => 'shown', 't_terms' => 'given' ), $act, 'actions are right' );
liberonda_privacy_eq( array( 't_terms', 'soft_optin_shop' ), $given, 'accepted and not refused items reach the newsletters' );
liberonda_privacy_eq( 'https://example.test/x', $rows[0]['page_url'], 'query string is not stored' );
liberonda_privacy_ok( strpos( wp_list_pluck( $rows, 'text', 'item' )['soft_optin_shop'], 'Puoi opporti' ), 'the explanation is part of the proof' );
liberonda_privacy_eq( 3, count( Liberonda_Privacy_Records::for_subject( 'persona@example.test' ) ), 'found by e-mail, whatever the case' );
Liberonda_Privacy_Consent_Renderer::record( 'test', '9', array( 'email' => 'persona@example.test' ), array( 'soft_optin_shop' => true ) );
liberonda_privacy_eq( array( 'soft_optin_shop' ), $withdrawn, 'an objection is passed on' );
liberonda_privacy_eq( 'objected', Liberonda_Privacy_Records::state( 'persona@example.test' )['soft_optin_shop']['action'], 'latest state is the objection' );

// Texts that change while a page is open. The page is parsed like a browser would send it.
$_POST  = array();
$fields = function ( $html, $tick ) {
	$raw = array();
	preg_match_all( '/<input type="(checkbox|hidden)"[^>]* name="liberonda_privacy_consent\[([a-z_]+)\](\[\])?" value="([^"]*)"/', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $i ) {
		if ( 'hidden' === $i[1] ) {
			$raw['_seen'][] = $i[4];
		} elseif ( in_array( $i[2], $tick, true ) ) {
			$raw[ $i[2] ] = $i[4];
		}
	}
	return Liberonda_Privacy_Consent_Renderer::posted( $raw );
};
$put = function ( $text, $notice = 'Avviso uno.', $kind = 'agreement' ) use ( $base ) {
	Liberonda_Privacy_Consents::save_all( array(
		array_merge( $base, array( 'kind' => $kind, 'label' => array( 'it_IT' => $text, 'en_US' => $text . ' EN' ) ) ),
		array( 'id' => 't_info', 'kind' => 'notice', 'label' => array( 'it_IT' => $notice ), 'locations' => array( 'test' ) ),
	) );
};
$proof = function ( $values ) {
	$id = Liberonda_Privacy_Consent_Renderer::record( 'test', '', array( 'email' => 'persona@example.test' ), $values );
	return wp_list_pluck( Liberonda_Privacy_Records::query( array( 'submission' => $id ) )['rows'], 'text', 'item' );
};
$history = array();
Liberonda_Privacy_Consents::save_all( array() );
$put( 'Accetto uno.' );
$page = Liberonda_Privacy_Consent_Renderer::html( 'test' );
$sent = $fields( $page, array( 't_terms' ) );
$put( 'Accetto due.', 'Avviso due.' );
liberonda_privacy_eq( array(), Liberonda_Privacy_Consent_Renderer::validate( 'test', '', array(), $sent ), 'a tick on the previous text is accepted' );
liberonda_privacy_eq( array( 't_info' => 'Avviso uno.', 't_terms' => 'Accetto uno.' ), $proof( $sent ), 'the proof holds the texts that were on the page' );
$row = Liberonda_Privacy_Records::for_subject( 'persona@example.test' )[1];
liberonda_privacy_eq( array( 't_terms', '1' ), array( $row['item'], $row['item_version'] ), 'and their version' );
liberonda_privacy_eq( array( 't_info' => 'Avviso uno.', 't_terms' => 'Accetto uno.' ), $proof( $fields( $page, array() ) ), 'also without a tick' );

$again  = Liberonda_Privacy_Texts::get( 'consent_changed' );
$refuse = function ( $values, $msg ) use ( $again, $proof ) {
	liberonda_privacy_eq( array( 't_terms' => $again ), Liberonda_Privacy_Consent_Renderer::validate( 'test', '', array(), $values ), $msg );
	liberonda_privacy_ok( ! isset( $proof( $values )['t_terms'] ), $msg . ', and nothing is recorded' );
};
$token = Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 't_terms' ) );
$refuse( Liberonda_Privacy_Consent_Renderer::posted( array( 't_terms' => '1' ) ), 'a tick without a text is asked again' );
$refuse( Liberonda_Privacy_Consent_Renderer::posted( array( 't_terms' => preg_replace( '/^2/', '1', $token ) ) ), 'a forged version is asked again' );
$refuse( Liberonda_Privacy_Consent_Renderer::posted( array( 't_terms' => '99' . substr( $token, 1 ) ) ), 'an unknown version is asked again' );
$refuse( Liberonda_Privacy_Consent_Renderer::posted( array( 't_terms' => str_replace( 'it_IT', 'en_US', $token ) ) ), 'a forged language is asked again' );
$refuse( Liberonda_Privacy_Consent_Renderer::posted( array( 't_terms' => '2.it_IT.0123456789abcdef' ) ), 'a forged signature is asked again' );
liberonda_privacy_eq( 'Avviso due.', $proof( Liberonda_Privacy_Consent_Renderer::posted( array( '_seen' => array( 't_info=1.it_IT.0123456789abcdef' ) ) ) )['t_info'], 'a forged notice falls back to the current text' );
liberonda_privacy_eq( 'Accetto due. EN', $proof( Liberonda_Privacy_Consent_Renderer::posted( array( 't_terms' => Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 't_terms' ), 'en_US' ) ) ) )['t_terms'], 'the language of the page counts, not that of the request' );

$_POST = array( 'liberonda_privacy_consent' => array( 't_terms' => $sent['_seen']['t_terms'] ) );
liberonda_privacy_eq( 0, substr_count( Liberonda_Privacy_Consent_Renderer::html( 'test' ), 'checked=' ), 'a tick is not carried over to a new text' );
$_POST = array();

$history['t_terms'][1]['until'] = time() - 91 * DAY_IN_SECONDS;
$refuse( $sent, 'a text that is too old is asked again' );
$put( 'Accetto tre.', 'Avviso due.' );
liberonda_privacy_eq( array( 2 ), array_keys( $history['t_terms'] ), 'old texts are pruned' );
for ( $i = 0; $i < 25; $i++ ) {
	$put( "Prova $i." );
}
liberonda_privacy_eq( 20, count( $history['t_terms'] ), 'only the latest texts are kept' );
$sent = $fields( Liberonda_Privacy_Consent_Renderer::html( 'test' ), array( 't_terms' ) );
$put( 'Prova 24.', 'Avviso uno.', 'declaration' );
$refuse( $sent, 'a box of another kind is asked again' );
Liberonda_Privacy_Consents::save_all( array() );
liberonda_privacy_eq( array(), $history, 'nothing is kept of deleted items' );
$put( 'Tutto nuovo.' );
$refuse( Liberonda_Privacy_Consent_Renderer::posted( array( 't_terms' => $fields( $page, array( 't_terms' ) )['_seen']['t_terms'] ) ), 'an id that is used again does not revive the old text' );

$o = array_merge( Liberonda_Privacy_Presets::get( 'soft_optin_shop' ), array( 'locations' => array( 'test' ) ) );
Liberonda_Privacy_Consents::save_all( array( $o ) );
liberonda_privacy_eq( array(), Liberonda_Privacy_Consent_Renderer::validate( 'test', '', array(), Liberonda_Privacy_Consent_Renderer::posted( array( 'soft_optin_shop' => '1' ) ) ), 'an objection always counts' );

// An objection holds until the person lifts it.
$soft   = Liberonda_Privacy_Consents::get( 'soft_optin_shop' );
$ctx    = array( 'source' => 'test', 'email' => 'contrario@example.test', 'user_id' => 0 );
$events = array();
$spy    = array(
	function ( $i ) use ( &$events ) { $events[] = '+' . $i['id']; },
	function ( $i ) use ( &$events ) { $events[] = '-' . $i['id']; },
);
add_action( 'liberonda_privacy_consent_given', $spy[0] );
add_action( 'liberonda_privacy_consent_withdrawn', $spy[1] );
$now = function () { return Liberonda_Privacy_Records::state( 'contrario@example.test' )['soft_optin_shop']['action']; };
Liberonda_Privacy_Records::log( array( $soft ), array(), $ctx );
liberonda_privacy_eq( array( 'shown', array( '+soft_optin_shop' ) ), array( $now(), $events ), 'without an objection the customer is subscribed' );
Liberonda_Privacy_Records::log( array( $soft ), array( 'soft_optin_shop' => true ), $ctx );
$events = array();
Liberonda_Privacy_Records::log( array( $soft ), array(), $ctx );
liberonda_privacy_eq( array( 'objected', array() ), array( $now(), $events ), 'an empty box in the next order does not undo an objection' );
Liberonda_Privacy_Records::lift( $soft, $ctx );
liberonda_privacy_eq( array( 'lifted', array( '+soft_optin_shop' ) ), array( $now(), $events ), 'lifting it subscribes again' );
Liberonda_Privacy_Records::log( array( $soft ), array(), $ctx );
liberonda_privacy_eq( 2, count( $events ), 'and later orders count again' );
Liberonda_Privacy_Records::withdraw( $soft, $ctx );
Liberonda_Privacy_Records::log( array( $soft ), array(), $ctx );
liberonda_privacy_eq( array( 'objected', '-soft_optin_shop' ), array( $now(), end( $events ) ), 'leaving the newsletter is an objection too' );
$user = wp_insert_user( array( 'user_login' => 'liberonda_privacy_c_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'contrario@example.test' ) );
$n    = count( $events );
Liberonda_Privacy_Records::log( array( $soft ), array(), array( 'source' => 'test', 'user_id' => $user ) );
liberonda_privacy_eq( $n, count( $events ), 'it holds in an account with the same address' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );
remove_action( 'liberonda_privacy_consent_given', $spy[0] );
remove_action( 'liberonda_privacy_consent_withdrawn', $spy[1] );

// A row can be written after newer ones: the date decides, not the id.
$late = array( 'source' => 'test', 'source_title' => 'lbp-tardi', 'email' => 'tardi@example.test', 'user_id' => 0, 'object_id' => 987654321 );
$news = Liberonda_Privacy_Consents::sanitize( array( 'id' => 't_late', 'kind' => 'consent', 'label' => array( 'it_IT' => 'Sì.' ) ) );
$add  = function ( $item, $how, $date ) use ( $wpdb, $late ) {
	if ( 'log' === $how ) {
		$sub = Liberonda_Privacy_Records::log( array( $item ), array( $item['id'] => true ), $late );
		$id  = Liberonda_Privacy_Records::query( array( 'submission' => $sub ) )['rows'][0]['id'];
	} else {
		$id = Liberonda_Privacy_Records::$how( $item, $late );
	}
	$wpdb->update( Liberonda_Privacy_Records::table(), array( 'created_at' => $date ), array( 'id' => $id ) );
	return (int) $id;
};
$ids = array(
	$add( $news, 'withdraw', '2026-05-01 10:00:00' ),
	$add( $soft, 'withdraw', '2026-05-01 10:00:00' ),
	$add( $news, 'log', '2024-05-01 10:00:00' ),
	$add( $soft, 'lift', '2024-05-01 10:00:00' ),
	$add( $soft, 'withdraw', '2023-05-01 10:00:00' ),
);
$wpdb->update( Liberonda_Privacy_Records::table(), array( 'source' => 'woocommerce_checkout' ), array( 'object_id' => 987654321 ) );
$state = Liberonda_Privacy_Records::state( 'tardi@example.test' );
liberonda_privacy_eq( array( 'withdrawn', 'objected' ), array( $state['t_late']['action'], $state['soft_optin_shop']['action'] ), 'an old proof copied later does not become the present state' );
$fired = 0;
$count = function () use ( &$fired ) { $fired++; };
add_action( 'liberonda_privacy_consent_given', $count );
Liberonda_Privacy_Records::log( array( $soft ), array(), array( 'source_title' => '' ) + $late );
remove_action( 'liberonda_privacy_consent_given', $count );
liberonda_privacy_eq( 0, $fired, 'an old lifting copied later does not end a newer objection' );
$order = array( $ids[1], $ids[0], $ids[3], $ids[2], $ids[4] );
$int   = function ( $rows ) { return array_map( 'intval', wp_list_pluck( $rows, 'id' ) ); };
liberonda_privacy_eq( $order, $int( Liberonda_Privacy_Records::query( array( 'search' => 'lbp-tardi' ) )['rows'] ), 'the register lists by date' );
liberonda_privacy_eq( array( $ids[4], $ids[2], $ids[3], $ids[0], $ids[1] ), array_slice( $int( Liberonda_Privacy_Records::for_order( 987654321 ) ), 0, 5 ), 'the order screen too, oldest first' );
$args = array( 'search' => 'lbp-tardi', 'per_page' => 1 );
$seen = array();
while ( ( $rows = Liberonda_Privacy_Records::query( $args )['rows'] ) && count( $seen ) < 9 ) {
	$seen[]         = (int) $rows[0]['id'];
	$args['before'] = $rows[0];
}
liberonda_privacy_eq( $order, $seen, 'the export returns every row exactly once' );
$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'object_id' => 987654321 ) );

// The key of the subject hash.
$before = Liberonda_Privacy_Records::subject( 'persona@example.test' );
$salt   = function () { return 'changed salts'; };
add_filter( 'salt', $salt );
liberonda_privacy_ok( '' !== $before && Liberonda_Privacy_Records::subject( 'persona@example.test' ) === $before, 'changed WordPress salts do not separate proofs from their person' );
remove_filter( 'salt', $salt );
$row = $wpdb->get_row( "SELECT option_value v, autoload a FROM {$wpdb->options} WHERE option_name = 'liberonda_privacy_secret'" );
liberonda_privacy_ok( 64 === strlen( $row->v ) && 'no' === $row->a, 'the key is random and not loaded on every page' );
liberonda_privacy_ok( false === strpos( wp_json_encode( Liberonda_Privacy_REST::export() ), $row->v ), 'the key is not exported' );
delete_option( 'liberonda_privacy_secret_test' );
get_option( 'liberonda_privacy_secret_test' ); // This request now believes that there is none.
$wpdb->query( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('liberonda_privacy_secret_test', 'other', 'no')" );
liberonda_privacy_eq( 'other', Liberonda_Privacy_Secret::load( 'liberonda_privacy_secret_test' ), 'a key stored by a parallel request wins' );
delete_option( 'liberonda_privacy_secret_test' );

// REST.
wp_set_current_user( 1 );
$call = function ( $method, $path, $body = null, $query = array() ) {
	$r = new WP_REST_Request( $method, '/liberonda-privacy/v1' . $path );
	$r->set_query_params( $query );
	if ( null !== $body ) {
		$r->set_header( 'Content-Type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $r );
};
$d = $call( 'GET', '/consents' )->get_data();
liberonda_privacy_eq( array( 'items', 'presets', 'integrations', 'locales', 'product_cats' ), array_keys( $d ), 'consents payload' );
liberonda_privacy_eq( 400, $call( 'PUT', '/consents', array() )->get_status(), 'an empty body does not wipe the list' );
liberonda_privacy_eq( 1, count( $call( 'PUT', '/consents', array( 'items' => array( $base ) ) )->get_data()['items'] ), 'list is saved' );
$d = $call( 'POST', '/consents/preview', array( 'item' => Liberonda_Privacy_Presets::get( 'terms_shop' ) ) )->get_data();
liberonda_privacy_ok( strpos( $d['html'], 'lbp-consent__input' ) && count( $d['segments'] ) === 3, 'preview' );
$d = $call( 'GET', '/records', null, array( 'source' => 'test', 'per_page' => 2 ) )->get_data();
liberonda_privacy_ok( 2 === count( $d['rows'] ) && $d['total'] > 6 && in_array( 'test', $d['facets']['source'], true ), 'records page' );
liberonda_privacy_ok( ! isset( $d['rows'][0]['subject'] ), 'subject hash is not exposed' );
liberonda_privacy_eq( "'=1+1", Liberonda_Privacy_REST_Consents::csv_cell( '=1+1' ), 'formulas are neutralised' );
// Withdrawals entered by the administrator.
class Liberonda_Privacy_Test_List extends Liberonda_Privacy_Integration {
	public $left = array();
	public function key() { return 'test_list'; }
	public function name() { return 'Test list'; }
	public function available() { return true; }
	public function register() {}
	public function unsubscribe( $email, $list, $ctx = array() ) { $this->left[] = "$email|$list"; }
}
$mail_list = new Liberonda_Privacy_Test_List();
$all       = new ReflectionProperty( 'Liberonda_Privacy_Integrations', 'items' );
$all->setAccessible( true );
$all->setValue( null, Liberonda_Privacy_Integrations::all() + array( 'test_list' => $mail_list ) );
$news = array_merge( Liberonda_Privacy_Presets::get( 'marketing_forms' ), array( 'locations' => array( 'test' ), 'connect' => array( array( 'provider' => 'test_list', 'list' => '7' ) ) ) );
Liberonda_Privacy_Consents::save_all( array( $base, $news ) );
$out = function ( $item, $email = 'voce@example.test' ) use ( $call ) {
	return $call( 'POST', '/records/withdraw', array( 'item' => $item, 'email' => $email ) );
};
liberonda_privacy_eq( 404, $out( 'marketing_forms' )->get_status(), 'nothing to withdraw yet' );
Liberonda_Privacy_Records::log( Liberonda_Privacy_Consents::all(), array( 't_terms' => true, 'marketing_forms' => true ), array( 'source' => 'test', 'email' => 'voce@example.test', 'user_id' => 0, 'locale' => 'en_US' ) );
$r = $out( 'marketing_forms' );
$d = $r->get_data();
liberonda_privacy_eq( array( 200, 'withdrawn', 'marketing_forms', 'admin', 0, '', '' ), array( $r->get_status(), $d['action'], $d['item'], $d['source'], $d['user_id'], $d['ip'], $d['user_agent'] ), 'withdrawal is recorded without the device of the administrator' );
liberonda_privacy_eq( Liberonda_Privacy_Label::text( Liberonda_Privacy_Consents::localized( $news, 'label', 'en_US' ) ), strtok( $d['text'], "\n" ), 'text is in the language the person read' );
liberonda_privacy_eq( array( 'voce@example.test|7' ), $mail_list->left, 'person leaves the connected list' );
liberonda_privacy_eq( 404, $out( 'marketing_forms' )->get_status(), 'a consent is withdrawn once' );
liberonda_privacy_eq( 400, $out( 't_terms' )->get_status(), 'an agreement cannot be withdrawn here' );
liberonda_privacy_eq( 400, $out( 'marketing_forms', 'voce' )->get_status(), 'the address is checked' );
Liberonda_Privacy_Records::log( array( $news ), array( 'marketing_forms' => true ), array( 'source' => 'test', 'email' => 'altra@example.test', 'user_id' => 0 ) );
Liberonda_Privacy_Consents::save_all( array( $base ) );
$d = $out( 'marketing_forms', 'altra@example.test' )->get_data();
liberonda_privacy_ok( 'withdrawn' === $d['action'] && '' !== $d['text'], 'works for a box that was deleted' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Liberonda_Privacy_Records::table() . ' WHERE subject IN ( %s, %s )', Liberonda_Privacy_Records::subject( 'voce@example.test' ), Liberonda_Privacy_Records::subject( 'altra@example.test' ) ) );

wp_set_current_user( 0 );
liberonda_privacy_eq( 401, $out( 'marketing_forms' )->get_status(), 'visitors cannot withdraw for others' );
Liberonda_Privacy_Consents::save_all( array( $base ) );
$d = (array) $call( 'GET', '/consents/current', null, array( 'items' => 't_terms,nope', 'locale' => 'en_US' ) )->get_data();
liberonda_privacy_ok( array( 't_terms' ) === array_keys( $d ) && strpos( $d['t_terms']['html'], 'I accept.' ) && Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 't_terms' ), 'en_US' ) === $d['t_terms']['token'], 'old pages can fetch the current text' );
liberonda_privacy_eq( 401, $call( 'GET', '/records' )->get_status(), 'visitors cannot read the register' );

$wpdb->query( 'DELETE FROM ' . Liberonda_Privacy_Records::table() . " WHERE source = 'test'" );

// Address of the visitor and limits.
$server  = $_SERVER;
$bucket  = 'test' . wp_rand();
$proxies = false;
add_filter( 'liberonda_privacy_trust_proxy_headers', function () use ( &$proxies ) {
	return $proxies;
} );
$ip = function ( $remote, $forwarded = '' ) {
	$_SERVER['REMOTE_ADDR']          = $remote;
	$_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
	$_SERVER['HTTP_CLIENT_IP']       = '192.0.2.99';
	return Liberonda_Privacy_Logger::get_client_ip();
};
liberonda_privacy_eq( '10.0.0.1', $ip( '10.0.0.1', '203.0.113.9' ), 'headers count only when the site declares a proxy' );
$proxies = true;
liberonda_privacy_eq( '203.0.113.9', $ip( '10.0.0.1', '198.51.100.1, 203.0.113.9' ), 'the address the proxy added, not what the visitor sent' );
liberonda_privacy_eq( array( '203.0.113.9', '2001:db8::9' ), array( $ip( '10.0.0.1', '203.0.113.9:4711' ), $ip( '10.0.0.1', '[2001:db8::9]:4711' ) ), 'without the port' );
liberonda_privacy_eq( '10.0.0.1', $ip( '10.0.0.1', '203.0.113.9, unknown' ), 'nothing is guessed' );
liberonda_privacy_eq( '10.0.0.1', $ip( '10.0.0.1' ), 'a request that did not pass the proxy' );
$proxies = 2;
liberonda_privacy_eq( '203.0.113.9', $ip( '10.0.0.1', '1.1.1.1, 203.0.113.9, 10.0.0.2' ), 'two proxies in a row' );
liberonda_privacy_eq( '10.0.0.1', $ip( '10.0.0.1', '203.0.113.9' ), 'one entry is missing' );
$passed = function ( $address, $n, $forwarded = '' ) use ( $ip, $bucket ) {
	$ok = 0;
	for ( $i = 1; $i <= $n; $i++ ) {
		$ip( sprintf( $address, $i ), sprintf( $forwarded, $i ) );
		$ok += (int) Liberonda_Privacy_REST::throttle( $bucket, 10 );
	}
	return $ok;
};
$proxies = false;
liberonda_privacy_eq( 10, $passed( '2001:db8:1:2::%x', 40 ), 'one IPv6 network is one visitor' );
liberonda_privacy_eq( 10, $passed( '2001:db8:1:3::%x', 40 ), 'the next one is another' );
liberonda_privacy_eq( 10, $passed( '203.0.113.7', 15 ), 'one IPv4 address' );
liberonda_privacy_eq( 0, $passed( '::ffff:203.0.113.7', 5 ), 'also when it is written as IPv6' );
$proxies = true;
liberonda_privacy_eq( 10, $passed( '10.0.0.1', 40, '198.51.100.%d, 203.0.113.8' ), 'made-up entries do not help' );
$_SERVER = $server;

$counter = function ( $like ) use ( $wpdb ) {
	return $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name LIKE %s", $like ) );
};
Liberonda_Privacy_REST::hit( $bucket . 'x', 60 );
Liberonda_Privacy_REST::hit( $bucket . 'x', 60 );
liberonda_privacy_eq( 3, Liberonda_Privacy_REST::hit( $bucket . 'x', 60 ), 'uses are counted' );
liberonda_privacy_eq( array( '3' ), $counter( 'liberonda-privacy\_n\_%\_' . md5( $bucket . 'x' ) ), 'in one row' );
$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_name = %s WHERE option_name LIKE %s", 'liberonda_privacy_n_1000000000_' . md5( $bucket . 'x' ), 'liberonda-privacy\_n\_%\_' . md5( $bucket . 'x' ) ) );
Liberonda_Privacy_REST::hit( $bucket . 'y', 60 );
Liberonda_Privacy_REST::forget_hits();
liberonda_privacy_eq( array( array(), array( '1' ) ), array( $counter( 'liberonda-privacy\_n\_%\_' . md5( $bucket . 'x' ) ), $counter( 'liberonda-privacy\_n\_%\_' . md5( $bucket . 'y' ) ) ), 'old counters are deleted, present ones stay' );
liberonda_privacy_done();
