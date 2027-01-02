<?php
/**
 * Tells the connected services that somebody bought something, on the page that
 * thanks for the order and nowhere else.
 *
 * The page carries the numbers of the order, without name, address, e-mail or
 * telephone. advertising.js sends them to a service only when the visitor allows
 * it, and once. Nothing is sent from the server.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Conversions {

	/** { service: the field of its connection that the browser needs, or '' }. Services without a documented call are left out. */
	const SERVICES = array(
		'google-analytics' => 'id',
		'google-ads'       => 'id',
		'meta-pixel'       => '',
		'microsoft-ads'    => '',
		'tiktok-pixel'     => '',
		'pinterest-tag'    => '',
		'linkedin-insight' => '',
		'snap-pixel'       => '',
		'x-ads'            => '',
		'taboola'          => 'id',
		'outbrain'         => '',
		'matomo'           => '',
		'matomo-cloud'     => '',
	);

	/** Services that know the purchase by a name or number of the owner's account. */
	const NAMES = array(
		'google-ads'       => array( 'field' => 'google_ads_label', 'example' => 'AbC-D_efG-h12_34-567', 'pattern' => '[A-Za-z0-9_-]{6,40}', 'needed' => true ),
		'linkedin-insight' => array( 'field' => 'linkedin_conversion', 'example' => '12345678', 'pattern' => '\d{3,15}', 'needed' => true ),
		'x-ads'            => array( 'field' => 'x_event', 'example' => 'tw-abc12-def34', 'pattern' => 'tw-[a-z0-9]{3,12}-[a-z0-9]{3,12}', 'needed' => true ),
		'taboola'          => array( 'field' => 'taboola_event', 'example' => 'make_purchase', 'pattern' => '[A-Za-z0-9_-]{1,60}', 'needed' => false ),
		'outbrain'         => array( 'field' => 'outbrain_event', 'example' => 'Purchase', 'pattern' => '[A-Za-z0-9 _-]{1,60}', 'needed' => false ),
	);

	/** Orders older than this are not counted: the link in an e-mail opens the same page for months. */
	const RECENT = DAY_IN_SECONDS;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'keep_out_of_caches' ), 1 );
	}

	/* --------------------------------------------------------- Settings */

	/** What the owner typed, '' for nothing, or null when it cannot be right. A whole snippet may be pasted. */
	public static function clean_name( $slug, $typed ) {
		$n     = self::NAMES[ $slug ];
		$typed = trim( substr( $typed, 0, 5000 ) );
		if ( 'google-ads' === $slug && preg_match( '~AW-\d+/(' . $n['pattern'] . ')~', $typed, $m ) ) {
			return $m[1];
		}
		if ( 'x-ads' === $slug && preg_match( '~(' . $n['pattern'] . ')~i', $typed, $m ) ) {
			return strtolower( $m[1] );
		}
		return '' === $typed || preg_match( '~^' . $n['pattern'] . '$~D', $typed ) ? $typed : null;
	}

	private static function name_of( $slug ) {
		if ( ! isset( self::NAMES[ $slug ] ) ) {
			return '';
		}
		$name = (string) self::clean_name( $slug, (string) Liberonda_Privacy_Advertising::get( self::NAMES[ $slug ]['field'] ) );
		return '' === $name && ! self::NAMES[ $slug ]['needed'] ? self::NAMES[ $slug ]['example'] : $name;
	}

	/** Active plugins that already belong to a service and may send its purchases. */
	private static function others( $slug ) {
		$s      = Liberonda_Privacy_Services::get( $slug );
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$out = array();
		foreach ( $s ? array_intersect( $s['plugins'], $active ) : array() as $file ) {
			$path  = WP_PLUGIN_DIR . '/' . $file;
			$data  = is_readable( $path ) ? get_file_data( $path, array( 'name' => 'Plugin Name' ) ) : array();
			$out[] = empty( $data['name'] ) ? dirname( $file ) : $data['name'];
		}
		return $out;
	}

	public static function payload() {
		$chosen = Liberonda_Privacy_Advertising::get( 'conversions' );
		$list   = array();
		foreach ( self::SERVICES as $slug => $field ) {
			if ( null === Liberonda_Privacy_Connections::running( $slug ) ) {
				continue;
			}
			$n      = isset( self::NAMES[ $slug ] ) ? self::NAMES[ $slug ] : null;
			$list[] = array(
				'slug'    => $slug,
				'name'    => Liberonda_Privacy_Services::get( $slug )['name'],
				'on'      => in_array( $slug, $chosen, true ),
				'field'   => $n ? $n['field'] : '',
				'example' => $n ? $n['example'] : '',
				'needed'  => $n ? $n['needed'] : false,
				'missing' => $n && '' === self::name_of( $slug ),
				'other'   => self::others( $slug ),
			);
		}
		return array( 'shop' => class_exists( 'WooCommerce' ), 'services' => $list );
	}

	/** { service: { id, name } } that get the purchases now. */
	private static function receivers() {
		$out = array();
		foreach ( Liberonda_Privacy_Advertising::get( 'conversions' ) as $slug ) {
			$values = Liberonda_Privacy_Connections::running( $slug );
			$name   = self::name_of( $slug );
			if ( null === $values || self::others( $slug ) || ( '' === $name && isset( self::NAMES[ $slug ] ) ) ) {
				continue;
			}
			$field        = self::SERVICES[ $slug ];
			$out[ $slug ] = array( 'id' => $field && isset( $values[ $field ] ) ? $values[ $field ] : '', 'name' => $name );
		}
		return $out;
	}

	/* ------------------------------------------------------- In the page */

	/** The order of the page that thanks for it, if whoever opens the page holds its key. */
	private static function order() {
		if ( ! Liberonda_Privacy_Advertising::get( 'conversions' ) || ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return null;
		}
		$order = wc_get_order( absint( get_query_var( 'order-received' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the key of the order is the proof.
		$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		return $order instanceof WC_Order && '' !== $order->get_order_key() && hash_equals( $order->get_order_key(), $key ) ? $order : null;
	}

	/** The page belongs to one customer. */
	public static function keep_out_of_caches() {
		if ( self::order() ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions -- known to every page cache.
			}
			nocache_headers();
		}
	}

	/** Data for advertising.js, or null. It does not depend on the choice of the visitor. */
	public static function on_this_page() {
		$order = self::order();
		if ( ! $order || ! self::counts( $order ) ) {
			return null;
		}
		$to = self::receivers();
		return $to ? array( 'to' => $to, 'order' => self::data( $order ) ) : null;
	}

	public static function counts( $order ) {
		$made = $order->get_date_created();
		if ( ! $made || $made->getTimestamp() < time() - self::RECENT || $order->has_status( array( 'failed', 'cancelled', 'refunded', 'checkout-draft', 'trash' ) ) ) {
			return false;
		}
		return 'paid' === Liberonda_Privacy_Advertising::get( 'conversions_when' ) ? $order->is_paid() : true;
	}

	/** Numbers of an order. Names of products can say something about health or beliefs, so the owner decides. */
	public static function data( $order ) {
		$names = (bool) Liberonda_Privacy_Advertising::get( 'conversions_names' );
		$items = array();
		$goods = 0;
		foreach ( $order->get_items() as $item ) {
			$quantity = (float) $item->get_quantity();
			$total    = (float) $item->get_total();
			$goods   += $total;
			if ( $quantity > 0 ) {
				$row = array( 'id' => (string) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() ), 'quantity' => $quantity, 'price' => round( $total / $quantity, 2 ) );
				if ( $names ) {
					$row['name'] = $item->get_name();
				}
				$items[] = $row;
			}
		}
		foreach ( $order->get_fees() as $fee ) {
			$goods += (float) $fee->get_total();
		}
		return array(
			'number'   => (string) $order->get_order_number(),
			// The same on every load, and nobody can compute it from the number.
			'event'    => substr( Liberonda_Privacy_Secret::hash( 'purchase|' . $order->get_id() ), 0, 32 ),
			'currency' => $order->get_currency(),
			// Goods without taxes and delivery.
			'value'    => round( $goods, 2 ),
			'total'    => round( (float) $order->get_total(), 2 ),
			'tax'      => round( (float) $order->get_total_tax(), 2 ),
			'shipping' => round( (float) $order->get_shipping_total(), 2 ),
			'items'    => $items,
		);
	}
}
