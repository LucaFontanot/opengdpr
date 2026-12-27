<?php
/**
 * Consent items in the checkout block.
 *
 * The items are an inner block of the checkout. It is added when the page is
 * rendered, so existing checkout pages need no editing. Which items apply is
 * decided by the server and travels with the cart data; their texts are fixed
 * when the page loads and reach React as text and link segments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_WooCommerce_Blocks {

	const NS    = 'opengdpr';
	const BLOCK = 'opengdpr/checkout-consents';

	/** @var array|null { items, account, values, locale } accepted in this request. */
	private static $accepted = null;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( __CLASS__, 'register_integration' ) );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'extend_store_api' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::extend_store_api();
		}

		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'place' ), 20 );
		add_action( 'woocommerce_blocks_enqueue_checkout_block_scripts_before', array( __CLASS__, 'hide_native_terms' ) );

		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate' ), 10, 2 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'record_account' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'record' ) );
	}

	/* ---------- Block ---------- */

	public static function register_block() {
		$url = WPOG_PLUGIN_URL . 'assets/checkout/';
		wp_register_script( 'wpog-checkout-block', $url . 'block.js', array( 'wc-blocks-checkout', 'wc-blocks-data-store', 'wc-settings', 'wp-api-fetch', 'wp-data', 'wp-element' ), WPOG_VERSION, true );
		wp_register_script( 'wpog-checkout-block-editor', $url . 'block-editor.js', array( 'wpog-checkout-block', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-i18n' ), WPOG_VERSION, true );
		wp_set_script_translations( 'wpog-checkout-block-editor', 'opengdpr', WPOG_PLUGIN_DIR . 'languages' );
		wp_register_style( 'wpog-checkout-block', $url . 'block.css', array(), WPOG_VERSION );
		if ( class_exists( 'WPOG_Design' ) ) {
			WPOG_Design::attach( 'wpog-checkout-block' );
		}
		register_block_type( self::BLOCK, array(
			'api_version' => 3,
			'title'       => __( 'Consents and notices', 'opengdpr' ),
			'category'    => 'woocommerce',
			'parent'      => array( 'woocommerce/checkout-fields-block' ),
			'supports'    => array( 'html' => false, 'multiple' => false, 'reusable' => false, 'inserter' => false, 'align' => false ),
			'attributes'  => array(
				'lock' => array( 'type' => 'object', 'default' => array( 'remove' => true, 'move' => false ) ),
			),
			'style_handles' => array( 'wpog-checkout-block' ),
		) );
	}

	public static function register_integration( $registry ) {
		$registry->register( new class() implements \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {
			public function get_name() {
				return WPOG_WooCommerce_Blocks::NS;
			}
			public function initialize() {}
			public function get_script_handles() {
				return WPOG_WooCommerce_Checkout::has_items() ? array( 'wpog-checkout-block' ) : array();
			}
			public function get_editor_script_handles() {
				return array( 'wpog-checkout-block-editor' );
			}
			public function get_script_data() {
				return WPOG_WooCommerce_Blocks::script_data();
			}
		} );
	}

	/** Texts of every item that can appear, whatever its conditions. */
	private static function script_items( $locale ) {
		$items = array();
		foreach ( WPOG_Consents::all() as $item ) {
			$checkout = WPOG_Consents::is_placed( $item, WPOG_WooCommerce_Shop::CHECKOUT );
			if ( ! $item['active'] || ( ! $checkout && ! WPOG_Consents::is_placed( $item, WPOG_WooCommerce_Shop::REGISTER ) ) ) {
				continue;
			}
			$items[] = array(
				'id'       => $item['id'],
				'account'  => ! $checkout,
				'display'  => $item['display'],
				'required' => $item['required'],
				'modal'    => 'modal' === $item['link_mode'],
				'label'    => WPOG_Label::segments( WPOG_Consents::localized( $item, 'label', $locale ) ),
				'help'     => WPOG_Label::segments( WPOG_Consents::localized( $item, 'help', $locale ) ),
				'error'    => WPOG_Label::text( WPOG_Consents::localized( $item, 'error', $locale ), false ),
				'token'    => WPOG_Consents::token( $item, $locale ),
			);
		}
		return $items;
	}

	public static function script_data() {
		return array(
			'items'   => self::script_items( WPOG_Languages::current() ),
			'box'     => WPOG_Settings::get( 'design' )['checkbox']['box'],
			'locale'  => WPOG_Languages::current(),
			'native'  => ! self::replaces_native(),
			'account' => ! is_user_logged_in() && WC()->checkout()->is_registration_required(),
		);
	}

	/** Items WooCommerce's own terms notice would repeat. */
	private static function replaces_native() {
		$covers = WPOG_WooCommerce_Shop::covers( WPOG_Consents::for_location( WPOG_WooCommerce_Shop::CHECKOUT, '', WPOG_WooCommerce_Shop::cart_context() ), true );
		// The native text is about both documents, so it goes only when both are covered.
		return $covers['terms'] && ( $covers['privacy'] || ! wc_privacy_policy_page_id() );
	}

	/** WooCommerce 11.4 and later print the terms inside the actions block. */
	public static function hide_native_terms() {
		if ( ! is_admin() && self::replaces_native() ) {
			add_filter( 'woocommerce_checkout_show_terms', '__return_false' );
		}
	}

	/** Put our block before the order button and drop the separate terms block. */
	public static function place( $html ) {
		if ( false === strpos( $html, 'data-block-name="woocommerce/checkout-actions-block"' ) || ! WPOG_WooCommerce_Checkout::has_items() ) {
			return $html;
		}
		wp_enqueue_style( 'wpog-checkout-block' );
		// Opens linked documents in a window when an item asks for it.
		WPOG_Consent_Renderer::enqueue();
		if ( self::replaces_native() ) {
			$html = preg_replace( '#<div[^>]*data-block-name="woocommerce/checkout-terms-block"[^>]*>\s*</div>#', '', $html );
		}
		if ( false === strpos( $html, 'data-block-name="' . self::BLOCK . '"' ) ) {
			$html = preg_replace( '#<div[^>]*data-block-name="woocommerce/checkout-actions-block"#', '<div data-block-name="' . self::BLOCK . '" class="wp-block-opengdpr-checkout-consents"></div>$0', $html, 1 );
		}
		return $html;
	}

	/* ---------- Store API ---------- */

	public static function extend_store_api() {
		woocommerce_store_api_register_endpoint_data( array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
			'namespace'       => self::NS,
			'data_callback'   => array( __CLASS__, 'cart_data' ),
			'schema_callback' => function () {
				$ids = function ( $text ) {
					return array( 'description' => $text, 'type' => 'array', 'items' => array( 'type' => 'string' ), 'context' => array( 'view', 'edit' ), 'readonly' => true );
				};
				return array(
					'items'   => $ids( 'Consent items that apply to this cart.' ),
					'account' => $ids( 'Consent items that apply when an account is created with the order.' ),
				);
			},
		) );
		woocommerce_store_api_register_endpoint_data( array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
			'namespace'       => self::NS,
			'schema_callback' => function () {
				return array(
					'consents' => array( 'description' => 'Ticked consent items, as { id: boolean }.', 'type' => array( 'object', 'null' ), 'additionalProperties' => array( 'type' => 'boolean' ), 'context' => array() ),
					'seen'     => array( 'description' => 'Tokens of the texts that were shown, as { id: token }.', 'type' => array( 'object', 'null' ), 'additionalProperties' => array( 'type' => 'string' ), 'context' => array() ),
					'locale'   => array( 'description' => 'Language the texts were shown in.', 'type' => array( 'string', 'null' ), 'context' => array() ),
				);
			},
		) );
	}

	public static function cart_data() {
		$ctx = WPOG_WooCommerce_Shop::cart_context();
		return array(
			'items'   => wp_list_pluck( WPOG_Consents::for_location( WPOG_WooCommerce_Shop::CHECKOUT, '', $ctx ), 'id' ),
			'account' => $ctx['logged_in'] ? array() : wp_list_pluck( WPOG_WooCommerce_Shop::register_items( $ctx ), 'id' ),
		);
	}

	/**
	 * Final check before an order is placed. Also reached by express buttons,
	 * which skip the checks made in the browser.
	 */
	public static function validate( $order, $request ) {
		if ( 'POST' !== $request->get_method() ) {
			return;
		}
		$ctx      = WPOG_WooCommerce_Shop::order_context( $order );
		$sent     = isset( $request['extensions'][ self::NS ] ) ? (array) $request['extensions'][ self::NS ] : array();
		// WooCommerce adds the declared keys with empty values when a request leaves them out.
		$asked    = ! empty( $sent['consents'] ) || ! empty( $sent['locale'] );
		$raw      = $asked ? (array) $sent['consents'] : array();
		foreach ( ! empty( $sent['seen'] ) ? (array) $sent['seen'] : array() as $id => $token ) {
			$raw['_seen'][] = $id . '=' . $token;
		}
		$values   = WPOG_Consent_Renderer::posted( $raw );
		// Only the route for paying an order has an id; one in the body or the query means nothing.
		$path     = $request->get_url_params();
		$existing = ! empty( $path['id'] );
		$account  = ! $existing && ! is_user_logged_in() && ( ! empty( $request['create_account'] ) || WC()->checkout()->is_registration_required() );
		$items    = $existing ? WPOG_WooCommerce_Shop::pay_items( $order ) : WPOG_Consents::for_location( WPOG_WooCommerce_Shop::CHECKOUT, '', $ctx );

		// The page says its language: this answer comes from an address that may have none.
		$locale = WPOG_Languages::valid( isset( $sent['locale'] ) ? $sent['locale'] : null );
		$locale = $locale ? $locale : WPOG_Languages::current();

		self::$accepted = array(
			'items'   => $items,
			'account' => $account ? WPOG_WooCommerce_Shop::register_items( $ctx ) : array(),
			'values'  => $values,
			'locale'  => $locale,
		);

		$errors = WPOG_Languages::in( $locale, function () use ( $items, $values ) {
			return WPOG_Consent_Renderer::errors( array_merge( $items, self::$accepted['account'] ), $values );
		} );
		if ( ! $errors ) {
			// A payment button on a product or cart page never showed the items.
			if ( ! $asked ) {
				self::$accepted = null;
			}
			return;
		}
		$message = $asked ? implode( ' ', $errors ) : WPOG_Texts::get( 'shop_confirm_at_checkout', $locale );
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the rest is data for a JSON answer.
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'wpog_consent_required', esc_html( $message ), 400, array(
			'items' => array_keys( $errors ),
			// Lets the page replace texts that changed since it was opened.
			'texts' => WPOG_Languages::in( $locale, function () use ( $locale ) {
				return self::script_items( $locale );
			} ),
		) );
		// phpcs:enable
	}

	public static function record_account( $user_id ) {
		if ( self::$accepted ) {
			WPOG_WooCommerce_Shop::record_account( $user_id, self::$accepted['account'], self::$accepted['values'], array( 'page_url' => wc_get_checkout_url(), 'locale' => self::$accepted['locale'] ) );
		}
	}

	public static function record( $order ) {
		if ( self::$accepted ) {
			WPOG_WooCommerce_Shop::record( $order, self::$accepted['items'], self::$accepted['values'], array( 'locale' => self::$accepted['locale'] ) );
		}
	}
}
