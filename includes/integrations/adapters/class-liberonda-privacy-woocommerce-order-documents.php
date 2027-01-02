<?php
/**
 * The terms of sale and the information on withdrawal that apply to an order,
 * attached to the first e-mail the customer receives about it. A link is not
 * enough: the law wants a medium that cannot change (art. 8(7) Directive
 * 2011/83/EU). Each document is one HTML file made from the stored version, so it
 * stays the same when the owner publishes a new one.
 *
 * Nothing here may stop an e-mail or an order: whatever goes wrong, the message
 * leaves without the files and without the sentence that mentions them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- reads stored versions, which never change.

class Liberonda_Privacy_WooCommerce_Order_Documents {

	/** Versions already sent with an order: ids of liberonda_privacy_document_versions, separated by commas. */
	const META = '_liberonda_privacy_documents_sent';

	/** Messages that can be the first about an order. The last one is what the owner sends by hand. */
	const EMAILS = array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );

	/** Start of the name of the temporary folders. */
	const PREFIX = 'lbp-order-';

	/** @var array { order id: { path: file } } made for the message being written. */
	private static $files = array();

	/** @var array { order id: true } of the orders whose message the owner is sending again. */
	private static $again = array();

	public static function init() {
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
		// Before the statements confirmed at checkout, which have priority 15.
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'line' ), 14, 4 );
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach' ), 20, 4 );
		add_action( 'woocommerce_email_sent', array( __CLASS__, 'sent' ), 10, 3 );
		add_action( 'woocommerce_before_resend_order_emails', array( __CLASS__, 'resend' ) );
		add_action( 'woocommerce_after_resend_order_email', array( __CLASS__, 'resent' ) );
		add_action( 'shutdown', array( __CLASS__, 'clean' ) );
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'clean_old' ) );
	}

	public static function texts( $catalog ) {
		$catalog['shop_email_documents'] = array(
			'section' => 'forms',
			'label'   => 'Order email: attached documents',
			'en'      => 'Attached are the texts that apply to this order: {documents}. Please keep them.',
			'it'      => 'In allegato trovi i testi validi per questo ordine: {documents}. Conservali.',
		);
		$catalog['shop_email_version'] = array(
			'section' => 'forms',
			'label'   => 'Order email: name of an attached document',
			'en'      => '{title} (version {version})',
			'it'      => '{title} (versione {version})',
		);
		return $catalog;
	}

	/* ---------- Which versions ---------- */

	/**
	 * Stored versions that apply to an order, as rows of the versions table.
	 *
	 * What the customer accepted counts first. Where nothing was recorded, for
	 * example for an order entered by hand, it is the version in force on that day.
	 */
	public static function versions( WC_Order $order ) {
		$created = $order->get_date_created();
		$moment  = $created ? gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ) : current_time( 'mysql', true );
		$locale  = self::order_locale( $order );
		$shown   = array();
		foreach ( Liberonda_Privacy_Records::for_order( $order->get_id() ) as $row ) {
			// An order paid later is concluded when the customer accepts, not when it was entered.
			if ( in_array( $row['action'], array( 'given', 'shown' ), true ) ) {
				$moment = max( $moment, $row['created_at'] );
				$locale = $row['locale'] ? $row['locale'] : $locale;
				$shown  = array_merge( $shown, $row['documents'] ? (array) json_decode( $row['documents'], true ) : array() );
			}
		}
		$out = array();
		foreach ( array( 'terms', 'withdrawal' ) as $type ) {
			$hash = isset( $shown[ $type ]['hash'] ) ? (string) $shown[ $type ]['hash'] : '';
			$row  = '' !== $hash ? self::by_hash( $type, $hash ) : self::in_force( $type, $locale, $moment, Liberonda_Privacy_Editions::for_proof( $type, Liberonda_Privacy_Editions::place_of( $order ) ) );
			if ( ! $row && '' === $hash ) {
				$row = self::sent_before( $order, $type );
			}
			// A copy that was altered in the database proves nothing.
			if ( $row && hash( 'sha256', $row['html'] ) === $row['hash'] ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/** Nothing is found when the customer accepted a page the owner wrote elsewhere: we have no copy of it. */
	private static function by_hash( $type, $hash ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT id, type, version, locale, html, hash, created_at FROM %i WHERE hash = %s AND type = %s ORDER BY id DESC LIMIT 1', Liberonda_Privacy_Documents::table(), $hash, $type ), ARRAY_A );
	}

	private static function in_force( $type, $locale, $moment, $country ) {
		global $wpdb;
		if ( ! Liberonda_Privacy_Documents::applies( $type ) || ! Liberonda_Privacy_Documents::is_placed( $type ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT id, type, version, locale, html, hash, created_at FROM %i WHERE type = %s AND country = %s AND locale = %s AND automatic = 0 AND created_at <= %s ORDER BY id DESC LIMIT 1', Liberonda_Privacy_Documents::table(), $type, $country, Liberonda_Privacy_Documents::locale( $locale ), $moment ), ARRAY_A );
	}

	/** What the customer has already received stays true when the owner later takes the page away. */
	private static function sent_before( WC_Order $order, $type ) {
		global $wpdb;
		foreach ( array_reverse( self::already_sent( $order ) ) as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, type, version, locale, html, hash, created_at FROM %i WHERE id = %d AND type = %s', Liberonda_Privacy_Documents::table(), $id, $type ), ARRAY_A );
			if ( $row ) {
				return $row;
			}
		}
		return null;
	}

	/** Language of the order on sites with several languages, otherwise the one of the message. */
	private static function order_locale( WC_Order $order ) {
		return Liberonda_Privacy_Languages::order_locale( $order );
	}

	/* ---------- When ---------- */

	private static function is_due( $order, $email_id ) {
		/** Ids of the WooCommerce e-mails that can carry the documents of the order. */
		if ( ! $order instanceof WC_Order || ! in_array( $email_id, (array) apply_filters( 'liberonda_privacy_order_document_emails', self::EMAILS ), true ) ) {
			return false;
		}
		// The preview in the settings uses an invented order. A renewal belongs to a contract already concluded.
		return ! apply_filters( 'woocommerce_is_email_preview', false ) && ! self::is_renewal( $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of WooCommerce.
	}

	private static function is_renewal( WC_Order $order ) {
		return '' !== (string) $order->get_meta( '_subscription_renewal' );
	}

	/** Files for this message, made once although it is written in two formats. */
	private static function files( $order, $email_id ) {
		try {
			if ( ! self::is_due( $order, $email_id ) ) {
				return array();
			}
			$id = $order->get_id();
			if ( isset( self::$files[ $id ] ) ) {
				return self::$files[ $id ];
			}
			$rows = self::versions( $order );
			$ids  = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
			$new  = array_diff( $ids, self::already_sent( $order ) );
			if ( ! $rows || ( ! $new && 'customer_invoice' !== $email_id && ! isset( self::$again[ $id ] ) ) ) {
				return array();
			}
			self::$files[ $id ] = self::write( $rows );
			return self::$files[ $id ];
		} catch ( Throwable $e ) {
			self::report( $e );
			return array();
		}
	}

	private static function already_sent( WC_Order $order ) {
		return array_map( 'intval', array_filter( explode( ',', (string) $order->get_meta( self::META ) ) ) );
	}

	/* ---------- Message ---------- */

	/** @param WC_Email|string $email Empty when a template is shown outside a message. */
	public static function line( $order, $sent_to_admin = false, $plain_text = false, $email = '' ) {
		$files = $sent_to_admin || ! is_object( $email ) || ! isset( $email->id ) ? array() : self::files( $order, $email->id );
		if ( ! $files ) {
			return;
		}
		$text = strtr( Liberonda_Privacy_Texts::get( 'shop_email_documents' ), array( '{documents}' => implode( ', ', wp_list_pluck( $files, 'name' ) ) ) );
		echo $plain_text ? "\n" . esc_html( wp_strip_all_tags( $text ) ) . "\n" : '<p>' . esc_html( $text ) . '</p>';
	}

	public static function attach( $attachments, $email_id = '', $order = null, $email = null ) {
		$files = self::files( $order, $email_id );
		// Other plugins return a text or nothing at all here.
		return $files ? array_merge( array_filter( is_array( $attachments ) ? $attachments : array( $attachments ) ), array_keys( $files ) ) : $attachments;
	}

	/** Remember what left, and delete the files at once. */
	public static function sent( $done, $email_id = '', $email = null ) {
		$order = is_object( $email ) && isset( $email->object ) ? $email->object : null;
		if ( ! $order instanceof WC_Order || empty( self::$files[ $order->get_id() ] ) ) {
			return;
		}
		$files = self::$files[ $order->get_id() ];
		self::clean( $order->get_id() );
		if ( ! $done ) {
			return;
		}
		try {
			$order->update_meta_data( self::META, implode( ',', array_unique( array_merge( self::already_sent( $order ), wp_list_pluck( array_values( $files ), 'id' ) ) ) ) );
			$order->save_meta_data();
		} catch ( Throwable $e ) {
			self::report( $e );
		}
	}

	public static function resend( $order ) {
		if ( $order instanceof WC_Order ) {
			self::$again[ $order->get_id() ] = true;
		}
	}

	public static function resent( $order ) {
		if ( $order instanceof WC_Order ) {
			unset( self::$again[ $order->get_id() ] );
		}
	}

	private static function report( Throwable $e ) {
		wc_get_logger()->error( 'The documents of an order could not be attached: ' . $e->getMessage(), array( 'source' => 'liberonda-privacy' ) );
	}

	/* ---------- Files ---------- */

	/**
	 * One file per document, in a folder with a name nobody can guess and that only
	 * the server can open. All of them or none: the message names what it carries.
	 */
	private static function write( $rows ) {
		$dir = get_temp_dir() . self::PREFIX . bin2hex( random_bytes( 16 ) );
		if ( ! @mkdir( $dir, 0700 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- the reason is reported below.
			throw new RuntimeException( 'the temporary folder cannot be written' );
		}
		$out = array();
		foreach ( $rows as $row ) {
			$title = wp_strip_all_tags( Liberonda_Privacy_Documents::title( $row['type'], $row['locale'] ) );
			$path  = $dir . '/' . sanitize_file_name( remove_accents( $title ) . '-' . $row['version'] ) . '.html';
			$html  = self::html( $row, $title );
			if ( strlen( $html ) !== @file_put_contents( $path, $html ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- as above; WP_Filesystem may ask for a password.
				self::remove( $dir );
				throw new RuntimeException( 'a temporary file cannot be written' );
			}
			$out[ $path ] = array(
				'id'   => (int) $row['id'],
				'name' => strtr( Liberonda_Privacy_Texts::get( 'shop_email_version' ), array( '{title}' => $title, '{version}' => $row['version'] ) ),
			);
		}
		return $out;
	}

	/** The stored text word for word, in a page that needs nothing from the network. */
	public static function html( $row, $title ) {
		$lang = Liberonda_Privacy_Language::used( $row['locale'] );
		$date = Liberonda_Privacy_Language::date( ( new DateTimeImmutable( $row['created_at'], new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() ), $row['locale'] );
		$meta = Liberonda_Privacy_Language::pick( 'Versione {v}, in vigore dal {d}', 'Version {v}, in force since {d}', $row['locale'] );
		$site = Liberonda_Privacy_Settings::site_name();
		// A file attached to an e-mail, opened outside WordPress: its style has to be inside.
		return '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $title . ' – ' . $site ) . '</title>'
			. '<style>body{max-width:44rem;margin:2rem auto;padding:0 1rem;font:1rem/1.6 Georgia,serif;color:#1c2333;background:#fff}h1,h2,h3,h4{line-height:1.3;break-after:avoid}h1{font-size:1.7rem}h2{font-size:1.25rem;margin-top:2rem}h3{font-size:1.05rem}table{width:100%;border-collapse:collapse}th,td{padding:.4rem;border:1px solid #aab;text-align:left;vertical-align:top}dt{font-weight:bold}.lbp-doc__blank{display:inline-block;min-width:14rem;border-bottom:1px solid}a{color:inherit}.meta{color:#4a5266;font-size:.9rem;overflow-wrap:anywhere}nav{margin:1.5rem 0}@media print{body{max-width:none;margin:0;font-size:11pt}nav{display:none}}</style></head>'
			. '<body><p class="meta">' . esc_html( $site ) . '<br>' . esc_html( home_url( '/' ) ) . '</p><h1>' . esc_html( $title ) . '</h1>'
			. '<p class="meta">' . esc_html( strtr( $meta, array( '{v}' => $row['version'], '{d}' => $date ) ) ) . '.</p><main>' . $row['html'] . '</main>'
			. '<p class="meta">SHA-256: ' . esc_html( $row['hash'] ) . '</p></body></html>';
	}

	/** Delete the files of one order, or all of them at the end of the request. */
	public static function clean( $order_id = 0 ) {
		foreach ( $order_id ? array( $order_id ) : array_keys( self::$files ) as $id ) {
			foreach ( array_unique( array_map( 'dirname', array_keys( self::$files[ $id ] ) ) ) as $dir ) {
				self::remove( $dir );
			}
			unset( self::$files[ $id ] );
		}
	}

	/** What a server that stopped halfway left behind. */
	public static function clean_old() {
		foreach ( (array) glob( get_temp_dir() . self::PREFIX . '*', GLOB_ONLYDIR ) as $dir ) {
			if ( $dir && filemtime( $dir ) < time() - DAY_IN_SECONDS ) {
				self::remove( $dir );
			}
		}
	}

	private static function remove( $dir ) {
		foreach ( (array) glob( $dir . '/*.html' ) as $file ) {
			wp_delete_file( $file );
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- nothing to do if it is gone.
	}
}
