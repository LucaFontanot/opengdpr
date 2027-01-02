<?php
/**
 * Wording of the final button at checkout. It has to say that the order must
 * be paid, otherwise the consumer is not bound (art. 8(2) Directive 2011/83/EU).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Order_Button {

	const BLOCK = 'woocommerce/checkout-actions-block';

	public static function init() {
		add_filter( 'liberonda_privacy_schema', array( __CLASS__, 'schema' ) );
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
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
		return Liberonda_Privacy_Settings::get( 'general', 'order_button' ) ? Liberonda_Privacy_Texts::get( 'order_button' ) : $text;
	}

	/** The block reads its label from a data attribute of the saved markup. */
	public static function block( $html ) {
		if ( ! Liberonda_Privacy_Settings::get( 'general', 'order_button' ) ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( 'div' ) ) {
			$tags->set_attribute( 'data-place-order-button-label', Liberonda_Privacy_Texts::get( 'order_button' ) );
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
		if ( Liberonda_Privacy_Settings::get( 'general', 'order_button' ) ) {
			return Liberonda_Privacy_Texts::get( 'order_button' );
		}
		$own = preg_match( '/<!-- wp:' . preg_quote( self::BLOCK, '/' ) . ' (\{.*?\}) (\/)?-->/', $page->post_content, $m ) ? json_decode( $m[1], true ) : array();
		return ! empty( $own['placeOrderButtonLabel'] ) ? $own['placeOrderButtonLabel'] : __( 'Place Order', 'woocommerce' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
	}

	/**
	 * Wordings that say it without doubt, per language. A button may carry more
	 * words, such as "continue to payment", without telling that the order binds,
	 * so the whole text has to match. What is not here has to be read by a person.
	 */
	const CLEAR = array(
		'(invia |conferma )?ordine con obbligo di pagare|ordina con obbligo di pagare|(ordina|acquista) e paga|paga( ora| adesso| subito)?|acquista( ora| adesso| subito)?|compra( ora| adesso| subito)?',
		'(place )?order with obligation to pay|(order|buy) and pay|pay( now)?|buy( now)?',
		'zahlungspflichtig bestellen|kostenpflichtig bestellen|(jetzt )?kaufen|(jetzt )?zahlungspflichtigen vertrag schließen',
		'commande(r)? avec obligation de paiement|(commander|acheter) et payer|(je )?paye(r|z)?( maintenant)?|acheter( maintenant)?',
		'pedido con obligación de pago|(pedir|comprar) y pagar|pagar( ahora)?|comprar( ahora)?',
		'encomenda com obrigação de pagar|encomendar com obrigação de pagar|(encomendar|comprar) e pagar|pagar( agora)?|comprar( agora)?',
		'bestel(ling|len)? met betalingsverplichting|bestellen en betalen|(nu )?(kopen|betalen)|koop nu|betaal nu',
		'zamówienie z obowiązkiem zapłaty|zamawiam z obowiązkiem zapłaty|(kupuję|zamawiam) i płacę|(kup|zapłać)( teraz)?',
	);

	/** Does a text make clear that ordering means paying? False means only that we cannot tell. */
	public static function is_clear( $text ) {
		$text = trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ), " .!›»→" );
		$law  = array_map( 'preg_quote', Liberonda_Privacy_Language::labels()['Order with obligation to pay'] );
		return (bool) preg_match( '/^(' . implode( '|', array_merge( self::CLEAR, $law ) ) . ')$/iu', $text );
	}
}
