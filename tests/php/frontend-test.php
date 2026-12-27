<?php
/**
 * wp eval-file tests/php/frontend-test.php
 */

require_once __DIR__ . '/helpers.php';

/* Presets: complete, and readable in both palettes. */
$presets = WPOG_Design::presets();
wpog_eq( 10, count( $presets ), 'ten presets' );
wpog_eq( 10, count( array_unique( wp_list_pluck( $presets, 'id' ) ) ), 'preset ids are unique' );
$expected = WPOG_Schema::defaults( 'design' );
unset( $expected['banner']['logo'], $expected['banner']['logo_width'], $expected['custom_css'] );
foreach ( $presets as $p ) {
	$d = $p['design'];
	wpog_eq( array_keys( $expected ), array_keys( $d ), $p['id'] . ': all groups' );
	wpog_eq( $d, WPOG_Schema::sanitize( 'design', $d ), $p['id'] . ': survives the sanitiser unchanged' );
	foreach ( array( 'colors', 'colors_dark' ) as $set ) {
		$c = $d[ $set ];
		foreach ( array( array( 'text', 'surface', 4.5 ), array( 'muted', 'surface', 4.5 ), array( 'link', 'surface', 4.5 ), array( 'button_text', 'button', 4.5 ), array( 'button2_text', 'button2', 4.5 ), array( 'button', 'surface', 3 ), array( 'toggle_on', 'surface', 3 ), array( 'toggle_off', 'surface', 3 ) ) as $pair ) {
			$ratio = WPOG_Design::contrast( $c[ $pair[0] ], $c[ $pair[1] ] );
			wpog_ok( $ratio >= $pair[2], sprintf( '%s %s: %s on %s is %.2f', $p['id'], $set, $pair[0], $pair[1], $ratio ) );
		}
	}
}

/* CSS */
$css = WPOG_Design::css( array( 'scheme' => 'auto', 'type' => array( 'family' => 'custom', 'custom' => 'Inter;}</style><script>x' ), 'shape' => array( 'radius' => 7 ) ) );
wpog_ok( false !== strpos( $css, '--wpog-radius:7px;' ), 'numbers get a unit' );
wpog_ok( false !== strpos( $css, 'prefers-color-scheme:dark' ), 'auto adds the dark palette' );
wpog_ok( false === strpos( $css, '<' ) && 2 + 1 === substr_count( $css, '{' ), 'a font name cannot leave its declaration' );
wpog_ok( false === strpos( WPOG_Design::css( array() ), '--wpog-font:' ), 'an inherited font sets nothing' );

/* Payload from the browser */
$good = array(
	'id'         => '0b8f3a52-6f0e-4d0a-9c3e-0123456789ab',
	'date'       => '2026-12-25T10:00:00.000Z',
	'version'    => '1.0',
	'action'     => 'custom',
	'categories' => array( 'necessary' => true, 'analytics' => true, 'marketing' => 'true' ),
	'services'   => array( 'google-analytics' => true, '<b>' => true, 'x' => 1 ),
);
$v = WPOG_Consent::validate( $good );
wpog_eq( array( 'necessary' => true, 'analytics' => true, 'marketing' => false ), $v['categories'], 'only a real true counts, and categories that were not offered stay out' );
wpog_eq( array( 'google-analytics' => true ), $v['services'], 'bad service names and values are dropped' );
foreach ( array( 'id' => 'abc', 'date' => 'yesterday', 'version' => '<script>', 'action' => 'close', 'categories' => 'all' ) as $key => $bad ) {
	wpog_eq( null, WPOG_Consent::validate( array( $key => $bad ) + $good ), "bad $key is refused" );
}
wpog_eq( null, WPOG_Consent::validate( null ), 'no payload is refused' );

/* Public endpoint */
$send = function ( $origin, $body, $route = '/wpog/v2/consent' ) {
	$_SERVER['HTTP_ORIGIN'] = $origin;
	$r = new WP_REST_Request( 'POST', $route );
	$r->set_header( 'content-type', 'text/plain' );
	$r->set_body( is_string( $body ) ? $body : wp_json_encode( $body ) );
	return rest_do_request( $r );
};
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
$home                   = untrailingslashit( home_url() );
$count                  = WPOG_Logger::stats()['total'];
$good['id']             = wp_generate_uuid4();
wpog_eq( 200, $send( $home, $good )->get_status(), 'same site is accepted' );
wpog_eq( $count + 1, WPOG_Logger::stats()['total'], 'and logged' );

/* The export goes on from the last row it has seen: every row once, in the order of the list. */
$ids  = wp_list_pluck( WPOG_Logger::query( array( 'per_page' => 60 ) )['rows'], 'id' );
$seen = array();
$last = null;
do {
	$rows = WPOG_Logger::query( array( 'before' => $last, 'per_page' => 7 ) )['rows'];
	$last = end( $rows );
	$seen = array_merge( $seen, wp_list_pluck( $rows, 'id' ) );
} while ( 7 === count( $rows ) && count( $seen ) < 60 );
wpog_eq( array_slice( $ids, 0, count( $seen ) ), array_slice( $seen, 0, count( $ids ) ), 'pages of the export neither repeat nor skip' );
$resources = WPOG_Public::preload( array() );
wpog_ok( ! $resources || false !== strpos( $resources[0]['href'], 'consent' ), 'the hint names the style of the banner' );
wpog_eq( 403, $send( 'https://evil.example', $good )->get_status(), 'another site is refused' );
wpog_eq( 403, $send( $home . '.evil.example', $good )->get_status(), 'a look-alike host is refused' );
wpog_eq( 403, $send( '', $good )->get_status(), 'no origin is refused' );
wpog_eq( 400, $send( $home, 'nonsense' )->get_status(), 'nonsense is refused' );

/* Many services: nothing is lost and the cookie stays under the limit of the browsers */
$many             = $good;
$many['services'] = array();
foreach ( array_merge( array_keys( WPOG_Services::library() ), array_map( function ( $i ) { return 'snippet-abcdef' . $i; }, range( 10, 30 ) ) ) as $i => $slug ) {
	$many['services'][ $slug ] = 0 !== $i % 3;
}
wpog_ok( count( $many['services'] ) > 150, 'more than 150 services' );
wpog_eq( $many['services'], WPOG_Consent::validate( $many )['services'], 'none is cut off' );
$cookie = WPOG_Consent::pack( WPOG_Consent::validate( $many ) );
wpog_ok( strlen( 'wpog_consent=' . rawurlencode( $cookie ) ) < 4096, 'the cookie fits: ' . strlen( rawurlencode( $cookie ) ) );
wpog_eq( $many['services'], WPOG_Consent::validate( json_decode( $cookie, true ) )['services'], 'and gives the same list back' );
wpog_eq( $good['services']['google-analytics'], json_decode( WPOG_Consent::pack( WPOG_Consent::validate( $good ) ), true )['services']['google-analytics'], 'a normal cookie stays readable' );
wpog_eq( 200, $send( $home, $many )->get_status(), 'the long list is accepted' );
wpog_eq( null, WPOG_Consent::validate( array( 'categories' => null ) + $many ), 'a broken long list is refused' );
wpog_eq( 400, $send( $home, array( 'x' => str_repeat( 'a', 70000 ) ) + $many )->get_status(), 'a huge body is refused' );

/* The proof says what was chosen for each service, not only for the category */
$mixed = array( 'id' => wp_generate_uuid4(), 'action' => 'custom', 'categories' => array( 'necessary' => true, 'analytics' => false ), 'services' => array( 'google-analytics' => true, 'microsoft-clarity' => false ) ) + $good;
wpog_eq( 200, $send( $home, $mixed )->get_status(), 'a mixed choice is accepted' );
wpog_eq( 'google-analytics.~microsoft-clarity', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT services FROM ' . WPOG_Logger::table_name() . ' WHERE consent_id = %s', $mixed['id'] ) ), 'the choice of each service is stored' );
wp_set_current_user( 1 );
$rows = rest_do_request( new WP_REST_Request( 'GET', '/wpog/v2/cookie-log' ) )->get_data()['rows'];
$rows = array_values( array_filter( $rows, function ( $r ) use ( $mixed ) {
	return $r->consent_id === $mixed['id'];
} ) );
wpog_eq( array( array( 'name' => 'Google Analytics 4', 'category' => 'analytics', 'on' => true ), array( 'name' => 'Microsoft Clarity', 'category' => 'analytics', 'on' => false ) ), $rows[0]->services, 'the register shows their names' );
wp_set_current_user( 0 );
$kept = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT services FROM ' . WPOG_Logger::table_name() . ' WHERE consent_id = %s', $good['id'] ) );
wpog_eq( 'google-analytics', $kept, 'a choice for one service too' );

/* Strangers cannot fill the register with names of their own */
$junk             = array( 'id' => wp_generate_uuid4() ) + $good;
$junk['services'] = array( 'google-analytics' => true );
for ( $i = 0; $i < 2000; $i++ ) {
	$junk['services'][ 'invented-' . $i ] = true;
}
wpog_eq( 200, $send( $home, $junk )->get_status(), 'a choice with invented services is accepted' );
wpog_eq( 'google-analytics', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT services FROM ' . WPOG_Logger::table_name() . ' WHERE consent_id = %s', $junk['id'] ) ), 'but only services of this site are stored' );

/* A version written before its format was fixed is logged, not refused */
$old = array( 'version' => 'May 2026 – agg. privacy', 'id' => wp_generate_uuid4() ) + $good;
wpog_eq( 200, $send( $home, $old )->get_status(), 'a version with spaces is accepted' );
$row = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT policy_version FROM ' . WPOG_Logger::table_name() . ' WHERE consent_id = %s', $old['id'] ) );
wpog_ok( (bool) preg_match( '/^May-2026[\w.\-]*$/', (string) $row ) && strlen( $row ) <= 20, 'and logged in the fixed format: ' . $row );
$_COOKIE['wpog_consent'] = wp_slash( wp_json_encode( $old ) );
wpog_eq( null, WPOG_Consent::current(), 'but it is not a valid choice for the current version' );

/* Reader */
$_COOKIE['wpog_consent'] = wp_slash( WPOG_Consent::pack( array( 'version' => WPOG_Settings::get( 'general', 'policy_version' ) ) + WPOG_Consent::validate( $many ) ) );
$slugs = array_keys( $many['services'] );
wpog_ok( ! WPOG_Consent::allowed( $slugs[0] ) && WPOG_Consent::allowed( $slugs[1] ), 'allowed() reads the short list' );
$_COOKIE['wpog_consent'] = wp_slash( wp_json_encode( array_merge( $good, array( 'version' => WPOG_Settings::get( 'general', 'policy_version' ) ) ) ) );
wpog_ok( WPOG_Consent::allowed( 'analytics' ) && WPOG_Consent::allowed( 'google-analytics' ) && WPOG_Consent::allowed( 'necessary' ), 'allowed() reads categories and services' );
wpog_ok( ! WPOG_Consent::allowed( 'marketing' ) && ! WPOG_Consent::allowed( 'functional' ), 'allowed() is false for the rest' );
unset( $_COOKIE['wpog_consent'] );
wpog_ok( ! WPOG_Consent::allowed( 'analytics' ), 'no cookie, nothing allowed' );
wpog_ok( WPOG_Consent::duration() >= 184, 'a refusal holds for six months' );

/* Administrator's log */
wp_set_current_user( 0 );
wpog_eq( 401, rest_do_request( new WP_REST_Request( 'GET', '/wpog/v2/cookie-log' ) )->get_status(), 'the log is private' );
wp_set_current_user( 1 );
$r = new WP_REST_Request( 'GET', '/wpog/v2/cookie-log' );
$r->set_query_params( array( 'action' => 'custom', 'per_page' => 1 ) );
$log = rest_do_request( $r )->get_data();
wpog_eq( 1, count( $log['rows'] ), 'page size' );
wpog_eq( 30, count( $log['stats']['days'] ), 'thirty days' );
wpog_ok( end( $log['stats']['days'] )['custom'] >= 1, 'today counts the new choice' );

/* Cross domain */
$before = get_option( WPOG_Cross_Domain::OPTION );
$r      = new WP_REST_Request( 'PUT', '/wpog/v2/cross-domains' );
$r->set_header( 'content-type', 'application/json' );
$r->set_body( wp_json_encode( array( 'domains' => array(
	array( 'domain' => 'https://Shop.Example.com/path?x', 'active' => 1 ),
	array( 'domain' => '*.wild.example', 'active' => 1 ),
	array( 'domain' => 'off.example', 'active' => 0 ),
	array( 'domain' => '<script>', 'active' => 1 ),
) ) ) );
$saved = rest_do_request( $r )->get_data();
wpog_eq( array( 'shop.example.com', '*.wild.example', 'off.example' ), wp_list_pluck( $saved['domains'], 'domain' ), 'domains are cleaned' );
foreach ( array( 'https://shop.example.com' => true, 'https://www.shop.example.com' => true, 'https://a.b.wild.example' => true, 'https://notwild.example' => false, 'https://off.example' => false, 'https://shop.example.com.evil.test' => false ) as $origin => $ok ) {
	wpog_eq( $ok, WPOG_Cross_Domain::is_allowed( $origin ), $origin );
}
wpog_eq( 200, $send( 'https://shop.example.com', $good, '/wpog/v1/consent-bridge/log' )->get_status(), 'bridge logs a listed domain' );
wpog_eq( 403, $send( 'https://evil.example', $good, '/wpog/v1/consent-bridge/log' )->get_status(), 'bridge refuses the others' );
do_action( 'wpog_import', array( 'wpog_cross_domains' => array( array( 'domain' => 'imported.example', 'active' => 1 ) ) ) );
wpog_ok( WPOG_Cross_Domain::is_allowed( 'https://imported.example' ), 'import' );
false === $before ? delete_option( WPOG_Cross_Domain::OPTION ) : update_option( WPOG_Cross_Domain::OPTION, $before );
unset( $_SERVER['HTTP_ORIGIN'] );

/* Page output */
/* Portugal: the complaints book, only for shops that sell to consumers */
if ( class_exists( 'WooCommerce' ) ) {
	$profile = WPOG_Settings::get( 'profile' );
	$country = array();
	$as      = function () use ( &$country, $profile ) {
		return $country + $profile;
	};
	add_filter( 'pre_option_wpog_profile', $as );
	foreach ( array( array( 'PT', 'consumers', true ), array( 'PT', 'business', false ), array( 'IT', 'consumers', false ) ) as $case ) {
		$country = array( 'country' => $case[0], 'sells_to' => $case[1] );
		WPOG_Settings::flush();
		wpog_eq( $case[2], false !== strpos( do_shortcode( '[wpog_links]' ), 'href="https://www.livroreclamacoes.pt"' ), "complaints book: {$case[0]}, {$case[1]}" );
	}
	remove_filter( 'pre_option_wpog_profile', $as );
	WPOG_Settings::flush();
	wpog_eq( 'Livro de Reclamações Eletrónico', WPOG_Texts::builtin( 'link_complaints', 'pt' ), 'with its official name in Portuguese' );
}

$html = do_shortcode( '[wpog_settings label="<img src=x onerror=1>" class="a b\"c"]' );
wpog_ok( false === strpos( $html, '<img' ) && false !== strpos( $html, 'wpog-open' ), 'settings shortcode is escaped' );
wpog_ok( false !== strpos( do_shortcode( '[wpog_settings type="link"]' ), 'href="#wpog-settings"' ), 'settings link' );
wpog_ok( false !== strpos( do_shortcode( '[wpog_cookie_table]' ), 'wpog_consent' ), 'the cookie table lists the plugin\'s own cookie' );
wpog_ok( false === strpos( WPOG_Public::json( array( 'x' => '</script><!--' ) ), '<' ), 'configuration cannot end its script' );
$a = WPOG_Public::config();
$_COOKIE['wpog_consent'] = wp_slash( wp_json_encode( $good ) );
wpog_eq( $a, WPOG_Public::config(), 'the configuration ignores the visitor\'s cookie' );
unset( $_COOKIE['wpog_consent'] );

wpog_done();
