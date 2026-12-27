<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/consents-test.php */
require_once __DIR__ . '/helpers.php';

// The site's own list stays untouched, even if a test stops half way.
$stored = array();
add_filter( 'pre_option_wpog_consents', function () use ( &$stored ) { return $stored; } );
add_filter( 'pre_update_option_wpog_consents', function ( $new, $old ) use ( &$stored ) { $stored = $new; return $old; }, 10, 2 );
$history = array();
add_filter( 'pre_option_wpog_consents_history', function () use ( &$history ) { return $history; } );
add_filter( 'pre_update_option_wpog_consents_history', function ( $new, $old ) use ( &$history ) { $history = $new; return $old; }, 10, 2 );

global $wpdb;
$wpdb->query( 'DELETE FROM ' . WPOG_Records::table() . " WHERE source = 'test'" );

// Labels.
$privacy = WPOG_Settings::page_url( 'privacy' );
$seg     = WPOG_Label::segments( 'Leggi l’[informativa](privacy) e [altro](https://example.test/a%20b).' );
wpog_eq( 5, count( $seg ), 'label splits into five segments' );
wpog_eq( $privacy, $seg[1]['href'], 'known target resolves to the page' );
wpog_eq( 'https://example.test/a%20b', $seg[3]['href'], 'free address is kept' );
wpog_ok( ! isset( WPOG_Label::segments( '[x](javascript:alert(1))' )[0]['href'] ), 'javascript address is not a link' );
wpog_ok( false === strpos( WPOG_Label::html( '[<b>x</b>](privacy) <img src=x onerror=alert(1)>' ), '<img' ), 'markup is escaped' );
wpog_eq( 'Vedi [qui](https://example.test/caff%C3%A8)', WPOG_Label::sanitize( 'Vedi [qui](https://example.test/caff%C3%A8)' ), 'encoded addresses survive saving' );
wpog_eq( 'Accetto i [Termini](terms).', WPOG_Label::from_html( 'Accetto i <a href="{terms_url}" target="_blank">Termini</a>.' ), '1.x label is converted' );

// Presets.
$ids = array( 'privacy_forms', 'marketing_forms', 'privacy_shop', 'terms_shop', 'marketing_shop', 'soft_optin_shop', 'age_shop', 'privacy_comments', 'privacy_register', 'profiling', 'third_party', 'special_data', 'minors', 'digital_content_waiver' );
foreach ( $ids as $id ) {
	$p = WPOG_Presets::get( $id );
	wpog_ok( $p && $p['label']['it_IT'] && $p['label']['en_US'] && $p['when'], "preset $id is complete in both languages" );
	wpog_ok( $p && ! ( 'consent' === $p['kind'] && $p['required'] ), "preset $id does not force a consent" );
	if ( $p && 'privacy' === $p['purpose'] ) {
		wpog_ok( 'notice' === $p['kind'] && ! preg_match( '/accett|acconsent|accept|consent/i', implode( ' ', $p['label'] ) ), "preset $id informs, it does not ask for consent" );
	}
}

// Sanitising.
$s = WPOG_Consents::sanitize( array( 'id' => 'X y', 'kind' => 'consent', 'required' => true, 'display' => 'text', 'locations' => array( 'cf7:*', 'bad place', 5 ) ) );
wpog_eq( false, $s['required'], 'a consent can never be required' );
wpog_eq( 'checkbox', $s['display'], 'a consent always has a box' );
wpog_eq( array( 'cf7:*' ), $s['locations'], 'invalid places are dropped' );
wpog_eq( false, WPOG_Consents::sanitize( array( 'kind' => 'objection', 'required' => true ) )['required'], 'an objection can never be required' );

// Saving and versions.
$base = array( 'id' => 't_terms', 'kind' => 'agreement', 'required' => true, 'label' => array( 'it_IT' => 'Accetto.', 'en_US' => 'I accept.' ), 'locations' => array( 'test' ) );
WPOG_Consents::save_all( array( $base ) );
$same = $base;
$same['title'] = 'Altro titolo';
$same['label'] = array_reverse( $base['label'], true );
wpog_eq( 1, WPOG_Consents::save_all( array( $same ) )[0]['version'], 'a new title keeps the version' );
$same['help'] = array( 'it_IT' => 'Nuova spiegazione' );
wpog_eq( 2, WPOG_Consents::save_all( array( $same ) )[0]['version'], 'a new explanation raises the version' );

// Conditions.
$cond = function ( $c, $ctx ) use ( $base ) {
	WPOG_Consents::save_all( array( array_merge( $base, array( 'conditions' => $c ) ) ) );
	return count( WPOG_Consents::for_location( 'test', '', $ctx ) );
};
wpog_eq( 0, $cond( array( 'audience' => 'guest' ), array( 'logged_in' => true ) ), 'guest item is hidden from customers' );
wpog_eq( 1, $cond( array( 'countries' => array( 'it' ) ), array( 'country' => 'IT' ) ), 'country matches' );
wpog_eq( 0, $cond( array( 'countries' => array( 'it' ) ), array( 'country' => 'FR' ) ), 'country does not match' );
wpog_eq( 1, $cond( array( 'countries' => array( 'it' ) ), array() ), 'unknown country does not hide' );
wpog_eq( 0, $cond( array( 'product_cats' => array( 7 ) ), array( 'product_cats' => array( 8 ) ) ), 'category does not match' );
wpog_eq( 0, $cond( array( 'products' => 'digital' ), array( 'products' => array( 'physical' ) ) ), 'digital item is hidden for goods' );
wpog_eq( 1, $cond( array( 'products' => 'digital' ), array( 'products' => array( 'physical', 'digital' ) ) ), 'digital item is shown in a mixed cart' );

// Rendering.
WPOG_Consents::save_all( array( array_merge( $base, array( 'label' => array( 'it_IT' => 'Accetto le [condizioni](terms).' ) ) ), array_merge( WPOG_Presets::get( 'soft_optin_shop' ), array( 'locations' => array( 'test' ) ) ), array_merge( WPOG_Presets::get( 'privacy_forms' ), array( 'locations' => array( 'test' ) ) ) ) );
$_POST = array();
$html  = WPOG_Consent_Renderer::html( 'test' );
wpog_ok( strpos( $html, '<a href="' . esc_url( WPOG_Settings::page_url( 'terms' ) ) . '" target="_blank" rel="noopener">condizioni</a>' ), 'link is rendered' );
wpog_ok( ! strpos( $html, 'checked' ), 'nothing is ticked in advance' );
wpog_eq( 2, substr_count( $html, 'type="checkbox"' ), 'text notice has no box' );
wpog_ok( strpos( WPOG_Consent_Renderer::html( 'test' ), 'id="wpog-consent-t_terms-2"' ), 'second copy gets its own id' );
$_POST = array( 'wpog_consent' => array( 't_terms' => WPOG_Consents::token( WPOG_Consents::get( 't_terms' ) ) ) );
wpog_eq( 1, substr_count( WPOG_Consent_Renderer::html( 'test' ), "checked='checked'" ), 'a returned form keeps the tick' );
wpog_eq( array(), WPOG_Consent_Renderer::validate( 'test' ), 'ticked form is valid' );
wpog_eq( array( 't_terms' ), array_keys( WPOG_Consent_Renderer::validate( 'test', '', array(), array() ) ), 'missing mandatory item is reported' );

// Records.
$given = $withdrawn = array();
add_action( 'wpog_consent_given', function ( $i ) use ( &$given ) { $given[] = $i['id']; } );
add_action( 'wpog_consent_withdrawn', function ( $i ) use ( &$withdrawn ) { $withdrawn[] = $i['id']; } );
$sub  = WPOG_Consent_Renderer::record( 'test', '9', array( 'email' => 'Persona@Example.test', 'page_url' => 'https://example.test/x?token=1' ) );
$rows = WPOG_Records::query( array( 'submission' => $sub ) )['rows'];
$act  = wp_list_pluck( $rows, 'action', 'item' );
wpog_eq( array( 'privacy_forms' => 'shown', 'soft_optin_shop' => 'shown', 't_terms' => 'given' ), $act, 'actions are right' );
wpog_eq( array( 't_terms', 'soft_optin_shop' ), $given, 'accepted and not refused items reach the newsletters' );
wpog_eq( 'https://example.test/x', $rows[0]['page_url'], 'query string is not stored' );
wpog_ok( strpos( wp_list_pluck( $rows, 'text', 'item' )['soft_optin_shop'], 'Puoi opporti' ), 'the explanation is part of the proof' );
wpog_eq( 3, count( WPOG_Records::for_subject( 'persona@example.test' ) ), 'found by e-mail, whatever the case' );
WPOG_Consent_Renderer::record( 'test', '9', array( 'email' => 'persona@example.test' ), array( 'soft_optin_shop' => true ) );
wpog_eq( array( 'soft_optin_shop' ), $withdrawn, 'an objection is passed on' );
wpog_eq( 'objected', WPOG_Records::state( 'persona@example.test' )['soft_optin_shop']['action'], 'latest state is the objection' );

// Texts that change while a page is open. The page is parsed like a browser would send it.
$_POST  = array();
$fields = function ( $html, $tick ) {
	$raw = array();
	preg_match_all( '/<input type="(checkbox|hidden)"[^>]* name="wpog_consent\[([a-z_]+)\](\[\])?" value="([^"]*)"/', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $i ) {
		if ( 'hidden' === $i[1] ) {
			$raw['_seen'][] = $i[4];
		} elseif ( in_array( $i[2], $tick, true ) ) {
			$raw[ $i[2] ] = $i[4];
		}
	}
	return WPOG_Consent_Renderer::posted( $raw );
};
$put = function ( $text, $notice = 'Avviso uno.', $kind = 'agreement' ) use ( $base ) {
	WPOG_Consents::save_all( array(
		array_merge( $base, array( 'kind' => $kind, 'label' => array( 'it_IT' => $text, 'en_US' => $text . ' EN' ) ) ),
		array( 'id' => 't_info', 'kind' => 'notice', 'label' => array( 'it_IT' => $notice ), 'locations' => array( 'test' ) ),
	) );
};
$proof = function ( $values ) {
	$id = WPOG_Consent_Renderer::record( 'test', '', array( 'email' => 'persona@example.test' ), $values );
	return wp_list_pluck( WPOG_Records::query( array( 'submission' => $id ) )['rows'], 'text', 'item' );
};
$history = array();
WPOG_Consents::save_all( array() );
$put( 'Accetto uno.' );
$page = WPOG_Consent_Renderer::html( 'test' );
$sent = $fields( $page, array( 't_terms' ) );
$put( 'Accetto due.', 'Avviso due.' );
wpog_eq( array(), WPOG_Consent_Renderer::validate( 'test', '', array(), $sent ), 'a tick on the previous text is accepted' );
wpog_eq( array( 't_info' => 'Avviso uno.', 't_terms' => 'Accetto uno.' ), $proof( $sent ), 'the proof holds the texts that were on the page' );
$row = WPOG_Records::for_subject( 'persona@example.test' )[1];
wpog_eq( array( 't_terms', '1' ), array( $row['item'], $row['item_version'] ), 'and their version' );
wpog_eq( array( 't_info' => 'Avviso uno.', 't_terms' => 'Accetto uno.' ), $proof( $fields( $page, array() ) ), 'also without a tick' );

$again  = WPOG_Texts::get( 'consent_changed' );
$refuse = function ( $values, $msg ) use ( $again, $proof ) {
	wpog_eq( array( 't_terms' => $again ), WPOG_Consent_Renderer::validate( 'test', '', array(), $values ), $msg );
	wpog_ok( ! isset( $proof( $values )['t_terms'] ), $msg . ', and nothing is recorded' );
};
$token = WPOG_Consents::token( WPOG_Consents::get( 't_terms' ) );
$refuse( WPOG_Consent_Renderer::posted( array( 't_terms' => '1' ) ), 'a tick without a text is asked again' );
$refuse( WPOG_Consent_Renderer::posted( array( 't_terms' => preg_replace( '/^2/', '1', $token ) ) ), 'a forged version is asked again' );
$refuse( WPOG_Consent_Renderer::posted( array( 't_terms' => '99' . substr( $token, 1 ) ) ), 'an unknown version is asked again' );
$refuse( WPOG_Consent_Renderer::posted( array( 't_terms' => str_replace( 'it_IT', 'en_US', $token ) ) ), 'a forged language is asked again' );
$refuse( WPOG_Consent_Renderer::posted( array( 't_terms' => '2.it_IT.0123456789abcdef' ) ), 'a forged signature is asked again' );
wpog_eq( 'Avviso due.', $proof( WPOG_Consent_Renderer::posted( array( '_seen' => array( 't_info=1.it_IT.0123456789abcdef' ) ) ) )['t_info'], 'a forged notice falls back to the current text' );
wpog_eq( 'Accetto due. EN', $proof( WPOG_Consent_Renderer::posted( array( 't_terms' => WPOG_Consents::token( WPOG_Consents::get( 't_terms' ), 'en_US' ) ) ) )['t_terms'], 'the language of the page counts, not that of the request' );

$_POST = array( 'wpog_consent' => array( 't_terms' => $sent['_seen']['t_terms'] ) );
wpog_eq( 0, substr_count( WPOG_Consent_Renderer::html( 'test' ), 'checked=' ), 'a tick is not carried over to a new text' );
$_POST = array();

$history['t_terms'][1]['until'] = time() - 91 * DAY_IN_SECONDS;
$refuse( $sent, 'a text that is too old is asked again' );
$put( 'Accetto tre.', 'Avviso due.' );
wpog_eq( array( 2 ), array_keys( $history['t_terms'] ), 'old texts are pruned' );
for ( $i = 0; $i < 25; $i++ ) {
	$put( "Prova $i." );
}
wpog_eq( 20, count( $history['t_terms'] ), 'only the latest texts are kept' );
$sent = $fields( WPOG_Consent_Renderer::html( 'test' ), array( 't_terms' ) );
$put( 'Prova 24.', 'Avviso uno.', 'declaration' );
$refuse( $sent, 'a box of another kind is asked again' );
WPOG_Consents::save_all( array() );
wpog_eq( array(), $history, 'nothing is kept of deleted items' );
$put( 'Tutto nuovo.' );
$refuse( WPOG_Consent_Renderer::posted( array( 't_terms' => $fields( $page, array( 't_terms' ) )['_seen']['t_terms'] ) ), 'an id that is used again does not revive the old text' );

$o = array_merge( WPOG_Presets::get( 'soft_optin_shop' ), array( 'locations' => array( 'test' ) ) );
WPOG_Consents::save_all( array( $o ) );
wpog_eq( array(), WPOG_Consent_Renderer::validate( 'test', '', array(), WPOG_Consent_Renderer::posted( array( 'soft_optin_shop' => '1' ) ) ), 'an objection always counts' );

// An objection holds until the person lifts it.
$soft   = WPOG_Consents::get( 'soft_optin_shop' );
$ctx    = array( 'source' => 'test', 'email' => 'contrario@example.test', 'user_id' => 0 );
$events = array();
$spy    = array(
	function ( $i ) use ( &$events ) { $events[] = '+' . $i['id']; },
	function ( $i ) use ( &$events ) { $events[] = '-' . $i['id']; },
);
add_action( 'wpog_consent_given', $spy[0] );
add_action( 'wpog_consent_withdrawn', $spy[1] );
$now = function () { return WPOG_Records::state( 'contrario@example.test' )['soft_optin_shop']['action']; };
WPOG_Records::log( array( $soft ), array(), $ctx );
wpog_eq( array( 'shown', array( '+soft_optin_shop' ) ), array( $now(), $events ), 'without an objection the customer is subscribed' );
WPOG_Records::log( array( $soft ), array( 'soft_optin_shop' => true ), $ctx );
$events = array();
WPOG_Records::log( array( $soft ), array(), $ctx );
wpog_eq( array( 'objected', array() ), array( $now(), $events ), 'an empty box in the next order does not undo an objection' );
WPOG_Records::lift( $soft, $ctx );
wpog_eq( array( 'lifted', array( '+soft_optin_shop' ) ), array( $now(), $events ), 'lifting it subscribes again' );
WPOG_Records::log( array( $soft ), array(), $ctx );
wpog_eq( 2, count( $events ), 'and later orders count again' );
WPOG_Records::withdraw( $soft, $ctx );
WPOG_Records::log( array( $soft ), array(), $ctx );
wpog_eq( array( 'objected', '-soft_optin_shop' ), array( $now(), end( $events ) ), 'leaving the newsletter is an objection too' );
$user = wp_insert_user( array( 'user_login' => 'wpog_c_' . wp_rand(), 'user_pass' => wp_generate_password(), 'user_email' => 'contrario@example.test' ) );
$n    = count( $events );
WPOG_Records::log( array( $soft ), array(), array( 'source' => 'test', 'user_id' => $user ) );
wpog_eq( $n, count( $events ), 'it holds in an account with the same address' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );
remove_action( 'wpog_consent_given', $spy[0] );
remove_action( 'wpog_consent_withdrawn', $spy[1] );

// Rows of version 1 arrive after newer ones: the date decides, not the id.
$late = array( 'source' => 'test', 'source_title' => 'wpog-tardi', 'email' => 'tardi@example.test', 'user_id' => 0, 'object_id' => 987654321 );
$news = WPOG_Consents::sanitize( array( 'id' => 't_late', 'kind' => 'consent', 'label' => array( 'it_IT' => 'Sì.' ) ) );
$add  = function ( $item, $how, $date ) use ( $wpdb, $late ) {
	if ( 'log' === $how ) {
		$sub = WPOG_Records::log( array( $item ), array( $item['id'] => true ), $late );
		$id  = WPOG_Records::query( array( 'submission' => $sub ) )['rows'][0]['id'];
	} else {
		$id = WPOG_Records::$how( $item, $late );
	}
	$wpdb->update( WPOG_Records::table(), array( 'created_at' => $date ), array( 'id' => $id ) );
	return (int) $id;
};
$ids = array(
	$add( $news, 'withdraw', '2026-05-01 10:00:00' ),
	$add( $soft, 'withdraw', '2026-05-01 10:00:00' ),
	$add( $news, 'log', '2024-05-01 10:00:00' ),
	$add( $soft, 'lift', '2024-05-01 10:00:00' ),
	$add( $soft, 'withdraw', '2023-05-01 10:00:00' ),
);
$wpdb->update( WPOG_Records::table(), array( 'source' => 'woocommerce_checkout' ), array( 'object_id' => 987654321 ) );
$state = WPOG_Records::state( 'tardi@example.test' );
wpog_eq( array( 'withdrawn', 'objected' ), array( $state['t_late']['action'], $state['soft_optin_shop']['action'] ), 'an old proof copied later does not become the present state' );
$fired = 0;
$count = function () use ( &$fired ) { $fired++; };
add_action( 'wpog_consent_given', $count );
WPOG_Records::log( array( $soft ), array(), array( 'source_title' => '' ) + $late );
remove_action( 'wpog_consent_given', $count );
wpog_eq( 0, $fired, 'an old lifting copied later does not end a newer objection' );
$order = array( $ids[1], $ids[0], $ids[3], $ids[2], $ids[4] );
$int   = function ( $rows ) { return array_map( 'intval', wp_list_pluck( $rows, 'id' ) ); };
wpog_eq( $order, $int( WPOG_Records::query( array( 'search' => 'wpog-tardi' ) )['rows'] ), 'the register lists by date' );
wpog_eq( array( $ids[4], $ids[2], $ids[3], $ids[0], $ids[1] ), array_slice( $int( WPOG_Records::for_order( 987654321 ) ), 0, 5 ), 'the order screen too, oldest first' );
$args = array( 'search' => 'wpog-tardi', 'per_page' => 1 );
$seen = array();
while ( ( $rows = WPOG_Records::query( $args )['rows'] ) && count( $seen ) < 9 ) {
	$seen[]         = (int) $rows[0]['id'];
	$args['before'] = $rows[0];
}
wpog_eq( $order, $seen, 'the export returns every row exactly once' );
$wpdb->delete( WPOG_Records::table(), array( 'object_id' => 987654321 ) );

// The key of the subject hash.
$before = WPOG_Records::subject( 'persona@example.test' );
$salt   = function () { return 'changed salts'; };
add_filter( 'salt', $salt );
wpog_ok( '' !== $before && WPOG_Records::subject( 'persona@example.test' ) === $before, 'changed WordPress salts do not separate proofs from their person' );
remove_filter( 'salt', $salt );
$row = $wpdb->get_row( "SELECT option_value v, autoload a FROM {$wpdb->options} WHERE option_name = 'wpog_secret'" );
wpog_ok( 64 === strlen( $row->v ) && 'no' === $row->a, 'the key is random and not loaded on every page' );
wpog_ok( false === strpos( wp_json_encode( WPOG_REST::export() ), $row->v ), 'the key is not exported' );
delete_option( 'wpog_secret_test' );
get_option( 'wpog_secret_test' ); // This request now believes that there is none.
$wpdb->query( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('wpog_secret_test', 'other', 'no')" );
wpog_eq( 'other', WPOG_Secret::load( 'wpog_secret_test' ), 'a key stored by a parallel request wins' );
delete_option( 'wpog_secret_test' );

// REST.
wp_set_current_user( 1 );
$call = function ( $method, $path, $body = null, $query = array() ) {
	$r = new WP_REST_Request( $method, '/wpog/v2' . $path );
	$r->set_query_params( $query );
	if ( null !== $body ) {
		$r->set_header( 'Content-Type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $r );
};
$d = $call( 'GET', '/consents' )->get_data();
wpog_eq( array( 'items', 'presets', 'integrations', 'locales', 'product_cats' ), array_keys( $d ), 'consents payload' );
wpog_eq( 400, $call( 'PUT', '/consents', array() )->get_status(), 'an empty body does not wipe the list' );
wpog_eq( 1, count( $call( 'PUT', '/consents', array( 'items' => array( $base ) ) )->get_data()['items'] ), 'list is saved' );
$d = $call( 'POST', '/consents/preview', array( 'item' => WPOG_Presets::get( 'terms_shop' ) ) )->get_data();
wpog_ok( strpos( $d['html'], 'wpog-consent__input' ) && count( $d['segments'] ) === 3, 'preview' );
$d = $call( 'GET', '/records', null, array( 'source' => 'test', 'per_page' => 2 ) )->get_data();
wpog_ok( 2 === count( $d['rows'] ) && $d['total'] > 6 && in_array( 'test', $d['facets']['source'], true ), 'records page' );
wpog_ok( ! isset( $d['rows'][0]['subject'] ), 'subject hash is not exposed' );
wpog_eq( "'=1+1", WPOG_REST_Consents::csv_cell( '=1+1' ), 'formulas are neutralised' );
// Withdrawals entered by the administrator.
class WPOG_Test_List extends WPOG_Integration {
	public $left = array();
	public function key() { return 'test_list'; }
	public function name() { return 'Test list'; }
	public function available() { return true; }
	public function register() {}
	public function unsubscribe( $email, $list, $ctx = array() ) { $this->left[] = "$email|$list"; }
}
$mail_list = new WPOG_Test_List();
$all       = new ReflectionProperty( 'WPOG_Integrations', 'items' );
$all->setAccessible( true );
$all->setValue( null, WPOG_Integrations::all() + array( 'test_list' => $mail_list ) );
$news = array_merge( WPOG_Presets::get( 'marketing_forms' ), array( 'locations' => array( 'test' ), 'connect' => array( array( 'provider' => 'test_list', 'list' => '7' ) ) ) );
WPOG_Consents::save_all( array( $base, $news ) );
$out = function ( $item, $email = 'voce@example.test' ) use ( $call ) {
	return $call( 'POST', '/records/withdraw', array( 'item' => $item, 'email' => $email ) );
};
wpog_eq( 404, $out( 'marketing_forms' )->get_status(), 'nothing to withdraw yet' );
WPOG_Records::log( WPOG_Consents::all(), array( 't_terms' => true, 'marketing_forms' => true ), array( 'source' => 'test', 'email' => 'voce@example.test', 'user_id' => 0, 'locale' => 'en_US' ) );
$r = $out( 'marketing_forms' );
$d = $r->get_data();
wpog_eq( array( 200, 'withdrawn', 'marketing_forms', 'admin', 0, '', '' ), array( $r->get_status(), $d['action'], $d['item'], $d['source'], $d['user_id'], $d['ip'], $d['user_agent'] ), 'withdrawal is recorded without the device of the administrator' );
wpog_eq( WPOG_Label::text( WPOG_Consents::localized( $news, 'label', 'en_US' ) ), strtok( $d['text'], "\n" ), 'text is in the language the person read' );
wpog_eq( array( 'voce@example.test|7' ), $mail_list->left, 'person leaves the connected list' );
wpog_eq( 404, $out( 'marketing_forms' )->get_status(), 'a consent is withdrawn once' );
wpog_eq( 400, $out( 't_terms' )->get_status(), 'an agreement cannot be withdrawn here' );
wpog_eq( 400, $out( 'marketing_forms', 'voce' )->get_status(), 'the address is checked' );
WPOG_Records::log( array( $news ), array( 'marketing_forms' => true ), array( 'source' => 'test', 'email' => 'altra@example.test', 'user_id' => 0 ) );
WPOG_Consents::save_all( array( $base ) );
$d = $out( 'marketing_forms', 'altra@example.test' )->get_data();
wpog_ok( 'withdrawn' === $d['action'] && '' !== $d['text'], 'works for a box that was deleted' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . WPOG_Records::table() . ' WHERE subject IN ( %s, %s )', WPOG_Records::subject( 'voce@example.test' ), WPOG_Records::subject( 'altra@example.test' ) ) );

wp_set_current_user( 0 );
wpog_eq( 401, $out( 'marketing_forms' )->get_status(), 'visitors cannot withdraw for others' );
WPOG_Consents::save_all( array( $base ) );
$d = (array) $call( 'GET', '/consents/current', null, array( 'items' => 't_terms,nope', 'locale' => 'en_US' ) )->get_data();
wpog_ok( array( 't_terms' ) === array_keys( $d ) && strpos( $d['t_terms']['html'], 'I accept.' ) && WPOG_Consents::token( WPOG_Consents::get( 't_terms' ), 'en_US' ) === $d['t_terms']['token'], 'old pages can fetch the current text' );
wpog_eq( 401, $call( 'GET', '/records' )->get_status(), 'visitors cannot read the register' );

$wpdb->query( 'DELETE FROM ' . WPOG_Records::table() . " WHERE source = 'test'" );

// Address of the visitor and limits.
$server  = $_SERVER;
$bucket  = 'test' . wp_rand();
$proxies = false;
add_filter( 'wpog_trust_proxy_headers', function () use ( &$proxies ) {
	return $proxies;
} );
$ip = function ( $remote, $forwarded = '' ) {
	$_SERVER['REMOTE_ADDR']          = $remote;
	$_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
	$_SERVER['HTTP_CLIENT_IP']       = '192.0.2.99';
	return WPOG_Logger::get_client_ip();
};
wpog_eq( '10.0.0.1', $ip( '10.0.0.1', '203.0.113.9' ), 'headers count only when the site declares a proxy' );
$proxies = true;
wpog_eq( '203.0.113.9', $ip( '10.0.0.1', '198.51.100.1, 203.0.113.9' ), 'the address the proxy added, not what the visitor sent' );
wpog_eq( array( '203.0.113.9', '2001:db8::9' ), array( $ip( '10.0.0.1', '203.0.113.9:4711' ), $ip( '10.0.0.1', '[2001:db8::9]:4711' ) ), 'without the port' );
wpog_eq( '10.0.0.1', $ip( '10.0.0.1', '203.0.113.9, unknown' ), 'nothing is guessed' );
wpog_eq( '10.0.0.1', $ip( '10.0.0.1' ), 'a request that did not pass the proxy' );
$proxies = 2;
wpog_eq( '203.0.113.9', $ip( '10.0.0.1', '1.1.1.1, 203.0.113.9, 10.0.0.2' ), 'two proxies in a row' );
wpog_eq( '10.0.0.1', $ip( '10.0.0.1', '203.0.113.9' ), 'one entry is missing' );
$passed = function ( $address, $n, $forwarded = '' ) use ( $ip, $bucket ) {
	$ok = 0;
	for ( $i = 1; $i <= $n; $i++ ) {
		$ip( sprintf( $address, $i ), sprintf( $forwarded, $i ) );
		$ok += (int) WPOG_REST::throttle( $bucket, 10 );
	}
	return $ok;
};
$proxies = false;
wpog_eq( 10, $passed( '2001:db8:1:2::%x', 40 ), 'one IPv6 network is one visitor' );
wpog_eq( 10, $passed( '2001:db8:1:3::%x', 40 ), 'the next one is another' );
wpog_eq( 10, $passed( '203.0.113.7', 15 ), 'one IPv4 address' );
wpog_eq( 0, $passed( '::ffff:203.0.113.7', 5 ), 'also when it is written as IPv6' );
$proxies = true;
wpog_eq( 10, $passed( '10.0.0.1', 40, '198.51.100.%d, 203.0.113.8' ), 'made-up entries do not help' );
$_SERVER = $server;

$counter = function ( $like ) use ( $wpdb ) {
	return $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name LIKE %s", $like ) );
};
WPOG_REST::hit( $bucket . 'x', 60 );
WPOG_REST::hit( $bucket . 'x', 60 );
wpog_eq( 3, WPOG_REST::hit( $bucket . 'x', 60 ), 'uses are counted' );
wpog_eq( array( '3' ), $counter( 'wpog\_n\_%\_' . md5( $bucket . 'x' ) ), 'in one row' );
$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->options SET option_name = %s WHERE option_name LIKE %s", 'wpog_n_1000000000_' . md5( $bucket . 'x' ), 'wpog\_n\_%\_' . md5( $bucket . 'x' ) ) );
WPOG_REST::hit( $bucket . 'y', 60 );
WPOG_REST::forget_hits();
wpog_eq( array( array(), array( '1' ) ), array( $counter( 'wpog\_n\_%\_' . md5( $bucket . 'x' ) ), $counter( 'wpog\_n\_%\_' . md5( $bucket . 'y' ) ) ), 'old counters are deleted, present ones stay' );
wpog_done();
