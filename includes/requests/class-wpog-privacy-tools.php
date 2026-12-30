<?php
/**
 * Connects the plugin's own data to WordPress's export and erase tools.
 *
 * Erasure removes what identifies the person but keeps the fact that a consent
 * or a request existed: the owner must be able to demonstrate it (art. 5(2) and
 * 17(3) GDPR). Each table deletes its rows when its retention period ends.
 *
 * What carries the address itself always belongs to the person. What carries
 * only an account number belongs to them if the address of that account is
 * proved: by the account, or because the request that is being carried out was
 * confirmed from that mailbox.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Privacy_Tools {

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	public static function exporters( $list ) {
		$list['wpog-consents'] = array( 'exporter_friendly_name' => __( 'Consents', 'opengdpr' ), 'callback' => array( __CLASS__, 'export_consents' ) );
		$list['wpog-requests'] = array( 'exporter_friendly_name' => __( 'Privacy requests', 'opengdpr' ), 'callback' => array( __CLASS__, 'export_requests' ) );
		return $list;
	}

	public static function erasers( $list ) {
		$list['wpog-consents'] = array( 'eraser_friendly_name' => __( 'Consents', 'opengdpr' ), 'callback' => array( __CLASS__, 'erase_consents' ) );
		$list['wpog-requests'] = array( 'eraser_friendly_name' => __( 'Privacy requests', 'opengdpr' ), 'callback' => array( __CLASS__, 'erase_requests' ) );
		return $list;
	}

	/** Entries that version 1.x left in the profile of a user. */
	const OLD_META = array( '_wpog_consent_privacy', '_wpog_consent_marketing', '_wpog_consent_date', '_wpog_consent_ip' );

	/** Account of the person behind an address, or 0 when nothing proves that they are the same. */
	private static function user_id( $email, $action ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user || WPOG_Account::is_verified( $user ) ) {
			return $user ? $user->ID : 0;
		}
		$confirmed = get_posts( array( 'post_type' => 'user_request', 'post_name__in' => array( $action ), 'title' => $email, 'post_status' => array( 'request-confirmed', 'request-completed' ), 'fields' => 'ids', 'numberposts' => 1 ) );
		return $confirmed ? $user->ID : 0;
	}

	private static function old_meta( $user_id ) {
		$out = array();
		foreach ( $user_id ? self::OLD_META : array() as $key ) {
			$value = get_user_meta( $user_id, $key, true );
			if ( '' !== $value ) {
				$out[ $key ] = is_scalar( $value ) ? (string) $value : '';
			}
		}
		return $out;
	}

	/** Clear the device from the person's rows in the acceptance log of version 1.x, while it exists. */
	private static function clean_old_log( $email, $user_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'wpog_terms_consent_log';
		$quiet = $wpdb->suppress_errors();
		$found = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = 'ip_address'", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table of version 1.x.
		$wpdb->suppress_errors( $quiet );
		if ( ! $found ) {
			return 0;
		}
		$orders = is_email( $email ) && function_exists( 'wc_get_orders' ) ? wc_get_orders( array( 'type' => 'shop_order', 'billing_email' => $email, 'limit' => -1, 'return' => 'ids' ) ) : array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table of version 1.x.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET ip_address = '', user_agent = '' WHERE ( ip_address <> '' OR user_agent <> '' ) AND ( ( user_id = %d AND user_id > 0 ) OR ( order_id > 0 AND FIND_IN_SET( order_id, %s ) ) )", $table, $user_id, implode( ',', array_map( 'absint', $orders ) ) ) );
	}

	private static function export( $group, $label, $rows, $fields ) {
		$data = array();
		foreach ( $rows as $row ) {
			$item = array();
			foreach ( $fields as $key => $name ) {
				if ( isset( $row[ $key ] ) && '' !== (string) $row[ $key ] ) {
					$item[] = array( 'name' => $name, 'value' => (string) $row[ $key ] );
				}
			}
			$data[] = array( 'group_id' => $group, 'group_label' => $label, 'item_id' => $group . '-' . $row['id'], 'data' => $item );
		}
		return array( 'data' => $data, 'done' => true );
	}

	public static function export_consents( $email, $page = 1 ) {
		$user = self::user_id( $email, 'export_personal_data' );
		$rows = WPOG_Records::for_subject( $email, $user, $page );
		$out  = self::export( 'wpog-consents', __( 'Consents', 'opengdpr' ), $rows, array(
			'created_at'   => __( 'Date (UTC)', 'opengdpr' ),
			'given_at'     => __( 'Form sent on (UTC)', 'opengdpr' ),
			'text'         => __( 'Text shown', 'opengdpr' ),
			'action'       => __( 'Choice', 'opengdpr' ),
			'source'       => __( 'Collected at', 'opengdpr' ),
			'source_title' => __( 'Form', 'opengdpr' ),
			'page_url'     => __( 'Page', 'opengdpr' ),
			'ip'           => __( 'Shortened IP address', 'opengdpr' ),
			'user_agent'   => __( 'Browser', 'opengdpr' ),
		) );
		$out['done'] = count( $rows ) < 1000;
		$old         = $page > 1 ? array() : self::old_meta( $user );
		if ( $old ) {
			$names = array_combine( self::OLD_META, array( __( 'Privacy policy accepted', 'opengdpr' ), __( 'Marketing accepted', 'opengdpr' ), __( 'Date', 'opengdpr' ), __( 'Shortened IP address', 'opengdpr' ) ) );
			$item  = array();
			foreach ( $old as $key => $value ) {
				$item[] = array( 'name' => $names[ $key ], 'value' => $value );
			}
			$out['data'][] = array( 'group_id' => 'wpog-consents', 'group_label' => __( 'Consents', 'opengdpr' ), 'item_id' => 'wpog-consents-account', 'data' => $item );
		}
		return $out;
	}

	public static function export_requests( $email ) {
		return self::export( 'wpog-requests', __( 'Privacy requests', 'opengdpr' ), WPOG_Requests::for_person( $email, self::user_id( $email, 'export_personal_data' ), true ), array(
			'reference'   => __( 'Reference', 'opengdpr' ),
			'received_at' => __( 'Date (UTC)', 'opengdpr' ),
			'type'        => __( 'Type', 'opengdpr' ),
			'status'      => __( 'Status', 'opengdpr' ),
			'name'        => __( 'Name', 'opengdpr' ),
			'email'       => __( 'E-mail', 'opengdpr' ),
			'message'     => __( 'Details', 'opengdpr' ),
			'statement'   => __( 'Withdrawal statement', 'opengdpr' ),
		) );
	}

	public static function erase_consents( $email ) {
		$user = self::user_id( $email, 'remove_personal_data' );
		$n    = WPOG_Records::anonymize( $email, $user ) + self::clean_old_log( $email, $user );
		$old  = self::old_meta( $user );
		foreach ( array_keys( $old ) as $key ) {
			delete_user_meta( $user, $key );
		}
		return array(
			'items_removed'  => $n > 0 || $old,
			'items_retained' => $n > 0,
			'messages'       => $n ? array( __( 'The proof of consent is kept without IP address, browser and account until its retention period ends.', 'opengdpr' ) ) : array(),
			'done'           => true,
		);
	}

	/** Open requests are still being worked on and withdrawals belong to a contract, so both stay whole. */
	public static function erase_requests( $email ) {
		$removed  = 0;
		$retained = 0;
		foreach ( WPOG_Requests::for_person( $email, self::user_id( $email, 'remove_personal_data' ) ) as $row ) {
			++$retained;
			if ( 'withdrawal' !== $row['type'] && $row['closed_at'] ) {
				WPOG_Requests::change( $row['id'], array( 'name' => '', 'email' => '', 'message' => '', 'log' => '', 'user_id' => 0 ) );
				++$removed;
			}
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $retained > 0,
			'messages'       => $retained ? array( __( 'Open requests, withdrawals from purchases and the dates of closed requests are kept until their retention period ends.', 'opengdpr' ) ) : array(),
			'done'           => true,
		);
	}
}
