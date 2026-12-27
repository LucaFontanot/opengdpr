<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/connections-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wpog_sandbox( array( 'wpog_general', 'wpog_services', 'wpog_scripts', 'wpog_connections', 'wpog_connections_twice' ), array( 'wpog_services', 'wpog_scripts', 'wpog_connections', 'wpog_connections_twice' ) );
switch_to_locale( 'en_US' );
WPOG_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0, 'detections' => 1 ) );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );

// As if the buffer that rewrites the page had started.
$holds = new ReflectionProperty( 'WPOG_Blocker', 'holds' );
$holds->setAccessible( true );
$holds->setValue( null, true );

$page = function () {
	$print = new ReflectionMethod( 'WPOG_Connections', 'output' );
	$print->setAccessible( true );
	ob_start();
	echo '<!DOCTYPE html><html><head>';
	$print->invoke( null, 'head' );
	echo '</head><body>';
	$print->invoke( null, 'footer' );
	echo '</body></html>';
	return ob_get_clean();
};
$plain = function ( $html ) {
	// Scripts that a browser would run although nobody agreed: neither held back nor the gate.
	$bad  = array();
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'SCRIPT' ) ) {
		if ( 'text/plain' !== $tags->get_attribute( 'type' ) && 'wpog-gate' !== $tags->get_attribute( 'id' ) ) {
			$bad[] = $tags->get_attribute( 'src' ) . $tags->get_modifiable_text();
		}
	}
	return $bad;
};

/* Every entry of the catalogue. */
$catalogue = WPOG_Connections::catalogue();
wpog_ok( count( $catalogue ) > 50, 'catalogue has ' . count( $catalogue ) . ' services' );
$files = array();
foreach ( glob( WPOG_PLUGIN_DIR . 'includes/services/connections/*.php' ) as $f ) {
	$files = array_merge( $files, array_keys( require $f ) );
}
wpog_eq( array(), array_values( array_diff( $files, array_keys( $catalogue ) ) ), 'every connection is in the library' );
wpog_eq( count( $files ), count( array_unique( $files ) ), 'no service is described twice' );
$hostile = array( '"', "'", '`', '<', '>', '&', '\\', ' ', "\n", "\0", '</script>', '");alert(1);("', "');alert(1);('", '${alert(1)}' );
foreach ( $catalogue as $slug => $c ) {
	wpog_ok( in_array( $c['group'], WPOG_Connections::GROUPS, true ), "$slug: group" );
	wpog_ok( in_array( $c['place'], array( 'head', 'footer' ), true ), "$slug: place" );
	wpog_ok( ! empty( $c['link'] ) && 0 === strpos( $c['link'], 'https://' ), "$slug: help page" );
	$good = array();
	foreach ( $c['fields'] as $key => $f ) {
		wpog_ok( ! empty( $f['label'] ), "$slug: $key has a label" );
		$good[ $key ] = isset( $f['options'] ) ? (string) key( $f['options'] ) : $f['example'];
		if ( isset( $f['options'] ) ) {
			foreach ( array_keys( $f['options'] ) as $o ) {
				wpog_ok( ! preg_match( WPOG_Connections::UNSAFE, (string) $o ), "$slug: option $o is safe" );
			}
			continue;
		}
		wpog_ok( false !== preg_match( '~^(?:' . $f['pattern'] . ')$~D', '' ), "$slug: pattern of $key" );
		wpog_ok( empty( $f['find'] ) || false !== preg_match( '~' . $f['find'] . '~i', '' ), "$slug: search of $key" );
		foreach ( $hostile as $h ) {
			$checked = WPOG_Connections::check( $slug, array( $key => $f['example'] . $h . 'x' ) );
			wpog_ok( ! preg_match( WPOG_Connections::UNSAFE, implode( '', $checked['values'] ) ), "$slug: $key refuses " . wp_json_encode( $h ) );
			wpog_ok( ! preg_match( '~^(?:' . $f['pattern'] . ')$~D', $f['example'] . $h . 'x' ), "$slug: the pattern of $key itself refuses " . wp_json_encode( $h ) );
		}
		$start = microtime( true );
		foreach ( array( 'a', '1', 'a.', 'a-', '/', 'A1', '=' ) as $piece ) {
			WPOG_Connections::check( $slug, array( $key => str_repeat( $piece, 9000 ) . '<' ) );
		}
		wpog_ok( microtime( true ) - $start < 1, "$slug: $key answers quickly to long texts" );
	}
	$checked = WPOG_Connections::check( $slug, $good );
	wpog_eq( array(), $checked['errors'], "$slug: the examples are accepted" );
	$code = WPOG_Connections::code( $slug, $good );
	wpog_ok( '' !== $code, "$slug: code" );
	foreach ( array_keys( $c['fields'] ) as $key ) {
		wpog_ok( false === strpos( $code, '{' . $key . '}' ), "$slug: {{$key}} is replaced" );
	}
	wpog_ok( ! preg_match( '/<noscript|<!--|document\.write|currentScript/i', $code ), "$slug: nothing that cannot wait" );
	// The code pasted as it is gives the values back.
	$first = key( $c['fields'] );
	if ( ! empty( $c['fields'][ $first ]['find'] ) && false !== strpos( $code, $good[ $first ] ) ) {
		$again = WPOG_Connections::check( $slug, array( $first => $code ) );
		wpog_eq( $checked['values'][ $first ], $again['values'][ $first ], "$slug: $first is found in the code" );
	}
	// The addresses belong to this service also without our mark.
	preg_match_all( '#<script[^>]*\ssrc="([^"]+)"#', $code, $m );
	foreach ( $m[1] as $src ) {
		if ( false !== strpos( $src, 'example.' ) ) {
			continue; // A server of the owner: only the mark tells what it is.
		}
		wpog_eq( $slug, WPOG_Services::match_url( $src ), "$slug: $src is known" );
	}
	// Held back in a page.
	wpog_eq( true, WPOG_Connections::save( $slug, $good ), "$slug: saved" );
	$out = WPOG_Blocker::rewrite( $page() );
	wpog_eq( array(), $plain( $out ), "$slug: nothing runs before the choice" );
	wpog_ok( false !== strpos( $out, 'data-wpog-service="' . $slug . '"' ), "$slug: waits for its own consent" );
	wpog_ok( false === strpos( $out, 'data-wpog-own' ), "$slug: the mark does not leave the server" );
	WPOG_Connections::remove( $slug );
	$s = WPOG_Services::get( $slug );
	wpog_ok( ! $s['active'] || 'auto' === $s['source'], "$slug: gone from the list" );
	wpog_ok( ! $s['decided'], "$slug: still held back if the site loads it by itself" );
}

/* One connection from start to end. */
wpog_eq( '', trim( strip_tags( $page() ) ), 'an empty page has no code' );
$bad = WPOG_Connections::save( 'google-analytics', array( 'id' => 'UA' ) );
wpog_ok( is_array( $bad ) && isset( $bad['id'] ), 'a wrong value gives an error' );
wpog_ok( is_array( WPOG_Connections::save( 'google-analytics', array() ) ), 'an empty value gives an error' );
wpog_eq( array(), WPOG_Connections::saved(), 'nothing is saved then' );
WPOG_Connections::save( 'google-analytics', array( 'id' => ' g-abcdef1234 ' ) );
wpog_eq( array( 'id' => 'G-ABCDEF1234' ), WPOG_Connections::running( 'google-analytics' ), 'spaces and small letters are corrected' );
wpog_ok( WPOG_Services::get( 'google-analytics' )['active'], 'the service is in the list' );
wpog_ok( in_array( 'google-analytics', wp_list_pluck( WPOG_Public::config()['services'], 'slug' ), true ), 'the banner lists it' );
$out = WPOG_Blocker::rewrite( $page() );
wpog_eq( array(), get_option( 'wpog_connections_twice', array() ), 'its own code is not a double' );
wp_set_current_user( 0 );
WPOG_Blocker::rewrite( '<!DOCTYPE html><html><head><script async src="https://www.googletagmanager.com/gtag/js?id=G-OTHER12"></script></head><body></body></html>' );
wpog_eq( array( 'google-analytics' ), array_keys( get_option( 'wpog_connections_twice', array() ) ), 'a second tag is noticed' );
wp_set_current_user( (int) $admin[0] );

// Changed in the database by somebody else.
$raw = get_option( 'wpog_connections' );
$raw['google-analytics']['values']['id'] = 'G-1");alert(1);("';
update_option( 'wpog_connections', $raw );
wpog_eq( '', WPOG_Connections::code( 'google-analytics', $raw['google-analytics']['values'] ), 'a bad value in the database prints nothing' );
WPOG_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ) );

// Taken off the list, paused, advanced consent mode, necessary.
WPOG_Services::deactivate( 'google-analytics' );
wpog_ok( false === strpos( $page(), 'G-ABCDEF1234' ), 'off the list means off the page' );
WPOG_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ) );
wpog_ok( false !== strpos( $page(), 'G-ABCDEF1234' ), 'connected again' );
WPOG_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ), false );
wpog_ok( false === strpos( $page(), 'G-ABCDEF1234' ), 'paused' );
wpog_ok( WPOG_Services::needs_consent( 'google-analytics' ), 'paused, but held back if the site loads it' );
WPOG_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ) );
WPOG_Settings::update( 'general', array( 'consent_mode_advanced' => 1 ) );
wpog_eq( 2, count( $plain( WPOG_Blocker::rewrite( $page() ) ) ), 'in advanced mode Google starts with everything denied' );
WPOG_Settings::update( 'general', array( 'consent_mode_advanced' => 0 ) );

/* A page that is never rewritten gets no code that should wait. */
$holds->setValue( null, false );
wpog_ok( false === strpos( $page(), 'G-ABCDEF1234' ), 'no code without the buffer' );
$holds->setValue( null, true );
$raw   = $page();
$clear = new ReflectionMethod( 'WPOG_Blocker', 'without_own' );
$clear->setAccessible( true );
wpog_ok( false !== strpos( $raw, 'data-wpog-own' ) && false === strpos( $clear->invoke( null, $raw ), 'G-ABCDEF1234' ), 'and none when the rewriting fails' );

/* The region is read from the pasted code, server names from what people type. */
foreach ( array( 'mixpanel', 'amplitude', 'fullstory', 'sentry', 'posthog', 'intercom', 'hubspot', 'amazon-ads' ) as $slug ) {
	foreach ( array_keys( $catalogue[ $slug ]['fields']['region']['options'] ) as $region ) {
		$in           = array_map( function ( $f ) { return isset( $f['example'] ) ? $f['example'] : ''; }, $catalogue[ $slug ]['fields'] );
		$in['region'] = $region;
		$code         = WPOG_Connections::code( $slug, $in );
		$region       = 'amazon-ads' === $slug && 'EU' === $region ? $catalogue[ $slug ]['fields']['region']['default'] : $region;
		wpog_eq( (string) $region, WPOG_Connections::check( $slug, array( 'id' => $code ) )['values']['region'], "$slug: region $region is read from the code" );
	}
}
foreach ( array( 'Stats.Example.com/Stats' => 'stats.example.com/Stats', 'https://stats.example.xn--p1ai/' => 'stats.example.xn--p1ai', '192.168.1.10:8080' => '192.168.1.10:8080', '..com' => '', 'a.b:999999' => '', 'a@b.com' => '', 'a.com?x' => '', 'javascript:x' => '' ) as $typed => $kept ) {
	wpog_eq( $kept, WPOG_Connections::check( 'matomo', array( 'server' => $typed, 'site' => '1' ) )['values']['server'], "server $typed" );
}
wpog_ok( false === strpos( WPOG_Connections::code( 'vwo', array( 'id' => '123456' ) ), '\\\\d' ), 'expressions of the provider are not escaped twice' );

/* What the owner decided about a service survives a connection. */
WPOG_Services::activate( 'hotjar' );
WPOG_Connections::save( 'hotjar', array( 'id' => '1234567' ) );
WPOG_Connections::remove( 'hotjar' );
wpog_ok( WPOG_Services::get( 'hotjar' )['active'], 'a service listed by hand stays listed' );
WPOG_Connections::save( 'hotjar', array( 'id' => '1234567' ) );
WPOG_Services::deactivate( 'hotjar' );
WPOG_Connections::import( array( 'wpog_connections' => WPOG_Connections::saved() ) );
wpog_eq( null, WPOG_Connections::running( 'hotjar' ), 'an import does not switch on what was off' );
$raw                             = get_option( 'wpog_connections' );
$raw['hotjar']['values']['id'] = 'old form';
update_option( 'wpog_connections', $raw );
wpog_eq( true, WPOG_Connections::save( 'hotjar', $raw['hotjar']['values'], false ), 'an old value can still be paused' );
WPOG_Connections::remove( 'hotjar' );

/* What counts as a second copy. */
delete_option( 'wpog_connections_twice' );
wp_set_current_user( 0 );
WPOG_Connections::met( array() );
WPOG_Blocker::rewrite( '<!DOCTYPE html><html><head><link rel="preconnect" href="https://www.googletagmanager.com/gtag/js"><script>gtag("event","lead");</script></head><body></body></html>' );
wpog_eq( array(), get_option( 'wpog_connections_twice', array() ), 'an event and a preconnect are no second copy' );
wp_set_current_user( (int) $admin[0] );

/* Who may write. */
$request = function ( $method, $slug, $body = array() ) {
	$r = new WP_REST_Request( $method, '/wpog/v2/connections' . $slug );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	return rest_do_request( $r );
};
wpog_eq( 200, $request( 'GET', '' )->get_status(), 'read' );
$r = $request( 'PUT', '/meta-pixel', array( 'values' => array( 'id' => 'x' ) ) );
wpog_ok( 400 === $r->get_status() && isset( $r->get_data()['data']['fields'] ), 'errors by field' );
wpog_eq( 404, $request( 'PUT', '/unknown', array() )->get_status(), 'unknown service' );
$elsewhere = function () use ( $request ) {
	return array_column( $request( 'GET', '' )->get_data()['items'], 'elsewhere', 'slug' )['hotjar'];
};
WPOG_Scripts::save_all( array( array( 'name' => 'Pasted', 'type' => 'src', 'content' => 'https://static.hotjar.com/c/hotjar-1.js', 'active' => 1 ) ) );
WPOG_Settings::update( 'general', array( 'advanced' => 1 ) );
wpog_eq( array( 'Pasted' ), $elsewhere(), 'a script of the owner loads it too' );
WPOG_Settings::update( 'general', array( 'advanced' => 0 ) );
wpog_eq( array(), $elsewhere(), 'not when the advanced settings are off' );
wpog_ok( null !== WPOG_Connections::running( 'google-analytics' ), 'connections do not depend on them' );
WPOG_Scripts::save_all( array() );
$stop = function ( $caps ) {
	unset( $caps['unfiltered_html'] );
	return $caps;
};
add_filter( 'user_has_cap', $stop );
wpog_eq( 403, $request( 'PUT', '/google-analytics', array( 'values' => array( 'id' => 'G-ZZZZZZ1234' ) ) )->get_status(), 'who may not add code cannot connect' );
wpog_eq( 403, $request( 'DELETE', '/google-analytics' )->get_status(), 'nor disconnect' );
WPOG_Connections::import( array( 'wpog_connections' => array( 'google-analytics' => array( 'active' => 1, 'values' => array( 'id' => 'G-ZZZZZZ1234' ) ) ) ) );
wpog_eq( 'G-ABCDEF1234', WPOG_Connections::running( 'google-analytics' )['id'], 'nor import' );
remove_filter( 'user_has_cap', $stop );
WPOG_Connections::import( array( 'wpog_connections' => array( 'google-analytics' => array( 'active' => 1, 'values' => array( 'id' => 'G-ZZZZZZ1234' ) ), 'meta-pixel' => 'x', 'nothing' => array(), 'tawk' => array( 'values' => array( 'id' => '"x' ) ) ) ) );
wpog_eq( array( 'google-analytics' ), array_keys( WPOG_Connections::saved() ), 'an import keeps only what is right' );
wpog_eq( 'G-ZZZZZZ1234', WPOG_Connections::running( 'google-analytics' )['id'], 'import' );
wp_set_current_user( 0 );
wpog_eq( 401, $request( 'GET', '' )->get_status(), 'visitors cannot read the list' );

/* Adverts. */
wpog_eq( '', do_shortcode( '[wpog_ad slot="1234567890"]' ), 'no advert without the account' );
WPOG_Connections::save( 'google-adsense', array( 'id' => 'ca-pub-1234567890123456' ) );
$ad = WPOG_Blocker::rewrite( '<!DOCTYPE html><html><head></head><body>' . do_shortcode( '[wpog_ad slot="1234567890"]' ) . '</body></html>' );
wpog_ok( false !== strpos( $ad, 'data-ad-slot="1234567890"' ) && array() === $plain( $ad ), 'an AdSense place waits' );
wpog_eq( '', do_shortcode( '[wpog_ad slot=\'1"onload=x\']' ), 'a wrong slot prints nothing' );
WPOG_Connections::save( 'google-ad-manager', array_map( function ( $f ) { return $f['example']; }, array_filter( $catalogue['google-ad-manager']['fields'], function ( $f ) { return isset( $f['example'] ); } ) ) );
$ad = WPOG_Blocker::rewrite( '<!DOCTYPE html><html><head></head><body>' . do_shortcode( '[wpog_ad unit="/1234567/home/top" sizes="300x250, 336x280,x"]' ) . '</body></html>' );
wpog_ok( false !== strpos( $ad, '[[300,250],[336,280]]' ) && array() === $plain( $ad ), 'an Ad Manager place waits' );
foreach ( array( '/7654321/home', '/1234567,7654321/home', '/1234567/</script>', '/1234567/a"b', '/1234567/a\'b', 'home', '/12/' ) as $unit ) {
	$ad = WPOG_Ads::shortcode( array( 'unit' => $unit, 'sizes' => '300x250' ) );
	wpog_ok( '' === $ad, "unit $unit is refused" );
}

// The files of an advert follow the service that shows it.
$ads = 'https://tpc.googlesyndication.com/safeframe/1-0-40/html/container.html';
foreach ( array( 'google-adsense', 'google-ads' ) as $slug ) {
	WPOG_Connections::remove( $slug );
}
wpog_eq( 'google-ad-manager', WPOG_Services::match_url( $ads ), 'Ad Manager alone takes the files of its adverts' );
wpog_eq( 'google-adsense', WPOG_Services::match_url( 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js' ), 'but not the code of AdSense' );
WPOG_Connections::save( 'google-adsense', array( 'id' => 'ca-pub-1234567890123456' ) );
wpog_eq( 'google-adsense', WPOG_Services::match_url( $ads ), 'with AdSense they stay where they were' );

/* Links and buttons. The filter is for addresses, so no page may be chosen. */
WPOG_Settings::update( 'general', array( 'privacy_page_id' => 0, 'cookie_page_id' => 0 ) );
wpog_eq( '<a href="#wpog-settings" class="">Go</a>', do_shortcode( '[wpog_link label="Go"]' ), 'link to the preferences' );
wpog_ok( false !== strpos( do_shortcode( '[wpog_link type="button"]' ), 'wpog-open' ), 'button for the preferences' );
wpog_eq( '', do_shortcode( '[wpog_link to="elsewhere"]' ), 'unknown target' );
add_filter( 'wpog_page_url', function ( $url, $which ) { return 'privacy' === $which ? 'https://example.org/privacy/' : ( 'cookie' === $which ? '' : $url ); }, 99, 2 );
wpog_eq( '<a href="https://example.org/privacy/">A &amp; B</a>', do_shortcode( '[wpog_link to="privacy" label="A & B"]' ), 'link to a page' );
wpog_ok( false !== strpos( do_shortcode( '[wpog_link to="privacy" type="button" class="x y"]' ), 'class="wp-element-button button x y"' ), 'button to a page' );
wpog_eq( '', do_shortcode( '[wpog_link to="cookie"]' ), 'nothing for a page that does not exist' );
wpog_ok( false === strpos( WPOG_Links::shortcode( array( 'to' => 'privacy', 'label' => '<img src=x onerror=alert(1)>', 'class' => '"><script>' ) ), '<img' ), 'texts are escaped' );
$row = do_shortcode( '[wpog_links]' );
wpog_ok( false !== strpos( $row, 'example.org/privacy' ) && false !== strpos( $row, '#wpog-settings' ), 'all the links' );
$footer = function () { ob_start(); WPOG_Links::footer(); return ob_get_clean(); };
wpog_eq( '', $footer(), 'no row in the footer unless asked' );
WPOG_Settings::update( 'general', array( 'footer_links' => 1 ) );
wpog_ok( false !== strpos( $footer(), 'wpog-links' ), 'row in the footer' );

wp_set_current_user( (int) $admin[0] );
$menu = wp_create_nav_menu( 'wpog test ' . wp_rand() );
$add  = function ( $body ) {
	$r = new WP_REST_Request( 'POST', '/wpog/v2/codes/menu' );
	$r->set_body_params( $body );
	return rest_do_request( $r )->get_status();
};
wpog_eq( 200, $add( array( 'menu' => $menu, 'to' => 'settings', 'label' => 'O\'Hara <b>' ) ), 'added to a menu' );
wpog_eq( 409, $add( array( 'menu' => $menu, 'to' => 'settings' ) ), 'not twice' );
wpog_eq( 400, $add( array( 'menu' => $menu, 'to' => 'cookie' ) ), 'not a page that does not exist' );
$items = wp_get_nav_menu_items( $menu );
wpog_ok( 1 === count( $items ) && '#wpog-settings' === $items[0]->url && "O'Hara" === html_entity_decode( $items[0]->title, ENT_QUOTES ), 'address and text of the entry' );
wp_delete_nav_menu( $menu );

wpog_done();
