/**
 * Advertising in a real browser: the opt-out of the United States, the signal
 * for the exchanges, purchases, and the windows of IAB Europe. Other sites are
 * never contacted, the list of vendors is invented and the options of the site
 * are put back at the end.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { randomBytes } = require( 'crypto' );
const path = require( 'path' );
const vectors = require( '../vectors/advertising.json' );

const SITE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const HOST = new URL( SITE ).hostname;
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval-file', '-' ], { input: `<?php echo '@@' . wp_json_encode( ( function () { global $wpdb; ${ code } } )() );`, stdio: [ 'pipe', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const shot = ( page, name ) => process.env.LIBERONDA_PRIVACY_SHOTS && page.screenshot( { path: path.join( process.env.LIBERONDA_PRIVACY_SHOTS, name + '.png' ), animations: 'disabled' } );
const PASSWORD = randomBytes( 12 ).toString( 'hex' );
const NAMES = [ 'liberonda_privacy_general', 'liberonda_privacy_services', 'liberonda_privacy_scripts', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice', 'liberonda_privacy_advertising', 'liberonda_privacy_tcf_state', 'liberonda_privacy_gvl' ];
const list = ( a ) => JSON.stringify( a ).replace( /\[/g, 'array(' ).replace( /\]/g, ')' );

let data;
test.beforeAll( () => {
	data = php( `
		$keep = array();
		foreach ( ${ list( NAMES ) } as $n ) { $keep[ $n ] = base64_encode( serialize( get_option( $n, null ) ) ); }
		foreach ( array( 'liberonda_privacy_services', 'liberonda_privacy_scripts', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice', 'liberonda_privacy_advertising' ) as $n ) { update_option( $n, array() ); }
		Liberonda_Privacy_Services::flush();
		Liberonda_Privacy_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0, 'detections' => 0, 'reload_on_change' => 0, 'respect_gpc' => 1 ) );
		$connections = array(
			'meta-pixel' => array( 'active' => true, 'values' => array( 'id' => '1234567890123456' ) ),
			'google-analytics' => array( 'active' => true, 'values' => array( 'id' => 'G-TEST123456' ) ),
			'google-ads' => array( 'active' => true, 'values' => array( 'id' => 'AW-123456789' ) ),
		);
		$old = get_user_by( 'login', 'ads-e2e' );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		if ( $old ) { wp_delete_user( $old->ID ); }
		$user = wp_insert_user( array( 'user_login' => 'ads-e2e', 'user_pass' => '${ PASSWORD }', 'user_email' => 'ads@e2e.test', 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		foreach ( $connections as $slug => $c ) {
			$r = new WP_REST_Request( 'PUT', '/liberonda-privacy/v1/connections/' . $slug );
			$r->set_header( 'content-type', 'application/json' );
			$r->set_body( wp_json_encode( $c ) );
			rest_do_request( $r );
		}
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Ads e2e', 'post_content' => '<p>[liberonda_privacy_link type="button" label="Preferenze"]</p><p>[liberonda_privacy_optout]</p>' ) );
		$product = new WC_Product_Simple();
		$product->set_name( 'Ads e2e' );
		$product->set_regular_price( '10' );
		$product->save();
		$order = wc_create_order();
		$order->add_product( $product, 2 );
		$order->set_billing_email( 'buyer@e2e.test' );
		$order->calculate_totals();
		$order->set_status( 'processing' );
		$order->save();
		return array( 'keep' => $keep, 'user' => $user, 'id' => $id, 'url' => get_permalink( $id ), 'order' => $order->get_id(), 'product' => $product->get_id(), 'thanks' => $order->get_checkout_order_received_url() );
	` );
} );
test.afterAll( () => data && php( `
	@unlink( WPMU_PLUGIN_DIR . '/lbp-e2e-slow.php' );
	foreach ( ${ list( Object.entries( data.keep ) ) } as $row ) {
		$v = unserialize( base64_decode( $row[1] ) );
		if ( null === $v ) { delete_option( $row[0] ); } else { update_option( $row[0], $v ); }
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( ${ data.user } );
	wp_delete_post( ${ data.id }, true );
	wc_get_order( ${ data.order } )->delete( true );
	wc_get_product( ${ data.product } )->delete( true );
	return true;
` ) );

const settings = ( values ) => php( `update_option( 'liberonda_privacy_advertising', array() ); Liberonda_Privacy_Settings::flush(); Liberonda_Privacy_Settings::update( 'advertising', json_decode( '${ JSON.stringify( values ) }', true ) ); return true;` );

async function visitor( browser, { gpc, region } = {} ) {
	const context = await browser.newContext();
	const errors = [];
	await context.route( ( u ) => /^http/.test( u.protocol ) && u.hostname !== HOST, ( route ) => route.fulfill( { status: 200, contentType: 'text/javascript', body: '' } ) );
	if ( gpc ) {
		await context.addInitScript( () => Object.defineProperty( Navigator.prototype, 'globalPrivacyControl', { get: () => true } ) );
	}
	if ( region ) {
		await context.route( /liberonda-privacy\/v1\/where|liberonda-privacy%2Fv1%2Fwhere/, ( route ) => route.fulfill( { json: Object.assign( { n: route.request().postDataJSON().n, country: 'US', region: 'US-CA', by: 'test' }, region ) } ) );
	}
	// The calls to Meta, also those of a page that is about to load again.
	await context.exposeBinding( 'keepCall', ( from, call ) => calls.push( call ) );
	const calls = [];
	await context.addInitScript( () => {
		let f;
		Object.defineProperty( window, 'fbq', { configurable: true, get: () => f, set: ( v ) => {
			f = Object.assign( function () {
				window.keepCall( JSON.parse( JSON.stringify( Array.from( arguments ) ) ) );
			}, { real: v } );
		} } );
	} );
	const page = await context.newPage();
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	return { context, page, errors, calls };
}
const banner = ( page, name ) => page.locator( `lbp-ui .lbp-banner [data-act=${ name }]` ).click();
const layer = ( page, event ) => page.evaluate( ( e ) => ( window.dataLayer || [] ).map( ( a ) => Array.from( a ) ).filter( ( a ) => 'event' === a[ 0 ] && e === a[ 1 ] ), event );
const allowed = ( page, slug ) => page.evaluate( ( s ) => window.liberondaPrivacyGate.allowed( s ), slug );

test( 'the owner sees the four parts and switches on the opt-out', async ( { browser } ) => {
	settings( {} );
	const page = await browser.newPage( { viewport: { width: 1360, height: 1000 } } );
	const errors = [];
	// Scripts of other plugins fail in wp-admin too.
	page.on( 'pageerror', ( e ) => /plugins\/liberonda-privacy/.test( e.stack ) && errors.push( e.message ) );
	await page.goto( SITE + '/wp-login.php' );
	await page.fill( '#user_login', 'ads-e2e' );
	await page.fill( '#user_pass', PASSWORD );
	await Promise.all( [ page.waitForURL( /wp-admin/ ), page.click( '#wp-submit' ) ] );
	await page.goto( SITE + '/wp-admin/admin.php?page=liberonda-privacy-advertising' );
	await expect( page.locator( '.lbp-ui-glance li' ) ).toHaveCount( 4 );
	await expect( page.locator( '.lbp-ui-glance .is-ok' ) ).toHaveCount( 1 );
	await shot( page, 'ads-panel' );
	await page.locator( '#america input[role=switch]' ).first().click();
	await page.locator( '#purchases input[role=switch]' ).nth( 1 ).click();
	await expect( page.locator( '#purchases .lbp-ui-field--error' ) ).toBeVisible();
	await page.locator( '#purchases input[type=text]' ).fill( 'no good <' );
	await page.locator( '.lbp-ui-savebar .lbp-ui-btn--primary' ).click();
	await expect( page.locator( '#purchases .lbp-ui-field--error' ) ).toBeVisible();
	await expect( page.locator( '.lbp-ui-savebar' ) ).toBeVisible();
	await page.locator( '#purchases input[type=text]' ).fill( "gtag('event', 'conversion', {'send_to': 'AW-123456789/AbC-D_efG-h12'});" );
	await page.locator( '.lbp-ui-savebar .lbp-ui-btn--primary' ).click();
	await expect( page.locator( '.lbp-ui-savebar' ) ).toHaveCount( 0 );
	await expect( page.locator( '#purchases input[type=text]' ) ).toHaveValue( 'AbC-D_efG-h12' );
	await expect( page.locator( '.lbp-ui-glance .is-ok' ) ).toHaveCount( 3 );
	await page.locator( '#america' ).scrollIntoViewIfNeeded();
	await shot( page, 'ads-panel-on' );

	// Without a registration nothing starts, and nothing is asked from IAB Europe.
	await page.locator( '#europe .lbp-ui-btn--primary' ).click();
	const modal = page.locator( 'dialog[open]' );
	await modal.locator( 'input[type=text]' ).fill( '1' );
	await modal.locator( 'button[type=submit]' ).click();
	await expect( modal.locator( '.lbp-ui-field--error' ) ).toBeVisible();
	await shot( page, 'ads-tcf-form' );
	await page.setViewportSize( { width: 390, height: 800 } );
	await page.reload();
	await expect( page.locator( '.lbp-ui-glance li' ) ).toHaveCount( 4 );
	expect( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ) ).toBe( true );
	await shot( page, 'ads-panel-phone' );
	expect( errors ).toEqual( [] );
	await page.close();
} );

test( 'with everything off the page has none of it', async ( { browser } ) => {
	settings( {} );
	const v = await visitor( browser );
	const html = await ( await v.context.request.get( data.url ) ).text();
	for ( const word of [ 'liberondaPrivacyOptout', '__gpp', '__tcfapi', 'liberondaPrivacyAdvertising', 'advertising.min.js', 'tcf.min.js' ] ) {
		expect( html, word ).not.toContain( word );
	}
	await v.context.close();
} );

const optout = ( page ) => page.locator( 'lbp-optout dialog[open]' );
const mark = async ( v ) => ( ( await v.context.cookies() ).find( ( c ) => 'liberonda_privacy_optout' === c.name ) || {} ).value;

test( 'opting out stops the advertising services, and undoing it takes two steps', async ( { browser } ) => {
	settings( { us_optout: 1 } );
	const v = await visitor( browser );
	// A slow server: its answers must not undo what the person did in the meantime.
	php( `file_put_contents( WPMU_PLUGIN_DIR . '/lbp-e2e-slow.php', '<?php if ( false !== strpos( rawurldecode( $_SERVER["REQUEST_URI"] ?? "" ), "v2/opt-out" ) && false === strpos( file_get_contents( "php://input" ), "1" ) ) { sleep( 3 ); }' ); return 1;` );
	await v.page.goto( data.url );
	await banner( v.page, 'accept' );
	await expect.poll( () => v.calls.length ).toBeGreaterThan( 0 );
	expect( await allowed( v.page, 'meta-pixel' ) ).toBe( true );
	await v.page.locator( '.lbp-optout' ).first().click();
	const box = optout( v.page );
	await expect( box.locator( '[role=switch]' ) ).not.toBeChecked();
	await v.page.waitForTimeout( 400 );
	await shot( v.page, 'optout' );
	await Promise.all( [ v.page.waitForNavigation(), box.locator( '[role=switch]' ).click() ] );
	expect( await allowed( v.page, 'meta-pixel' ) ).toBe( false );
	expect( await allowed( v.page, 'google-analytics' ) ).toBe( true );
	expect( v.calls ).toContainEqual( [ 'consent', 'revoke' ] );
	const kept = ( await v.context.cookies() ).find( ( c ) => 'liberonda_privacy_optout' === c.name );
	expect( kept.value ).toBe( '1' );
	expect( kept.expires - Date.now() / 1000 ).toBeGreaterThan( 366 * 86400 );
	await expect( v.page.locator( '.lbp-optout-state' ).first() ).toBeVisible();

	// Accepting everything in the cookie window is only the first step.
	await v.page.evaluate( () => window.liberondaPrivacy.set( { marketing: true }, 'custom' ) );
	await expect( box ).toBeVisible();
	expect( await allowed( v.page, 'meta-pixel' ) ).toBe( false );
	await v.page.waitForTimeout( 400 );
	await shot( v.page, 'optout-confirm' );
	await v.page.keyboard.press( 'Escape' );
	await expect( v.page.locator( 'lbp-optout' ) ).toHaveCount( 0 );
	expect( [ await allowed( v.page, 'meta-pixel' ), await mark( v ) ] ).toEqual( [ false, '1' ] );
	await v.page.evaluate( () => window.liberondaPrivacy.set( { marketing: true }, 'custom' ) );
	await box.locator( 'footer .lbp-btn' ).nth( 1 ).click();
	await expect.poll( () => allowed( v.page, 'meta-pixel' ) ).toBe( true );
	await expect.poll( () => mark( v ) ).toBeUndefined();

	// Out again, and back from the window itself: that alone allows no service.
	await Promise.all( [ v.page.waitForNavigation(), box.locator( '[role=switch]' ).click() ] );
	await v.page.locator( '.lbp-optout' ).first().click();
	await v.page.waitForTimeout( 3500 );
	expect( await mark( v ), 'the last word stays' ).toBe( '1' );
	await expect( box.locator( '[role=switch]' ) ).toBeChecked();
	await box.locator( '[role=switch]' ).click();
	expect( await mark( v ) ).toBe( '1' );
	await box.locator( 'footer .lbp-btn' ).nth( 1 ).click();
	await expect.poll( () => mark( v ) ).toBeUndefined();
	expect( await allowed( v.page, 'meta-pixel' ) ).toBe( false );
	expect( v.errors ).toEqual( [] );
	await v.context.close();
} );

test( 'the signal of the browser wins over an earlier yes, and its absence is no yes', async ( { browser } ) => {
	settings( { us_optout: 1 } );
	const v = await visitor( browser );
	await v.page.goto( data.url );
	await banner( v.page, 'accept' );
	await expect.poll( () => v.calls.length ).toBeGreaterThan( 0 );
	const state = await v.context.storageState();
	await v.context.close();

	const g = await visitor( browser, { gpc: true } );
	await g.context.addCookies( state.cookies );
	await g.page.goto( data.url );
	await expect( g.page.locator( '.lbp-optout-state' ).first() ).toBeVisible();
	await g.page.waitForTimeout( 1000 );
	expect( g.calls ).toEqual( [] );
	expect( [ await allowed( g.page, 'meta-pixel' ), await allowed( g.page, 'google-analytics' ), await mark( g ) ] ).toEqual( [ false, true, '1' ] );
	const later = await g.context.storageState();

	// A yes that was confirmed counts more than the signal.
	await g.page.evaluate( () => window.liberondaPrivacy.set( { marketing: true }, 'custom' ) );
	await optout( g.page ).locator( 'footer .lbp-btn' ).nth( 1 ).click();
	await expect.poll( () => allowed( g.page, 'meta-pixel' ) ).toBe( true );
	await expect.poll( () => mark( g ) ).toBe( '0' );
	await g.page.goto( data.url );
	expect( await allowed( g.page, 'meta-pixel' ) ).toBe( true );
	expect( g.errors ).toEqual( [] );
	await g.context.close();

	const w = await visitor( browser );
	await w.context.addCookies( later.cookies );
	await w.page.goto( data.url );
	await w.page.waitForTimeout( 800 );
	expect( [ await allowed( w.page, 'meta-pixel' ), w.calls ] ).toEqual( [ false, [] ] );
	await w.context.close();

	// Nobody who opted out is asked again by itself.
	const q = await visitor( browser, { gpc: true } );
	await q.page.goto( data.url );
	await expect( q.page.locator( 'lbp-ui .lbp-launcher' ) ).toBeVisible();
	await expect( q.page.locator( 'lbp-ui .lbp-banner' ) ).toHaveCount( 0 );
	await q.context.close();
} );

test( 'limited use is told to Meta and Google', async ( { browser } ) => {
	settings( { us_optout: 1, us_mode: 'limit' } );
	const v = await visitor( browser );
	await v.page.goto( data.url );
	await banner( v.page, 'accept' );
	await expect.poll( () => v.calls.some( ( c ) => 'init' === c[ 0 ] ) ).toBe( true );
	expect( v.calls.some( ( c ) => 'dataProcessingOptions' === c[ 0 ] ) ).toBe( false );
	await v.page.locator( '.lbp-optout' ).first().click();
	v.calls.length = 0;
	await Promise.all( [ v.page.waitForNavigation(), optout( v.page ).locator( '[role=switch]' ).click() ] );
	await expect.poll( () => v.calls.map( ( c ) => c[ 0 ] ) ).toContain( 'init' );
	const names = v.calls.map( ( c ) => c[ 0 ] );
	expect( names.indexOf( 'dataProcessingOptions' ) ).toBeGreaterThan( -1 );
	expect( names.indexOf( 'dataProcessingOptions' ) ).toBeLessThan( names.lastIndexOf( 'init' ) );
	const config = await v.page.evaluate( () => window.dataLayer.map( ( a ) => Array.from( a ) ).find( ( a ) => 'config' === a[ 0 ] && 'AW-123456789' === a[ 1 ] ) );
	expect( config[ 2 ] ).toEqual( { restricted_data_processing: true } );
	await v.context.close();
} );

test( 'the exchanges read the opt-out of the state', async ( { browser } ) => {
	settings( { us_optout: 1, gpp: 1 } );
	const ping = ( page ) => page.evaluate( () => new Promise( ( r ) => window.__gpp( 'ping', r ) ) );
	const v = await visitor( browser, { region: {} } );
	await v.page.goto( data.url );
	await expect.poll( async () => ( await ping( v.page ) ).signalStatus ).toBe( 'ready' );
	let p = await ping( v.page );
	expect( [ p.gppString, p.applicableSections ] ).toEqual( [ vectors.gpp.CA.in, [ 8 ] ] );
	await v.page.evaluate( () => {
		window.heard = [];
		window.__gpp( 'addEventListener', ( e ) => window.heard.push( e.eventName + ' ' + e.pingData.signalStatus ) );
	} );
	await v.page.locator( '.lbp-optout' ).first().click();
	await optout( v.page ).locator( '[role=switch]' ).click();
	p = await ping( v.page );
	expect( p.gppString ).toBe( vectors.gpp.CA.out.replace( '.YA', '.QA' ) );
	expect( await v.page.evaluate( () => window.heard ) ).toEqual( [ 'listenerRegistered ready', 'signalStatus not ready', 'sectionChange ready', 'signalStatus ready' ] );
	const framed = await v.page.evaluate( () => new Promise( ( r ) => {
		addEventListener( 'message', ( e ) => e.data && e.data.__gppReturn && r( e.data.__gppReturn ) );
		postMessage( { __gppCall: { command: 'ping', callId: 7 } }, '*' );
	} ) );
	expect( [ framed.callId, framed.returnValue.gppString ] ).toEqual( [ 7, p.gppString ] );
	await v.context.close();

	// An answer kept by a cache was given to somebody else.
	const w = await visitor( browser, { region: { n: 'somebodyelse' } } );
	await w.page.goto( data.url );
	await expect.poll( async () => ( await ping( w.page ) ).signalStatus ).toBe( 'ready' );
	p = await ping( w.page );
	expect( [ p.gppString, p.applicableSections ] ).toEqual( [ 'DBAA', [ -1 ] ] );
	await w.context.close();
} );

test( 'every state gives the string of the reference library', async ( { browser } ) => {
	settings( { us_optout: 1, gpp: 1 } );
	for ( const gpc of [ true, false ] ) {
		const region = {};
		const v = await visitor( browser, { gpc, region } );
		for ( const state of Object.keys( vectors.gpp ) ) {
			region.region = 'US-' + state;
			await v.page.addInitScript( () => sessionStorage.removeItem( 'liberonda_privacy_region' ) );
			await v.page.goto( data.url );
			await expect.poll( () => v.page.evaluate( () => new Promise( ( r ) => window.__gpp( 'ping', ( p ) => r( 'ready' === p.signalStatus && p.gppString ) ) ) ), { message: state } ).toBe( vectors.gpp[ state ][ gpc ? 'out' : 'in' ] );
		}
		await v.context.close();
	}
} );

test( 'a purchase is told once, only to the services allowed', async ( { browser } ) => {
	settings( { conversions: [ 'google-analytics', 'google-ads', 'meta-pixel' ], google_ads_label: 'AbC-D_efG-h12' } );
	const no = await visitor( browser );
	const answer = await no.page.goto( data.thanks );
	expect( answer.headers()[ 'cache-control' ] ).toContain( 'no-cache' );
	const printed = await no.page.evaluate( () => JSON.stringify( window.liberondaPrivacyAdvertising ) );
	expect( printed ).not.toContain( 'buyer' );
	await banner( no.page, 'reject' );
	await no.page.waitForTimeout( 1500 );
	expect( await layer( no.page, 'purchase' ) ).toEqual( [] );
	expect( no.calls ).toEqual( [] );
	await no.context.close();

	const v = await visitor( browser );
	await v.page.goto( data.thanks );
	await v.page.waitForTimeout( 800 );
	expect( await layer( v.page, 'purchase' ) ).toEqual( [] );
	await banner( v.page, 'accept' );
	await expect.poll( async () => ( await layer( v.page, 'purchase' ) ).length ).toBe( 1 );
	const [ sent ] = await layer( v.page, 'purchase' );
	expect( sent[ 2 ] ).toMatchObject( { send_to: 'G-TEST123456', transaction_id: String( data.order ), value: 20 } );
	expect( sent[ 2 ].items ).toEqual( [ { item_id: String( data.product ), quantity: 2, price: 10 } ] );
	expect( ( await layer( v.page, 'conversion' ) )[ 0 ][ 2 ].send_to ).toBe( 'AW-123456789/AbC-D_efG-h12' );
	await expect.poll( () => v.calls.filter( ( c ) => 'Purchase' === c[ 1 ] ).length ).toBe( 1 );
	expect( v.calls.find( ( c ) => 'Purchase' === c[ 1 ] )[ 3 ].eventID ).toMatch( /^[0-9a-f]{32}$/ );
	await v.page.reload();
	await v.page.waitForTimeout( 1500 );
	expect( await layer( v.page, 'purchase' ) ).toEqual( [] );
	expect( v.calls.filter( ( c ) => 'Purchase' === c[ 1 ] ).length ).toBe( 1 );
	expect( v.errors ).toEqual( [] );
	await v.context.close();

	const wrong = await visitor( browser );
	await wrong.page.goto( data.thanks.replace( /key=[^&]+/, 'key=wc_order_wrong' ) );
	expect( await wrong.page.evaluate( () => window.liberondaPrivacyAdvertising ) ).toBeUndefined();
	await wrong.context.close();
} );

test( 'purposes and vendors of IAB Europe', async ( { browser } ) => {
	settings( { tcf: 1, tcf_cmp_id: 4000, tcf_confirmed: 1, tcf_vendors: [ '755', '91' ] } );
	php( `
		$w = function ( $n, $word ) { $o = array(); for ( $i = 1; $i <= $n; $i++ ) { $o[ $i ] = array( 'id' => $i, 'name' => "$word $i", 'description' => "About $word $i", 'illustrations' => array( 'For example' ) ); } return $o; };
		$v = function ( $id, $name, $p, $l ) { return array( 'id' => $id, 'name' => $name, 'purposes' => $p, 'legIntPurposes' => $l, 'specialPurposes' => array( 1 ), 'features' => array( 1 ), 'specialFeatures' => 91 === $id ? array( 1 ) : array(), 'dataDeclaration' => array( 1 ), 'dataRetention' => array( 'stdRetention' => 30 ), 'cookieMaxAgeSeconds' => 864000, 'usesCookies' => true, 'cookieRefresh' => true, 'usesNonCookieAccess' => true, 'urls' => array( array( 'langId' => 'en', 'privacy' => 'https://v.example/privacy' ) ) ); };
		$words = array( 'purposes' => $w( 11, 'Purpose' ), 'specialPurposes' => $w( 3, 'Special purpose' ), 'features' => $w( 3, 'Feature' ), 'specialFeatures' => $w( 2, 'Special feature' ), 'dataCategories' => $w( 11, 'Data' ) );
		$list = array( 'gvlSpecificationVersion' => 3, 'vendorListVersion' => 191, 'tcfPolicyVersion' => 5 ) + $words + array( 'vendors' => array( 755 => $v( 755, 'Google e2e', array( 1, 3, 4 ), array( 2, 7, 9, 10 ) ), 91 => $v( 91, 'Other e2e', array( 1, 2 ), array() ) ) );
		update_option( 'liberonda_privacy_gvl', array( 'data' => wp_json_encode( $list ), 'words' => array(), 'version' => 191, 'policy' => 5, 'fetched' => time(), 'until' => time() + DAY_IN_SECONDS ), false );
		update_option( 'liberonda_privacy_tcf_state', array( 'cmp_id' => 4000, 'cmp_name' => 'Test', 'version' => 191, 'policy' => 5, 'fetched' => time(), 'set' => Liberonda_Privacy_GVL::mark( Liberonda_Privacy_GVL::vendors( array( 755, 91 ) ) ), 'vendors' => array( 91, 755 ), 'gone' => array() ) );
		return Liberonda_Privacy_TCF::on();
	` );
	const v = await visitor( browser );
	// An advert that asks before anything else has loaded.
	await v.page.addInitScript( () => {
		window.heard = [];
		const wait = setInterval( () => {
			if ( window.__tcfapi ) {
				clearInterval( wait );
				window.__tcfapi( 'addEventListener', 2, ( t, ok ) => window.heard.push( { ok, event: t.eventStatus, string: t.tcString, vendors: t.vendor.consents, interests: t.vendor.legitimateInterests, purposes: t.purpose.consents, shown: t.vendor.disclosedVendors } ) );
			}
		}, 0 );
	} );
	const heard = () => v.page.evaluate( () => window.heard );
	const tcf = v.page.locator( 'lbp-ui .lbp-tcf[open]' );
	await v.page.goto( data.url );
	await expect( tcf ).toBeVisible();
	await v.page.waitForTimeout( 500 );
	await shot( v.page, 'tcf-first' );
	await expect( v.page.locator( 'lbp-ui .lbp-banner' ) ).toHaveCount( 0 );
	let [ first ] = await heard();
	expect( first ).toMatchObject( { ok: true, event: 'cmpuishown', vendors: {}, interests: { 755: true }, shown: { 91: true, 755: true } } );
	expect( Object.values( first.purposes ) ).not.toContain( true );
	const sizes = await tcf.locator( 'footer button' ).evaluateAll( ( all ) => all.map( ( b ) => [ b.offsetWidth, b.offsetHeight, getComputedStyle( b ).backgroundColor, getComputedStyle( b ).font ].join( ' ' ) ) );
	expect( sizes[ 0 ] ).toBe( sizes[ 1 ] );

	// The strings of the reference library.
	for ( const [ name, c ] of Object.entries( vectors.tcf ) ) {
		const i = c.input;
		expect( await v.page.evaluate( ( m ) => window.liberondaPrivacyLayer.encode( m ), { date: i.date, screen: i.screen, lang: i.language, version: i.gvl, policy: i.policy, special: i.special || [], purposes: i.purposes, purposeInterests: i.purposeLI || [], vendors: i.vendors, vendorInterests: i.vendorLI || [], disclosed: i.disclosed } ), name ).toBe( c.string );
	}

	// One by one: the vendor of the second window is allowed, Google is not.
	await tcf.locator( '.lbp-inline' ).first().click();
	await expect( tcf.locator( '#t-vendors' ) ).toBeVisible();
	expect( await tcf.locator( 'input' ).evaluateAll( ( all ) => all.filter( ( i ) => i.checked ).map( ( i ) => i.id.replace( /\d+$/, '' ) ).filter( ( id ) => ! id.endsWith( 'Interests' ) ) ) ).toEqual( [] );
	await shot( v.page, 'tcf-second' );
	await tcf.locator( '#t-purposes1' ).check( { force: true } );
	await tcf.locator( '#t-purposes2' ).check( { force: true } );
	await tcf.locator( '#t-vendors91' ).check( { force: true } );
	await tcf.locator( '#t-vendors755' ).check( { force: true } );
	await tcf.locator( '#t-vendorInterests755' ).uncheck( { force: true } );
	await tcf.locator( '#t-o-google-analytics' ).check( { force: true } );
	await tcf.locator( '[data-act=prefs_save]' ).click();
	await expect( tcf ).toHaveCount( 0 );
	let last = ( await heard() ).pop();
	expect( last ).toMatchObject( { event: 'useractioncomplete', vendors: { 91: true, 755: true }, interests: {} } );
	expect( [ last.purposes[ 1 ], last.purposes[ 2 ], last.purposes[ 3 ] ] ).toEqual( [ true, true, false ] );
	// Google also asks for purposes 3 and 4, which were refused.
	expect( [ await allowed( v.page, 'google-ads' ), await allowed( v.page, 'google-analytics' ), await allowed( v.page, 'meta-pixel' ) ] ).toEqual( [ false, true, false ] );

	await v.page.goto( data.url );
	await expect.poll( async () => ( await heard() ).map( ( h ) => h.event ) ).toEqual( [ 'tcloaded' ] );
	expect( ( await heard() )[ 0 ].string ).toBe( last.string );
	// Code of the site cannot allow a vendor behind the back of the visitor.
	await v.page.evaluate( () => window.liberondaPrivacy.set( { marketing: true }, 'custom' ) );
	expect( [ await allowed( v.page, 'google-ads' ), await allowed( v.page, 'meta-pixel' ) ] ).toEqual( [ false, true ] );

	await v.page.evaluate( () => window.liberondaPrivacy.open() );
	await expect( tcf ).toBeVisible();
	expect( ( await heard() ).pop().event ).toBe( 'cmpuishown' );
	await tcf.locator( '[data-act=banner_accept]' ).click();
	await expect.poll( () => allowed( v.page, 'google-ads' ) ).toBe( true );
	await v.page.evaluate( () => window.liberondaPrivacy.open() );
	await Promise.all( [ v.page.waitForNavigation(), tcf.locator( '[data-act=banner_reject]' ).click() ] );
	await expect.poll( async () => ( await heard() ).map( ( h ) => h.event ) ).toEqual( [ 'tcloaded' ] );
	last = ( await heard() ).pop();
	expect( [ last.vendors, last.interests, await allowed( v.page, 'google-ads' ) ] ).toEqual( [ {}, {}, false ] );
	expect( v.errors ).toEqual( [] );
	await v.context.close();

	// Without the list nobody can be asked about vendors: the ordinary notice, and Google stays refused.
	const w = await visitor( browser );
	await w.context.route( /tcf(\/|%2F)vendors/, ( route ) => route.abort() );
	await w.page.goto( data.url );
	await banner( w.page, 'accept' );
	expect( [ await allowed( w.page, 'google-ads' ), await allowed( w.page, 'google-analytics' ) ] ).toEqual( [ false, true ] );
	await w.context.close();
} );
