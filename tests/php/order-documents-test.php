<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/order-documents-test.php (needs tests/env/seed.sh) */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

global $wpdb;
wp_set_current_user( 1 );
liberonda_privacy_sandbox( array( 'liberonda_privacy_general', 'liberonda_privacy_profile', 'liberonda_privacy_documents', 'liberonda_privacy_consents', 'liberonda_privacy_consents_history', 'liberonda_privacy_texts', 'woocommerce_terms_page_id' ), array( 'liberonda_privacy_documents', 'liberonda_privacy_consents', 'liberonda_privacy_consents_history', 'liberonda_privacy_texts' ) );
Liberonda_Privacy_Settings::update( 'general', array( 'terms_page_id' => 0, 'withdrawal_page_id' => 0 ) );
Liberonda_Privacy_Settings::update( 'profile', array( 'country' => 'IT', 'sells_to' => 'consumers', 'delivery_days' => 3 ) );

$reason = 'order-documents-' . wp_rand();
$pages  = array();
$orders = array();
register_shutdown_function( function () use ( $reason, &$pages, &$orders ) {
	global $wpdb;
	$wpdb->delete( Liberonda_Privacy_Documents::table(), array( 'reason' => $reason ) );
	foreach ( array_unique( $pages ) as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $orders as $o ) {
		$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'object_id' => $o->get_id(), 'source' => 'woocommerce_checkout' ) );
		$o->delete( true );
	}
} );
$publish = function ( $type ) use ( $reason, &$pages ) {
	Liberonda_Privacy_Documents::flush();
	$done    = Liberonda_Privacy_Documents::publish( $type, array( 'reason' => $reason ) );
	$pages[] = $done['page_id'];
	return Liberonda_Privacy_Documents::latest( $type, 'it_IT', true );
};

// Messages stay here, with a copy of their files.
$mails = array();
$sends = true;
add_filter( 'pre_wp_mail', function ( $skip, $mail ) use ( &$mails, &$sends ) {
	$mail['files'] = array();
	foreach ( (array) $mail['attachments'] as $path ) {
		$mail['files'][ basename( $path ) ] = is_file( $path ) ? file_get_contents( $path ) : null;
		$mail['modes'][]                    = is_file( $path ) ? substr( sprintf( '%o', fileperms( dirname( $path ) ) ), -3 ) : '';
	}
	$mails[] = $mail;
	return $sends;
}, 10, 2 );
$mailer = WC()->mailer();
$send   = function ( $id, $order ) use ( $mailer, &$mails ) {
	$mails = array();
	foreach ( $mailer->get_emails() as $email ) {
		if ( $id === $email->id ) {
			$email->enabled = 'yes';
			$email->trigger( $order->get_id(), wc_get_order( $order->get_id() ) );
		}
	}
	return $mails ? end( $mails ) : array( 'message' => '', 'files' => array(), 'attachments' => array() );
};
$make   = function ( $created = null ) use ( &$orders, &$mails ) {
	$o = wc_create_order();
	$o->add_product( wc_get_product( wc_get_product_id_by_sku( 'demo-tazza' ) ) );
	$o->set_billing_email( 'allegati@example.test' );
	if ( $created ) {
		$o->set_date_created( $created );
	}
	$o->calculate_totals();
	$o->save();
	$orders[] = $o;
	return $o;
};
$left   = function () {
	return count( (array) glob( get_temp_dir() . Liberonda_Privacy_WooCommerce_Order_Documents::PREFIX . '*' ) );
};
$before = $left();
$says   = 'In allegato trovi i testi validi';

// Nothing published.
$none = $send( 'customer_processing_order', $make() );
liberonda_privacy_ok( '' !== $none['message'] && array() === $none['files'] && false === strpos( $none['message'], $says ), 'without published documents the message says nothing about them' );

$terms  = $publish( 'terms' );
$rights = $publish( 'withdrawal' );
$earlier = $send( 'customer_processing_order', $make( strtotime( '2020-01-01' ) ) );
liberonda_privacy_eq( array(), $earlier['files'], 'an order placed before the first version has no document of that time' );

// The accepted version, also after a new one.
Liberonda_Privacy_Consents::save_all( array( 'terms_shop' => Liberonda_Privacy_Presets::get( 'terms_shop' ) ) );
$order = $make();
Liberonda_Privacy_Records::log( Liberonda_Privacy_Consents::all(), array( 'terms_shop' => true ), array( 'source' => 'woocommerce_checkout', 'object_id' => $order->get_id(), 'email' => 'allegati@example.test', 'locale' => 'it_IT' ) );
$wpdb->update( Liberonda_Privacy_Records::table(), array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() + 1 ) ), array( 'object_id' => $order->get_id(), 'source' => 'woocommerce_checkout' ) );
sleep( 2 );
Liberonda_Privacy_Settings::update( 'profile', array( 'delivery_days' => 9, 'phone' => '+39 000 999' ) );
$new = $publish( 'terms' );
$publish( 'withdrawal' );
liberonda_privacy_ok( $new['hash'] !== $terms['hash'], 'the terms changed after the order' );

// Another plugin has a file of its own, or returns something odd.
$other = wp_tempnam( 'fattura' );
$theirs = function () use ( $other ) {
	return $other;
};
add_filter( 'woocommerce_email_attachments', $theirs, 5 );
$sends = false;
$send( 'customer_processing_order', $order );
$sends = true;
liberonda_privacy_eq( '', wc_get_order( $order->get_id() )->get_meta( Liberonda_Privacy_WooCommerce_Order_Documents::META ), 'a message that did not leave is not counted' );
$mail = $send( 'customer_processing_order', $order );
remove_filter( 'woocommerce_email_attachments', $theirs, 5 );
wp_delete_file( $other );
liberonda_privacy_ok( in_array( $other, $mail['attachments'], true ) && 3 === count( $mail['files'] ), 'both documents, next to the file of another plugin' );
$file = "Condizioni-generali-di-vendita-{$terms['version']}.html";
liberonda_privacy_ok( isset( $mail['files'][ $file ] ), 'the name says title and version' );
$text = isset( $mail['files'][ $file ] ) ? $mail['files'][ $file ] : '';
liberonda_privacy_ok( preg_match( '~<main>(.*)</main>~s', $text, $m ) && hash( 'sha256', $m[1] ) === $terms['hash'], 'the text is the accepted one, word for word' );
liberonda_privacy_ok( false !== strpos( $text, $terms['hash'] ) && false !== strpos( $text, 'Versione ' . $terms['version'] ) && false !== strpos( $text, 'lang="it"' ), 'version, fingerprint and language are in the file' );
liberonda_privacy_ok( ! preg_match( '~<(script|link|img|iframe)\b|url\(|@import~i', $text ), 'the file needs nothing from the network' );
liberonda_privacy_ok( false !== strpos( implode( '', $mail['files'] ), $rights['hash'] ), 'the information on withdrawal is the one of that day' );
liberonda_privacy_ok( false !== strpos( $mail['message'], $says ) && false !== strpos( $mail['message'], "(versione {$terms['version']})" ), 'the message names what it carries' );
liberonda_privacy_eq( '700', $mail['modes'][1], 'only the server can open the folder' );
liberonda_privacy_ok( false === strpos( $mail['attachments'][1], wp_upload_dir()['basedir'] ), 'nothing passes through the uploads' );
liberonda_privacy_eq( $before, $left(), 'the files are gone when the message has left' );

// Not on every message, but again when the owner sends it.
$later = $send( 'customer_completed_order', $order );
liberonda_privacy_ok( '' !== $later['message'] && array() === $later['files'] && false === strpos( $later['message'], $says ), 'a later message does not repeat them' );
$mailer->customer_invoice( wc_get_order( $order->get_id() ) );
liberonda_privacy_eq( 2, count( end( $mails )['files'] ), 'sending the order again brings them back' );
do_action( 'woocommerce_before_resend_order_emails', $order, 'customer_processing_order' );
liberonda_privacy_eq( 2, count( $send( 'customer_processing_order', $order )['files'] ), 'also with another message' );
do_action( 'woocommerce_after_resend_order_email', $order, 'customer_processing_order' );
liberonda_privacy_eq( 0, count( $send( 'customer_processing_order', $order )['files'] ), 'only that time' );
$page = Liberonda_Privacy_Settings::get( 'general', 'withdrawal_page_id' );
Liberonda_Privacy_Settings::update( 'general', array( 'withdrawal_page_id' => 0 ) );
$mailer->customer_invoice( wc_get_order( $order->get_id() ) );
liberonda_privacy_ok( false !== strpos( implode( '', end( $mails )['files'] ), $rights['hash'] ), 'even after the owner took the page away' );
Liberonda_Privacy_Settings::update( 'general', array( 'withdrawal_page_id' => $page ) );
foreach ( array( 'new_order', 'customer_note' ) as $id ) {
	liberonda_privacy_eq( array(), apply_filters( 'woocommerce_email_attachments', array(), $id, $make(), null ), "$id carries nothing" );
}

// An order entered by hand has the version of its day.
$manual = $send( 'customer_on_hold_order', $make() );
liberonda_privacy_ok( false !== strpos( implode( '', $manual['files'] ), $new['hash'] ), 'without a record, the version in force' );

// Plain text.
$email = null;
foreach ( $mailer->get_emails() as $e ) {
	$email = 'customer_processing_order' === $e->id ? $e : $email;
}
$plain = $make();
$type  = $email->email_type;
$email->email_type = 'plain';
$mail  = $send( 'customer_processing_order', $plain );
$email->email_type = $type;
liberonda_privacy_ok( 2 === count( $mail['files'] ) && preg_match( '/^' . $says . '[^<]+$/mu', $mail['message'] ), 'the sentence in plain text' );

// Pages, contracts and shops that need less.
$own = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Termini', 'post_content' => 'Testo mio.' ) );
$pages[] = $own;
$ours = Liberonda_Privacy_Settings::get( 'general', 'terms_page_id' );
Liberonda_Privacy_Settings::update( 'general', array( 'terms_page_id' => $own ) );
$mine = $make();
Liberonda_Privacy_Records::log( Liberonda_Privacy_Consents::all(), array( 'terms_shop' => true ), array( 'source' => 'woocommerce_checkout', 'object_id' => $mine->get_id(), 'email' => 'allegati@example.test', 'locale' => 'it_IT' ) );
$got = $send( 'customer_processing_order', $mine );
liberonda_privacy_ok( 1 === count( $got['files'] ) && false === strpos( $got['message'], 'Condizioni generali di vendita (' ), 'terms written elsewhere are not replaced by ours' );
Liberonda_Privacy_Settings::update( 'general', array( 'terms_page_id' => $ours ) );
$renewal = $make();
$renewal->update_meta_data( '_subscription_renewal', '1' );
$renewal->save();
liberonda_privacy_eq( array(), $send( 'customer_processing_order', $renewal )['files'], 'a renewal is not a new contract' );
Liberonda_Privacy_Settings::update( 'profile', array( 'sells_to' => 'business' ) );
Liberonda_Privacy_Documents::flush();
liberonda_privacy_eq( 1, count( $send( 'customer_processing_order', $make() )['files'] ), 'a shop for companies sends the terms only' );
Liberonda_Privacy_Settings::update( 'profile', array( 'sells_to' => 'consumers' ) );
Liberonda_Privacy_Documents::flush();

// A copy changed in the database is not evidence.
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, html FROM %i WHERE hash = %s AND reason = %s', Liberonda_Privacy_Documents::table(), $new['hash'], $reason ) );
$wpdb->update( Liberonda_Privacy_Documents::table(), array( 'html' => $row->html . ' ' ), array( 'id' => $row->id ) );
liberonda_privacy_eq( 1, count( $send( 'customer_processing_order', $make() )['files'] ), 'an altered copy is not sent' );
$wpdb->update( Liberonda_Privacy_Documents::table(), array( 'html' => $row->html ), array( 'id' => $row->id ) );

// Failures never stop the message.
$broken = function () {
	throw new RuntimeException( 'test' );
};
add_filter( 'liberonda_privacy_document_facts', $broken );
$stuck = $make();
Liberonda_Privacy_Documents::flush();
$mail  = $send( 'customer_processing_order', $stuck );
remove_filter( 'liberonda_privacy_document_facts', $broken );
liberonda_privacy_ok( '' !== $mail['message'] && array() === $mail['files'] && false === strpos( $mail['message'], $says ), 'the message leaves even if the documents cannot be made' );

// What a crash left.
$old = get_temp_dir() . Liberonda_Privacy_WooCommerce_Order_Documents::PREFIX . 'test' . wp_rand();
mkdir( $old );
file_put_contents( $old . '/x.html', 'x' );
Liberonda_Privacy_WooCommerce_Order_Documents::clean_old();
liberonda_privacy_ok( is_dir( $old ), 'a folder in use stays' );
touch( $old, time() - 2 * DAY_IN_SECONDS );
Liberonda_Privacy_WooCommerce_Order_Documents::clean_old();
liberonda_privacy_ok( ! is_dir( $old ), 'an old one is deleted' );
liberonda_privacy_eq( $before, $left(), 'no folder is left' );

liberonda_privacy_done();
