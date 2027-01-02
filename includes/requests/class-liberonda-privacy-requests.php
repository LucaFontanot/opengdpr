<?php
/**
 * Register of the requests people make about their data and their contracts:
 * storage, legal deadlines, workflow, notifications and the admin REST routes.
 *
 * The clock starts when the request arrives, not when it is verified. That is
 * the earliest date an authority could use, so the calculated deadline is safe.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- requests are kept in a table of their own, and staff must see their present state.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- what is joined to a query is a constant of this class or a text written next to it; every value goes through prepare().

require_once __DIR__ . '/class-liberonda-privacy-request-dates.php';
require_once __DIR__ . '/class-liberonda-privacy-request-mail.php';
require_once __DIR__ . '/class-liberonda-privacy-request-form.php';

class Liberonda_Privacy_Requests {

	const RIGHTS   = array( 'access', 'rectification', 'erasure', 'restriction', 'portability', 'objection', 'withdraw_consent', 'automated' );
	/** Offered only by owners in the United Kingdom (s. 164A Data Protection Act 2018). */
	const COMPLAINT = 'complaint';
	const CHANNELS = array( 'web', 'account', 'email', 'phone', 'letter', 'person', 'other' );
	const OPEN     = array( 'new', 'in_progress', 'extended' );

	/** Allowed moves in the workflow. */
	const NEXT = array(
		'unverified'  => array( 'new', 'refused' ),
		'new'         => array( 'in_progress', 'extended', 'done', 'refused' ),
		'in_progress' => array( 'extended', 'done', 'refused' ),
		'extended'    => array( 'in_progress', 'done', 'refused' ),
		'done'        => array( 'in_progress' ),
		'refused'     => array( 'in_progress' ),
	);

	/** WordPress tool that carries out each right. */
	const TOOLS = array(
		'access'      => 'export_personal_data',
		'portability' => 'export_personal_data',
		'erasure'     => 'remove_personal_data',
	);

	/** Everything but the long texts, which are read when one request is opened. */
	const COLUMNS = 'id, reference, type, status, channel, identity, name, email, user_id, order_id, data, locale, reminded, owed, received_at, due_at, closed_at';

	/** Statements for which no order was found. Anybody can send them, so they never stand among the others. */
	const LOOSE = "( type = 'withdrawal' AND order_id = 0 AND identity = '' AND status = 'new' )";

	const TOKEN_DAYS      = 7;
	const UNVERIFIED_DAYS = 30;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'remind' ) );
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'purge_old' ) );
		add_action( 'wp_privacy_personal_data_erased', array( __CLASS__, 'tool_erased' ) );
		add_action( 'wp_privacy_personal_data_export_file_created', array( __CLASS__, 'tool_exported' ), 10, 4 );
		Liberonda_Privacy_Request_Form::init();
	}

	public static function schema( $groups ) {
		$groups['requests'] = array(
			'enabled'                 => array( 'bool', 1 ),
			'types'                   => array( 'order', array_slice( self::RIGHTS, 0, 7 ), self::RIGHTS ),
			'notify_email'            => array( 'email', '' ),
			'reminder_days'           => array( 'int', 7, array( 'min' => 1, 'max' => 25 ) ),
			'retention_days'          => array( 'int', 1825, array( 'min' => 0, 'max' => 7300 ) ),
			'account_tab'             => array( 'bool', 1 ),
			'withdrawal_enabled'      => array( 'bool', 1 ),
			'withdrawal_partial'      => array( 'bool', 1 ),
			'withdrawal_transit_days' => array( 'int', 14, array( 'min' => 0, 'max' => 60 ) ),
			'withdrawal_footer'       => array( 'bool', 1 ),
			'withdrawal_emails'       => array( 'bool', 1 ),
			'withdrawal_product_note' => array( 'bool', 1 ),
			'withdrawal_status'       => array( 'bool', 0 ),
		);
		return $groups;
	}

	/** What people can choose in the form. The duty to accept complaints is not a setting. */
	public static function types() {
		$types = (array) Liberonda_Privacy_Settings::get( 'requests', 'types' );
		return self::takes_complaints() ? array_merge( $types, array( self::COMPLAINT ) ) : $types;
	}

	private static function takes_complaints() {
		return 'GB' === strtoupper( (string) Liberonda_Privacy_Settings::get( 'profile', 'country' ) );
	}

	public static function texts( $catalog ) {
		return array_merge( $catalog, require __DIR__ . '/texts.php' );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'liberonda_privacy_requests';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		self::free_tokens();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			reference varchar(16) NOT NULL,
			type varchar(24) NOT NULL DEFAULT '',
			status varchar(16) NOT NULL DEFAULT 'new',
			channel varchar(16) NOT NULL DEFAULT 'web',
			identity varchar(16) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			subject varchar(64) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			wp_request bigint(20) unsigned NOT NULL DEFAULT 0,
			message longtext NULL,
			statement longtext NULL,
			statement_hash varchar(64) NOT NULL DEFAULT '',
			data longtext NULL,
			log longtext NULL,
			token varchar(64) NULL DEFAULT NULL,
			locale varchar(20) NOT NULL DEFAULT '',
			reminded tinyint(1) NOT NULL DEFAULT 0,
			owed tinyint(3) unsigned NOT NULL DEFAULT 0,
			received_at datetime NOT NULL,
			due_at datetime NOT NULL,
			closed_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY reference (reference),
			KEY status (status),
			KEY type (type),
			KEY subject (subject),
			KEY user_id (user_id),
			KEY order_id (order_id),
			UNIQUE KEY token (token),
			KEY due_at (due_at)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	/** An index that is not unique yet: dbDelta() can neither change it nor allow NULL. */
	private static function free_tokens() {
		global $wpdb;
		$table = self::table();
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) || ! $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM %i WHERE Key_name = 'token' AND Non_unique = 1", $table ) ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY token varchar(64) NULL DEFAULT NULL', $table ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET token = NULL WHERE token = ''", $table ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i a JOIN %i b ON a.token = b.token AND a.id > b.id SET a.token = NULL', $table, $table ) );
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX token', $table ) );
	}

	/* ---------- storage ---------- */

	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A ) );
	}

	/** Find one row by an indexed column: 'reference', 'token' or 'wp_request'. */
	public static function find( $column, $value ) {
		global $wpdb;
		if ( ! $value || ! in_array( $column, array( 'reference', 'token', 'wp_request' ), true ) ) {
			return null;
		}
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %s', self::table(), $column, $value ), ARRAY_A ) );
	}

	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$data        = json_decode( (string) $row['data'], true );
		$row['data'] = is_array( $data ) ? $data : array();
		return $row;
	}

	/** Requests of a person, newest first, statements without an order last. $texts adds the long texts. */
	public static function for_person( $email, $user_id = 0, $texts = false ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT ' . self::COLUMNS . ( $texts ? ', message, statement' : '' ) . " FROM %i WHERE ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 ) ORDER BY " . self::LOOSE . ', id DESC LIMIT 500',
			self::table(),
			Liberonda_Privacy_Records::subject( $email ),
			$user_id
		), ARRAY_A );
		return array_map( array( __CLASS__, 'hydrate' ), $rows ? $rows : array() );
	}

	/**
	 * Requests with which a known person asked to stop, from a moment on. A form
	 * accepted later must not undo them.
	 *
	 * @param array  $ctx    { email, user_id }.
	 * @param string $moment UTC.
	 * @return array[] The first one of each kind: 'all' took back every consent at once, 'some' waits for the owner.
	 */
	public static function stops_after( $ctx, $moment ) {
		global $wpdb;
		list( $user_id, $email ) = Liberonda_Privacy_Records::person( $ctx );
		$out  = array();
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT reference, received_at, type = 'withdraw_consent' AND TRIM( COALESCE( message, '' ) ) = '' AS total FROM %i WHERE type IN ('withdraw_consent','objection','erasure') AND status NOT IN ('unverified','refused') AND received_at >= %s AND ( ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 ) ) ORDER BY received_at, id LIMIT 500",
			self::table(),
			$moment,
			Liberonda_Privacy_Records::subject( $email ),
			$user_id
		), ARRAY_A );
		foreach ( $rows ? $rows : array() as $row ) {
			$out += array( $row['total'] ? 'all' : 'some' => $row );
		}
		return $out;
	}

	/** Withdrawals recorded for an order, except refused ones; those sent without a login last. */
	public static function for_order( $order_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNS . " FROM %i WHERE order_id = %d AND type = 'withdrawal' AND status <> 'refused' ORDER BY identity = 'order', id LIMIT 500", self::table(), $order_id ), ARRAY_A );
		return array_map( array( __CLASS__, 'hydrate' ), $rows ? $rows : array() );
	}

	/**
	 * Store a request.
	 *
	 * @param array $in { type, name, email, message, status, channel, identity, user_id, order_id, statement, data, token, locale, received_at (UTC) }
	 * @return array|null The stored row. With a token that is already in use, the
	 *                    row stored before, with 'existing' => true.
	 */
	public static function create( $in ) {
		global $wpdb;
		$in += array(
			'type'        => '',
			'name'        => '',
			'email'       => '',
			'message'     => '',
			'status'      => 'new',
			'channel'     => 'web',
			'identity'    => '',
			'user_id'     => 0,
			'order_id'    => 0,
			'statement'   => '',
			'data'        => array(),
			'token'       => '',
			'locale'      => Liberonda_Privacy_Languages::current(),
			'received_at' => current_time( 'mysql', true ),
		);
		// The version of the privacy policy for a country can promise a shorter time.
		$place = in_array( $in['type'], self::RIGHTS, true ) && in_array( $in['channel'], array( 'web', 'account' ), true ) && class_exists( 'Liberonda_Privacy_Editions' ) && Liberonda_Privacy_Editions::published( 'privacy' ) ? Liberonda_Privacy_Geo::here() : array();
		$place = $place ? Liberonda_Privacy_Editions::nearest( 'privacy', $place['country'], $place['region'] ) : '';
		if ( $place ) {
			$in['data'] = (array) $in['data'] + array( 'place' => $place );
		}
		$row = array(
			'type'           => $in['type'],
			'status'         => $in['status'],
			'channel'        => $in['channel'],
			'identity'       => $in['identity'],
			'name'           => mb_substr( $in['name'], 0, 190 ),
			'email'          => mb_substr( $in['email'], 0, 190 ),
			'subject'        => Liberonda_Privacy_Records::subject( $in['email'] ),
			'user_id'        => absint( $in['user_id'] ),
			'order_id'       => absint( $in['order_id'] ),
			'message'        => mb_substr( $in['message'], 0, 5000 ),
			'statement'      => $in['statement'],
			'statement_hash' => $in['statement'] ? hash( 'sha256', $in['statement'] ) : '',
			'data'           => wp_json_encode( (object) $in['data'] ),
			'log'            => self::log_line( 'received', $in['channel'] ),
			'token'          => $in['token'] ? $in['token'] : null,
			'locale'         => $in['locale'],
			'received_at'    => $in['received_at'],
			'due_at'         => self::due( $in['type'], $in['received_at'], false, $place ),
		);
		// The unique keys decide, so parallel submissions cannot both be stored. The
		// loop is for a clash of random references: improbable, not impossible.
		$quiet = $wpdb->suppress_errors();
		$done  = null;
		for ( $i = 0; $i < 5 && ! $done; $i++ ) {
			$row['reference'] = self::reference();
			if ( $wpdb->insert( self::table(), $row ) ) {
				$done = self::get( $wpdb->insert_id );
			} else {
				$done = self::find( 'token', $in['token'] );
				if ( $done ) {
					$done['existing'] = true;
				}
			}
		}
		$wpdb->suppress_errors( $quiet );
		return $done;
	}

	/** Token that makes a repeated submission of the same request, on the same day, find the first one. */
	public static function repeat_token( $user_id, $type, $message = '' ) {
		return hash( 'sha256', implode( '|', array( 'repeat', $user_id, $type, wp_date( 'Y-m-d' ), $message ) ) );
	}

	/** Signed name of a request, for the page shown after it was sent. */
	public static function receipt( $row ) {
		return $row['reference'] . '.' . substr( Liberonda_Privacy_Secret::hash( 'receipt|' . $row['reference'] ), 0, 32 );
	}

	public static function by_receipt( $value ) {
		$row = is_string( $value ) && preg_match( '/^([\w-]+)\.[0-9a-f]{32}$/', $value, $m ) ? self::find( 'reference', $m[1] ) : null;
		return $row && hash_equals( self::receipt( $row ), $value ) ? $row : null;
	}

	private static function reference() {
		$out = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$out .= substr( '23456789ABCDEFGHJKLMNPQRSTUVWXYZ', random_int( 0, 31 ), 1 );
		}
		return substr( $out, 0, 4 ) . '-' . substr( $out, 4 );
	}

	/**
	 * One month for data rights (art. 12(3) GDPR), fourteen days to refund a withdrawal,
	 * thirty days to acknowledge a complaint, which are not longer at a weekend. The law of
	 * the place where a person lives can only make the time shorter.
	 */
	public static function due( $type, $received_at, $extended = false, $place = '' ) {
		if ( 'withdrawal' === $type ) {
			$due = Liberonda_Privacy_Request_Dates::add_days( $received_at, 14 );
		} elseif ( self::COMPLAINT === $type ) {
			$due = gmdate( 'Y-m-d H:i:s', strtotime( $received_at . ' UTC' ) + 30 * DAY_IN_SECONDS );
		} else {
			$due = Liberonda_Privacy_Request_Dates::add_months( $received_at, $extended ? 3 : 1 );
			$there = $place ? Liberonda_Privacy_World::due( $place, $received_at, $extended ) : '';
			$due   = $there && $there < $due ? $there : $due;
		}
		/** UTC datetime by which a request must be answered. */
		return apply_filters( 'liberonda_privacy_request_due', $due, $type, $received_at, $extended );
	}

	/** Country or state whose version of the privacy policy the person was under; '' for the general one. */
	private static function place( $row ) {
		return isset( $row['data']['place'] ) && Liberonda_Privacy_Editions::is_code( $row['data']['place'] ) ? $row['data']['place'] : '';
	}

	public static function change( $id, $values ) {
		global $wpdb;
		if ( isset( $values['data'] ) ) {
			$values['data'] = wp_json_encode( (object) $values['data'] );
		}
		return false !== $wpdb->update( self::table(), $values, array( 'id' => $id ) );
	}

	/** Note that messages are still due for a statement (bits of Liberonda_Privacy_Withdrawal::OWES_*), or no longer. */
	public static function owe( $id, $what, $due = true ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( $due ? 'UPDATE %i SET owed = owed | %d WHERE id = %d' : 'UPDATE %i SET owed = owed & ~%d WHERE id = %d', self::table(), $what, $id ) );
	}

	/** Rows for which such a message is due: those with an order first, then the oldest. */
	public static function owing( $what, $limit ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNS . " FROM %i WHERE owed & %d AND status <> 'refused' ORDER BY order_id = 0, identity = 'order', id LIMIT %d", self::table(), $what, $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'hydrate' ), $rows ? $rows : array() );
	}

	private static function log_line( $event, $text = '' ) {
		$user = wp_get_current_user();
		return wp_json_encode( array(
			'at'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'who'   => $user->exists() && $user->has_cap( Liberonda_Privacy_REST::CAP ) ? $user->display_name : '',
			'event' => $event,
			'text'  => $text,
		) ) . "\n";
	}

	/** Entries are appended by the database, so simultaneous writes are never lost. */
	public static function log( $id, $event, $text = '' ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET log = CONCAT( COALESCE( log, '' ), %s ) WHERE id = %d", self::table(), self::log_line( $event, $text ), $id ) );
	}

	/* ---------- workflow ---------- */

	/**
	 * Create a request that still needs the person to open the link we e-mail.
	 * With $send = false it is only stored, for the administrator to look at.
	 */
	public static function create_unverified( $in, $send = true ) {
		$token = wp_generate_password( 32, false );
		$row   = self::create( array( 'status' => 'unverified', 'token' => hash( 'sha256', $token ) ) + $in );
		if ( ! $row || ! $send ) {
			return $row;
		}
		$l    = $row['locale'];
		$vars = array( 'type' => Liberonda_Privacy_Texts::get( 'rq_type_' . $row['type'], $l ) );
		$link = add_query_arg( 'liberonda_privacy_verify', $token, Liberonda_Privacy_Request_Form::url( 'requests' ) );
		$sent = Liberonda_Privacy_Request_Mail::send( $row['email'], Liberonda_Privacy_Request_Mail::text( 'em_verify_s', $l, $vars ), array(
			// Nobody has proved anything yet, so nothing the sender typed goes into the message.
			array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_hello_plain', $l ) ),
			array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_verify_b', $l, $vars ) ),
			array( 'button', Liberonda_Privacy_Request_Mail::text( 'em_verify_btn', $l ), $link ),
			array( 'small', Liberonda_Privacy_Request_Mail::text( 'em_verify_n', $l ) ),
		), $l );
		self::log( $row['id'], $sent ? 'link_sent' : 'mail_failed' );
		return $row;
	}

	/** The unverified request behind a link, or null when the link is used, unknown or old. */
	public static function by_token( $token ) {
		$row = is_string( $token ) && '' !== $token ? self::find( 'token', hash( 'sha256', $token ) ) : null;
		$ok  = $row && 'unverified' === $row['status'] && strtotime( $row['received_at'] . ' UTC' ) > time() - self::TOKEN_DAYS * DAY_IN_SECONDS;
		return $ok ? $row : null;
	}

	/** The person proved who they are: start the work and tell everybody. */
	public static function verified( $row, $identity ) {
		global $wpdb;
		// The condition makes the link single-use even when it is opened twice at once.
		if ( ! $wpdb->update( self::table(), array( 'status' => 'new', 'identity' => $identity, 'token' => null ), array( 'id' => $row['id'], 'status' => 'unverified' ) ) ) {
			return null;
		}
		self::log( $row['id'], 'verified', $identity );
		self::start( self::get( $row['id'] ) );
		return self::get( $row['id'] );
	}

	/** Preparation and notifications for a request whose sender is known. */
	public static function start( $row, $tell_person = true ) {
		self::prepare_tool( $row );
		$withdrawn = 'withdraw_consent' === $row['type'] && '' === trim( (string) $row['message'] ) ? self::withdraw_all( $row ) : array();

		$l     = $row['locale'];
		$facts = self::facts( $row, $l );
		if ( $tell_person && $row['email'] ) {
			$vars   = self::vars( $row, $l );
			$blocks = array(
				array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_hello', $l, $vars ) ),
				array( 'p', Liberonda_Privacy_Request_Mail::text( self::COMPLAINT === $row['type'] ? 'em_ack_complaint' : 'em_ack_b', $l, $vars ) ),
				array( 'facts', $facts ),
			);
			if ( $withdrawn ) {
				$blocks[] = array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_withdrawn', $l ) );
				$blocks[] = array( 'list', $withdrawn );
			}
			$sent = Liberonda_Privacy_Request_Mail::send( $row['email'], Liberonda_Privacy_Request_Mail::text( 'em_ack_s', $l, $vars ), $blocks, $l, Liberonda_Privacy_Request_Mail::inbox() );
			self::log( $row['id'], $sent ? 'acknowledged' : 'mail_failed' );
		}

		// Entries typed in by the administrator need no message to the administrator.
		if ( in_array( $row['channel'], array( 'web', 'account' ), true ) ) {
			$l     = Liberonda_Privacy_Request_Mail::owner_locale();
			$vars  = self::vars( $row, $l );
			$facts = self::facts( $row, $l );
			Liberonda_Privacy_Request_Mail::send( Liberonda_Privacy_Request_Mail::inbox(), Liberonda_Privacy_Request_Mail::text( 'em_admin_s', $l, $vars ), array(
				array( 'p', Liberonda_Privacy_Request_Mail::text( self::COMPLAINT === $row['type'] ? 'em_admin_complaint' : 'em_admin_b', $l, $vars ) ),
				array( 'facts', $facts + array( Liberonda_Privacy_Texts::get( 'rq_name', $l ) => Liberonda_Privacy_Request_Mail::harmless( $row['name'] ), Liberonda_Privacy_Texts::get( 'rq_email', $l ) => $row['email'] ) ),
				array( 'button', Liberonda_Privacy_Request_Mail::text( 'em_admin_btn', $l ), self::admin_url( $row['id'] ) ),
			), $l, $row['email'] );
		}
		/** Fires when a request from an identified person enters the register. */
		do_action( 'liberonda_privacy_request_received', $row );
	}

	private static function vars( $row, $locale ) {
		return array(
			'name'   => Liberonda_Privacy_Request_Mail::short_name( $row['name'] ),
			'ref'    => $row['reference'],
			'type'   => Liberonda_Privacy_Texts::get( 'rq_type_' . $row['type'], $locale ),
			'due'    => Liberonda_Privacy_Request_Dates::format( $row['due_at'], $locale ),
			'number' => isset( $row['data']['number'] ) ? Liberonda_Privacy_Request_Mail::harmless( $row['data']['number'] ) : '',
		);
	}

	private static function facts( $row, $locale ) {
		return array_filter( array(
			Liberonda_Privacy_Texts::get( 'wd_ref', $locale )      => $row['reference'],
			Liberonda_Privacy_Texts::get( 'em_request', $locale )  => Liberonda_Privacy_Texts::get( 'rq_type_' . $row['type'], $locale ),
			Liberonda_Privacy_Texts::get( 'wd_received', $locale ) => Liberonda_Privacy_Request_Dates::format( $row['received_at'], $locale, true ),
			Liberonda_Privacy_Texts::get( 'rq_message', $locale )  => Liberonda_Privacy_Request_Mail::harmless( $row['message'] ),
		), 'strlen' );
	}

	/** Page of the admin app that shows a request. */
	public static function admin_url( $id = 0 ) {
		return admin_url( 'admin.php?page=liberonda-privacy-requests' . ( $id ? '&request=' . (int) $id : '' ) );
	}

	/** Withdraw every optional consent on record; returns their titles. */
	private static function withdraw_all( $row ) {
		$titles = array();
		foreach ( Liberonda_Privacy_Account::optional_consents( $row['email'], Liberonda_Privacy_Account::owner_of( $row['email'] ) ) as $c ) {
			if ( $c['given'] && 'consent' === $c['item']['kind'] ) {
				Liberonda_Privacy_Records::withdraw( $c['item'], array(
					'source'    => 'privacy_request',
					'source_id' => $row['reference'],
					'email'     => $row['email'],
					'user_id'   => $c['user_id'], // The account that gave it, which must see the change.
					'locale'    => $row['locale'],
				) );
				$titles[ $c['label'] ] = $c['label'];
			}
		}
		if ( $titles ) {
			self::log( $row['id'], 'consents_withdrawn', implode( '; ', $titles ) );
		}
		return array_values( $titles );
	}

	/** Queue the matching job in WordPress's own export and erase tools, already confirmed. */
	private static function prepare_tool( $row ) {
		if ( ! isset( self::TOOLS[ $row['type'] ] ) || ! $row['email'] ) {
			return;
		}
		$action = self::TOOLS[ $row['type'] ];
		$id     = wp_create_user_request( $row['email'], $action, array(), 'confirmed' );
		if ( is_wp_error( $id ) && 'duplicate_request' === $id->get_error_code() ) {
			$found = get_posts( array( 'post_type' => 'user_request', 'post_name__in' => array( $action ), 'title' => $row['email'], 'post_status' => array( 'request-pending', 'request-confirmed' ), 'fields' => 'ids', 'numberposts' => 1 ) );
			$id    = $found ? $found[0] : 0;
			if ( $id ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => 'request-confirmed' ) );
			}
		}
		if ( $id && ! is_wp_error( $id ) ) {
			self::change( $row['id'], array( 'wp_request' => $id ) );
			self::log( $row['id'], 'tool_ready' );
		}
	}

	public static function tool_erased( $wp_request ) {
		self::tool_used( $wp_request, 'erased' );
	}

	public static function tool_exported( $path, $url, $html, $wp_request ) {
		self::tool_used( $wp_request, 'exported' );
	}

	private static function tool_used( $wp_request, $event ) {
		$row = self::find( 'wp_request', $wp_request );
		if ( $row ) {
			self::log( $row['id'], $event );
			if ( 'new' === $row['status'] ) {
				self::change( $row['id'], array( 'status' => 'in_progress' ) );
			}
		}
	}

	/**
	 * Move a request along, write to the person and keep the internal note.
	 *
	 * @param array $in { status?, note?, reply? }
	 * @return array|WP_Error { row, mail_sent: bool|null }
	 */
	public static function process( $id, $in ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'liberonda_privacy_not_found', __( 'This request does not exist.', 'liberonda-privacy' ), array( 'status' => 404 ) );
		}
		$status = isset( $in['status'] ) ? sanitize_key( $in['status'] ) : '';
		$status = $status === $row['status'] ? '' : $status;
		$reply  = isset( $in['reply'] ) ? trim( sanitize_textarea_field( $in['reply'] ) ) : '';
		$note   = isset( $in['note'] ) ? trim( sanitize_textarea_field( $in['note'] ) ) : '';

		if ( $status ) {
			$error = self::check_move( $row, $status, $reply );
			if ( $error ) {
				return new WP_Error( 'liberonda_privacy_bad_status', $error, array( 'status' => 400 ) );
			}
			if ( 'unverified' === $row['status'] && 'new' === $status ) {
				// The administrator recognised the person in another way.
				$row = self::verified( $row, 'manual' );
			} else {
				$values = array( 'status' => $status, 'closed_at' => in_array( $status, array( 'done', 'refused' ), true ) ? current_time( 'mysql', true ) : null );
				if ( $values['closed_at'] && 'withdrawal' !== $row['type'] ) {
					$values['token'] = null; // The person can ask the same again.
				}
				if ( 'extended' === $status ) {
					$values += array( 'due_at' => self::due( $row['type'], $row['received_at'], true, self::place( $row ) ), 'reminded' => 0 );
				}
				self::change( $id, $values );
				self::log( $id, 'status', $status );
				$row = self::get( $id );
				/** Fires after the status of a request changed. */
				do_action( 'liberonda_privacy_request_status', $row, $status );
			}
		}
		if ( $note ) {
			self::log( $id, 'note', $note );
		}
		$mail = null;
		if ( $row['email'] && ( $reply || in_array( $status, array( 'done', 'refused', 'extended' ), true ) ) ) {
			$mail = self::write( $row, $status, $reply );
			self::log( $id, $mail ? 'reply' : 'mail_failed', $reply );
		} elseif ( $reply ) {
			self::log( $id, 'reply_not_sent', $reply );
		}
		return array( 'row' => self::get( $id ), 'mail_sent' => $mail );
	}

	/** Why a change of status is not allowed; '' when it is. */
	private static function check_move( $row, $status, $reply ) {
		$next = isset( self::NEXT[ $row['status'] ] ) ? self::NEXT[ $row['status'] ] : array();
		if ( ! in_array( $status, $next, true ) ) {
			return __( 'The request cannot move to this status.', 'liberonda-privacy' );
		}
		if ( 'extended' === $status ) {
			if ( 'withdrawal' === $row['type'] ) {
				return __( 'The law does not allow more time for a withdrawal.', 'liberonda-privacy' );
			}
			if ( self::COMPLAINT === $row['type'] ) {
				return __( 'The law does not allow more time for a complaint. Tell the person how far you are.', 'liberonda-privacy' );
			}
			if ( self::due( $row['type'], $row['received_at'], false, self::place( $row ) ) < current_time( 'mysql', true ) ) {
				return __( 'The first deadline has passed. You can only take more time if you tell the person before it.', 'liberonda-privacy' );
			}
		}
		if ( in_array( $status, array( 'extended', 'refused' ), true ) && '' === $reply && $row['email'] ) {
			return __( 'Write the reason: the law requires you to explain it to the person.', 'liberonda-privacy' );
		}
		return '';
	}

	private static function write( $row, $status, $reply ) {
		$l      = $row['locale'];
		$vars   = self::vars( $row, $l );
		$key    = in_array( $status, array( 'done', 'refused', 'extended' ), true ) ? $status : 'reply';
		$blocks = array( array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_hello', $l, $vars ) ) );
		if ( 'reply' !== $key ) {
			$blocks[] = array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_' . $key . '_b', $l, $vars ) );
		}
		if ( $reply ) {
			$blocks[] = array( 'quote', $reply );
		}
		if ( 'refused' === $key || 'extended' === $key ) {
			$blocks[] = 'withdrawal' === $row['type'] ? array( 'small', Liberonda_Privacy_Request_Mail::text( 'em_rights_consumer', $l ) ) : self::right_to_complain( $l );
			$rules    = 'refused' === $key ? Liberonda_Privacy_World::rules( self::place( $row ) ) : array();
			if ( ! empty( $rules['appeal'] ) ) {
				$blocks[] = array( 'small', Liberonda_Privacy_Request_Mail::text( 'em_appeal', $l, array( 'days' => (string) $rules['appeal'] ) ) );
			}
		}
		return Liberonda_Privacy_Request_Mail::send( $row['email'], Liberonda_Privacy_Request_Mail::text( 'em_' . $key . '_s', $l, $vars ), $blocks, $l, Liberonda_Privacy_Request_Mail::inbox() );
	}

	/** The authority of the owner's country, with its address as a link. */
	private static function right_to_complain( $locale ) {
		$link = ( new Liberonda_Privacy_Facts( $locale ) )->authority();
		if ( ! preg_match( '~^(.+?) \(<a [^>]*href="([^"]+)"~su', $link, $m ) ) {
			return array( 'small', Liberonda_Privacy_Request_Mail::text( 'em_rights_any', $locale ) );
		}
		$url  = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
		$name = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' );
		return array( 'small', Liberonda_Privacy_Request_Mail::text( 'em_rights', $locale, array( 'authority' => $name . ', ' . $url ) ), $url );
	}

	/* ---------- maintenance ---------- */

	/** One digest when a request comes close to its deadline and one when it passes. */
	public static function remind() {
		global $wpdb;
		$soon = gmdate( 'Y-m-d H:i:s', time() + (int) Liberonda_Privacy_Settings::get( 'requests', 'reminder_days' ) * DAY_IN_SECONDS );
		$now  = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- literals with placeholders.
		$due   = "status IN ('new','in_progress','extended') AND ( ( due_at <= %s AND reminded = 0 ) OR ( due_at < %s AND reminded < 2 ) )";
		$args  = array( self::table(), $soon, $now );
		$count = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, COALESCE( SUM( ' . self::LOOSE . " ), 0 ) AS loose FROM %i WHERE $due", $args ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNS . " FROM %i WHERE $due AND NOT " . self::LOOSE . ' ORDER BY due_at LIMIT 50', $args ), ARRAY_A );
		if ( ! $count || ! $count->total ) {
			return;
		}
		$l     = Liberonda_Privacy_Request_Mail::owner_locale();
		$lines = array();
		foreach ( $rows as $row ) {
			$lines[] = sprintf( '%s · %s · %s', Liberonda_Privacy_Request_Dates::format( $row['due_at'], $l ), $row['reference'], Liberonda_Privacy_Texts::get( 'rq_type_' . $row['type'], $l ) );
		}
		if ( $count->loose ) {
			$lines[] = Liberonda_Privacy_Request_Mail::text( 'em_remind_loose', $l, array( 'count' => $count->loose ) );
		}
		$sent = Liberonda_Privacy_Request_Mail::send( Liberonda_Privacy_Request_Mail::inbox(), Liberonda_Privacy_Request_Mail::text( 'em_remind_s', $l, array( 'count' => $count->total ) ), array(
			array( 'p', Liberonda_Privacy_Request_Mail::text( 'em_remind_b', $l ) ),
			array( 'list', $lines ),
			array( 'button', Liberonda_Privacy_Request_Mail::text( 'em_admin_btn', $l ), self::admin_url() ),
		), $l );
		if ( $sent ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET reminded = IF( due_at < %s, 2, 1 ) WHERE $due", array( self::table(), $now, $soon, $now ) ) );
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	public static function purge_old() {
		global $wpdb;
		$before = function ( $days ) {
			return gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		};
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'unverified' AND received_at < %s", self::table(), $before( self::UNVERIFIED_DAYS ) ) );
		$days = (int) Liberonda_Privacy_Settings::get( 'requests', 'retention_days' );
		if ( $days > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE closed_at IS NOT NULL AND closed_at < %s', self::table(), $before( $days ) ) );
			// Nobody closes these, so they count from the day they arrived.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ' . self::LOOSE . ' AND received_at < %s', self::table(), $before( $days ) ) );
		}
	}

	/* ---------- admin REST ---------- */

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/requests', array( __CLASS__, 'rest_list' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/requests', array( __CLASS__, 'rest_create' ) );
		Liberonda_Privacy_REST::admin( 'GET', '/requests/(?P<id>\d+)', array( __CLASS__, 'rest_get' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/requests/(?P<id>\d+)', array( __CLASS__, 'rest_update' ) );
		Liberonda_Privacy_REST::admin( 'DELETE', '/requests/(?P<id>\d+)', array( __CLASS__, 'rest_delete' ) );
	}

	public static function type_labels() {
		return array(
			'access'           => __( 'Copy of the data', 'liberonda-privacy' ),
			'rectification'    => __( 'Correction', 'liberonda-privacy' ),
			'erasure'          => __( 'Deletion', 'liberonda-privacy' ),
			'restriction'      => __( 'Pause the use of the data', 'liberonda-privacy' ),
			'portability'      => __( 'Data for another service', 'liberonda-privacy' ),
			'objection'        => __( 'Objection', 'liberonda-privacy' ),
			'withdraw_consent' => __( 'Consent withdrawn', 'liberonda-privacy' ),
			'automated'        => __( 'Review of an automated decision', 'liberonda-privacy' ),
			self::COMPLAINT    => __( 'Complaint about the use of data', 'liberonda-privacy' ),
			'withdrawal'       => __( 'Withdrawal from a purchase', 'liberonda-privacy' ),
		);
	}

	/** Without the kinds of request that do not concern this owner. */
	private static function offered_labels() {
		return self::takes_complaints() ? self::type_labels() : array_diff_key( self::type_labels(), array( self::COMPLAINT => 1 ) );
	}

	public static function status_labels() {
		return array(
			'unverified'  => __( 'Waiting for confirmation', 'liberonda-privacy' ),
			'new'         => __( 'New', 'liberonda-privacy' ),
			'in_progress' => __( 'In progress', 'liberonda-privacy' ),
			'extended'    => __( 'Extended', 'liberonda-privacy' ),
			'done'        => __( 'Completed', 'liberonda-privacy' ),
			'refused'     => __( 'Refused', 'liberonda-privacy' ),
		);
	}

	public static function channel_labels() {
		return array(
			'web'     => __( 'Website form', 'liberonda-privacy' ),
			'account' => __( 'Customer account', 'liberonda-privacy' ),
			'email'   => __( 'E-mail', 'liberonda-privacy' ),
			'phone'   => __( 'Phone', 'liberonda-privacy' ),
			'letter'  => __( 'Letter', 'liberonda-privacy' ),
			'person'  => __( 'In person', 'liberonda-privacy' ),
			'other'   => __( 'Other', 'liberonda-privacy' ),
		);
	}

	private static function event_text( $e ) {
		$labels = array(
			'received'           => __( 'Request received', 'liberonda-privacy' ),
			'link_sent'          => __( 'Confirmation link sent', 'liberonda-privacy' ),
			'verified'           => __( 'Identity confirmed', 'liberonda-privacy' ),
			'acknowledged'       => __( 'Acknowledgement sent to the person', 'liberonda-privacy' ),
			'mail_failed'        => __( 'The e-mail to the person could not be sent', 'liberonda-privacy' ),
			'mail_later'         => __( 'Acknowledgement delayed: too many messages today', 'liberonda-privacy' ),
			'tool_ready'         => __( 'Prepared in the WordPress personal data tools', 'liberonda-privacy' ),
			'exported'           => __( 'Data file created', 'liberonda-privacy' ),
			'erased'             => __( 'Data erased with the WordPress tool', 'liberonda-privacy' ),
			'consents_withdrawn' => __( 'Consents withdrawn', 'liberonda-privacy' ),
			'status'             => __( 'Status changed', 'liberonda-privacy' ),
			'note'               => __( 'Internal note', 'liberonda-privacy' ),
			'reply'              => __( 'Message sent to the person', 'liberonda-privacy' ),
			'reply_not_sent'     => __( 'Message saved but not sent: there is no e-mail address', 'liberonda-privacy' ),
			'refund'             => __( 'Refund recorded in the order', 'liberonda-privacy' ),
		);
		$text = $e['text'];
		if ( 'status' === $e['event'] ) {
			$names = self::status_labels();
			$text  = isset( $names[ $text ] ) ? $names[ $text ] : $text;
		} elseif ( 'received' === $e['event'] ) {
			$names = self::channel_labels();
			$text  = isset( $names[ $text ] ) ? $names[ $text ] : $text;
		} elseif ( 'verified' === $e['event'] ) {
			$text = '';
		}
		return array(
			'at'    => $e['at'],
			'who'   => $e['who'],
			'event' => $e['event'],
			'label' => isset( $labels[ $e['event'] ] ) ? $labels[ $e['event'] ] : $e['event'],
			'text'  => $text,
		);
	}

	private static function shape( $row, $full = false ) {
		$types    = self::type_labels();
		$statuses = self::status_labels();
		$open     = in_array( $row['status'], self::OPEN, true );
		$out      = array(
			'id'           => (int) $row['id'],
			'reference'    => $row['reference'],
			'type'         => $row['type'],
			'type_label'   => isset( $types[ $row['type'] ] ) ? $types[ $row['type'] ] : $row['type'],
			'status'       => $row['status'],
			'status_label' => $statuses[ $row['status'] ],
			'channel'      => $row['channel'],
			'name'         => $row['name'],
			'email'        => $row['email'],
			'received_at'  => Liberonda_Privacy_Request_Dates::iso( $row['received_at'] ),
			'due_at'       => Liberonda_Privacy_Request_Dates::iso( $row['due_at'] ),
			'closed_at'    => Liberonda_Privacy_Request_Dates::iso( $row['closed_at'] ),
			'days_left'    => $open ? Liberonda_Privacy_Request_Dates::days_left( $row['due_at'] ) : null,
			'overdue'      => $open && $row['due_at'] < current_time( 'mysql', true ),
			'place'        => self::place( $row ) ? Liberonda_Privacy_Editions::name( self::place( $row ), get_user_locale() ) : '',
			'flags'        => isset( $row['data']['flags'] ) ? $row['data']['flags'] : array(),
			'order'        => class_exists( 'Liberonda_Privacy_Withdrawal' ) ? Liberonda_Privacy_Withdrawal::order_link( $row ) : null,
		);
		if ( ! $full ) {
			return $out;
		}
		$log = array();
		foreach ( array_filter( explode( "\n", (string) $row['log'] ) ) as $line ) {
			$log[] = self::event_text( json_decode( $line, true ) );
		}
		$tool = null;
		if ( $row['wp_request'] && get_post( $row['wp_request'] ) ) {
			$export = 'export_personal_data' === self::TOOLS[ $row['type'] ];
			$tool   = array(
				'label' => $export ? __( 'Create and send the data file', 'liberonda-privacy' ) : __( 'Erase the data', 'liberonda-privacy' ),
				'url'   => admin_url( ( $export ? 'export' : 'erase' ) . '-personal-data.php?s=' . rawurlencode( $row['email'] ) ),
			);
		}
		$next = self::NEXT[ $row['status'] ];
		if ( in_array( $row['type'], array( 'withdrawal', self::COMPLAINT ), true ) || self::due( $row['type'], $row['received_at'], false, self::place( $row ) ) < current_time( 'mysql', true ) ) {
			$next = array_values( array_diff( $next, array( 'extended' ) ) );
		}
		return $out + array(
			'message'        => (string) $row['message'],
			'statement'      => (string) $row['statement'],
			'statement_hash' => $row['statement_hash'],
			'statement_ok'   => '' === $row['statement_hash'] || hash( 'sha256', (string) $row['statement'] ) === $row['statement_hash'],
			'items'          => isset( $row['data']['items'] ) ? $row['data']['items'] : array(),
			'identity'       => $row['identity'],
			'locale'         => $row['locale'],
			'user_id'        => (int) $row['user_id'],
			'tool'           => $tool,
			'next'           => $next,
			'extend_to'      => in_array( 'extended', $next, true ) ? Liberonda_Privacy_Request_Dates::iso( self::due( $row['type'], $row['received_at'], true, self::place( $row ) ) ) : null,
			'log'            => array_reverse( $log ),
		);
	}

	private static function counts() {
		global $wpdb;
		$counts = array_fill_keys( array_merge( array_keys( self::NEXT ), array( 'loose' ) ), 0 );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT IF( ' . self::LOOSE . ", 'loose', status ) AS s, COUNT(*) AS n FROM %i GROUP BY s", self::table() ), ARRAY_A ) as $r ) {
			$counts[ $r['s'] ] = (int) $r['n'];
		}
		$counts['open']    = $counts['new'] + $counts['in_progress'] + $counts['extended'];
		$counts['overdue'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('new','in_progress','extended') AND due_at < %s AND NOT " . self::LOOSE, self::table(), current_time( 'mysql', true ) ) );
		return $counts;
	}

	public static function rest_list( WP_REST_Request $r ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array( self::table() );
		$status = sanitize_key( (string) $r['status'] );
		if ( 'open' === $status || 'overdue' === $status ) {
			$where[] = "status IN ('new','in_progress','extended')";
			if ( 'overdue' === $status ) {
				$where[]  = 'due_at < %s';
				$params[] = current_time( 'mysql', true );
			}
		} elseif ( $status && 'loose' !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( $r['type'] ) {
			$where[]  = 'type = %s';
			$params[] = sanitize_key( $r['type'] );
		}
		if ( $r['search'] ) {
			$like    = '%' . $wpdb->esc_like( sanitize_text_field( $r['search'] ) ) . '%';
			$where[] = '( reference LIKE %s OR name LIKE %s OR email LIKE %s )';
			array_push( $params, $like, $like, $like );
		}
		if ( 'loose' === $status ) {
			$where[] = self::LOOSE;
		} elseif ( ! $r['search'] ) {
			$where[] = 'NOT ' . self::LOOSE;
		}
		$per = min( 100, max( 1, $r['per_page'] ? (int) $r['per_page'] : 25 ) );
		$where = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the conditions are the literals above, each with its placeholders and values.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $params ) );
		$rows  = $wpdb->get_results( $wpdb->prepare(
			'SELECT ' . self::COLUMNS . " FROM %i WHERE $where ORDER BY FIELD( status, 'new', 'in_progress', 'extended' ) = 0, IF( closed_at IS NULL, due_at, NULL ), id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, $per * ( max( 1, (int) $r['page'] ) - 1 ) ) )
		), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$out[] = self::shape( self::hydrate( $row ) );
		}
		return array(
			'rows'     => $out,
			'total'    => $total,
			'counts'   => self::counts(),
			'types'    => self::offered_labels(),
			'statuses' => self::status_labels(),
			'channels' => self::channel_labels(),
			'pages'    => Liberonda_Privacy_Request_Form::pages(),
		);
	}

	public static function rest_get( WP_REST_Request $r ) {
		$row = self::get( $r['id'] );
		return $row ? self::shape( $row, true ) : new WP_Error( 'liberonda_privacy_not_found', __( 'This request does not exist.', 'liberonda-privacy' ), array( 'status' => 404 ) );
	}

	public static function rest_update( WP_REST_Request $r ) {
		$done = self::process( (int) $r['id'], (array) $r->get_json_params() );
		return is_wp_error( $done ) ? $done : self::shape( $done['row'], true ) + array( 'mail_sent' => $done['mail_sent'] );
	}

	public static function rest_delete( WP_REST_Request $r ) {
		global $wpdb;
		return array( 'ok' => (bool) $wpdb->delete( self::table(), array( 'id' => (int) $r['id'] ) ) );
	}

	/** Enter a request received by phone, letter, e-mail or in person. */
	public static function rest_create( WP_REST_Request $r ) {
		$in    = (array) $r->get_json_params();
		$text  = function ( $key ) use ( $in ) {
			return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
		};
		$type  = $text( 'type' );
		$email = sanitize_email( $text( 'email' ) );
		$error = '';
		if ( ! isset( self::offered_labels()[ $type ] ) ) {
			$error = __( 'Choose the type of request.', 'liberonda-privacy' );
		} elseif ( '' === $text( 'name' ) && '' === $email ) {
			$error = __( 'Enter a name or an e-mail address.', 'liberonda-privacy' );
		} elseif ( '' !== $text( 'email' ) && ! is_email( $email ) ) {
			$error = __( 'The e-mail address is not valid.', 'liberonda-privacy' );
		}
		$day = $text( 'received_at' ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $text( 'received_at' ), 0, 10 ), wp_timezone() ) : new DateTimeImmutable( 'now', wp_timezone() );
		if ( ! $error && ( ! $day || $day->getTimestamp() > time() ) ) {
			$error = __( 'The date of receipt cannot be in the future.', 'liberonda-privacy' );
		}
		if ( $error ) {
			return new WP_Error( 'liberonda_privacy_bad_request', $error, array( 'status' => 400 ) );
		}
		$locale = in_array( $text( 'locale' ), Liberonda_Privacy_Texts::locales(), true ) ? $text( 'locale' ) : Liberonda_Privacy_Languages::owner();
		$number = 'withdrawal' === $type ? $text( 'order_id' ) : '';
		$order  = '' !== $number && function_exists( 'wc_get_order' ) ? Liberonda_Privacy_Withdrawal::by_number( $number, $email ) : null;
		$row    = self::create( array(
			'type'        => $type,
			'name'        => $text( 'name' ),
			'email'       => $email,
			'message'     => isset( $in['message'] ) ? sanitize_textarea_field( $in['message'] ) : '',
			'channel'     => in_array( $text( 'channel' ), self::CHANNELS, true ) ? $text( 'channel' ) : 'other',
			'identity'    => 'manual',
			'user_id'     => Liberonda_Privacy_Account::owner_of( $email ), // The history of an account shows it only to who proved the address.
			'order_id'    => $order ? $order->get_id() : 0,
			'data'        => '' === $number ? array() : array( 'number' => $number, 'flags' => $order ? array() : array( 'no_match' ) ),
			'locale'      => $locale,
			'received_at' => $day->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
		) );
		if ( ! $row ) {
			return new WP_Error( 'liberonda_privacy_not_saved', __( 'The request could not be saved.', 'liberonda-privacy' ), array( 'status' => 500 ) );
		}
		self::start( $row, ! empty( $in['notify'] ) );
		return self::shape( self::get( $row['id'] ), true );
	}
}

// Added when the file loads: settings and texts may be read before init() runs.
add_filter( 'liberonda_privacy_schema', array( 'Liberonda_Privacy_Requests', 'schema' ) );
add_filter( 'liberonda_privacy_texts_catalog', array( 'Liberonda_Privacy_Requests', 'texts' ) );
