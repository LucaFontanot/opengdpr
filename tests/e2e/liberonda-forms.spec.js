/**
 * Liberonda Forms beyond the common tests of forms.spec.js: no JavaScript, two copies
 * of a form, pages, languages, pages from a cache, messages accepted later.
 * Needs tests/env/setup.sh with LIBERONDA_PRIVACY_LIBERONDA_FORMS and seed.sh. LIBERONDA_PRIVACY_SHOTS=<folder> saves screenshots.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const URL = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => {
	const out = execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval', `echo '@@' . wp_json_encode( ( function () { global $wpdb; ${ code } } )() );` ], { stdio: [ 'ignore', 'pipe', 'ignore' ] } );
	return JSON.parse( out.toString().split( '@@' ).pop() );
};
const shot = async ( page, name ) => {
	if ( process.env.LIBERONDA_PRIVACY_SHOTS ) {
		// The theme fades from one page to the next.
		await page.waitForTimeout( 1000 );
		await page.screenshot( { path: path.join( process.env.LIBERONDA_PRIVACY_SHOTS, 'liberonda-forms-' + name + '.png' ), fullPage: true, style: '#lbp-banner, .lbp-banner, [id^="liberonda-privacy"][role="dialog"] { display: none !important; }' } );
	}
};
const proofs = ( email ) => php( `$out = array(); foreach ( Liberonda_Privacy_Records::for_subject( '${ email }' ) as $r ) { $out[ $r['item'] ] = array( $r['action'], $r['text'], (bool) $r['given_at'], (string) $r['ip'] ); } return (object) $out;` );
const address = ( name ) => `of.${ name }.${ Date.now() }@example.com`;

const HELPER = 'lbp-e2e-liberonda-forms.php';
const MESSAGE = 'Spunta la casella sulla privacy.';
let site;
test.use( { locale: 'it-IT', viewport: { width: 900, height: 900 } } );

test.beforeAll( () => {
	site = php( `
		if ( ! class_exists( 'Liberonda\\Forms\\Api\\Forms' ) || ! Liberonda_Privacy_Integrations::get( 'liberonda-forms' ) ) { return null; }
		$make = function ( $title, $middle = array() ) {
			$form = \\Liberonda\\Forms\\Api\\Forms::create( array( 'title' => $title, 'language' => 'it_IT', 'languages' => array( 'it_IT', 'en_US' ), 'fields' => array_merge( array( array( 'key' => 'nome', 'type' => 'text', 'label' => 'Nome', 'required' => true ) ), $middle, array( array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true ) ) ) ) );
			\\Liberonda\\Forms\\Api\\Forms::publish( $form['id'] );
			return $form['id'];
		};
		$page = function ( $slug, $content ) {
			return wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'e2e-of-' . $slug, 'post_title' => 'E2E ' . $slug, 'post_content' => $content ) );
		};
		$one   = $make( 'E2E uno' );
		$steps = $make( 'E2E pagine', array( array( 'key' => 'due', 'type' => 'page', 'label' => 'Seconda' ) ) );
		$own   = $make( 'E2E doppio', array( array( 'key' => 'letta', 'type' => 'privacy', 'label' => 'Ho letto l’informativa del modulo.' ) ) );
		$items = array(
			Liberonda_Privacy_Consents::sanitize( array( 'id' => 'of_privacy', 'title' => 'E2E privacy', 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'checkbox', 'required' => true, 'locations' => array( 'liberonda-forms:*' ), 'label' => array( 'it_IT' => 'Ho letto l’[informativa privacy](privacy).', 'en_US' => 'I have read the [privacy policy](privacy).' ), 'error' => array( 'it_IT' => '${ MESSAGE }', 'en_US' => 'Tick the box about privacy.' ) ) ),
			Liberonda_Privacy_Consents::sanitize( array( 'id' => 'of_news', 'title' => 'E2E news', 'kind' => 'consent', 'purpose' => 'marketing', 'locations' => array( 'liberonda-forms:*' ), 'label' => array( 'it_IT' => 'Voglio ricevere novità via email.', 'en_US' => 'I want news by email.' ) ) ),
		);
		wp_mkdir_p( WPMU_PLUGIN_DIR );
		// Only requests with our cookie see the boxes. The cookie also chooses the language and the quarantine.
		file_put_contents( WPMU_PLUGIN_DIR . '/${ HELPER }', '<?php if ( isset( $_COOKIE["liberonda_privacy_e2e_of"] ) ) {
			add_filter( "pre_option_liberonda_privacy_consents", function () { return json_decode( base64_decode( "' . base64_encode( wp_json_encode( $items ) ) . '" ), true ); } );
			add_filter( "liberonda_forms_spam_reasons", function () { return isset( $_COOKIE["liberonda_privacy_e2e_wait"] ) ? array( array( "code" => "test", "points" => 100, "text" => "Test" ) ) : array(); } );
			if ( isset( $_COOKIE["liberonda_privacy_e2e_en"] ) && ! is_admin() ) { add_filter( "locale", function () { return "en_US"; } ); }
		}' );
		return array(
			'forms' => array( $one, $steps, $own ),
			'pages' => array( $page( 'due-copie', str_repeat( '[liberonda-forms id="' . $one . '"]' . "\\n\\n", 2 ) ), $page( 'pagine', '[liberonda-forms id="' . $steps . '"]' ), $page( 'doppio', '[liberonda-forms id="' . $own . '"]' ) ),
			'one'   => $one,
			'own'   => $own,
		);` );
} );

test.beforeEach( async ( { context } ) => {
	test.skip( ! site, 'Liberonda Forms is not active on this site' );
	await context.addCookies( [ { name: 'liberonda_privacy_e2e_of', value: '1', url: URL } ] );
	await context.route( /public\/consent(\.min)?\.js/, ( r ) => r.abort() );
} );

test.afterAll( () => {
	if ( site ) {
		php( `foreach ( array( ${ site.pages } ) as $id ) { wp_delete_post( $id, true ); } foreach ( array( ${ site.forms } ) as $id ) { \\Liberonda\\Forms\\Forms::delete( $id ); } return unlink( WPMU_PLUGIN_DIR . '/${ HELPER }' );` );
	}
} );

const fill = async ( form, email ) => {
	await form.locator( '[name="opf[nome]"]' ).fill( 'Anna' );
	await form.locator( '[name="opf[email]"]' ).fill( email );
};
const box = ( form, id ) => form.locator( `[data-lbp-item="${ id }"] .lbp-consent__input` );
const send = ( form ) => form.locator( '.lbf-submit' ).click();

for ( const js of [ true, false ] ) {
	const mode = js ? 'with the script' : 'without JavaScript';

	test.describe( mode, () => {
		test.use( { javaScriptEnabled: js } );

		test( `second copy on the page, ${ mode }: refused beside its own box, then recorded`, async ( { page } ) => {
			const to = address( 'due' );
			await page.goto( URL + '/e2e-of-due-copie/' );
			const first = page.locator( 'form.lbf-form' ).nth( 0 );
			const second = page.locator( 'form.lbf-form' ).nth( 1 );
			await fill( second, to );
			await box( second, 'of_news' ).check();
			// The page does not stop it: the answer is the server's.
			await page.locator( '.lbp-consent__input, [name="opf[nome]"], [name="opf[email]"]' ).evaluateAll( ( all ) => all.forEach( ( e ) => ( e.required = false ) ) );
			await page.route( /public\/forms(\.min)?\.js/, ( r ) => r.abort() );
			await send( second );
			const said = second.locator( '.lbf-extra-error' );
			await expect( said ).toHaveText( MESSAGE );
			await expect( first.locator( '.lbf-extra-error' ) ).toHaveCount( 0 );
			// Said once beside the box and once in the summary, which leads to it.
			await expect( second.getByText( MESSAGE ).locator( 'visible=true' ) ).toHaveCount( 2 );
			await expect( box( second, 'of_privacy' ) ).toHaveAttribute( 'aria-invalid', 'true' );
			await expect( second.locator( '.lbf-summary-errors a' ) ).toHaveAttribute( 'href', '#' + await box( second, 'of_privacy' ).getAttribute( 'id' ) );
			// Every id that is named exists, once.
			for ( const name of ( await box( second, 'of_privacy' ).getAttribute( 'aria-describedby' ) ).trim().split( /\s+/ ) ) {
				await expect( page.locator( `[id="${ name }"]` ) ).toHaveCount( 1 );
			}
			await shot( page, `copy-refused-${ js ? 'js' : 'nojs' }` );
			await expect( box( second, 'of_news' ) ).toBeChecked();
			await expect( box( first, 'of_news' ) ).not.toBeChecked();
			expect( proofs( to ) ).toEqual( {} );
			await box( second, 'of_privacy' ).check();
			await send( second );
			await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
			await shot( page, `copy-done-${ js ? 'js' : 'nojs' }` );
			expect( proofs( to ) ).toEqual( {
				of_privacy: [ 'given', expect.stringContaining( 'Ho letto l’informativa privacy' ), false, expect.any( String ) ],
				of_news: [ 'given', 'Voglio ricevere novità via email.', false, expect.any( String ) ],
			} );
		} );

		test( `in English, ${ mode }`, async ( { page, context } ) => {
			await context.addCookies( [ { name: 'liberonda_privacy_e2e_en', value: '1', url: URL } ] );
			const to = address( 'en' );
			await page.goto( URL + '/e2e-of-due-copie/' );
			const form = page.locator( 'form.lbf-form' ).first();
			if ( js ) {
				// The answer of the server comes in the language of the form, not of the request.
				await context.clearCookies( { name: 'liberonda_privacy_e2e_en' } );
			}
			await fill( form, to );
			await page.locator( '.lbp-consent__input' ).evaluateAll( ( all ) => all.forEach( ( e ) => ( e.required = false ) ) );
			await send( form );
			await expect( form.getByText( 'Tick the box about privacy.' ).locator( 'visible=true' ).first() ).toBeVisible();
			await box( form, 'of_privacy' ).check();
			await send( form );
			await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
			expect( proofs( to ).of_privacy[ 1 ] ).toContain( 'I have read the privacy policy' );
		} );

		test( `several pages, ${ mode }: the boxes are with the button`, async ( { page } ) => {
			const to = address( 'pagine' );
			await page.goto( URL + '/e2e-of-pagine/' );
			const form = page.locator( 'form.lbf-form' );
			if ( js ) {
				await form.locator( '[name="opf[nome]"]' ).fill( 'Anna' );
				await expect( form.locator( '.lbp-consents' ) ).toBeHidden();
				await shot( page, 'pages-first' );
				await form.locator( '[data-lbf-next]' ).click();
				await form.locator( '[name="opf[email]"]' ).fill( to );
			} else {
				await fill( form, to );
			}
			await expect( form.locator( '.lbp-consents' ) ).toBeVisible();
			await shot( page, `pages-last-${ js ? 'js' : 'nojs' }` );
			await box( form, 'of_privacy' ).check();
			await send( form );
			await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
			expect( proofs( to ).of_privacy[ 0 ] ).toBe( 'given' );
		} );

		test( `accepted later, ${ mode }`, async ( { page, context } ) => {
			await context.addCookies( [ { name: 'liberonda_privacy_e2e_wait', value: '1', url: URL } ] );
			const to = address( 'attesa' );
			await page.goto( URL + '/e2e-of-due-copie/' );
			const form = page.locator( 'form.lbf-form' ).first();
			await fill( form, to );
			await box( form, 'of_privacy' ).check();
			await box( form, 'of_news' ).check();
			await send( form );
			await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
			expect( proofs( to ) ).toEqual( {} );
			// Two hours later, by the staff. The boxes of this test do not even exist for that request.
			php( `
				$id   = \\Liberonda\\Forms\\Entries::query( array( 'form' => ${ site.one }, 'status' => 'quarantine', 'per_page' => 1 ) )['items'][0]['id'];
				$meta = \\Liberonda\\Forms\\Extras::read( $id );
				$meta['liberonda-privacy']['given_at'] = gmdate( 'Y-m-d H:i:s', time() - 7200 );
				$wpdb->update( \\Liberonda\\Forms\\Install::table( 'notes' ), array( 'text' => wp_json_encode( $meta ) ), array( 'entry_id' => $id, 'kind' => 'meta' ) );
				return \\Liberonda\\Forms\\Entries::release( $id );` );
			expect( proofs( to ) ).toEqual( {
				of_privacy: [ 'given', expect.stringContaining( 'Ho letto l’informativa privacy' ), true, '' ],
				of_news: [ 'given', 'Voglio ricevere novità via email.', true, '' ],
			} );
		} );
	} );
}

test( 'a page from a cache, with a box changed since', async ( { page } ) => {
	const to = address( 'cache' );
	await page.goto( URL + '/e2e-of-due-copie/' );
	const form = page.locator( 'form.lbf-form' ).first();
	await fill( form, to );
	// What an old copy has: a text that does not exist any more and a box less.
	await form.locator( '.lbp-consents' ).evaluate( ( all ) => {
		all.querySelector( '[data-lbp-item="of_news"]' ).remove();
		all.querySelector( '.lbp-consents__seen[value^="of_news"]' )?.remove();
		all.querySelectorAll( '.lbp-consents__seen' ).forEach( ( e ) => ( e.value = e.value.split( /[\s,;]+/ ).filter( ( v ) => ! v.startsWith( 'of_news' ) ).join( ' ' ) ) );
	} );
	await box( form, 'of_privacy' ).check();
	await send( form );
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	expect( Object.keys( proofs( to ) ) ).toEqual( [ 'of_privacy' ] );
} );

test( 'a form with a privacy field of its own: both recorded once, and the owner is told', async ( { page, context } ) => {
	const to = address( 'doppio' );
	await page.goto( URL + '/e2e-of-doppio/' );
	const form = page.locator( 'form.lbf-form' );
	await fill( form, to );
	await form.locator( '[name="opf[letta]"]' ).check();
	await box( form, 'of_privacy' ).check();
	await shot( page, 'twice' );
	await send( form );
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	const all = php( `return array_count_values( wp_list_pluck( Liberonda_Privacy_Records::for_subject( '${ to }' ), 'item' ) );` );
	expect( all ).toEqual( { of_privacy: 1, of_news: 1, [ `liberonda_forms_${ site.own }_letta` ]: 1 } );

	await page.goto( URL + '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'admin' );
	await page.click( '#wp-submit' );
	await page.goto( URL + '/wp-admin/admin.php?page=liberonda-privacy-consents' );
	await page.getByRole( 'button', { name: 'E2E privacy' } ).first().click( { timeout: 30000 } );
	const note = page.locator( '.lbp-ui-place', { hasText: 'Liberonda Forms' } ).getByText( '“E2E doppio”' );
	await note.scrollIntoViewIfNeeded();
	await expect( note ).toBeVisible();
	await shot( page, 'admin-note' );

	// And in the editor of the form.
	await page.goto( URL + `/wp-admin/admin.php?page=liberonda-forms&form=${ site.own }` );
	await page.locator( '.of-issues__head' ).click( { timeout: 30000 } );
	await expect( page.locator( '.of-issues li', { hasText: 'Liberonda Privacy' } ).getByText( '“E2E privacy”' ).first() ).toBeVisible();
	await shot( page, 'editor-note' );
} );
