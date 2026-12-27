<?php
/**
 * Proof of every consent, notice and declaration collected outside the cookie
 * banner. One row per item. Rows are never edited: a withdrawal is a new row.
 * Rows of version 1 are copied in later, so the order is that of created_at;
 * the id only decides between rows of the same second.
 *
 * The subject is stored as a keyed hash of the e-mail address, so a person's
 * records can be found when they ask for them, without keeping the address.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the register is a table of its own, and a proof must be read as it is stored.

class WPOG_Records {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wpog_records';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			submission varchar(36) NOT NULL DEFAULT '',
			item varchar(64) NOT NULL DEFAULT '',
			item_version int(10) unsigned NOT NULL DEFAULT 1,
			kind varchar(20) NOT NULL DEFAULT '',
			purpose varchar(20) NOT NULL DEFAULT '',
			action varchar(12) NOT NULL DEFAULT '',
			text text NULL,
			documents text NULL,
			source varchar(64) NOT NULL DEFAULT '',
			source_id varchar(100) NOT NULL DEFAULT '',
			source_title varchar(255) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			subject varchar(64) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			page_url varchar(500) NOT NULL DEFAULT '',
			locale varchar(20) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY submission (submission),
			KEY item (item),
			KEY source (source),
			KEY object_id (object_id),
			KEY user_id (user_id),
			KEY subject (subject),
			KEY action (action),
			KEY created_at (created_at)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	/** Keyed hash of an e-mail address; '' when there is none. */
	public static function subject( $email ) {
		$email = strtolower( trim( (string) $email ) );
		return is_email( $email ) ? WPOG_Secret::hash( $email ) : '';
	}

	/**
	 * Record all items shown in one submission.
	 *
	 * @param array[] $items  Consent items that were displayed.
	 * @param array   $values { item id: bool } what was ticked, as returned by
	 *                        WPOG_Consent_Renderer::posted(): it also names the texts that were shown.
	 * @param array   $ctx    { source, source_id, source_title, object_id, user_id, email, page_url, locale }
	 * @return string Submission id.
	 */
	public static function log( $items, $values, $ctx ) {
		$submission    = wp_generate_uuid4();
		$ctx['proved'] = self::is_proved( $ctx );
		// Lets newsletter connections tell one form with many lists from many forms.
		$ctx['submission'] = $submission;
		foreach ( $items as $item ) {
			$item = WPOG_Consents::as_seen( $item, $values );
			if ( ! $item ) {
				continue;
			}
			$ticked    = ! empty( $values[ $item['id'] ] );
			$objection = 'objection' === $item['kind'];
			if ( 'text' === $item['display'] ) {
				$action = 'shown';
			} elseif ( $objection ) {
				$action = $ticked ? 'objected' : 'shown';
			} else {
				$action = $ticked ? 'given' : 'refused';
				if ( $ticked && ! $ctx['proved'] && self::must_confirm( $item, $ctx ) ) {
					$action = 'unconfirmed';
				}
			}
			$row = self::insert( $item, $action, isset( $item['locale'] ) ? array_merge( $ctx, array( 'locale' => $item['locale'] ) ) : $ctx, $submission );
			if ( $row && ( 'given' === $action || ( $objection && ! $ticked && ! self::objected( $item['id'], $ctx ) ) ) ) {
				/** Fires once per accepted item; newsletter connections listen here. */
				do_action( 'wpog_consent_given', $item, $ctx, $row );
			} elseif ( $row && 'unconfirmed' === $action ) {
				/** Newsletter connections may only ask the address by e-mail here, not add it. */
				do_action( 'wpog_consent_unconfirmed', $item, $ctx, $row );
			} elseif ( $row && 'objected' === $action ) {
				do_action( 'wpog_consent_withdrawn', $item, $ctx, $row );
			}
		}
		return $submission;
	}

	/** Whether the visitor is logged in and has proved to read the address in $ctx. */
	private static function is_proved( $ctx ) {
		$user  = wp_get_current_user();
		$email = strtolower( trim( self::person( $ctx )[1] ) );
		return $user->ID && $email && strtolower( $user->user_email ) === $email && WPOG_Account::is_verified( $user );
	}

	/**
	 * Anybody can type somebody else's address. A tick that would undo what the
	 * owner of the address decided earlier counts only once they confirm it.
	 */
	private static function must_confirm( $item, $ctx ) {
		if ( 'consent' !== $item['kind'] || ( 'marketing' !== $item['purpose'] && ! $item['connect'] ) ) {
			return false;
		}
		$email = self::person( $ctx )[1];
		$state = $email ? self::state( $email ) : array();
		$known = isset( $state[ $item['id'] ] ) && in_array( $state[ $item['id'] ]['action'], array( 'withdrawn', 'objected' ), true );
		/** Whether the address needs a confirmation, for example because it left the list of another plugin. */
		return (bool) apply_filters( 'wpog_consent_must_confirm', $known, $item, $email, $ctx );
	}

	/** Items whose last answer waits for a confirmation by e-mail: { item: row }. */
	public static function unconfirmed( $email ) {
		$last = array();
		foreach ( self::for_subject( $email ) as $row ) {
			if ( 'refused' !== $row['action'] ) {
				$last += array( $row['item'] => $row );
			}
		}
		return wp_list_filter( $last, array( 'action' => 'unconfirmed' ) );
	}

	/** The owner of the address confirmed an earlier tick: the same text, now as a consent. */
	public static function confirm( $item, $earlier, $ctx ) {
		$row = self::insert( $item, 'given', $ctx, $earlier['submission'], $earlier );
		if ( $row ) {
			do_action( 'wpog_consent_given', $item, array( 'proved' => true ) + $ctx, $row );
		}
		return $row;
	}

	/**
	 * The person takes a consent back, or objects to something that needs none.
	 * Adds a row and tells connected services.
	 */
	public static function withdraw( $item, $ctx ) {
		$row = self::insert( $item, 'objection' === $item['kind'] ? 'objected' : 'withdrawn', $ctx, wp_generate_uuid4() );
		if ( $row ) {
			do_action( 'wpog_consent_withdrawn', $item, $ctx, $row );
		}
		return $row;
	}

	/**
	 * The person explicitly lifts an earlier objection. Only this ends it: an
	 * empty box in a later order does not.
	 */
	public static function lift( $item, $ctx ) {
		$submission = wp_generate_uuid4();
		$row        = self::insert( $item, 'lifted', $ctx, $submission );
		if ( $row ) {
			do_action( 'wpog_consent_given', $item, array( 'proved' => self::is_proved( $ctx ), 'submission' => $submission ) + $ctx, $row );
		}
		return $row;
	}

	/** Whether an objection of the person in $ctx to this item is in force. */
	private static function objected( $id, $ctx ) {
		global $wpdb;
		list( $user_id, $email ) = self::person( $ctx );
		$subject = self::subject( $email );
		return ( $subject || $user_id ) && 'objected' === $wpdb->get_var( $wpdb->prepare(
			"SELECT action FROM %i WHERE item = %s AND action IN ('objected','lifted') AND ( ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 ) ) ORDER BY created_at DESC, id DESC LIMIT 1",
			self::table(),
			$id,
			$subject,
			$user_id
		) );
	}

	/** [ user id, e-mail ] a row is about. */
	private static function person( $ctx ) {
		$user_id = isset( $ctx['user_id'] ) ? absint( $ctx['user_id'] ) : get_current_user_id();
		$email   = isset( $ctx['email'] ) ? $ctx['email'] : '';
		if ( ! $email && $user_id ) {
			$user  = get_userdata( $user_id );
			$email = $user ? $user->user_email : '';
		}
		return array( $user_id, $email );
	}

	/** @param array|null $earlier Row whose text and place are repeated instead of the present ones. */
	private static function insert( $item, $action, $ctx, $submission, $earlier = null ) {
		$locale = ! empty( $ctx['locale'] ) ? $ctx['locale'] : WPOG_Languages::current();
		// The addresses belong to the text the person read.
		return WPOG_Languages::in( $locale, function () use ( $item, $action, $ctx, $submission, $earlier, $locale ) {
			return self::write( $item, $action, $ctx, $submission, $earlier, $locale );
		} );
	}

	private static function write( $item, $action, $ctx, $submission, $earlier, $locale ) {
		global $wpdb;
		$label  = WPOG_Consents::localized( $item, 'label', $locale );
		$help   = WPOG_Consents::localized( $item, 'help', $locale );
		// The explanation is part of what the person was told.
		$label .= $help ? "\n" . $help : '';
		$docs   = array();
		foreach ( WPOG_Label::segments( $label ) as $s ) {
			if ( ! empty( $s['target'] ) ) {
				$docs[ $s['target'] ] = apply_filters( 'wpog_document_fingerprint', array( 'url' => $s['href'] ), $s['target'], $locale, isset( $ctx['place'] ) ? $ctx['place'] : array() );
			}
		}
		list( $user_id, $email ) = self::person( $ctx );
		$cut = function ( $v, $n ) {
			return mb_substr( sanitize_text_field( (string) $v ), 0, $n );
		};
		// A record typed in by staff must not carry the device of the person typing.
		$own = empty( $ctx['by_staff'] );
		$ua  = $own && isset( $_SERVER['HTTP_USER_AGENT'] ) ? wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$row = array(
			'submission'   => $submission,
			'item'         => $cut( $item['id'], 64 ),
			'item_version' => (int) $item['version'],
			'kind'         => $item['kind'],
			'purpose'      => $item['purpose'],
			'action'       => $action,
			'text'         => WPOG_Label::text( $label ),
			'documents'    => $docs ? wp_json_encode( $docs ) : '',
			'source'       => $cut( isset( $ctx['source'] ) ? $ctx['source'] : '', 64 ),
			'source_id'    => $cut( isset( $ctx['source_id'] ) ? $ctx['source_id'] : '', 100 ),
			'source_title' => $cut( isset( $ctx['source_title'] ) ? $ctx['source_title'] : '', 255 ),
			'object_id'    => isset( $ctx['object_id'] ) ? absint( $ctx['object_id'] ) : 0,
			'user_id'      => $user_id,
			'subject'      => self::subject( $email ),
			'ip'           => $own ? WPOG_Logger::anonymize_ip( WPOG_Logger::get_client_ip() ) : '',
			'user_agent'   => $cut( $ua, 255 ),
			'page_url'     => mb_substr( esc_url_raw( (string) strtok( isset( $ctx['page_url'] ) ? $ctx['page_url'] : (string) wp_get_referer(), '?' ) ), 0, 500 ),
			'locale'       => $cut( $locale, 20 ),
			'created_at'   => current_time( 'mysql', true ),
		);
		if ( $earlier ) {
			$row = array_merge( $row, array_intersect_key( $earlier, array_flip( array( 'item_version', 'text', 'documents', 'locale' ) ) ) );
		}
		$ok = $wpdb->insert( self::table(), $row );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * @param array $args { item, purpose, action, source, object_id, user_id, subject, from, to, search, before (a row: only rows that come after it in the list), page, per_page }
	 * @return array { rows, total }
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array( self::table() );
		foreach ( array( 'item', 'purpose', 'action', 'source', 'source_id', 'subject', 'submission' ) as $col ) {
			if ( ! empty( $args[ $col ] ) ) {
				$where[]  = "$col = %s";
				$params[] = $args[ $col ];
			}
		}
		foreach ( array( 'object_id', 'user_id' ) as $col ) {
			if ( ! empty( $args[ $col ] ) ) {
				$where[]  = "$col = %d";
				$params[] = $args[ $col ];
			}
		}
		if ( ! empty( $args['before'] ) ) {
			$where[]  = '( created_at < %s OR ( created_at = %s AND id < %d ) )';
			$params[] = $args['before']['created_at'];
			$params[] = $args['before']['created_at'];
			$params[] = $args['before']['id'];
		}
		if ( ! empty( $args['from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = $args['from'] . ' 00:00:00';
		}
		if ( ! empty( $args['to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = $args['to'] . ' 23:59:59';
		}
		if ( ! empty( $args['search'] ) ) {
			if ( is_email( $args['search'] ) ) {
				$where[]  = 'subject = %s';
				$params[] = self::subject( $args['search'] );
			} else {
				$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
				$where[]  = '(text LIKE %s OR source_title LIKE %s OR submission LIKE %s)';
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}
		}
		$where    = implode( ' AND ', $where );
		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 50;
		$offset   = ( max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 ) - 1 ) * $per_page;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- columns and conditions above are literals, each with its placeholders and values.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $where", $params ) );
		// The ids first: sorting whole rows, which hold long texts, takes seconds in a large register.
		$rows  = $total ? $wpdb->get_results( $wpdb->prepare( "SELECT r.* FROM %i r JOIN ( SELECT id FROM %i WHERE $where ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d ) p ON p.id = r.id ORDER BY r.created_at DESC, r.id DESC", array_merge( array( self::table() ), $params, array( $per_page, $offset ) ) ), ARRAY_A ) : array();
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array( 'rows' => $rows ? $rows : array(), 'total' => $total );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
	}

	/** Values that occur in the register, for the filters: { item: [], source: [] }. */
	public static function facets() {
		global $wpdb;
		return array(
			'item'   => $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT item FROM %i ORDER BY item', self::table() ) ),
			'source' => $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source FROM %i ORDER BY source', self::table() ) ),
		);
	}

	/** Rows about one shop order, oldest first. */
	public static function for_order( $order_id ) {
		global $wpdb;
		// Other sources use object_id for their own things, so the source matters.
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE object_id = %d AND source LIKE %s ORDER BY created_at ASC, id ASC',
			self::table(),
			$order_id,
			$wpdb->esc_like( 'woocommerce_' ) . '%'
		), ARRAY_A );
	}

	/** The rows about a person, newest first, matched by account and e-mail, a thousand per page. */
	public static function for_subject( $email, $user_id = 0, $page = 1 ) {
		global $wpdb;
		$subject = self::subject( $email );
		if ( ! $subject && ! $user_id ) {
			return array();
		}
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 ) ORDER BY created_at DESC, id DESC LIMIT 1000 OFFSET %d",
			self::table(),
			$subject,
			$user_id,
			1000 * ( max( 1, (int) $page ) - 1 )
		), ARRAY_A );
	}

	/**
	 * What holds now per item for a person: { item: row }. An objection stays in
	 * force until it is lifted, so a box left empty later does not hide it. A
	 * tick that was never confirmed changes nothing.
	 */
	public static function state( $email, $user_id = 0 ) {
		$state = array();
		$shown = array();
		foreach ( self::for_subject( $email, $user_id ) as $row ) {
			$id = $row['item'];
			if ( isset( $state[ $id ] ) || in_array( $row['action'], array( 'refused', 'unconfirmed' ), true ) ) {
				continue;
			}
			if ( 'objection' === $row['kind'] && 'shown' === $row['action'] ) {
				$shown += array( $id => $row );
			} else {
				$state[ $id ] = $row;
			}
		}
		return $state + $shown;
	}

	/** Remove what identifies the device, keep the proof itself. */
	public static function anonymize( $email, $user_id = 0 ) {
		global $wpdb;
		$subject = self::subject( $email );
		if ( ! $subject && ! $user_id ) {
			return 0;
		}
		$who = array( self::table(), $subject, $user_id );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- $who holds the three values.
		$n   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 )", $who ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET ip = '', user_agent = '', user_id = 0 WHERE ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 )", $who ) );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		return $n;
	}

	public static function purge_old() {
		global $wpdb;
		$days = (int) WPOG_Settings::get( 'general', 'records_retention_days' );
		if ( $days > 0 ) {
			$limit = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			// In pieces, so that forms can go on writing while a long register is shortened.
			do {
				$gone = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 5000', self::table(), $limit ) );
			} while ( 5000 === $gone );
		}
	}
}
