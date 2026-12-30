/**
 * The scan and the trial of a first visit, in the administrator's browser.
 * Needs tests/env/setup.sh. Other sites are never contacted. What the test
 * changes on the site is put back at the end, and the small plugin it installs
 * acts only for a browser with its cookie.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const SITE = process.env.WPOG_URL || 'http://localhost:8093';
const HOST = new URL( SITE ).hostname;
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval-file', '-' ], { input: `<?php echo '@@' . wp_json_encode( ( function () { global $wpdb; ${ code } } )() );`, stdio: [ 'pipe', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const text = ( s ) => `base64_decode( '${ Buffer.from( s ).toString( 'base64' ) }' )`;
const shot = async ( page, name ) => process.env.WPOG_SHOTS && page.screenshot( { path: path.join( process.env.WPOG_SHOTS, name + '.png' ), fullPage: true } );

const OPTIONS = "array( 'wpog_services', 'wpog_custom_services', 'wpog_setup', 'wpog_scan_state', 'wpog_first_visit', 'wpog_general', 'wpog_server_cookies' )";

const PAGE = `<!-- wp:html -->
<script>
setTimeout( function () { document.cookie = '_ga=GA1.1; path=/; max-age=100'; }, 2500 );
document.cookie = 'e2e_gone=; path=/; max-age=0';
fetch( '/?wpog_e2e_ajax=1' );
</script>
<img alt="" src="https://pics.unknown.example/1.jpg">
<iframe title="Video" width="400" height="225" src="https://www.youtube.com/embed/aaaaaaaaaaa"></iframe>
<!-- /wp:html -->`;

// A window of the site over everything, the notice included.
const COVER = `<!-- wp:html --><script>setTimeout( function () { var w = document.createElement( 'dialog' ); w.style.cssText = 'width:100vw;height:100vh;max-width:none;max-height:none'; w.textContent = 'Newsletter'; document.body.append( w ); w.showModal(); }, 1000 );</script><!-- /wp:html -->`;

// Only for the browser of this test: which pages to open, a cookie that scripts
// cannot see, and a way for the server in the container to reach its own pages.
const PLUGIN = `<?php
if ( ! isset( $_COOKIE['wpog_e2e_scan'] ) && ! isset( $_GET['wpog_e2e_ajax'] ) ) { return; }
if ( isset( $_GET['wpog_e2e_ajax'] ) ) {
	add_action( 'template_redirect', function () {
		setcookie( 'e2e_hidden', '1', array( 'expires' => time() + 86400, 'path' => '/', 'httponly' => true ) );
		setcookie( 'e2e_deleted', '', 1, '/' );
		setcookie( '_ga', '1', time() + 86400, '/' );
		exit( 'ok' );
	}, 1 );
}
foreach ( array( 'wpog_scan_urls', 'wpog_first_visit_urls' ) as $f ) {
	add_filter( $f, function () { return array( home_url( '/' . $_COOKIE['wpog_e2e_scan'] . '/' ) ); } );
}
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, home_url() ) ) { return new WP_Error( 'offline', 'offline' ); }
	remove_all_filters( 'pre_http_request' );
	$args['headers']['Host'] = wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT );
	return wp_remote_get( str_replace( home_url(), 'http://127.0.0.1', $url ), $args );
}, 10, 3 );`;

let kept;

test.beforeAll( () => {
	kept = php( `
		file_put_contents( WPMU_PLUGIN_DIR . '/wpog-e2e-scan.php', ${ text( PLUGIN ) } );
		$out = array( 'stats' => $wpdb->get_results( 'SELECT * FROM ' . WPOG_Notice_Stats::table(), ARRAY_A ), 'options' => array(), 'rows' => $wpdb->get_results( 'SELECT * FROM ' . WPOG_Scanner::table(), ARRAY_A ), 'log' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpog_consent_log" ) );
		foreach ( ${ OPTIONS } as $o ) { $out['options'][ $o ] = get_option( $o, null ); }
		foreach ( array( 'busy' => ${ text( PAGE ) }, 'calm' => 'Testo', 'covered' => ${ text( COVER ) } ) as $slug => $content ) {
			kses_remove_filters();
			$out['pages'][ $slug ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "E2E $slug", 'post_name' => "e2e-scan-$slug", 'post_content' => $content ) );
		}
		WPOG_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'consent_mode_advanced' => 0 ) );
		WPOG_Services::activate( 'youtube', 'page' );
		WPOG_Settings::update( 'setup', array( 'status' => 'done' ) ); // Before the setup the overview is only an invitation.
		return $out;` );
} );

test.afterAll( () => {
	php( `
		$kept = json_decode( ${ text( JSON.stringify( kept ) ) }, true );
		@unlink( WPMU_PLUGIN_DIR . '/wpog-e2e-scan.php' );
		foreach ( $kept['pages'] as $id ) { wp_delete_post( $id, true ); }
		foreach ( $kept['options'] as $o => $v ) { null === $v ? delete_option( $o ) : update_option( $o, $v ); }
		$wpdb->query( 'DELETE FROM ' . WPOG_Notice_Stats::table() );
		foreach ( $kept['stats'] as $row ) { $wpdb->insert( WPOG_Notice_Stats::table(), $row ); }
		$wpdb->query( 'DELETE FROM ' . WPOG_Scanner::table() );
		foreach ( $kept['rows'] as $row ) { $wpdb->insert( WPOG_Scanner::table(), $row ); }
		return 1;` );
} );

async function admin( browser, page ) {
	const context = await browser.newContext( { viewport: { width: 1360, height: 900 } } );
	await context.route( ( u ) => u.hostname !== HOST, ( r ) => r.fulfill( { status: 200, contentType: 'text/plain', body: '' } ) );
	const tab = await context.newPage();
	await tab.goto( SITE + '/wp-login.php' );
	await tab.fill( '#user_login', 'admin' );
	await tab.fill( '#user_pass', 'admin' );
	await tab.click( '#wp-submit' );
	await tab.waitForURL( ( u ) => ! u.pathname.includes( 'wp-login' ) );
	const choice = encodeURIComponent( JSON.stringify( { mine: 1 } ) );
	await context.addCookies( [ { name: 'wpog_e2e_scan', value: 'e2e-scan-' + page, url: SITE }, { name: 'wpog_consent', value: choice, url: SITE }, { name: 'e2e_old', value: '1', url: SITE } ] );
	return { context, tab, choice };
}

const tryVisit = async ( tab ) => {
	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog' );
	const box = tab.locator( '#first-visit' );
	await box.getByRole( 'button' ).click();
	await expect( box.getByRole( 'button' ) ).toBeDisabled();
	await expect( box.getByRole( 'button' ) ).toBeEnabled( { timeout: 80000 } );
	await expect( box.locator( 'dl' ) ).toBeVisible( { timeout: 80000 } );
	return box;
};

test( 'a first visit shows what starts before the choice, and leaves the real choice alone', async ( { browser } ) => {
	const { context, tab, choice } = await admin( browser, 'busy' );
	const box = await tryVisit( tab );
	await shot( tab, 'first-visit-fail' );
	const r = php( 'return WPOG_First_Visit::result();' );
	const ga = r.items.find( ( i ) => i.value === '_ga' && i.when === 'first' );
	expect( ga, 'the late cookie is caught' ).toMatchObject( { level: 'fail', view: 'browser', service: 'google-analytics' } );
	expect( ga.at ).toBeGreaterThanOrEqual( 2 );
	expect( r.items.filter( ( i ) => i.value === 'pics.unknown.example' ).every( ( i ) => i.level === 'info' ) ).toBe( true );
	expect( r.items.some( ( i ) => /youtube/.test( i.value ) ), 'the video waits' ).toBe( false );
	expect( r.items.some( ( i ) => [ 'e2e_old', 'e2e_gone' ].includes( i.value ) ), 'old and deleted cookies are no evidence' ).toBe( false );
	expect( r ).toMatchObject( { state: 'fail', blind: false, browser: true, faults: [] } );
	await expect( box ).toContainText( 'Google Analytics' );
	expect( ( await context.cookies( SITE ) ).find( ( c ) => c.name === 'wpog_consent' ).value ).toBe( choice );
	expect( php( 'return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpog_consent_log" );' ), 'nothing is written in the register' ).toBe( kept.log );
	await context.close();
} );

test( 'a clean page passes, a covered notice does not', async ( { browser } ) => {
	const calm = await admin( browser, 'calm' );
	const box = await tryVisit( calm.tab );
	const r = php( 'return WPOG_First_Visit::result();' );
	expect( r.faults ).toEqual( [] );
	expect( r.items.filter( ( i ) => i.level === 'fail' ) ).toEqual( [] );
	await expect( box.locator( '.is-ok' ) ).toHaveCount( 4 );
	await shot( calm.tab, 'first-visit-ok' );
	await calm.context.close();
	const covered = await admin( browser, 'covered' );
	await tryVisit( covered.tab );
	expect( php( 'return WPOG_First_Visit::result();' ).faults.map( ( f ) => f.fault ) ).toEqual( [ 'hidden' ] );
	await covered.context.close();
} );

test( 'the scan tells who writes a cookie and sees those hidden from scripts', async ( { browser } ) => {
	const { context, tab } = await admin( browser, 'busy' );
	php( `$wpdb->query( 'DELETE FROM ' . WPOG_Scanner::table() ); return 1;` );
	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog-services#scan' );
	await tab.locator( '.og-scan .og-btn' ).click();
	await expect( tab.locator( '.og-scan.is-running' ) ).toBeVisible();
	await expect( tab.locator( '.og-scan.is-running' ) ).toBeHidden( { timeout: 60000 } );
	await expect( tab.locator( '.og-unknown' ) ).toBeVisible();
	await shot( tab, 'scan-done' );
	const found = Object.fromEntries( php( 'return WPOG_Scanner::findings();' ).map( ( f ) => [ f.value, f ] ) );
	expect( found._ga ).toMatchObject( { status: 'resolved', detail: { seconds: 100, by: 'page' } } );
	expect( found.e2e_hidden, 'HttpOnly, set in the background, and given to everybody' ).toMatchObject( { status: 'new', detail: { http_only: true, who: 'anyone' } } );
	expect( found.e2e_old.status ).toBe( 'aside' );
	expect( found.e2e_deleted ).toBeUndefined();
	expect( found[ 'pics.unknown.example' ].status ).toBe( 'new' );
	expect( php( 'return WPOG_Scanner::payload();' ).complete ).toBe( true );
	expect( ( await context.cookies( SITE ) ).some( ( c ) => c.name === 'wpog_scan_run' ), 'the mark of the scan is taken back' ).toBe( false );
	await context.close();
} );

test( 'a cookie of the server waits only when the owner asks for it, and notices shown are counted', async ( { browser } ) => {
	php( `$wpdb->query( 'DELETE FROM ' . WPOG_Notice_Stats::table() ); WPOG_Services::activate( 'google-analytics' ); return 1;` );
	const names = async () => {
		const context = await browser.newContext();
		await context.request.get( SITE + '/?wpog_e2e_ajax=1' );
		const list = ( await context.cookies() ).map( ( c ) => c.name ).sort();
		await context.close();
		return list;
	};
	expect( await names() ).toEqual( [ '_ga', 'e2e_hidden' ] );
	php( `WPOG_Settings::update( 'general', array( 'server_cookies' => 1 ) ); return 1;` );
	expect( await names() ).toEqual( [ 'e2e_hidden' ] );
	expect( php( 'return WPOG_Server_Cookies::notes();' ) ).toMatchObject( [ { name: '_ga', path: '/' } ] );

	const context = await browser.newContext();
	await context.route( ( u ) => u.hostname !== HOST, ( r ) => r.abort() );
	const page = await context.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	const beacon = () => page.waitForRequest( ( r ) => r.url().includes( '/wpog/v2/seen' ) );
	const [ first ] = await Promise.all( [ beacon(), page.goto( SITE + '/e2e-scan-calm/' ) ] );
	expect( first.postData() ).toBe( 'visit' );
	const [ next ] = await Promise.all( [ beacon(), page.evaluate( () => { location.href = '/shop/'; } ) ] );
	expect( next.postData() ).toBe( 'page' );
	await expect.poll( () => php( 'return WPOG_Notice_Stats::summary();' ) ).toMatchObject( { shown: 2, visits: 1, enough: false } );
	expect( ( await context.cookies() ).map( ( c ) => c.name ).filter( ( n ) => /wpog/.test( n ) ), 'counting stores nothing' ).toEqual( [] );
	expect( errors ).toEqual( [] );
	await context.close();
} );

test( 'settings, evidence and numbers in the panel', async ( { browser } ) => {
	php( `$wpdb->insert( WPOG_Notice_Stats::table(), array( 'day' => current_datetime()->modify( '-3 days' )->format( 'Y-m-d' ), 'event' => 'visit', 'n' => 5000 ) ); return 1;` );
	const { context, tab } = await admin( browser, 'calm' );
	const errors = [];
	tab.on( 'pageerror', ( e ) => errors.push( e.message ) );
	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog-settings#advanced' );
	await tab.locator( '.og-topic' ).last().getByRole( 'button' ).click();
	await expect( tab.locator( '.og-report' ) ).toHaveValue( /WordPress: .*tables: /s );
	await shot( tab, 'settings-advanced' );
	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog-settings#general' );
	await tab.reload();
	const roles = tab.locator( '.og-checks' );
	await roles.locator( 'input' ).first().check( { force: true } );
	await Promise.all( [ tab.waitForResponse( ( r ) => r.url().includes( '/settings/general' ) && r.ok() ), tab.click( '.og-savebar .og-btn--primary' ) ] );
	await shot( tab, 'settings-general' );
	await context.clearCookies( { name: 'wpog_consent' } );
	await tab.goto( SITE + '/e2e-scan-calm/' );
	expect( await tab.evaluate( () => window.WPOG_CONFIG.auto ), 'the role of this person does not see the notice' ).toBe( false );

	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog-records' );
	await tab.locator( '.og-page__actions .og-btn' ).click();
	await shot( tab, 'evidence' );
	const [ file ] = await Promise.all( [ tab.waitForEvent( 'download' ), tab.locator( '.og-btn--primary[href*="evidence"]' ).click() ] );
	expect( file.suggestedFilename() ).toMatch( /^consent-evidence-.*\.zip$/ );
	expect( await file.failure() ).toBe( null );
	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog' );
	await expect( tab.locator( '.og-o-answers dl' ) ).toBeVisible();
	await tab.locator( '.og-o-choices' ).scrollIntoViewIfNeeded();
	await shot( tab, 'overview' );
	await tab.setViewportSize( { width: 390, height: 844 } );
	await shot( tab, 'overview-phone' );
	// The chart is drawn again just after the window has changed.
	await expect.poll( () => tab.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'nothing sticks out on a phone' ).toBe( true );
	expect( errors ).toEqual( [] );
	await context.close();
} );

test( 'a button that is saving cannot be pressed again', async ( { browser } ) => {
	const { context, tab } = await admin( browser, 'calm' );
	let asked = 0;
	let answer;
	// Nothing reaches the site: the answer waits until the test gives it.
	await tab.route( /cross-domains/, async ( route ) => {
		if ( ! route.request().postData() ) {
			return route.continue();
		}
		asked++;
		await new Promise( ( done ) => ( answer = done ) );
		return route.fulfill( { json: { domains: [ { domain: 'one.example', active: 1 } ], snippet: '' } } );
	} );
	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog-services#sites' );
	await tab.locator( '.og-addrow input' ).fill( 'one.example' );
	const add = tab.locator( '.og-addrow button[type="submit"]' );
	await add.click();
	await expect.poll( () => asked ).toBe( 1 );
	await expect( add ).toBeDisabled();
	await expect( add ).toHaveAttribute( 'aria-busy', 'true' );
	answer();
	await expect( tab.locator( '.og-sites' ) ).toContainText( 'one.example' );
	expect( asked ).toBe( 1 );
	await context.close();
} );

test( 'a menu longer than the page scrolls alone, and a choice never moves the page', async ( { browser } ) => {
	const { context, tab } = await admin( browser, 'calm' );
	const longMenu = () => tab.evaluate( () => {
		const menu = document.getElementById( 'adminmenu' );
		for ( let i = 0; menu.offsetHeight < 1500; i++ ) {
			const item = menu.querySelector( 'li.menu-top' ).cloneNode( true );
			item.id = 'long-menu-' + i;
			menu.append( item );
		}
		// WordPress measures its menu again.
		window.dispatchEvent( new Event( 'resize' ) );
	} );
	const place = () => tab.evaluate( () => {
		const box = document.getElementById( 'wpbody' ).getBoundingClientRect();
		return { top: Math.round( box.top ), bottom: Math.round( box.bottom ), window: window.innerHeight };
	} );
	const down = async () => {
		await expect.poll( () => tab.evaluate( () => {
			window.scrollTo( 0, 1e6 );
			return window.scrollY;
		} ) ).toBeGreaterThan( 300 );
	};
	await tab.goto( SITE + '/wp-admin/admin.php?page=wpog-design' );
	await expect( tab.locator( '.og-ed' ) ).toBeVisible();
	await longMenu();
	const before = await place();
	await down();
	expect( await place(), 'the editor stays where it was' ).toEqual( before );
	await tab.evaluate( () => window.scrollTo( 0, 0 ) );
	const choice = tab.locator( '.og-ed__panel .og-choice label' ).last();
	await choice.scrollIntoViewIfNeeded();
	const y = await tab.evaluate( () => window.scrollY );
	await choice.click();
	expect( await tab.evaluate( () => window.scrollY ) ).toBe( y );
	await context.close();
} );
