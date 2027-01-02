<?php
/**
 * Withdrawal function in the shop's own admin screens: exceptions on products
 * and categories, delivery date and withdrawal notice on orders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Withdrawal_Admin {

	public static function init() {
		add_action( 'woocommerce_product_options_advanced', array( __CLASS__, 'product_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'category_add_field' ), 20 );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'category_edit_field' ), 20 );
		add_action( 'created_product_cat', array( __CLASS__, 'save_category' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'save_category' ) );

		add_action( 'woocommerce_admin_order_data_after_order_details', array( __CLASS__, 'order_panel' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_order' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'list_flag' ), 20, 2 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'list_flag' ), 20, 2 );
		add_filter( 'woocommerce_register_shop_order_post_statuses', array( __CLASS__, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'status_name' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function reason_labels() {
		return array(
			'custom_made'       => __( 'Made to measure or personalised', 'liberonda-privacy' ),
			'perishable'        => __( 'Spoils or expires quickly', 'liberonda-privacy' ),
			'sealed_hygiene'    => __( 'Sealed for hygiene: only if unopened', 'liberonda-privacy' ),
			'mixed'             => __( 'Mixed with other goods after delivery', 'liberonda-privacy' ),
			'sealed_media'      => __( 'Sealed audio, video or software: only if unopened', 'liberonda-privacy' ),
			'digital'           => __( 'Digital content, if the customer asked for it immediately', 'liberonda-privacy' ),
			'service'           => __( 'Service, once fully performed at the customer’s request', 'liberonda-privacy' ),
			'dated_services'    => __( 'Accommodation, transport, catering or leisure on a set date', 'liberonda-privacy' ),
			'periodicals'       => __( 'Single newspaper or magazine', 'liberonda-privacy' ),
			'alcohol'           => __( 'Alcohol sold in advance at a market-dependent value', 'liberonda-privacy' ),
			'price_fluctuation' => __( 'Price depends on financial markets', 'liberonda-privacy' ),
			'urgent_repairs'    => __( 'Urgent repair at the customer’s home', 'liberonda-privacy' ),
			'auction'           => __( 'Public auction', 'liberonda-privacy' ),
		);
	}

	private static function help() {
		return __( 'The law allows only these exceptions. A different size or colour does not make a product personalised.', 'liberonda-privacy' );
	}

	/* ---------- products and categories ---------- */

	public static function product_field() {
		echo '<div class="options_group">';
		woocommerce_wp_select( array(
			'id'          => Liberonda_Privacy_Withdrawal::META,
			'label'       => __( 'Right of withdrawal', 'liberonda-privacy' ),
			'options'     => array(
				''     => __( 'As set for the category', 'liberonda-privacy' ),
				'none' => __( 'Customers can withdraw', 'liberonda-privacy' ),
			) + self::reason_labels(),
			'desc_tip'    => true,
			'description' => self::help(),
		) );
		echo '</div>';
	}

	/** The shop plugin has checked the nonce and the capability before this hook. */
	public static function save_product( $product ) {
		$value = Liberonda_Privacy_Request_Form::input( Liberonda_Privacy_Withdrawal::META );
		if ( 'none' === $value || isset( Liberonda_Privacy_Withdrawal::REASONS[ $value ] ) ) {
			$product->update_meta_data( Liberonda_Privacy_Withdrawal::META, $value );
		} elseif ( isset( $_POST[ Liberonda_Privacy_Withdrawal::META ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$product->delete_meta_data( Liberonda_Privacy_Withdrawal::META );
		}
	}

	private static function category_select( $value ) {
		$out = '<select name="' . esc_attr( Liberonda_Privacy_Withdrawal::META ) . '" id="lbp-withdrawal"><option value="">' . esc_html__( 'Customers can withdraw', 'liberonda-privacy' ) . '</option>';
		foreach ( self::reason_labels() as $key => $label ) {
			$out .= '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $out . '</select><p class="description">' . esc_html( self::help() ) . '</p>';
	}

	public static function category_add_field() {
		echo '<div class="form-field"><label for="lbp-withdrawal">' . esc_html__( 'Right of withdrawal', 'liberonda-privacy' ) . '</label>' . self::category_select( '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	public static function category_edit_field( $term ) {
		echo '<tr class="form-field"><th scope="row"><label for="lbp-withdrawal">' . esc_html__( 'Right of withdrawal', 'liberonda-privacy' ) . '</label></th><td>' . self::category_select( get_term_meta( $term->term_id, Liberonda_Privacy_Withdrawal::META, true ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	public static function save_category( $term_id ) {
		// Terms are also created by imports and quick edits, which do not send this field.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress checked the term form.
		if ( isset( $_POST[ Liberonda_Privacy_Withdrawal::META ] ) && current_user_can( 'edit_term', $term_id ) ) {
			self::set_category( $term_id, Liberonda_Privacy_Request_Form::input( Liberonda_Privacy_Withdrawal::META ) );
		}
	}

	private static function set_category( $term_id, $reason ) {
		if ( isset( Liberonda_Privacy_Withdrawal::REASONS[ $reason ] ) ) {
			update_term_meta( $term_id, Liberonda_Privacy_Withdrawal::META, $reason );
		} else {
			delete_term_meta( $term_id, Liberonda_Privacy_Withdrawal::META );
		}
	}

	/* ---------- orders ---------- */

	public static function order_panel( $order ) {
		if ( ! Liberonda_Privacy_Withdrawal::enabled() || ! $order instanceof WC_Order ) {
			return;
		}
		$utc = (string) $order->get_meta( Liberonda_Privacy_Withdrawal::META_DELIVERED );
		$day = $utc ? get_date_from_gmt( $utc, 'Y-m-d' ) : '';
		$end = Liberonda_Privacy_Withdrawal::deadline( $order );
		echo '<p class="form-field form-field-wide"><label for="lbp-delivered">' . esc_html__( 'Delivered on (last parcel)', 'liberonda-privacy' ) . '</label><input type="date" id="lbp-delivered" name="liberonda_privacy_delivered" value="' . esc_attr( $day ) . '"><span class="description" style="display:block">';
		echo $end
			/* translators: %s: date. */
			? esc_html( sprintf( __( 'The customer can withdraw until %s.', 'liberonda-privacy' ), Liberonda_Privacy_Request_Dates::format( $end, get_user_locale() ) ) )
			: esc_html__( 'Enter the date to close the withdrawal period on time. Until then it stays open.', 'liberonda-privacy' );
		echo '</span></p>';
		$labels = Liberonda_Privacy_Requests::status_labels();
		foreach ( Liberonda_Privacy_Requests::for_order( $order->get_id() ) as $row ) {
			echo '<p class="form-field form-field-wide"><strong style="color:#b32d2e">' . esc_html__( 'Withdrawal received', 'liberonda-privacy' ) . '</strong> · ' . esc_html( Liberonda_Privacy_Request_Dates::format( $row['received_at'], get_user_locale() ) . ' · ' . $labels[ $row['status'] ] ) . '<br><a href="' . esc_url( Liberonda_Privacy_Requests::admin_url( $row['id'] ) ) . '">' . esc_html( $row['reference'] ) . '</a></p>';
		}
	}

	/** The order screen has checked the nonce and the capability before this hook. */
	public static function save_order( $order_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['liberonda_privacy_delivered'] ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		$day   = DateTimeImmutable::createFromFormat( '!Y-m-d', Liberonda_Privacy_Request_Form::input( 'liberonda_privacy_delivered' ), wp_timezone() );
		$value = $day ? $day->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
		if ( ! $order || (string) $order->get_meta( Liberonda_Privacy_Withdrawal::META_DELIVERED ) === $value ) {
			return;
		}
		if ( $value ) {
			$order->update_meta_data( Liberonda_Privacy_Withdrawal::META_DELIVERED, $value );
		} else {
			$order->delete_meta_data( Liberonda_Privacy_Withdrawal::META_DELIVERED );
		}
		$order->save();
	}

	/** Small label under the status, for both order storages. */
	public static function list_flag( $column, $order ) {
		if ( 'order_status' !== $column ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( $order && $order->get_meta( Liberonda_Privacy_Withdrawal::META_REQUEST ) ) {
			echo '<br><small style="color:#b32d2e;font-weight:600">' . esc_html__( 'Withdrawal received', 'liberonda-privacy' ) . '</small>';
		}
	}

	/** Always registered: orders may still carry the status after the option is switched off. */
	public static function register_status( $statuses ) {
		$statuses[ 'wc-' . Liberonda_Privacy_Withdrawal::STATUS ] = array(
			'label'                     => __( 'Withdrawal requested', 'liberonda-privacy' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of orders. */
			'label_count'               => _n_noop( 'Withdrawal requested <span class="count">(%s)</span>', 'Withdrawal requested <span class="count">(%s)</span>', 'liberonda-privacy' ),
		);
		return $statuses;
	}

	public static function status_name( $statuses ) {
		$statuses[ 'wc-' . Liberonda_Privacy_Withdrawal::STATUS ] = __( 'Withdrawal requested', 'liberonda-privacy' );
		return $statuses;
	}

	/* ---------- exceptions in the admin app ---------- */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/withdrawal/exceptions', array( __CLASS__, 'rest_exceptions' ) );
		Liberonda_Privacy_REST::admin( 'PUT', '/withdrawal/exceptions', array( __CLASS__, 'rest_save_exceptions' ) );
	}

	public static function rest_exceptions() {
		$cats  = array();
		$terms = taxonomy_exists( 'product_cat' ) ? get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$cats[] = array( 'id' => $term->term_id, 'parent' => $term->parent, 'name' => wp_specialchars_decode( $term->name, ENT_QUOTES ), 'reason' => (string) get_term_meta( $term->term_id, Liberonda_Privacy_Withdrawal::META, true ) );
		}
		return array( 'categories' => $cats, 'reasons' => self::reason_labels(), 'help' => self::help() );
	}

	/** Body: { categories: [ { id, reason } ] }; an empty reason removes the exception. */
	public static function rest_save_exceptions( WP_REST_Request $r ) {
		$in = $r->get_json_params();
		foreach ( isset( $in['categories'] ) ? (array) $in['categories'] : array() as $c ) {
			if ( isset( $c['id'], $c['reason'] ) && is_string( $c['reason'] ) && term_exists( (int) $c['id'], 'product_cat' ) ) {
				self::set_category( (int) $c['id'], $c['reason'] );
			}
		}
		return self::rest_exceptions();
	}
}
