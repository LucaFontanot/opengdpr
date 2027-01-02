<?php
/**
 * How many times the notice was shown, per day.
 *
 * Only numbers: no address, no identifier, no page, and nothing is read from or
 * written to the device. What people chose comes from the register of choices.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table, and counters that must be exact.

class Liberonda_Privacy_Notice_Stats {

	/** 'visit' is a notice on the first page of a visit, 'page' one on a following page. */
	const EVENTS = array( 'visit', 'page' );

	/** With fewer notices a percentage says nothing. */
	const ENOUGH = 20;

	const KEEP_DAYS = 400;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'liberonda_privacy_notice_stats';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			day date NOT NULL,
			event varchar(10) NOT NULL,
			n int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day,event)
		) {$wpdb->get_charset_collate()};" );
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'liberonda_privacy_public_config', array( __CLASS__, 'config' ), 10, 2 );
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'purge_old' ) );
	}

	public static function config( $config, $preview = false ) {
		if ( ! $preview && Liberonda_Privacy_Settings::get( 'general', 'count_notices' ) ) {
			$config['count'] = rest_url( Liberonda_Privacy_REST::NS . '/seen' );
		}
		return $config;
	}

	public static function routes() {
		// Public: the notice counts anonymous visitors. One of the known words, limited; answers nothing.
		Liberonda_Privacy_REST::open( 'POST', '/seen', array( __CLASS__, 'seen' ) );
		Liberonda_Privacy_REST::admin( 'GET', '/notice-stats', array( __CLASS__, 'summary' ) );
	}

	public static function seen( WP_REST_Request $r ) {
		$event = trim( (string) $r->get_body() );
		if ( in_array( $event, self::EVENTS, true ) && Liberonda_Privacy_Settings::get( 'general', 'count_notices' ) && Liberonda_Privacy_REST::throttle( 'seen', 200 ) ) {
			self::add( $event );
		}
		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	public static function add( $event ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( day, event, n ) VALUES ( %s, %s, 1 ) ON DUPLICATE KEY UPDATE n = n + 1', self::table(), current_time( 'Y-m-d' ), $event ) );
	}

	public static function purge_old() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), current_datetime()->modify( '-' . self::KEEP_DAYS . ' days' )->format( 'Y-m-d' ) ) );
	}

	/**
	 * The last thirty days. Only the first choice of each person counts as an
	 * answer to a notice, and only since the counting began.
	 *
	 * @return array { on, shown, visits, first (day), answers: { accept, refuse, close, custom }, enough }
	 */
	public static function summary() {
		global $wpdb;
		$from = current_datetime()->modify( '-29 days' )->format( 'Y-m-d' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT event, SUM(n) AS n, MIN(day) AS first FROM %i WHERE day >= %s GROUP BY event', self::table(), $from ), OBJECT_K );
		$n    = array( 'visit' => 0, 'page' => 0 );
		foreach ( (array) $rows as $event => $row ) {
			$n[ $event ] = (int) $row->n;
		}
		$first   = $rows ? min( wp_list_pluck( $rows, 'first' ) ) : '';
		$answers = array( 'accept' => 0, 'refuse' => 0, 'close' => 0, 'custom' => 0 );
		if ( $first ) {
			$log = Liberonda_Privacy_Logger::table_name();
			// Choices made on other sites of the owner have no notice counted here.
			$chosen = $wpdb->get_results( $wpdb->prepare( "SELECT l.action, l.method, COUNT(*) AS n FROM %i l WHERE l.consent_date >= %s AND l.site = '' AND NOT EXISTS ( SELECT 1 FROM %i e WHERE e.consent_id = l.consent_id AND e.id < l.id ) GROUP BY l.action, l.method", $log, $first . ' 00:00:00', $log ) );
			foreach ( (array) $chosen as $c ) {
				$key              = 'close' === $c->method ? 'close' : ( 'accept_all' === $c->action ? 'accept' : ( 'reject_all' === $c->action ? 'refuse' : 'custom' ) );
				$answers[ $key ] += (int) $c->n;
			}
		}
		return array(
			'on'      => (bool) Liberonda_Privacy_Settings::get( 'general', 'count_notices' ),
			'log'     => (bool) Liberonda_Privacy_Settings::get( 'general', 'log_enabled' ),
			'shown'   => $n['visit'] + $n['page'],
			'visits'  => $n['visit'],
			'first'   => $first,
			'answers' => $answers,
			'enough'  => $n['visit'] >= self::ENOUGH,
		);
	}
}
