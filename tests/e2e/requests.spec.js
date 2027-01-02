/**
 * Requests, online withdrawal and account area, as a visitor sees them.
 * Needs tests/env/setup.sh and seed.sh. LIBERONDA_PRIVACY_SHOTS=<folder> saves screenshots;
 * accessibility rules are checked when axe-core is installed. E-mails are read
 * from the mail container of the test site, as they were delivered.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { readFileSync } = require( 'fs' );
const path = require( 'path' );

let axe = '';
try {
	axe = readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
} catch ( e ) {
	console.log( 'axe-core is not installed: accessibility rules are skipped' );
}

const BASE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const MAIL = process.env.LIBERONDA_PRIVACY_MAIL || 'http://localhost:8095';
const SHOTS = process.env.LIBERONDA_PRIVACY_SHOTS || '';
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const MU = '/var/www/html/wp-content/mu-plugins/lbp-requests-e2e.php';
const DOMAIN = 'requests-e2e.test';

const ok = ( cond, msg ) => expect.soft( cond, msg ).toBe( true );
const cli = ( cmd, input ) => execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', ...cmd ], { input, encoding: 'utf8', stdio: [ 'pipe', 'pipe', 'ignore' ] } );
const php = ( code ) => JSON.parse( cli( [ 'wp', 'eval-file', '-' ], '<?php global $wpdb; ' + code ).trim().split( '\n' ).pop() );
/** Delivered messages to an address of this test, oldest first. */
const mails = async ( name ) => {
	const found = await ( await fetch( `${ MAIL }/api/v1/search?limit=100&query=` + encodeURIComponent( `to:"${ name }@${ DOMAIN }"` ) ) ).json();
	const all = await Promise.all( found.messages.map( async ( m ) => ( await fetch( `${ MAIL }/api/v1/message/${ m.ID }` ) ).json() ) );
	return all.reverse();
};
/** Newest message about a withdrawal: it leaves just after the page has been answered. */
const arrived = async ( name, subject ) => {
	let mail;
	await expect.poll( async () => !! ( mail = ( await mails( name ) ).reverse().find( ( m ) => subject.test( m.Subject ) ) ), { message: `${ subject } to ${ name }` } ).toBe( true );
	return mail;
};
/** Also the messages of the shop to its owner about the orders of this test. */
const forget = () => fetch( `${ MAIL }/api/v1/search?query=` + encodeURIComponent( `"${ DOMAIN }"` ), { method: 'DELETE' } );
const links = ( html ) => [ ...html.matchAll( /href="([^"]+)"/g ) ].map( ( m ) => m[ 1 ].replace( /&#0?38;|&amp;/g, '&' ) );
/** What every message of the plugin must have. */
const sound = ( m, subject, lang ) => {
	ok( !! m && subject.test( m.Subject ), `subject like ${ subject }: ${ m && m.Subject }` );
	ok( 'Bottega Demo' === m.From.Name && /^[^@]+@[^@]+$/.test( m.From.Address ), `${ m.Subject }: sent by the site, not by "${ m.From.Name }"` );
	ok( m.HTML.includes( `<html lang="${ lang }"` ), `${ m.Subject }: language ${ lang }` );
	ok( m.Text.length > 60 && ! /<\w|&(amp|#\d+|quot);/.test( m.Text ), `${ m.Subject }: readable plain text` );
	ok( ! /\{\w+\}/.test( m.Subject + m.Text ), `${ m.Subject }: nothing left to fill in` );
	links( m.HTML ).forEach( ( l ) => ok( m.Text.includes( l ), `${ m.Subject }: the plain text has the link ${ l }` ) );
};

test.describe.configure( { mode: 'serial', timeout: 180000 } );

let data;
const errors = [];

test.beforeAll( async () => {
// The language of the page follows a cookie, as with a translation plugin, and
// notices to the owner go to this test. The settings of the site stay untouched.
cli( [ 'sh', '-c', `mkdir -p "$(dirname ${ MU })" && cat > ${ MU }` ], `<?php
add_filter( 'locale', function ( $l ) {
	return isset( $_COOKIE['liberonda_privacy_e2e_lang'] ) && 'en' === $_COOKIE['liberonda_privacy_e2e_lang'] ? 'en_US' : $l;
} );
// This plugin would send customers to a login page of its own.
if ( isset( $_COOKIE['liberonda_privacy_e2e_requests'] ) ) {
	add_filter( 'option_active_plugins', function ( $l ) { return array_diff( $l, array( 'ultimate-member/ultimate-member.php' ) ); } );
}
// A slow mail server, to see that nobody waits for it.
add_action( 'phpmailer_init', function ( $m ) {
	if ( false !== strpos( wp_json_encode( $m->getToAddresses() ), 'slow@' ) ) { sleep( 4 ); }
} );
foreach ( array( 'option_liberonda_privacy_requests', 'default_option_liberonda_privacy_requests' ) as $name ) {
	add_filter( $name, function ( $v ) {
		return array( 'notify_email' => 'owner@${ DOMAIN }' ) + (array) $v;
	} );
}
` );
await forget();

data = php( `
$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\\\_n\\\\_%'" );
wp_cache_flush();
Liberonda_Privacy_Requests::install();
// What an interrupted run left would count as an earlier withdrawal or an open request.
$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'subject' => Liberonda_Privacy_Records::subject( 'maria@${ DOMAIN }' ) ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email LIKE %s', Liberonda_Privacy_Requests::table(), '%@${ DOMAIN }' ) );
$user = get_user_by( 'email', 'maria@${ DOMAIN }' );
$uid  = $user ? $user->ID : wc_create_new_customer( 'maria@${ DOMAIN }', 'maria-e2e', 'maria-e2e' );
wp_update_user( array( 'ID' => $uid, 'display_name' => 'Maria Bianchi' ) );
update_user_meta( $uid, Liberonda_Privacy_Account::META_EMAIL, 'maria@${ DOMAIN }' );
$mug = new WC_Product( wc_get_product_id_by_sku( 'demo-tazza' ) );
$apron = new WC_Product( wc_get_product_id_by_sku( 'demo-grembiule' ) );
$cake = new WC_Product_Simple();
$cake->set_name( 'Torta fresca di prova' ); $cake->set_regular_price( '18' ); $cake->update_meta_data( '_liberonda_privacy_withdrawal', 'perishable' ); $cake->save();
$make = function ( $customer, $email, $name ) use ( $mug, $apron, $cake ) {
	$o = wc_create_order( array( 'customer_id' => $customer ) );
	$o->add_product( $mug, 3 ); $o->add_product( $apron, 1 ); $o->add_product( $cake, 1 );
	list( $first, $last ) = explode( ' ', $name );
	$o->set_address( array( 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'address_1' => 'Via Verdi 3', 'city' => 'Udine', 'postcode' => '33100', 'state' => 'UD', 'country' => 'IT' ), 'billing' );
	$o->calculate_totals(); $o->update_status( 'processing' );
	return $o;
};
$own = $make( $uid, 'maria@${ DOMAIN }', 'Maria Bianchi' );
$guest = $make( 0, 'luigi@${ DOMAIN }', 'Luigi Verdi' );
$c = null;
foreach ( Liberonda_Privacy_Consents::all() as $i ) { if ( 'consent' === $i['kind'] && 'marketing' === $i['purpose'] && $i['active'] ) { $c = $i; break; } }
Liberonda_Privacy_Records::log( Liberonda_Privacy_Consents::all(), array( $c['id'] => true ), array( 'source' => 'woocommerce_checkout', 'user_id' => $uid, 'email' => 'maria@${ DOMAIN }' ) );
echo wp_json_encode( array( 'uid' => $uid, 'own' => $own->get_id(), 'guest' => $guest->get_id(), 'cake' => $cake->get_id(), 'cakeUrl' => get_permalink( $cake->get_id() ), 'thanks' => $guest->get_checkout_order_received_url(), 'consent' => $c['id'],
	'requests' => Liberonda_Privacy_Request_Form::url( 'requests' ), 'withdrawal' => Liberonda_Privacy_Request_Form::url( 'withdrawal' ), 'account' => wc_get_account_endpoint_url( 'privacy-consent' ), 'orders' => wc_get_account_endpoint_url( 'orders' ), 'view' => $own->get_view_order_url() ) );
` );

} );

const open = async ( browser, { lang, ...options } = {} ) => {
	const context = await browser.newContext( { locale: 'it-IT', viewport: { width: 1200, height: 900 }, reducedMotion: 'reduce', ...options } );
	await context.addCookies( [ { name: 'liberonda_privacy_e2e_requests', value: '1', url: BASE } ] );
	if ( lang ) {
		await context.addCookies( [ { name: 'liberonda_privacy_e2e_lang', value: lang, url: BASE } ] );
	}
	const page = await context.newPage();
	page.setDefaultTimeout( 20000 );
	const reject = page.getByRole( 'button', { name: 'Rifiuta tutti' } );
	await page.addLocatorHandler( reject, () => reject.click() ); // The cookie notice may cover a button.
	page.on( 'pageerror', ( e ) => errors.push( page.url() + ' ' + e.message ) );
	return page;
};
const shot = async ( page, name ) => {
	if ( SHOTS ) {
		if ( ! name.startsWith( '90' ) ) {
			await page.locator( 'lbp-ui [data-act=reject]' ).evaluateAll( ( all ) => all.forEach( ( e ) => e.click() ) );
		}
		await page.waitForTimeout( 700 ); // Page transitions of the theme.
		await page.screenshot( { path: path.join( SHOTS, name + '.png' ), fullPage: true } );
	}
};
const check = async ( page, name ) => {
	if ( ! axe ) {
		return;
	}
	await page.evaluate( axe );
	const found = await page.evaluate( () => window.axe.run( '.lbp-rq', { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] } ) );
	ok( 0 === found.violations.length, `${ name }: no accessibility violations ${ found.violations.map( ( v ) => v.id + ' ' + v.nodes[ 0 ].html ).join( '; ' ) }` );
};
const text = ( page ) => page.locator( '.lbp-rq' ).first().innerText();
const button = ( page, name ) => page.locator( '.lbp-rq' ).getByRole( 'button', { name, exact: true } );

const login = async ( page ) => {
	await page.goto( BASE + '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'admin' );
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
};

test( 'a guest sends a data request', async ( { browser } ) => {
	const page = await open( browser );
	await page.goto( data.requests );
	ok( 1 === await page.locator( '.lbp-rq__form' ).count(), 'the form exists without any page being created' );
	ok( 1 === await page.locator( 'h1' ).count(), 'the page has one main title' );
	await shot( page, '01-request-form' );
	await check( page, 'request form' );
	await page.evaluate( () => document.querySelector( '.lbp-rq__form' ).noValidate = true );
	await button( page, 'Invia la richiesta' ).click();
	ok( ( await text( page ) ).includes( 'Scegli che cosa vuoi fare.' ), 'errors are explained' );
	await expect( page.locator( '.lbp-rq [role="alert"]' ), 'focus moves to the errors' ).toBeFocused();
	await shot( page, '02-request-errors' );
	await check( page, 'request errors' );
	await page.getByLabel( 'Avere una copia dei miei dati' ).check();
	await page.getByLabel( 'Nome e cognome' ).fill( 'Luigi Verdi' );
	await page.getByLabel( 'Indirizzo e-mail' ).fill( `luigi@${ DOMAIN }` );
	await button( page, 'Invia la richiesta' ).click();
	await page.waitForURL( /liberonda_privacy_sent=1/ );
	const known = await text( page );
	await shot( page, '03-request-sent' );
	await page.goto( data.requests );
	await page.getByLabel( 'Cancellare i miei dati' ).check();
	await page.getByLabel( 'Nome e cognome' ).fill( 'Nessuno' );
	await page.getByLabel( 'Indirizzo e-mail' ).fill( `sconosciuto@${ DOMAIN }` );
	await button( page, 'Invia la richiesta' ).click();
	await page.waitForURL( /liberonda_privacy_sent=1/ );
	ok( known === await text( page ), 'a known and an unknown address get the same answer' );
	const mail = ( await mails( 'luigi' ) ).pop();
	sound( mail, /^Conferma la tua richiesta a Bottega Demo$/, 'it-IT' );
	const verify = links( mail.HTML ).find( ( l ) => l.includes( 'liberonda_privacy_verify' ) );
	await page.goto( verify );
	ok( ( await text( page ) ).includes( 'Conferma la tua richiesta' ), 'opening the link asks for a confirmation' );
	await shot( page, '04-request-verify' );
	await button( page, 'Sì, la richiesta è mia' ).click();
	ok( /Richiesta ricevuta[\s\S]*entro il \d\d\/\d\d\/\d{4}/.test( await text( page ) ), 'the date of the reply is shown' );
	await shot( page, '05-request-done' );
	const receipt = ( await mails( 'luigi' ) ).pop();
	sound( receipt, /^Abbiamo ricevuto la tua richiesta \w{4}-\w{4}$/, 'it-IT' );
	ok( /ti risponderemo entro il \d\d\/\d\d\/\d{4}/.test( receipt.Text ) && `owner@${ DOMAIN }` === receipt.ReplyTo[ 0 ].Address, 'the receipt has the date, and answers go to the owner' );
	const notice = ( await mails( 'owner' ) ).pop();
	sound( notice, /^Nuova richiesta privacy \w{4}-\w{4}: Avere una copia dei miei dati$/, 'it-IT' );
	ok( `luigi@${ DOMAIN }` === notice.ReplyTo[ 0 ].Address && links( notice.HTML ).some( ( l ) => /page=liberonda-privacy-requests&request=\d+$/.test( l ) ), 'the owner can answer and open the request' );
	await page.goto( verify );
	ok( ( await text( page ) ).includes( 'già stato usato' ), 'the link works once' );
} );

test( 'a guest withdraws without JavaScript', async ( { browser } ) => {
	const page = await open( browser, { javaScriptEnabled: false } );
	await page.goto( BASE );
	const entry = page.locator( 'a.lbp-withdraw-link' );
	ok( 'Recedere dal contratto qui' === ( await entry.last().innerText() ).trim(), 'statutory link at the foot of every page' );
	await entry.last().click();
	await page.getByLabel( 'Numero dell’ordine' ).fill( String( data.guest ) );
	await page.getByLabel( 'Nome e cognome' ).fill( 'Luigi Verdi' );
	await page.getByLabel( 'Indirizzo e-mail' ).fill( `luigi@${ DOMAIN }` );
	await shot( page, '10-withdrawal-guest' );
	await button( page, 'Continua al riepilogo' ).click();
	ok( 1 === await button( page, 'Conferma recesso' ).count(), 'second step with the statutory button' );
	ok( 0 === ( await mails( 'owner' ) ).filter( ( m ) => m.Subject.startsWith( 'Recesso' ) ).length, 'nothing is sent before the confirmation' );
	ok( ! ( await text( page ) ).includes( 'Tazza' ), 'the summary does not reveal the order' );
	await shot( page, '11-withdrawal-review' );
	await button( page, 'Modifica' ).click();
	ok( 'Luigi Verdi' === await page.getByLabel( 'Nome e cognome' ).inputValue(), 'going back keeps the details' );
	await button( page, 'Continua al riepilogo' ).click();
	await button( page, 'Conferma recesso' ).click();
	ok( /Recesso ricevuto[\s\S]*\d\d:\d\d:\d\d/.test( await text( page ) ), 'acknowledgement with date and time' );
	await shot( page, '12-withdrawal-receipt' );
	const mail = await arrived( 'luigi', /Avviso di ricevimento/ );
	sound( mail, /^Avviso di ricevimento del recesso, ordine \d+$/, 'it-IT' );
	ok( [ mail.HTML, mail.Text ].every( ( t ) => /\d\d\/\d\d\/\d{4}, \d\d:\d\d:\d\d \(CES?T\)/.test( t ) && [ 'Con la presente notifico il recesso', 'Intero ordine', String( data.guest ) ].every( ( w ) => t.includes( w ) ) ), 'statement, date and time are in both versions of the acknowledgement' );
	await arrived( 'owner', /^Recesso/ );
	ok( 1 === ( await mails( 'owner' ) ).filter( ( m ) => m.Subject.startsWith( 'Recesso' ) ).length, 'the shop is told' );
} );

test( 'a customer withdraws from some products using the order e-mail', async ( { browser } ) => {
	const mail = ( await mails( 'maria' ) ).find( ( m ) => m.HTML.includes( 'liberonda_privacy_order' ) );
	ok( !! mail && mail.HTML.includes( 'Recedere dal contratto qui' ), 'the order e-mail has the statutory link' );
	const page = await open( browser, { viewport: { width: 390, height: 844 } } );
	await page.goto( links( mail.HTML ).find( ( l ) => l.includes( 'liberonda_privacy_order' ) ) );
	ok( `maria@${ DOMAIN }` === await page.getByLabel( 'Indirizzo e-mail' ).inputValue(), 'details are already filled in' );
	ok( 2 === await page.locator( '.lbp-rq__list input[type="checkbox"]' ).count() && ( await text( page ) ).includes( 'si deteriora' ), 'the fresh cake cannot be selected and says why' );
	await page.locator( '.lbp-rq__list input[type="checkbox"]' ).nth( 1 ).uncheck();
	await page.locator( '.lbp-rq__list input[type="number"]' ).fill( '2' );
	await shot( page, '13-withdrawal-items-mobile' );
	await check( page, 'withdrawal by item' );
	await button( page, 'Continua al riepilogo' ).click();
	ok( ( await text( page ) ).includes( '2 × Tazza in ceramica' ) && ! ( await text( page ) ).includes( 'Grembiule' ), 'the summary lists the chosen pieces' );
	await shot( page, '14-withdrawal-review-mobile' );
	await check( page, 'withdrawal summary' );
	await button( page, 'Conferma recesso' ).click();
	await page.waitForURL( /liberonda_privacy_receipt/ );
	await check( page, 'withdrawal acknowledgement' );
	await shot( page, '15-withdrawal-receipt-mobile' );
	ok( await button( page, 'Stampa o salva' ).isVisible(), 'the acknowledgement can be printed' );
	const receipt = page.url();
	await page.goto( receipt.replace( /liberonda_privacy_receipt=..../, 'liberonda_privacy_receipt=AAAA' ) );
	ok( ! ( await text( page ) ).includes( 'Recesso ricevuto' ), 'an altered acknowledgement address shows nothing' );
	const scroll = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	ok( scroll <= 0, 'no sideways scrolling on a phone' );
} );

test( 'product page and customer account', async ( { browser } ) => {
	const page = await open( browser );
	await page.goto( data.cakeUrl );
	ok( ( await page.locator( 'body' ).innerText() ).includes( 'si deteriora o scade rapidamente' ), 'the exception is shown before the purchase' );
	await shot( page, '20-product-note' );

	await page.goto( BASE + '/wp-login.php' );
	await page.fill( '#user_login', 'maria-e2e' );
	await page.fill( '#user_pass', 'maria-e2e' );
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
	await page.goto( data.orders );
	ok( await page.getByRole( 'link', { name: /Recedere dal contratto qui/ } ).count() >= 1, 'button in the list of orders' );
	await shot( page, '21-account-orders' );
	await page.goto( data.view );
	ok( 1 === await page.locator( 'main' ).getByRole( 'link', { name: /Recedere dal contratto qui/ } ).count(), 'button in the order details, once' );
	await shot( page, '22-account-order' );
	await page.goto( data.account );
	ok( await page.locator( '.woocommerce-MyAccount-navigation' ).getByText( 'Privacy', { exact: true } ).isVisible(), 'Privacy tab' );
	const toggle = page.locator( `[data-lbp-consent*="${ data.consent }"]` );
	ok( await toggle.isChecked(), 'the consent given at checkout is on' );
	const labels = await page.locator( '[data-lbp-consents] .lbp-rq__name' ).evaluateAll( ( all ) => all.map( ( e ) => e.firstChild.textContent ) );
	ok( new Set( labels ).size === labels.length, 'no two switches say the same' );
	await shot( page, '23-account-privacy' );
	await check( page, 'account' );
	await toggle.click();
	await page.waitForFunction( () => document.querySelector( '.lbp-rq__live' ).textContent );
	ok( ( await text( page ) ).includes( 'Revocato il' ), 'one click withdraws it' );
	await page.reload();
	ok( ! await toggle.isChecked(), 'and it stays withdrawn' );
	const cookies = page.locator( '[data-lbp-cookies]' );
	ok( await cookies.isVisible(), 'cookie preferences button' );
	await button( page, 'Avere una copia dei miei dati' ).click();
	ok( ( await text( page ) ).includes( 'Richiesta ricevuta' ), 'a copy of the data is requested with one click' );
	await button( page, 'Avere una copia dei miei dati' ).click();
	ok( ( await text( page ) ).includes( 'Hai già una richiesta aperta' ), 'no duplicates' );
	await page.getByText( 'Cancellare i miei dati' ).click();
	await shot( page, '24-account-requests' );
	await page.setViewportSize( { width: 390, height: 844 } );
	await shot( page, '25-account-mobile' );
	ok( await page.evaluate( () => document.documentElement.scrollWidth <= document.documentElement.clientWidth ), 'account fits a phone' );
	await page.setViewportSize( { width: 1200, height: 900 } );
	await page.goto( data.withdrawal );
	ok( await page.locator( '.lbp-rq__order' ).count() >= 1, 'the function lists the customer’s own orders' );
	await shot( page, '26-withdrawal-logged' );
	await check( page, 'withdrawal, logged in' );
} );

test( 'order and product screens', async ( { browser } ) => {
	const page = await open( browser, { viewport: { width: 1360, height: 900 } } );
	await login( page );
	await page.goto( `${ BASE }/wp-admin/post.php?post=${ data.own }&action=edit` );
	ok( await page.getByText( 'Withdrawal received' ).or( page.getByText( 'Recesso ricevuto' ) ).first().isVisible(), 'the order shows the withdrawal' );
	await shot( page, '30-admin-order' );
	await page.fill( '#lbp-delivered', '2026-12-20' );
	await Promise.all( [ page.waitForNavigation(), page.locator( 'button.save_order' ).click() ] );
	ok( '2026-12-20' === await page.inputValue( '#lbp-delivered' ), 'the delivery date is saved' );
	await page.goto( `${ BASE }/wp-admin/post.php?post=${ data.cake }&action=edit` );
	await page.click( '.advanced_options a' );
	ok( 'perishable' === await page.inputValue( '#_liberonda_privacy_withdrawal' ), 'exception field on the product' );
	await page.selectOption( '#_liberonda_privacy_withdrawal', 'custom_made' );
	await shot( page, '31-admin-product' );
	await Promise.all( [ page.waitForNavigation(), page.click( '#publish' ) ] );
	ok( 'custom_made' === await page.inputValue( '#_liberonda_privacy_withdrawal' ), 'and it is saved' );
} );

test( 'order received page', async ( { browser } ) => {
	const page = await open( browser );
	php( `$o = wc_get_order( ${ data.guest } ); foreach ( Liberonda_Privacy_Requests::for_order( $o->get_id() ) as $r ) { Liberonda_Privacy_Requests::change( $r['id'], array( 'status' => 'refused' ) ); } echo 1;` );
	await page.goto( data.thanks );
	const mailBox = page.locator( 'input[name="email"]' );
	if ( await mailBox.count() ) {
		await mailBox.first().fill( `luigi@${ DOMAIN }` );
		await Promise.all( [ page.waitForNavigation(), mailBox.first().press( 'Enter' ) ] );
	}
	ok( 1 === await page.locator( '.lbp-rq--entry' ).count(), 'button on the thank-you page, once' );
	await shot( page, '40-thank-you' );
	ok( 0 === errors.filter( ( e ) => e.includes( 'requests' ) ).length, 'no script errors ' + errors.join( ' | ' ) );
} );

test( 'a double confirmation, a stranger and the speed of the answer', async ( { browser } ) => {
	const page = await open( browser );
	/** Fill the form in for a guest and return what the confirmation button would send. */
	const summary = async ( number, email ) => {
		await page.goto( BASE + '/?liberonda_privacy_view=withdrawal' );
		await page.getByLabel( 'Numero dell’ordine' ).fill( String( number ) );
		await page.getByLabel( 'Nome e cognome' ).fill( 'Strano Tizio' );
		await page.getByLabel( 'Indirizzo e-mail' ).fill( `${ email }@${ DOMAIN }` );
		await button( page, 'Continua al riepilogo' ).click();
		const form = page.locator( 'form:has([value=withdraw_confirm])' );
		return { url: await form.evaluate( ( f ) => f.action.split( '#' )[ 0 ] ), body: await form.evaluate( ( f ) => new URLSearchParams( new FormData( f ) ).toString() ) };
	};
	const confirm = async ( { url, body } ) => {
		const from = Date.now();
		const r = await fetch( url, { method: 'POST', body, redirect: 'manual', headers: { 'Content-Type': 'application/x-www-form-urlencoded' } } );
		await r.arrayBuffer();
		return { status: r.status, to: r.headers.get( 'location' ), ms: Date.now() - from };
	};
	const twice = await summary( 'X-1', 'twice' );
	const answers = await Promise.all( Array.from( { length: 10 }, () => confirm( twice ) ) );
	ok( answers.every( ( a ) => 302 === a.status && a.to === answers[ 0 ].to ), 'every click gets the same receipt' );
	await expect.poll( async () => ( await mails( 'twice' ) ).length ).toBeGreaterThan( 0 );
	await page.waitForTimeout( 2000 ); // Time for a message too many.
	ok( 1 === ( await mails( 'twice' ) ).length, 'one acknowledgement' );
	ok( 1 === php( `echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . Liberonda_Privacy_Requests::table() . " WHERE email = 'twice@${ DOMAIN }'" );` ), 'one statement in the register' );

	// Different statements at the same moment, with a text that is far too long.
	const many = await Promise.all( Array.from( { length: 12 }, async ( _, i ) => {
		const review = await ( await page.request.fetch( BASE + '/?liberonda_privacy_view=withdrawal', { method: 'POST', form: { liberonda_privacy_action: 'withdraw_review', liberonda_privacy_number: 'P-' + i, liberonda_privacy_name: 'http:www.//203.0.113.5/x ' + 'n'.repeat( 200000 ), liberonda_privacy_email: `many@${ DOMAIN }` } } ) ).text();
		return { url: BASE + '/?liberonda_privacy_view=withdrawal', body: new URLSearchParams( { liberonda_privacy_action: 'withdraw_confirm', liberonda_privacy_token: review.match( /name="liberonda_privacy_token" value="([^"]+)"/ )[ 1 ] } ).toString() };
	} ) );
	ok( ( await Promise.all( many.map( confirm ) ) ).every( ( a ) => 302 === a.status && a.to.includes( 'liberonda_privacy_receipt' ) ), 'all of them are accepted' );
	await expect.poll( async () => ( await mails( 'many' ) ).length ).toBeGreaterThan( 4 );
	await page.waitForTimeout( 2000 );
	const flood = await mails( 'many' );
	ok( 5 === flood.length, `five acknowledgements, however fast they come: ${ flood.length }` );
	ok( flood.every( ( m ) => m.Text.length < 1500 && ! /203\.0\.113\.5|http:www/.test( m.Text ) ), 'short and without a link' );

	// The next day, with the limits of the sender back at zero.
	php( `$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'liberonda_privacy\\\\_n\\\\_%'" ); echo 1;` );
	const customer = ( await mails( 'luigi' ) ).length;
	const known = await confirm( await summary( data.guest, 'stranger' ) );
	const unknown = await confirm( await summary( 987654, 'stranger' ) );
	ok( known.to.replace( /liberonda_privacy_receipt=.*/, '' ) === unknown.to.replace( /liberonda_privacy_receipt=.*/, '' ), 'the same answer for an order that exists and one that does not' );
	await expect.poll( async () => ( await mails( 'stranger' ) ).length ).toBe( 2 );
	ok( customer === ( await mails( 'luigi' ) ).length, 'the customer of the order is not written to' );
	const slow = await confirm( await summary( data.guest, 'slow' ) );
	ok( slow.ms < 3500, `the answer does not wait for the messages: ${ slow.ms } ms` );
	await arrived( 'slow', /Avviso di ricevimento/ );
	const work = php( `$l = $wpdb->get_col( "SELECT log FROM " . Liberonda_Privacy_Requests::table() . " WHERE email = 'stranger@${ DOMAIN }'" ); echo wp_json_encode( array_map( function ( $x ) { return false !== strpos( $x, 'acknowledged' ); }, $l ) );` );
	ok( 2 === work.length && work.every( Boolean ), 'both acknowledged' );
	await page.goto( known.to );
	ok( ( await text( page ) ).includes( 'Recesso ricevuto' ), 'the receipt opens' );
} );

test( 'an account proves its address before it sees what guests did with it', async ( { browser } ) => {
	const forget = `$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'subject' => Liberonda_Privacy_Records::subject( 'ada@${ DOMAIN }' ) ) );`;
	const id = php( `
	${ forget }
	$id = wp_insert_user( array( 'user_login' => 'lbp-e2e-ada', 'user_pass' => 'pw-e2e-ada', 'user_email' => 'ada@${ DOMAIN }', 'role' => 'customer', 'display_name' => 'Ada' ) );
	Liberonda_Privacy_Requests::create( array( 'type' => 'objection', 'name' => 'Ada', 'email' => 'ada@${ DOMAIN }', 'locale' => 'it_IT' ) );
	echo (int) $id;` );
	const page = await open( browser );
	try {
		await page.goto( BASE + '/wp-login.php' );
		await page.fill( '#user_login', 'lbp-e2e-ada' );
		await page.fill( '#user_pass', 'pw-e2e-ada' );
		await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
		await page.goto( data.account );
		ok( ! ( await text( page ) ).includes( 'Oppormi a un uso' ), 'the request of the guest is not shown' );
		const switches = page.locator( '.lbp-rq__switch' );
		ok( await switches.count() > 0 && await switches.evaluateAll( ( all ) => all.every( ( e ) => e.disabled ) ), 'consents cannot be changed yet' );
		await shot( page, '43-account-unproved' );
		await check( page, 'account, address not proved' );

		// A request from this account goes through the mailbox.
		await button( page, 'Avere una copia dei miei dati' ).click();
		ok( ( await text( page ) ).includes( 'Controlla la tua e-mail' ), 'the request has to be confirmed' );
		sound( ( await mails( 'ada' ) ).pop(), /^Conferma la tua richiesta/, 'it-IT' );

		await button( page, 'Inviami il link' ).click();
		await page.waitForURL( /liberonda_privacy_ok=link/ );
		const mail = ( await mails( 'ada' ) ).pop();
		sound( mail, /^Conferma il tuo indirizzo per Bottega Demo$/, 'it-IT' );
		const link = links( mail.HTML ).find( ( l ) => l.includes( 'liberonda_privacy_confirm' ) );
		const stranger = await open( browser );
		await stranger.goto( link );
		await page.goto( data.account );
		ok( ! ( await text( page ) ).includes( 'Oppormi a un uso' ), 'opened without a login, the link proves nothing' );
		await page.goto( link );
		ok( /Il tuo indirizzo è confermato[\s\S]*Oppormi a un uso/.test( await text( page ) ), 'opened by the account, it shows everything' );
		await shot( page, '44-account-proved' );
		await switches.first().click();
		await page.waitForFunction( () => document.querySelector( '.lbp-rq__live' ).textContent );
		ok( await switches.first().isChecked(), 'and consents can be changed: ' + await page.locator( '.lbp-rq__live' ).innerText() );

		// The full form, now without the mailbox: reloading must not file it again.
		await page.goto( data.requests );
		await page.getByLabel( 'Correggere i miei dati' ).check();
		await button( page, 'Invia la richiesta' ).click();
		await page.waitForURL( /liberonda_privacy_done=/ );
		ok( ( await text( page ) ).includes( 'Richiesta ricevuta' ), 'received' );
		await page.reload();
		ok( 1 === php( `echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . Liberonda_Privacy_Requests::table() . " WHERE type = 'rectification' AND user_id = ${ id }" );` ), 'reloading files nothing' );
	} finally {
		php( `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ id } ); ${ forget } echo 1;` );
	}
} );

test( 'the same in English: request and withdrawal', async ( { browser } ) => {
	const page = await open( browser, { lang: 'en', locale: 'en-GB' } );
	await page.goto( data.requests );
	ok( /^en/.test( await page.getAttribute( 'html', 'lang' ) ), 'the page is in English' );
	const italian = /[àèìòù]|\b(tuoi|della|richiesta|recesso|ordine|indirizzo)\b/i;
	ok( ! italian.test( await text( page ) ), 'no Italian in the request form' );
	await shot( page, '70-en-request' );
	await check( page, 'request form, English' );
	await page.getByLabel( 'Correct my data' ).check();
	await page.getByLabel( 'Name and surname' ).fill( 'John Smith' );
	await page.getByLabel( 'E-mail address' ).fill( `john@${ DOMAIN }` );
	await page.getByLabel( /Details/ ).fill( 'My surname is Smith & not "Smyth".' );
	await button( page, 'Send request' ).click();
	await page.waitForURL( /liberonda_privacy_sent=1/ );
	ok( ( await text( page ) ).includes( 'Check your e-mail' ), 'sent' );
	let mail = ( await mails( 'john' ) ).pop();
	sound( mail, /^Confirm your request to Bottega Demo$/, 'en-US' );
	await page.goto( links( mail.HTML ).find( ( l ) => l.includes( 'liberonda_privacy_verify' ) ) );
	await button( page, 'Yes, it is my request' ).click();
	ok( /Request received[\s\S]*We will reply by/.test( await text( page ) ), 'confirmed' );
	mail = ( await mails( 'john' ) ).pop();
	sound( mail, /^We received your request/, 'en-US' );
	ok( mail.Text.includes( 'My surname is Smith & not "Smyth".' ), 'special characters survive in the plain text' );
	sound( ( await mails( 'owner' ) ).pop(), /^Nuova richiesta privacy .*: Correggere i miei dati$/, 'it-IT' );

	await page.goto( BASE );
	await page.locator( 'a.lbp-withdraw-link' ).last().click();
	ok( ! italian.test( await text( page ) ), 'no Italian in the withdrawal form' );
	await shot( page, '71-en-withdrawal' );
	await page.getByLabel( 'Order number' ).fill( '999999' );
	await page.getByLabel( 'Name and surname' ).fill( 'John Smith' );
	await page.getByLabel( 'E-mail address' ).fill( `john@${ DOMAIN }` );
	await button( page, 'Continue to summary' ).click();
	ok( 1 === await button( page, 'Confirm withdrawal' ).count(), 'statutory button in English' );
	await shot( page, '72-en-review' );
	await button( page, 'Confirm withdrawal' ).click();
	ok( /Withdrawal received[\s\S]*\d\d:\d\d:\d\d/.test( await text( page ) ), 'acknowledged although no order matches' );
	mail = await arrived( 'john', /^Acknowledgement/ );
	sound( mail, /^Acknowledgement of your withdrawal, order 999999$/, 'en-US' );
	ok( /\d\d:\d\d:\d\d/.test( mail.Text ), 'with date and time' );
	const notice = await arrived( 'owner', /999999$/ );
	sound( notice, /^Recesso \w{4}-\w{4}, ordine 999999$/, 'it-IT' );
	ok( notice.Text.includes( 'nessun ordine corrisponde' ), 'the owner reads that no order matches' );
} );

test( 'the administrator answers: more time, completed, refused', async ( { browser } ) => {
	const page = await open( browser, { lang: 'en', viewport: { width: 1360, height: 900 } } );
	await login( page );
	await page.goto( BASE + '/wp-admin/admin.php?page=liberonda-privacy-requests' );
	await page.getByRole( 'button', { name: 'Enter a request', exact: true } ).click();
	const form = page.getByRole( 'dialog' );
	await form.getByLabel( 'Name', { exact: true } ).fill( 'Mary Jones' );
	await form.getByLabel( 'E-mail', { exact: true } ).fill( `mary@${ DOMAIN }` );
	await form.getByRole( 'button', { name: 'Save request' } ).click();
	await page.waitForURL( /request=\d+/ );
	await page.getByRole( 'heading', { name: 'Mary Jones wants a copy of their data' } ).waitFor();
	sound( ( await mails( 'mary' ) ).pop(), /^Abbiamo ricevuto la tua richiesta/, 'it-IT' );
	ok( 0 === await page.getByRole( 'button', { name: 'Suggest a text' } ).count(), 'no ready text in a language the person did not use' );
	// The language of the site is only a guess for a request that came by letter. This person reads English.
	php( `$wpdb->update( Liberonda_Privacy_Requests::table(), array( 'locale' => 'en_US' ), array( 'email' => 'mary@${ DOMAIN }' ) ); echo 1;` );
	await page.reload();
	await page.getByRole( 'button', { name: 'Suggest a text' } ).click();
	await page.getByRole( 'button', { name: 'Send and complete' } ).click();
	await page.getByText( /^Completed on/ ).waitFor();
	const answer = ( await mails( 'mary' ) ).pop();
	sound( answer, /^Your request \w{4}-\w{4} is complete$/, 'en-US' );
	ok( answer.Text.includes( 'in the file we sent you' ), 'the suggested text is in the message' );

	const anna = php( `$r = Liberonda_Privacy_Requests::create( array( 'type' => 'access', 'name' => 'Anna Neri', 'email' => 'anna@${ DOMAIN }', 'locale' => 'it_IT', 'channel' => 'phone', 'identity' => 'manual' ) ); Liberonda_Privacy_Requests::start( $r ); echo (int) $r['id'];` );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-privacy-requests&request=${ anna }` );
	await page.getByRole( 'heading', { name: 'Anna Neri wants a copy of their data' } ).waitFor();
	sound( ( await mails( 'anna' ) ).pop(), /^Abbiamo ricevuto la tua richiesta/, 'it-IT' );
	const due = () => page.locator( '.lbp-ui-until__ends span' ).last().innerText();
	const before = await due();
	await shot( page, '80-admin-request' );

	await page.getByRole( 'radio', { name: 'I need more time' } ).check();
	await page.getByRole( 'button', { name: 'Send and extend' } ).click();
	ok( await page.getByText( 'Write the reason first.' ).isVisible(), 'more time needs a reason' );
	await page.locator( '.lbp-ui-reply textarea' ).fill( 'I dati sono in più archivi.' );
	await page.getByRole( 'button', { name: 'Send and extend' } ).click();
	await page.getByText( 'Message sent' ).first().waitFor();
	ok( await page.locator( '.lbp-ui-ask' ).getByText( 'Extended' ).isVisible() && before !== await due(), `the deadline moved from ${ before } to ${ await due() }` );
	ok( 0 === await page.getByRole( 'radio', { name: 'I need more time' } ).count(), 'and cannot move twice' );
	let mail = ( await mails( 'anna' ) ).pop();
	sound( mail, /^Ci serve più tempo per la tua richiesta/, 'it-IT' );
	ok( /La nuova data è il \d\d\/\d\d\/\d{4}/.test( mail.Text ) && mail.Text.includes( 'I dati sono in più archivi.' ) && mail.Text.includes( 'garanteprivacy.it' ), 'new date, reason and right to complain' );
	await shot( page, '81-admin-extended' );

	await page.getByRole( 'radio', { name: 'It is done' } ).check();
	await page.locator( '.lbp-ui-reply textarea' ).fill( 'Trovi tutto nel file.' );
	await page.getByRole( 'button', { name: 'Send and complete' } ).click();
	await page.getByText( /^Completed on/ ).waitFor();
	mail = ( await mails( 'anna' ) ).pop();
	sound( mail, /^La tua richiesta \w{4}-\w{4} è completata$/, 'it-IT' );
	ok( mail.Text.includes( 'Trovi tutto nel file.' ), 'the answer is in the message' );
	await shot( page, '82-admin-done' );

	await page.getByRole( 'button', { name: 'Open the request again' } ).click();
	await page.getByRole( 'radio', { name: 'I refuse' } ).check();
	await page.locator( '.lbp-ui-reply textarea' ).fill( 'Richiesta ripetuta.' );
	await page.getByRole( 'button', { name: 'Send refusal' } ).click();
	await page.getByText( /^Refused on/ ).waitFor();
	mail = ( await mails( 'anna' ) ).pop();
	sound( mail, /^Sulla tua richiesta/, 'it-IT' );
	ok( mail.Text.includes( 'reclamo all’autorità per la protezione dei dati (Garante per la protezione dei dati personali, https://www.garanteprivacy.it)' ), 'a refusal says how to complain' );

	// A withdrawal by phone: nobody has sent the customer a proof yet.
	const phone = php( `$r = Liberonda_Privacy_Requests::create( array( 'type' => 'withdrawal', 'name' => 'Telefonata', 'email' => 'phone@${ DOMAIN }', 'locale' => 'it_IT', 'channel' => 'phone', 'identity' => 'manual', 'data' => array( 'number' => '1' ) ) ); echo (int) $r['id'];` );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-privacy-requests&request=${ phone }` );
	await page.getByRole( 'heading', { name: 'Telefonata cancels a purchase' } ).waitFor();
	ok( ( await page.locator( '.lbp-ui-app' ).innerText() ).includes( 'has no written proof yet' ), 'the page does not claim that the customer has the proof' );

	// Statements without an order have a list of their own.
	await page.goto( BASE + '/wp-admin/admin.php?page=liberonda-privacy-requests' );
	await page.getByRole( 'radio', { name: /^No order found/ } ).check();
	await page.getByText( 'John Smith cancels a purchase' ).first().waitFor();
	await shot( page, '86-admin-loose' );
	await page.getByRole( 'radio', { name: /^To do/ } ).check();
	await page.getByText( 'Anyone can send these' ).waitFor( { state: 'detached' } );
	await page.locator( '.lbp-ui-busy' ).waitFor( { state: 'detached' } );
	ok( 0 === await page.getByText( 'John Smith cancels a purchase' ).count(), 'and are not among the others' );

	await page.setViewportSize( { width: 390, height: 844 } );
	for ( const tab of [ '', '#form' ] ) {
		await page.goto( 'about:blank' );
		await page.goto( BASE + '/wp-admin/admin.php?page=liberonda-privacy-requests' + tab );
		await page.locator( tab ? '.lbp-ui-pubform' : '.lbp-ui-due' ).first().waitFor();
		await shot( page, '85-admin-phone' + tab.replace( '#', '-' ) );
		const wide = await page.evaluate( () => document.querySelector( '.lbp-ui-app' ).scrollWidth - document.documentElement.clientWidth );
		ok( wide <= 0, `the page fits a phone (${ tab || 'inbox' }): ${ wide }` );
	}
	await page.setViewportSize( { width: 1360, height: 900 } );

	// The digest covers every open request, so the marks of the others are put back.
	php( `
	$t = Liberonda_Privacy_Requests::table();
	$marks = $wpdb->get_results( "SELECT id, reminded FROM $t" );
	$r = Liberonda_Privacy_Requests::create( array( 'type' => 'rectification', 'name' => 'Ugo', 'email' => 'ugo@${ DOMAIN }', 'locale' => 'it_IT' ) );
	Liberonda_Privacy_Requests::change( $r['id'], array( 'due_at' => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ) ) );
	do_action( 'liberonda_privacy_daily_event' );
	foreach ( $marks as $m ) { $wpdb->update( $t, array( 'reminded' => $m->reminded ), array( 'id' => $m->id ) ); }
	echo 1;` );
	mail = ( await mails( 'owner' ) ).pop();
	sound( mail, /^Richieste privacy in attesa di risposta: \d+$/, 'it-IT' );
	ok( mail.Text.includes( 'Correggere i miei dati' ), 'the reminder names the request' );
	await page.goto( links( mail.HTML ).find( ( l ) => l.includes( 'liberonda-privacy-requests' ) ) );
	ok( await page.getByRole( 'heading', { name: 'Requests', level: 1 } ).isVisible(), 'its link opens the list' );
} );

test( 'publishing the withdrawal page, and asking every visitor again', async ( { browser } ) => {
	const was = php( `$g = get_option( 'liberonda_privacy_general', array() ); echo wp_json_encode( array( 'page' => isset( $g['withdrawal_page_id'] ) ? $g['withdrawal_page_id'] : 0, 'version' => Liberonda_Privacy_Settings::get( 'general', 'policy_version' ) ) ); Liberonda_Privacy_Settings::update( 'general', array( 'withdrawal_page_id' => 0 ) );` );
	const page = await open( browser, { lang: 'en', viewport: { width: 1360, height: 900 } } );
	const visitor = await browser.newPage( { locale: 'it-IT' } ); // Not open(): here the notice is answered by hand.
	let made = 0;
	try {
		await login( page );
		await page.goto( BASE + '/wp-admin/admin.php?page=liberonda-privacy-requests#form' );
		const box = page.locator( '.lbp-ui-pubform' ).last();
		await box.getByLabel( 'Title of the new page' ).fill( 'Recesso e2e' );
		await box.getByRole( 'button', { name: 'Publish the page' } ).click();
		await box.getByText( 'The form is online' ).waitFor();
		await shot( page, '83-admin-published' );
		const address = await box.locator( 'code' ).innerText();
		made = php( `echo (int) Liberonda_Privacy_Settings::get( 'general', 'withdrawal_page_id' );` );
		await visitor.goto( BASE );
		ok( address === await visitor.locator( 'a.lbp-withdraw-link' ).last().getAttribute( 'href' ), 'the footer links the new page' );
		await visitor.goto( address );
		ok( 1 === await visitor.getByLabel( 'Numero dell’ordine' ).count(), 'the new page shows the form' );

		const notice = visitor.locator( 'lbp-ui .lbp-banner' );
		await visitor.getByRole( 'button', { name: 'Rifiuta tutti' } ).click();
		await visitor.reload();
		await visitor.locator( 'lbp-ui .lbp-launcher' ).waitFor();
		ok( 0 === await notice.count(), 'the choice is remembered' );
		await page.goto( BASE + '/wp-admin/admin.php?page=liberonda-privacy-settings' );
		await page.getByRole( 'button', { name: 'Ask again', exact: true } ).click();
		await shot( page, '84-admin-ask-again' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await page.getByText( 'You have unsaved changes' ).waitFor( { state: 'detached' } );
		await visitor.reload();
		await notice.waitFor();
		ok( ( await notice.innerText() ).includes( 'sono cambiati' ), 'the visitor is asked again and reads why' );
	} finally {
		php( `if ( ${ made } && ${ made } !== ${ was.page } ) { wp_delete_post( ${ made }, true ); } Liberonda_Privacy_Settings::update( 'general', array( 'withdrawal_page_id' => ${ was.page }, 'policy_version' => '${ was.version }' ) ); echo 1;` );
	}
} );

for ( const [ width, height ] of [ [ 1200, 900 ], [ 390, 844 ], [ 390, 600 ] ] ) {
	test( `the cookie notice never covers what is being used, ${ width }x${ height }`, async ( { browser } ) => {
		const context = await browser.newContext( { locale: 'it-IT', viewport: { width, height } } );
		const page = await context.newPage();
		await page.goto( BASE + '/?liberonda_privacy_view=withdrawal' );
		const notice = page.locator( 'lbp-ui .lbp-banner' );
		await notice.waitFor();
		const top = await page.locator( 'h1' ).evaluate( ( e ) => e.getBoundingClientRect().top );
		for ( const field of await page.locator( '.lbp-rq__form :is(input, textarea, button):visible' ).all() ) {
			if ( '-1' === await field.getAttribute( 'tabindex' ) ) {
				continue;
			}
			await field.focus();
			const free = await field.evaluate( ( e ) => {
				const a = e.getBoundingClientRect();
				const b = document.querySelector( 'lbp-ui' ).shadowRoot.querySelector( '.lbp-banner' ).getBoundingClientRect();
				return a.bottom <= b.top || a.top >= b.bottom || a.right <= b.left || a.left >= b.right;
			} );
			ok( free, 'free of the notice: ' + await field.evaluate( ( e ) => e.name || e.textContent ) );
		}
		await page.locator( '.lbp-rq__form button' ).click( { trial: true } );
		await shot( page, `90-notice-${ width }x${ height }` );
		await page.getByRole( 'button', { name: 'Rifiuta tutti' } ).click();
		await page.evaluate( () => window.scrollTo( { top: 0, behavior: 'instant' } ) );
		ok( 0 === await page.locator( 'html > div' ).count() && '' === await page.evaluate( () => document.documentElement.style.scrollPaddingBottom ), 'nothing is left behind' );
		ok( top === await page.locator( 'h1' ).evaluate( ( e ) => e.getBoundingClientRect().top ), 'the page did not move' );
		await context.close();
	} );
}

test.afterAll( async () => {
	php( `
	foreach ( wc_get_orders( array( 'limit' => -1, 'billing_email' => 'maria@${ DOMAIN }' ) ) as $o ) { $o->delete( true ); }
	foreach ( wc_get_orders( array( 'limit' => -1, 'billing_email' => 'luigi@${ DOMAIN }' ) ) as $o ) { $o->delete( true ); }
	wp_delete_post( ${ data.cake }, true );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( ${ data.uid } );
	foreach ( $wpdb->get_results( 'SELECT id, wp_request FROM ' . Liberonda_Privacy_Requests::table() . " WHERE email LIKE '%@${ DOMAIN }'" ) as $r ) { if ( $r->wp_request ) { wp_delete_post( $r->wp_request, true ); } $wpdb->delete( Liberonda_Privacy_Requests::table(), array( 'id' => $r->id ) ); }
	foreach ( array( 'maria', 'luigi' ) as $n ) { $wpdb->delete( Liberonda_Privacy_Records::table(), array( 'subject' => Liberonda_Privacy_Records::subject( $n . '@${ DOMAIN }' ) ) ); }
	echo 1;` );
	cli( [ 'rm', '-f', MU ] );
	await forget(); // Last, because deleting the customer sends an e-mail too.
} );
