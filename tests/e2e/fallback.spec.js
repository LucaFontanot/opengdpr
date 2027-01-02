/**
 * What happens when something stands between the notice and the visitor: files
 * refused by a content blocker, a notice hidden by its name, a register that
 * does not answer, content taken from another page. Needs tests/env/setup.sh.
 * Other sites are never contacted.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const SITE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const HOST = new URL( SITE ).hostname;
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval', `echo '@@' . wp_json_encode( ( function () { ${ code } } )() );` ], { stdio: [ 'ignore', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );

const FILES = /assets\/public\/consent/;
const OTHER = /liberonda_privacy_view=ui/;
const REGISTER = /liberonda-privacy(\/|%2F)v2(\/|%2F)consent(\?|&|$)/;
const ALIAS = /liberonda-privacy(\/|%2F)v2(\/|%2F)ui(\?|&|$)/;
const banner = ( page ) => page.locator( '.lbp-banner' );
const act = ( page, name ) => page.locator( `[data-act=${ name }]` );
const row = ( id ) => php( `global $wpdb; return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE consent_id = %s ORDER BY id DESC LIMIT 1', Liberonda_Privacy_Logger::table_name(), '${ id }' ) );` );

let pages;
let before;
test.beforeAll( () => {
	before = php( `$v = Liberonda_Privacy_Settings::get( 'general', 'persistent_notice' ); Liberonda_Privacy_Settings::update( 'general', array( 'persistent_notice' => 1 ) ); return (int) $v;` );
	// Many runs in one hour reach the limit of choices from one address.
	pages = php( `
		global $wpdb; $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\\\_n\\\\_%'" ); wp_cache_flush();
		$make = function ( $name, $content ) {
			return get_permalink( wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $name, 'post_name' => $name, 'post_content' => $content ) ) );
		};
		remove_all_filters( 'content_save_pre' );
		return array(
			$make( 'fallback-e2e', '<!-- wp:html --><iframe id="film" title="Film" width="560" height="315" src="https://www.youtube.com/embed/aqz-KE-bpKQ"></iframe><!-- /wp:html -->' ),
			$make( 'fallback-e2e-list', '<!-- wp:html --><div id="list"></div><!-- /wp:html -->' ),
		);
	` );
} );
test.afterAll( () => php( `
	Liberonda_Privacy_Settings::update( 'general', array( 'persistent_notice' => ${ before } ) );
	foreach ( array( 'fallback-e2e', 'fallback-e2e-list' ) as $name ) {
		$p = get_page_by_path( $name );
		$p && wp_delete_post( $p->ID, true );
	}
	return 1;
` ) );
test.beforeEach( async ( { page } ) => {
	await page.route( ( url ) => url.hostname !== HOST, ( r ) => r.fulfill( { body: '' } ) );
} );

/** The small notice stands in a closed root: open it for the test. */
const open = ( page ) => page.addInitScript( () => {
	const native = Element.prototype.attachShadow;
	Element.prototype.attachShadow = function () {
		return native.call( this, { mode: 'open' } );
	};
} );

test( 'files refused by their address arrive from the other one', async ( { page } ) => {
	await page.route( FILES, ( r ) => r.abort() );
	const css = page.waitForResponse( ( r ) => OTHER.test( r.url() ) && r.url().includes( 'as=css' ) );
	await page.goto( pages[ 0 ] );
	await expect( banner( page ) ).toBeVisible();
	expect( ( await css ).headers()[ 'content-type' ] ).toContain( 'text/css' );
	expect( await banner( page ).evaluate( ( e ) => getComputedStyle( e ).position ) ).toBe( 'fixed' );
	await act( page, 'accept' ).first().click();
	await expect( page.locator( '#film' ) ).toHaveAttribute( 'src', /youtube/ );
} );

test( 'only the style is refused', async ( { page } ) => {
	await page.route( /assets\/public\/consent[^/]*\.css/, ( r ) => r.abort() );
	await page.goto( pages[ 0 ] );
	await expect( banner( page ) ).toBeVisible();
	expect( await banner( page ).evaluate( ( e ) => getComputedStyle( e ).position ) ).toBe( 'fixed' );
} );

test( 'no file arrives: a small notice asks, stores and lets withdraw', async ( { page } ) => {
	await open( page );
	await page.route( FILES, ( r ) => r.abort() );
	await page.route( OTHER, ( r ) => r.abort() );
	await page.goto( pages[ 0 ] );
	const buttons = page.locator( 'body > :first-child [role=region] button' );
	await expect( buttons ).toHaveCount( 2 );
	await expect( page.locator( '.lbp-words' ).first() ).toBeVisible();
	await expect( page.locator( '.lbp-words a' ).first() ).toHaveAttribute( 'href', 'https://www.youtube.com/watch?v=aqz-KE-bpKQ' );
	const looks = await buttons.evaluateAll( ( all ) => all.map( ( b ) => [ 'color', 'backgroundColor', 'fontSize', 'fontWeight', 'borderTopWidth' ].map( ( k ) => getComputedStyle( b )[ k ] ).join() ) );
	expect( looks[ 0 ] ).toBe( looks[ 1 ] );
	const [ sent ] = await Promise.all( [ page.waitForResponse( REGISTER ), buttons.first().click() ] );
	expect( sent.status() ).toBe( 200 );
	await expect( page.locator( '#film' ) ).toHaveAttribute( 'src', /youtube/ );
	await expect( page.locator( '.lbp-words' ) ).toHaveCount( 0 );
	const id = JSON.parse( sent.request().postData() ).id;
	const proof = row( id );
	expect( [ proof.method, proof.action, proof.page ] ).toEqual( [ 'small', 'accept_all', '/fallback-e2e' ] );
	expect( Number( proof.notice ) ).toBeGreaterThan( 0 );

	// The normal notice understands the answer.
	await page.unroute( FILES );
	await page.reload();
	await expect( page.locator( '#film' ) ).toHaveAttribute( 'src', /youtube/ );
	await page.waitForFunction( () => window.liberondaPrivacy );
	expect( ( await page.evaluate( () => window.liberondaPrivacy.get() ) ).id ).toBe( id );
	await page.waitForTimeout( 500 );
	await expect( banner( page ) ).toHaveCount( 0 );

	// Withdrawing without it.
	await page.route( FILES, ( r ) => r.abort() );
	await page.reload();
	await expect( page.locator( '#film' ) ).toHaveAttribute( 'src', /youtube/ );
	const link = page.locator( 'a[href$="#lbp-settings"],.lbp-open' );
	if ( await link.count() ) {
		await page.waitForTimeout( 500 );
		await link.first().click();
	} else {
		await page.locator( 'body > :first-child .o button' ).click();
	}
	await buttons.last().click();
	await page.waitForEvent( 'load' );
	await expect( page.locator( '#film' ) ).not.toHaveAttribute( 'src', /youtube/ );
} );

test( 'a notice hidden or taken away by its name comes back', async ( { page } ) => {
	// Style of the page cannot hide it; that of an extension can. Playwright cannot add such a rule: the answer to our own check is changed instead.
	await page.addInitScript( () => {
		const native = window.getComputedStyle;
		window.getComputedStyle = ( e, ...more ) => ( e && 'liberondaPrivacy-UI' === e.tagName ? { display: 'none', visibility: 'visible', opacity: '1' } : native( e, ...more ) );
	} );
	await page.goto( pages[ 0 ] );
	await expect( banner( page ) ).toBeVisible();
	await expect( page.locator( 'lbp-ui' ) ).toHaveCount( 0 );
	await expect( banner( page ) ).toBeVisible();
	expect( await banner( page ).evaluate( ( e ) => getComputedStyle( e.getRootNode().host ).zIndex ) ).toBe( '2147483000' );
	await page.evaluate( () => document.querySelector( 'body > :first-child' ).remove() );
	await expect( banner( page ) ).toBeVisible();
	await act( page, 'reject' ).first().click();
	expect( ( await page.evaluate( () => window.liberondaPrivacy.get() ) ).action ).toBe( 'reject_all' );
	await expect( banner( page ) ).toHaveCount( 0 );
} );

test( 'a proof that cannot leave tries the other address, then waits for the next page', async ( { page } ) => {
	await page.route( REGISTER, ( r ) => r.abort() );
	await page.goto( pages[ 0 ] );
	const [ alias ] = await Promise.all( [ page.waitForResponse( ALIAS ), act( page, 'reject' ).first().click() ] );
	expect( alias.status() ).toBe( 200 );
	const stored = () => page.evaluate( () => localStorage.getItem( 'liberonda_privacy_unsent' ) );
	expect( await stored() ).toBeNull();

	await page.context().clearCookies();
	await page.route( ALIAS, ( r ) => r.fulfill( { status: 403, body: 'Forbidden' } ) );
	await page.reload();
	await act( page, 'close' ).or( act( page, 'reject' ) ).first().click();
	await expect.poll( stored ).toContain( '"late":true' );
	const id = JSON.parse( await stored() ).id;

	// A page that closes before the answer loses nothing.
	await page.unroute( REGISTER );
	await page.route( REGISTER, () => {} );
	const [ , cut ] = await Promise.all( [ page.reload(), page.waitForRequest( REGISTER ) ] );
	expect( cut.postData() ).toContain( id );
	expect( await stored() ).toContain( id );

	await page.unroute( REGISTER );
	const [ late ] = await Promise.all( [ page.waitForResponse( REGISTER ), page.reload() ] );
	expect( late.status() ).toBe( 200 );
	expect( late.headers()[ 'set-cookie' ] ).toBeUndefined();
	await expect.poll( stored ).toBeNull();
	expect( row( id ) ).toMatchObject( { late: '1', action: 'reject_all' } );
} );

test( 'refused cookies are deleted again at every page, also those of a folder', async ( { page } ) => {
	await page.goto( pages[ 0 ] );
	await act( page, 'reject' ).first().click();
	const folder = new URL( pages[ 0 ] ).pathname;
	await page.addInitScript( () => {
		let config;
		Object.defineProperty( window, 'liberondaPrivacyConfig', { configurable: true, get: () => config, set: ( v ) => {
			v.services.push( { slug: 'prova', name: 'Prova', provider: '', category: 'analytics', purpose: '', url: '', found: true, cookies: [ { name: '_prova_*' } ] } );
			config = v;
		} } );
	} );
	await page.context().addCookies( [ [ '_prova_1', '/' ], [ '_prova_2', folder ], [ '_prova_3', folder.replace( /\/$/, '' ) ], [ 'altro', '/' ] ].map( ( [ name, p ] ) => ( { name, value: '1', domain: HOST, path: p } ) ) );
	await page.goto( pages[ 0 ] );
	const names = async () => ( await page.context().cookies() ).map( ( c ) => c.name ).filter( ( n ) => /prova|altro/.test( n ) );
	await expect.poll( names ).toEqual( [ 'altro' ] );
	await page.evaluate( () => ( document.cookie = '_prova_4=1;path=/' ) );
	await expect.poll( names, { timeout: 4000 } ).toEqual( [ 'altro' ] );
} );

for ( const header of [ true, false ] ) {
	test( 'content taken from another page of the site, ' + ( header ? 'with' : 'without' ) + ' its key', async ( { page } ) => {
		if ( ! header ) {
			await page.route( pages[ 0 ], async ( r ) => {
				const answer = await r.fetch();
				const headers = answer.headers();
				expect( headers[ 'x-liberonda-privacy-key' ] ).toMatch( /^[0-9a-f]{20}$/ );
				delete headers[ 'x-liberonda-privacy-key' ];
				await r.fulfill( { response: answer, headers } );
			} );
		}
		const video = [];
		page.on( 'request', ( r ) => /youtube/.test( r.url() ) && video.push( r.url() ) );
		await page.goto( pages[ 1 ] );
		await expect( banner( page ) ).toBeVisible();
		await page.evaluate( async ( url ) => {
			const text = await ( await fetch( url ) ).text();
			const film = new DOMParser().parseFromString( text, 'text/html' ).querySelector( '#film' );
			document.getElementById( 'list' ).innerHTML = ( film.closest( '.lbp-embed' ) || film ).outerHTML;
		}, pages[ 0 ] );
		await expect( page.locator( '#list .lbp-embed .lbp-embed' ) ).toBeVisible();
		await expect( page.locator( '#list .lbp-words' ) ).toBeHidden();
		expect( video ).toEqual( [] );
		await act( page, 'accept' ).first().click();
		await expect( page.locator( '#film' ) ).toHaveAttribute( 'src', /youtube\.com\/embed/ );
		await expect( page.locator( '#film' ) ).toBeVisible();
		await expect( page.locator( '#list .lbp-embed' ) ).toHaveCount( 0 );
	} );
}

test( 'the empty place of a map gets a notice, and the map after the choice', async ( { page } ) => {
	await page.addInitScript( () => {
		let config;
		Object.defineProperty( window, 'liberondaPrivacyConfig', { configurable: true, get: () => config, set: ( v ) => {
			v.services.push( { slug: 'mappa', name: 'Mappa', provider: '', category: 'functional', purpose: '', url: '', found: true, cookies: [] } );
			v.containers = [ [ 'mappa', '#map' ] ];
			config = v;
		} } );
		document.addEventListener( 'DOMContentLoaded', () => {
			document.getElementById( 'list' ).innerHTML = '<div id="map" style="height:300px"></div>';
		} );
	} );
	await page.goto( pages[ 1 ] );
	const box = page.locator( '#list > .lbp-embed' );
	await expect( box ).toHaveCount( 1 );
	await expect( box.locator( 'button' ) ).toHaveCount( 1 );
	expect( ( await box.boundingBox() ).height ).toBeGreaterThanOrEqual( 300 );
	await expect( page.locator( '#map' ) ).toBeHidden();
	await Promise.all( [ page.waitForEvent( 'load' ), box.locator( 'button' ).click() ] );
	await expect( page.locator( '#map' ) ).toBeVisible();
	await expect( box ).toHaveCount( 0 );
} );
