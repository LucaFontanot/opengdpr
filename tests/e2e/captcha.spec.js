/**
 * Check against robots, with the real services and the keys their vendors
 * publish for tests. Needs an internet connection. The settings come from a
 * cookie of this test, so those of the site stay untouched.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { readFileSync } = require( 'fs' );
const path = require( 'path' );

let axe = '';
try {
	axe = readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
} catch ( e ) {
	console.log( 'axe-core is not installed: accessibility rules are skipped' );
}

const BASE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const SHOTS = process.env.LIBERONDA_PRIVACY_SHOTS || '';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const MU = '/var/www/html/wp-content/mu-plugins/lbp-captcha-e2e.php';
const DOMAIN = 'captcha-e2e.test';
const OUTSIDE = /cloudflare\.com|(www|recaptcha)\.google\.com|www\.gstatic\.com|recaptcha\.net/;

const cli = ( cmd, input ) => execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', ...cmd ], { input, encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } );
const php = ( code ) => JSON.parse( cli( [ 'wp', 'eval-file', '-' ], '<?php global $wpdb; ' + code ).trim().split( '\n' ).pop() );
/** Has a request or statement of this person been stored? */
const stored = ( name ) => 1 === php( `echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . Liberonda_Privacy_Requests::table() . " WHERE email = '${ name }@${ DOMAIN }'" );` );

test.describe.configure( { mode: 'serial', timeout: 120000 } );

let post;

test.beforeAll( () => {
	cli( [ 'sh', '-c', `mkdir -p "$(dirname ${ MU })" && cat > ${ MU }` ], `<?php
$mode = isset( $_COOKIE['liberonda_privacy_e2e_captcha'] ) ? $_COOKIE['liberonda_privacy_e2e_captcha'] : '';
if ( ! $mode || ! class_exists( 'WP' ) ) { return; }
add_filter( 'option_active_plugins', function ( $l ) { return array_diff( $l, array( 'ultimate-member/ultimate-member.php' ) ); } );
$turnstile = array( 'pass' => array( '1x00000000000000000000AA', '1x0000000000000000000000000000000AA' ), 'fail' => array( '1x00000000000000000000AA', '2x0000000000000000000000000000000AA' ), 'used' => array( '1x00000000000000000000AA', '3x0000000000000000000000000000000AA' ), 'refuse' => array( '2x00000000000000000000AB', '1x0000000000000000000000000000000AA' ) );
$c = array( 'places' => array( 'requests', 'withdrawal', 'comments', 'registration', 'shop_registration' ), 'provider' => 'recaptcha', 'mode' => 'checkbox', 'site_key' => '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI' );
$secret = '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';
if ( isset( $turnstile[ $mode ] ) || in_array( $mode, array( 'down', 'real' ), true ) ) {
	list( $c['site_key'], $secret ) = $turnstile[ isset( $turnstile[ $mode ] ) ? $mode : 'pass' ];
	$c['provider'] = 'turnstile';
}
if ( 'score' === $mode || 'low' === $mode ) { $c['mode'] = 'score'; }
add_filter( 'pre_option_liberonda_privacy_captcha', function () use ( $c ) { return $c; } );
add_filter( 'pre_option_liberonda_privacy_captcha_secret', function () use ( $secret ) { return $secret; } );
add_filter( 'pre_option_liberonda_privacy_captcha_state', function () use ( $c, $secret ) {
	return array( 'tried' => Liberonda_Privacy_Secret::hash( implode( '|', array( 'captcha', $c['provider'], 'recaptcha' === $c['provider'] ? $c['mode'] : '', $c['site_key'], $secret ) ) ) );
} );
foreach ( array( 'liberonda_privacy_captcha', 'liberonda_privacy_captcha_secret', 'liberonda_privacy_captcha_state' ) as $name ) {
	add_filter( "pre_update_option_$name", function ( $new, $old ) { return $old; }, 10, 2 );
}
add_filter( 'pre_transient_liberonda_privacy_captcha_down', '__return_zero' );
add_filter( 'pre_transient_liberonda_privacy_captcha_up', '__return_zero' );
add_filter( 'wp_is_comment_flood', '__return_false', 99 );
add_filter( 'pre_option_users_can_register', function () { return 1; } );
add_filter( 'pre_option_woocommerce_enable_myaccount_registration', function () { return 'yes'; } );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $mode ) {
	if ( false === strpos( $url, 'siteverify' ) ) { return $pre; }
	if ( 'down' === $mode ) { return new WP_Error( 'http_request_failed', 'timeout' ); }
	// As the service answers for keys that are not made for tests: a token is then good only once.
	if ( 'real' === $mode ) {
		return array( 'headers' => array(), 'cookies' => array(), 'response' => array( 'code' => 200, 'message' => '' ), 'body' => wp_json_encode( array( 'success' => true, 'hostname' => wp_parse_url( home_url(), PHP_URL_HOST ), 'action' => 'wp-login.php' === $GLOBALS['pagenow'] ? 'liberonda_privacy_registration' : 'liberonda_privacy_comments' ) ) );
	}
	if ( in_array( $mode, array( 'score', 'low' ), true ) ) {
		return array( 'headers' => array(), 'cookies' => array(), 'response' => array( 'code' => 200, 'message' => '' ), 'body' => wp_json_encode( array( 'success' => 'v3-liberonda_privacy_requests' === $args['body']['response'], 'score' => 'low' === $mode ? 0.1 : 0.9, 'action' => 'liberonda_privacy_requests', 'hostname' => wp_parse_url( home_url(), PHP_URL_HOST ) ) ) );
	}
	return $pre;
}, 10, 3 );
` );
	post = php( `
$wpdb->query( "DELETE FROM " . Liberonda_Privacy_Requests::table() . " WHERE email LIKE '%@${ DOMAIN }'" );
$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\\\_n\\\\_%'" );
$id = wp_insert_post( array( 'post_title' => 'Prova dei commenti', 'post_content' => 'Testo.', 'post_status' => 'publish', 'comment_status' => 'open' ) );
echo wp_json_encode( array( 'id' => $id, 'url' => get_permalink( $id ) ) );` );
} );

test.afterAll( () => {
	cli( [ 'rm', '-f', MU ] );
	php( `
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_post( ${ post.id }, true );
$wpdb->query( "DELETE FROM " . Liberonda_Privacy_Requests::table() . " WHERE email LIKE '%@${ DOMAIN }'" );
foreach ( get_users( array( 'search' => '*@${ DOMAIN }', 'search_columns' => array( 'user_email' ), 'fields' => 'ID' ) ) as $u ) { wp_delete_user( $u ); }
$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\\\_n\\\\_%'" );
delete_transient( 'liberonda_privacy_captcha_down' ); delete_transient( 'liberonda_privacy_captcha_up' );
echo 1;` );
} );

/** A page with a mode of the service; page.outside lists the requests to other companies. */
const open = async ( browser, mode, options = {} ) => {
	const context = await browser.newContext( { locale: 'it-IT', viewport: { width: 1200, height: 900 }, reducedMotion: 'reduce', ...options } );
	await context.addCookies( [ { name: 'liberonda_privacy_e2e_captcha', value: mode, url: BASE } ] );
	const page = await context.newPage();
	page.setDefaultTimeout( 20000 );
	page.outside = [];
	page.on( 'request', ( r ) => OUTSIDE.test( new URL( r.url() ).hostname ) && page.outside.push( r.url() ) );
	return page;
};
const fill = async ( page, name, number ) => {
	await page.goto( BASE + '/?liberonda_privacy_view=' + ( number ? 'withdrawal' : 'requests' ) );
	await refuse( page );
	if ( number ) {
		await page.getByLabel( 'Numero dell’ordine' ).fill( number );
	} else {
		await page.locator( '.lbp-rq__card' ).first().click();
	}
	await page.getByLabel( 'Nome e cognome' ).fill( 'Carla Prova' );
	await page.getByLabel( 'Indirizzo e-mail' ).fill( `${ name }@${ DOMAIN }` );
};
const refuse = async ( page ) => {
	const no = page.getByRole( 'button', { name: 'Rifiuta tutti' } );
	await page.waitForTimeout( 500 );
	if ( await no.isVisible() ) {
		await no.click();
	}
};
const allow = ( page ) => page.getByRole( 'button', { name: /^Consenti (Cloudflare|Google)/ } ).click();
const send = ( page ) => page.locator( '.lbp-rq__form button[type=submit]' ).click();
const shot = async ( page, name ) => {
	if ( SHOTS ) {
		await page.waitForTimeout( 500 );
		await page.screenshot( { path: path.join( SHOTS, name + '.png' ), fullPage: true } );
	}
};
const check = async ( page, name ) => {
	if ( axe ) {
		await page.evaluate( axe );
		const found = await page.evaluate( () => window.axe.run( { include: [ '.lbp-captcha' ], exclude: [ 'iframe' ] }, { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] } ) );
		expect.soft( found.violations.map( ( v ) => v.id ), name ).toEqual( [] );
	}
};

test( 'nothing is contacted before consent and use; then the request is sent', async ( { browser } ) => {
	const page = await open( browser, 'pass' );
	await fill( page, 'first' );
	await page.waitForTimeout( 1500 );
	expect( page.outside, 'before consent' ).toEqual( [] );
	await check( page, 'notice' );
	await shot( page, 'captcha-1-consent' );
	await send( page );
	await expect( page.getByRole( 'alert' ) ).toHaveText( /Completa il controllo/ );
	await expect( page.getByRole( 'button', { name: /^Consenti Cloudflare/ } ) ).toBeFocused();
	expect( page.outside, 'also when the form is sent' ).toEqual( [] );
	await allow( page );
	await expect( page.locator( 'input[name=liberonda_privacy_captcha]' ) ).not.toHaveValue( '' );
	expect( page.outside[ 0 ] ).toContain( 'challenges.cloudflare.com/turnstile/v0/api.js' );
	const choice = await page.evaluate( () => window.liberondaPrivacy.get() );
	expect( choice.services.turnstile, 'only this service was allowed' ).toBe( true );
	expect( Object.entries( choice.services ).filter( ( [ slug, on ] ) => on && 'turnstile' !== slug ) ).toEqual( [] );
	await shot( page, 'captcha-2-widget' );
	await send( page );
	await page.waitForURL( /liberonda_privacy_sent/ );
	expect( stored( 'first' ) ).toBe( true );

	// Allowed already: still nothing until the form is used.
	page.outside.length = 0;
	await page.goto( BASE + '/?liberonda_privacy_view=withdrawal' );
	await page.waitForTimeout( 1500 );
	expect( page.outside, 'when the page opens' ).toEqual( [] );
	await expect( page.locator( '.lbp-captcha__ask' ) ).toBeHidden();
	await page.getByLabel( 'Numero dell’ordine' ).focus();
	await expect.poll( () => page.outside.length ).toBeGreaterThan( 0 );
} );

test( 'pressing the button early waits for the answer; a withdrawal passes', async ( { browser } ) => {
	const page = await open( browser, 'pass', { viewport: { width: 390, height: 844 } } );
	await fill( page, 'recesso', 'A-77' );
	await allow( page );
	await send( page );
	await page.getByRole( 'button', { name: 'Conferma recesso' } ).waitFor();
	await page.getByRole( 'button', { name: 'Conferma recesso' } ).click();
	await page.getByText( 'Recesso ricevuto' ).waitFor();
	expect( stored( 'recesso' ) ).toBe( true );
} );

test( 'refused by the service, used already, absent: the form comes back with what was typed', async ( { browser } ) => {
	for ( const mode of [ 'fail', 'used' ] ) {
		const page = await open( browser, mode );
		await fill( page, mode, 'B-1' );
		await allow( page );
		await send( page );
		await expect( page.locator( '.lbp-captcha [role=alert]' ) ).toHaveText( /non è riuscito.*scrivi a .+@/ );
		await expect( page.getByLabel( 'Nome e cognome' ) ).toHaveValue( 'Carla Prova' );
		await expect( page.getByLabel( 'Numero dell’ordine' ) ).toHaveValue( 'B-1' );
		await check( page, mode );
		await shot( page, 'captcha-3-' + mode );
	}
	const plain = await open( browser, 'pass', { javaScriptEnabled: false } );
	await fill( plain, 'noscript' );
	await expect( plain.locator( '.lbp-captcha noscript p' ) ).toHaveText( /richiede JavaScript.*scrivi a .+@/ );
	await send( plain );
	await expect( plain.locator( '.lbp-captcha [role=alert]' ) ).toHaveText( /Completa il controllo/ );
	await expect( plain.getByLabel( 'Nome e cognome' ) ).toHaveValue( 'Carla Prova' );
	expect( stored( 'noscript' ) ).toBe( false );
} );

test( 'the browser cannot reach the service: refused while it works, accepted when it does not', async ( { browser } ) => {
	for ( const mode of [ 'pass', 'down' ] ) {
		const page = await open( browser, mode );
		await page.route( OUTSIDE, ( r ) => r.abort() );
		await fill( page, 'blocked-' + mode );
		await allow( page );
		await expect( page.locator( '.lbp-captcha [role=alert]' ) ).toHaveText( /non si carica.*scrivi a .+@/ );
		await send( page );
		if ( 'pass' === mode ) {
			await expect( page.locator( '.lbp-captcha [role=alert]' ) ).toHaveText( /Completa il controllo/ );
		} else {
			await page.waitForURL( /liberonda_privacy_sent/ );
		}
	}
	expect( [ stored( 'blocked-pass' ), stored( 'blocked-down' ) ] ).toEqual( [ false, true ] );
} );

test( 'reCAPTCHA: the box, and the score', async ( { browser } ) => {
	const page = await open( browser, 'box', { viewport: { width: 390, height: 844 } } );
	await fill( page, 'box' );
	expect( page.outside ).toEqual( [] );
	await allow( page );
	await page.frameLocator( 'iframe[src*="/anchor"]' ).getByRole( 'checkbox' ).click();
	await expect( page.locator( 'input[name=liberonda_privacy_captcha]' ) ).not.toHaveValue( '' );
	expect( page.outside.filter( ( u ) => 'www.google.com' === new URL( u ).hostname ), 'not google.com, which has cookies of its own' ).toEqual( [] );
	await shot( page, 'captcha-4-box' );
	await send( page );
	await page.waitForURL( /liberonda_privacy_sent/ );

	for ( const mode of [ 'score', 'low' ] ) {
		const p = await open( browser, mode );
		await p.route( /recaptcha\/api\.js/, ( r ) => r.fulfill( { contentType: 'text/javascript', body: 'window.grecaptcha={ready:f=>f(),execute:(k,o)=>Promise.resolve("v3-"+o.action)}' } ) );
		await fill( p, mode );
		await allow( p );
		await send( p );
		if ( 'score' === mode ) {
			await p.waitForURL( /liberonda_privacy_sent/ );
		} else {
			await expect( p.locator( '.lbp-captcha [role=alert]' ) ).toHaveText( /non è riuscito/ );
		}
	}
	expect( [ stored( 'box' ), stored( 'score' ), stored( 'low' ) ] ).toEqual( [ true, true, false ] );
} );

test( 'comments and registration', async ( { browser } ) => {
	const page = await open( browser, 'real' );
	const field = page.locator( 'input[name=liberonda_privacy_captcha]' );
	// The token of the test keys never changes.
	const unique = async () => {
		await expect( field ).not.toHaveValue( '' );
		const token = 'e2e.' + Date.now();
		await field.evaluate( ( e, t ) => ( e.value = t ), token );
		return token;
	};
	const comments = () => php( `echo (int) get_comments( array( 'post_id' => ${ post.id }, 'count' => true, 'status' => 'all' ) );` );
	await page.goto( post.url );
	await refuse( page );
	await page.fill( '#comment', 'Un commento di prova' );
	await page.fill( '#author', 'Carla' );
	await page.fill( '#email', `comment@${ DOMAIN }` );
	await allow( page );
	const token = await unique();
	await shot( page, 'captcha-5-comment' );
	await Promise.all( [ page.waitForNavigation(), page.click( '#submit' ) ] );
	expect( comments() ).toBe( 1 );
	const again = await page.request.post( BASE + '/wp-comments-post.php', { form: { comment: 'Ancora', author: 'x', email: `robot@${ DOMAIN }`, comment_post_ID: String( post.id ), liberonda_privacy_captcha: token } } );
	expect( again.status(), 'one check is good for one comment' ).toBe( 400 );
	const bare = await page.request.post( BASE + '/wp-comments-post.php', { form: { comment: 'Robot', author: 'x', email: `robot@${ DOMAIN }`, comment_post_ID: String( post.id ) } } );
	expect( bare.status() ).toBe( 400 );
	expect( await bare.text() ).toContain( 'Completa il controllo' );
	expect( comments() ).toBe( 1 );

	const users = () => php( `echo count( get_users( array( 'search' => '*@${ DOMAIN }', 'search_columns' => array( 'user_email' ) ) ) );` );
	const robot = await page.request.post( BASE + '/wp-login.php?action=register', { form: { user_login: 'robot-e2e', user_email: `robot@${ DOMAIN }` } } );
	expect( await robot.text() ).toContain( 'Completa il controllo' );
	expect( users() ).toBe( 0 );
	await page.goto( BASE + '/wp-login.php?action=register' );
	await page.fill( '#user_login', 'carla-e2e' );
	await page.fill( '#user_email', `carla@${ DOMAIN }` );
	await page.locator( 'input[name^="liberonda_privacy_consents"][type=checkbox]' ).evaluateAll( ( all ) => all.forEach( ( e ) => ( e.checked = true ) ) );
	// The second page may start by itself, because the service is allowed already.
	if ( await page.getByRole( 'button', { name: /^Consenti Cloudflare/ } ).isVisible() ) {
		await allow( page );
	}
	await unique();
	await shot( page, 'captcha-6-register' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /checkemail/ );
	expect( users() ).toBe( 1 );

	await page.goto( BASE + '/my-account/' );
	expect( await page.locator( 'form.register .lbp-captcha' ).count() ).toBe( 1 );
} );

test( 'settings: the keys are tried before they count', async ( { browser } ) => {
	const page = await open( browser, 'pass' );
	await page.goto( BASE + '/wp-login.php' );
	// The login page puts the cursor in the first field after 200 ms and can empty it: write until both stay.
	await expect( async () => {
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'admin' );
		await page.waitForTimeout( 300 );
		await expect( page.locator( '#user_login' ) ).toHaveValue( 'admin', { timeout: 500 } );
		await expect( page.locator( '#user_pass' ) ).toHaveValue( 'admin', { timeout: 500 } );
	} ).toPass();
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
	await page.goto( BASE + '/wp-admin/admin.php?page=liberonda-privacy-settings#spam' );
	const keys = page.getByRole( 'button', { name: /Try the keys|Prova le chiavi/ } );
	await keys.waitFor();
	expect( await page.content() ).not.toContain( '1x0000000000000000000000000000000AA' );
	expect( page.outside ).toEqual( [] );
	await shot( page, 'captcha-7-settings' );
	await keys.click();
	await expect( page.getByText( /The keys work|Le chiavi funzionano/ ) ).toBeVisible();
	await page.locator( 'input[type=password]' ).fill( 'wrong-secret' );
	await keys.click();
	await expect( page.getByText( /The secret key is wrong|La chiave segreta è sbagliata/ ) ).toBeVisible();
	await page.locator( 'input[type=password]' ).fill( '' );
	await shot( page, 'captcha-8-settings' );
} );
