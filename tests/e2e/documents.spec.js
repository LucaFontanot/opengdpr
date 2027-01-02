/**
 * The documents page: the owner changes any sentence from the text itself, sees
 * it at once and visitors read it. The texts of the site are put back at the end.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { randomBytes } = require( 'crypto' );
const path = require( 'path' );

const SITE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval-file', '-' ], { input: `<?php echo '@@' . wp_json_encode( ( function () { ${ code } } )() );`, stdio: [ 'pipe', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const PASSWORD = randomBytes( 12 ).toString( 'hex' );

let data;
test.beforeAll( () => {
	data = php( `
		$keep = base64_encode( serialize( get_option( 'liberonda_privacy_documents', null ) ) );
		delete_option( 'liberonda_privacy_documents' );
		$old = get_user_by( 'login', 'documents-e2e' );
		if ( $old ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $old->ID ); }
		$user = wp_insert_user( array( 'user_login' => 'documents-e2e', 'user_pass' => '${ PASSWORD }', 'user_email' => 'documents@e2e.test', 'role' => 'administrator' ) );
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Documents e2e', 'post_content' => '[liberonda_privacy_document type="cookie"]' ) );
		return array( 'keep' => $keep, 'user' => $user, 'id' => $id, 'url' => get_permalink( $id ) );
	` );
} );
test.afterAll( () => data && php( `
	$v = unserialize( base64_decode( '${ data.keep }' ) );
	if ( null === $v ) { delete_option( 'liberonda_privacy_documents' ); } else { update_option( 'liberonda_privacy_documents', $v ); }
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
	await page.goto( `${ SITE }/wp-admin/admin.php?page=liberonda-privacy-documents#cookie` );

	const paper = page.locator( '.lbp-ui-d-paper' );
	const first = paper.locator( '#lbp-cookie-what ~ p [data-phrase]' ).first();
	const saved = () => Promise.all( [ page.waitForResponse( ( r ) => r.url().includes( 'cookie/texts' ) && r.ok() ), page.click( '.lbp-ui-savebar .lbp-ui-btn--primary' ) ] );
	const id = await first.getAttribute( 'data-phrase' );
	const ours = await first.textContent();
	const same = paper.locator( `[data-phrase="${ id }"]` );

	// From the text to its field.
	await first.click();
	const field = page.locator( '.lbp-ui-d-sentence textarea' );
	await expect( field ).toBeFocused();
	await expect( same.first() ).toHaveClass( /is-open/ );
	await field.fill( 'I miei cookie su ' );
	await page.locator( '.lbp-ui-d-sentence .lbp-ui-label__links button', { hasText: '{site}' } ).click();
	await expect( field ).toHaveValue( 'I miei cookie su {site}' );
	await saved();
	await expect( same.first() ).toHaveText( `I miei cookie su ${ new URL( SITE ).hostname }` );

	// Visitors read it, without marks.
	const visitor = await browser.newPage();
	await visitor.goto( data.url );
	await expect( visitor.locator( '.lbp-doc' ) ).toContainText( 'I miei cookie su' );
	await expect( visitor.locator( '.lbp-doc [data-phrase], .lbp-doc [data-fact]' ) ).toHaveCount( 0 );

	// Taken away: nothing for visitors, a mark for the owner.
	await page.locator( '.lbp-ui-d-sentence .lbp-ui-btn--ghost' ).click();
	await saved();
	await expect( same.first() ).toHaveClass( /lbp-ui-d-removed/ );
	await visitor.reload();
	await expect( visitor.locator( '.lbp-doc' ) ).not.toContainText( 'I miei cookie su' );
	await visitor.close();

	// Put back with one click.
	await page.locator( '.lbp-ui-d-sentence .lbp-ui-btn:not(.lbp-ui-btn--ghost)' ).click();
	await saved();
	await expect( same.first() ).toHaveText( ours );

	// A field the site does not know is refused and nothing is lost.
	await field.fill( 'Ciao {pippo}' );
	await page.click( '.lbp-ui-savebar .lbp-ui-btn--primary' );
	await expect( page.locator( '.lbp-ui-toast' ).filter( { hasText: '{pippo}' } ) ).toBeVisible();
	await expect( field ).toHaveValue( 'Ciao {pippo}' );
	await expect( same.first() ).toHaveText( ours );

	// Search opens the sections that match; the keyboard is enough to get to a sentence.
	await page.locator( '.lbp-ui-savebar .lbp-ui-btn--ghost' ).click();
	await page.locator( '.lbp-ui-d-texts input[type="search"]' ).fill( 'browser' );
	await expect( page.locator( '.lbp-ui-d-text' ).first() ).toBeVisible();
	await page.locator( '.lbp-ui-d-text' ).nth( 1 ).press( 'Enter' );
	await expect( field ).toBeVisible();
	await expect( page.locator( '.lbp-ui-d-texts input[type="search"]' ) ).toHaveValue( 'browser' );
} );
