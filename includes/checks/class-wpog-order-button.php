<?php
/**
 * Wording of the final button at checkout. It has to say that the order must
 * be paid, otherwise the consumer is not bound (art. 8(2) Directive 2011/83/EU).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Order_Button {

	const BLOCK = 'woocommerce/checkout-actions-block';

	public static function init() {
		add_filter( 'wpog_schema', array( __CLASS__, 'schema' ) );
		add_filter( 'wpog_texts_catalog', array( __CLASS__, 'texts' ) );
		// After themes and gateways, so the shop shows one wording.
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'label' ), 90 );
		add_filter( 'render_block_' . self::BLOCK, array( __CLASS__, 'block' ) );
	}

	public static function schema( $groups ) {
		$groups['general'] += array( 'order_button' => array( 'bool', 0 ) );
		return $groups;
	}

	public static function texts( $catalog ) {
		$catalog['order_button'] = array(
			'section' => 'forms',
			'label'   => 'Final button at checkout',
			'en'      => 'Order with obligation to pay',
			'it'      => 'Ordine con obbligo di pagare',
		);
		return $catalog;
	}

	public static function label( $text ) {
		return WPOG_Settings::get( 'general', 'order_button' ) ? WPOG_Texts::get( 'order_button' ) : $text;
	}

	/** The block reads its label from a data attribute of the saved markup. */
	public static function block( $html ) {
		if ( ! WPOG_Settings::get( 'general', 'order_button' ) ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( 'div' ) ) {
			$tags->set_attribute( 'data-place-order-button-label', WPOG_Texts::get( 'order_button' ) );
		}
		return $tags->get_updated_html();
	}

	/** What customers read on the button now. */
	public static function current() {
		$page  = get_post( wc_get_page_id( 'checkout' ) );
		$block = $page && has_block( 'woocommerce/checkout', $page );
		if ( ! $block ) {
			/** This filter is documented in WooCommerce. */
			return (string) apply_filters( 'woocommerce_order_button_text', __( 'Place order', 'woocommerce' ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook and text of WooCommerce.
		}
		if ( WPOG_Settings::get( 'general', 'order_button' ) ) {
			return WPOG_Texts::get( 'order_button' );
		}
		$own = preg_match( '/<!-- wp:' . preg_quote( self::BLOCK, '/' ) . ' (\{.*?\}) (\/)?-->/', $page->post_content, $m ) ? json_decode( $m[1], true ) : array();
		return ! empty( $own['placeOrderButtonLabel'] ) ? $own['placeOrderButtonLabel'] : __( 'Place Order', 'woocommerce' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
	}

	/** Does a text make clear that ordering means paying? */
	public static function is_clear( $text ) {
		return (bool) preg_match( '/pag(a|o|are|amento)\b|pay|buy|acquist|compra|zahlungspflichtig|kaufen|payer|paiement|achet|pagar|kopen|betal|kup|zapłat|płac/iu', $text );
	}
}
