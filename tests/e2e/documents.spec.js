/**
 * The documents page: the owner changes any sentence from the text itself, sees
 * it at once and visitors read it. The texts of the site are put back at the end.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { randomBytes } = require( 'crypto' );
const path = require( 'path' );

const SITE = process.env.WPOG_URL || 'http://localhost:8093';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval-file', '-' ], { input: `<?php echo '@@' . wp_json_encode( ( function () { ${ code } } )() );`, stdio: [ 'pipe', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const PASSWORD = randomBytes( 12 ).toString( 'hex' );

let data;
test.beforeAll( () => {
	data = php( `
		$keep = base64_encode( serialize( get_option( 'wpog_documents', null ) ) );
		delete_option( 'wpog_documents' );
		$old = get_user_by( 'login', 'documents-e2e' );
		if ( $old ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $old->ID ); }
		$user = wp_insert_user( array( 'user_login' => 'documents-e2e', 'user_pass' => '${ PASSWORD }', 'user_email' => 'documents@e2e.test', 'role' => 'administrator' ) );
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Documents e2e', 'post_content' => '[wpog_document type="cookie"]' ) );
		return array( 'keep' => $keep, 'user' => $user, 'id' => $id, 'url' => get_permalink( $id ) );
	` );
} );
test.afterAll( () => data && php( `
	$v = unserialize( base64_decode( '${ data.keep }' ) );
	if ( null === $v ) { delete_option( 'wpog_documents' ); } else { update_option( 'wpog_documents', $v ); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( ${ data.user } );
	wp_delete_post( ${ data.id }, true );
	return true;
` ) );

test( 'every sentence can be changed, removed and put back', async ( { page, browser } ) => {
	await page.goto( `${ SITE }/wp-login.php` );
	await page.fill( '#user_login', 'documents-e2e' );
	await page.fill( '#user_pass', PASSWORD );
	await Promise.all( [ page.waitForURL( /wp-admin/ ), page.click( '#wp-submit' ) ] );
	await page.goto( `${ SITE }/wp-admin/admin.php?page=wpog-documents#cookie` );

	const paper = page.locator( '.og-d-paper' );
	const first = paper.locator( '#wpog-cookie-what ~ p [data-phrase]' ).first();
	const saved = () => Promise.all( [ page.waitForResponse( ( r ) => r.url().includes( 'cookie/texts' ) && r.ok() ), page.click( '.og-savebar .og-btn--primary' ) ] );
	const id = await first.getAttribute( 'data-phrase' );
	const ours = await first.textContent();
	const same = paper.locator( `[data-phrase="${ id }"]` );

	// From the text to its field.
	await first.click();
	const field = page.locator( '.og-d-sentence textarea' );
	await expect( field ).toBeFocused();
	await expect( same.first() ).toHaveClass( /is-open/ );
	await field.fill( 'I miei cookie su ' );
	await page.locator( '.og-d-sentence .og-label__links button', { hasText: '{site}' } ).click();
	await expect( field ).toHaveValue( 'I miei cookie su {site}' );
	await saved();
	await expect( same.first() ).toHaveText( `I miei cookie su ${ new URL( SITE ).hostname }` );

	// Visitors read it, without marks.
	const visitor = await browser.newPage();
	await visitor.goto( data.url );
	await expect( visitor.locator( '.wpog-doc' ) ).toContainText( 'I miei cookie su' );
	await expect( visitor.locator( '.wpog-doc [data-phrase], .wpog-doc [data-fact]' ) ).toHaveCount( 0 );

	// Taken away: nothing for visitors, a mark for the owner.
	await page.locator( '.og-d-sentence .og-btn--ghost' ).click();
	await saved();
	await expect( same.first() ).toHaveClass( /og-d-removed/ );
	await visitor.reload();
	await expect( visitor.locator( '.wpog-doc' ) ).not.toContainText( 'I miei cookie su' );
	await visitor.close();

	// Put back with one click.
	await page.locator( '.og-d-sentence .og-btn:not(.og-btn--ghost)' ).click();
	await saved();
	await expect( same.first() ).toHaveText( ours );

	// A field the site does not know is refused and nothing is lost.
	await field.fill( 'Ciao {pippo}' );
	await page.click( '.og-savebar .og-btn--primary' );
	await expect( page.locator( '.og-toast' ).filter( { hasText: '{pippo}' } ) ).toBeVisible();
	await expect( field ).toHaveValue( 'Ciao {pippo}' );
	await expect( same.first() ).toHaveText( ours );

	// Search opens the sections that match; the keyboard is enough to get to a sentence.
	await page.locator( '.og-savebar .og-btn--ghost' ).click();
	await page.locator( '.og-d-texts input[type="search"]' ).fill( 'browser' );
	await expect( page.locator( '.og-d-text' ).first() ).toBeVisible();
	await page.locator( '.og-d-text' ).nth( 1 ).press( 'Enter' );
	await expect( field ).toBeVisible();
	await expect( page.locator( '.og-d-texts input[type="search"]' ) ).toHaveValue( 'browser' );
} );
