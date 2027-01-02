/**
 * Every form plugin in a real browser: refused without the mandatory tick (by
 * the page and by the server), accepted with it, proof stored, lists filled.
 * Needs tests/env/setup.sh and seed.sh. LIBERONDA_PRIVACY_SHOTS=<folder> saves screenshots.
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
const shot = ( page, name ) => process.env.LIBERONDA_PRIVACY_SHOTS && page.screenshot( { path: path.join( process.env.LIBERONDA_PRIVACY_SHOTS, name + '.png' ), fullPage: true } );
const byEmail = ( email ) => php( `$out = array(); foreach ( Liberonda_Privacy_Records::for_subject( '${ email }' ) as $r ) { $out[ $r['item'] ][] = $r['action'] . '@' . $r['source'] . ':' . $r['source_id']; } return $out;` );
const MESSAGE = 'Spunta la casella sulla privacy per proseguire.';
// Only for accounts made on the local test site.
const PASSWORD = 'Prova-Modulo-2026!';
const PLACES = [ 'cf7', 'wpforms', 'ninja_forms', 'fluentform', 'forminator', 'formidable', 'everest_forms', 'arforms', 'sureforms', 'jetpack_forms', 'liberonda-forms', 'ultimate_member', 'mc4wp', 'mailpoet', 'newsletter', 'comments', 'registration', 'custom' ];

/** Text fields of a form by what they are for, whatever their names. */
const fill = async ( form, email ) => {
	for ( const field of await form.locator( 'input:visible, textarea:visible' ).all() ) {
		const type = await field.evaluate( ( e ) => e.tagName === 'TEXTAREA' ? 'textarea' : e.type );
		const hint = await field.evaluate( ( e ) => ( e.name + ' ' + e.id + ' ' + ( e.dataset.key || '' ) + ' ' + ( e.closest( 'label, .nf-field, .arfformfield' ) || e ).textContent ) );
		if ( type === 'email' || ( type === 'text' && /e-?mail/i.test( hint ) ) ) {
			await field.fill( email );
		} else if ( type === 'password' ) {
			await field.fill( PASSWORD );
		} else if ( type === 'text' ) {
			await field.fill( /user_login/.test( hint ) ? email.split( '@' )[ 0 ].replace( /\W/g, '' ).slice( -20 ) : 'Anna' );
		} else if ( type === 'textarea' ) {
			await field.fill( 'Testo di prova ' + email );
		}
	}
};

const arformsAjax = ( on ) => php( `global $arformsmain; $arformsmain->arforms_update_settings( 'form_submit_type', ${ on }, 'general_settings' ); return true;` );

const FORMS = [
	{ name: 'Contact Form 7', at: '/prova-cf7/', form: 'form.wpcf7-form >> nth=0', source: 'cf7', done: '.wpcf7-form.sent' },
	{ name: 'Contact Form 7 with form-tag', at: '/prova-cf7/', form: 'form.wpcf7-form >> nth=1', source: 'cf7', done: '.wpcf7-form.sent' },
	{ name: 'WPForms', at: '/prova-wpforms/', form: 'form.wpforms-form >> nth=0', source: 'wpforms', done: '.wpforms-confirmation-container-full' },
	{ name: 'WPForms without AJAX', at: '/prova-wpforms/', form: 'form.wpforms-form >> nth=1', source: 'wpforms', done: '.wpforms-confirmation-container-full' },
	{ name: 'Ninja Forms', at: '/prova-ninja/', form: '.nf-form-cont form', source: 'ninja_forms', done: '.nf-response-msg >> text=/./' },
	{ name: 'Fluent Forms', at: '/prova-fluent/', form: 'form.frm-fluent-form', source: 'fluentform', done: '.ff-message-success' },
	{ name: 'Forminator', at: '/prova-forminator/', form: 'form.forminator-custom-form >> nth=0', source: 'forminator', done: '.forminator-response-message.forminator-success' },
	{ name: 'Forminator with pages', at: '/prova-forminator/', form: 'form.forminator-custom-form >> nth=1', source: 'forminator', done: '.forminator-response-message.forminator-success', next: '.forminator-button-next' },
	{ name: 'Formidable', at: '/prova-formidable/', form: 'form.frm-show-form', source: 'formidable', done: '.frm_message' },
	{ name: 'Everest Forms', at: '/prova-everest/', form: 'form.everest-form', source: 'everest_forms', done: '.everest-forms-notice--success' },
	// A form sent within three seconds is spam to this host.
	{ name: 'ARForms', at: '/e2e-arforms/', form: 'form.arfliteshowmainform >> nth=0', source: 'arforms', done: '#arf_message_success', wait: 3500, needs: 'arforms', before: () => arformsAjax( 1 ) },
	{ name: 'ARForms, second on the page', at: '/e2e-arforms/', form: 'form.arfliteshowmainform >> nth=1', source: 'arforms', done: '#arf_message_success', wait: 3500, needs: 'arforms', before: () => arformsAjax( 1 ) },
	{ name: 'ARForms without AJAX', at: '/e2e-arforms/', form: 'form.arfliteshowmainform >> nth=0', source: 'arforms', done: '#arf_message_success', wait: 3500, needs: 'arforms', before: () => arformsAjax( 0 ) },
	{ name: 'SureForms', at: '/prova-sureforms/', form: 'form.srfm-form', source: 'sureforms', done: '.srfm-success-box >> text=/./' },
	{ name: 'Jetpack Forms', at: '/prova-jetpack/', form: 'form.contact-form', source: 'jetpack_forms', done: '.contact-form-submission:visible, .contact-form-ajax-submission:visible' },
	{ name: 'Liberonda Forms', at: '/e2e-liberonda-forms/', form: 'form.lbf-form', source: 'liberonda-forms', done: '.lbf-confirmation', needs: 'liberonda-forms' },
	{ name: 'Ultimate Member', at: '/prova-ultimate-member/', form: '.um-register form', source: 'ultimate_member', done: null },
	// The test site cannot send mail, so MailPoet ends with an error about its confirmation message.
	{ name: 'MailPoet', at: '/prova-mailpoet/', form: 'form.mailpoet_form', source: 'mailpoet', done: null },
	{ name: 'Newsletter', at: '/prova-newsletter/', form: '.tnp-subscription form', source: 'newsletter', done: null },
	{ name: 'Comments', at: null, form: '#commentform', source: 'comments', done: null },
	{ name: 'WordPress registration', at: '/wp-login.php?action=register', form: '#registerform', source: 'registration', done: '#login .message, #login .notice' },
	{ name: 'Plain HTML form', at: '/prova-modulo-html/', form: 'form[action*="liberonda_privacy_demo"]', source: 'custom', done: null },
];

const submitButton = ( form ) => form.locator( '[type=submit]:visible, .arf_submit_btn:visible, .forminator-button-submit:visible, .nf-element[type=button]:visible, button.srfm-submit-button:visible, button.wp-block-button__link:visible' ).last();

const HELPER = 'lbp-e2e-forms.php';
let lists;
test.use( { locale: 'it-IT', viewport: { width: 1000, height: 900 } } );

// The items exist only for requests with our cookie, so other work on the site is not disturbed.
test.beforeAll( () => {
	lists = php( `
		$lists = array( 'mailpoet' => key( Liberonda_Privacy_Integrations::get( 'mailpoet' )->lists() ), 'fluentcrm' => key( Liberonda_Privacy_Integrations::get( 'fluentcrm' )->lists() ), 'newsletter' => 'all' );
		$all = array_map( function ( $k ) { return $k . ':*'; }, explode( ',', '${ PLACES.join( ',' ) }' ) );
		$connect = array();
		foreach ( $lists as $k => $l ) { $connect[] = array( 'provider' => $k, 'list' => (string) $l ); }
		$items = array(
			Liberonda_Privacy_Consents::sanitize( array( 'id' => 'e2e_privacy', 'title' => 'E2E privacy', 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'checkbox', 'required' => true, 'locations' => $all, 'label' => array( 'it_IT' => 'Ho letto l’[informativa privacy](privacy).' ), 'error' => array( 'it_IT' => '${ MESSAGE }' ) ) ),
			Liberonda_Privacy_Consents::sanitize( array( 'id' => 'e2e_news', 'title' => 'E2E news', 'kind' => 'consent', 'purpose' => 'marketing', 'locations' => $all, 'connect' => $connect, 'label' => array( 'it_IT' => 'Voglio ricevere novità e offerte via email.' ) ) ),
			Liberonda_Privacy_Consents::sanitize( array( 'id' => 'e2e_note', 'title' => 'E2E note', 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'text', 'locations' => $all, 'label' => array( 'it_IT' => 'Usiamo i dati per risponderti.', 'en_US' => 'We use the data to answer you.' ) ) ),
		);
		wp_mkdir_p( WPMU_PLUGIN_DIR );
		file_put_contents( WPMU_PLUGIN_DIR . '/${ HELPER }', '<?php if ( isset( $_COOKIE["liberonda_privacy_e2e_forms"] ) ) { add_filter( "pre_option_liberonda_privacy_consents", function () { return json_decode( base64_decode( "' . base64_encode( wp_json_encode( $items ) ) . '" ), true ); } );
			// All tests come from one address: MailPoet would ask for a CAPTCHA and for longer and longer waits.
			add_filter( "mailpoet_subscription_captcha_recipient_limit", function () { return 99; } );
			add_filter( "mailpoet_subscription_captcha_window", "__return_zero" );
			add_filter( "mailpoet_behavioral_signals_looks_human", "__return_true" );
			add_filter( "mailpoet_subscription_limit_enabled", "__return_false" );
			// A browser driven by a program ends in quarantine: right for Liberonda Forms, not for this test.
			add_filter( "liberonda_forms_spam_reasons", "__return_empty_array" ); }' );
		$post = wp_insert_post( array( 'post_title' => 'E2E comments', 'post_name' => 'e2e-comments', 'post_status' => 'publish', 'comment_status' => 'open' ) );
		// ARForms has no way to make a form from code, so its shortest template is lent to the test.
		$arforms = 0;
		$template = null;
		if ( Liberonda_Privacy_Integrations::get( 'arforms' ) ) {
			$template = $wpdb->get_row( "SELECT f.id, f.arf_is_lite_form FROM {$wpdb->prefix}arf_forms f JOIN {$wpdb->prefix}arf_fields e ON e.form_id = f.id WHERE f.is_template = 1 GROUP BY f.id, f.arf_is_lite_form HAVING SUM( e.type = 'email' ) > 0 ORDER BY COUNT( * ) LIMIT 1" );
		}
		if ( $template ) {
			$wpdb->update( $wpdb->prefix . 'arf_forms', array( 'is_template' => 0, 'arf_is_lite_form' => 1 ), array( 'id' => $template->id ) );
			$arforms = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'E2E ARForms', 'post_name' => 'e2e-arforms', 'post_status' => 'publish', 'post_content' => str_repeat( "[ARForms id={$template->id}]\n\n", 2 ) ) );
		}
		$liberonda_forms = 0;
		$of_form = 0;
		if ( Liberonda_Privacy_Integrations::get( 'liberonda-forms' ) && class_exists( 'Liberonda\\Forms\\Api\\Forms' ) ) {
			$of_form = \\Liberonda\\Forms\\Api\\Forms::create( array( 'title' => 'E2E Liberonda Forms', 'language' => 'it_IT', 'fields' => array( array( 'key' => 'nome', 'type' => 'text', 'label' => 'Nome', 'required' => true ), array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true ), array( 'key' => 'testo', 'type' => 'textarea', 'label' => 'Messaggio' ) ) ) )['id'];
			\\Liberonda\\Forms\\Api\\Forms::publish( $of_form );
			$liberonda_forms = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'E2E Liberonda Forms', 'post_name' => 'e2e-liberonda-forms', 'post_status' => 'publish', 'post_content' => '[liberonda-forms id="' . $of_form . '"]' ) );
		}
		return $lists + array( 'liberonda-forms' => $liberonda_forms, 'of_form' => $of_form, 'arforms' => $arforms, 'template' => $template, 'post' => $post, 'english' => Liberonda_Privacy_Consents::token( $items[2], 'en_US' ) );` );
} );

test.beforeEach( async ( { context } ) => {
	await context.addCookies( [ { name: 'liberonda_privacy_e2e_forms', value: '1', url: URL } ] );
} );

test.afterAll( () => {
	if ( lists.arforms ) {
		arformsAjax( 1 );
		php( `wp_delete_post( ${ lists.arforms }, true ); return $wpdb->update( $wpdb->prefix . 'arf_forms', array( 'is_template' => 1, 'arf_is_lite_form' => ${ Number( lists.template.arf_is_lite_form ) } ), array( 'id' => ${ Number( lists.template.id ) } ) );` );
	}
	if ( lists[ 'liberonda-forms' ] ) {
		php( `wp_delete_post( ${ lists[ 'liberonda-forms' ] }, true ); return \\Liberonda\\Forms\\Forms::delete( ${ lists.of_form } );` );
	}
	php( `wp_delete_post( ${ lists.post }, true ); return unlink( WPMU_PLUGIN_DIR . '/${ HELPER }' );` );
} );

const open = async ( page, f, email ) => {
	test.skip( !! f.needs && ! lists[ f.needs ], f.name + ' is not active on this site' );
	if ( f.before ) {
		f.before();
	}
	// The cookie notice would cover the buttons.
	await page.route( /public\/consent(\.min)?\.js/, ( r ) => r.abort() );
	await page.goto( URL + ( f.at || '/?p=' + lists.post ) );
	const form = page.locator( f.form ).first();
	await form.locator( '[data-lbp-item="e2e_privacy"]' ).waitFor( { state: 'attached' } );
	if ( f.next ) {
		await fill( form, email );
		await expect( form.locator( '[data-lbp-item="e2e_privacy"]' ) ).toBeHidden();
		await form.locator( f.next ).first().click();
	}
	await fill( form, email );
	if ( f.wait ) {
		await page.waitForTimeout( f.wait );
	}
	return form;
};

for ( const f of FORMS ) {
	const slug = f.name.toLowerCase().replace( /\W+/g, '-' );
	const email = ( part ) => `${ slug }.${ part }.${ Date.now() }@example.com`;

	test( `${ f.name }: refused in the page`, async ( { page } ) => {
		const to = email( 'a' );
		const form = await open( page, f, to );
		// The boxes come right before the button and are never ticked in advance.
		await expect( form.locator( '.lbp-consent__input:checked' ) ).toHaveCount( 0 );
		await expect( form.locator( '[data-lbp-item="e2e_privacy"]' ) ).toHaveCount( 1 );
		const box = await form.locator( '.lbp-consents' ).boundingBox();
		const button = await submitButton( form ).boundingBox();
		expect( box.y + box.height ).toBeLessThanOrEqual( button.y + 1 );
		await submitButton( form ).click();
		await expect( form.getByText( MESSAGE ).locator( 'visible=true' ).first() ).toBeVisible( { timeout: 30000 } );
		await page.waitForTimeout( 1200 );
		await shot( page, slug + '-1-page' );
		expect( byEmail( to ) ).toEqual( [] );
	} );

	test( `${ f.name }: refused by the server`, async ( { page } ) => {
		const to = email( 'b' );
		await page.route( /public\/forms(\.min)?\.js/, ( r ) => r.abort() );
		const form = await open( page, f, to );
		await form.locator( '.lbp-consent__input' ).evaluateAll( ( all ) => all.forEach( ( e ) => {
			e.required = false;
			e.removeAttribute( 'data-msg-required' );
			// ARForms looked at "required" when the page was loaded.
			e.dataset.jqvalidate = 'false';
		} ) );
		await page.waitForTimeout( 2100 );
		await submitButton( form ).click();
		await expect( page.getByText( MESSAGE ).locator( 'visible=true' ).first() ).toBeVisible( { timeout: 30000 } );
		await shot( page, slug + '-2-server' );
		expect( byEmail( to ) ).toEqual( [] );
	} );

	test( `${ f.name }: accepted and recorded`, async ( { page } ) => {
		const to = email( 'c' );
		const form = await open( page, f, to );
		await submitButton( form ).click();
		await page.waitForTimeout( 1500 );
		if ( ! await form.locator( '.lbp-consent__input' ).count() ) {
			throw new Error( 'the form went away without the mandatory tick' );
		}
		// Correcting the mistake must be enough to go on.
		for ( const box of await form.locator( '.lbp-consent__input' ).all() ) {
			await box.check();
		}
		// Hosts that reload the page empty the password.
		for ( const field of await form.locator( 'input[type=password]:visible' ).all() ) {
			await field.fill( PASSWORD );
		}
		// The hidden list of texts must arrive as it is: pretend the note was read in English.
		await form.locator( '.lbp-consents__seen' ).evaluateAll( ( all, token ) => all.forEach( ( e ) => {
			e.value = e.value.replace( /e2e_note=\S+/, 'e2e_note=' + token );
		} ), lists.english );
		await shot( page, slug + '-3-ticked' );
		await submitButton( form ).click();
		if ( f.done ) {
			await page.locator( f.done ).first().waitFor( { timeout: 60000 } );
		} else {
			await page.waitForTimeout( 5000 );
		}
		await shot( page, slug + '-4-done' );
		const rows = byEmail( to );
		expect( rows.e2e_privacy ).toEqual( [ expect.stringMatching( new RegExp( `^given@${ f.source }:` ) ) ] );
		expect( rows.e2e_news ).toEqual( [ expect.stringMatching( new RegExp( `^given@${ f.source }:` ) ) ] );
		const texts = php( `return wp_list_pluck( Liberonda_Privacy_Records::for_subject( '${ to }' ), 'text', 'item' );` );
		expect( texts.e2e_note ).toBe( 'We use the data to answer you.' );
		expect( texts.e2e_news ).toBe( 'Voglio ricevere novità e offerte via email.' );
		const on = php( `
			$mp = \\MailPoet\\API\\API::MP( 'v1' )->getSubscriber( '${ to }' );
			$fc = FluentCrmApi( 'contacts' )->getContact( '${ to }' );
			$nl = Newsletter::instance()->get_user( '${ to }' );
			return array( 'mailpoet' => array( $mp['status'], array_column( $mp['subscriptions'], 'segment_id' ) ), 'fluentcrm' => array( $fc->status, $fc->lists->pluck( 'id' )->toArray() ), 'newsletter' => $nl ? $nl->status : null );` );
		expect( on.mailpoet[ 0 ] ).toBe( 'unconfirmed' );
		expect( on.mailpoet[ 1 ].map( String ) ).toContain( String( lists.mailpoet ) );
		expect( on.fluentcrm[ 0 ] ).toBe( 'pending' );
		expect( on.fluentcrm[ 1 ].map( String ) ).toContain( String( lists.fluentcrm ) );
		expect( on.newsletter ).toBe( 'S' );
	} );
}
