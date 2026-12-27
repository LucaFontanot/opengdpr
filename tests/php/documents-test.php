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

wpog_done();
