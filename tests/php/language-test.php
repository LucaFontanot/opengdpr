<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/language-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wpog_sandbox( array( 'wpog_texts', 'wpog_services', 'wpog_profile', 'wpog_documents', 'wpog_general' ), array( 'wpog_texts', 'wpog_documents' ) );

// Invented translations, so that the test does not depend on the real files.
add_filter( 'wpog_visitor_texts', function ( $texts, $lang ) {
	if ( 'de' === $lang ) {
		return array(
			'Privacy policy'              => 'DE-Datenschutz',
			'Who processes your data'     => 'DE-Verantwortlicher',
			'Withdraw from contract here' => 'DE-Widerruf',
			'December'                    => 'Dezember',
			'{day} {month} {year}'        => '{day}. {month} {year}',
			'{n} months'                  => array( '{n} Monat', '{n} Monate' ),
			'Germany'                     => 'Deutschland',
			'GDPR'                        => 'DSGVO',
			'your consent (Article 6(1)(a) {gdpr})' => 'Ihre Einwilligung (Art. 6 Abs. 1 lit. a {gdpr})',
			'until deleted'               => 'bis zur Löschung',
			'Translates pages automatically.' => 'DE-Übersetzt',
			'I would like to receive news and offers from {company} by email. I can withdraw my consent at any time using the link in every email.' => 'DE-Newsletter {company}',
		);
	}
	if ( 'pl' === $lang ) {
		return array( '{n} months' => array( '{n} miesiąc', '{n} miesiące', '{n} miesięcy' ) );
	}
	return 'fr' === $lang ? array( '{n} months' => array( '{n} F1', '{n} F2' ) ) : ( 'nl' === $lang ? array() : $texts );
}, 10, 2 );
WPOG_Language::flush();

$page = '';
add_filter( 'pre_determine_locale', function ( $locale ) use ( &$page ) {
	return $page ? $page : $locale;
} );
/** Show the page in a language, as a multilingual plugin would. */
$read_in = function ( $locale ) use ( &$page ) {
	$page = $locale;
	unload_textdomain( 'opengdpr', true );
	WPOG_Core::load_textdomain();
	WPOG_Services::flush();
	WPOG_Documents::flush();
};

/* Which language */
foreach ( array( 'de_AT' => 'de', 'de_DE_formal' => 'de', 'pt_BR' => 'pt', 'fil' => 'fil', 'en_GB' => 'en', '' => 'en', '../x' => 'en' ) as $locale => $code ) {
	wpog_eq( $code, WPOG_Language::code( $locale ), "language of '$locale'" );
}
wpog_eq( 'de', WPOG_Language::used( 'de_CH' ), 'a variant uses the texts of its language' );
wpog_eq( 'en', WPOG_Language::used( 'nl_NL' ), 'a language without texts is English' );

/* One text */
foreach ( array( 'de_DE', 'de_AT', 'de_CH', 'de_DE_formal' ) as $locale ) {
	wpog_eq( 'DE-Widerruf', WPOG_Texts::get( 'wd_button', $locale ), "text for $locale" );
}
wpog_eq( 'Recedere dal contratto qui', WPOG_Texts::get( 'wd_button', 'it_CH' ), 'Italian variant' );
wpog_eq( 'Withdraw from contract here', WPOG_Texts::get( 'wd_button', 'nl_BE' ), 'no translations: English' );
wpog_eq( 'Confirm withdrawal', WPOG_Texts::get( 'wd_confirm', 'de_DE' ), 'one missing translation: English' );
update_option( 'wpog_texts', array( 'de_DE' => array( 'wd_confirm' => 'Own text' ) ) );
wpog_eq( 'Own text', WPOG_Texts::get( 'wd_confirm', 'de_AT' ), 'the text of the administrator wins, in variants too' );
WPOG_Texts::save( 'de_DE', array( 'wd_button' => 'DE-Widerruf' ) );
wpog_ok( ! isset( get_option( 'wpog_texts' )['de_DE']['wd_button'] ), 'a text equal to the translation is not stored' );

/* Numbers, dates, names */
$months = function ( $n, $locale ) {
	return WPOG_Language::plural( $n, array( '{n} mese', '{n} mesi' ), array( '{n} month', '{n} months' ), $locale );
};
foreach ( array( array( 1, 'de', '1 Monat' ), array( 24, 'de', '24 Monate' ), array( 1, 'pl', '1 miesiąc' ), array( 3, 'pl', '3 miesiące' ), array( 12, 'pl', '12 miesięcy' ), array( 22, 'pl', '22 miesiące' ), array( 21, 'pl', '21 miesięcy' ), array( 0, 'fr', '0 F1' ), array( 2, 'fr', '2 F2' ), array( 1, 'it', '1 mese' ), array( 2, 'nl', '2 months' ) ) as $c ) {
	wpog_eq( $c[2], $months( $c[0], $c[1] ), "$c[0] in $c[1]" );
}
wpog_eq( '25. Dezember 2026', WPOG_Request_Dates::format( '2026-12-25 10:00:00', 'de_AT' ), 'German date' );
wpog_eq( '25/12/2026', WPOG_Request_Dates::format( '2026-12-25 10:00:00', 'it_IT' ), 'Italian date' );
wpog_eq( '25 December 2026', WPOG_Request_Dates::format( '2026-12-25 10:00:00', 'nl_NL' ), 'untranslated date' );
wpog_eq( '13 Monate', WPOG_Services::duration( '13 months', 'de_AT' ), 'cookie duration' );
wpog_eq( '2 years', WPOG_Services::duration( '2 years', 'de_DE' ), 'cookie duration without translation' );
wpog_eq( 'bis zur Löschung', WPOG_Services::duration( 'persistent', 'de_DE' ), 'browser storage' );
wpog_eq( 'DE-Übersetzt', WPOG_Services::purpose( 'google-translate', 'de_AT' ), 'purpose of a service' );

/* Documents: the language changes, the law does not */
$country = function ( $code ) {
	WPOG_Settings::update( 'profile', array( 'country' => $code ) );
	WPOG_Documents::flush();
	WPOG_Facts::flush();
};
$country( 'IT' );
$f = new WPOG_Facts( 'de_AT' );
wpog_eq( 'de', $f->lang, 'language of a document' );
wpog_eq( 'IT', $f->regime, 'the law follows the country of the business' );
wpog_ok( false !== strpos( $f->authority(), 'garanteprivacy.it' ), 'so does the authority' );
wpog_eq( 14, $f->digital_age(), 'and the age limit' );
wpog_eq( '1er January 2027', WPOG_Language::date( new DateTimeImmutable( '2027-01-01' ), 'fr_FR' ), 'French first day of the month' );
wpog_eq( '2 January 2027', WPOG_Language::date( new DateTimeImmutable( '2027-01-02' ), 'fr_FR' ), 'the other days as they are' );
$country( 'ES' );
wpog_eq( 14, ( new WPOG_Facts( 'es_ES' ) )->digital_age(), 'Spain: 14 as well' );
$country( 'NL' );
wpog_eq( 16, ( new WPOG_Facts( 'nl_NL' ) )->digital_age(), 'elsewhere the general limit' );
wpog_eq( 'Deutschland', $f->country_name( 'DE' ), 'country name' );
wpog_eq( 'Ihre Einwilligung (Art. 6 Abs. 1 lit. a DSGVO)', $f->t( '', 'your consent (Article 6(1)(a) {gdpr})' ), 'name of the regulation' );
$country( 'DE' );
foreach ( array( 'privacy', 'cookie', 'terms', 'withdrawal' ) as $type ) {
	foreach ( WPOG_Documents::sections( $type, 'en_US' ) as $s ) {
		wpog_ok( ! preg_match( '/Italian|Legislative Decree|UK GDPR|PECR/', $s['body'] . $s['required'] ), "no Italian or British law for a German business: $type, {$s['id']}" );
	}
}

/* A page switched to another language */
$read_in( 'de_AT' );
$html = WPOG_Documents::render( 'privacy' );
wpog_eq( WPOG_Texts::locales()[0], WPOG_Documents::locale( 'ja' ), 'a language we do not have: the one of the site' );
wpog_eq( 'DE-Datenschutz', WPOG_Documents::title( 'privacy', 'de_AT' ), 'title of the switched page' );
wpog_ok( false !== strpos( $html, 'lang="de"' ), 'the document says its language' );
wpog_ok( false !== strpos( $html, 'DE-Verantwortlicher' ) && false !== strpos( $html, 'Your rights' ), 'translated and missing texts together' );
wpog_eq( 'DE-Newsletter', substr( WPOG_Consents::localized( array( 'label' => array( 'de_DE' => 'DE-Newsletter', 'en_US' => 'x' ) ), 'label' ), 0, 13 ), 'consent box of the switched page' );

/* New consent boxes in the languages of the site */
wpog_eq( array( 'it_IT', 'en_US' ), array_slice( array_keys( WPOG_Presets::get( 'marketing_forms' )['label'] ), 0, 2 ), 'Italian and English are always there' );
$site = function () {
	return 'de_AT';
};
add_filter( 'pre_option_WPLANG', $site );
WPOG_Languages::flush();
wpog_eq( 'DE-Newsletter {company}', WPOG_Presets::get( 'marketing_forms' )['label']['de_AT'], 'a box in the language of the site' );
wpog_ok( ! isset( WPOG_Presets::get( 'privacy_forms' )['label']['de_AT'] ), 'no copy of the English text under another language' );
remove_filter( 'pre_option_WPLANG', $site );
WPOG_Languages::flush();

/* Administrator: files of the language for regional variants */
$read_in( 'it_CH' );
wpog_eq( 'Informativa privacy', __( 'Privacy policy', 'opengdpr' ), 'texts of the administrator' );
wpog_eq( 'opengdpr-it_IT.json', basename( WPOG_Language::file( 'it_CH', '.json' ) ), 'texts of the screens' );
wpog_eq( 'opengdpr-it_IT-wpog-checkout-block-editor.json', basename( WPOG_Language::script_file( false, 'wpog-checkout-block-editor', 'opengdpr' ) ), 'texts of the block editor' );
wpog_eq( '', WPOG_Language::file( 'ja', '.json' ), 'no file for an unknown language' );
wpog_eq( '/x/other-it_CH.mo', WPOG_Language::mofile( '/x/other-it_CH.mo', 'other' ), 'other plugins are left alone' );

/* Order button: the wording of each language is recognised as clear */
$fixed = json_decode( file_get_contents( WPOG_PLUGIN_DIR . 'tools/fixed-wording.json' ), true );
foreach ( $fixed['Order with obligation to pay'] as $lang => $text ) {
	wpog_ok( WPOG_Order_Button::is_clear( $text ), "order button in $lang" );
}

$read_in( '' );
wpog_eq( 'Ångra avtalet här', WPOG_Language::translate( 'Withdraw from contract here', 'sv_SE' ), 'buttons set by law, also in languages without other texts' );
wpog_eq( 'en', WPOG_Language::used( 'sv_SE' ), 'the rest stays in English' );
foreach ( WPOG_Language::labels()['Order with obligation to pay'] as $lang => $text ) {
	wpog_ok( WPOG_Order_Button::is_clear( $text ), "order button in $lang" );
}
wpog_ok( ! WPOG_Order_Button::is_clear( 'Beställ' ), 'other words are for a person to read' );

wpog_done();
