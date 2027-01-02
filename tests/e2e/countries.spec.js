/**
 * Versions of a document for single countries: added and published in the panel,
 * shown to who connects from there, chosen by hand, never kept in the browser.
 * The answer about the place is replaced here: on this computer nobody knows it.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { randomBytes } = require( 'crypto' );
const path = require( 'path' );

const SITE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval-file', '-' ], { input: `<?php echo '@@' . wp_json_encode( ( function () { ${ code } } )() );`, stdio: [ 'pipe', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const PASSWORD = randomBytes( 12 ).toString( 'hex' );
const KEEP = [ 'liberonda_privacy_documents', 'liberonda_privacy_editions', 'liberonda_privacy_geo', 'liberonda_privacy_general' ];

let data;
test.beforeAll( () => {
	data = php( `
		global $wpdb;
		$keep = array();
		foreach ( ${ JSON.stringify( KEEP ).replace( /\[/, 'array(' ).replace( /\]/, ')' ) } as $o ) { $keep[ $o ] = get_option( $o, null ); }
		$old = get_user_by( 'login', 'countries-e2e' );
		if ( $old ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $old->ID ); }
		$user = wp_insert_user( array( 'user_login' => 'countries-e2e', 'user_pass' => '${ PASSWORD }', 'user_email' => 'countries@e2e.test', 'role' => 'administrator' ) );
		// What an author could write by hand: it must stay without effect.
		$bad = esc_attr( wp_json_encode( array( 'mode' => 'offer', 'where' => rest_url( 'liberonda-privacy/v1/where' ), 'now' => '', 'lang' => 'it_IT', 'own' => array( 'it_IT' ), 'found' => 'x', 'read' => 'read', 'list' => array( 'DE' => array( 'offer' => 'x', 'urls' => array( 'it_IT' => 'javascript:void(window.hit=1)' ) ) ) ) ) );
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Countries e2e', 'post_content' => wp_slash( '<!-- wp:html --><div id="bad" data-lbp-editions="' . $bad . '"><p>x</p></div><div data-lbp-editions="constructor"><p>x</p></div><!-- /wp:html --><!-- wp:liberonda-privacy/document {"type":"cookie"} /-->' ) ) );
		update_option( 'liberonda_privacy_editions', array() );
		update_option( 'liberonda_privacy_geo', array() );
		Liberonda_Privacy_Settings::update( 'general', array( 'cookie_page_id' => $id ) );
		$last = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . Liberonda_Privacy_Documents::table() );
		Liberonda_Privacy_Documents::publish( 'cookie' );
		return array( 'keep' => base64_encode( serialize( $keep ) ), 'user' => $user, 'id' => $id, 'last' => $last, 'url' => get_permalink( $id ) );
	` );
} );
test.afterAll( () => data && php( `
	global $wpdb;
	foreach ( unserialize( base64_decode( '${ data.keep }' ) ) as $o => $v ) { if ( null === $v ) { delete_option( $o ); } else { update_option( $o, $v ); } }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( ${ data.user } );
	wp_delete_post( ${ data.id }, true );
	$wpdb->query( 'DELETE FROM ' . Liberonda_Privacy_Documents::table() . ' WHERE id > ${ data.last }' );
	return true;
` ) );

const from = ( page, country, region = '' ) => page.route( /liberonda-privacy\/v1\/where/, ( route ) => route.fulfill( { json: { ...route.request().postDataJSON(), country, region, by: 'database' } } ) );

test( 'a version for a country, from the panel to the visitor', async ( { page, browser } ) => {
	const visit = async ( country, options = {} ) => {
		const context = await browser.newContext( options );
		const p = await context.newPage();
		await from( p, country );
		await p.goto( data.url );
		await p.waitForLoadState( 'networkidle' );
		return p;
	};

	// Without versions nobody asks where a visitor is.
	const plain = await browser.newPage();
	const asked = [];
	plain.on( 'request', ( r ) => r.url().includes( '/where' ) && asked.push( r.url() ) );
	await plain.goto( data.url );
	await plain.waitForLoadState( 'networkidle' );
	expect( asked ).toEqual( [] );
	await expect( plain.locator( '.lbp-doc__edition' ) ).toHaveCount( 0 );

	await page.goto( `${ SITE }/wp-login.php` );
	await page.fill( '#user_login', 'countries-e2e' );
	await page.fill( '#user_pass', PASSWORD );
	await Promise.all( [ page.waitForURL( /wp-admin/ ), page.click( '#wp-submit' ) ] );
	await page.goto( `${ SITE }/wp-admin/admin.php?page=liberonda-privacy-documents#cookie` );
	const bar = page.locator( '.lbp-ui-d-countries' );
	await bar.locator( '.lbp-ui-btn' ).first().click();
	const dialog = page.getByRole( 'dialog' );
	const germany = await page.evaluate( () => new Intl.DisplayNames( [ document.documentElement.lang ], { type: 'region' } ).of( 'DE' ) );
	await dialog.locator( 'input[type=search]' ).fill( germany );
	await dialog.getByLabel( germany, { exact: true } ).check();
	await dialog.locator( '.lbp-ui-btn--primary' ).click();
	const tab = bar.locator( '[role=group] button', { hasText: germany } );
	await expect( tab ).toHaveAttribute( 'aria-pressed', 'true' );
	await expect( tab ).toHaveClass( /is-none/ );
	await expect( page.locator( '.lbp-ui-d-paper' ) ).toContainText( '§ 25 TDDDG' );

	// Not published: a visitor from there still reads the general one.
	const early = await visit( 'DE' );
	await expect( early.locator( '.lbp-doc' ) ).not.toContainText( 'TDDDG' );

	await page.locator( '.lbp-ui-d-state .lbp-ui-btn--primary' ).click();
	await Promise.all( [ page.waitForResponse( ( r ) => r.url().includes( 'cookie/publish' ) && r.ok() ), dialog.locator( '.lbp-ui-btn--primary' ).click() ] );

	// From Germany: the version opens by itself, says so and leaves nothing in the browser.
	const german = await visit( 'DE', { locale: 'it-IT' } );
	await expect( german ).toHaveURL( /liberonda_privacy_country=de/ );
	await expect( german.locator( '.lbp-doc' ) ).toContainText( '§ 25 TDDDG' );
	await expect( german.locator( '.lbp-doc__edition p span' ) ).not.toBeEmpty();
	expect( german.url() ).not.toContain( '#' );
	expect( await german.evaluate( () => [ window.name, ...Object.keys( sessionStorage ), ...Object.keys( localStorage ) ].filter( ( k ) => /liberonda-privacy|country|DE/i.test( k ) ) ) ).toEqual( [] );

	const choice = await visit( 'DE', { locale: 'it-IT' } );
	await expect( choice.locator( '#bad' ) ).toHaveCount( 1 );
	await expect( choice.locator( '[data-lbp-editions] a[href^="javascript"]' ) ).toHaveCount( 0 );

	// A browser in German gets the text in German.
	const speaks = await visit( 'DE', { locale: 'de-DE' } );
	await expect( speaks.locator( '.lbp-doc' ) ).toHaveAttribute( 'lang', 'de' );

	// They can go back to the general one, and stay there.
	await german.locator( '.lbp-doc__edition summary' ).click();
	await german.locator( '.lbp-doc__edition li a' ).first().click();
	await german.waitForLoadState( 'networkidle' );
	await expect( german ).toHaveURL( /liberonda_privacy_country=any/ );
	await expect( german.locator( '.lbp-doc' ) ).not.toContainText( 'TDDDG' );

	// From elsewhere, and without an answer: the general one.
	for ( const country of [ 'FR', '' ] ) {
		const other = await visit( country );
		expect( other.url() ).toBe( data.url );
		await expect( other.locator( '.lbp-doc' ) ).not.toContainText( 'TDDDG' );
	}

	// An answer that a cache kept for somebody else is not believed.
	const cached = await browser.newPage();
	await cached.route( /liberonda-privacy\/v1\/where/, ( route ) => route.fulfill( { json: { n: 'somebodyelse', country: 'DE', region: '', by: 'database' } } ) );
	await cached.goto( data.url );
	await cached.waitForLoadState( 'networkidle' );
	expect( cached.url() ).toBe( data.url );

	// Only offered.
	php( `Liberonda_Privacy_Settings::update( 'geo', array( 'suggest' => 'offer' ) ); return true;` );
	const offered = await visit( 'DE' );
	expect( offered.url() ).toBe( data.url );
	await offered.locator( '.lbp-doc__offer a' ).click();
	await expect( offered.locator( '.lbp-doc' ) ).toContainText( '§ 25 TDDDG' );
} );
