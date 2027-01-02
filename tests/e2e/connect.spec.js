/**
 * Connected services in a real browser: the owner pastes a code in wp-admin,
 * nothing is contacted before the choice, every provider's code starts after
 * it. Other sites are never contacted: their addresses are answered here. The
 * options and the pages of the site are put back at the end.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { randomBytes } = require( 'crypto' );
const path = require( 'path' );

const SITE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const HOST = new URL( SITE ).hostname;
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval-file', '-' ], { input: `<?php echo '@@' . wp_json_encode( ( function () { global $wpdb; ${ code } } )() );`, stdio: [ 'pipe', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const shot = ( page, name ) => process.env.LIBERONDA_PRIVACY_SHOTS && page.screenshot( { path: path.join( process.env.LIBERONDA_PRIVACY_SHOTS, name + '.png' ), fullPage: true, animations: 'disabled' } );
const PASSWORD = randomBytes( 12 ).toString( 'hex' );
const NAMES = [ 'liberonda_privacy_general', 'liberonda_privacy_services', 'liberonda_privacy_scripts', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice', 'liberonda_privacy_documents' ];

let data;
test.beforeAll( () => {
	data = php( `
		$keep = array();
		foreach ( ${ JSON.stringify( NAMES ).replace( '[', 'array(' ).replace( ']', ')' ) } as $n ) { $keep[ $n ] = base64_encode( serialize( get_option( $n, null ) ) ); }
		foreach ( array( 'liberonda_privacy_services', 'liberonda_privacy_scripts', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice' ) as $n ) { delete_option( $n ); }
		Liberonda_Privacy_Services::flush();
		Liberonda_Privacy_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0, 'detections' => 1, 'reload_on_change' => 0, 'footer_links' => 1 ) );
		$old = get_user_by( 'login', 'connect-e2e' );
		if ( $old ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $old->ID ); }
		$user = wp_insert_user( array( 'user_login' => 'connect-e2e', 'user_pass' => '${ PASSWORD }', 'user_email' => 'connect@e2e.test', 'role' => 'administrator' ) );
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Connect e2e', 'post_content' => '<p>[liberonda_privacy_link type="button" label="Preferenze"]</p>[liberonda_privacy_ad slot="1234567890"][liberonda_privacy_ad unit="/1234567/home" sizes="300x250"]' ) );
		return array( 'keep' => $keep, 'user' => $user, 'id' => $id, 'url' => get_permalink( $id ) );
	` );
} );
test.afterAll( () => data && php( `
	foreach ( ${ JSON.stringify( Object.entries( data.keep ) ).replace( /\[/g, 'array(' ).replace( /\]/g, ')' ) } as $row ) {
		$v = unserialize( base64_decode( $row[1] ) );
		if ( null === $v ) { delete_option( $row[0] ); } else { update_option( $row[0], $v ); }
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( ${ data.user } );
	wp_delete_post( ${ data.id }, true );
	return true;
` ) );

/** A visitor's page with a list of what it asks from other sites. */
async function visit( browser ) {
	const context = await browser.newContext();
	const asked = [];
	const failed = [];
	await context.route( ( u ) => /^http/.test( u.protocol ) && u.hostname !== HOST, ( route ) => {
		asked.push( route.request().url() );
		return route.fulfill( { status: 200, contentType: route.request().resourceType() === 'script' ? 'text/javascript' : 'text/plain', headers: { 'access-control-allow-origin': '*' }, body: '' } );
	} );
	const page = await context.newPage();
	page.on( 'pageerror', ( e ) => failed.push( e.message ) );
	await page.goto( data.url );
	return { context, page, asked, failed };
}
const act = ( page, name ) => page.locator( `lbp-ui .lbp-banner [data-act=${ name }]` ).click();
const stranger = ( list ) => list.filter( ( u ) => ! /gravatar\.com|s\.w\.org/.test( u ) );

test( 'the owner pastes the code of the provider and the visitor decides', async ( { browser } ) => {
	const admin = await browser.newPage();
	await admin.goto( SITE + '/wp-login.php' );
	await admin.fill( '#user_login', 'connect-e2e' );
	await admin.fill( '#user_pass', PASSWORD );
	await Promise.all( [ admin.waitForURL( /wp-admin/ ), admin.click( '#wp-submit' ) ] );
	await admin.goto( SITE + '/wp-admin/admin.php?page=liberonda-privacy-connect' );
	await shot( admin, 'connect-empty' );
	await admin.locator( '.lbp-ui-kind li', { hasText: 'Google Analytics' } ).first().locator( 'button' ).click();
	const modal = admin.locator( 'dialog[open]' );
	const field = modal.locator( 'input' ).first();
	await field.fill( 'UA' );
	await modal.locator( 'button[type=submit]' ).click();
	await expect( modal.locator( '.lbp-ui-field--error' ) ).toBeVisible();
	await shot( admin, 'connect-error' );
	await field.fill( `<!-- Google tag (gtag.js) --> <script async src="https://www.googletagmanager.com/gtag/js?id=G-PASTED1234"></script> <script> window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag('js', new Date()); gtag('config', 'G-PASTED1234'); </script>` );
	await modal.locator( 'button[type=submit]' ).click();
	await expect( admin.locator( '.lbp-ui-linked code' ) ).toHaveText( 'G-PASTED1234' );
	await shot( admin, 'connect-one' );

	const no = await visit( browser );
	await act( no.page, 'reject' );
	await no.page.waitForTimeout( 600 );
	expect( stranger( no.asked ) ).toEqual( [] );
	expect( await no.page.evaluate( () => document.cookie.includes( '_ga' ) ) ).toBe( false );
	await no.context.close();

	const yes = await visit( browser );
	expect( stranger( yes.asked ) ).toEqual( [] );
	await act( yes.page, 'accept' );
	await expect.poll( () => yes.asked.filter( ( u ) => u.includes( 'gtm.js?id=G-PASTED1234' ) ).length ).toBe( 1 );
	const layer = await yes.page.evaluate( () => window.dataLayer.map( ( a ) => Array.from( a ).slice( 0, 2 ).join( ' ' ) ) );
	expect( layer.indexOf( 'consent default' ) ).toBeLessThan( layer.findIndex( ( l ) => l.startsWith( 'js ' ) ) );
	expect( layer.indexOf( 'consent update' ) ).toBeGreaterThan( -1 );
	await yes.context.close();

	// Paused: the code leaves the page.
	await admin.locator( '.lbp-ui-linked input[role=switch]' ).click();
	await expect( admin.locator( '.lbp-ui-linked input[role=switch]' ) ).not.toBeChecked();
	expect( await ( await admin.request.get( data.url ) ).text() ).not.toContain( 'G-PASTED1234' );
	await admin.locator( '.lbp-ui-linked .lbp-ui-btn' ).click();
	await admin.locator( 'dialog[open] .lbp-ui-left' ).click();
	await admin.locator( 'dialog[open] .lbp-ui-btn--danger' ).click();
	await expect( admin.locator( '.lbp-ui-linked' ) ).toHaveCount( 0 );
	await admin.close();
} );

test( 'every service waits, then starts', async ( { browser } ) => {
	const expected = php( `
		wp_set_current_user( ${ data.user } );
		$out = array();
		foreach ( Liberonda_Privacy_Connections::catalogue() as $slug => $c ) {
			$v = array();
			foreach ( $c['fields'] as $k => $f ) { $v[ $k ] = isset( $f['options'] ) ? (string) key( $f['options'] ) : $f['example']; }
			if ( true !== Liberonda_Privacy_Connections::save( $slug, $v ) ) { return $slug; }
			$out[] = $slug;
		}
		return $out;
	` );
	expect( expected.length ).toBeGreaterThan( 50 );
	const { context, page, asked, failed } = await visit( browser );
	await page.waitForTimeout( 800 );
	expect( stranger( asked ) ).toEqual( [] );
	await act( page, 'accept' );
	await page.waitForTimeout( 4000 );
	await page.evaluate( () => window.dispatchEvent( new Event( 'scroll' ) ) );
	await page.waitForTimeout( 1500 );
	const met = php( `
		$out = array();
		foreach ( json_decode( base64_decode( '${ Buffer.from( JSON.stringify( [ ...new Set( asked ) ] ) ).toString( 'base64' ) }' ), true ) as $u ) { $out[] = array( $u, Liberonda_Privacy_Services::match_url( $u ) ); }
		return $out;
	` );
	// Tools on a server of the owner have no address of their own.
	const own = { 'google-tag-manager': '/gtm.js?id=GTM-', matomo: '/matomo.js', umami: 'stats.example.com/script.js', chatwoot: '/packs/js/sdk.js' };
	const missing = expected.filter( ( slug ) => ! met.some( ( [ u, s ] ) => s === slug || ( own[ slug ] && u.includes( own[ slug ] ) ) ) );
	expect( missing ).toEqual( [] );
	expect( met.filter( ( [ u, s ] ) => ! s && stranger( [ u ] ).length && ! /example\.com/.test( u ) ).map( ( [ u ] ) => u ) ).toEqual( [] );
	// The libraries answered here are empty, so their names are missing; the code itself must be valid.
	expect( failed.filter( ( e ) => ! /is not defined|of undefined/.test( e ) ) ).toEqual( [] );
	expect( await page.evaluate( () => window.googletag.cmd.length ) ).toBeGreaterThan( 1 );
	await context.close();
} );

test( 'one refused service stays off among the others', async ( { browser } ) => {
	const { context, page, asked } = await visit( browser );
	await page.evaluate( () => window.liberondaPrivacy.set( { necessary: true, functional: true, analytics: true, marketing: true }, 'custom', { 'meta-pixel': false } ) );
	await expect.poll( () => asked.some( ( u ) => u.includes( 'googletagmanager.com' ) ) ).toBe( true );
	await page.waitForTimeout( 1000 );
	expect( asked.filter( ( u ) => u.includes( 'facebook' ) ) ).toEqual( [] );
	await context.close();
} );

test( 'buttons and links open the preferences', async ( { browser } ) => {
	const { context, page } = await visit( browser );
	await act( page, 'reject' );
	await page.getByRole( 'button', { name: 'Preferenze', exact: true } ).click();
	await expect( page.locator( 'lbp-ui .lbp-prefs' ) ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	await page.locator( '.lbp-links a[href="#lbp-settings"]' ).click();
	await expect( page.locator( 'lbp-ui .lbp-prefs' ) ).toBeVisible();
	await context.close();
} );
