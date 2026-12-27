<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/documents-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wp_set_current_user( 1 );
WPOG_Documents::install();
global $wpdb;
$table   = WPOG_Documents::table();
wpog_sandbox( array( 'wpog_general', 'wpog_profile', 'wpog_services', 'wpog_documents', 'wp_page_for_privacy_policy', 'woocommerce_terms_page_id' ) );
$last_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM $table" );
// Only the pages made here are removed at the end: others may be working on the site.
$made = array();
add_action( 'wp_insert_post', function ( $id, $post, $update ) use ( &$made ) {
	if ( ! $update && 'page' === $post->post_type ) {
		$made[] = $id;
	}
}, 10, 3 );
$rows    = function ( $type ) use ( $wpdb, $table ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE type = %s", $type ) );
};

// Put the site back even if a test breaks off.
register_shutdown_function( function () use ( &$made, $table, $last_id ) {
	global $wpdb;
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id > %d", $last_id ) );
} );

$person = array( 'company' => 'Anna Bianchi', 'address' => 'Via Roma 12', 'postcode' => '40121', 'city' => 'Bologna', 'email' => 'privacy@example.test', 'phone' => '+39 051 0000000', 'vat' => 'IT01234567890', 'hosting_name' => 'Esempio Hosting', 'hosting_country' => 'IT', 'newsletter' => 'yes', 'newsletter_tracking' => 'none' );
$cases  = array(
	'blog'    => array( array( 'country' => 'IT', 'entity' => 'sole' ) + $person, array( 'shop' => false, 'gateways' => array(), 'reviews' => '' ), array( 'privacy', 'cookie' ) ),
	'shop'    => array( array( 'country' => 'IT', 'entity' => 'company', 'sells' => array( 'physical', 'digital', 'services', 'subscriptions' ), 'withdrawal_exceptions' => array( 'custom_made', 'perishable', 'sealed_hygiene', 'sealed_media', 'periodicals', 'dated_services' ), 'activities' => array( 'jobs', 'bookings', 'donations', 'membership', 'phone', 'external' ), 'special_data' => 1, 'profiling' => 1, 'automated' => 1, 'ai_features' => 1, 'soft_optin' => 1, 'minors' => 'yes', 'adr_name' => 'Organismo Esempio', 'adr_url' => 'https://adr.example.test' ) + $person, array( 'shop' => true ), WPOG_Documents::TYPES ),
	'english' => array( array( 'country' => 'GB', 'entity' => 'company', 'hosting_country' => 'GB' ) + $person, array( 'shop' => true ), WPOG_Documents::TYPES ),
	'french'  => array( array( 'country' => 'FR', 'entity' => 'company', 'sells' => array( 'physical', 'digital' ), 'adr_name' => 'Médiateur Exemple', 'adr_address' => '1 rue Exemple, Paris', 'adr_url' => 'https://mediateur.example.test', 'minors' => 'yes' ) + $person, array( 'shop' => true ), WPOG_Documents::TYPES ),
	'german'  => array( array( 'country' => 'DE', 'entity' => 'company', 'hosting_country' => 'US' ) + $person, array( 'shop' => true ), WPOG_Documents::TYPES ),
	'swiss'   => array( array( 'country' => 'CH', 'entity' => 'company', 'eu_rep' => 'Rappresentante UE, Milano' ) + $person, array( 'shop' => true ), WPOG_Documents::TYPES ),
	'b2b'     => array( array( 'country' => 'IT', 'entity' => 'company', 'sells_to' => 'business' ) + $person, array( 'shop' => true ), array( 'terms' ) ),
);
foreach ( $cases as $name => $case ) {
	$inject = function ( $facts ) use ( $case ) {
		return array( 'profile' => $case[0] + WPOG_Schema::defaults( 'profile' ), 'site' => $case[1] + $facts['site'] );
	};
	add_filter( 'wpog_document_facts', $inject );
	foreach ( array( 'it_IT', 'en_US' ) as $locale ) {
		$other = 'it_IT' === $locale ? '/\b(the|your|you|with|which)\b/' : '/\b(della|che|sono|puoi|nostro)\b/';
		foreach ( $case[2] as $type ) {
			WPOG_Documents::flush();
			$f    = new WPOG_Facts( $locale );
			$text = '';
			foreach ( WPOG_Documents::sections( $type, $locale ) as $s ) {
				$text .= $s['title'] . "\n" . $s['body'];
			}
			$label = "$name $type $locale";
			$plain = html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $text ) ), ENT_QUOTES, 'UTF-8' );
			wpog_ok( strlen( $plain ) > 1500, "$label has a full text" );
			wpog_eq( array(), $f->missing( $type ), "$label misses nothing" );
			wpog_ok( ! preg_match( '/\{\w+\}|\]\(|\bundefined\b|\bArray\b|TODO|\.\.(?!\.)|: ?\.|\(\s*\)|, ?,/', $plain, $m ), "$label has no leftovers: " . ( $m ? $m[0] : '' ) );
			wpog_ok( false === strpos( $text, 'consumers/odr' ), "$label does not mention the closed platform" );
			wpog_ok( ! preg_match( '/privacy shield|2010\/87/i', $text ), "$label does not rely on repealed decisions" );
			// Names of services and official forms may be foreign; whole sentences may not.
			wpog_ok( preg_match_all( $other, $plain ) < 3, "$label is written in one language" );
			wpog_ok( '' === force_balance_tags( $text ) || force_balance_tags( $text ) === $text, "$label has balanced markup" );
		}
	}
	remove_filter( 'wpog_document_facts', $inject );
}

// What the law of each country asks, in both languages.
$plain = function ( $type, $profile, $site = array() ) use ( $person ) {
	$inject = function ( $facts ) use ( $profile, $site, $person ) {
		return array( 'profile' => $profile + array( 'entity' => 'company', 'sells' => array( 'physical' ) ) + $person + WPOG_Schema::defaults( 'profile' ), 'site' => $site + array( 'shop' => true ) + $facts['site'] );
	};
	add_filter( 'wpog_document_facts', $inject );
	$out = array();
	foreach ( array( 'it_IT', 'en_US' ) as $locale ) {
		WPOG_Documents::flush();
		$out[] = html_entity_decode( wp_strip_all_tags( implode( "\n", wp_list_pluck( WPOG_Documents::sections( $type, $locale ), 'body' ) ) ), ENT_QUOTES, 'UTF-8' );
	}
	$f = new WPOG_Facts( 'it_IT' );
	remove_filter( 'wpog_document_facts', $inject );
	return array( $out[0], $out[1], $f );
};
$says  = function ( $type, $profile, $it, $en, $label, $not = '', $site = array() ) use ( $plain ) {
	list( $a, $b ) = $plain( $type, $profile, $site );
	wpog_ok( false !== strpos( $a, $it ), "$label (it)" );
	wpog_ok( false !== strpos( $b, $en ), "$label (en)" );
	if ( $not ) {
		wpog_ok( false === strpos( $b, $not ), "$label, and not: $not" );
	}
};
$says( 'terms', array( 'country' => 'IT' ), 'riparato in garanzia la nostra responsabilità dura dodici mesi in più', 'twenty-six months after delivery', 'Italy: guarantee after a repair' );
$says( 'terms', array( 'country' => 'ES' ), 'entro tre anni dalla consegna', 'within three years of delivery', 'Spain: three years', 'within two years' );
$says( 'terms', array( 'country' => 'ES' ), 'entro 15 giorni', 'within 15 days', 'Spain: answer to complaints' );
$says( 'terms', array( 'country' => 'PT' ), 'fino a quattro volte', 'electronic complaints book', 'Portugal: repairs and complaints book' );
$says( 'terms', array( 'country' => 'IE' ), 'fino a sei anni', 'for up to six years', 'Ireland: six years', 'within two years' );
$says( 'terms', array( 'country' => 'NL' ), 'legge olandese', 'Dutch law sets no single period', 'Netherlands: no fixed period', 'within two years' );
$says( 'terms', array( 'country' => 'PL' ), 'entro 14 giorni, per email o su carta', 'the complaint is considered accepted', 'Poland: answer to complaints' );
$says( 'terms', array( 'country' => 'DE', 'adr_takes_part' => 'no' ), 'né disposti a partecipare', 'neither obliged nor willing', 'Germany: no arbitration' );
$says( 'terms', array( 'country' => 'FR', 'adr_name' => 'Médiateur Exemple', 'adr_address' => '1 rue Exemple' ), 'vizi nascosti', 'consumer mediator: Médiateur Exemple, 1 rue Exemple', 'France: mediator and hidden defects' );
$says( 'terms', array( 'country' => 'GR' ), 'salvo periodi più lunghi', 'unless the law of your country provides for a longer period', 'another country: general text' );
$says( 'terms', array( 'country' => 'SE' ), 'entro tre anni dalla consegna', 'within two months of discovering it', 'Sweden: three years', 'within two years' );
$says( 'terms', array( 'country' => 'FI' ), 'la legge non fissa una durata', 'the law sets no single period', 'Finland: no fixed period', 'within two years' );
$says( 'terms', array( 'country' => 'DE' ), 'dodici mesi in più, una sola volta', 'twelve months longer, once only', 'Germany: guarantee after a repair' );
$says( 'terms', array( 'country' => 'GB', 'uk_law' => 'scotland' ), 'diritto della Scozia', 'the law of Scotland', 'Scotland has its own law', 'England and Wales.' );
$says( 'terms', array( 'country' => 'IT', 'sells' => array( 'digital' ) ), 'I contenuti e i servizi digitali devono', 'within two years of supply', 'digital content alone', 'must also conform' );
$says( 'terms', array( 'country' => 'IT', 'accessibility_url' => 'https://example.test/a11y' ), 'pagina sull’accessibilità', 'accessibility page', 'accessibility page' );
$says( 'withdrawal', array( 'country' => 'IT', 'bulky_goods' => 'amount', 'bulky_amount' => '40 €' ), 'è di 40 €', 'it is 40 €', 'cost of returning bulky goods' );
$says( 'withdrawal', array( 'country' => 'IT', 'bulky_goods' => 'estimate' ), 'per quelli lo paghiamo noi', 'we pay for those', 'without an amount the seller pays' );
$says( 'withdrawal', array( 'country' => 'IT', 'withdrawal_exceptions' => array( 'alcohol' ) ), 'bevande alcoliche', 'alcoholic drinks', 'every exception has a text' );
$says( 'withdrawal', array( 'country' => 'GB' ), 'Basta che tu invii', 'It is enough to send your notice', 'no weekend rule in the United Kingdom', 'next working day' );
$says( 'privacy', array( 'country' => 'GB' ), 'puoi presentare un reclamo a noi', 'within 30 days', 'United Kingdom: complaints to the shop' );
$says( 'privacy', array( 'country' => 'FR', 'minors' => 'yes' ), 'dopo la tua morte', 'you are under 15, you and a parent', 'France: data after death and minors' );
$says( 'privacy', array( 'country' => 'PT', 'minors' => 'yes' ), 'meno di 13 anni', 'you are under 13', 'Portugal: age of consent' );
$says( 'privacy', array( 'country' => 'PL', 'soft_optin' => 1 ), 'In breve.', 'In brief.', 'Poland: no e-mails to customers without consent', 'similar to those you bought' );
$says( 'privacy', array( 'country' => 'IT', 'newsletter_tracking' => 'individual' ), 'puoi scriverci o annullare', 'write to us or unsubscribe', 'no promise about tracking', 'switch off this detection' );
$says( 'privacy', array( 'country' => 'DE', 'legal_rep' => 'Max Muster', 'tax_code' => '12/345' ), 'Max Muster', 'Max Muster', 'without a shop the privacy policy has the legal notice', '12/345', array( 'shop' => false ) );
foreach ( array_keys( ( new ReflectionClass( 'WPOG_Withdrawal' ) )->getConstants() ) as $name ) {
	if ( 'EXCEPTIONS' === $name ) {
		wpog_eq( array(), array_diff( WPOG_Withdrawal::EXCEPTIONS, array_keys( WPOG_Document_Withdrawal::exception_texts( $plain( 'withdrawal', array( 'country' => 'IT' ) )[2] ) ) ), 'each exception of the products has its text' );
	}
}
foreach ( array( 'DE' => 96, 'ES' => 72, 'IT' => 120, 'SE' => 120 ) as $country => $months ) {
	wpog_eq( $months, $plain( 'cookie', array( 'country' => $country ) )[2]->months( 'orders' ), "$country: how long orders are kept" );
}
wpog_eq( array( 'adr_name', 'adr_address', 'adr_url' ), $plain( 'cookie', array( 'country' => 'FR' ) )[2]->missing( 'terms' ), 'France: the mediator is asked' );
wpog_eq( 'Alfa S.p.A.', WPOG_Facts::stop( 'Alfa S.p.A.' ), 'one full stop after a company name' );
WPOG_Documents::flush();

// Missing facts are named, never printed as blanks.
$empty = function ( $facts ) {
	return array( 'profile' => array( 'company' => '', 'address' => '', 'email' => '' ) + $facts['profile'], 'site' => $facts['site'] );
};
add_filter( 'wpog_document_facts', $empty );
WPOG_Documents::flush();
$html = do_shortcode( '[wpog_document type="privacy"]' );
wpog_ok( ! array_diff( array( 'address', 'email' ), ( new WPOG_Facts( 'it_IT' ) )->missing( 'privacy' ) ), 'missing facts are listed' );
wpog_ok( ! preg_match( '/\{\w+\}|<dd><\/dd>/', $html ), 'missing facts leave no placeholder' );
wpog_ok( false !== strpos( $html, 'wpog-doc__admin' ), 'the administrator sees what is missing' );
wp_set_current_user( 0 );
WPOG_Documents::flush();
wpog_ok( false === strpos( do_shortcode( '[wpog_document type="privacy"]' ), 'wpog-doc__admin' ), 'visitors do not see the note' );
wp_set_current_user( 1 );
remove_filter( 'wpog_document_facts', $empty );

// Publishing and versions.
WPOG_Settings::update( 'profile', $person + array( 'country' => 'IT', 'entity' => 'company' ) );
WPOG_Settings::update( 'general', array( 'cookie_page_id' => 0 ) );
WPOG_Documents::flush();
$before = $rows( 'cookie' );
$first  = WPOG_Documents::publish( 'cookie', array( 'mode' => 'create', 'reason' => 'Test' ) );
wpog_ok( ! is_wp_error( $first ) && 'publish' === get_post_status( $first['page_id'] ), 'publishing creates the page' );
wpog_ok( WPOG_Documents::is_placed( 'cookie' ), 'the page shows the document' );
$done = $rows( 'cookie' );
wpog_eq( $before + count( WPOG_Texts::locales() ), $done, 'one snapshot per language' );
$again = WPOG_Documents::publish( 'cookie' );
wpog_eq( true, $again['unchanged'], 'publishing the same text again changes nothing' );
wpog_eq( $first['page_id'], $again['page_id'], 'the same page is used' );
wpog_eq( $done, $rows( 'cookie' ), 'no snapshot without changes' );

$print = apply_filters( 'wpog_document_fingerprint', array( 'url' => 'x' ), 'cookie', get_locale() );
wpog_eq( $first['version'], $print['version'], 'the proof names the published version' );
wpog_eq( 64, strlen( $print['hash'] ), 'the proof holds the fingerprint' );

// A new optional service is a material change of the cookie policy.
$policy = WPOG_Settings::get( 'general', 'policy_version' );
WPOG_Services::deactivate( 'hotjar' );
WPOG_Documents::flush();
WPOG_Documents::publish( 'cookie' );
wpog_eq( $policy, WPOG_Settings::get( 'general', 'policy_version' ), 'nothing new to consent to: visitors are not asked again' );
$print = apply_filters( 'wpog_document_fingerprint', array(), 'cookie', get_locale() );
WPOG_Services::activate( 'hotjar' );
wpog_ok( WPOG_Documents::has_new_services(), 'a new service is noticed' );
$print2 = apply_filters( 'wpog_document_fingerprint', array(), 'cookie', get_locale() );
wpog_ok( $print2['hash'] !== $print['hash'], 'a live document that changed gets its own snapshot' );
$new = WPOG_Documents::publish( 'cookie' );
wpog_ok( $new['asks_again'] && $new['message'] && $policy !== WPOG_Settings::get( 'general', 'policy_version' ), 'a new service makes the banner ask again and says why' );
wpog_ok( ! empty( $new['changes']['changed'] ), 'the change summary names the sections' );
wpog_ok( ! WPOG_Documents::has_new_services(), 'after publishing nothing is pending' );
WPOG_Services::deactivate( 'hotjar' );
WPOG_Documents::flush();
wpog_eq( false, WPOG_Documents::publish( 'cookie' )['asks_again'], 'removing a service does not ask again' );

$versions = WPOG_Documents::versions( 'cookie' );
$r        = new WP_REST_Request( 'GET', '/wpog/v2/documents/cookie/versions/' . $versions[0]['id'] );
$old      = rest_do_request( $r )->get_data();
wpog_ok( $old['intact'] && $old['html'], 'a stored version can be read and is intact' );

// The owner's own text survives.
$own = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Termini miei', 'post_content' => '<p>Testo scritto da me.</p>' ) );
WPOG_Settings::update( 'general', array( 'terms_page_id' => $own ) );
$pub = WPOG_Documents::publish( 'terms' );
wpog_ok( $pub['page_id'] !== $own && false !== strpos( get_post( $own )->post_content, 'scritto da me' ), 'an own page is never overwritten without being asked' );
wpog_eq( 'published', WPOG_Documents::describe( 'terms' )['status'], 'terms are published' );
WPOG_Settings::update( 'profile', array( 'delivery_days' => 9 ) );
WPOG_Documents::flush();
wpog_eq( 'changed', WPOG_Documents::describe( 'terms' )['status'], 'terms wait for publication after a change' );
wpog_ok( false === strpos( WPOG_Documents::render( 'terms', get_locale() ), '9 giorni lavorativi' ) && false === strpos( WPOG_Documents::render( 'terms', get_locale() ), '9 working days' ), 'customers keep seeing the published terms' );

// The preview for the owner marks facts; nothing that is published, stored or compared does.
WPOG_Settings::update( 'profile', array( 'province' => 'BO', 'company' => 'Prova & Figli S.r.l.', 'returns_address' => "Via Resi 2\nBologna", 'marketing_partners' => array( 'Partner Uno', 'Partner Due' ) ) );
WPOG_Documents::flush();
foreach ( WPOG_Documents::TYPES as $type ) {
	foreach ( array( 'it_IT', 'en_US' ) as $locale ) {
		$view = WPOG_Documents::preview( $type, $locale )['html'];
		wpog_ok( ! array_diff( array( 'company', 'email' ), array_keys( (array) WPOG_Documents::preview( $type, $locale )['facts'] ) ), "$type $locale preview marks the owner's facts" );
		wpog_ok( ! preg_match( '/<[^>]*[\x{E000}-\x{E002}]|[\x{E000}-\x{E002}]|="[^"]*data-fact/u', $view ), "$type $locale preview has no stray mark" );
		wpog_eq( $view, force_balance_tags( $view ), "$type $locale preview is balanced" );
		$public = WPOG_Documents::sections( $type, $locale );
		wpog_ok( ! preg_match( '/data-fact|[\x{E000}-\x{E002}]/u', wp_json_encode( $public, JSON_UNESCAPED_UNICODE ) . WPOG_Documents::render( $type, $locale ) ), "$type $locale public text has no mark" );
		if ( in_array( $type, array( 'privacy', 'cookie' ), true ) ) {
			$words = function ( $html ) {
				return preg_replace( '/<p class="wpog-doc__version">.*?<\/p>|<\/?span[^>]*>/', '', $html );
			};
			wpog_eq( $words( WPOG_Documents::render( $type, $locale ) ), $words( $view ), "$type $locale preview reads like the page" );
		}
	}
}
$facts = (array) WPOG_Documents::preview( 'withdrawal', 'it_IT' )['facts'];
wpog_ok( isset( $facts['country'], $facts['province'], $facts['postcode'], $facts['returns_address'] ), 'country and province are marked too' );
wpog_ok( ! preg_grep( '/_/', $facts ), 'every marked fact has a name' );
wpog_ok( false === strpos( WPOG_Documents::render( 'cookie', 'it_IT' ), '·' ), 'facts are not strung together with dots' );

// Moving a page is not a change of the text, and a published text follows the page.
$first = WPOG_Documents::publish( 'withdrawal', array( 'mode' => 'create' ) );
wpog_eq( 'published', WPOG_Documents::describe( 'withdrawal' )['status'], 'withdrawal is up to date' );
wp_update_post( array( 'ID' => $first['page_id'], 'post_name' => 'recesso-spostato' ) );
WPOG_Documents::flush();
wpog_eq( 'published', WPOG_Documents::describe( 'withdrawal' )['status'], 'a new address is not a new text' );
wpog_ok( false !== strpos( WPOG_Documents::render( 'withdrawal', get_locale() ), 'recesso-spostato/</a>' ), 'an address that can be read follows the page too' );
wpog_ok( ! ( new WPOG_Facts( 'it_IT' ) )->reaches_eu() || false !== strpos( WPOG_Documents::render( 'withdrawal', get_locale() ), 'recesso-spostato' ), 'the published text links to the new address' );
WPOG_Settings::update( 'profile', array( 'phone' => '+39 051 1111111' ) );
WPOG_Documents::flush();
wpog_eq( 'changed', WPOG_Documents::describe( 'withdrawal' )['status'], 'a new phone number is a change' );

// Sections.
$r = new WP_REST_Request( 'POST', '/wpog/v2/documents/privacy/sections' );
$r->set_body_params( array( 'locale' => 'it_IT', 'disabled' => array( 'rights' ), 'custom' => array( 'security' => 'Frase <script>alert(1)</script> aggiunta.', 'custom-extra' => array( 'title' => 'Sezione mia', 'text' => 'Testo mio.' ) ) ) );
$out = rest_do_request( $r )->get_data();
wpog_eq( 'rights', isset( $out['warnings'][0]['id'] ) ? $out['warnings'][0]['id'] : '', 'switching off a required section warns' );
wpog_ok( false !== strpos( $out['html'], 'Sezione mia' ) && false !== strpos( $out['html'], 'aggiunta.' ), 'own texts are added' );
wpog_ok( false === strpos( $out['html'], '<script' ), 'own texts are cleaned' );
wp_set_current_user( 0 );
wpog_ok( in_array( rest_do_request( $r )->get_status(), array( 401, 403 ), true ), 'visitors cannot change documents' );
wp_set_current_user( 1 );
wpog_ok( false !== strpos( do_shortcode( '[wpog_document type="privacy"]' ), 'Sezione mia' ) || 'it' !== substr( get_locale(), 0, 2 ), 'the shortcode shows the live document' );
wpog_ok( false !== strpos( render_block( array( 'blockName' => 'wpog/document', 'attrs' => array( 'type' => 'cookie' ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ), 'wpog-open' ) || ! ( new WPOG_Facts( 'it_IT' ) )->services( array( 'functional', 'analytics', 'marketing' ) ), 'the block offers the cookie choices' );

// Every sentence can be rewritten.
WPOG_Settings::update( 'general', array( 'consent_duration' => 190 ) );
$texts = function ( $type, $body, $locale = 'it_IT' ) {
	$r = new WP_REST_Request( 'POST', "/wpog/v2/documents/$type/texts" );
	$r->set_body_params( array( 'locale' => $locale ) + $body );
	return rest_do_request( $r );
};
$find  = function ( $view, $start ) {
	foreach ( (array) $view['phrases']['texts'] as $id => $t ) {
		if ( 0 === strpos( $t['text'], $start ) ) {
			return array( $id, $t );
		}
	}
	return array( '', array() );
};
foreach ( WPOG_Documents::TYPES as $type ) {
	foreach ( array( 'it_IT', 'en_US' ) as $locale ) {
		WPOG_Documents::flush();
		WPOG_Facts::$mark = true;
		$left             = '';
		foreach ( WPOG_Documents::sections( $type, $locale ) as $s ) {
			if ( ! $s['own'] && ! $s['custom'] ) {
				$left .= $s['title'] . $s['body'];
			}
		}
		WPOG_Facts::$mark = false;
		WPOG_Documents::flush();
		do {
			$was  = $left;
			$left = preg_replace( '/\x{E000}[^\x{E000}\x{E002}]*\x{E002}/u', '', $left );
		} while ( $left !== $was );
		// Names of cookies are data of the browser, not words.
		$left = wp_strip_all_tags( preg_replace( '/<code>.*?<\/code>|<a [^>]*>/s', ' ', $left ) );
		wpog_ok( ! preg_match( '/\pL{3,}/u', $left, $m ), "$type $locale has no text that cannot be changed: " . ( $m ? $m[0] : '' ) );
	}
}
$view             = WPOG_Documents::preview( 'privacy', 'it_IT' );
list( $id, $t )   = $find( $view, 'Questa informativa spiega' );
list( $title )    = $find( $view, 'Chi tratta i tuoi dati' );
list( $reason )   = $find( $view, 'a mantenere il sito sicuro' );
list( $period )   = $find( $view, '{n} dall’ultimo contatto. Se' );
wpog_ok( $id && isset( $t['vars']->site ) && ! $t['head'], 'a sentence has its fields' );
wpog_ok( false !== strpos( $view['html'], '<span data-phrase="' . $id . '">' ), 'a sentence can be found in the preview' );
wpog_eq( '', $view['phrases']['groups'][ count( $view['phrases']['groups'] ) - 1 ]['id'], 'the words around the text are there too' );
$res = $texts( 'privacy', array( 'texts' => array( $id => 'Ciao <strong>{company}</strong> & soci <img src=x onerror=alert(1)><script>alert(1)</script> [cookie](cookie) [male](javascript:alert(1)) [bene](https://example.test/a)', $title => 'Chi siamo [qui](https://example.test)', $reason => 'a stare <b>tranquilli</b>.', $period => '' ) ) );
wpog_eq( 200, $res->get_status(), 'sentences are saved' );
$html = WPOG_Documents::render( 'privacy', 'it_IT' );
wpog_ok( false !== strpos( $html, 'Ciao <strong>' ) && false !== strpos( $html, '&amp; soci' ), 'visitors read the words of the owner' );
wpog_ok( false === strpos( $html, 'onerror' ) && false === strpos( $html, '<script' ) && false === strpos( $html, 'javascript:' ), 'no code gets in' );
wpog_ok( false !== strpos( $html, '<a href="https://example.test/a">bene</a>' ), 'links work' );
wpog_ok( false === strpos( $html, 'Questa informativa spiega' ), 'the built-in sentence is gone' );
wpog_ok( ! preg_match( '~<a href="#[^"]*">[^<]*<a ~', $html ), 'a title has no link inside the list of contents' );
wpog_ok( false !== strpos( $html, 'legittimo interesse a stare tranquilli' ), 'a text inside another one is plain' );
wpog_ok( false === strpos( $html, 'dall’ultimo contatto. Se' ) && false === strpos( $html, '<dd></dd>' ), 'a sentence can be taken away' );
wpog_ok( false !== strpos( WPOG_Documents::render( 'privacy', 'en_US' ), 'This policy explains' ), 'the other languages stay as they are' );
$view = $res->get_data();
wpog_eq( '', $view['phrases']['texts']->$period['own'], 'a text taken away can be put back' );
wpog_eq( 400, $texts( 'privacy', array( 'texts' => array( $title => ' ' ) ) )->get_status(), 'a title cannot be empty' );
wpog_eq( 400, $texts( 'privacy', array( 'texts' => array( $id => 'Ciao {pippo}' ) ) )->get_status(), 'an unknown field is refused' );
wpog_eq( 400, $texts( 'privacy', array( 'texts' => array( $id => str_repeat( 'a', 5001 ) ) ) )->get_status(), 'a text has a maximum length' );
wpog_eq( 409, $texts( 'privacy', array( 'texts' => array( 'ffffffffffff' => 'x' ) ) )->get_status(), 'an unknown text is refused' );
wpog_eq( 1, count( array_intersect( array( $t['text'] ), array_keys( WPOG_Documents::phrases( 'privacy', 'it_IT' ) ) ) ), 'a refused change leaves the saved ones' );
$texts( 'privacy', array( 'texts' => array( $id => $t['text'], $title => null ) ) );
wpog_ok( ! isset( WPOG_Documents::phrases( 'privacy', 'it_IT' )[ $t['text'] ] ), 'the built-in words are not kept as a change' );
wpog_eq( WPOG_Documents::phrases( 'privacy', 'it_IT' ), WPOG_Documents::phrases( 'privacy', 'it_CH' ), 'another country with the same language has the same words' );

// A sentence whose place is gone is reported, never forgotten.
WPOG_Documents::import( array( 'wpog_documents' => array( 'privacy' => array( 'phrases' => array( 'it_IT' => array( 'Una frase di una versione vecchia.' => 'La mia frase <script>x</script>.' ), 'x"y' => array( 'a' => 'b' ) ) ) ) ) );
$view = WPOG_Documents::preview( 'privacy', 'it_IT' );
wpog_eq( array( 'La mia frase .' ), wp_list_pluck( $view['phrases']['unused'], 'own' ), 'a sentence without a place is listed' );
wpog_ok( ! in_array( 'it_IT', WPOG_Texts::locales(), true ) || WPOG_Documents::has_unused_texts( 'privacy' ), 'the checks know about it' );
wpog_ok( ! isset( get_option( 'wpog_documents' )['privacy']['phrases']['x"y'] ), 'an import brings only real languages' );
$texts( 'privacy', array( 'texts' => array( $view['phrases']['unused'][0]['id'] => null ) ) );
wpog_ok( ! WPOG_Documents::has_unused_texts( 'privacy' ), 'and can be deleted' );

// The official wording can be changed too, with a warning.
$view           = WPOG_Documents::preview( 'withdrawal', 'it_IT' );
list( $id, $t ) = $find( $view, 'Lei ha il diritto di recedere' );
wpog_ok( ! $id || $t['law'], 'the wording of the law is marked' );
if ( $id ) {
	WPOG_Documents::publish( 'withdrawal' );
	$texts( 'withdrawal', array( 'texts' => array( $id => 'Può recedere entro 14 giorni: [condizioni](https://example.test/c).' ) ) );
	wpog_ok( false !== strpos( WPOG_Documents::preview( 'withdrawal', 'it_IT' )['html'], '<a href="https://example.test/c">condizioni</a>' ), 'links work in the wording of the law too' );
	wpog_eq( 'it' === substr( get_locale(), 0, 2 ) ? 'changed' : 'published', WPOG_Documents::describe( 'withdrawal' )['status'], 'customers read a changed contract only after it is published' );
}
$texts( 'withdrawal', array( 'reset' => true ) );
wpog_eq( array(), WPOG_Documents::phrases( 'withdrawal', 'it_IT' ), 'all the built-in texts come back at once' );
wp_set_current_user( 0 );
wpog_ok( in_array( $texts( 'privacy', array( 'reset' => true ) )->get_status(), array( 401, 403 ), true ), 'visitors cannot change the sentences' );
wp_set_current_user( 1 );
$texts( 'privacy', array( 'reset' => true ) );

wpog_done();
