<?php
/**
 * WooCommerce checkout: the classic form, the page for paying an existing order
 * and, through Liberonda_Privacy_WooCommerce_Blocks, the checkout block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_WooCommerce_Checkout extends Liberonda_Privacy_Integration {

	/** @var bool Printed since the terms area was last opened. */
	private $printed = false;

	/** @var array|null { items, account, values } validated in this request. */
	private $accepted = null;

	public function key() {
		return Liberonda_Privacy_WooCommerce_Shop::CHECKOUT;
	}

	public function name() {
		return __( 'WooCommerce checkout', 'liberonda-privacy' );
	}

	public function group() {
		return 'shop';
	}

	public function available() {
		return class_exists( 'WooCommerce' ) && version_compare( WC()->version, '8.6', '>=' );
	}

	public function note() {
		return class_exists( 'WooCommerce' ) && ! $this->available()
			? __( 'Update WooCommerce to version 8.6 or later to use this.', 'liberonda-privacy' )
			: '';
	}

	public function register() {
		Liberonda_Privacy_WooCommerce_Shop::init();
		Liberonda_Privacy_WooCommerce_Blocks::init();

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );

		add_action( 'woocommerce_checkout_before_terms_and_conditions', array( $this, 'replace_native' ), 1 );
		add_action( 'woocommerce_checkout_terms_and_conditions', array( $this, 'render' ), 40 );
		// Themes and extensions can switch the terms area off.
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_if_missing' ), 5 );
		add_action( 'woocommerce_pay_order_before_submit', array( $this, 'render_if_missing' ), 5 );
		add_action( 'woocommerce_after_checkout_registration_form', array( $this, 'render_account' ) );

		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'account_fragment' ) );

		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 10, 2 );
		add_action( 'woocommerce_created_customer', array( $this, 'record_account' ) );
		add_action( 'woocommerce_checkout_order_created', array( $this, 'record' ) );

		add_action( 'woocommerce_before_pay_action', array( $this, 'pay' ) );
	}

	/** Items can appear later through an AJAX refresh, so load for any placed item. */
	public function enqueue() {
		if ( ! is_checkout() || is_order_received_page() || ! self::has_items() ) {
			return;
		}
		Liberonda_Privacy_Consent_Renderer::enqueue();
		wp_enqueue_style( 'liberonda_privacy_checkout', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/checkout/classic.css', array( 'liberonda_privacy_forms' ), LIBERONDA_PRIVACY_VERSION );
		wp_enqueue_script( 'liberonda_privacy_checkout', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/checkout/classic.js', array( 'jquery' ), LIBERONDA_PRIVACY_VERSION, true );
	}

	public static function has_items() {
		foreach ( Liberonda_Privacy_Consents::all() as $item ) {
			if ( $item['active'] && ( Liberonda_Privacy_Consents::is_placed( $item, Liberonda_Privacy_WooCommerce_Shop::CHECKOUT ) || Liberonda_Privacy_Consents::is_placed( $item, Liberonda_Privacy_WooCommerce_Shop::REGISTER ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Order being paid on the "pay for order" page, or null. */
	private function order_to_pay() {
		global $wp;
		$id = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : 0;
		return $id ? wc_get_order( $id ) : null;
	}

	/** Hide WooCommerce's own checkbox and privacy text when our items say the same. */
	public function replace_native() {
		$this->printed = false;
		$order         = $this->order_to_pay();
		$ctx           = $order ? Liberonda_Privacy_WooCommerce_Shop::order_context( $order ) : Liberonda_Privacy_WooCommerce_Shop::cart_context();
		$covers        = Liberonda_Privacy_WooCommerce_Shop::covers( Liberonda_Privacy_Consents::for_location( $this->key(), '', $ctx ) );
		if ( $covers['terms'] ) {
			add_filter( 'woocommerce_get_terms_and_conditions_checkbox_text', '__return_empty_string', 99 );
			remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_terms_and_conditions_page_content', 30 );
		}
		if ( $covers['privacy'] ) {
			remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text', 20 );
		}
	}

	public function render() {
		$this->printed = true;
		$order         = $this->order_to_pay();
		$html          = $order
			? Liberonda_Privacy_Consent_Renderer::items( Liberonda_Privacy_WooCommerce_Shop::pay_items( $order ), $this->key() )
			: Liberonda_Privacy_Consent_Renderer::html( $this->key(), '', Liberonda_Privacy_WooCommerce_Shop::cart_context() );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the renderer.
	}

	public function render_if_missing() {
		if ( ! $this->printed ) {
			$this->render();
		}
		$this->printed = false;
	}

	/** Keeps the boxes outside the payment area up to date as well. */
	public function account_fragment( $fragments ) {
		if ( ! is_user_logged_in() ) {
			ob_start();
			$this->render_account();
			$html = ob_get_clean();
			if ( $html ) {
				$fragments['.lbp-create-account'] = $html;
			}
		}
		return $fragments;
	}

	/** Shown by the script only while "Create an account" is ticked. */
	public function render_account() {
		$html = Liberonda_Privacy_Consent_Renderer::items( Liberonda_Privacy_WooCommerce_Shop::register_items( Liberonda_Privacy_WooCommerce_Shop::cart_context() ), Liberonda_Privacy_WooCommerce_Shop::REGISTER );
		if ( $html ) {
			echo '<div class="lbp-create-account">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
		}
	}

	public function validate( $data, $errors ) {
		$ctx     = Liberonda_Privacy_WooCommerce_Shop::cart_context();
		$account = ! is_user_logged_in() && ( ! empty( $data['createaccount'] ) || WC()->checkout()->is_registration_required() );
		// Kept because the customer may be logged in by the time the order exists.
		$this->accepted = array(
			'items'   => Liberonda_Privacy_Consents::for_location( $this->key(), '', $ctx ),
			'account' => $account ? Liberonda_Privacy_WooCommerce_Shop::register_items( $ctx ) : array(),
			'values'  => Liberonda_Privacy_Consent_Renderer::posted(),
		);
		if ( ! empty( $data['woocommerce_checkout_update_totals'] ) ) {
			return;
		}
		$items = array_merge( $this->accepted['items'], $this->accepted['account'] );
		foreach ( $items as $item ) {
			if ( ! Liberonda_Privacy_Consents::as_seen( $item, $this->accepted['values'] ) ) {
				// Makes WooCommerce draw the boxes again, with the new text.
				WC()->session->set( 'refresh_totals', true );
			}
		}
		foreach ( Liberonda_Privacy_Consent_Renderer::errors( $items, $this->accepted['values'] ) as $id => $message ) {
			$errors->add( 'liberonda_privacy_' . $id, esc_html( $message ), array( 'id' => Liberonda_Privacy_Consent_Renderer::element_id( $id ) ) );
		}
	}

	public function record_account( $user_id ) {
		if ( $this->accepted ) {
			Liberonda_Privacy_WooCommerce_Shop::record_account( $user_id, $this->accepted['account'], $this->accepted['values'], array( 'page_url' => wc_get_checkout_url() ) );
		}
	}

	/** Orders that never went through the form carry no choices, so nothing is recorded. */
	public function record( $order ) {
		if ( $this->accepted ) {
			Liberonda_Privacy_WooCommerce_Shop::record( $order, $this->accepted['items'], $this->accepted['values'] );
		}
	}

	/** An error notice stops WooCommerce before the payment starts. */
	public function pay( $order ) {
		$items  = Liberonda_Privacy_WooCommerce_Shop::pay_items( $order );
		$values = Liberonda_Privacy_Consent_Renderer::posted();
		$errors = Liberonda_Privacy_Consent_Renderer::errors( $items, $values );
		foreach ( $errors as $id => $message ) {
			wc_add_notice( esc_html( $message ), 'error', array( 'id' => Liberonda_Privacy_Consent_Renderer::element_id( $id ) ) );
		}
		if ( ! $errors ) {
			Liberonda_Privacy_WooCommerce_Shop::record( $order, $items, $values );
		}
	}
}
