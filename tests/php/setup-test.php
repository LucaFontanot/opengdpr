<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/setup-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wp_set_current_user( 1 );
WPOG_Documents::install();
global $wpdb;
$table   = WPOG_Documents::table();
// A site that nobody has set up yet.
$blank = array( 'wpog_general', 'wpog_profile', 'wpog_setup', 'wpog_services', 'wpog_consents', 'wpog_documents', 'wpog_setup_offered' );
wpog_sandbox( array_merge( $blank, array( 'wp_page_for_privacy_policy', 'woocommerce_terms_page_id' ) ), $blank );
$last_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM $table" );
$all     = array( 'post_type' => 'page', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1 );
// Only the pages made here are removed at the end: others may be working on the site.
$made = array();
add_action( 'wp_insert_post', function ( $id, $post, $update ) use ( &$made ) {
	if ( ! $update && 'page' === $post->post_type ) {
		$made[] = $id;
	}
}, 10, 3 );

// Put the site back even if a test breaks off.
register_shutdown_function( function () use ( &$made, $table, $last_id ) {
	global $wpdb;
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id > %d", $last_id ) );
} );

$d    = WPOG_Setup::detect();
$ask  = array_column( $d['questions'], null, 'key' );
$need = array_filter( $d['questions'], function ( $q ) {
	return $q['relevant'];
} );
wpog_ok( count( $d['steps'] ) <= 5, 'at most five steps' );
wpog_ok( ! array_filter( $d['questions'], function ( $q ) {
	return '' === $q['label'] || ( '' === $q['help'] && ! in_array( $q['key'], array( 'postcode', 'city', 'province' ), true ) );
} ), 'every question says why it is asked' );
wpog_ok( isset( $ask['company'], $ask['email'] ), 'a guessed name or address is asked, not assumed' );
wpog_ok( ! isset( $ask['sells'] ) || ! class_exists( 'WooCommerce' ), 'what the shop sells is read from its products' );
wpog_ok( ! $d['detected']['woocommerce'] || array_filter( $d['plan'], function ( $i ) {
	return 'terms_shop' === $i['id'];
} ), 'a shop gets the acceptance of its terms' );
wpog_ok( ! array_filter( $d['plan'], function ( $i ) {
	return in_array( 'custom', $i['locations'], true ) || in_array( 'custom:*', $i['locations'], true );
} ), 'nothing is planned for the manual place' );

$answers = array( 'entity' => 'company', 'company' => 'Prova S.r.l.', 'country' => 'it', 'address' => 'Via Roma 1', 'postcode' => '20100', 'city' => 'Milano', 'province' => 'MI', 'vat' => 'IT01234567890', 'email' => 'info@example.test', 'phone' => '+39 02 000000', 'hosting_name' => 'Esempio', 'hosting_country' => 'IT', 'minors' => 'no', 'newsletter' => 'yes', 'newsletter_tracking' => 'individual', 'situations' => array( 'has_dpo' ), 'dpo_email' => 'dpo@example.test' );
$one     = WPOG_Setup::apply( $answers, array( 'documents' => array( 'privacy' => 'create' ) ) );
wpog_eq( 'IT', WPOG_Settings::get( 'profile', 'country' ), 'answers are saved' );
wpog_eq( 1, WPOG_Settings::get( 'profile', 'has_dpo' ), 'situations become facts' );
wpog_eq( 'done', WPOG_Settings::get( 'setup', 'status' ), 'the setup is marked as done' );
foreach ( WPOG_Documents::TYPES as $type ) {
	if ( WPOG_Documents::applies( $type ) ) {
		$ok = ! empty( $one['documents'][ $type ]['kept'] ) || WPOG_Documents::is_placed( $type );
		wpog_ok( $ok, "$type has a page" );
	}
}
wpog_ok( count( $one['items'] ) > 1, 'consent items were added' );
$news = WPOG_Consents::get( 'marketing_forms' );
wpog_ok( $news && ! $news['required'] && false !== strpos( $news['label']['it_IT'], 'rilevano' ), 'the newsletter box is optional and mentions the tracking' );
wpog_ok( ! array_filter( $one['setup']['questions'], function ( $q ) {
	return $q['relevant'] && $q['required'];
} ), 'no necessary question is left' );

// Who receives contacts is asked only when a box gives them away.
$partners = function () {
	WPOG_Documents::flush();
	$d = WPOG_Setup::detect();
	return array_filter( array_merge( $d['questions'], $d['confirm'] ), function ( $q ) {
		return 'marketing_partners' === $q['key'];
	} );
};
wpog_eq( array(), $partners(), 'companies receiving contacts are not asked without reason' );
WPOG_Consents::save( array_merge( $news, array( 'id' => 'test_partners', 'purpose' => 'third_party' ) ) );
$q = array_values( $partners() );
wpog_ok( 1 === count( $q ) && 'list' === $q[0]['type'] && $q[0]['required'], 'they are asked when a box passes contacts on' );
wpog_ok( in_array( 'marketing_partners', ( new WPOG_Facts( 'it_IT' ) )->missing( 'privacy' ), true ), 'and the privacy policy waits for them' );
WPOG_Consents::delete( 'test_partners' );
WPOG_Documents::flush();

// Twice is the same as once.
$items = WPOG_Consents::all();
$posts = count( get_posts( $all ) );
$rows  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
$two   = WPOG_Setup::apply( array(), array() );
wpog_eq( array(), $two['items'], 'a second run adds no item' );
wpog_eq( $items, WPOG_Consents::all(), 'a second run changes no item' );
wpog_eq( $posts, count( get_posts( $all ) ), 'a second run creates no page' );
wpog_eq( $rows, (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ), 'a second run stores no version' );

// What the owner changed stays changed.
WPOG_Consents::save( array_merge( $news, array( 'label' => array( 'it_IT' => 'Testo mio.', 'en_US' => 'My text.' ), 'locations' => array( 'cf7:4' ) ) ) );
WPOG_Consents::delete( 'privacy_comments' );
WPOG_Setup::apply( array( 'phone' => '+39 02 111111' ), array() );
$mine = WPOG_Consents::get( 'marketing_forms' );
wpog_eq( 'Testo mio.', $mine['label']['it_IT'], 'own words are kept' );
wpog_eq( array( 'cf7:4' ), $mine['locations'], 'own places are kept' );
wpog_eq( null, WPOG_Consents::get( 'privacy_comments' ), 'a deleted item does not come back' );
wpog_eq( 'Prova S.r.l.', WPOG_Settings::get( 'profile', 'company' ), 'answers not given again are kept' );

$privacy = WPOG_Documents::page_id( 'privacy' );
wp_update_post( array( 'ID' => $privacy, 'post_content' => '<p>Informativa scritta dal mio avvocato.</p>' ) );
$kept = WPOG_Setup::apply( array(), array() );
wpog_ok( ! empty( $kept['documents']['privacy']['kept'] ) && false !== strpos( get_post( $privacy )->post_content, 'avvocato' ), 'an own policy is kept' );
WPOG_Setup::apply( array(), array( 'documents' => array( 'privacy' => 'replace' ) ) );
wpog_ok( WPOG_Documents::contains( $privacy, 'privacy' ), 'it is replaced only when asked' );
$old = wp_get_post_revisions( $privacy );
wpog_ok( (bool) array_filter( $old, function ( $r ) {
	return false !== strpos( $r->post_content, 'avvocato' );
} ), 'the replaced text stays in the page history' );

wp_set_current_user( 0 );
wpog_ok( in_array( rest_do_request( new WP_REST_Request( 'GET', '/wpog/v2/setup' ) )->get_status(), array( 401, 403 ), true ), 'visitors cannot read the setup' );
wp_set_current_user( 1 );

wpog_done();
