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

class Liberonda_Privacy_WooCommerce_Blocks {

	const NS    = 'liberonda-privacy';
	const BLOCK = 'liberonda-privacy/checkout-consents';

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
		$url = LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/checkout/';
		wp_register_script( 'liberonda_privacy_checkout_block', $url . 'block.js', array( 'wc-blocks-checkout', 'wc-blocks-data-store', 'wc-settings', 'wp-api-fetch', 'wp-data', 'wp-element' ), LIBERONDA_PRIVACY_VERSION, true );
		wp_register_script( 'liberonda_privacy_checkout_block_editor', $url . 'block-editor.js', array( 'liberonda_privacy_checkout_block', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-i18n' ), LIBERONDA_PRIVACY_VERSION, true );
		wp_set_script_translations( 'liberonda_privacy_checkout_block_editor', 'liberonda-privacy', LIBERONDA_PRIVACY_PLUGIN_DIR . 'languages' );
		wp_register_style( 'liberonda_privacy_checkout_block', $url . 'block.css', array(), LIBERONDA_PRIVACY_VERSION );
		if ( class_exists( 'Liberonda_Privacy_Design' ) ) {
			Liberonda_Privacy_Design::attach( 'liberonda_privacy_checkout_block' );
		}
		register_block_type( self::BLOCK, array(
			'api_version' => 3,
			'title'       => __( 'Consents and notices', 'liberonda-privacy' ),
			'category'    => 'woocommerce',
			'parent'      => array( 'woocommerce/checkout-fields-block' ),
			'supports'    => array( 'html' => false, 'multiple' => false, 'reusable' => false, 'inserter' => false, 'align' => false ),
			'attributes'  => array(
				'lock' => array( 'type' => 'object', 'default' => array( 'remove' => true, 'move' => false ) ),
			),
			'style_handles' => array( 'liberonda_privacy_checkout_block' ),
		) );
	}

	public static function register_integration( $registry ) {
		$registry->register( new class() implements \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {
			public function get_name() {
				return Liberonda_Privacy_WooCommerce_Blocks::NS;
			}
			public function initialize() {}
			public function get_script_handles() {
				return Liberonda_Privacy_WooCommerce_Checkout::has_items() ? array( 'liberonda_privacy_checkout_block' ) : array();
			}
			public function get_editor_script_handles() {
				return array( 'liberonda_privacy_checkout_block_editor' );
			}
			public function get_script_data() {
				return Liberonda_Privacy_WooCommerce_Blocks::script_data();
			}
		} );
	}

	/** Texts of every item that can appear, whatever its conditions. */
	private static function script_items( $locale ) {
		$items = array();
		foreach ( Liberonda_Privacy_Consents::all() as $item ) {
			$checkout = Liberonda_Privacy_Consents::is_placed( $item, Liberonda_Privacy_WooCommerce_Shop::CHECKOUT );
			if ( ! $item['active'] || ( ! $checkout && ! Liberonda_Privacy_Consents::is_placed( $item, Liberonda_Privacy_WooCommerce_Shop::REGISTER ) ) ) {
				continue;
			}
			$items[] = array(
				'id'       => $item['id'],
				'account'  => ! $checkout,
				'display'  => $item['display'],
				'required' => $item['required'],
				'modal'    => 'modal' === $item['link_mode'],
				'label'    => Liberonda_Privacy_Label::segments( Liberonda_Privacy_Consents::localized( $item, 'label', $locale ) ),
				'help'     => Liberonda_Privacy_Label::segments( Liberonda_Privacy_Consents::localized( $item, 'help', $locale ) ),
				'error'    => Liberonda_Privacy_Label::text( Liberonda_Privacy_Consents::localized( $item, 'error', $locale ), false ),
				'token'    => Liberonda_Privacy_Consents::token( $item, $locale ),
			);
		}
		return $items;
	}

	public static function script_data() {
		return array(
			'items'   => self::script_items( Liberonda_Privacy_Languages::current() ),
			'box'     => Liberonda_Privacy_Settings::get( 'design' )['checkbox']['box'],
			'locale'  => Liberonda_Privacy_Languages::current(),
			'native'  => ! self::replaces_native(),
			'account' => ! is_user_logged_in() && WC()->checkout()->is_registration_required(),
		);
	}

	/** Items WooCommerce's own terms notice would repeat. */
	private static function replaces_native() {
		$covers = Liberonda_Privacy_WooCommerce_Shop::covers( Liberonda_Privacy_Consents::for_location( Liberonda_Privacy_WooCommerce_Shop::CHECKOUT, '', Liberonda_Privacy_WooCommerce_Shop::cart_context() ), true );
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
		if ( false === strpos( $html, 'data-block-name="woocommerce/checkout-actions-block"' ) || ! Liberonda_Privacy_WooCommerce_Checkout::has_items() ) {
			return $html;
		}
		wp_enqueue_style( 'liberonda_privacy_checkout_block' );
		// Opens linked documents in a window when an item asks for it.
		Liberonda_Privacy_Consent_Renderer::enqueue();
		if ( self::replaces_native() ) {
			$html = preg_replace( '#<div[^>]*data-block-name="woocommerce/checkout-terms-block"[^>]*>\s*</div>#', '', $html );
		}
		if ( false === strpos( $html, 'data-block-name="' . self::BLOCK . '"' ) ) {
			$html = preg_replace( '#<div[^>]*data-block-name="woocommerce/checkout-actions-block"#', '<div data-block-name="' . self::BLOCK . '" class="wp-block-liberonda-privacy-checkout-consents"></div>$0', $html, 1 );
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
		$ctx = Liberonda_Privacy_WooCommerce_Shop::cart_context();
		return array(
			'items'   => wp_list_pluck( Liberonda_Privacy_Consents::for_location( Liberonda_Privacy_WooCommerce_Shop::CHECKOUT, '', $ctx ), 'id' ),
			'account' => $ctx['logged_in'] ? array() : wp_list_pluck( Liberonda_Privacy_WooCommerce_Shop::register_items( $ctx ), 'id' ),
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
		$ctx      = Liberonda_Privacy_WooCommerce_Shop::order_context( $order );
		$sent     = isset( $request['extensions'][ self::NS ] ) ? (array) $request['extensions'][ self::NS ] : array();
		// WooCommerce adds the declared keys with empty values when a request leaves them out.
		$asked    = ! empty( $sent['consents'] ) || ! empty( $sent['locale'] );
		$raw      = $asked ? (array) $sent['consents'] : array();
		foreach ( ! empty( $sent['seen'] ) ? (array) $sent['seen'] : array() as $id => $token ) {
			$raw['_seen'][] = $id . '=' . $token;
		}
		$values   = Liberonda_Privacy_Consent_Renderer::posted( $raw );
		// Only the route for paying an order has an id; one in the body or the query means nothing.
		$path     = $request->get_url_params();
		$existing = ! empty( $path['id'] );
		$account  = ! $existing && ! is_user_logged_in() && ( ! empty( $request['create_account'] ) || WC()->checkout()->is_registration_required() );
		$items    = $existing ? Liberonda_Privacy_WooCommerce_Shop::pay_items( $order ) : Liberonda_Privacy_Consents::for_location( Liberonda_Privacy_WooCommerce_Shop::CHECKOUT, '', $ctx );

		// The page says its language: this answer comes from an address that may have none.
		$locale = Liberonda_Privacy_Languages::valid( isset( $sent['locale'] ) ? $sent['locale'] : null );
		$locale = $locale ? $locale : Liberonda_Privacy_Languages::current();

		self::$accepted = array(
			'items'   => $items,
			'account' => $account ? Liberonda_Privacy_WooCommerce_Shop::register_items( $ctx ) : array(),
			'values'  => $values,
			'locale'  => $locale,
		);

		$errors = Liberonda_Privacy_Languages::in( $locale, function () use ( $items, $values ) {
			return Liberonda_Privacy_Consent_Renderer::errors( array_merge( $items, self::$accepted['account'] ), $values );
		} );
		if ( ! $errors ) {
			// A payment button on a product or cart page never showed the items.
			if ( ! $asked ) {
				self::$accepted = null;
			}
			return;
		}
		$message = $asked ? implode( ' ', $errors ) : Liberonda_Privacy_Texts::get( 'shop_confirm_at_checkout', $locale );
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the rest is data for a JSON answer.
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'liberonda_privacy_consent_required', esc_html( $message ), 400, array(
			'items' => array_keys( $errors ),
			// Lets the page replace texts that changed since it was opened.
			'texts' => Liberonda_Privacy_Languages::in( $locale, function () use ( $locale ) {
				return self::script_items( $locale );
			} ),
		) );
		// phpcs:enable
	}

	public static function record_account( $user_id ) {
		if ( self::$accepted ) {
			Liberonda_Privacy_WooCommerce_Shop::record_account( $user_id, self::$accepted['account'], self::$accepted['values'], array( 'page_url' => wc_get_checkout_url(), 'locale' => self::$accepted['locale'] ) );
		}
	}

	public static function record( $order ) {
		if ( self::$accepted ) {
			Liberonda_Privacy_WooCommerce_Shop::record( $order, self::$accepted['items'], self::$accepted['values'], array( 'locale' => self::$accepted['locale'] ) );
		}
	}
}
