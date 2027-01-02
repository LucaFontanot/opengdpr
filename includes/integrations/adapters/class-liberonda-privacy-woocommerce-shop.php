<?php
/**
 * What the WooCommerce adapters share: facts about the cart or order, coverage
 * of WooCommerce's own notices, recording, order screen and e-mails.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_WooCommerce_Shop {

	const CHECKOUT = 'woocommerce_checkout';
	const REGISTER = 'woocommerce_register';
	const META     = '_liberonda_privacy_consents';
	const COLUMN   = 'liberonda_privacy_consents';

	public static function init() {
		add_filter( 'liberonda_privacy_page_url', array( __CLASS__, 'page_url' ), 10, 3 );
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email' ), 15, 3 );
		Liberonda_Privacy_WooCommerce_Order_Documents::init();
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 40 );
		foreach ( array( 'manage_edit-shop_order_columns', 'manage_woocommerce_page_wc-orders_columns' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'add_column' ), 20 );
		}
		foreach ( array( 'manage_shop_order_posts_custom_column', 'manage_woocommerce_page_wc-orders_custom_column' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'column' ), 10, 2 );
		}
		add_filter( 'default_hidden_columns', array( __CLASS__, 'hide_column' ), 10, 2 );
	}

	/** Use WooCommerce's terms page until one is chosen in this plugin. */
	public static function page_url( $url, $which, $locale = null ) {
		if ( '' === $url && 'terms' === $which ) {
			$id = wc_terms_and_conditions_page_id();
			return $id > 0 ? Liberonda_Privacy_Languages::page_url( $id, $locale ) : '';
		}
		return $url;
	}

	public static function texts( $catalog ) {
		$catalog['shop_confirm_at_checkout'] = array(
			'section' => 'forms',
			'label'   => 'Express payment without the required confirmations',
			'en'      => 'Before paying we need your confirmation: go to the checkout page and tick the required boxes.',
			'it'      => 'Prima di pagare serve la tua conferma: vai alla pagina di pagamento e spunta le caselle obbligatorie.',
		);
		$catalog['shop_email_title'] = array(
			'section' => 'forms',
			'label'   => 'Order email: title above the confirmed statements',
			'en'      => 'What you confirmed with this order',
			'it'      => 'Cosa hai confermato con questo ordine',
		);
		return $catalog;
	}

	/* ---------- Facts used by the display conditions ---------- */

	public static function cart_context() {
		$products = array();
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $line ) {
			$products[] = $line['data'];
		}
		return self::context( $products, WC()->customer ? WC()->customer->get_billing_country() : '' );
	}

	public static function order_context( WC_Order $order ) {
		$products = array();
		foreach ( $order->get_items() as $line ) {
			$products[] = $line->get_product();
		}
		return self::context( $products, $order->get_billing_country() );
	}

	private static function context( $products, $country ) {
		$cats  = array();
		$kinds = array();
		foreach ( array_filter( $products ) as $p ) {
			// Variations inherit the categories of their parent product.
			foreach ( wc_get_product_term_ids( $p->get_parent_id() ? $p->get_parent_id() : $p->get_id(), 'product_cat' ) as $id ) {
				// Choosing a category also means its subcategories.
				$cats = array_merge( $cats, array( $id ), get_ancestors( $id, 'product_cat', 'taxonomy' ) );
			}
			$kinds[] = $p->is_downloadable() ? 'digital' : ( $p->is_virtual() ? 'service' : 'physical' );
		}
		return array(
			'country'      => $country,
			'product_cats' => array_values( array_unique( $cats ) ),
			'products'     => array_values( array_unique( $kinds ) ),
			'logged_in'    => is_user_logged_in(),
		);
	}

	/** Items for people who create an account while ordering, without those already at checkout. */
	public static function register_items( $ctx ) {
		return array_values( array_filter( Liberonda_Privacy_Consents::for_location( self::REGISTER, '', $ctx ), function ( $item ) {
			return ! Liberonda_Privacy_Consents::is_placed( $item, Liberonda_Privacy_WooCommerce_Shop::CHECKOUT );
		} ) );
	}

	/** Items to ask when an existing order is paid later: only what is still missing. */
	public static function pay_items( WC_Order $order ) {
		$settled = array();
		foreach ( Liberonda_Privacy_Records::for_order( $order->get_id() ) as $row ) {
			$settled[ $row['item'] ] = $row['action'];
		}
		return array_values( array_filter( Liberonda_Privacy_Consents::for_location( self::CHECKOUT, '', self::order_context( $order ) ), function ( $item ) use ( $settled ) {
			return ! isset( $settled[ $item['id'] ] ) || ( $item['required'] && 'given' !== $settled[ $item['id'] ] );
		} ) );
	}

	/* ---------- WooCommerce's own notices ---------- */

	/**
	 * Which of WooCommerce's own texts our items make redundant.
	 *
	 * @param array $items  Items shown to the customer.
	 * @param bool  $strict Ignore items that may disappear while the customer
	 *                      changes address or cart without a page load.
	 * @return array { terms: bool, privacy: bool }
	 */
	public static function covers( $items, $strict = false ) {
		$covers = array( 'terms' => false, 'privacy' => false );
		foreach ( $items as $item ) {
			$c = $item['conditions'];
			if ( $strict && ( $c['countries'] || $c['product_cats'] || ( ! empty( $c['products'] ) && 'all' !== $c['products'] ) ) ) {
				continue;
			}
			if ( 'terms' === $item['purpose'] ) {
				$covers['terms'] = true;
			}
			$text = Liberonda_Privacy_Consents::localized( $item, 'label' ) . Liberonda_Privacy_Consents::localized( $item, 'help' );
			if ( 'privacy' === $item['purpose'] || false !== strpos( $text, '](privacy)' ) ) {
				$covers['privacy'] = true;
			}
		}
		return $covers;
	}

	/* ---------- Recording ---------- */

	/**
	 * Store the choices made with an order. A customer who retries a failed
	 * payment sends the same choices again; they are recorded once.
	 */
	public static function record( WC_Order $order, $items, $values, $extra = array() ) {
		if ( ! $items ) {
			return;
		}
		$choices = array();
		foreach ( $items as $item ) {
			$seen      = Liberonda_Privacy_Consents::as_seen( $item, $values );
			$choices[] = $item['id'] . ':' . ( $seen ? $seen['version'] : 0 ) . ':' . (int) ! empty( $values[ $item['id'] ] );
		}
		$choices = implode( ',', $choices );
		if ( $order->get_meta( self::META ) === $choices ) {
			return;
		}
		Liberonda_Privacy_Records::log( $items, $values, array_merge( array(
			'source'       => self::CHECKOUT,
			/* translators: %s: order number */
			'source_title' => sprintf( __( 'Order %s', 'liberonda-privacy' ), $order->get_order_number() ),
			'object_id'    => $order->get_id(),
			'user_id'      => $order->get_customer_id(),
			'email'        => $order->get_billing_email(),
			'page_url'     => wc_get_checkout_url(),
			'place'        => Liberonda_Privacy_Editions::place_of( $order ),
		), $extra ) );
		$order->update_meta_data( self::META, $choices );
		$order->save_meta_data();
	}

	/** Store the choices made while creating an account. */
	public static function record_account( $user_id, $items, $values, $extra = array() ) {
		$user = get_userdata( $user_id );
		if ( $user && $items ) {
			Liberonda_Privacy_Records::log( $items, $values, array_merge( array(
				'source'       => self::REGISTER,
				'source_title' => __( 'Account registration', 'liberonda-privacy' ),
				'user_id'      => $user_id,
				'email'        => $user->user_email,
				'page_url'     => wc_get_page_permalink( 'myaccount' ),
			), $extra ) );
		}
	}

	/* ---------- Order screen ---------- */

	public static function meta_box( $screen ) {
		$order_screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		if ( in_array( $screen, array( 'shop_order', $order_screen ), true ) ) {
			add_meta_box( 'liberonda-privacy-consents', __( 'Consents', 'liberonda-privacy' ), array( __CLASS__, 'panel' ), $screen, 'normal', 'low' );
		}
	}

	/** @param WP_Post|WC_Order $object Depends on where WooCommerce stores its orders. */
	public static function panel( $object ) {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		$rows  = $order ? Liberonda_Privacy_Records::for_order( $order->get_id() ) : array();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing was recorded for this order. It may have been created by hand or before consents were set up.', 'liberonda-privacy' ) . '</p>';
			return;
		}
		wp_enqueue_style( 'liberonda_privacy_order', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/checkout/order.css', array(), LIBERONDA_PRIVACY_VERSION );
		echo '<ul class="lbp-order">';
		foreach ( $rows as $row ) {
			$item  = Liberonda_Privacy_Consents::get( $row['item'] );
			$state = self::state( $row['action'] );
			$docs  = array();
			foreach ( $row['documents'] ? (array) json_decode( $row['documents'], true ) : array() as $doc ) {
				if ( empty( $doc['url'] ) ) {
					continue;
				}
				$name   = ! empty( $doc['version'] )
					/* translators: %s: document version */
					? sprintf( __( 'Document version %s', 'liberonda-privacy' ), $doc['version'] )
					: __( 'Linked document', 'liberonda-privacy' );
				$docs[] = '<a href="' . esc_url( $doc['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $name ) . '</a>';
			}
			printf(
				'<li class="lbp-order__row"><span class="lbp-order__state lbp-order__state--%1$s">%2$s</span><div><strong>%3$s</strong><p>%4$s</p><small>%5$s</small></div></li>',
				esc_attr( $state[0] ),
				esc_html( $state[1] ),
				esc_html( $item ? $item['title'] : $row['item'] ),
				nl2br( esc_html( $row['text'] ) ),
				implode( ' · ', array_merge( // phpcs:ignore WordPress.Security.EscapeOutput -- every part is escaped here or above.
					array(
						esc_html( self::when( $row['created_at'] ) ),
						/* translators: %d: version number of the text */
						esc_html( sprintf( __( 'Text version %d', 'liberonda-privacy' ), $row['item_version'] ) ),
					),
					$docs
				) )
			);
		}
		echo '</ul>';
	}

	/** Stored UTC time in the site's time zone, format and language. */
	private static function when( $gmt ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $gmt . ' UTC' ) );
	}

	/** { css name, label } for a recorded action. */
	private static function state( $action ) {
		$states = array(
			'given'     => array( 'yes', __( 'Accepted', 'liberonda-privacy' ) ),
			'unconfirmed' => array( 'info', __( 'Ticked, address not confirmed', 'liberonda-privacy' ) ),
			'refused'   => array( 'no', __( 'Not accepted', 'liberonda-privacy' ) ),
			'shown'     => array( 'info', __( 'Shown', 'liberonda-privacy' ) ),
			'objected'  => array( 'no', __( 'Objected', 'liberonda-privacy' ) ),
			'withdrawn' => array( 'no', __( 'Withdrawn', 'liberonda-privacy' ) ),
			'lifted'    => array( 'info', __( 'Objection lifted', 'liberonda-privacy' ) ),
		);
		return isset( $states[ $action ] ) ? $states[ $action ] : array( 'info', $action );
	}

	public static function add_column( $columns ) {
		$columns[ self::COLUMN ] = __( 'Consents', 'liberonda-privacy' );
		return $columns;
	}

	/** Off until chosen under "Screen options". */
	public static function hide_column( $hidden, $screen ) {
		if ( in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			$hidden[] = self::COLUMN;
		}
		return $hidden;
	}

	public static function column( $column, $order ) {
		// Hidden columns are printed too; do not query for them.
		if ( self::COLUMN !== $column || in_array( $column, get_hidden_columns( get_current_screen() ), true ) ) {
			return;
		}
		$titles = array();
		foreach ( Liberonda_Privacy_Records::for_order( $order instanceof WC_Order ? $order->get_id() : absint( $order ) ) as $row ) {
			if ( 'given' === $row['action'] ) {
				$item                     = Liberonda_Privacy_Consents::get( $row['item'] );
				$titles[ $row['item'] ] = $item ? $item['title'] : $row['item'];
			} elseif ( in_array( $row['action'], array( 'withdrawn', 'refused' ), true ) ) {
				unset( $titles[ $row['item'] ] );
			}
		}
		echo $titles ? esc_html( implode( ', ', $titles ) ) : '<span aria-hidden="true">–</span>';
	}

	/* ---------- E-mails ---------- */

	/** Only items marked "repeat in the order e-mail" that the customer accepted. */
	public static function email( $order, $sent_to_admin = false, $plain_text = false ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order ) {
			return;
		}
		$lines = array();
		foreach ( Liberonda_Privacy_Records::for_order( $order->get_id() ) as $row ) {
			$item = Liberonda_Privacy_Consents::get( $row['item'] );
			if ( 'given' === $row['action'] && $item && ! empty( $item['email'] ) ) {
				$lines[ $row['item'] ] = $row['text'] . ' (' . self::when( $row['created_at'] ) . ')';
			}
		}
		if ( ! $lines ) {
			return;
		}
		$title = Liberonda_Privacy_Texts::get( 'shop_email_title' );
		if ( $plain_text ) {
			echo "\n" . esc_html( $title ) . "\n\n" . esc_html( implode( "\n\n", $lines ) ) . "\n";
			return;
		}
		echo '<h2>' . esc_html( $title ) . '</h2>';
		foreach ( $lines as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}
	}
}
