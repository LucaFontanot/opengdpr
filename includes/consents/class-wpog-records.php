<?php
/**
 * Proof of every consent, notice and declaration collected outside the cookie
 * banner. One row per item. Rows are never edited: a withdrawal is a new row.
 * Rows of version 1 are copied in later, so the order is that of created_at;
 * the id only decides between rows of the same second.
 *
 * A form can be accepted days after it was sent. Then created_at is the day of
 * the recording and given_at the moment of the person, which decides what holds
 * now and when the row is old. given_at is empty in all the other rows.
 *
 * The subject is stored as a keyed hash of the e-mail address, so a person's
 * records can be found when they ask for them, without keeping the address.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the register is a table of its own, and a proof must be read as it is stored.

class WPOG_Records {

	/** After this many seconds a record counts as late: what the person did meanwhile is not known. */
	const LATE = 60;

	/** @var bool[] Sites whose table has the column given_at. */
	private static $dated = array();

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
			given_at datetime NULL,
			PRIMARY KEY  (id),
			KEY submission (submission),
			KEY item (item),
			KEY source (source),
			KEY object_id (object_id),
			KEY user_id (user_id),
			KEY subject (subject),
			KEY action (action),
			KEY created_at (created_at),
			KEY given_at (given_at)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	/**
	 * Whether the column given_at is there. While the table of a large site is
	 * being changed other visitors go on sending forms, and a query that fails
	 * would make somebody who left look like somebody who never came.
	 */
	private static function dated() {
		global $wpdb;
		$site = get_current_blog_id();
		if ( empty( self::$dated[ $site ] ) ) {
			self::$dated[ $site ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', self::table(), 'given_at' ) );
		}
		return self::$dated[ $site ];
	}

	/** SQL for the moment of the person. */
	private static function moment() {
		return self::dated() ? 'COALESCE( given_at, created_at )' : 'created_at';
	}

	/** SQL for the order, newest first. In the same second a late row gives way to one written at once. */
	private static function newest() {
		return self::dated() ? 'COALESCE( given_at, created_at ) DESC, ( given_at IS NOT NULL ) ASC, id DESC' : 'created_at DESC, id DESC';
	}

	/** When the person gave the answer of a row, in UTC. */
	public static function when( $row ) {
		return ! empty( $row['given_at'] ) ? $row['given_at'] : $row['created_at'];
	}

	/** The moment in $ctx, if it is one and is past; otherwise ''. */
	private static function given_at( $ctx ) {
		$at = isset( $ctx['given_at'] ) && is_string( $ctx['given_at'] ) ? str_replace( 'T', ' ', rtrim( $ctx['given_at'], 'Z' ) ) : '';
		$at = preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $at ) ? strtotime( $at . ' UTC' ) : false;
		return $at > 0 && $at < time() ? gmdate( 'Y-m-d H:i:s', $at ) : '';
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
	 * @param array   $ctx    { source, source_id, source_title, object_id, user_id, email, page_url, locale,
	 *                        by_staff: bool, the request is not the person's,
	 *                        given_at: 'Y-m-d H:i:s' in UTC, when the person sent the form, if it is recorded
	 *                        later. A date that is not past counts as now,
	 *                        submission: UUID of the submission. An item stored already under it is not stored again,
	 *                        proved: false if the request cannot prove who is writing }
	 * @return string Submission id.
	 */
	public static function log( $items, $values, $ctx ) {
		$answers = array();
		foreach ( $items as $item ) {
			$item = WPOG_Consents::as_seen( $item, $values );
			if ( $item ) {
				$answers[] = array( $item, ! empty( $values[ $item['id'] ] ), null );
			}
		}
		return self::store( $answers, $ctx );
	}

	/**
	 * What log() would write, to be kept with a form that may be accepted later:
	 * by then the boxes, the documents and their addresses can be others.
	 *
	 * @return array[] Plain values, one per item. Nothing in them names the person.
	 */
	public static function snapshot( $items, $values, $ctx = array() ) {
		$out = array();
		foreach ( $items as $item ) {
			$item = WPOG_Consents::as_seen( $item, $values );
			if ( ! $item ) {
				continue;
			}
			$locale = isset( $item['locale'] ) ? $item['locale'] : ( ! empty( $ctx['locale'] ) ? $ctx['locale'] : WPOG_Languages::current() );
			$out[]  = array(
				'id'      => $item['id'],
				'kind'    => $item['kind'],
				'purpose' => $item['purpose'],
				'display' => $item['display'],
				'ticked'  => ! empty( $values[ $item['id'] ] ),
				'connect' => $item['connect'],
			) + WPOG_Languages::in( $locale, function () use ( $item, $locale, $ctx ) {
				return self::seen( $item, $locale, $ctx );
			} );
		}
		return $out;
	}

	/**
	 * Record a snapshot. $ctx as for log(). With the same submission it can be
	 * called again: only what is missing is written.
	 *
	 * @return string Submission id, or '' if a part could not be recorded. The other parts are.
	 */
	public static function log_snapshot( $snapshot, $ctx ) {
		$answers = array();
		$lost    = ! is_array( $snapshot );
		foreach ( is_array( $snapshot ) ? $snapshot : array() as $s ) {
			if ( ! is_array( $s ) || empty( $s['id'] ) || ! isset( $s['kind'], $s['purpose'], $s['display'], $s['ticked'], $s['item_version'], $s['text'], $s['documents'], $s['locale'] ) || ! in_array( $s['kind'], WPOG_Consents::KINDS, true ) ) {
				$lost = true;
				continue;
			}
			// Only lists that were there then and still are: of the others nobody was told, or the owner took them away.
			$now     = WPOG_Consents::get( $s['id'] );
			$connect = array();
			foreach ( $now && $now['kind'] === $s['kind'] && ! empty( $s['connect'] ) && is_array( $s['connect'] ) ? $now['connect'] : array() as $c ) {
				if ( in_array( $c, $s['connect'], false ) ) { // phpcs:ignore WordPress.PHP.StrictInArray -- the order of the keys does not matter.
					$connect[] = $c;
				}
			}
			$item            = WPOG_Consents::sanitize( array( 'connect' => $connect, 'label' => array( $s['locale'] => $s['text'] ) ) + $s );
			$item['version'] = (int) $s['item_version'];
			$item['locale']  = $s['locale'];
			$answers[]       = array( $item, (bool) $s['ticked'], $s );
		}
		$submission = self::store( $answers, $ctx, $lost );
		return $lost ? '' : $submission;
	}

	/**
	 * Tell the listeners. One that fails must not cost the person the proofs that
	 * are still to be written, nor the form that was sent.
	 */
	private static function tell( $event, $item, $ctx, $row ) {
		try {
			/** 'given' fires once per accepted item; newsletter connections listen here. */
			do_action( "wpog_consent_$event", $item, $ctx, $row );
		} catch ( \Throwable $e ) {
			error_log( "[OpenGDPR] wpog_consent_$event: " . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- otherwise nobody would know.
		}
	}

	/**
	 * @param array[] $answers { 0: item, 1: ticked, 2: texts that were shown, or null for those of the item }.
	 * @param bool    $lost    Becomes true if a row could not be written.
	 */
	private static function store( $answers, $ctx, &$lost = false ) {
		global $wpdb;
		$submission = isset( $ctx['submission'] ) && is_string( $ctx['submission'] ) && wp_is_uuid( $ctx['submission'] ) ? $ctx['submission'] : '';
		$stored     = $submission ? $wpdb->get_col( $wpdb->prepare( 'SELECT item FROM %i WHERE submission = %s', self::table(), $submission ) ) : array();
		$submission      = $submission ? $submission : wp_generate_uuid4();
		$given           = self::given_at( $ctx );
		$late            = $given && strtotime( $given . ' UTC' ) < time() - self::LATE;
		$ctx['given_at'] = $given;
		// Whoever is logged in when a form is accepted later is not the person who sent it.
		$ctx['proved'] = ! $late && ( ! isset( $ctx['proved'] ) || $ctx['proved'] ) && self::is_proved( $ctx );
		// Lets newsletter connections tell one form with many lists from many forms.
		$ctx['submission'] = $submission;
		// A request to stop, made after this form, found nothing to withdraw then.
		$asked = $given ? WPOG_Requests::stops_after( $ctx, $given ) : array();
		foreach ( $answers as list( $item, $ticked, $seen ) ) {
			if ( in_array( (string) $item['id'], $stored, true ) ) {
				continue;
			}
			$item['connect'] = is_array( $item['connect'] ) ? $item['connect'] : array();
			$objection       = 'objection' === $item['kind'];
			// What the person decided after this form is in force already: the row is only history.
			$passed = $given && self::decided_after( $item['id'], $ctx, $given );
			if ( 'text' === $item['display'] ) {
				$action = 'shown';
			} elseif ( $objection ) {
				$action = $ticked ? 'objected' : 'shown';
			} else {
				$action = $ticked ? 'given' : 'refused';
				if ( $ticked && ! $ctx['proved'] && self::must_confirm( $item, $ctx, $passed || $asked ) ) {
					$action = 'unconfirmed';
				}
			}
			if ( ! $passed && 'given' === $action && 'consent' === $item['kind'] && isset( $asked['all'] ) ) {
				// The person took back every consent: this one too, on that day. Written first, because
				// a consent without its withdrawal would count as present.
				$back = self::insert( $item, 'withdrawn', array(
					'source'       => 'privacy_request',
					'source_id'    => $asked['all']['reference'],
					'source_title' => '',
					'object_id'    => 0,
					'page_url'     => '',
					'by_staff'     => true,
				) + $ctx, wp_generate_uuid4(), $seen, $asked['all']['received_at'] );
				if ( ! $back ) {
					$lost = true;
					continue;
				}
			}
			$row = self::insert( $item, $action, isset( $item['locale'] ) ? array_merge( $ctx, array( 'locale' => $item['locale'] ) ) : $ctx, $submission, $seen, $given );
			$lost = $lost || ! $row;
			if ( ! $row || $passed ) {
				continue;
			}
			// Later answers may have been deleted with the retention period: nobody is added on such an old word.
			$stop = $asked || ( $given && self::is_old( $given ) );
			if ( 'objected' === $action ) {
				self::tell( 'withdrawn', $item, $ctx, $row );
			} elseif ( ! $stop && ( 'given' === $action || ( $objection && ! $ticked && ! self::objected( $item['id'], $ctx ) ) ) ) {
				self::tell( 'given', $item, $ctx, $row );
			} elseif ( ! $stop && 'unconfirmed' === $action ) {
				/** Newsletter connections may only ask the address by e-mail here, not add it. */
				self::tell( 'unconfirmed', $item, $ctx, $row );
			}
		}
		return $submission;
	}

	/** Whether the person in $ctx decided about this item after a moment. An empty box decides nothing. */
	private static function decided_after( $id, $ctx, $moment ) {
		global $wpdb;
		list( $user_id, $email ) = self::person( $ctx );
		$subject = self::subject( $email );
		if ( ! $subject && ! $user_id ) {
			return false;
		}
		$when = self::moment();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $when is a literal.
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM %i WHERE item = %s AND action NOT IN ('refused','shown') AND ( $when > %s OR ( $when = %s AND action IN ('withdrawn','objected') ) ) AND ( ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 ) ) LIMIT 1",
			self::table(),
			$id,
			$moment,
			$moment,
			$subject,
			$user_id
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/** Moment before which proofs are deleted, or ''. */
	private static function limit() {
		$days = (int) WPOG_Settings::get( 'general', 'records_retention_days' );
		return $days > 0 ? gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '';
	}

	private static function is_old( $moment ) {
		$limit = self::limit();
		return $limit && $moment < $limit;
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
	 *
	 * @param bool $passed The person decided again later, so the lists as they are now say nothing about that day.
	 */
	private static function must_confirm( $item, $ctx, $passed = false ) {
		if ( 'consent' !== $item['kind'] || ( 'marketing' !== $item['purpose'] && ! $item['connect'] ) ) {
			return false;
		}
		$email = self::person( $ctx )[1];
		$state = $email ? self::state( $email, 0, $ctx['given_at'] ) : array();
		$known = isset( $state[ $item['id'] ] ) && in_array( $state[ $item['id'] ]['action'], array( 'withdrawn', 'objected' ), true );
		if ( $passed ) {
			return $known;
		}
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
			self::tell( 'given', $item, array( 'proved' => true ) + $ctx, $row );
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
			self::tell( 'withdrawn', $item, $ctx, $row );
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
			self::tell( 'given', $item, array( 'proved' => self::is_proved( $ctx ), 'submission' => $submission ) + $ctx, $row );
		}
		return $row;
	}

	/** Whether an objection of the person in $ctx to this item is in force. */
	private static function objected( $id, $ctx ) {
		global $wpdb;
		list( $user_id, $email ) = self::person( $ctx );
		$subject = self::subject( $email );
		$newest  = self::newest();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $newest is a literal.
		return ( $subject || $user_id ) && 'objected' === $wpdb->get_var( $wpdb->prepare(
			"SELECT action FROM %i WHERE item = %s AND action IN ('objected','lifted') AND ( ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 ) ) ORDER BY $newest LIMIT 1",
			self::table(),
			$id,
			$subject,
			$user_id
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/** [ user id, e-mail ] a row is about. */
	public static function person( $ctx ) {
		$user_id = isset( $ctx['user_id'] ) ? absint( $ctx['user_id'] ) : get_current_user_id();
		$email   = isset( $ctx['email'] ) ? $ctx['email'] : '';
		if ( ! $email && $user_id ) {
			$user  = get_userdata( $user_id );
			$email = $user ? $user->user_email : '';
		}
		return array( $user_id, $email );
	}

	/** @param array|null $earlier Row whose text and place are repeated instead of the present ones. */
	private static function insert( $item, $action, $ctx, $submission, $earlier = null, $given_at = '' ) {
		$locale = ! empty( $ctx['locale'] ) ? $ctx['locale'] : WPOG_Languages::current();
		// The addresses belong to the text the person read.
		return WPOG_Languages::in( $locale, function () use ( $item, $action, $ctx, $submission, $earlier, $locale, $given_at ) {
			return self::write( $item, $action, $ctx, $submission, $earlier, $locale, $given_at );
		} );
	}

	/** What a person sees of an item in a language, as the columns of a row. Call it inside WPOG_Languages::in(). */
	private static function seen( $item, $locale, $ctx ) {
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
		return array(
			'item_version' => (int) $item['version'],
			'text'         => WPOG_Label::text( $label ),
			'documents'    => $docs ? wp_json_encode( $docs ) : '',
			'locale'       => mb_substr( sanitize_text_field( $locale ), 0, 20 ),
		);
	}

	private static function write( $item, $action, $ctx, $submission, $earlier, $locale, $given_at ) {
		global $wpdb;
		$seen = $earlier ? array_intersect_key( $earlier, array_flip( array( 'item_version', 'text', 'documents', 'locale' ) ) ) : self::seen( $item, $locale, $ctx );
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
			'item_version' => (int) $seen['item_version'],
			'kind'         => $item['kind'],
			'purpose'      => $item['purpose'],
			'action'       => $action,
			'text'         => $seen['text'],
			'documents'    => $seen['documents'],
			'source'       => $cut( isset( $ctx['source'] ) ? $ctx['source'] : '', 64 ),
			'source_id'    => $cut( isset( $ctx['source_id'] ) ? $ctx['source_id'] : '', 100 ),
			'source_title' => $cut( isset( $ctx['source_title'] ) ? $ctx['source_title'] : '', 255 ),
			'object_id'    => isset( $ctx['object_id'] ) ? absint( $ctx['object_id'] ) : 0,
			'user_id'      => $user_id,
			'subject'      => self::subject( $email ),
			'ip'           => $own ? WPOG_Logger::anonymize_ip( WPOG_Logger::get_client_ip() ) : '',
			'user_agent'   => $cut( $ua, 255 ),
			'page_url'     => mb_substr( esc_url_raw( (string) strtok( isset( $ctx['page_url'] ) ? $ctx['page_url'] : (string) wp_get_referer(), '?' ) ), 0, 500 ),
			'locale'       => $seen['locale'],
			'created_at'   => current_time( 'mysql', true ),
		);
		// Only log() sets it: a withdrawal, a lifting and a confirmation happen when they are written.
		if ( $given_at ) {
			$row[ self::dated() ? 'given_at' : 'created_at' ] = $given_at;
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
		$newest = self::newest();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $newest is a literal.
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM %i WHERE ( subject = %s AND subject <> '' ) OR ( user_id = %d AND user_id > 0 ) ORDER BY $newest LIMIT 1000 OFFSET %d",
			self::table(),
			$subject,
			$user_id,
			1000 * ( max( 1, (int) $page ) - 1 )
		), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * What holds now per item for a person: { item: row }. An objection stays in
	 * force until it is lifted, so a box left empty later does not hide it. A
	 * tick that was never confirmed changes nothing.
	 *
	 * @param string $until What held at this moment (UTC) instead.
	 */
	public static function state( $email, $user_id = 0, $until = '' ) {
		$state = array();
		$shown = array();
		foreach ( self::for_subject( $email, $user_id ) as $row ) {
			$id = $row['item'];
			if ( isset( $state[ $id ] ) || ( $until && self::when( $row ) > $until ) || in_array( $row['action'], array( 'refused', 'unconfirmed' ), true ) ) {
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
		$limit = self::limit();
		if ( ! $limit ) {
			return;
		}
		// A late row is as old as the answer in it: it must not outlive the withdrawal that came after it.
		foreach ( self::dated() ? array( 'given_at', 'created_at' ) : array( 'created_at' ) as $column ) {
			// In pieces, so that forms can go on writing while a long register is shortened.
			do {
				$gone = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i < %s LIMIT 5000', self::table(), $column, $limit ) );
			} while ( 5000 === $gone );
		}
	}
}
