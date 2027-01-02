/**
 * The cookie notice in a real browser: choices, keyboard, storage, embeds,
 * hostile markup, documents in a window, live preview and external sites.
 * Needs tests/env/setup.sh. LIBERONDA_PRIVACY_SHOTS=<folder> saves screenshots.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const http = require( 'http' );
const path = require( 'path' );

const SITE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval', `echo '@@' . wp_json_encode( ( function () { ${ code } } )() );` ], { stdio: [ 'ignore', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const shot = ( page, name ) => process.env.LIBERONDA_PRIVACY_SHOTS && page.screenshot( { path: path.join( process.env.LIBERONDA_PRIVACY_SHOTS, name + '.png' ), animations: 'disabled' } );

const SERVICES = [
	[ 'site', 'Bottega', 'necessary', [ 'liberonda_privacy_consent' ] ],
	[ 'maps', 'Mappe', 'functional', [] ],
	[ 'stats-a', 'Statistiche A', 'analytics', [ '_sa', '_sa_*' ] ],
	[ 'stats-b', 'Statistiche B', 'analytics', [ '_sb' ] ],
	[ 'ads', 'Annunci', 'marketing', [ '_ads' ] ],
].map( ( [ slug, name, category, cookies ] ) => ( { slug, name, provider: name + ' Srl', category, purpose: 'Finalità di ' + name, url: 'https://example.com/privacy', cookies: cookies.map( ( n ) => ( { name: n, duration: '2 anni', purpose: 'Prova' } ) ) } ) );

/** Fixed services and design, so that the result does not depend on the site's settings. */
const fix = ( page, change = {} ) => page.addInitScript( ( { services, c } ) => {
	let gate;
	Object.defineProperty( window, 'liberondaPrivacyGate', { configurable: true, get: () => gate, set: ( v ) => {
		v.config.services = ( c.services || [] ).map( ( s ) => ( { slug: s.slug, category: s.category, domains: [] } ) );
		v.config.version = c.version || 'e2e';
		gate = v;
	} } );
	let config;
	Object.defineProperty( window, 'liberondaPrivacyConfig', { configurable: true, get: () => config, set: ( v ) => {
		const { design = {}, drop = [], ...rest } = c;
		v.services = ( c.services || services ).filter( ( s ) => ! drop.includes( s.slug ) );
		v.categories = [ 'necessary', 'functional', 'analytics', 'marketing' ];
		v.auto = true;
		v.version = 'e2e';
		Object.keys( v.design ).forEach( ( k ) => Object.assign( v.design[ k ], design[ k ] ) );
		config = Object.assign( v, rest );
	} } );
}, { services: SERVICES, c: Object.assign( { design: { banner: { layout: 'box', position: 'bottom-left', overlay: 0, show_close: 1, show_categories: 0, customize_as: 'button', button_order: [ 'accept', 'reject', 'customize' ] }, preferences: { layout: 'modal', toggle: 'switch', show_services: 1 }, launcher: { style: 'icon', position: 'bottom-left' } } }, change ) } );

const banner = ( page ) => page.locator( 'lbp-ui .lbp-banner' );
const prefs = ( page ) => page.locator( 'lbp-ui .lbp-prefs' );
const launcher = ( page ) => page.locator( 'lbp-ui .lbp-launcher' );
const act = ( page, name ) => page.locator( `lbp-ui [data-act=${ name }]` );
const get = ( page ) => page.evaluate( () => window.liberondaPrivacy.get() );
const cookie = async ( page ) => ( await page.context().cookies() ).find( ( c ) => c.name === 'liberonda_privacy_consent' );
const errors = ( page ) => {
	const list = [];
	page.on( 'pageerror', ( e ) => list.push( e.message ) );
	return list;
};

let fixture;
test.beforeAll( () => {
	// Many runs in one hour reach the limit of choices from one address.
	fixture = php( `
		global $wpdb; $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\\\_n\\\\_%'" ); wp_cache_flush();
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Banner e2e', 'post_name' => 'banner-e2e', 'post_content' => wp_slash( implode( "\\n", array(
			'<iframe width="560" height="315" src="https://www.youtube.com/embed/aqz-KE-bpKQ" title="Video"></iframe>',
			'[liberonda_privacy_settings]', '[liberonda_privacy_settings type="link" label="Rivedi"]', '[liberonda_privacy_cookie_table]',
			wp_kses_post( '<div class="lbp-embed hostile" data-lbp-service="youtube" data-lbp-category="marketing" data-lbp-key="x"><img alt="" data-lbp-url="javascript:window.hacked=1" data-lbp-key="x"></div>' ),
		) ) ) ) );
		return array( 'id' => $id, 'url' => get_permalink( $id ), 'version' => Liberonda_Privacy_Settings::get( 'general', 'policy_version' ) );
	` );
} );
test.afterAll( () => php( `return (bool) wp_delete_post( ${ fixture.id }, true );` ) );

test( 'first visit: nothing stored, nothing covered, no layout shift', async ( { page } ) => {
	const failed = errors( page );
	await fix( page );
	await page.addInitScript( () => {
		window.shift = 0;
		new PerformanceObserver( ( l ) => l.getEntries().forEach( ( e ) => ( window.shift += e.value ) ) ).observe( { type: 'layout-shift', buffered: true } );
	} );
	await page.goto( SITE );
	await expect( banner( page ) ).toBeVisible();
	await expect( launcher( page ) ).toBeHidden();
	expect( await cookie( page ) ).toBeUndefined();
	expect( await page.evaluate( () => document.activeElement === document.body ) ).toBe( true );
	await page.waitForTimeout( 500 );
	const shift = await page.evaluate( () => window.shift );
	expect( failed ).toEqual( [] );
	// The theme may move by itself: compare with the same page without the notice.
	await page.route( /assets\/public\/consent|liberonda_privacy_view=ui/, ( r ) => r.abort() );
	await page.reload();
	await page.waitForTimeout( 1000 );
	await expect( banner( page ) ).toHaveCount( 0 );
	expect( Math.abs( shift - await page.evaluate( () => window.shift ) ) ).toBeLessThan( 0.01 );
} );

test( 'accept and reject look the same, even against custom CSS', async ( { page } ) => {
	await fix( page, { customCss: '[data-act=reject]{opacity:.2!important;font-size:9px!important;background:#fff!important;--lbp-button:#eee!important;transform:none;width:10px!important}' } );
	await page.goto( SITE );
	const look = ( name ) => act( page, name ).evaluate( ( e ) => {
		const s = getComputedStyle( e );
		const r = e.getBoundingClientRect();
		return [ 'color', 'backgroundColor', 'fontSize', 'fontWeight', 'opacity', 'borderTopWidth', 'borderTopColor', 'borderRadius' ].map( ( k ) => s[ k ] ).concat( Math.round( r.width ), Math.round( r.height ) );
	} );
	await expect( banner( page ) ).toBeVisible();
	expect( await look( 'reject' ) ).toEqual( await look( 'accept' ) );
	await act( page, 'customize' ).click();
	expect( ( await look( 'reject' ) ).slice( 0, 8 ) ).toEqual( ( await look( 'accept' ) ).slice( 0, 8 ) );
} );

test( 'accept all is stored, logged, announced and kept', async ( { page } ) => {
	await fix( page );
	await page.addInitScript( () => document.addEventListener( 'liberonda_privacy:consent', ( e ) => ( window.seen = e.detail ) ) );
	await page.goto( SITE );
	const [ answer ] = await Promise.all( [ page.waitForResponse( /liberonda-privacy\/v1\/consent/ ), act( page, 'accept' ).click() ] );
	expect( answer.status() ).toBe( 200 );
	const c = await get( page );
	expect( c.action ).toBe( 'accept_all' );
	expect( c.categories ).toEqual( { necessary: true, functional: true, analytics: true, marketing: true } );
	expect( c.services ).toEqual( { maps: true, 'stats-a': true, 'stats-b': true, ads: true } );
	expect( await page.evaluate( () => window.seen.id ) ).toBe( c.id );
	expect( php( `global $wpdb; return $wpdb->get_var( $wpdb->prepare( 'SELECT action FROM ' . Liberonda_Privacy_Logger::table_name() . ' WHERE consent_id = %s', '${ c.id }' ) );` ) ).toBe( 'accept_all' );
	expect( ( await cookie( page ) ).expires - Date.now() / 1000 ).toBeGreaterThan( 183 * 86400 );
	await expect( launcher( page ) ).toBeVisible();
	await expect( launcher( page ) ).toBeFocused();
	await page.reload();
	await expect( launcher( page ) ).toBeVisible();
	await expect( banner( page ) ).toHaveCount( 0 );
	expect( ( await get( page ) ).id ).toBe( c.id );
} );

test( 'closing and Escape refuse', async ( { page } ) => {
	await fix( page );
	await page.goto( SITE );
	await Promise.all( [ page.waitForResponse( /liberonda-privacy\/v1\/consent/ ), act( page, 'close' ).click() ] );
	expect( await get( page ) ).toMatchObject( { action: 'reject_all', categories: { functional: false, analytics: false, marketing: false } } );
	await page.context().clearCookies();
	await page.reload();
	await act( page, 'accept' ).focus();
	await page.keyboard.press( 'Escape' );
	const c = await get( page );
	expect( c.action ).toBe( 'reject_all' );
	await expect( banner( page ) ).toHaveCount( 0 );
	// The register keeps the difference between closing and refusing.
	expect( c.method ).toBeUndefined();
	await expect.poll( () => php( `global $wpdb; return $wpdb->get_var( $wpdb->prepare( 'SELECT method FROM ' . Liberonda_Privacy_Logger::table_name() . ' WHERE consent_id = %s', '${ c.id }' ) );` ) ).toBe( 'close' );
} );

test( 'keyboard only: the notice comes first, the panel keeps the focus and gives it back', async ( { page } ) => {
	await fix( page );
	await page.goto( SITE );
	await expect( banner( page ) ).toBeVisible();
	const at = () => page.evaluate( () => {
		const e = document.querySelector( 'lbp-ui' ).shadowRoot.activeElement;
		return e ? e.getAttribute( 'data-act' ) || e.id || e.className || e.tagName : '';
	} );
	const order = [];
	for ( let i = 0; i < 6; i++ ) {
		await page.keyboard.press( 'Tab' );
		order.push( await at() );
	}
	expect( order[ 0 ] ).toBe( 'close' );
	expect( order.filter( ( o ) => [ 'accept', 'reject', 'customize' ].includes( o ) ) ).toEqual( [ 'accept', 'reject', 'customize' ] );
	await act( page, 'customize' ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( prefs( page ) ).toBeVisible();
	for ( let i = 0; i < 25; i++ ) {
		await page.keyboard.press( 'Tab' );
		// The page behind is inert: focus is in the panel or in the browser itself.
		expect( await page.evaluate( () => [ 'liberondaPrivacy-UI', 'BODY' ].includes( document.activeElement.tagName ) ) ).toBe( true );
	}
	await page.keyboard.press( 'Escape' );
	await expect( prefs( page ) ).toHaveCount( 0 );
	await expect( banner( page ) ).toBeVisible();
	expect( await at() ).toBe( 'customize' );
	expect( await get( page ) ).toBeNull();
	await page.keyboard.press( 'Enter' );
	await page.locator( 'lbp-ui #c-functional' ).focus();
	await page.keyboard.press( 'Space' );
	await act( page, 'save' ).focus();
	await page.keyboard.press( 'Enter' );
	expect( ( await get( page ) ).services ).toEqual( { maps: true, 'stats-a': false, 'stats-b': false, ads: false } );
} );

test( 'nothing is pre-ticked; one service of a category; withdrawal deletes its cookies and reloads', async ( { page } ) => {
	await fix( page );
	await page.goto( SITE );
	await act( page, 'customize' ).click();
	expect( await prefs( page ).locator( 'input:checked' ).count() ).toBe( 0 );
	await prefs( page ).locator( '[data-cat=analytics] summary' ).click();
	await prefs( page ).locator( '#s-stats-a' ).check( { force: true } );
	expect( await prefs( page ).locator( '#c-analytics' ).evaluate( ( e ) => e.indeterminate && ! e.checked ) ).toBe( true );
	await act( page, 'save' ).click();
	const c = await get( page );
	expect( c.action ).toBe( 'custom' );
	expect( c.categories.analytics ).toBe( false );
	expect( await page.evaluate( () => [ 'stats-a', 'stats-b', 'analytics', 'necessary', 'unknown' ].map( window.liberondaPrivacy.allowed ) ) ).toEqual( [ true, false, false, true, false ] );

	await page.evaluate( () => [ '_sa=1', '_sa_XY=1', '_other=1' ].forEach( ( x ) => ( document.cookie = x + ';path=/' ) ) );
	await launcher( page ).click();
	await expect( prefs( page ).locator( '.lbp-last' ) ).toContainText( c.id );
	await Promise.all( [ page.waitForEvent( 'load' ), act( page, 'reject' ).click() ] );
	const names = ( await page.context().cookies() ).map( ( k ) => k.name );
	expect( names ).toContain( '_other' );
	expect( names.filter( ( n ) => n.startsWith( '_sa' ) ) ).toEqual( [] );
	expect( ( await get( page ) ).id ).toBe( c.id );
	await expect( banner( page ) ).toHaveCount( 0 );
} );

test( 'asks again only for a new service, a new policy version or an old choice', async ( { browser } ) => {
	const visit = async ( change, state ) => {
		const context = await browser.newContext( state ? { storageState: state } : {} );
		const page = await context.newPage();
		await fix( page, change );
		await page.goto( SITE );
		await expect( page.locator( 'lbp-ui .lbp-banner, lbp-ui .lbp-launcher:not([hidden])' ) ).toBeVisible();
		return page;
	};
	const first = await visit( { drop: [ 'ads' ] } );
	await act( first, 'accept' ).click();
	const state = await first.context().storageState();
	await expect( banner( await visit( { drop: [ 'ads' ] }, state ) ) ).toHaveCount( 0 );
	await expect( banner( await visit( { drop: [ 'ads', 'stats-b' ] }, state ) ) ).toHaveCount( 0 );
	const added = await visit( {}, state );
	await expect( banner( added ).locator( '.lbp-note' ) ).toBeVisible();
	expect( await added.evaluate( () => [ 'ads', 'maps' ].map( window.liberondaPrivacy.allowed ) ) ).toEqual( [ false, true ] );
	await expect( banner( await visit( { drop: [ 'ads' ], version: 'next' }, state ) ) ).toBeVisible();
	const old = JSON.parse( JSON.stringify( state ) );
	const c = old.cookies.find( ( k ) => k.name === 'liberonda_privacy_consent' );
	const v = JSON.parse( decodeURIComponent( c.value ) );
	v.date = new Date( Date.now() - 400 * 864e5 ).toISOString();
	c.value = encodeURIComponent( JSON.stringify( v ) );
	await expect( banner( await visit( { drop: [ 'ads' ] }, old ) ) ).toBeVisible();
} );

test( 'with 150 services nobody is asked twice', async ( { page } ) => {
	const failed = errors( page );
	const slugs = php( `return array_slice( array_keys( Liberonda_Privacy_Services::library() ), 0, 170 );` ).concat( [ 'snippet-a', 'snippet-b', 'snippet-c', 'snippet-d', 'snippet-e' ] );
	const before = php( `$o = get_option( 'liberonda_privacy_scripts' ); update_option( 'liberonda_privacy_scripts', array_map( function ( $x ) { return array( 'id' => 'snippet-' . $x, 'name' => $x, 'active' => 0 ); }, array( 'a', 'b', 'c', 'd', 'e' ) ) ); return $o;` );
	try {
		const services = slugs.map( ( slug, i ) => ( { slug, name: slug, provider: '', category: [ 'functional', 'analytics', 'marketing' ][ i % 3 ], purpose: '', url: '', cookies: [] } ) );
		expect( services.length ).toBeGreaterThan( 149 );
		await fix( page, { services } );
		const check = async ( off ) => {
			await expect( launcher( page ) ).toBeVisible();
			await expect( banner( page ) ).toHaveCount( 0 );
			const c = await cookie( page );
			expect( ( c.name + '=' + c.value ).length ).toBeLessThan( 4096 );
			expect( await page.evaluate( ( l ) => l.filter( ( s ) => ! window.liberondaPrivacy.allowed( s ) ), slugs ) ).toEqual( off );
			expect( await page.evaluate( ( l ) => l.filter( ( s ) => ! window.liberondaPrivacyGate.allowed( s.slug, s.category ) ).map( ( s ) => s.slug ), services ) ).toEqual( off );
		};
		await page.goto( SITE );
		const [ answer ] = await Promise.all( [ page.waitForResponse( /liberonda-privacy\/v1\/consent/ ), act( page, 'accept' ).click() ] );
		expect( answer.status() ).toBe( 200 );
		// The server wrote the cookie again: what is read from here on is its version.
		expect( await answer.headerValue( 'set-cookie' ) ).toContain( 'liberonda_privacy_consent=' );
		for ( let i = 0; i < 2; i++ ) {
			await page.reload();
			await check( [] );
		}
		// The gate must not let in a service that was never offered.
		expect( await page.evaluate( () => [ window.liberondaPrivacyGate.choice().services.unheard, window.liberondaPrivacyGate.choice().services[ '*' ] ] ) ).toEqual( [ undefined, undefined ] );
		await Promise.all( [ page.waitForEvent( 'load' ), page.evaluate( ( s ) => window.liberondaPrivacy.set( {}, 'custom', { [ s ]: false } ), slugs[ 7 ] ) ] );
		await page.reload();
		await check( [ slugs[ 7 ] ] );
		expect( failed ).toEqual( [] );
	} finally {
		php( before ? `update_option( 'liberonda_privacy_scripts', json_decode( base64_decode( '${ Buffer.from( JSON.stringify( before ) ).toString( 'base64' ) }' ), true ) ); return 1;` : `delete_option( 'liberonda_privacy_scripts' ); return 1;` );
	}
} );

test( 'a service the server does not know leaves the cookie as it is', async ( { page } ) => {
	await fix( page );
	await page.goto( SITE );
	const [ answer ] = await Promise.all( [ page.waitForResponse( /liberonda-privacy\/v1\/consent/ ), act( page, 'accept' ).click() ] );
	expect( answer.status() ).toBe( 200 );
	expect( await answer.headerValue( 'set-cookie' ) ).toBeNull();
	await page.reload();
	await expect( launcher( page ) ).toBeVisible();
	await expect( banner( page ) ).toHaveCount( 0 );
} );

test( 'a cookie with an older version asks again and the new choice is stored', async ( { page } ) => {
	await page.context().addCookies( [ { name: 'liberonda_privacy_consent', url: SITE, value: encodeURIComponent( JSON.stringify( { id: '0b8f3a52-6f0e-4d0a-9c3e-0123456789ab', date: new Date().toISOString(), version: 'May 2026', categories: { necessary: true, functional: true, analytics: true, marketing: true }, services: { maps: true, 'stats-a': true, 'stats-b': true, ads: true }, action: 'accept_all' } ) ) } ] );
	await fix( page );
	await page.goto( SITE );
	await expect( banner( page ).locator( '.lbp-note' ) ).toBeVisible();
	expect( await page.evaluate( () => window.liberondaPrivacy.allowed( 'marketing' ) ) ).toBe( false );
	const [ answer ] = await Promise.all( [ page.waitForResponse( /liberonda-privacy\/v1\/consent/ ), act( page, 'reject' ).click() ] );
	expect( answer.status() ).toBe( 200 );
	await page.reload();
	await expect( launcher( page ) ).toBeVisible();
	await expect( banner( page ) ).toHaveCount( 0 );
} );

test( 'a page from a cache with an old version still logs the choice', async ( { page } ) => {
	await fix( page, { version: 'May 2026' } );
	await page.goto( SITE );
	const [ answer ] = await Promise.all( [ page.waitForResponse( /liberonda-privacy\/v1\/consent/ ), act( page, 'accept' ).click() ] );
	expect( answer.status() ).toBe( 200 );
	await page.reload();
	await expect( launcher( page ) ).toBeVisible();
	await expect( banner( page ) ).toHaveCount( 0 );
} );

test( 'a slow answer to an earlier choice cannot undo a later one', async ( { page } ) => {
	// Services the server knows, otherwise it does not write the cookie.
	await fix( page, { services: [ { ...SERVICES[ 2 ], slug: 'google-analytics' }, { ...SERVICES[ 4 ], slug: 'meta-pixel' } ] } );
	let slow = true;
	await page.route( /liberonda-privacy\/v1\/consent/, async ( r ) => {
		if ( slow ) {
			slow = false;
			await new Promise( ( ok ) => setTimeout( ok, 1500 ) );
		}
		return r.continue().catch( () => {} );
	} );
	await page.goto( SITE );
	await act( page, 'reject' ).click();
	await launcher( page ).click();
	await act( page, 'accept' ).click();
	await page.waitForTimeout( 5000 );
	expect( decodeURIComponent( ( await cookie( page ) ).value ) ).toContain( 'accept_all' );
} );

test( 'categories in the first layer', async ( { page } ) => {
	await fix( page, { design: { banner: { show_categories: 1 } } } );
	await page.goto( SITE );
	await banner( page ).locator( '#b-functional' ).check( { force: true } );
	await act( page, 'customize' ).click();
	expect( ( await get( page ) ).categories ).toEqual( { necessary: true, functional: true, analytics: false, marketing: false } );
} );

test( 'a window makes the page inert, except on the legal documents', async ( { page } ) => {
	await fix( page, { design: { banner: { layout: 'modal', position: 'center', overlay: 1 } } } );
	await page.goto( SITE );
	await expect( banner( page ) ).toBeVisible();
	expect( await banner( page ).evaluate( ( e ) => e.matches( ':modal' ) ) ).toBe( true );
	await Promise.all( [ page.waitForResponse( /liberonda-privacy\/v1\/consent/ ), page.keyboard.press( 'Escape' ) ] );
	expect( ( await get( page ) ).action ).toBe( 'reject_all' );

	await page.context().clearCookies();
	const legal = await page.context().newPage();
	await fix( legal, { legal: true, design: { banner: { layout: 'modal', position: 'center', overlay: 1 } } } );
	await legal.goto( SITE );
	await expect( banner( legal ) ).toBeVisible();
	expect( await banner( legal ).evaluate( ( e ) => e.matches( ':modal' ) ) ).toBe( false );
} );

test( 'shortcodes open the panel, a hidden launcher returns when the page has no link', async ( { page } ) => {
	await fix( page, { design: { launcher: { style: 'hidden' } } } );
	await page.goto( fixture.url );
	await act( page, 'reject' ).click();
	await expect( launcher( page ) ).toBeHidden();
	await page.locator( '.lbp-open' ).click();
	await expect( prefs( page ) ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	await expect( page.locator( '.lbp-open' ) ).toBeFocused();
	await page.locator( 'a[href$="#lbp-settings"]' ).click();
	await expect( prefs( page ) ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	expect( await page.locator( '.lbp-table' ).count() ).toBeGreaterThan( 0 );
	await page.evaluate( () => document.querySelectorAll( '.lbp-open,a[href$="#lbp-settings"]' ).forEach( ( e ) => e.remove() ) );
	await page.goto( SITE );
	const linked = await page.locator( '.lbp-open,a[href$="#lbp-settings"]' ).count();
	await expect( launcher( page ) ).toBeVisible( { visible: ! linked } );
} );

test( 'blocked embed: once, and always', async ( { page } ) => {
	await page.route( /youtube/, ( r ) => r.fulfill( { contentType: 'text/html', body: '<p>video</p>' } ) );
	const asked = [];
	page.on( 'request', ( r ) => /youtube/.test( r.url() ) && asked.push( r.url() ) );
	await page.goto( fixture.url );
	const box = page.locator( 'div[data-lbp-key]' );
	await expect( box ).toHaveCount( 1 );
	await expect( box.locator( '.lbp-title' ) ).toBeVisible();
	await shot( page, 'embed' );
	expect( asked ).toEqual( [] );
	const size = await box.boundingBox();
	expect( size.height ).toBeGreaterThanOrEqual( 315 );
	await box.locator( 'button' ).first().click();
	await expect( page.locator( 'iframe[src*="youtube"]' ) ).toBeVisible();
	expect( await get( page ) ).toBeNull();
	await page.reload();
	await box.locator( 'button' ).last().click();
	await expect( page.locator( 'iframe[src*="youtube"]' ) ).toBeVisible();
	expect( ( await get( page ) ).services.youtube ).toBe( true );
	await page.reload();
	await expect( page.locator( 'iframe[src*="youtube"]' ) ).toBeVisible();
	await expect( box ).toHaveCount( 0 );
} );

test( 'markup written by an author is never an instruction', async ( { page } ) => {
	const failed = errors( page );
	const outside = [];
	page.on( 'request', ( r ) => /evil\.example/.test( r.url() ) && outside.push( r.url() ) );
	page.on( 'dialog', () => failed.push( 'alert' ) );
	await fix( page );
	await page.goto( fixture.url );
	await expect( page.locator( '.hostile' ) ).toHaveCount( 1 );
	expect( await page.locator( '.hostile' ).evaluate( ( e ) => e.shadowRoot || e.dataset.lbpKey || null ) ).toBeNull();
	await page.evaluate( () => {
		// Even if such markup reached the finished page.
		const d = document.createElement( 'div' );
		d.innerHTML = '<div class="lbp-embed x1" data-lbp-key="k" data-lbp-service="ads" data-lbp-category="<img src=x onerror=window.hacked=1>"><iframe data-lbp-key="k" data-lbp-service="ads" data-lbp-url="https://evil.example/frame"></iframe><iframe data-lbp-url="javascript:parent.hacked=1"></iframe></div>' +
			'<div class="lbp-embed x2" data-lbp-service="&lt;img src=x onerror=window.hacked=1&gt;" data-lbp-category="necessary"></div>' +
			'<div class="lbp-embed x3" data-lbp-service="constructor" data-lbp-category="__proto__"></div>';
		document.body.append( d );
	} );
	const fake = page.locator( '.x1' );
	await fake.locator( 'button' ).first().click();
	await page.waitForTimeout( 200 );
	await page.evaluate( () => window.liberondaPrivacy.set( { functional: true, analytics: true, marketing: true }, 'accept_all' ) );
	await page.waitForTimeout( 400 );
	expect( await page.evaluate( () => window.hacked ) ).toBeUndefined();
	expect( await page.locator( '.x2, .x3' ).evaluateAll( ( l ) => l.filter( ( e ) => e.shadowRoot ).length ) ).toBe( 0 );
	expect( outside ).toEqual( [] );
	expect( failed ).toEqual( [] );
} );

test( 'documents open in a window, from the server\'s list only and without active content', async ( { page } ) => {
	const failed = errors( page );
	const asked = [];
	page.on( 'request', ( r ) => /evil\.example|\/altro\//.test( r.url() ) && asked.push( r.url() ) );
	await page.route( '**/testo-legale/', ( r ) => r.fulfill( { contentType: 'text/html', body: `<title>x</title><h1>Informativa</h1><main><div class="entry-content">
		<h2 id="uno" onclick="window.hacked=1">Titolare</h2><p style="position:fixed">Testo <strong>vero</strong></p><a href="#uno">su</a>
		<script>window.hacked=1</script><img src="x" onerror="window.hacked=1"><svg onload="window.hacked=1"></svg>
		<iframe src="https://evil.example/"></iframe><form action="https://evil.example/"><input name="p"></form>
		<a class="js" href=" java&#10;script:window.hacked=1">male</a><a class="data" href="data:text/html,x">dati</a><a class="ok" href="/contatti/">contatti</a>
		<math><mtext><table><mglyph><style><img src=x onerror=window.hacked=1></style></table></math><custom-tag onfocus="window.hacked=1">resta</custom-tag></div></main>` } ) );
	await fix( page );
	await page.goto( fixture.url );
	await act( page, 'reject' ).click();
	await page.evaluate( () => {
		window.liberondaPrivacyDocs = { urls: { privacy: '/testo-legale/', terms: 'https://evil.example/terms' }, open: 'Apri', close: 'Chiudi', loading: '…' };
		const d = document.createElement( 'div' );
		d.innerHTML = '<div class="lbp-consent"><a id="good" data-lbp-doc="privacy" href="https://evil.example/">privacy</a>' +
			[ 'https://evil.example/', '/altro/', 'terms', 'constructor', '__proto__' ].map( ( v ) => `<a class="bad" href="#niente" data-lbp-doc="${ v }">x</a>` ).join( '' ) + '</div><a id="loose" href="#niente" data-lbp-doc="privacy">y</a>';
		document.body.prepend( d );
	} );
	await page.addScriptTag( { url: '/wp-content/plugins/liberonda-privacy/assets/public/forms.js' } );
	for ( const bad of await page.locator( '.bad, #loose' ).all() ) {
		await bad.click();
	}
	await expect( page.locator( '.lbp-doc' ) ).toHaveCount( 0 );
	await page.locator( '#good' ).click();
	const box = page.locator( 'dialog.lbp-doc' );
	await expect( box.locator( 'h2.lbp-doc__title' ) ).toHaveText( 'Informativa' );
	await expect( box.locator( 'strong' ) ).toHaveText( 'vero' );
	await expect( box ).toContainText( 'resta' );
	expect( await box.locator( 'script,iframe,form,input,img,svg,style,math,[onclick],[style],[onfocus],custom-tag' ).count() ).toBe( 0 );
	expect( await box.locator( '.lbp-doc__body a' ).evaluateAll( ( l ) => l.map( ( a ) => a.getAttribute( 'href' ) ) ) ).toEqual( [ '#lbp-doc-uno', null, null, new URL( '/contatti/', SITE ).href ] );
	await page.keyboard.press( 'Escape' );
	await expect( box ).toHaveCount( 0 );
	await expect( page.locator( '#good' ) ).toBeFocused();
	expect( asked ).toEqual( [] );
	expect( await page.evaluate( () => window.hacked ) ).toBeUndefined();
	expect( failed ).toEqual( [] );
} );

test( 'the browser signal is explained and never overrides a choice', async ( { page } ) => {
	await page.addInitScript( () => Object.defineProperty( Navigator.prototype, 'globalPrivacyControl', { get: () => true } ) );
	await fix( page, { gpc: true } );
	await page.goto( SITE );
	await act( page, 'customize' ).click();
	await expect( prefs( page ).locator( '.lbp-note' ) ).toBeVisible();
	await act( page, 'accept' ).click();
	expect( ( await get( page ) ).categories.marketing ).toBe( true );
	await launcher( page ).click();
	await expect( prefs( page ).locator( '.lbp-note' ) ).toBeVisible();
} );

test( 'the page is the same for everybody', async ( { request } ) => {
	const read = async ( headers ) => ( await ( await request.get( SITE, { headers } ) ).text() ).match( /window\.liberondaPrivacyConfig=.*?;\n/ )[ 0 ];
	const none = await read( {} );
	const all = await read( { Cookie: 'liberonda_privacy_consent=' + encodeURIComponent( JSON.stringify( { id: '0b8f3a52-6f0e-4d0a-9c3e-0123456789ab', date: new Date().toISOString(), version: fixture.version, categories: { necessary: true, marketing: true }, services: {}, action: 'custom' } ) ) } );
	expect( all ).toBe( none );
} );

test.describe( 'live preview', () => {
	test( 'is for administrators only', async ( { page } ) => {
		await page.goto( SITE + '/?liberonda_privacy_preview=1' );
		expect( await page.evaluate( () => [ typeof window.liberondaPrivacyPreview, window.liberondaPrivacyConfig.preview ] ) ).toEqual( [ 'undefined', false ] );
	} );

	test( 'draws unsaved settings with the same CSS as the server, and stores nothing', async ( { page } ) => {
		await page.goto( SITE + '/wp-login.php' );
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'admin' );
		await page.click( '#wp-submit' );
		await page.waitForURL( /wp-admin/ );
		const answer = await page.goto( SITE + '/?liberonda_privacy_preview=1' );
		expect( answer.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
		const failed = errors( page );
		const sent = [];
		page.on( 'request', ( r ) => /v2\/consent/.test( r.url() ) && sent.push( r.url() ) );
		const design = { scheme: 'auto', colors: { surface: '#ffeecc' }, type: { family: 'custom', custom: 'Inter, "Fira Sans"', size: 17 }, checkbox: { style: 'plugin', box: 'filled', font: 14 }, banner: { layout: 'bar', position: 'top' }, preferences: { layout: 'drawer-right' }, custom_css: '.lbp-title{color:rgb(1,2,3)}' };
		const send = ( msg ) => page.evaluate( ( m ) => window.postMessage( { type: 'liberonda_privacy:design', ...m }, location.origin ), msg );
		await send( { design, texts: { banner_title: 'Titolo <b>nuovo</b>' }, view: 'banner' } );
		await expect( banner( page ).locator( '.lbp-title' ) ).toHaveText( 'Titolo <b>nuovo</b>' );
		await expect( banner( page ).locator( '.lbp-title' ) ).toHaveCSS( 'color', 'rgb(1, 2, 3)' );
		await expect( banner( page ) ).toHaveCSS( 'background-color', 'rgb(255, 238, 204)' );
		const css = await page.evaluate( () => [ ...document.head.querySelectorAll( 'style' ) ].map( ( s ) => s.textContent ).reverse().find( ( t ) => t.startsWith( ':root{--lbp-scheme' ) ) );
		expect( css ).toBe( php( `return Liberonda_Privacy_Design::css( json_decode( '${ JSON.stringify( design ) }', true ) );` ) );
		for ( const [ view, selector ] of [ [ 'preferences', 'lbp-ui .lbp-prefs.is-drawer-right' ], [ 'launcher', 'lbp-ui .lbp-launcher' ], [ 'embed', '.lbp-embed .lbp-btn >> nth=0' ], [ 'checkbox', '.lbp-consents--plugin.lbp-consents--box-filled' ] ] ) {
			await send( { view } );
			await expect( page.locator( selector ) ).toBeVisible();
			await page.waitForTimeout( 300 );
			await shot( page, 'preview-' + view );
		}
		await send( { view: 'banner' } );
		await act( page, 'accept' ).click();
		expect( await cookie( page ) ).toBeUndefined();
		expect( sent ).toEqual( [] );
		expect( failed ).toEqual( [] );
	} );
} );

test( 'another website: same notice, own cookie, logged here', async ( { page } ) => {
	const before = php( `$o = get_option( 'liberonda_privacy_cross_domains' ); Liberonda_Privacy_Cross_Domain::save( array( array( 'domain' => '127.0.0.1', 'active' => 1 ) ) ); return $o;` );
	const server = http.createServer( ( q, r ) => r.end( `<!doctype html><title>Altro sito</title><script src="${ SITE }/wp-json/liberonda-privacy/v1/consent-bridge"></script><h1>Altro sito</h1><script type="text/plain" data-lbp-key="bridge" data-lbp-service="google-analytics">window.ran=1</script>` ) );
	await new Promise( ( ok ) => server.listen( 0, '127.0.0.1', ok ) );
	try {
		const failed = errors( page );
		await fix( page );
		await page.goto( `http://127.0.0.1:${ server.address().port }/` );
		await expect( banner( page ) ).toBeVisible();
		await shot( page, 'other-site' );
		const [ answer ] = await Promise.all( [ page.waitForResponse( /consent-bridge\/log/ ), act( page, 'accept' ).click() ] );
		expect( answer.status() ).toBe( 200 );
		const c = await get( page );
		expect( php( `global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Liberonda_Privacy_Logger::table_name() . ' WHERE consent_id = %s', '${ c.id }' ) );` ) ).toBe( 1 );
		expect( failed ).toEqual( [] );
	} finally {
		server.close();
		php( before ? `update_option( 'liberonda_privacy_cross_domains', json_decode( '${ JSON.stringify( before ) }', true ) ); return 1;` : `delete_option( 'liberonda_privacy_cross_domains' ); return 1;` );
	}
} );

test( 'stays under 12 KB compressed', () => {
	const dir = path.join( __dirname, '../../assets/public/' );
	const min = [ 'consent.min.js', 'consent.min.css' ].map( ( f ) => dir + f );
	expect( min.every( ( f ) => fs.existsSync( f ) && fs.statSync( f ).mtimeMs >= fs.statSync( f.replace( '.min', '' ) ).mtimeMs ) ).toBe( true );
	expect( require( 'zlib' ).gzipSync( Buffer.concat( min.map( ( f ) => fs.readFileSync( f ) ) ) ).length ).toBeLessThan( 12000 );
} );
