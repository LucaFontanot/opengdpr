<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/woocommerce-test.php (needs tests/env/seed.sh) */
require_once __DIR__ . '/helpers.php';

// The site's own list stays untouched, even if a test stops half way.
$stored = array();
add_filter( 'pre_option_liberonda_privacy_consents', function () use ( &$stored ) { return $stored; } );
add_filter( 'pre_update_option_liberonda_privacy_consents', function ( $new, $old ) use ( &$stored ) { $stored = $new; return $old; }, 10, 2 );
$history = array();
add_filter( 'pre_option_liberonda_privacy_consents_history', function () use ( &$history ) { return $history; } );
add_filter( 'pre_update_option_liberonda_privacy_consents_history', function ( $new, $old ) use ( &$history ) { $history = $new; return $old; }, 10, 2 );

$orders = array();
$make   = function ( $sku, $country = 'IT' ) use ( &$orders ) {
	$o = wc_create_order();
	$o->add_product( wc_get_product( wc_get_product_id_by_sku( $sku ) ) );
	$o->set_billing_country( $country );
	$o->set_billing_email( 'ordine@example.test' );
	$o->save();
	$orders[] = $o;
	return $o;
};
$place = array();
foreach ( array( 'terms_shop', 'digital_content_waiver', 'privacy_shop', 'marketing_shop' ) as $id ) {
	$place[ $id ] = Liberonda_Privacy_Presets::get( $id );
}
Liberonda_Privacy_Consents::save_all( $place );
$items = function ( $order ) {
	return wp_list_pluck( Liberonda_Privacy_Consents::for_location( 'woocommerce_checkout', '', Liberonda_Privacy_WooCommerce_Shop::order_context( $order ) ), 'id' );
};

register_shutdown_function( function () use ( &$orders ) {
	global $wpdb;
	foreach ( $orders as $o ) {
		$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'object_id' => $o->get_id(), 'source' => 'woocommerce_checkout' ) );
		$o->delete( true );
	}
} );

// Conditions with real products.
$cup = $make( 'demo-tazza' );
$pdf = $make( 'demo-ricettario' );
liberonda_privacy_eq( array( 'terms_shop', 'privacy_shop', 'marketing_shop' ), $items( $cup ), 'goods do not ask for the digital waiver' );
liberonda_privacy_ok( in_array( 'digital_content_waiver', $items( $pdf ), true ), 'downloads ask for the digital waiver' );
liberonda_privacy_eq( array( 'service' ), Liberonda_Privacy_WooCommerce_Shop::order_context( $make( 'demo-consulenza' ) )['products'], 'virtual product counts as a service' );

// Coverage of WooCommerce's own texts.
$all = Liberonda_Privacy_Consents::all();
liberonda_privacy_eq( array( 'terms' => true, 'privacy' => true ), Liberonda_Privacy_WooCommerce_Shop::covers( $all ), 'our items replace both native texts' );
$one = Liberonda_Privacy_Consents::get( 'terms_shop' );
$one['conditions']['countries'] = array( 'IT' );
liberonda_privacy_eq( false, Liberonda_Privacy_WooCommerce_Shop::covers( array( $one ), true )['terms'], 'an item that can vanish does not replace the native terms in the block' );
liberonda_privacy_eq( false, Liberonda_Privacy_WooCommerce_Shop::covers( array( Liberonda_Privacy_Consents::get( 'marketing_shop' ) ) )['terms'], 'marketing replaces nothing' );

// Recording.
$shown = Liberonda_Privacy_Consents::for_location( 'woocommerce_checkout', '', Liberonda_Privacy_WooCommerce_Shop::order_context( $pdf ) );
$yes   = array( 'terms_shop' => true, 'digital_content_waiver' => true );
liberonda_privacy_eq( array( 'terms_shop', 'digital_content_waiver' ), array_keys( Liberonda_Privacy_Consent_Renderer::errors( $shown, array() ) ), 'only mandatory boxes are missing' );
liberonda_privacy_eq( array(), Liberonda_Privacy_Consent_Renderer::errors( $shown, $yes ), 'marketing never blocks an order' );
Liberonda_Privacy_WooCommerce_Shop::record( $pdf, $shown, $yes );
Liberonda_Privacy_WooCommerce_Shop::record( wc_get_order( $pdf->get_id() ), $shown, $yes );
liberonda_privacy_eq( 4, count( Liberonda_Privacy_Records::for_order( $pdf->get_id() ) ), 'a retried payment is recorded once' );
liberonda_privacy_eq( array(), Liberonda_Privacy_WooCommerce_Shop::pay_items( $pdf ), 'paying later asks nothing twice' );
liberonda_privacy_eq( 3, count( Liberonda_Privacy_WooCommerce_Shop::pay_items( $cup ) ), 'an order made by hand is asked everything' );

// Block checkout: only the address of the request says that an order exists already.
$stored['privacy_register']              = Liberonda_Privacy_Presets::get( 'privacy_register' );
$stored['privacy_register']['required']  = true;
$stored['privacy_register']['display']   = 'checkbox';
$stored['privacy_register']['locations'] = array( 'woocommerce_register' );
$ask = function ( $body, $path = array(), $query = array() ) use ( $cup ) {
	$r = new WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
	$r->set_body_params( $body + array( 'extensions' => array( 'liberonda-privacy' => array( 'consents' => array( 'terms_shop' => true ), 'seen' => array( 'terms_shop' => Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 'terms_shop' ) ) ), 'locale' => 'it_IT' ) ) ) );
	$r->set_query_params( $query );
	$r->set_url_params( $path );
	try {
		Liberonda_Privacy_WooCommerce_Blocks::validate( $cup, $r );
	} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e ) {
		return $e->getAdditionalData()['items'];
	}
	return array();
};
liberonda_privacy_eq( array( 'privacy_register' ), $ask( array( 'create_account' => true ) ), 'creating an account asks for its box' );
liberonda_privacy_eq( array( 'privacy_register' ), $ask( array( 'create_account' => true, 'id' => 1 ) ), 'also with an order id in the body' );
liberonda_privacy_eq( array( 'privacy_register' ), $ask( array( 'create_account' => true ), array(), array( 'id' => 1 ) ), 'also with an order id in the query' );
liberonda_privacy_eq( array(), $ask( array( 'create_account' => true ), array( 'id' => $cup->get_id() ) ), 'paying an existing order creates no account' );

// Order screen and e-mails.
$out = function ( $cb ) {
	ob_start();
	$cb();
	return ob_get_clean();
};
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
$screen = wc_get_page_screen_id( 'shop-order' );
Liberonda_Privacy_WooCommerce_Shop::meta_box( $screen );
liberonda_privacy_ok( isset( $GLOBALS['wp_meta_boxes'][ $screen ]['normal']['low']['liberonda-privacy-consents'] ), "panel is on the order screen ($screen)" );
// Without the admin menu WordPress gives the orders page another name.
set_current_screen( 'shop_order' === $screen ? 'edit-shop_order' : 'woocommerce_page_wc-orders' );
liberonda_privacy_ok( in_array( 'liberonda_privacy_consents', Liberonda_Privacy_WooCommerce_Shop::hide_column( array(), get_current_screen() ), true ), 'list column is off by default' );
$cell = $out( function () use ( $pdf ) { Liberonda_Privacy_WooCommerce_Shop::column( 'liberonda_privacy_consents', $pdf->get_id() ); } );
liberonda_privacy_ok( strpos( $cell, Liberonda_Privacy_Consents::get( 'terms_shop' )['title'] ) !== false && ! strpos( $cell, Liberonda_Privacy_Consents::get( 'marketing_shop' )['title'] ), 'list column names what was accepted' );
$panel = $out( function () use ( $pdf ) { Liberonda_Privacy_WooCommerce_Shop::panel( $pdf ); } );
liberonda_privacy_eq( 4, substr_count( $panel, 'lbp-order__row' ), 'panel lists every item' );
liberonda_privacy_ok( strpos( $out( function () use ( $cup ) { Liberonda_Privacy_WooCommerce_Shop::panel( $cup ); } ), '<p>' ) === 0, 'panel explains an order without records' );
$mail = $out( function () use ( $pdf ) { Liberonda_Privacy_WooCommerce_Shop::email( $pdf ); } );
liberonda_privacy_ok( strpos( $mail, 'recesso' ) && ! strpos( $mail, 'novità' ), 'customer e-mail repeats only the digital waiver' );
liberonda_privacy_eq( '', $out( function () use ( $pdf ) { Liberonda_Privacy_WooCommerce_Shop::email( $pdf, true ); } ), 'nothing in the shop e-mails' );
liberonda_privacy_eq( '', $out( function () use ( $cup ) { Liberonda_Privacy_WooCommerce_Shop::email( $cup ); } ), 'nothing in ordinary e-mails' );

// Checkout page markup.
$native = '<div data-block-name="woocommerce/checkout"><div data-block-name="woocommerce/checkout-terms-block" class="x"></div><div data-block-name="woocommerce/checkout-actions-block" class="y"></div></div>';
$html   = Liberonda_Privacy_WooCommerce_Blocks::place( $native );
liberonda_privacy_ok( strpos( $html, 'liberonda-privacy/checkout-consents' ) < strpos( $html, 'checkout-actions-block' ), 'block goes before the order button' );
liberonda_privacy_ok( ! strpos( $html, 'checkout-terms-block' ), 'native terms block is dropped' );
liberonda_privacy_eq( $html, Liberonda_Privacy_WooCommerce_Blocks::place( $html ), 'block is added once' );
Liberonda_Privacy_Consents::save_all( array() );
liberonda_privacy_eq( $native, Liberonda_Privacy_WooCommerce_Blocks::place( $native ), 'page is untouched when nothing is placed' );

liberonda_privacy_done();
