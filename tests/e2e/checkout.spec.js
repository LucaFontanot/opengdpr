/**
 * Real purchases with both checkouts. Needs tests/env/setup.sh and seed.sh.
 * LIBERONDA_PRIVACY_SHOTS=<folder> saves screenshots. For a second site set LIBERONDA_PRIVACY_URL and
 * COMPOSE_PROJECT_NAME.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const URL = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const MAIL = process.env.LIBERONDA_PRIVACY_MAIL || 'http://localhost:8095';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => {
	const out = execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval', `echo '@@' . wp_json_encode( ( function () { ${ code } } )() );` ], { stdio: [ 'ignore', 'pipe', 'ignore' ] } );
	return JSON.parse( out.toString().split( '@@' ).pop() );
};
const shot = ( page, name ) => process.env.LIBERONDA_PRIVACY_SHOTS && page.screenshot( { path: path.join( process.env.LIBERONDA_PRIVACY_SHOTS, name + '.png' ), fullPage: true } );
const mail = ( name ) => `${ name }.${ Date.now() }@example.test`;
const orderId = ( page ) => Number( page.url().match( /order-received\/(\d+)/ )[ 1 ] );
const records = ( id ) => php( `return array_column( Liberonda_Privacy_Records::for_order( ${ id } ), null, 'item' );` );
const byEmail = ( email ) => php( `return array_column( Liberonda_Privacy_Records::for_subject( '${ email }' ), 'action', 'item' );` );

// Shows the test items only to this browser, so the site's own list stays as it is.
const HELPER = 'lbp-e2e-checkout.php';
let ids;

test.use( { locale: 'it-IT', viewport: { width: 1280, height: 1000 } } );

test.beforeAll( () => {
	ids = php( `
		$items = array();
		foreach ( array( 'terms_shop', 'digital_content_waiver', 'age_shop', 'privacy_shop', 'marketing_shop', 'privacy_register' ) as $id ) {
			$items[ $id ] = Liberonda_Privacy_Presets::get( $id );
		}
		// Different per country, to see the list follow the address.
		$items['age_shop']['conditions']['countries'] = array( 'FR' );
		$items['privacy_shop']['link_mode'] = 'modal';
		$items['minors'] = array_merge( Liberonda_Privacy_Presets::get( 'minors' ), array( 'locations' => array( 'woocommerce_register' ) ) );
		$items['marketing_register'] = array_merge( $items['marketing_shop'], array( 'id' => 'marketing_register', 'locations' => array( 'woocommerce_register' ) ) );
		wp_mkdir_p( WPMU_PLUGIN_DIR );
		file_put_contents( WPMU_PLUGIN_DIR . '/${ HELPER }', '<?php
			function liberonda_privacy_e2e_checkout() {
				foreach ( array( "liberonda_privacy_consents", "liberonda_privacy_consents_history" ) as $name ) {
					add_filter( "pre_option_$name", function () use ( $name ) { return get_option( "e2e_$name", array() ); } );
					add_filter( "pre_update_option_$name", function ( $new, $old ) use ( $name ) { update_option( "e2e_$name", $new, false ); return $old; }, 10, 2 );
				}
			}
			if ( isset( $_COOKIE["liberonda_privacy_e2e_checkout"] ) ) { liberonda_privacy_e2e_checkout(); }' );
		require WPMU_PLUGIN_DIR . '/${ HELPER }';
		liberonda_privacy_e2e_checkout();
		Liberonda_Privacy_Consents::save_all( $items );
		return array(
			'cup'     => wc_get_product_id_by_sku( 'demo-tazza' ),
			'pdf'     => wc_get_product_id_by_sku( 'demo-ricettario' ),
			'terms'   => Liberonda_Privacy_Settings::page_url( 'terms' ),
			'privacy' => Liberonda_Privacy_Settings::page_url( 'privacy' ),
			'block'   => get_permalink( get_option( 'woocommerce_checkout_page_id' ) ),
			'classic' => get_permalink( get_page_by_path( 'cassa-classica' ) ),
			'account' => wc_get_page_permalink( 'myaccount' ),
		);` );
} );

test.afterAll( () => {
	php( `delete_option( 'e2e_liberonda_privacy_consents' ); delete_option( 'e2e_liberonda_privacy_consents_history' ); return unlink( WPMU_PLUGIN_DIR . '/${ HELPER }' );` );
} );

test.beforeEach( async ( { context, page } ) => {
	await context.addCookies( [ { name: 'liberonda_privacy_e2e_checkout', value: '1', url: URL } ] );
	await page.addLocatorHandler( page.getByRole( 'button', { name: 'Rifiuta tutti' } ), ( button ) => button.click() );
} );

/** The owner edits texts: { id: Italian text }. With forget, earlier texts are gone too. */
const edit = ( texts, forget = false ) => php( `
	liberonda_privacy_e2e_checkout();
	$items = Liberonda_Privacy_Consents::all();
	foreach ( $items as &$item ) {
		$new = json_decode( base64_decode( '${ Buffer.from( JSON.stringify( texts ) ).toString( 'base64' ) }' ), true );
		if ( isset( $new[ $item['id'] ] ) ) { $item['label']['it_IT'] = $new[ $item['id'] ]; }
	}
	unset( $item );
	Liberonda_Privacy_Consents::save_all( $items );
	if ( ${ forget } ) { update_option( 'liberonda_privacy_consents_history', array( 'none' => array() ) ); }
	return true;` );
const TERMS = 'Ho letto e accetto le [condizioni generali di vendita](terms).';
const CHANGED = 'Il testo di una casella che hai spuntato è cambiato.';

async function login( page ) {
	await page.goto( URL + '/wp-login.php' );
	await page.fill( '#user_login', 'cliente' );
	await page.fill( '#user_pass', 'cliente' );
	await page.click( '#wp-submit' );
	await page.waitForURL( ( u ) => ! u.pathname.includes( 'wp-login' ) );
}

async function add( page, id ) {
	// Not on the home page: Ultimate Member sends logged-in people away from it.
	await page.goto( `${ ids.classic }?add-to-cart=${ id }` );
}

async function fillBlock( page, email, prefix = 'shipping' ) {
	if ( email ) {
		await page.locator( '#email' ).fill( email );
	}
	for ( const [ key, value ] of Object.entries( { first_name: 'Anna', last_name: 'Rossi', address_1: 'Via Prova 2', postcode: '34121', city: 'Trieste' } ) ) {
		await page.locator( `#${ prefix }-${ key }` ).fill( value );
	}
	await page.locator( `#${ prefix }-city` ).blur();
	// WooCommerce sends the address a moment later; older versions lose a click made meanwhile.
	await page.waitForTimeout( 1500 );
	await page.waitForLoadState( 'networkidle' );
}

async function fillClassic( page, email ) {
	for ( const [ key, value ] of Object.entries( { first_name: 'Anna', last_name: 'Rossi', address_1: 'Via Prova 2', postcode: '34121', city: 'Trieste', phone: '040123456', email } ) ) {
		await page.locator( `#billing_${ key }` ).fill( value );
	}
}

/** A list in new versions of WooCommerce, a text field with suggestions in old ones. */
async function choose( page, id, code, name ) {
	const field = page.locator( id );
	if ( 'SELECT' === await field.evaluate( ( e ) => e.tagName ) ) {
		await field.selectOption( code );
		return;
	}
	await field.locator( 'input' ).fill( name );
	await page.getByRole( 'option', { name, exact: true } ).click();
}

const place = async ( page ) => {
	// The page moves when an error goes away, and a click made then does not arrive.
	await page.waitForTimeout( 700 );
	await page.locator( '.wc-block-components-checkout-place-order-button' ).click();
};
const received = ( page ) => page.waitForURL( /order-received/, { timeout: 30000 } );

test( 'block checkout, guest', async ( { page } ) => {
	const problems = [];
	page.on( 'pageerror', ( e ) => problems.push( e.message ) );
	await add( page, ids.cup );
	await page.goto( ids.block );
	const list = page.locator( '.lbp-checkout-consents' );
	await expect( list ).toBeVisible();

	// Only the words of the link are a link, with nothing left over from its address.
	const terms = list.getByRole( 'link', { name: 'condizioni generali di vendita', exact: true } );
	await expect( terms ).toHaveAttribute( 'href', ids.terms );
	await expect( list.getByRole( 'link', { name: 'informativa privacy', exact: true } ) ).toHaveAttribute( 'href', ids.privacy );
	await expect( list ).not.toContainText( 'http' );
	await expect( page.locator( '.wc-block-checkout__terms' ) ).toHaveCount( 0 );
	await expect( list.locator( ':checked' ) ).toHaveCount( 0 );
	await expect( page.locator( '#lbp-consent-digital_content_waiver' ) ).toHaveCount( 0 );

	const [ tab ] = await Promise.all( [ page.waitForEvent( 'popup' ), terms.click() ] );
	expect( tab.url() ).toBe( ids.terms );
	await tab.close();
	await expect( page.locator( '#lbp-consent-terms_shop' ) ).not.toBeChecked();

	await list.getByRole( 'link', { name: 'informativa privacy', exact: true } ).click();
	const doc = page.locator( 'dialog.lbp-doc' );
	await expect( doc.locator( '.lbp-doc__body' ) ).toContainText( 'informativa privacy' );
	await doc.locator( '.lbp-doc__close' ).click();
	await expect( doc ).toHaveCount( 0 );

	const email = mail( 'blocco' );
	await fillBlock( page, email );
	await place( page );
	const error = list.getByText( 'Per completare l’ordine accetta le condizioni generali di vendita.' );
	await expect( error ).toBeVisible();
	await shot( page, 'block-error' );
	await page.locator( '#lbp-consent-terms_shop' ).check();
	await expect( error ).toHaveCount( 0 );
	await shot( page, 'block-ready' );
	await place( page );
	await received( page );

	const rows = records( orderId( page ) );
	expect( Object.fromEntries( Object.entries( rows ).map( ( [ k, r ] ) => [ k, r.action ] ) ) ).toEqual( { terms_shop: 'given', privacy_shop: 'shown', marketing_shop: 'refused' } );
	expect( rows.terms_shop.text ).toBe( `Ho letto e accetto le condizioni generali di vendita (${ ids.terms }).` );
	expect( rows.terms_shop.locale ).toBe( 'it_IT' );
	expect( problems ).toEqual( [] );
} );

test( 'block checkout follows the address, creates an account, digital product', async ( { page } ) => {
	await add( page, ids.pdf );
	await page.goto( ids.block );
	await expect( page.locator( '#lbp-consent-digital_content_waiver' ) ).toBeVisible();
	await expect( page.locator( '#lbp-consent-age_shop' ) ).toHaveCount( 0 );
	await page.locator( '#lbp-consent-terms_shop' ).check();

	const email = mail( 'conto' );
	await fillBlock( page, email, 'billing' );
	await choose( page, '#billing-country', 'FR', 'Francia' );
	await expect( page.locator( '#lbp-consent-age_shop' ) ).toBeVisible();
	await expect( page.locator( '#lbp-consent-terms_shop' ) ).toBeChecked();
	await choose( page, '#billing-country', 'IT', 'Italia' );
	await expect( page.locator( '#lbp-consent-age_shop' ) ).toHaveCount( 0 );
	await choose( page, '#billing-state', 'TS', 'Trieste' );
	await fillBlock( page, email, 'billing' );

	await expect( page.locator( '#lbp-consent-minors' ) ).toHaveCount( 0 );
	await page.getByLabel( /Crea un account|Create an account/ ).check();
	await expect( page.locator( '#lbp-consent-minors' ) ).toBeVisible();
	// Old versions send a link by e-mail instead of asking for a password.
	const password = page.locator( '.wc-block-components-address-form__password input, #create-password, input[type="password"]' ).first();
	if ( await password.count() ) {
		await password.fill( 'Una-frase-lunga-2026!' );
	}
	await page.locator( '#lbp-consent-minors' ).check();
	await page.locator( '#lbp-consent-digital_content_waiver' ).check();
	await page.locator( '#lbp-consent-marketing_shop' ).check();
	await shot( page, 'block-account' );
	await place( page );
	await received( page );

	expect( byEmail( email ) ).toEqual( { terms_shop: 'given', digital_content_waiver: 'given', privacy_shop: 'shown', marketing_shop: 'given', privacy_register: 'shown', minors: 'given', marketing_register: 'refused' } );
	expect( Number( records( orderId( page ) ).terms_shop.user_id ) ).toBeGreaterThan( 0 );
} );

test( 'block checkout, customer', async ( { page } ) => {
	await login( page );
	await add( page, ids.cup );
	await page.goto( ids.block );
	await expect( page.locator( '#lbp-consent-terms_shop' ) ).toBeVisible();
	if ( await page.locator( '#shipping-first_name' ).isVisible() ) {
		await fillBlock( page );
	}
	await page.locator( '#lbp-consent-terms_shop' ).check();
	await place( page );
	await received( page );
	expect( records( orderId( page ) ).terms_shop.action ).toBe( 'given' );
} );

test( 'an order sent without the boxes is refused', async ( { page } ) => {
	await add( page, ids.cup );
	const send = ( extensions ) => page.evaluate( async ( ext ) => {
		const cart = await fetch( '/wp-json/wc/store/v1/cart' );
		const address = { first_name: 'A', last_name: 'B', address_1: 'Via 1', city: 'Trieste', state: 'TS', postcode: '34121', country: 'IT', email: 'express@example.test' };
		const r = await fetch( '/wp-json/wc/store/v1/checkout', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', Nonce: cart.headers.get( 'Nonce' ) },
			body: JSON.stringify( { billing_address: address, shipping_address: address, payment_method: 'cod', ...( ext ? { extensions: ext } : {} ) } ),
		} );
		const body = await r.json();
		return { status: r.status, code: body.code, message: body.message };
	}, extensions );
	expect( await send() ).toEqual( { status: 400, code: 'liberonda_privacy_consent_required', message: 'Prima di pagare serve la tua conferma: vai alla pagina di pagamento e spunta le caselle obbligatorie.' } );
	expect( ( await send( { other: { x: 1 } } ) ).code ).toBe( 'liberonda_privacy_consent_required' );
	const seen = php( `liberonda_privacy_e2e_checkout(); switch_to_locale( 'it_IT' ); return array( 'terms_shop' => Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 'terms_shop' ) ) );` );
	const answer = ( ticked, texts ) => send( { 'liberonda-privacy': { consents: { terms_shop: ticked }, ...( texts ? { seen: texts } : {} ) } } );
	expect( ( await answer( false, seen ) ).message ).toContain( 'Per completare l’ordine' );
	expect( ( await answer( true ) ).message ).toContain( CHANGED );
	expect( ( await answer( true, { terms_shop: '1.it_IT.0123456789abcdef' } ) ).message ).toContain( CHANGED );
	expect( ( await answer( true, seen ) ).status ).toBe( 200 );
} );

test( 'classic checkout, guest', async ( { page } ) => {
	await add( page, ids.cup );
	await page.goto( ids.classic );
	const list = page.locator( '#payment .lbp-consents' );
	await expect( list ).toHaveCount( 1 );
	await expect( list.getByRole( 'link', { name: 'condizioni generali di vendita', exact: true } ) ).toHaveAttribute( 'href', ids.terms );
	await expect( page.locator( '#terms, .woocommerce-privacy-policy-text' ) ).toHaveCount( 0 );
	await expect( page.locator( '.lbp-create-account' ) ).toBeHidden();

	await page.waitForLoadState( 'networkidle' );
	const email = mail( 'classico' );
	await fillClassic( page, email );
	await page.waitForLoadState( 'networkidle' );
	await page.locator( '#place_order' ).click();
	const message = 'Per completare l’ordine accetta le condizioni generali di vendita.';
	await expect( page.locator( '.woocommerce-NoticeGroup-checkout' ) ).toContainText( message );
	await expect( list.getByText( message ) ).toBeVisible();
	await shot( page, 'classic-error' );

	// The tick survives WooCommerce redrawing the payment area.
	await page.locator( '#lbp-consent-terms_shop' ).check();
	await page.locator( '#lbp-consent-marketing_shop' ).check();
	const country = ( code ) => Promise.all( [
		page.waitForResponse( ( r ) => r.url().includes( 'update_order_review' ) ),
		page.locator( '#billing_country' ).selectOption( code, { force: true } ),
	] );
	await country( 'FR' );
	await expect( page.locator( '#lbp-consent-age_shop' ) ).toBeVisible();
	await expect( page.locator( '#lbp-consent-terms_shop' ) ).toBeChecked();
	await country( 'IT' );
	await expect( page.locator( '#lbp-consent-age_shop' ) ).toHaveCount( 0 );
	await expect( page.locator( '#lbp-consent-marketing_shop' ) ).toBeChecked();
	await page.locator( '#billing_state' ).selectOption( 'TS', { force: true } );
	await fillClassic( page, email );
	await page.waitForLoadState( 'networkidle' );
	await shot( page, 'classic-ready' );
	await page.locator( '#place_order' ).click();
	await received( page );

	const rows = records( orderId( page ) );
	expect( Object.fromEntries( Object.entries( rows ).map( ( [ k, r ] ) => [ k, r.action ] ) ) ).toEqual( { terms_shop: 'given', privacy_shop: 'shown', marketing_shop: 'given' } );
} );

test( 'classic checkout creates an account', async ( { page } ) => {
	await add( page, ids.pdf );
	await page.goto( ids.classic );
	await page.waitForLoadState( 'networkidle' );
	const email = mail( 'nuovo' );
	await fillClassic( page, email );
	await page.locator( '#createaccount' ).check();
	await page.locator( '#account_password' ).fill( 'Una-frase-lunga-2026!' );
	await page.locator( '#account_password' ).blur();
	await page.waitForTimeout( 500 );
	await page.waitForLoadState( 'networkidle' );
	await page.locator( '#lbp-consent-terms_shop' ).check();
	await page.locator( '#lbp-consent-digital_content_waiver' ).check();
	await page.locator( '#place_order' ).click();
	await expect( page.locator( '.woocommerce-NoticeGroup-checkout' ) ).toContainText( 'Se hai meno di 14 anni' );
	await shot( page, 'classic-account' );
	await page.locator( '#lbp-consent-minors' ).check();
	await page.locator( '#place_order' ).click();
	await received( page );
	expect( byEmail( email ) ).toEqual( { terms_shop: 'given', digital_content_waiver: 'given', privacy_shop: 'shown', marketing_shop: 'refused', privacy_register: 'shown', minors: 'given', marketing_register: 'refused' } );
} );

test( 'classic checkout, customer', async ( { page } ) => {
	await login( page );
	await add( page, ids.cup );
	await page.goto( ids.classic );
	await expect( page.locator( '.lbp-create-account' ) ).toHaveCount( 0 );
	await page.waitForLoadState( 'networkidle' );
	await fillClassic( page, 'cliente@example.test' );
	await page.waitForLoadState( 'networkidle' );
	await page.locator( '#lbp-consent-terms_shop' ).check();
	await page.locator( '#place_order' ).click();
	await received( page );
	const row = records( orderId( page ) ).terms_shop;
	expect( row.action ).toBe( 'given' );
	expect( Number( row.user_id ) ).toBeGreaterThan( 0 );
} );

test( 'block checkout, texts change while the page is open', async ( { page } ) => {
	const fill = async () => {
		await add( page, ids.cup );
		await page.goto( ids.block );
		await page.locator( '#lbp-consent-terms_shop' ).check();
		await page.locator( '#lbp-consent-marketing_shop' ).check();
	};
	try {
		await fill();
		// The second time the shop remembers the address.
		await fillBlock( page, mail( 'cambio' ) );
		edit( { terms_shop: 'Accetto il [nuovo testo](terms).', privacy_shop: 'Nuovo avviso.' } );
		await place( page );
		await received( page );
		let rows = records( orderId( page ) );
		expect( rows.terms_shop.text ).toContain( 'Ho letto e accetto' );
		expect( rows.privacy_shop.text ).toContain( 'Trattiamo i tuoi dati' );

		edit( { terms_shop: TERMS } );
		await fill();
		edit( { terms_shop: 'Accetto il [terzo testo](terms).' }, true );
		await place( page );
		await expect( page.locator( '.wc-block-components-notice-banner.is-error' ).first() ).toContainText( CHANGED );
		const box = page.locator( '#lbp-consent-terms_shop' );
		await expect( box ).not.toBeChecked();
		await expect( page.locator( '#lbp-consent-marketing_shop' ) ).toBeChecked();
		await expect( page.locator( '.lbp-checkout-consents' ) ).toContainText( 'Accetto il terzo testo.' );
		await shot( page, 'block-changed' );
		await box.check();
		await place( page );
		await received( page );
		rows = records( orderId( page ) );
		expect( rows.terms_shop.text ).toContain( 'Accetto il terzo testo' );
		expect( rows.marketing_shop.action ).toBe( 'given' );
	} finally {
		edit( { terms_shop: TERMS } );
	}
} );

test( 'classic checkout, texts change while the page is open', async ( { page } ) => {
	const fill = async () => {
		await add( page, ids.cup );
		await page.goto( ids.classic );
		await page.waitForLoadState( 'networkidle' );
		await fillClassic( page, mail( 'cambio' ) );
		await page.waitForLoadState( 'networkidle' );
		await page.locator( '#lbp-consent-terms_shop' ).check();
		await page.locator( '#lbp-consent-marketing_shop' ).check();
	};
	try {
		await fill();
		edit( { terms_shop: 'Accetto il [nuovo testo](terms).' } );
		await page.locator( '#place_order' ).click();
		await received( page );
		expect( records( orderId( page ) ).terms_shop.text ).toContain( 'Ho letto e accetto' );

		edit( { terms_shop: TERMS } );
		await fill();
		edit( { terms_shop: 'Accetto il [terzo testo](terms).' }, true );
		await page.locator( '#place_order' ).click();
		await expect( page.locator( '.woocommerce-NoticeGroup-checkout' ) ).toContainText( CHANGED );
		await expect( page.locator( '#payment' ) ).toContainText( 'Accetto il terzo testo.' );
		await page.waitForLoadState( 'networkidle' );
		await expect( page.locator( '#lbp-consent-terms_shop' ) ).not.toBeChecked();
		await expect( page.locator( '#lbp-consent-marketing_shop' ) ).toBeChecked();
		await shot( page, 'classic-changed' );
		await page.locator( '#lbp-consent-terms_shop' ).check();
		await page.locator( '#place_order' ).click();
		await received( page );
		expect( records( orderId( page ) ).terms_shop.text ).toContain( 'Accetto il terzo testo' );
	} finally {
		edit( { terms_shop: TERMS } );
	}
} );

test( 'a page from a cache catches up when it is reloaded', async ( { page } ) => {
	await page.goto( ids.account );
	// As on a form that makes the box mandatory although the item itself is optional.
	const old = ( await page.content() ).replace( /(<div class="lbp-consent" data-lbp-item="marketing_register">.*?)aria-errormessage/s, '$1required aria-errormessage' );
	try {
		edit( { marketing_register: 'Voglio le novità.', minors: 'Ho già compiuto 14 anni, lo confermo.' }, true );
		await page.route( ids.account, ( route ) => route.fulfill( { body: old, contentType: 'text/html' } ) );
		await page.goto( ids.account );
		const label = page.locator( 'form.register [data-lbp-item="minors"] .lbp-consent__label' );
		await expect( label ).toContainText( 'Dichiaro' );
		await page.reload();
		await expect( label ).toContainText( 'Ho già compiuto 14 anni, lo confermo. *' );
		await expect( page.locator( 'form.register [data-lbp-item="marketing_register"]' ) ).toContainText( 'Voglio le novità.' );
		await expect( page.locator( '#lbp-consent-marketing_register' ) ).toHaveAttribute( 'required', '' );
		await page.unroute( ids.account );
		const email = mail( 'cache' );
		await page.locator( '#reg_email' ).fill( email );
		await page.locator( '#reg_password' ).fill( 'Una-frase-lunga-2026!' );
		await page.locator( '#reg_password' ).blur();
		await page.waitForTimeout( 500 );
		await page.locator( '#lbp-consent-minors' ).check();
		await page.locator( '#lbp-consent-marketing_register' ).check();
		await page.locator( 'form.register button[name="register"]' ).click();
		await expect( page.locator( '.woocommerce-MyAccount-navigation' ) ).toBeVisible();
		expect( php( `return Liberonda_Privacy_Records::state( '${ email }' )['minors']['text'];` ) ).toContain( 'Ho già compiuto' );
	} finally {
		edit( { minors: 'Dichiaro di avere almeno {min_age} anni.' } );
	}
} );

test( 'registration in My account', async ( { page } ) => {
	await page.goto( ids.account );
	const form = page.locator( 'form.register' );
	await expect( form.locator( '.woocommerce-privacy-policy-text' ) ).toHaveCount( 0 );
	const email = mail( 'registrato' );
	await form.locator( '#reg_email' ).fill( email );
	await form.locator( '#reg_password' ).fill( 'Una-frase-lunga-2026!' );
	await form.locator( '#reg_password' ).blur();
	// WooCommerce's password hint moves the page when the field loses focus.
	await page.waitForTimeout( 500 );
	// Skip the check made by the browser to see the one made by the server.
	await form.evaluate( ( f ) => { f.noValidate = true; } );
	await form.locator( 'button[name="register"]' ).click();
	await expect( page.locator( '.woocommerce-error, .is-error' ).first() ).toContainText( 'Se hai meno di 14 anni' );
	await shot( page, 'register-error' );
	await form.locator( '#reg_password' ).fill( 'Una-frase-lunga-2026!' );
	await form.locator( '#reg_password' ).blur();
	await page.waitForTimeout( 500 );
	await form.locator( '#lbp-consent-minors' ).check();
	await form.locator( 'button[name="register"]' ).click();
	await expect( page.locator( '.woocommerce-MyAccount-navigation' ) ).toBeVisible();
	expect( byEmail( email ) ).toEqual( { privacy_register: 'shown', minors: 'given', marketing_register: 'refused' } );
} );

test( 'paying an existing order', async ( { page } ) => {
	const order = php( `
		$o = wc_create_order();
		$o->add_product( wc_get_product( ${ ids.cup } ) );
		$o->set_address( array( 'first_name' => 'Anna', 'country' => 'IT', 'email' => '' ), 'billing' );
		$o->calculate_totals();
		$o->save();
		return array( 'id' => $o->get_id(), 'url' => $o->get_checkout_payment_url() );` );
	await page.goto( order.url );
	await page.locator( '#order_review' ).evaluate( ( f ) => { f.noValidate = true; } );
	await page.locator( 'label[for="payment_method_cod"]' ).click();
	await page.locator( '#place_order' ).click();
	await expect( page.locator( '.woocommerce-error, .is-error' ).first() ).toContainText( 'Per completare l’ordine' );
	expect( records( order.id ) ).toEqual( [] );
	await page.locator( '#lbp-consent-terms_shop' ).check();
	await shot( page, 'pay-order' );
	await page.locator( 'label[for="payment_method_cod"]' ).click();
	await page.locator( '#place_order' ).click();
	await received( page );
	expect( records( order.id ).terms_shop.action ).toBe( 'given' );
} );

test( 'order screen and block editor', async ( { page } ) => {
	await page.goto( URL + '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'admin' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );
	const where = php( `
		$o = wc_get_orders( array( 'limit' => 1, 'billing_email' => '', 'created_via' => 'checkout' ) )[0];
		return array( 'edit' => $o->get_edit_order_url(), 'page' => (int) get_option( 'woocommerce_checkout_page_id' ) );` );
	await page.goto( where.edit );
	const panel = page.locator( '#liberonda-privacy-consents' );
	await expect( panel ).toContainText( ids.terms );
	await panel.scrollIntoViewIfNeeded();
	await shot( page, 'order-admin' );

	await page.goto( `${ URL }/wp-admin/post.php?post=${ where.page }&action=edit` );
	await page.waitForFunction( () => window.wp && window.wp.data.select( 'core/block-editor' ).getBlockCount() );
	const guide = page.locator( '.components-guide' ).getByRole( 'button', { name: 'Chiudi' } );
	await page.waitForTimeout( 3000 );
	if ( await guide.isVisible() ) {
		await guide.click();
	}
	// Older versions of WordPress show this page without a frame.
	const frame = page.locator( 'iframe[name="editor-canvas"]' );
	const canvas = await frame.count() ? frame.contentFrame() : page;
	const block = canvas.locator( '[data-type="liberonda-privacy/checkout-consents"]' );
	await expect( block ).toContainText( 'Ho letto e accetto', { timeout: 30000 } );
	const order = await canvas.locator( '[data-type="liberonda-privacy/checkout-consents"], [data-type="woocommerce/checkout-actions-block"]' ).evaluateAll( ( e ) => e.map( ( x ) => x.dataset.type ) );
	expect( order ).toEqual( [ 'liberonda-privacy/checkout-consents', 'woocommerce/checkout-actions-block' ] );
	await expect( canvas.locator( '.wc-block-checkout__terms' ) ).toBeHidden();
	await page.keyboard.press( 'Escape' );
	await block.scrollIntoViewIfNeeded();
	await shot( page, 'editor' );
} );

test.describe( 'documents of the order', () => {
	// Pages and settings only for this browser, versions with a mark of their own.
	const PAGES = 'lbp-e2e-documents.php';
	const mark = `e2e-documents-${ Date.now() }`;
	const sent = [];
	const publish = ( type ) => php( `
		liberonda_privacy_e2e_documents();
		wp_set_current_user( 1 );
		$done = Liberonda_Privacy_Documents::publish( '${ type }', array( 'reason' => '${ mark }' ) );
		update_option( 'e2e_pages', array_unique( array_merge( get_option( 'e2e_pages', array() ), array( $done['page_id'] ) ) ), false );
		return array_intersect_key( Liberonda_Privacy_Documents::latest( '${ type }', 'it_IT', true ), array( 'version' => 1, 'hash' => 1, 'html' => 1 ) );` );

	test.beforeAll( () => {
		php( `
			file_put_contents( WPMU_PLUGIN_DIR . '/${ PAGES }', '<?php
				function liberonda_privacy_e2e_documents() {
					foreach ( array( "liberonda_privacy_general", "liberonda_privacy_profile", "woocommerce_terms_page_id" ) as $name ) {
						add_filter( "pre_option_$name", function ( $v ) use ( $name ) { return get_option( "e2e_$name", $v ); } );
						add_filter( "pre_update_option_$name", function ( $new, $old ) use ( $name ) { update_option( "e2e_$name", $new, false ); return $old; }, 10, 2 );
					}
				}
				if ( isset( $_COOKIE["liberonda_privacy_e2e_documents"] ) ) { liberonda_privacy_e2e_documents(); }' );
			require WPMU_PLUGIN_DIR . '/${ PAGES }';
			liberonda_privacy_e2e_documents();
			Liberonda_Privacy_Settings::update( 'general', array( 'terms_page_id' => 0, 'withdrawal_page_id' => 0 ) );
			update_option( 'woocommerce_terms_page_id', 0 );
			return true;` );
	} );

	test.afterAll( async () => {
		php( `
			global $wpdb;
			foreach ( get_option( 'e2e_pages', array() ) as $id ) { wp_delete_post( $id, true ); }
			$wpdb->delete( Liberonda_Privacy_Documents::table(), array( 'reason' => '${ mark }' ) );
			foreach ( wc_get_orders( array( 'billing_email' => array( '${ sent.join( "','" ) }' ), 'limit' => -1 ) ) as $o ) {
				$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'object_id' => $o->get_id(), 'source' => 'woocommerce_checkout' ) );
				$o->delete( true );
			}
			foreach ( array( 'pages', 'liberonda_privacy_general', 'liberonda_privacy_profile', 'woocommerce_terms_page_id' ) as $name ) { delete_option( "e2e_$name" ); }
			return unlink( WPMU_PLUGIN_DIR . '/${ PAGES }' );` );
		for ( const email of sent ) {
			await fetch( `${ MAIL }/api/v1/search?query=${ encodeURIComponent( `to:"${ email }"` ) }`, { method: 'DELETE' } );
		}
	} );

	/** Messages to an address, oldest first, with the text of their files. */
	const inbox = async ( email, count ) => {
		const query = `${ MAIL }/api/v1/search?query=${ encodeURIComponent( `to:"${ email }"` ) }`;
		await expect.poll( async () => ( await ( await fetch( query ) ).json() ).messages.length, { timeout: 20000 } ).toBe( count );
		const out = [];
		for ( const { ID } of ( await ( await fetch( query ) ).json() ).messages.reverse() ) {
			const message = await ( await fetch( `${ MAIL }/api/v1/message/${ ID }` ) ).json();
			message.files = {};
			for ( const a of message.Attachments ) {
				message.files[ a.FileName ] = await ( await fetch( `${ MAIL }/api/v1/message/${ ID }/part/${ a.PartID }` ) ).text();
			}
			out.push( message );
		}
		return out;
	};

	for ( const kind of [ 'classic', 'block' ] ) {
		test( `${ kind } checkout: the accepted version arrives with the first message`, async ( { page, context } ) => {
			await context.addCookies( [ { name: 'liberonda_privacy_e2e_documents', value: '1', url: URL } ] );
			const terms = publish( 'terms' );
			const rights = publish( 'withdrawal' );
			const email = mail( `allegati-${ kind }` );
			sent.push( email );
			await add( page, ids.cup );
			await page.goto( ids[ kind ] );
			if ( kind === 'classic' ) {
				await page.waitForLoadState( 'networkidle' );
				await fillClassic( page, email );
				await page.waitForLoadState( 'networkidle' );
				await page.locator( '#lbp-consent-terms_shop' ).check();
				await page.locator( '#place_order' ).click();
			} else {
				await expect( page.locator( '#lbp-consent-terms_shop' ) ).toBeVisible();
				await fillBlock( page, email );
				await page.locator( '#lbp-consent-terms_shop' ).check();
				await place( page );
			}
			await received( page );
			const id = orderId( page );
			const names = [ `Condizioni-generali-di-vendita-${ terms.version }.html`, `Diritto-di-recesso-${ rights.version }.html` ];
			const holds = ( message ) => {
				expect( Object.keys( message.files ) ).toEqual( names );
				expect( message.files[ names[ 0 ] ] ).toContain( `<main>${ terms.html }</main>` );
				expect( message.files[ names[ 1 ] ] ).toContain( `<main>${ rights.html }</main>` );
				expect( message.files[ names[ 0 ] ] ).toContain( terms.hash );
				expect( message.Text.replace( /\s+/g, ' ' ) ).toContain( `In allegato trovi i testi validi per questo ordine: Condizioni generali di vendita (versione ${ terms.version }), Diritto di recesso (versione ${ rights.version }).` );
			};
			const [ first ] = await inbox( email, 1 );
			holds( first );
			if ( process.env.LIBERONDA_PRIVACY_SHOTS ) {
				const view = await context.newPage();
				await view.setContent( first.files[ names[ 0 ] ] );
				await shot( view, `file-${ kind }` );
				await view.setContent( first.HTML );
				await shot( view, `mail-${ kind }` );
				await view.close();
			}

			// The owner publishes new terms, completes the order and sends it again.
			php( `liberonda_privacy_e2e_documents(); $p = Liberonda_Privacy_Settings::get( 'profile' ); Liberonda_Privacy_Settings::update( 'profile', array( 'phone' => '+39 040 ${ kind === 'classic' ? '111' : '222' }' ) ); return true;` );
			const later = publish( 'terms' );
			expect( later.hash ).not.toBe( terms.hash );
			php( `liberonda_privacy_e2e_documents(); wc_get_order( ${ id } )->update_status( 'completed' ); return true;` );
			expect( ( await inbox( email, 2 ) )[ 1 ].files ).toEqual( {} );
			php( `liberonda_privacy_e2e_documents(); WC()->mailer()->customer_invoice( wc_get_order( ${ id } ) ); return true;` );
			holds( ( await inbox( email, 3 ) )[ 2 ] );
			expect( php( `return count( glob( get_temp_dir() . 'lbp-order-*' ) );` ) ).toBe( 0 );
		} );
	}
} );
