<?php
/**
 * Online withdrawal function for WooCommerce shops (art. 11a of Directive
 * 2011/83/EU, art. 54-bis of the Italian consumer code): the rules.
 *
 * Period: 14 days, or longer if the shop grants more, from delivery. The shop
 * plugin does not record delivery, so in order of preference we use
 *  1. the delivery date typed in the order screen or supplied by a courier
 *     integration through the filter 'liberonda_privacy_order_delivered_at';
 *  2. the date the order was completed plus a generous transit time, because
 *     "completed" often means "sent";
 *  3. nothing: the function stays open.
 * Orders with nothing to ship count from the order or payment date, whichever
 * is later. A late statement is never rejected: a person has to look at it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-liberonda-privacy-withdrawal-form.php';
require_once __DIR__ . '/class-liberonda-privacy-withdrawal-admin.php';

class Liberonda_Privacy_Withdrawal {

	const META           = '_liberonda_privacy_withdrawal';
	const META_DELIVERED = '_liberonda_privacy_delivered_at';
	const META_REQUEST   = '_liberonda_privacy_withdrawal_request';
	const STATUS         = 'withdrawal';
	const HOOK           = 'liberonda_privacy_withdrawal_deliver';
	const RETRY          = 'liberonda_privacy_withdrawal_retry';

	/** Messages still due for a statement, in the column 'owed'. */
	const OWES_RECEIPT = 1;
	const OWES_NOTICE  = 2;

	/** Statements a day for one order. */
	const PER_ORDER = 30;

	/**
	 * Exceptions a merchant can choose, and their effect on the online function.
	 * 'excluded': no right, the item cannot be selected.
	 * 'conditional': the right exists until something happens after delivery, so
	 *   the item stays selectable and the merchant decides when it comes back.
	 * 'waiver': excluded only if this order holds the express request and
	 *   acknowledgement of the buyer.
	 */
	const REASONS = array(
		'custom_made'       => 'excluded',
		'perishable'        => 'excluded',
		'sealed_hygiene'    => 'conditional',
		'mixed'             => 'conditional',
		'sealed_media'      => 'conditional',
		'digital'           => 'waiver',
		'service'           => 'conditional',
		'dated_services'    => 'excluded',
		'periodicals'       => 'excluded',
		'alcohol'           => 'excluded',
		'price_fluctuation' => 'excluded',
		'urgent_repairs'    => 'excluded',
		'auction'           => 'excluded',
	);

	const CLOSED_STATUSES = array( 'cancelled', 'failed', 'refunded', 'trash', 'checkout-draft', 'auto-draft' );

	public static function init() {
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ) );
		add_action( self::HOOK, array( __CLASS__, 'deliver' ) );
		add_action( self::RETRY, array( __CLASS__, 'retry' ) );
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'tell_held' ) );
		Liberonda_Privacy_Withdrawal_Form::init();
		Liberonda_Privacy_Withdrawal_Admin::init();
	}

	public static function enabled() {
		return function_exists( 'wc_get_order' )
			&& Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_enabled' )
			&& 'business' !== Liberonda_Privacy_Settings::get( 'profile', 'sells_to' );
	}

	/** Whether the shop plugin's own withdrawal page is switched on as well. */
	public static function shop_function_active() {
		return class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' )
			&& did_action( 'init' )
			&& \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'order_withdrawal' );
	}

	/* ---------- period ---------- */

	public static function days() {
		return max( 14, (int) Liberonda_Privacy_Settings::get( 'profile', 'returns_days' ) );
	}

	/** UTC datetime of the last delivery, or ''. */
	public static function delivered_at( $order ) {
		return (string) apply_filters( 'liberonda_privacy_order_delivered_at', (string) $order->get_meta( self::META_DELIVERED ), $order );
	}

	/** UTC datetime when the period ends, or '' when it has not started as far as we know. */
	public static function deadline( $order ) {
		$utc = function ( $date ) {
			return $date ? gmdate( 'Y-m-d H:i:s', $date->getTimestamp() ) : '';
		};
		$end = '';
		if ( self::has_goods( $order ) ) {
			$delivered = self::delivered_at( $order );
			$completed = $utc( $order->get_date_completed() );
			if ( $delivered ) {
				$end = Liberonda_Privacy_Request_Dates::add_days( $delivered, self::days() );
			} elseif ( $completed ) {
				$end = Liberonda_Privacy_Request_Dates::add_days( $completed, self::days() + (int) Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_transit_days' ) );
			}
		} else {
			$start = max( $utc( $order->get_date_created() ), $utc( $order->get_date_paid() ) );
			$end   = $start ? Liberonda_Privacy_Request_Dates::add_days( $start, self::days() ) : '';
		}
		/** End of the withdrawal period of an order; '' keeps the function open. */
		return (string) apply_filters( 'liberonda_privacy_withdrawal_deadline', $end, $order );
	}

	private static function has_goods( $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( self::is_goods( $item ) ) {
				return true;
			}
		}
		return false;
	}

	public static function is_late( $order ) {
		$end = self::deadline( $order );
		return '' !== $end && $end < current_time( 'mysql', true );
	}

	/** Whether to offer the function for an order in links, e-mails and the account. */
	public static function available( $order ) {
		if ( ! self::enabled() || ! $order instanceof WC_Order || in_array( $order->get_status(), self::CLOSED_STATUSES, true ) || self::is_late( $order ) ) {
			return false;
		}
		foreach ( self::items( $order ) as $item ) {
			if ( ! $item['blocked'] && $item['left'] > 0 ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- items and exceptions ---------- */

	/** Exception that applies to a product: its own setting, then its categories and their parents. */
	public static function reason( $product_id ) {
		$own = (string) get_post_meta( $product_id, self::META, true );
		if ( 'none' === $own || isset( self::REASONS[ $own ] ) ) {
			return 'none' === $own ? '' : $own;
		}
		$terms = get_the_terms( $product_id, 'product_cat' );
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			foreach ( array_merge( array( $term->term_id ), get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) ) as $id ) {
				$reason = (string) get_term_meta( $id, self::META, true );
				if ( isset( self::REASONS[ $reason ] ) ) {
					return $reason;
				}
			}
		}
		return '';
	}

	/** Whether the buyer asked for immediate digital content and accepted to lose the right. */
	private static function has_waiver( $order ) {
		foreach ( Liberonda_Privacy_Records::for_order( $order->get_id() ) as $row ) {
			if ( 'digital_content_waiver' === $row['item'] && 'given' === $row['action'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Order lines: { id: { name, left, reason, blocked } }; "left" excludes what was
	 * refunded or withdrawn. A statement whose sender is not proven takes nothing away.
	 */
	public static function items( $order ) {
		$gone = array();
		foreach ( Liberonda_Privacy_Requests::for_order( $order->get_id() ) as $row ) {
			foreach ( self::is_proven( $row ) && isset( $row['data']['items'] ) ? $row['data']['items'] : array() as $i ) {
				$gone[ $i['id'] ] = ( isset( $gone[ $i['id'] ] ) ? $gone[ $i['id'] ] : 0 ) + $i['qty'];
			}
		}
		$out = array();
		foreach ( $order->get_items() as $id => $item ) {
			$reason = self::reason( $item->get_product_id() );
			$mode   = $reason ? self::REASONS[ $reason ] : '';
			// A refund usually follows the withdrawal of the same pieces, so count the larger, not the sum.
			$used       = max( isset( $gone[ $id ] ) ? $gone[ $id ] : 0, abs( $order->get_qty_refunded_for_item( $id ) ) );
			$out[ $id ] = array(
				'name'    => wp_strip_all_tags( $item->get_name() ),
				'left'    => max( 0, (int) ceil( $item->get_quantity() - $used ) ),
				'reason'  => $reason,
				'blocked' => 'excluded' === $mode || ( 'waiver' === $mode && self::has_waiver( $order ) ),
			);
		}
		return $out;
	}

	/* ---------- finding orders ---------- */

	private static function signature( $order ) {
		return substr( Liberonda_Privacy_Secret::hash( 'withdraw|' . $order->get_id() . '|' . $order->get_order_key() ), 0, 32 );
	}

	/** Personal address that opens the function for one order without a login. */
	public static function link( $order ) {
		return add_query_arg( 'liberonda_privacy_order', $order->get_id() . '.' . self::signature( $order ), Liberonda_Privacy_Request_Form::url( 'withdrawal' ) );
	}

	public static function from_link( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d+)\.([0-9a-f]{32})$/', $value, $m ) ) {
			return null;
		}
		$order = wc_get_order( (int) $m[1] );
		return $order instanceof WC_Order && hash_equals( self::signature( $order ), $m[2] ) ? $order : null;
	}

	private static function same_number( $order, $number ) {
		$plain = function ( $n ) {
			return strtolower( ltrim( trim( (string) $n ), '# ' ) );
		};
		return $order instanceof WC_Order && '' !== $plain( $number ) && $plain( $order->get_order_number() ) === $plain( $number );
	}

	/** Order with this e-mail address and displayed number. */
	private static function own_order( $number, $email ) {
		foreach ( is_email( $email ) ? wc_get_orders( array( 'type' => 'shop_order', 'billing_email' => $email, 'limit' => 200 ) ) : array() as $order ) {
			if ( self::same_number( $order, $number ) ) {
				return $order;
			}
		}
		return null;
	}

	/**
	 * Order with this displayed number, first among those of the address. Without
	 * the address, an order is only found while the shop uses its standard numbers.
	 */
	public static function by_number( $number, $email = '' ) {
		$order = self::own_order( $number, $email );
		if ( ! $order ) {
			$digits = ltrim( trim( $number ), '# ' );
			$order  = ctype_digit( $digits ) ? wc_get_order( (int) $digits ) : null;
		}
		return self::same_number( $order, $number ) ? $order : null;
	}

	/** Orders of a customer for which the function is open. */
	public static function open_orders( $user_id ) {
		$orders = wc_get_orders( array( 'type' => 'shop_order', 'customer_id' => $user_id, 'limit' => 50, 'orderby' => 'date', 'order' => 'DESC' ) );
		return array_values( array_filter( $orders, array( __CLASS__, 'available' ) ) );
	}

	/** { number, url, note } of the order behind a request, for the admin app. */
	public static function order_link( $row ) {
		$id    = $row['order_id'] ? $row['order_id'] : ( isset( $row['data']['claimed_order'] ) ? $row['data']['claimed_order'] : 0 );
		$order = $id && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		if ( ! $order instanceof WC_Order ) {
			return empty( $row['data']['number'] ) ? null : array( 'number' => $row['data']['number'], 'url' => '', 'confirmed' => false );
		}
		return array( 'number' => $order->get_order_number(), 'url' => $order->get_edit_order_url(), 'confirmed' => (bool) $row['order_id'] );
	}

	/* ---------- recording ---------- */

	/**
	 * Store a confirmed statement. This takes the same time and gives the same
	 * answer whether or not the order exists; deliver() does the rest, after the
	 * visitor has the answer.
	 *
	 * @param array $in { number, name, email, items: { line id: qty }, items_text, order: WC_Order|null, via: link|account|guest, uuid }
	 * @return array|WP_Error|null The request row; with 'existing' => true when it was stored before.
	 */
	public static function store( $in ) {
		if ( ! $in['order'] instanceof WC_Order ) {
			return self::write( $in, null, array() );
		}
		// One at a time, or two statements could take the same piece.
		$lock = 'withdraw_' . $in['order']->get_id();
		if ( ! Liberonda_Privacy_Lock::get( $lock, 10 ) ) {
			return new WP_Error( 'liberonda_privacy_busy', Liberonda_Privacy_Request_Mail::text( 'rq_err_many', Liberonda_Privacy_Languages::current() ) );
		}
		$row = Liberonda_Privacy_Requests::find( 'token', hash( 'sha256', $in['uuid'] ) );
		if ( $row ) {
			$row['existing'] = true;
		} else {
			$lines = self::lines( $in['order'], $in['items'] );
			if ( ! $lines ) {
				$row = new WP_Error( 'liberonda_privacy_items', Liberonda_Privacy_Texts::get( 'wd_err_items' ) );
			} elseif ( ! Liberonda_Privacy_Request_Mail::quota( 'wd_order', (string) $in['order']->get_id(), self::PER_ORDER ) ) {
				$row = new WP_Error( 'liberonda_privacy_many', Liberonda_Privacy_Request_Mail::text( 'rq_err_many', Liberonda_Privacy_Languages::current() ) );
			} else {
				$row = self::write( $in, $in['order'], $lines );
			}
		}
		Liberonda_Privacy_Lock::release( $lock );
		return $row;
	}

	private static function write( $in, $order, $lines ) {
		foreach ( array( 'name' => Liberonda_Privacy_Withdrawal_Form::MAX_NAME, 'number' => Liberonda_Privacy_Withdrawal_Form::MAX_NUMBER, 'items_text' => Liberonda_Privacy_Withdrawal_Form::MAX_ITEMS ) as $key => $max ) {
			$in[ $key ] = mb_substr( $in[ $key ], 0, $max );
		}
		$locale = Liberonda_Privacy_Languages::current();
		$now    = current_time( 'mysql', true );
		$row    = Liberonda_Privacy_Requests::create( array(
			'type'        => 'withdrawal',
			'name'        => $in['name'],
			'email'       => $in['email'],
			'message'     => $in['items_text'],
			'channel'     => 'account' === $in['via'] ? 'account' : 'web',
			'identity'    => $order ? $in['via'] : '',
			'user_id'     => $order ? $order->get_customer_id() : 0,
			'order_id'    => $order ? $order->get_id() : 0,
			'token'       => hash( 'sha256', $in['uuid'] ),
			'locale'      => $locale,
			'received_at' => $now,
			'statement'   => self::statement( $in, $order, $lines, $now, $locale ),
			'data'        => array(
				'number' => $order ? $order->get_order_number() : $in['number'],
				'items'  => $lines,
				'flags'  => $order ? self::flags( $order ) : array(),
				'user'   => get_current_user_id(),
			),
		) );
		if ( $row && empty( $row['existing'] ) ) {
			// If the server stops before deliver() has run, this does it a little later.
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK, array( (int) $row['id'] ) );
		}
		return $row;
	}

	/** { id, name, qty, reason } of the pieces to withdraw, never more than what is left. */
	private static function lines( $order, $wanted = null ) {
		$lines = array();
		foreach ( self::items( $order ) as $id => $item ) {
			$qty = null === $wanted ? $item['left'] : ( isset( $wanted[ $id ] ) ? (int) $wanted[ $id ] : 0 );
			$qty = $item['blocked'] ? 0 : min( $qty, $item['left'] );
			if ( $qty > 0 ) {
				$lines[] = array( 'id' => $id, 'name' => $item['name'], 'qty' => $qty, 'reason' => $item['reason'], 'goods' => self::is_goods( $order->get_item( $id ) ) );
			}
		}
		return $lines;
	}

	/** A product deleted since then is taken for a physical one: its period is the longer and it may have to come back. */
	private static function is_goods( $line ) {
		$product = $line->get_product();
		return ! $product || $product->needs_shipping();
	}

	/**
	 * What happens after a statement. It depends on the products only when the sender
	 * is the customer: to anybody else it would tell that the order exists.
	 *
	 * @return string Key of the text.
	 */
	public static function next_text( $row ) {
		$lines = isset( $row['data']['items'] ) ? (array) $row['data']['items'] : array();
		if ( ! self::is_proven( $row ) || ! $lines ) {
			return 'wd_next_any';
		}
		foreach ( $lines as $line ) {
			// Rows of earlier versions do not say it.
			if ( ! isset( $line['goods'] ) || $line['goods'] ) {
				return 'wd_next';
			}
		}
		return 'wd_next_no_goods';
	}

	private static function flags( $order ) {
		return array_keys( array_filter( array(
			'late'     => self::is_late( $order ),
			'business' => self::looks_like_business( $order ),
		) ) );
	}

	/**
	 * Whether the sender had the personal link of the order, or is its customer and
	 * was logged in. A number and an e-mail address alone can be known to others.
	 */
	public static function is_proven( $row ) {
		return in_array( $row['identity'], array( 'link', 'account', 'manual' ), true );
	}

	/** Look for the order of a guest, acknowledge the statement and tell the shop. */
	public static function deliver( $id ) {
		$row = Liberonda_Privacy_Requests::get( $id );
		if ( ! $row || 'withdrawal' !== $row['type'] || preg_match( '/"event":"(acknowledged|mail_failed|mail_later)"/', $row['log'] ) ) {
			return;
		}
		$claimed = null;
		if ( ! $row['order_id'] ) {
			$order = self::own_order( $row['data']['number'], $row['email'] );
			$set   = array( 'data' => $row['data'] );
			if ( $order ) {
				$own  = ! empty( $row['data']['user'] ) && $order->get_customer_id() === $row['data']['user'];
				$set += array( 'order_id' => $order->get_id(), 'user_id' => $order->get_customer_id(), 'identity' => $own ? 'account' : 'order' );
				// A guest who names no product withdraws from everything that can be withdrawn.
				$set['data']['items'] = '' === (string) $row['message'] ? self::lines( $order ) : array();
				$set['data']['flags'] = self::flags( $order );
			} else {
				$claimed                      = self::by_number( $row['data']['number'] );
				$set['data']['flags']         = array( $claimed ? 'other_email' : 'no_match' );
				$set['data']['claimed_order'] = $claimed ? $claimed->get_id() : 0;
			}
			Liberonda_Privacy_Requests::change( $id, $set );
			$row = Liberonda_Privacy_Requests::get( $id );
		}
		$row  = self::send_receipt( $row, true );
		$told = self::tell_shop( $row );
		if ( $row['order_id'] ) {
			// Notes of strangers have the same limit as their messages, those of the customer a wide one.
			if ( self::is_proven( $row ) ? Liberonda_Privacy_Request_Mail::quota( 'wd_note_own', (string) $row['order_id'], self::PER_ORDER ) : $told ) {
				self::mark_order( wc_get_order( $row['order_id'] ), $row );
			}
		} elseif ( $claimed && Liberonda_Privacy_Request_Mail::quota( 'wd_note', (string) $claimed->get_id(), 1 ) ) {
			// Not a word to the customer: the sender is a stranger and may be up to something.
			/* translators: %s: reference of the request. */
			$claimed->add_order_note( sprintf( __( 'Somebody using another e-mail address sent a withdrawal statement for this order (%s). Check it before doing anything.', 'liberonda-privacy' ), $row['reference'] ) );
		}
		wp_clear_scheduled_hook( self::HOOK, array( (int) $id ) );
		do_action( 'liberonda_privacy_request_received', $row );
	}

	/** Send the acknowledgement, or keep it for retry(). Returns the row with its new flags; $limit is the limit that held it back. */
	private static function send_receipt( $row, $first, &$limit = '' ) {
		$limit   = self::limit( $row, $first );
		$state   = $limit ? 'mail_later' : ( self::acknowledge( $row ) ? 'acknowledged' : 'mail_failed' );
		$flags   = array_diff( $row['data']['flags'], array( 'mail_later', 'mail_failed' ) );
		if ( 'acknowledged' !== $state ) {
			$flags[] = $state;
		}
		if ( $first || 'acknowledged' === $state ) {
			Liberonda_Privacy_Requests::log( $row['id'], $state );
		}
		$row['data']['flags'] = array_values( $flags );
		Liberonda_Privacy_Requests::change( $row['id'], array( 'data' => $row['data'] ) );
		Liberonda_Privacy_Requests::owe( $row['id'], self::OWES_RECEIPT, 'acknowledged' !== $state );
		if ( 'acknowledged' !== $state && ! wp_next_scheduled( self::RETRY ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::RETRY );
		}
		return $row;
	}

	/**
	 * Daily limits of the acknowledgements. Customers, matching guests and
	 * strangers never share one, so strangers cannot use up what a customer needs.
	 *
	 * @return string '' when the message may go, otherwise the name of the limit that is used up.
	 */
	private static function limit( $row, $first ) {
		if ( self::is_proven( $row ) ) {
			return Liberonda_Privacy_Request_Mail::quota( 'wd_ack_own', $row['order_id'], self::PER_ORDER ) ? '' : 'own|' . $row['order_id'];
		}
		// Counted for a matching order too, although only the others are held back:
		// otherwise what is left to the sender would tell whether the order exists.
		$total = '';
		if ( $first && ! Liberonda_Privacy_REST::throttle( 'wd_ack_sender', 10, DAY_IN_SECONDS ) ) {
			$total = 'sender';
		} elseif ( ! Liberonda_Privacy_Request_Mail::quota( 'wd_ack_all', '', 50 ) ) {
			$total = 'all';
		}
		if ( $row['order_id'] ) {
			return Liberonda_Privacy_Request_Mail::quota( 'wd_ack_order', $row['email'], 5 ) ? '' : 'order|' . $row['email'];
		}
		return '' === $total && ! Liberonda_Privacy_Request_Mail::quota( 'wd_ack', $row['email'], 5 ) ? 'loose|' . $row['email'] : $total;
	}

	/** Every hour while acknowledgements are due: try again, for a week. */
	public static function retry() {
		$tries = 0;
		$full  = array();
		// Customers come first in this list, then guests with an order, then the rest.
		foreach ( Liberonda_Privacy_Requests::owing( self::OWES_RECEIPT, 5000 ) as $row ) {
			$received = strtotime( $row['received_at'] . ' UTC' );
			$proven   = self::is_proven( $row );
			if ( $received < time() - WEEK_IN_SECONDS ) {
				$row['data']['flags'] = array_values( array_unique( array_merge( array_diff( $row['data']['flags'], array( 'mail_later' ) ), array( 'mail_failed' ) ) ) );
				Liberonda_Privacy_Requests::change( $row['id'], array( 'data' => $row['data'] ) );
				Liberonda_Privacy_Requests::owe( $row['id'], self::OWES_RECEIPT, false );
				continue;
			}
			// What a limit held back for a stranger waits for the next day.
			$due   = $proven || gmdate( 'Y-m-d', $received ) < gmdate( 'Y-m-d' ) || in_array( 'mail_failed', $row['data']['flags'], true );
			$names = $proven ? array( 'own|' . $row['order_id'] ) : ( $row['order_id'] ? array( 'order|' . $row['email'] ) : array( 'all', 'loose|' . $row['email'] ) );
			if ( ! $due || $tries >= 50 || array_intersect( $names, $full ) ) {
				continue;
			}
			$limit = '';
			self::send_receipt( Liberonda_Privacy_Requests::get( $row['id'] ), false, $limit );
			if ( $limit ) {
				$full[] = $limit;
			} else {
				++$tries;
			}
		}
		if ( Liberonda_Privacy_Requests::owing( self::OWES_RECEIPT, 1 ) && ! wp_next_scheduled( self::RETRY ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::RETRY );
		}
	}

	/**
	 * The statement as sent. For a guest it repeats only what the guest typed, so
	 * neither the page nor the message reveals whether the order exists.
	 */
	private static function statement( $in, $order, $lines, $now, $locale ) {
		$t     = function ( $key ) use ( $locale ) {
			return Liberonda_Privacy_Texts::get( $key, $locale );
		};
		$items = array();
		foreach ( $order ? $lines : array() as $l ) {
			$items[] = '- ' . $l['qty'] . ' × ' . $l['name'];
		}
		if ( ! $order ) {
			$items[] = $in['items_text'] ? $in['items_text'] : $t( 'wd_whole' );
		}
		$out = array( $t( 'wd_statement' ), '', $t( 'wd_order' ) . ': ' . ( $order ? $order->get_order_number() : $in['number'] ) );
		if ( $order && $order->get_date_created() ) {
			$out[] = $t( 'wd_date' ) . ': ' . Liberonda_Privacy_Request_Dates::format( gmdate( 'Y-m-d H:i:s', $order->get_date_created()->getTimestamp() ), $locale );
		}
		array_push( $out, $t( 'wd_items' ) . ':', implode( "\n", $items ), '', $t( 'rq_name' ) . ': ' . $in['name'], $t( 'rq_email' ) . ': ' . $in['email'], $t( 'wd_received' ) . ': ' . Liberonda_Privacy_Request_Dates::format( $now, $locale, true ) );
		return implode( "\n", $out );
	}

	/**
	 * Acknowledgement on a durable medium. The law wants the content of the statement
	 * in it, with date and time, so what the sender typed is there in full: short
	 * because the form is, and without links because it may reach a stranger.
	 */
	private static function acknowledge( $row ) {
		$l      = $row['locale'];
		$t      = array( 'Liberonda_Privacy_Request_Mail', 'text' );
		$vars   = array(
			'name'   => Liberonda_Privacy_Request_Mail::short_name( $row['name'] ),
			'number' => Liberonda_Privacy_Request_Mail::harmless( $row['data']['number'] ),
			'date'   => Liberonda_Privacy_Request_Dates::format( $row['received_at'], $l, true ),
		);
		$blocks = array(
			array( 'p', $t( self::is_proven( $row ) ? 'em_hello' : 'em_hello_plain', $l, $vars ) ),
			array( 'p', $t( 'em_wd_b', $l, $vars ) ),
			array( 'facts', array( Liberonda_Privacy_Texts::get( 'wd_ref', $l ) => $row['reference'] ) ),
			array( 'quote', Liberonda_Privacy_Request_Mail::harmless( $row['statement'], $row['email'] ) ),
			array( 'p', $t( self::next_text( $row ), $l ) ),
		);
		$back   = trim( (string) Liberonda_Privacy_Settings::get( 'profile', 'returns_address' ) );
		if ( $back && 'wd_next_no_goods' !== self::next_text( $row ) ) {
			$blocks[] = array( 'facts', array( Liberonda_Privacy_Texts::get( 'em_return_to', $l ) => $back ) );
		}
		return Liberonda_Privacy_Request_Mail::send( $row['email'], $t( 'em_wd_s', $l, $vars ), $blocks, $l, Liberonda_Privacy_Request_Mail::inbox() );
	}

	/** Write to the owner; false when a limit held it back. What was not sent goes into the daily summary. */
	private static function tell_shop( $row ) {
		$proven = self::is_proven( $row );
		$group  = $row['order_id'] ? $row['order_id'] . ( $proven ? '' : '|guest' ) : 'none';
		if ( ! Liberonda_Privacy_Request_Mail::quota( 'wd_shop', $group, $row['order_id'] ? 5 : 20 ) ) {
			Liberonda_Privacy_Requests::owe( $row['id'], self::OWES_NOTICE );
			return false;
		}
		$l      = Liberonda_Privacy_Request_Mail::owner_locale();
		$vars   = array(
			'ref'    => $row['reference'],
			'number' => Liberonda_Privacy_Request_Mail::harmless( $row['data']['number'] ),
			'due'    => Liberonda_Privacy_Request_Dates::format( $row['due_at'], $l ),
		);
		$blocks = array( array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_admin_wd_b', $l, $vars ) ) );
		$flags  = array_diff( $row['data']['flags'], array( 'mail_later' ) );
		if ( $flags ) {
			$blocks[] = array( 'list', array_map( function ( $flag ) use ( $l ) {
				return Liberonda_Privacy_Texts::get( 'em_flag_' . $flag, $l );
			}, array_values( $flags ) ) );
		}
		$blocks[] = array( 'quote', Liberonda_Privacy_Request_Mail::harmless( $row['statement'], $row['email'] ) );
		$blocks[] = array( 'button', Liberonda_Privacy_Request_Mail::text( 'em_admin_btn', $l ), Liberonda_Privacy_Requests::admin_url( $row['id'] ) );
		if ( ! Liberonda_Privacy_Request_Mail::send( Liberonda_Privacy_Request_Mail::inbox(), Liberonda_Privacy_Request_Mail::text( 'em_admin_wd_s', $l, $vars ), $blocks, $l, $row['email'] ) ) {
			Liberonda_Privacy_Requests::owe( $row['id'], self::OWES_NOTICE );
		}
		return true;
	}

	/** One message a day about the statements that had none of their own. */
	public static function tell_held() {
		$rows = Liberonda_Privacy_Requests::owing( self::OWES_NOTICE, 1000 );
		if ( ! $rows ) {
			return;
		}
		$l     = Liberonda_Privacy_Request_Mail::owner_locale();
		$lines = array();
		foreach ( array_slice( $rows, 0, 20 ) as $row ) {
			$lines[] = $row['reference'] . ' · ' . Liberonda_Privacy_Texts::get( 'wd_order', $l ) . ': ' . Liberonda_Privacy_Request_Mail::harmless( $row['data']['number'] );
		}
		if ( count( $rows ) > 20 ) {
			$lines[] = '…';
		}
		$sent = Liberonda_Privacy_Request_Mail::send( Liberonda_Privacy_Request_Mail::inbox(), Liberonda_Privacy_Request_Mail::text( 'em_held_s', $l, array( 'count' => count( $rows ) ) ), array(
			array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_held_b', $l ) ),
			array( 'list', $lines ),
			array( 'button', Liberonda_Privacy_Request_Mail::text( 'em_admin_btn', $l ), Liberonda_Privacy_Requests::admin_url() ),
		), $l );
		foreach ( $sent ? $rows : array() as $row ) {
			Liberonda_Privacy_Requests::owe( $row['id'], self::OWES_NOTICE, false );
		}
	}

	/**
	 * Leave a trace in the order. Money and stock are never touched, and the status
	 * only when the customer sent the statement and the order is still running.
	 */
	private static function mark_order( $order, $row ) {
		if ( ! $order ) {
			return;
		}
		$due    = Liberonda_Privacy_Request_Dates::format( $row['due_at'], Liberonda_Privacy_Request_Mail::owner_locale() );
		$proven = self::is_proven( $row );
		if ( $proven || ! $order->get_meta( self::META_REQUEST ) ) {
			$order->update_meta_data( self::META_REQUEST, $row['reference'] );
			$order->save();
		}
		if ( ! $proven ) {
			/* translators: 1: reference of the request, 2: date. */
			$order->add_order_note( sprintf( __( 'Withdrawal statement from the public form (%1$s). The sender knew the order number and the e-mail address, but was not logged in: check that it was the customer. Refund due by %2$s.', 'liberonda-privacy' ), $row['reference'], $due ) );
			return;
		}
		$names = array();
		foreach ( $row['data']['items'] as $i ) {
			$names[] = $i['qty'] . ' × ' . $i['name'];
		}
		if ( $row['message'] ) {
			$names[] = $row['message'];
		}
		/* translators: 1: reference of the request, 2: list of products, 3: date. */
		$note = sprintf( __( 'The customer has withdrawn from the contract (%1$s): %2$s. Refund due by %3$s. Nothing was refunded automatically.', 'liberonda-privacy' ), $row['reference'], implode( ', ', $names ), $due );
		$left = array_sum( wp_list_pluck( self::items( $order ), 'left' ) );
		if ( 0 === $left && Liberonda_Privacy_Settings::get( 'requests', 'withdrawal_status' ) && ! in_array( $order->get_status(), self::CLOSED_STATUSES, true ) ) {
			$order->update_status( self::STATUS, $note );
		} else {
			$order->add_order_note( $note );
		}
	}

	/** A VAT number suggests a business purchase. A company name alone does not prove it. */
	private static function looks_like_business( $order ) {
		foreach ( (array) apply_filters( 'liberonda_privacy_vat_meta_keys', array( '_billing_vat', '_billing_vat_number', '_vat_number', '_billing_piva', '_billing_partita_iva', '_billing_eu_vat_number' ) ) as $key ) {
			if ( '' !== trim( (string) $order->get_meta( $key ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function on_refund( $order_id ) {
		foreach ( Liberonda_Privacy_Requests::for_order( $order_id ) as $row ) {
			if ( in_array( $row['status'], Liberonda_Privacy_Requests::OPEN, true ) ) {
				Liberonda_Privacy_Requests::log( $row['id'], 'refund' );
			}
		}
	}
}
