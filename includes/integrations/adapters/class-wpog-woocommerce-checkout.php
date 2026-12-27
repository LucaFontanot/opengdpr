<?php
/**
 * WooCommerce checkout: the classic form, the page for paying an existing order
 * and, through WPOG_WooCommerce_Blocks, the checkout block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_WooCommerce_Checkout extends WPOG_Integration {

	/** @var bool Printed since the terms area was last opened. */
	private $printed = false;

	/** @var array|null { items, account, values } validated in this request. */
	private $accepted = null;

	public function key() {
		return WPOG_WooCommerce_Shop::CHECKOUT;
	}

	public function name() {
		return __( 'WooCommerce checkout', 'opengdpr' );
	}

	public function group() {
		return 'shop';
	}

	public function available() {
		return class_exists( 'WooCommerce' ) && version_compare( WC()->version, '8.6', '>=' );
	}

	public function note() {
		return class_exists( 'WooCommerce' ) && ! $this->available()
			? __( 'Update WooCommerce to version 8.6 or later to use this.', 'opengdpr' )
			: '';
	}

	public function register() {
		WPOG_WooCommerce_Shop::init();
		WPOG_WooCommerce_Blocks::init();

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
		WPOG_Consent_Renderer::enqueue();
		wp_enqueue_style( 'wpog-checkout', WPOG_PLUGIN_URL . 'assets/checkout/classic.css', array( 'wpog-forms' ), WPOG_VERSION );
		wp_enqueue_script( 'wpog-checkout', WPOG_PLUGIN_URL . 'assets/checkout/classic.js', array( 'jquery' ), WPOG_VERSION, true );
	}

	public static function has_items() {
		foreach ( WPOG_Consents::all() as $item ) {
			if ( $item['active'] && ( WPOG_Consents::is_placed( $item, WPOG_WooCommerce_Shop::CHECKOUT ) || WPOG_Consents::is_placed( $item, WPOG_WooCommerce_Shop::REGISTER ) ) ) {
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
		$ctx           = $order ? WPOG_WooCommerce_Shop::order_context( $order ) : WPOG_WooCommerce_Shop::cart_context();
		$covers        = WPOG_WooCommerce_Shop::covers( WPOG_Consents::for_location( $this->key(), '', $ctx ) );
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
			? WPOG_Consent_Renderer::items( WPOG_WooCommerce_Shop::pay_items( $order ), $this->key() )
			: WPOG_Consent_Renderer::html( $this->key(), '', WPOG_WooCommerce_Shop::cart_context() );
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
				$fragments['.wpog-create-account'] = $html;
			}
		}
		return $fragments;
	}

	/** Shown by the script only while "Create an account" is ticked. */
	public function render_account() {
		$html = WPOG_Consent_Renderer::items( WPOG_WooCommerce_Shop::register_items( WPOG_WooCommerce_Shop::cart_context() ), WPOG_WooCommerce_Shop::REGISTER );
		if ( $html ) {
			echo '<div class="wpog-create-account">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the renderer.
		}
	}

	public function validate( $data, $errors ) {
		$ctx     = WPOG_WooCommerce_Shop::cart_context();
		$account = ! is_user_logged_in() && ( ! empty( $data['createaccount'] ) || WC()->checkout()->is_registration_required() );
		// Kept because the customer may be logged in by the time the order exists.
		$this->accepted = array(
			'items'   => WPOG_Consents::for_location( $this->key(), '', $ctx ),
			'account' => $account ? WPOG_WooCommerce_Shop::register_items( $ctx ) : array(),
			'values'  => WPOG_Consent_Renderer::posted(),
		);
		if ( ! empty( $data['woocommerce_checkout_update_totals'] ) ) {
			return;
		}
		$items = array_merge( $this->accepted['items'], $this->accepted['account'] );
		foreach ( $items as $item ) {
			if ( ! WPOG_Consents::as_seen( $item, $this->accepted['values'] ) ) {
				// Makes WooCommerce draw the boxes again, with the new text.
				WC()->session->set( 'refresh_totals', true );
			}
		}
		foreach ( WPOG_Consent_Renderer::errors( $items, $this->accepted['values'] ) as $id => $message ) {
			$errors->add( 'wpog_' . $id, esc_html( $message ), array( 'id' => WPOG_Consent_Renderer::element_id( $id ) ) );
		}
	}

	public function record_account( $user_id ) {
		if ( $this->accepted ) {
			WPOG_WooCommerce_Shop::record_account( $user_id, $this->accepted['account'], $this->accepted['values'], array( 'page_url' => wc_get_checkout_url() ) );
		}
	}

	/** Orders that never went through the form carry no choices, so nothing is recorded. */
	public function record( $order ) {
		if ( $this->accepted ) {
			WPOG_WooCommerce_Shop::record( $order, $this->accepted['items'], $this->accepted['values'] );
		}
	}

	/** An error notice stops WooCommerce before the payment starts. */
	public function pay( $order ) {
		$items  = WPOG_WooCommerce_Shop::pay_items( $order );
		$values = WPOG_Consent_Renderer::posted();
		$errors = WPOG_Consent_Renderer::errors( $items, $values );
		foreach ( $errors as $id => $message ) {
			wc_add_notice( esc_html( $message ), 'error', array( 'id' => WPOG_Consent_Renderer::element_id( $id ) ) );
		}
		if ( ! $errors ) {
			WPOG_WooCommerce_Shop::record( $order, $items, $values );
		}
	}
}
