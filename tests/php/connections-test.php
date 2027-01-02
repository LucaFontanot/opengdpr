<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/connections-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

liberonda_privacy_sandbox( array( 'liberonda_privacy_general', 'liberonda_privacy_services', 'liberonda_privacy_scripts', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice' ), array( 'liberonda_privacy_services', 'liberonda_privacy_scripts', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice' ) );
switch_to_locale( 'en_US' );
Liberonda_Privacy_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0, 'detections' => 1 ) );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) $admin[0] );

// As if the buffer that rewrites the page had started.
$holds = new ReflectionProperty( 'Liberonda_Privacy_Blocker', 'holds' );
$holds->setAccessible( true );
$holds->setValue( null, true );

$page = function () {
	$print = new ReflectionMethod( 'Liberonda_Privacy_Connections', 'output' );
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
		if ( 'text/plain' !== $tags->get_attribute( 'type' ) && 'lbp-gate' !== $tags->get_attribute( 'id' ) ) {
			$bad[] = $tags->get_attribute( 'src' ) . $tags->get_modifiable_text();
		}
	}
	return $bad;
};

/* Every entry of the catalogue. */
$catalogue = Liberonda_Privacy_Connections::catalogue();
liberonda_privacy_ok( count( $catalogue ) > 50, 'catalogue has ' . count( $catalogue ) . ' services' );
$files = array();
foreach ( glob( LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/services/connections/*.php' ) as $f ) {
	$files = array_merge( $files, array_keys( require $f ) );
}
liberonda_privacy_eq( array(), array_values( array_diff( $files, array_keys( $catalogue ) ) ), 'every connection is in the library' );
liberonda_privacy_eq( count( $files ), count( array_unique( $files ) ), 'no service is described twice' );
$hostile = array( '"', "'", '`', '<', '>', '&', '\\', ' ', "\n", "\0", '</script>', '");alert(1);("', "');alert(1);('", '${alert(1)}' );
foreach ( $catalogue as $slug => $c ) {
	liberonda_privacy_ok( in_array( $c['group'], Liberonda_Privacy_Connections::GROUPS, true ), "$slug: group" );
	liberonda_privacy_ok( in_array( $c['place'], array( 'head', 'footer' ), true ), "$slug: place" );
	liberonda_privacy_ok( ! empty( $c['link'] ) && 0 === strpos( $c['link'], 'https://' ), "$slug: help page" );
	$good = array();
	foreach ( $c['fields'] as $key => $f ) {
		liberonda_privacy_ok( ! empty( $f['label'] ), "$slug: $key has a label" );
		$good[ $key ] = isset( $f['options'] ) ? (string) key( $f['options'] ) : $f['example'];
		if ( isset( $f['options'] ) ) {
			foreach ( array_keys( $f['options'] ) as $o ) {
				liberonda_privacy_ok( ! preg_match( Liberonda_Privacy_Connections::UNSAFE, (string) $o ), "$slug: option $o is safe" );
			}
			continue;
		}
		liberonda_privacy_ok( false !== preg_match( '~^(?:' . $f['pattern'] . ')$~D', '' ), "$slug: pattern of $key" );
		liberonda_privacy_ok( empty( $f['find'] ) || false !== preg_match( '~' . $f['find'] . '~i', '' ), "$slug: search of $key" );
		foreach ( $hostile as $h ) {
			$checked = Liberonda_Privacy_Connections::check( $slug, array( $key => $f['example'] . $h . 'x' ) );
			liberonda_privacy_ok( ! preg_match( Liberonda_Privacy_Connections::UNSAFE, implode( '', $checked['values'] ) ), "$slug: $key refuses " . wp_json_encode( $h ) );
			liberonda_privacy_ok( ! preg_match( '~^(?:' . $f['pattern'] . ')$~D', $f['example'] . $h . 'x' ), "$slug: the pattern of $key itself refuses " . wp_json_encode( $h ) );
		}
		$start = microtime( true );
		foreach ( array( 'a', '1', 'a.', 'a-', '/', 'A1', '=' ) as $piece ) {
			Liberonda_Privacy_Connections::check( $slug, array( $key => str_repeat( $piece, 9000 ) . '<' ) );
		}
		liberonda_privacy_ok( microtime( true ) - $start < 1, "$slug: $key answers quickly to long texts" );
	}
	$checked = Liberonda_Privacy_Connections::check( $slug, $good );
	liberonda_privacy_eq( array(), $checked['errors'], "$slug: the examples are accepted" );
	$code = Liberonda_Privacy_Connections::code( $slug, $good );
	liberonda_privacy_ok( '' !== $code, "$slug: code" );
	foreach ( array_keys( $c['fields'] ) as $key ) {
		liberonda_privacy_ok( false === strpos( $code, '{' . $key . '}' ), "$slug: {{$key}} is replaced" );
	}
	liberonda_privacy_ok( ! preg_match( '/<noscript|<!--|document\.write|currentScript/i', $code ), "$slug: nothing that cannot wait" );
	// The code pasted as it is gives the values back.
	$first = key( $c['fields'] );
	if ( ! empty( $c['fields'][ $first ]['find'] ) && false !== strpos( $code, $good[ $first ] ) ) {
		$again = Liberonda_Privacy_Connections::check( $slug, array( $first => $code ) );
		liberonda_privacy_eq( $checked['values'][ $first ], $again['values'][ $first ], "$slug: $first is found in the code" );
	}
	// The addresses belong to this service also without our mark.
	preg_match_all( '#<script[^>]*\ssrc="([^"]+)"#', $code, $m );
	foreach ( $m[1] as $src ) {
		if ( false !== strpos( $src, 'example.' ) ) {
			continue; // A server of the owner: only the mark tells what it is.
		}
		liberonda_privacy_eq( $slug, Liberonda_Privacy_Services::match_url( $src ), "$slug: $src is known" );
	}
	// Held back in a page.
	liberonda_privacy_eq( true, Liberonda_Privacy_Connections::save( $slug, $good ), "$slug: saved" );
	$out = Liberonda_Privacy_Blocker::rewrite( $page() );
	liberonda_privacy_eq( array(), $plain( $out ), "$slug: nothing runs before the choice" );
	liberonda_privacy_ok( false !== strpos( $out, 'data-lbp-service="' . $slug . '"' ), "$slug: waits for its own consent" );
	liberonda_privacy_ok( false === strpos( $out, 'data-lbp-own' ), "$slug: the mark does not leave the server" );
	Liberonda_Privacy_Connections::remove( $slug );
	$s = Liberonda_Privacy_Services::get( $slug );
	liberonda_privacy_ok( ! $s['active'] || 'auto' === $s['source'], "$slug: gone from the list" );
	liberonda_privacy_ok( ! $s['decided'], "$slug: still held back if the site loads it by itself" );
}

/* One connection from start to end. */
liberonda_privacy_eq( '', trim( strip_tags( $page() ) ), 'an empty page has no code' );
$bad = Liberonda_Privacy_Connections::save( 'google-analytics', array( 'id' => 'UA' ) );
liberonda_privacy_ok( is_array( $bad ) && isset( $bad['id'] ), 'a wrong value gives an error' );
liberonda_privacy_ok( is_array( Liberonda_Privacy_Connections::save( 'google-analytics', array() ) ), 'an empty value gives an error' );
liberonda_privacy_eq( array(), Liberonda_Privacy_Connections::saved(), 'nothing is saved then' );
Liberonda_Privacy_Connections::save( 'google-analytics', array( 'id' => ' g-abcdef1234 ' ) );
liberonda_privacy_eq( array( 'id' => 'G-ABCDEF1234' ), Liberonda_Privacy_Connections::running( 'google-analytics' ), 'spaces and small letters are corrected' );
liberonda_privacy_ok( Liberonda_Privacy_Services::get( 'google-analytics' )['active'], 'the service is in the list' );
liberonda_privacy_ok( in_array( 'google-analytics', wp_list_pluck( Liberonda_Privacy_Public::config()['services'], 'slug' ), true ), 'the banner lists it' );
$out = Liberonda_Privacy_Blocker::rewrite( $page() );
liberonda_privacy_eq( array(), get_option( 'liberonda_privacy_connections_twice', array() ), 'its own code is not a double' );
wp_set_current_user( 0 );
Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head><script async src="https://www.googletagmanager.com/gtag/js?id=G-OTHER12"></script></head><body></body></html>' );
liberonda_privacy_eq( array( 'google-analytics' ), array_keys( get_option( 'liberonda_privacy_connections_twice', array() ) ), 'a second tag is noticed' );
wp_set_current_user( (int) $admin[0] );

// Changed in the database by somebody else.
$raw = get_option( 'liberonda_privacy_connections' );
$raw['google-analytics']['values']['id'] = 'G-1");alert(1);("';
update_option( 'liberonda_privacy_connections', $raw );
liberonda_privacy_eq( '', Liberonda_Privacy_Connections::code( 'google-analytics', $raw['google-analytics']['values'] ), 'a bad value in the database prints nothing' );
Liberonda_Privacy_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ) );

// Taken off the list, paused, advanced consent mode, necessary.
Liberonda_Privacy_Services::deactivate( 'google-analytics' );
liberonda_privacy_ok( false === strpos( $page(), 'G-ABCDEF1234' ), 'off the list means off the page' );
Liberonda_Privacy_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ) );
liberonda_privacy_ok( false !== strpos( $page(), 'G-ABCDEF1234' ), 'connected again' );
Liberonda_Privacy_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ), false );
liberonda_privacy_ok( false === strpos( $page(), 'G-ABCDEF1234' ), 'paused' );
liberonda_privacy_ok( Liberonda_Privacy_Services::needs_consent( 'google-analytics' ), 'paused, but held back if the site loads it' );
Liberonda_Privacy_Connections::save( 'google-analytics', array( 'id' => 'G-ABCDEF1234' ) );
Liberonda_Privacy_Settings::update( 'general', array( 'consent_mode_advanced' => 1 ) );
liberonda_privacy_eq( 2, count( $plain( Liberonda_Privacy_Blocker::rewrite( $page() ) ) ), 'in advanced mode Google starts with everything denied' );
Liberonda_Privacy_Settings::update( 'general', array( 'consent_mode_advanced' => 0 ) );

/* A page that is never rewritten gets no code that should wait. */
$holds->setValue( null, false );
liberonda_privacy_ok( false === strpos( $page(), 'G-ABCDEF1234' ), 'no code without the buffer' );
$holds->setValue( null, true );
$raw   = $page();
$clear = new ReflectionMethod( 'Liberonda_Privacy_Blocker', 'without_own' );
$clear->setAccessible( true );
liberonda_privacy_ok( false !== strpos( $raw, 'data-lbp-own' ) && false === strpos( $clear->invoke( null, $raw ), 'G-ABCDEF1234' ), 'and none when the rewriting fails' );

/* The region is read from the pasted code, server names from what people type. */
foreach ( array( 'mixpanel', 'amplitude', 'fullstory', 'sentry', 'posthog', 'intercom', 'hubspot', 'amazon-ads' ) as $slug ) {
	foreach ( array_keys( $catalogue[ $slug ]['fields']['region']['options'] ) as $region ) {
		$in           = array_map( function ( $f ) { return isset( $f['example'] ) ? $f['example'] : ''; }, $catalogue[ $slug ]['fields'] );
		$in['region'] = $region;
		$code         = Liberonda_Privacy_Connections::code( $slug, $in );
		$region       = 'amazon-ads' === $slug && 'EU' === $region ? $catalogue[ $slug ]['fields']['region']['default'] : $region;
		liberonda_privacy_eq( (string) $region, Liberonda_Privacy_Connections::check( $slug, array( 'id' => $code ) )['values']['region'], "$slug: region $region is read from the code" );
	}
}
foreach ( array( 'Stats.Example.com/Stats' => 'stats.example.com/Stats', 'https://stats.example.xn--p1ai/' => 'stats.example.xn--p1ai', '192.168.1.10:8080' => '192.168.1.10:8080', '..com' => '', 'a.b:999999' => '', 'a@b.com' => '', 'a.com?x' => '', 'javascript:x' => '' ) as $typed => $kept ) {
	liberonda_privacy_eq( $kept, Liberonda_Privacy_Connections::check( 'matomo', array( 'server' => $typed, 'site' => '1' ) )['values']['server'], "server $typed" );
}
liberonda_privacy_ok( false === strpos( Liberonda_Privacy_Connections::code( 'vwo', array( 'id' => '123456' ) ), '\\\\d' ), 'expressions of the provider are not escaped twice' );

/* What the owner decided about a service survives a connection. */
Liberonda_Privacy_Services::activate( 'hotjar' );
Liberonda_Privacy_Connections::save( 'hotjar', array( 'id' => '1234567' ) );
Liberonda_Privacy_Connections::remove( 'hotjar' );
liberonda_privacy_ok( Liberonda_Privacy_Services::get( 'hotjar' )['active'], 'a service listed by hand stays listed' );
Liberonda_Privacy_Connections::save( 'hotjar', array( 'id' => '1234567' ) );
Liberonda_Privacy_Services::deactivate( 'hotjar' );
Liberonda_Privacy_Connections::import( array( 'liberonda_privacy_connections' => Liberonda_Privacy_Connections::saved() ) );
liberonda_privacy_eq( null, Liberonda_Privacy_Connections::running( 'hotjar' ), 'an import does not switch on what was off' );
$raw                             = get_option( 'liberonda_privacy_connections' );
$raw['hotjar']['values']['id'] = 'old form';
update_option( 'liberonda_privacy_connections', $raw );
liberonda_privacy_eq( true, Liberonda_Privacy_Connections::save( 'hotjar', $raw['hotjar']['values'], false ), 'an old value can still be paused' );
Liberonda_Privacy_Connections::remove( 'hotjar' );

/* What counts as a second copy. */
delete_option( 'liberonda_privacy_connections_twice' );
wp_set_current_user( 0 );
Liberonda_Privacy_Connections::met( array() );
Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head><link rel="preconnect" href="https://www.googletagmanager.com/gtag/js"><script>gtag("event","lead");</script></head><body></body></html>' );
liberonda_privacy_eq( array(), get_option( 'liberonda_privacy_connections_twice', array() ), 'an event and a preconnect are no second copy' );
wp_set_current_user( (int) $admin[0] );

/* Who may write. */
$request = function ( $method, $slug, $body = array() ) {
	$r = new WP_REST_Request( $method, '/liberonda-privacy/v1/connections' . $slug );
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( wp_json_encode( $body ) );
	return rest_do_request( $r );
};
liberonda_privacy_eq( 200, $request( 'GET', '' )->get_status(), 'read' );
$r = $request( 'PUT', '/meta-pixel', array( 'values' => array( 'id' => 'x' ) ) );
liberonda_privacy_ok( 400 === $r->get_status() && isset( $r->get_data()['data']['fields'] ), 'errors by field' );
liberonda_privacy_eq( 404, $request( 'PUT', '/unknown', array() )->get_status(), 'unknown service' );
$elsewhere = function () use ( $request ) {
	return array_column( $request( 'GET', '' )->get_data()['items'], 'elsewhere', 'slug' )['hotjar'];
};
Liberonda_Privacy_Scripts::save_all( array( array( 'name' => 'Pasted', 'type' => 'src', 'content' => 'https://static.hotjar.com/c/hotjar-1.js', 'active' => 1 ) ) );
Liberonda_Privacy_Settings::update( 'general', array( 'advanced' => 1 ) );
liberonda_privacy_eq( array( 'Pasted' ), $elsewhere(), 'a script of the owner loads it too' );
Liberonda_Privacy_Settings::update( 'general', array( 'advanced' => 0 ) );
liberonda_privacy_eq( array(), $elsewhere(), 'not when the advanced settings are off' );
liberonda_privacy_ok( null !== Liberonda_Privacy_Connections::running( 'google-analytics' ), 'connections do not depend on them' );
Liberonda_Privacy_Scripts::save_all( array() );
$stop = function ( $caps ) {
	unset( $caps['unfiltered_html'] );
	return $caps;
};
add_filter( 'user_has_cap', $stop );
liberonda_privacy_eq( 403, $request( 'PUT', '/google-analytics', array( 'values' => array( 'id' => 'G-ZZZZZZ1234' ) ) )->get_status(), 'who may not add code cannot connect' );
liberonda_privacy_eq( 403, $request( 'DELETE', '/google-analytics' )->get_status(), 'nor disconnect' );
Liberonda_Privacy_Connections::import( array( 'liberonda_privacy_connections' => array( 'google-analytics' => array( 'active' => 1, 'values' => array( 'id' => 'G-ZZZZZZ1234' ) ) ) ) );
liberonda_privacy_eq( 'G-ABCDEF1234', Liberonda_Privacy_Connections::running( 'google-analytics' )['id'], 'nor import' );
remove_filter( 'user_has_cap', $stop );
Liberonda_Privacy_Connections::import( array( 'liberonda_privacy_connections' => array( 'google-analytics' => array( 'active' => 1, 'values' => array( 'id' => 'G-ZZZZZZ1234' ) ), 'meta-pixel' => 'x', 'nothing' => array(), 'tawk' => array( 'values' => array( 'id' => '"x' ) ) ) ) );
liberonda_privacy_eq( array( 'google-analytics' ), array_keys( Liberonda_Privacy_Connections::saved() ), 'an import keeps only what is right' );
liberonda_privacy_eq( 'G-ZZZZZZ1234', Liberonda_Privacy_Connections::running( 'google-analytics' )['id'], 'import' );
wp_set_current_user( 0 );
liberonda_privacy_eq( 401, $request( 'GET', '' )->get_status(), 'visitors cannot read the list' );

/* Adverts. */
liberonda_privacy_eq( '', do_shortcode( '[liberonda_privacy_ad slot="1234567890"]' ), 'no advert without the account' );
Liberonda_Privacy_Connections::save( 'google-adsense', array( 'id' => 'ca-pub-1234567890123456' ) );
$ad = Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head></head><body>' . do_shortcode( '[liberonda_privacy_ad slot="1234567890"]' ) . '</body></html>' );
liberonda_privacy_ok( false !== strpos( $ad, 'data-ad-slot="1234567890"' ) && array() === $plain( $ad ), 'an AdSense place waits' );
liberonda_privacy_eq( '', do_shortcode( '[liberonda_privacy_ad slot=\'1"onload=x\']' ), 'a wrong slot prints nothing' );
Liberonda_Privacy_Connections::save( 'google-ad-manager', array_map( function ( $f ) { return $f['example']; }, array_filter( $catalogue['google-ad-manager']['fields'], function ( $f ) { return isset( $f['example'] ); } ) ) );
$ad = Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head></head><body>' . do_shortcode( '[liberonda_privacy_ad unit="/1234567/home/top" sizes="300x250, 336x280,x"]' ) . '</body></html>' );
liberonda_privacy_ok( false !== strpos( $ad, '[[300,250],[336,280]]' ) && array() === $plain( $ad ), 'an Ad Manager place waits' );
foreach ( array( '/7654321/home', '/1234567,7654321/home', '/1234567/</script>', '/1234567/a"b', '/1234567/a\'b', 'home', '/12/' ) as $unit ) {
	$ad = Liberonda_Privacy_Ads::shortcode( array( 'unit' => $unit, 'sizes' => '300x250' ) );
	liberonda_privacy_ok( '' === $ad, "unit $unit is refused" );
}

// The files of an advert follow the service that shows it.
$ads = 'https://tpc.googlesyndication.com/safeframe/1-0-40/html/container.html';
foreach ( array( 'google-adsense', 'google-ads' ) as $slug ) {
	Liberonda_Privacy_Connections::remove( $slug );
}
liberonda_privacy_eq( 'google-ad-manager', Liberonda_Privacy_Services::match_url( $ads ), 'Ad Manager alone takes the files of its adverts' );
liberonda_privacy_eq( 'google-adsense', Liberonda_Privacy_Services::match_url( 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js' ), 'but not the code of AdSense' );
Liberonda_Privacy_Connections::save( 'google-adsense', array( 'id' => 'ca-pub-1234567890123456' ) );
liberonda_privacy_eq( 'google-adsense', Liberonda_Privacy_Services::match_url( $ads ), 'with AdSense they stay where they were' );

/* Links and buttons. The filter is for addresses, so no page may be chosen. */
Liberonda_Privacy_Settings::update( 'general', array( 'privacy_page_id' => 0, 'cookie_page_id' => 0 ) );
liberonda_privacy_eq( '<a href="#lbp-settings" class="">Go</a>', do_shortcode( '[liberonda_privacy_link label="Go"]' ), 'link to the preferences' );
liberonda_privacy_ok( false !== strpos( do_shortcode( '[liberonda_privacy_link type="button"]' ), 'lbp-open' ), 'button for the preferences' );
liberonda_privacy_eq( '', do_shortcode( '[liberonda_privacy_link to="elsewhere"]' ), 'unknown target' );
add_filter( 'liberonda_privacy_page_url', function ( $url, $which ) { return 'privacy' === $which ? 'https://example.org/privacy/' : ( 'cookie' === $which ? '' : $url ); }, 99, 2 );
liberonda_privacy_eq( '<a href="https://example.org/privacy/">A &amp; B</a>', do_shortcode( '[liberonda_privacy_link to="privacy" label="A & B"]' ), 'link to a page' );
liberonda_privacy_ok( false !== strpos( do_shortcode( '[liberonda_privacy_link to="privacy" type="button" class="x y"]' ), 'class="wp-element-button button x y"' ), 'button to a page' );
liberonda_privacy_eq( '', do_shortcode( '[liberonda_privacy_link to="cookie"]' ), 'nothing for a page that does not exist' );
liberonda_privacy_ok( false === strpos( Liberonda_Privacy_Links::shortcode( array( 'to' => 'privacy', 'label' => '<img src=x onerror=alert(1)>', 'class' => '"><script>' ) ), '<img' ), 'texts are escaped' );
$row = do_shortcode( '[liberonda_privacy_links]' );
liberonda_privacy_ok( false !== strpos( $row, 'example.org/privacy' ) && false !== strpos( $row, '#lbp-settings' ), 'all the links' );
$footer = function () { ob_start(); Liberonda_Privacy_Links::footer(); return ob_get_clean(); };
liberonda_privacy_eq( '', $footer(), 'no row in the footer unless asked' );
Liberonda_Privacy_Settings::update( 'general', array( 'footer_links' => 1 ) );
liberonda_privacy_ok( false !== strpos( $footer(), 'lbp-links' ), 'row in the footer' );

wp_set_current_user( (int) $admin[0] );
$menu = wp_create_nav_menu( 'liberonda-privacy test ' . wp_rand() );
$add  = function ( $body ) {
	$r = new WP_REST_Request( 'POST', '/liberonda-privacy/v1/codes/menu' );
	$r->set_body_params( $body );
	return rest_do_request( $r )->get_status();
};
liberonda_privacy_eq( 200, $add( array( 'menu' => $menu, 'to' => 'settings', 'label' => 'O\'Hara <b>' ) ), 'added to a menu' );
liberonda_privacy_eq( 409, $add( array( 'menu' => $menu, 'to' => 'settings' ) ), 'not twice' );
liberonda_privacy_eq( 400, $add( array( 'menu' => $menu, 'to' => 'cookie' ) ), 'not a page that does not exist' );
$items = wp_get_nav_menu_items( $menu );
liberonda_privacy_ok( 1 === count( $items ) && '#lbp-settings' === $items[0]->url && "O'Hara" === html_entity_decode( $items[0]->title, ENT_QUOTES ), 'address and text of the entry' );
wp_delete_nav_menu( $menu );

liberonda_privacy_done();
