<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/setup-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wp_set_current_user( 1 );
Liberonda_Privacy_Documents::install();
global $wpdb;
$table   = Liberonda_Privacy_Documents::table();
// A site that nobody has set up yet.
$blank = array( 'liberonda_privacy_general', 'liberonda_privacy_profile', 'liberonda_privacy_setup', 'liberonda_privacy_services', 'liberonda_privacy_consents', 'liberonda_privacy_documents', 'liberonda_privacy_setup_offered' );
liberonda_privacy_sandbox( array_merge( $blank, array( 'wp_page_for_privacy_policy', 'woocommerce_terms_page_id' ) ), $blank );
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

$d    = Liberonda_Privacy_Setup::detect();
$ask  = array_column( $d['questions'], null, 'key' );
$need = array_filter( $d['questions'], function ( $q ) {
	return $q['relevant'];
} );
liberonda_privacy_ok( count( $d['steps'] ) <= 5, 'at most five steps' );
liberonda_privacy_ok( ! array_filter( $d['questions'], function ( $q ) {
	return '' === $q['label'] || ( '' === $q['help'] && ! in_array( $q['key'], array( 'postcode', 'city', 'province' ), true ) );
} ), 'every question says why it is asked' );
liberonda_privacy_ok( isset( $ask['company'], $ask['email'] ), 'a guessed name or address is asked, not assumed' );
liberonda_privacy_ok( ! isset( $ask['sells'] ) || ! class_exists( 'WooCommerce' ), 'what the shop sells is read from its products' );
liberonda_privacy_ok( ! $d['detected']['woocommerce'] || array_filter( $d['plan'], function ( $i ) {
	return 'terms_shop' === $i['id'];
} ), 'a shop gets the acceptance of its terms' );
liberonda_privacy_ok( ! array_filter( $d['plan'], function ( $i ) {
	return in_array( 'custom', $i['locations'], true ) || in_array( 'custom:*', $i['locations'], true );
} ), 'nothing is planned for the manual place' );

$answers = array( 'entity' => 'company', 'company' => 'Prova S.r.l.', 'country' => 'it', 'address' => 'Via Roma 1', 'postcode' => '20100', 'city' => 'Milano', 'province' => 'MI', 'vat' => 'IT01234567890', 'email' => 'info@example.test', 'phone' => '+39 02 000000', 'hosting_name' => 'Esempio', 'hosting_country' => 'IT', 'minors' => 'no', 'newsletter' => 'yes', 'newsletter_tracking' => 'individual', 'situations' => array( 'has_dpo' ), 'dpo_email' => 'dpo@example.test' );
$one     = Liberonda_Privacy_Setup::apply( $answers, array( 'documents' => array( 'privacy' => 'create' ) ) );
liberonda_privacy_eq( 'IT', Liberonda_Privacy_Settings::get( 'profile', 'country' ), 'answers are saved' );
liberonda_privacy_eq( 1, Liberonda_Privacy_Settings::get( 'profile', 'has_dpo' ), 'situations become facts' );
liberonda_privacy_eq( 'done', Liberonda_Privacy_Settings::get( 'setup', 'status' ), 'the setup is marked as done' );
foreach ( Liberonda_Privacy_Documents::TYPES as $type ) {
	if ( Liberonda_Privacy_Documents::applies( $type ) ) {
		$ok = ! empty( $one['documents'][ $type ]['kept'] ) || Liberonda_Privacy_Documents::is_placed( $type );
		liberonda_privacy_ok( $ok, "$type has a page" );
	}
}
liberonda_privacy_ok( count( $one['items'] ) > 1, 'consent items were added' );
$news = Liberonda_Privacy_Consents::get( 'marketing_forms' );
liberonda_privacy_ok( $news && ! $news['required'] && false !== strpos( $news['label']['it_IT'], 'rilevano' ), 'the newsletter box is optional and mentions the tracking' );
liberonda_privacy_ok( ! array_filter( $one['setup']['questions'], function ( $q ) {
	return $q['relevant'] && $q['required'];
} ), 'no necessary question is left' );

// Who receives contacts is asked only when a box gives them away.
$partners = function () {
	Liberonda_Privacy_Documents::flush();
	$d = Liberonda_Privacy_Setup::detect();
	return array_filter( array_merge( $d['questions'], $d['confirm'] ), function ( $q ) {
		return 'marketing_partners' === $q['key'];
	} );
};
liberonda_privacy_eq( array(), $partners(), 'companies receiving contacts are not asked without reason' );
Liberonda_Privacy_Consents::save( array_merge( $news, array( 'id' => 'test_partners', 'purpose' => 'third_party' ) ) );
$q = array_values( $partners() );
liberonda_privacy_ok( 1 === count( $q ) && 'list' === $q[0]['type'] && $q[0]['required'], 'they are asked when a box passes contacts on' );
liberonda_privacy_ok( in_array( 'marketing_partners', ( new Liberonda_Privacy_Facts( 'it_IT' ) )->missing( 'privacy' ), true ), 'and the privacy policy waits for them' );
Liberonda_Privacy_Consents::delete( 'test_partners' );
Liberonda_Privacy_Documents::flush();

// Twice is the same as once.
$items = Liberonda_Privacy_Consents::all();
$posts = count( get_posts( $all ) );
$rows  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
$two   = Liberonda_Privacy_Setup::apply( array(), array() );
liberonda_privacy_eq( array(), $two['items'], 'a second run adds no item' );
liberonda_privacy_eq( $items, Liberonda_Privacy_Consents::all(), 'a second run changes no item' );
liberonda_privacy_eq( $posts, count( get_posts( $all ) ), 'a second run creates no page' );
liberonda_privacy_eq( $rows, (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ), 'a second run stores no version' );

// What the owner changed stays changed.
Liberonda_Privacy_Consents::save( array_merge( $news, array( 'label' => array( 'it_IT' => 'Testo mio.', 'en_US' => 'My text.' ), 'locations' => array( 'cf7:4' ) ) ) );
Liberonda_Privacy_Consents::delete( 'privacy_comments' );
Liberonda_Privacy_Setup::apply( array( 'phone' => '+39 02 111111' ), array() );
$mine = Liberonda_Privacy_Consents::get( 'marketing_forms' );
liberonda_privacy_eq( 'Testo mio.', $mine['label']['it_IT'], 'own words are kept' );
liberonda_privacy_eq( array( 'cf7:4' ), $mine['locations'], 'own places are kept' );
liberonda_privacy_eq( null, Liberonda_Privacy_Consents::get( 'privacy_comments' ), 'a deleted item does not come back' );
liberonda_privacy_eq( 'Prova S.r.l.', Liberonda_Privacy_Settings::get( 'profile', 'company' ), 'answers not given again are kept' );

$privacy = Liberonda_Privacy_Documents::page_id( 'privacy' );
wp_update_post( array( 'ID' => $privacy, 'post_content' => '<p>Informativa scritta dal mio avvocato.</p>' ) );
$kept = Liberonda_Privacy_Setup::apply( array(), array() );
liberonda_privacy_ok( ! empty( $kept['documents']['privacy']['kept'] ) && false !== strpos( get_post( $privacy )->post_content, 'avvocato' ), 'an own policy is kept' );
Liberonda_Privacy_Setup::apply( array(), array( 'documents' => array( 'privacy' => 'replace' ) ) );
liberonda_privacy_ok( Liberonda_Privacy_Documents::contains( $privacy, 'privacy' ), 'it is replaced only when asked' );
$old = wp_get_post_revisions( $privacy );
liberonda_privacy_ok( (bool) array_filter( $old, function ( $r ) {
	return false !== strpos( $r->post_content, 'avvocato' );
} ), 'the replaced text stays in the page history' );

wp_set_current_user( 0 );
liberonda_privacy_ok( in_array( rest_do_request( new WP_REST_Request( 'GET', '/liberonda-privacy/v1/setup' ) )->get_status(), array( 401, 403 ), true ), 'visitors cannot read the setup' );
wp_set_current_user( 1 );

liberonda_privacy_done();
