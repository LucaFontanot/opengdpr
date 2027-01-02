<?php
/**
 * wp eval-file tests/php/frontend-test.php
 */

require_once __DIR__ . '/helpers.php';

/* Presets: complete, and readable in both palettes. */
$presets = Liberonda_Privacy_Design::presets();
liberonda_privacy_eq( 10, count( $presets ), 'ten presets' );
liberonda_privacy_eq( 10, count( array_unique( wp_list_pluck( $presets, 'id' ) ) ), 'preset ids are unique' );
$expected = Liberonda_Privacy_Schema::defaults( 'design' );
unset( $expected['banner']['logo'], $expected['banner']['logo_width'], $expected['custom_css'] );
foreach ( $presets as $p ) {
	$d = $p['design'];
	liberonda_privacy_eq( array_keys( $expected ), array_keys( $d ), $p['id'] . ': all groups' );
	liberonda_privacy_eq( $d, Liberonda_Privacy_Schema::sanitize( 'design', $d ), $p['id'] . ': survives the sanitiser unchanged' );
	foreach ( array( 'colors', 'colors_dark' ) as $set ) {
		$c = $d[ $set ];
		foreach ( array( array( 'text', 'surface', 4.5 ), array( 'muted', 'surface', 4.5 ), array( 'link', 'surface', 4.5 ), array( 'button_text', 'button', 4.5 ), array( 'button2_text', 'button2', 4.5 ), array( 'button', 'surface', 3 ), array( 'toggle_on', 'surface', 3 ), array( 'toggle_off', 'surface', 3 ) ) as $pair ) {
			$ratio = Liberonda_Privacy_Design::contrast( $c[ $pair[0] ], $c[ $pair[1] ] );
			liberonda_privacy_ok( $ratio >= $pair[2], sprintf( '%s %s: %s on %s is %.2f', $p['id'], $set, $pair[0], $pair[1], $ratio ) );
		}
	}
}

/* CSS */
$css = Liberonda_Privacy_Design::css( array( 'scheme' => 'auto', 'type' => array( 'family' => 'custom', 'custom' => 'Inter;}</style><script>x' ), 'shape' => array( 'radius' => 7 ) ) );
liberonda_privacy_ok( false !== strpos( $css, '--lbp-radius:7px;' ), 'numbers get a unit' );
liberonda_privacy_ok( false !== strpos( $css, 'prefers-color-scheme:dark' ), 'auto adds the dark palette' );
liberonda_privacy_ok( false === strpos( $css, '<' ) && 2 + 1 === substr_count( $css, '{' ), 'a font name cannot leave its declaration' );
liberonda_privacy_ok( false === strpos( Liberonda_Privacy_Design::css( array() ), '--lbp-font:' ), 'an inherited font sets nothing' );

/* Payload from the browser */
$good = array(
	'id'         => '0b8f3a52-6f0e-4d0a-9c3e-0123456789ab',
	'date'       => '2026-12-25T10:00:00.000Z',
	'version'    => '1.0',
	'action'     => 'custom',
	'categories' => array( 'necessary' => true, 'analytics' => true, 'marketing' => 'true' ),
	'services'   => array( 'google-analytics' => true, '<b>' => true, 'x' => 1 ),
);
$v = Liberonda_Privacy_Consent::validate( $good );
liberonda_privacy_eq( array( 'necessary' => true, 'analytics' => true, 'marketing' => false ), $v['categories'], 'only a real true counts, and categories that were not offered stay out' );
liberonda_privacy_eq( array( 'google-analytics' => true ), $v['services'], 'bad service names and values are dropped' );
foreach ( array( 'id' => 'abc', 'date' => 'yesterday', 'version' => '<script>', 'action' => 'close', 'categories' => 'all' ) as $key => $bad ) {
	liberonda_privacy_eq( null, Liberonda_Privacy_Consent::validate( array( $key => $bad ) + $good ), "bad $key is refused" );
}
liberonda_privacy_eq( null, Liberonda_Privacy_Consent::validate( null ), 'no payload is refused' );

/* Public endpoint */
$send = function ( $origin, $body, $route = '/liberonda-privacy/v1/consent' ) {
	$_SERVER['HTTP_ORIGIN'] = $origin;
	$r = new WP_REST_Request( 'POST', $route );
	$r->set_header( 'content-type', 'text/plain' );
	$r->set_body( is_string( $body ) ? $body : wp_json_encode( $body ) );
	return rest_do_request( $r );
};
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
$home                   = untrailingslashit( home_url() );
$count                  = Liberonda_Privacy_Logger::stats()['total'];
$good['id']             = wp_generate_uuid4();
liberonda_privacy_eq( 200, $send( $home, $good )->get_status(), 'same site is accepted' );
liberonda_privacy_eq( $count + 1, Liberonda_Privacy_Logger::stats()['total'], 'and logged' );

/* The export goes on from the last row it has seen: every row once, in the order of the list. */
$ids  = wp_list_pluck( Liberonda_Privacy_Logger::query( array( 'per_page' => 60 ) )['rows'], 'id' );
$seen = array();
$last = null;
do {
	$rows = Liberonda_Privacy_Logger::query( array( 'before' => $last, 'per_page' => 7 ) )['rows'];
	$last = end( $rows );
	$seen = array_merge( $seen, wp_list_pluck( $rows, 'id' ) );
} while ( 7 === count( $rows ) && count( $seen ) < 60 );
liberonda_privacy_eq( array_slice( $ids, 0, count( $seen ) ), array_slice( $seen, 0, count( $ids ) ), 'pages of the export neither repeat nor skip' );
$resources = Liberonda_Privacy_Public::preload( array() );
liberonda_privacy_ok( ! $resources || false !== strpos( $resources[0]['href'], 'consent' ), 'the hint names the style of the banner' );
liberonda_privacy_eq( 403, $send( 'https://evil.example', $good )->get_status(), 'another site is refused' );
liberonda_privacy_eq( 403, $send( $home . '.evil.example', $good )->get_status(), 'a look-alike host is refused' );
liberonda_privacy_eq( 403, $send( '', $good )->get_status(), 'no origin is refused' );
liberonda_privacy_eq( 400, $send( $home, 'nonsense' )->get_status(), 'nonsense is refused' );

/* Many services: nothing is lost and the cookie stays under the limit of the browsers */
$many             = $good;
$many['services'] = array();
foreach ( array_merge( array_slice( array_keys( Liberonda_Privacy_Services::library() ), 0, 170 ), array_map( function ( $i ) { return 'snippet-abcdef' . $i; }, range( 10, 30 ) ) ) as $i => $slug ) {
	$many['services'][ $slug ] = 0 !== $i % 3;
}
liberonda_privacy_ok( count( $many['services'] ) > 150, 'more than 150 services' );
liberonda_privacy_eq( $many['services'], Liberonda_Privacy_Consent::validate( $many )['services'], 'none is cut off' );
$cookie = Liberonda_Privacy_Consent::pack( Liberonda_Privacy_Consent::validate( $many ) );
liberonda_privacy_ok( strlen( 'liberonda_privacy_consent=' . rawurlencode( $cookie ) ) < 4096, 'the cookie fits: ' . strlen( rawurlencode( $cookie ) ) );
liberonda_privacy_eq( $many['services'], Liberonda_Privacy_Consent::validate( json_decode( $cookie, true ) )['services'], 'and gives the same list back' );
liberonda_privacy_eq( $good['services']['google-analytics'], json_decode( Liberonda_Privacy_Consent::pack( Liberonda_Privacy_Consent::validate( $good ) ), true )['services']['google-analytics'], 'a normal cookie stays readable' );
liberonda_privacy_eq( 200, $send( $home, $many )->get_status(), 'the long list is accepted' );
liberonda_privacy_eq( null, Liberonda_Privacy_Consent::validate( array( 'categories' => null ) + $many ), 'a broken long list is refused' );
liberonda_privacy_eq( 400, $send( $home, array( 'x' => str_repeat( 'a', 70000 ) ) + $many )->get_status(), 'a huge body is refused' );

/* The proof says what was chosen for each service, not only for the category */
$mixed = array( 'id' => wp_generate_uuid4(), 'action' => 'custom', 'categories' => array( 'necessary' => true, 'analytics' => false ), 'services' => array( 'google-analytics' => true, 'microsoft-clarity' => false ) ) + $good;
liberonda_privacy_eq( 200, $send( $home, $mixed )->get_status(), 'a mixed choice is accepted' );
liberonda_privacy_eq( 'google-analytics.~microsoft-clarity', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT services FROM ' . Liberonda_Privacy_Logger::table_name() . ' WHERE consent_id = %s', $mixed['id'] ) ), 'the choice of each service is stored' );
wp_set_current_user( 1 );
$rows = rest_do_request( new WP_REST_Request( 'GET', '/liberonda-privacy/v1/cookie-log' ) )->get_data()['rows'];
$rows = array_values( array_filter( $rows, function ( $r ) use ( $mixed ) {
	return $r->consent_id === $mixed['id'];
} ) );
liberonda_privacy_eq( array( array( 'name' => 'Google Analytics 4', 'category' => 'analytics', 'on' => true ), array( 'name' => 'Microsoft Clarity', 'category' => 'analytics', 'on' => false ) ), $rows[0]->services, 'the register shows their names' );
wp_set_current_user( 0 );
$kept = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT services FROM ' . Liberonda_Privacy_Logger::table_name() . ' WHERE consent_id = %s', $good['id'] ) );
liberonda_privacy_eq( 'google-analytics', $kept, 'a choice for one service too' );

/* Strangers cannot fill the register with names of their own */
$junk             = array( 'id' => wp_generate_uuid4() ) + $good;
$junk['services'] = array( 'google-analytics' => true );
for ( $i = 0; $i < 2000; $i++ ) {
	$junk['services'][ 'invented-' . $i ] = true;
}
liberonda_privacy_eq( 200, $send( $home, $junk )->get_status(), 'a choice with invented services is accepted' );
liberonda_privacy_eq( 'google-analytics', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT services FROM ' . Liberonda_Privacy_Logger::table_name() . ' WHERE consent_id = %s', $junk['id'] ) ), 'but only services of this site are stored' );

/* A version written before its format was fixed is logged, not refused */
$old = array( 'version' => 'May 2026 – agg. privacy', 'id' => wp_generate_uuid4() ) + $good;
liberonda_privacy_eq( 200, $send( $home, $old )->get_status(), 'a version with spaces is accepted' );
$row = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT policy_version FROM ' . Liberonda_Privacy_Logger::table_name() . ' WHERE consent_id = %s', $old['id'] ) );
liberonda_privacy_ok( (bool) preg_match( '/^May-2026[\w.\-]*$/', (string) $row ) && strlen( $row ) <= 20, 'and logged in the fixed format: ' . $row );
$_COOKIE['liberonda_privacy_consent'] = wp_slash( wp_json_encode( $old ) );
liberonda_privacy_eq( null, Liberonda_Privacy_Consent::current(), 'but it is not a valid choice for the current version' );

/* Reader */
$_COOKIE['liberonda_privacy_consent'] = wp_slash( Liberonda_Privacy_Consent::pack( array( 'version' => Liberonda_Privacy_Settings::get( 'general', 'policy_version' ) ) + Liberonda_Privacy_Consent::validate( $many ) ) );
$slugs = array_keys( $many['services'] );
liberonda_privacy_ok( ! Liberonda_Privacy_Consent::allowed( $slugs[0] ) && Liberonda_Privacy_Consent::allowed( $slugs[1] ), 'allowed() reads the short list' );
$_COOKIE['liberonda_privacy_consent'] = wp_slash( wp_json_encode( array_merge( $good, array( 'version' => Liberonda_Privacy_Settings::get( 'general', 'policy_version' ) ) ) ) );
liberonda_privacy_ok( Liberonda_Privacy_Consent::allowed( 'analytics' ) && Liberonda_Privacy_Consent::allowed( 'google-analytics' ) && Liberonda_Privacy_Consent::allowed( 'necessary' ), 'allowed() reads categories and services' );
liberonda_privacy_ok( ! Liberonda_Privacy_Consent::allowed( 'marketing' ) && ! Liberonda_Privacy_Consent::allowed( 'functional' ), 'allowed() is false for the rest' );
unset( $_COOKIE['liberonda_privacy_consent'] );
liberonda_privacy_ok( ! Liberonda_Privacy_Consent::allowed( 'analytics' ), 'no cookie, nothing allowed' );
liberonda_privacy_ok( Liberonda_Privacy_Consent::duration() >= 184, 'a refusal holds for six months' );

/* Administrator's log */
wp_set_current_user( 0 );
liberonda_privacy_eq( 401, rest_do_request( new WP_REST_Request( 'GET', '/liberonda-privacy/v1/cookie-log' ) )->get_status(), 'the log is private' );
wp_set_current_user( 1 );
$r = new WP_REST_Request( 'GET', '/liberonda-privacy/v1/cookie-log' );
$r->set_query_params( array( 'action' => 'custom', 'per_page' => 1 ) );
$log = rest_do_request( $r )->get_data();
liberonda_privacy_eq( 1, count( $log['rows'] ), 'page size' );
liberonda_privacy_eq( 30, count( $log['stats']['days'] ), 'thirty days' );
liberonda_privacy_ok( end( $log['stats']['days'] )['custom'] >= 1, 'today counts the new choice' );

/* Cross domain */
$before = get_option( Liberonda_Privacy_Cross_Domain::OPTION );
$r      = new WP_REST_Request( 'PUT', '/liberonda-privacy/v1/cross-domains' );
$r->set_header( 'content-type', 'application/json' );
$r->set_body( wp_json_encode( array( 'domains' => array(
	array( 'domain' => 'https://Shop.Example.com/path?x', 'active' => 1 ),
	array( 'domain' => '*.wild.example', 'active' => 1 ),
	array( 'domain' => 'off.example', 'active' => 0 ),
	array( 'domain' => '<script>', 'active' => 1 ),
) ) ) );
$saved = rest_do_request( $r )->get_data();
liberonda_privacy_eq( array( 'shop.example.com', '*.wild.example', 'off.example' ), wp_list_pluck( $saved['domains'], 'domain' ), 'domains are cleaned' );
foreach ( array( 'https://shop.example.com' => true, 'https://www.shop.example.com' => true, 'https://a.b.wild.example' => true, 'https://notwild.example' => false, 'https://off.example' => false, 'https://shop.example.com.evil.test' => false ) as $origin => $ok ) {
	liberonda_privacy_eq( $ok, Liberonda_Privacy_Cross_Domain::is_allowed( $origin ), $origin );
}
liberonda_privacy_eq( 200, $send( 'https://shop.example.com', $good, '/liberonda-privacy/v1/consent-bridge/log' )->get_status(), 'bridge logs a listed domain' );
liberonda_privacy_eq( 403, $send( 'https://evil.example', $good, '/liberonda-privacy/v1/consent-bridge/log' )->get_status(), 'bridge refuses the others' );
liberonda_privacy_eq( 400, $send( 'https://shop.example.com', $good + array( 'filler' => str_repeat( 'a', 70000 ) ), '/liberonda-privacy/v1/consent-bridge/log' )->get_status(), 'bridge refuses an oversized body' );
// The two public reads stop at a limit too.
global $wpdb;
foreach ( array( 'bridge-script' => '/consent-bridge', 'vendors' => '/tcf/vendors' ) as $bucket => $path ) {
	for ( $i = 0; $i < 1000; $i++ ) {
		Liberonda_Privacy_REST::throttle( $bucket, 1000 );
	}
	liberonda_privacy_eq( 429, rest_do_request( new WP_REST_Request( 'GET', '/liberonda-privacy/v1' . $path ) )->get_status(), "$path has a limit" );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'liberonda\\_privacy\\_n\\_%'" );
do_action( 'liberonda_privacy_import', array( 'liberonda_privacy_cross_domains' => array( array( 'domain' => 'imported.example', 'active' => 1 ) ) ) );
liberonda_privacy_ok( Liberonda_Privacy_Cross_Domain::is_allowed( 'https://imported.example' ), 'import' );
false === $before ? delete_option( Liberonda_Privacy_Cross_Domain::OPTION ) : update_option( Liberonda_Privacy_Cross_Domain::OPTION, $before );
unset( $_SERVER['HTTP_ORIGIN'] );

/* Page output */
/* Portugal: the complaints book, only for shops that sell to consumers */
if ( class_exists( 'WooCommerce' ) ) {
	$profile = Liberonda_Privacy_Settings::get( 'profile' );
	$country = array();
	$as      = function () use ( &$country, $profile ) {
		return $country + $profile;
	};
	add_filter( 'pre_option_liberonda_privacy_profile', $as );
	foreach ( array( array( 'PT', 'consumers', true ), array( 'PT', 'business', false ), array( 'IT', 'consumers', false ) ) as $case ) {
		$country = array( 'country' => $case[0], 'sells_to' => $case[1] );
		Liberonda_Privacy_Settings::flush();
		liberonda_privacy_eq( $case[2], false !== strpos( do_shortcode( '[liberonda_privacy_links]' ), 'href="https://www.livroreclamacoes.pt"' ), "complaints book: {$case[0]}, {$case[1]}" );
	}
	remove_filter( 'pre_option_liberonda_privacy_profile', $as );
	Liberonda_Privacy_Settings::flush();
	liberonda_privacy_eq( 'Livro de Reclamações Eletrónico', Liberonda_Privacy_Texts::builtin( 'link_complaints', 'pt' ), 'with its official name in Portuguese' );
}

$html = do_shortcode( '[liberonda_privacy_settings label="<img src=x onerror=1>" class="a b\"c"]' );
liberonda_privacy_ok( false === strpos( $html, '<img' ) && false !== strpos( $html, 'lbp-open' ), 'settings shortcode is escaped' );
liberonda_privacy_ok( false !== strpos( do_shortcode( '[liberonda_privacy_settings type="link"]' ), 'href="#lbp-settings"' ), 'settings link' );
liberonda_privacy_ok( false !== strpos( do_shortcode( '[liberonda_privacy_cookie_table]' ), 'liberonda_privacy_consent' ), 'the cookie table lists the plugin\'s own cookie' );
liberonda_privacy_ok( false === strpos( Liberonda_Privacy_Public::json( array( 'x' => '</script><!--' ) ), '<' ), 'configuration cannot end its script' );
/* What comes along with a choice goes into the register, never into the cookie */
global $wpdb;
$row  = function ( $id ) use ( $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE consent_id = %s ORDER BY id DESC LIMIT 1', Liberonda_Privacy_Logger::table_name(), $id ), ARRAY_A );
};
$new  = function ( $more = array() ) use ( $good ) {
	return $more + array( 'id' => wp_generate_uuid4(), 'date' => gmdate( 'Y-m-d\TH:i:s.000\Z' ) ) + $good;
};
$note = Liberonda_Privacy_Notices::remember( Liberonda_Privacy_Public::config() );
liberonda_privacy_ok( 64 === strlen( $note ) && $note === Liberonda_Privacy_Notices::remember( Liberonda_Privacy_Public::config() ), 'the notice shown has a hash' );
$copy = Liberonda_Privacy_Notices::get( Liberonda_Privacy_Notices::id( $note ) );
liberonda_privacy_ok( $copy && isset( $copy->content['texts']['banner_message'], $copy->content['services'][0]['name'] ), 'and a copy with its texts and services' );
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.6778.86 Safari/537.36 Edg/131.0.2903.70';
$one = $new( array( 'method' => 'close', 'action' => 'reject_all', 'page' => '/carrello/?email=a@b.it', 'gpc' => true, 'notice' => $note ) );
$got = $send( $home, $one );
$r   = $row( $one['id'] );
liberonda_privacy_eq( array( 'close', '/carrello', '1', '0', (string) Liberonda_Privacy_Notices::id( $note ), 'reject_all', 'Edg 131, Windows' ), array( $r['method'], $r['page'], $r['gpc'], $r['late'], $r['notice'], $r['action'], $r['user_agent'] ), 'method, page, signal, copy of the notice, short browser' );
liberonda_privacy_eq( null, array_diff_key( Liberonda_Privacy_Consent::validate( $one ), array_flip( array( 'id', 'date', 'version', 'categories', 'services', 'action' ) ) ) ?: null, 'nothing of it is in the cookie' );
$one = $new( array( 'method' => 'x', 'page' => 'https://evil.example/', 'notice' => str_repeat( 'a', 64 ), 'gpc' => 'yes' ) );
$send( $home, $one, '/liberonda-privacy/v1/ui' );
$r = $row( $one['id'] );
liberonda_privacy_eq( array( '', '', '0', '0' ), array( $r['method'], $r['page'], $r['gpc'], $r['notice'] ), 'the neutral address works, and values that are not ours stay out' );
if ( class_exists( 'WooCommerce' ) ) {
	$one = $new( array( 'page' => '/checkout/order-received/123/' ) );
	$send( $home, $one );
	liberonda_privacy_eq( '/checkout', $row( $one['id'] )['page'], 'nothing after the page of an order' );
}
foreach ( array( 3 => 200, 8 => 400 ) as $days => $status ) {
	$one = $new( array( 'late' => true, 'date' => gmdate( 'Y-m-d\TH:i:s\Z', time() - $days * DAY_IN_SECONDS ) ) );
	liberonda_privacy_eq( $status, $send( $home, $one )->get_status(), "a proof $days days late" );
}
$one = $new( array( 'late' => true, 'date' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 3 * DAY_IN_SECONDS ) ) );
$send( $home, $one );
$r = $row( $one['id'] );
liberonda_privacy_eq( array( '1', gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) ), array( $r['late'], substr( $r['given_at'], 0, 10 ) ), 'it keeps the day of the choice' );
$send( $home, $one );
liberonda_privacy_eq( '1', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT COUNT(*) FROM %i WHERE consent_id = %s', Liberonda_Privacy_Logger::table_name(), $one['id'] ) ), 'a proof sent twice is stored once' );
$one = $new( array( 'late' => true, 'date' => gmdate( 'Y-m-d\TH:i:s\Z', time() + DAY_IN_SECONDS ) ) );
$send( $home, $one );
liberonda_privacy_eq( gmdate( 'Y-m-d' ), substr( $row( $one['id'] )['given_at'], 0, 10 ), 'and is never in the future' );
liberonda_privacy_ok( ! array_diff( array_keys( Liberonda_Privacy_Logger::CONTEXT ), array_keys( $r ) ), 'every column is in the table' );
foreach ( array( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1' => 'Safari 18, iPhone', 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0' => 'Firefox 133, Linux', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36' => 'Chrome 131, Android', 'curl/8' => '' ) as $ua => $short ) {
	liberonda_privacy_eq( $short, Liberonda_Privacy_Logger::browser( $ua ), 'browser: ' . $short );
}
unset( $_SERVER['HTTP_USER_AGENT'] );

/* Choices that are lost are counted */
require_once __DIR__ . '/sandbox.php';
liberonda_privacy_sandbox( array( Liberonda_Privacy_Consent::LOST ), array( Liberonda_Privacy_Consent::LOST ) );
$send( 'https://altro.example', $new() );
$send( 'https://altro.example', $new() );
liberonda_privacy_eq( array( 'origin' => 2, 'limit' => 0, 'hosts' => array( 'altro.example' => 2 ) ), Liberonda_Privacy_Consent::lost()[ gmdate( 'Y-m-d' ) ], 'with the host that was refused' );
unset( $_SERVER['HTTP_ORIGIN'] );

/* A site in a folder of a shared host has a cookie of its own */
liberonda_privacy_eq( array( 'cookie' => 'liberonda_privacy_consent' ), Liberonda_Privacy_Consent::cookie_config(), 'one site: the usual cookie' );
add_filter( 'liberonda_privacy_shared_host', '__return_true' );
$name = Liberonda_Privacy_Consent::cookie_name();
liberonda_privacy_ok( 1 === preg_match( '/^liberonda_privacy_consent_\w+$/', $name ), 'shared host: another name' );
$_COOKIE['liberonda_privacy_consent'] = wp_slash( wp_json_encode( $new( array( 'version' => Liberonda_Privacy_Settings::get( 'general', 'policy_version' ) ) ) ) );
liberonda_privacy_eq( null, Liberonda_Privacy_Consent::current(), 'the cookie of the other site is not read' );
unset( $_COOKIE['liberonda_privacy_consent'] );
remove_filter( 'liberonda_privacy_shared_host', '__return_true' );

$a = Liberonda_Privacy_Public::config();
$_COOKIE['liberonda_privacy_consent'] = wp_slash( wp_json_encode( $good ) );
liberonda_privacy_eq( $a, Liberonda_Privacy_Public::config(), 'the configuration ignores the visitor\'s cookie' );
unset( $_COOKIE['liberonda_privacy_consent'] );

liberonda_privacy_done();
