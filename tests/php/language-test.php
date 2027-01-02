<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/language-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

liberonda_privacy_sandbox( array( 'liberonda_privacy_texts', 'liberonda_privacy_services', 'liberonda_privacy_profile', 'liberonda_privacy_documents', 'liberonda_privacy_general' ), array( 'liberonda_privacy_texts', 'liberonda_privacy_documents' ) );

// Invented translations, so that the test does not depend on the real files.
add_filter( 'liberonda_privacy_visitor_texts', function ( $texts, $lang ) {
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
Liberonda_Privacy_Language::flush();

$page = '';
add_filter( 'pre_determine_locale', function ( $locale ) use ( &$page ) {
	return $page ? $page : $locale;
} );
/** Show the page in a language, as a multilingual plugin would. */
$read_in = function ( $locale ) use ( &$page ) {
	$page = $locale;
	unload_textdomain( 'liberonda-privacy', true );
	Liberonda_Privacy_Core::load_textdomain();
	Liberonda_Privacy_Services::flush();
	Liberonda_Privacy_Documents::flush();
};

/* Which language */
foreach ( array( 'de_AT' => 'de', 'de_DE_formal' => 'de', 'pt_BR' => 'pt', 'fil' => 'fil', 'en_GB' => 'en', '' => 'en', '../x' => 'en' ) as $locale => $code ) {
	liberonda_privacy_eq( $code, Liberonda_Privacy_Language::code( $locale ), "language of '$locale'" );
}
liberonda_privacy_eq( 'de', Liberonda_Privacy_Language::used( 'de_CH' ), 'a variant uses the texts of its language' );
liberonda_privacy_eq( 'en', Liberonda_Privacy_Language::used( 'nl_NL' ), 'a language without texts is English' );

/* One text */
foreach ( array( 'de_DE', 'de_AT', 'de_CH', 'de_DE_formal' ) as $locale ) {
	liberonda_privacy_eq( 'DE-Widerruf', Liberonda_Privacy_Texts::get( 'wd_button', $locale ), "text for $locale" );
}
liberonda_privacy_eq( 'Recedere dal contratto qui', Liberonda_Privacy_Texts::get( 'wd_button', 'it_CH' ), 'Italian variant' );
liberonda_privacy_eq( 'Withdraw from contract here', Liberonda_Privacy_Texts::get( 'wd_button', 'nl_BE' ), 'no translations: English' );
liberonda_privacy_eq( 'Confirm withdrawal', Liberonda_Privacy_Texts::get( 'wd_confirm', 'de_DE' ), 'one missing translation: English' );
update_option( 'liberonda_privacy_texts', array( 'de_DE' => array( 'wd_confirm' => 'Own text' ) ) );
liberonda_privacy_eq( 'Own text', Liberonda_Privacy_Texts::get( 'wd_confirm', 'de_AT' ), 'the text of the administrator wins, in variants too' );
Liberonda_Privacy_Texts::save( 'de_DE', array( 'wd_button' => 'DE-Widerruf' ) );
liberonda_privacy_ok( ! isset( get_option( 'liberonda_privacy_texts' )['de_DE']['wd_button'] ), 'a text equal to the translation is not stored' );

/* Numbers, dates, names */
$months = function ( $n, $locale ) {
	return Liberonda_Privacy_Language::plural( $n, array( '{n} mese', '{n} mesi' ), array( '{n} month', '{n} months' ), $locale );
};
foreach ( array( array( 1, 'de', '1 Monat' ), array( 24, 'de', '24 Monate' ), array( 1, 'pl', '1 miesiąc' ), array( 3, 'pl', '3 miesiące' ), array( 12, 'pl', '12 miesięcy' ), array( 22, 'pl', '22 miesiące' ), array( 21, 'pl', '21 miesięcy' ), array( 0, 'fr', '0 F1' ), array( 2, 'fr', '2 F2' ), array( 1, 'it', '1 mese' ), array( 2, 'nl', '2 months' ) ) as $c ) {
	liberonda_privacy_eq( $c[2], $months( $c[0], $c[1] ), "$c[0] in $c[1]" );
}
liberonda_privacy_eq( '25. Dezember 2026', Liberonda_Privacy_Request_Dates::format( '2026-12-25 10:00:00', 'de_AT' ), 'German date' );
liberonda_privacy_eq( '25/12/2026', Liberonda_Privacy_Request_Dates::format( '2026-12-25 10:00:00', 'it_IT' ), 'Italian date' );
liberonda_privacy_eq( '25 December 2026', Liberonda_Privacy_Request_Dates::format( '2026-12-25 10:00:00', 'nl_NL' ), 'untranslated date' );
liberonda_privacy_eq( '13 Monate', Liberonda_Privacy_Services::duration( '13 months', 'de_AT' ), 'cookie duration' );
liberonda_privacy_eq( '2 years', Liberonda_Privacy_Services::duration( '2 years', 'de_DE' ), 'cookie duration without translation' );
liberonda_privacy_eq( 'bis zur Löschung', Liberonda_Privacy_Services::duration( 'persistent', 'de_DE' ), 'browser storage' );
liberonda_privacy_eq( 'DE-Übersetzt', Liberonda_Privacy_Services::purpose( 'google-translate', 'de_AT' ), 'purpose of a service' );

/* Documents: the language changes, the law does not */
$country = function ( $code ) {
	Liberonda_Privacy_Settings::update( 'profile', array( 'country' => $code ) );
	Liberonda_Privacy_Documents::flush();
	Liberonda_Privacy_Facts::flush();
};
$country( 'IT' );
$f = new Liberonda_Privacy_Facts( 'de_AT' );
liberonda_privacy_eq( 'de', $f->lang, 'language of a document' );
liberonda_privacy_eq( 'IT', $f->regime, 'the law follows the country of the business' );
liberonda_privacy_ok( false !== strpos( $f->authority(), 'garanteprivacy.it' ), 'so does the authority' );
liberonda_privacy_eq( 14, $f->digital_age(), 'and the age limit' );
liberonda_privacy_eq( '1er January 2027', Liberonda_Privacy_Language::date( new DateTimeImmutable( '2027-01-01' ), 'fr_FR' ), 'French first day of the month' );
liberonda_privacy_eq( '2 January 2027', Liberonda_Privacy_Language::date( new DateTimeImmutable( '2027-01-02' ), 'fr_FR' ), 'the other days as they are' );
$country( 'ES' );
liberonda_privacy_eq( 14, ( new Liberonda_Privacy_Facts( 'es_ES' ) )->digital_age(), 'Spain: 14 as well' );
$country( 'NL' );
liberonda_privacy_eq( 16, ( new Liberonda_Privacy_Facts( 'nl_NL' ) )->digital_age(), 'elsewhere the general limit' );
liberonda_privacy_eq( 'Deutschland', $f->country_name( 'DE' ), 'country name' );
liberonda_privacy_eq( 'Ihre Einwilligung (Art. 6 Abs. 1 lit. a DSGVO)', $f->t( '', 'your consent (Article 6(1)(a) {gdpr})' ), 'name of the regulation' );
$country( 'DE' );
foreach ( array( 'privacy', 'cookie', 'terms', 'withdrawal' ) as $type ) {
	foreach ( Liberonda_Privacy_Documents::sections( $type, 'en_US' ) as $s ) {
		liberonda_privacy_ok( ! preg_match( '/Italian|Legislative Decree|UK GDPR|PECR/', $s['body'] . $s['required'] ), "no Italian or British law for a German business: $type, {$s['id']}" );
	}
}

/* A page switched to another language */
$read_in( 'de_AT' );
$html = Liberonda_Privacy_Documents::render( 'privacy' );
liberonda_privacy_eq( Liberonda_Privacy_Texts::locales()[0], Liberonda_Privacy_Documents::locale( 'ja' ), 'a language we do not have: the one of the site' );
liberonda_privacy_eq( 'DE-Datenschutz', Liberonda_Privacy_Documents::title( 'privacy', 'de_AT' ), 'title of the switched page' );
liberonda_privacy_ok( false !== strpos( $html, 'lang="de"' ), 'the document says its language' );
liberonda_privacy_ok( false !== strpos( $html, 'DE-Verantwortlicher' ) && false !== strpos( $html, 'Your rights' ), 'translated and missing texts together' );
liberonda_privacy_eq( 'DE-Newsletter', substr( Liberonda_Privacy_Consents::localized( array( 'label' => array( 'de_DE' => 'DE-Newsletter', 'en_US' => 'x' ) ), 'label' ), 0, 13 ), 'consent box of the switched page' );

/* New consent boxes in the languages of the site */
liberonda_privacy_eq( array( 'it_IT', 'en_US' ), array_slice( array_keys( Liberonda_Privacy_Presets::get( 'marketing_forms' )['label'] ), 0, 2 ), 'Italian and English are always there' );
$site = function () {
	return 'de_AT';
};
add_filter( 'pre_option_WPLANG', $site );
Liberonda_Privacy_Languages::flush();
liberonda_privacy_eq( 'DE-Newsletter {company}', Liberonda_Privacy_Presets::get( 'marketing_forms' )['label']['de_AT'], 'a box in the language of the site' );
liberonda_privacy_ok( ! isset( Liberonda_Privacy_Presets::get( 'privacy_forms' )['label']['de_AT'] ), 'no copy of the English text under another language' );
remove_filter( 'pre_option_WPLANG', $site );
Liberonda_Privacy_Languages::flush();

/* Administrator: files of the language for regional variants */
$read_in( 'it_CH' );
liberonda_privacy_eq( 'Informativa privacy', __( 'Privacy policy', 'liberonda-privacy' ), 'texts of the administrator' );
liberonda_privacy_eq( 'liberonda-privacy-it_IT.json', basename( Liberonda_Privacy_Language::file( 'it_CH', '.json' ) ), 'texts of the screens' );
liberonda_privacy_eq( 'liberonda-privacy-it_IT-liberonda_privacy_checkout_block_editor.json', basename( Liberonda_Privacy_Language::script_file( false, 'liberonda_privacy_checkout_block_editor', 'liberonda-privacy' ) ), 'texts of the block editor' );
liberonda_privacy_eq( '', Liberonda_Privacy_Language::file( 'ja', '.json' ), 'no file for an unknown language' );
liberonda_privacy_eq( '/x/other-it_CH.mo', Liberonda_Privacy_Language::mofile( '/x/other-it_CH.mo', 'other' ), 'other plugins are left alone' );

/* Order button: the wording of each language is recognised as clear */
$fixed = json_decode( file_get_contents( LIBERONDA_PRIVACY_PLUGIN_DIR . 'tools/fixed-wording.json' ), true );
foreach ( $fixed['Order with obligation to pay'] as $lang => $text ) {
	liberonda_privacy_ok( Liberonda_Privacy_Order_Button::is_clear( $text ), "order button in $lang" );
}

$read_in( '' );
liberonda_privacy_eq( 'Ångra avtalet här', Liberonda_Privacy_Language::translate( 'Withdraw from contract here', 'sv_SE' ), 'buttons set by law, also in languages without other texts' );
liberonda_privacy_eq( 'en', Liberonda_Privacy_Language::used( 'sv_SE' ), 'the rest stays in English' );
foreach ( Liberonda_Privacy_Language::labels()['Order with obligation to pay'] as $lang => $text ) {
	liberonda_privacy_ok( Liberonda_Privacy_Order_Button::is_clear( $text ), "order button in $lang" );
}
liberonda_privacy_ok( ! Liberonda_Privacy_Order_Button::is_clear( 'Beställ' ), 'other words are for a person to read' );

liberonda_privacy_done();
