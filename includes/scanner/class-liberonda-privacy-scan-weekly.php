<?php
/**
 * Reads the main pages once a week and writes to the owner only about news.
 *
 * The server alone does it, a few pages at a time, so it sees less than a scan
 * started by a person: what it does not meet proves nothing and is left alone.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Scan_Weekly {

	/** { at, left: addresses, read, since: last row known before, services: in use before, told: services met by visitors } */
	const STATE = 'liberonda_privacy_scan_weekly';
	const STEP  = 'liberonda_privacy_scan_step';

	const PAGES = 10;

	public static function init() {
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'maybe_start' ) );
		add_action( self::STEP, array( __CLASS__, 'step' ) );
		add_action( 'liberonda_privacy_deactivated', array( __CLASS__, 'stop' ) );
	}

	public static function stop() {
		wp_clear_scheduled_hook( self::STEP );
	}

	public static function state() {
		$s = get_option( self::STATE );
		return array_merge( array( 'at' => 0, 'left' => array(), 'read' => 0, 'since' => 0, 'services' => array(), 'told' => null ), is_array( $s ) ? $s : array() );
	}

	/** Only after a scan by a person: before that everything would be news. */
	public static function maybe_start() {
		$state = self::state();
		if ( ! Liberonda_Privacy_Settings::get( 'general', 'scan_weekly' ) || ! Liberonda_Privacy_Settings::get( 'setup', 'last_scan' ) || $state['at'] > time() - WEEK_IN_SECONDS + HOUR_IN_SECONDS ) {
			return;
		}
		global $wpdb;
		update_option( self::STATE, array(
			'at'       => time(),
			'left'     => Liberonda_Privacy_Scan_Plan::build( 'quick' )['urls'],
			'read'     => 0,
			'since'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Liberonda_Privacy_Scanner::table() ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			'services' => array_keys( Liberonda_Privacy_Services::active() ),
			'told'     => $state['told'],
		), false );
		self::next();
	}

	private static function next() {
		if ( ! wp_next_scheduled( self::STEP ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::STEP );
		}
	}

	public static function step() {
		if ( ! Liberonda_Privacy_Lock::get( 'scan', 0 ) ) {
			self::next();
			return;
		}
		$state = self::state();
		$until = time() + 40;
		for ( $i = 0; $i < self::PAGES && $state['left'] && time() < $until; $i++ ) {
			$result         = Liberonda_Privacy_Scanner::scan_url( array_shift( $state['left'] ) );
			$state['read'] += ! is_wp_error( $result ) && $result['read'] ? 1 : 0;
			// A page that stops the server must not be read again and again.
			update_option( self::STATE, $state, false );
		}
		if ( $state['left'] ) {
			self::next();
		} elseif ( $state['at'] && null !== $state['since'] ) {
			$news           = $state['read'] ? self::news( $state ) : array();
			$state['told']  = self::met_by_visitors();
			$state['since'] = null;
			update_option( self::STATE, $state, false );
			if ( $news ) {
				self::tell( $news );
			}
		}
		Liberonda_Privacy_Lock::release( 'scan' );
	}

	/** Services that a public page loaded by itself. */
	private static function met_by_visitors() {
		return array_keys( wp_list_filter( Liberonda_Privacy_Services::active(), array( 'source' => 'page' ) ) );
	}

	/** Lines about what was not there before: services now in use, hosts and cookies nobody knows. */
	private static function news( $state ) {
		global $wpdb;
		$slugs = array_diff( array_keys( Liberonda_Privacy_Services::active() ), $state['services'] );
		if ( is_array( $state['told'] ) ) {
			$slugs = array_unique( array_merge( $slugs, array_diff( self::met_by_visitors(), $state['told'] ) ) );
		}
		$lines = array();
		foreach ( $slugs as $slug ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			/* translators: %s: name of a service */
			$lines[] = sprintf( Liberonda_Privacy_Services::needs_consent( $slug ) ? __( '%s: added to your services, it waits for permission.', 'liberonda-privacy' ) : __( '%s: added to your services.', 'liberonda-privacy' ), $s['name'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT type, value, pages FROM %i WHERE id > %d AND status = 'new' ORDER BY id LIMIT 50", Liberonda_Privacy_Scanner::table(), $state['since'] ) );
		foreach ( (array) $rows as $row ) {
			$page = (array) json_decode( (string) $row->pages, true );
			$path = $page ? (string) wp_parse_url( $page[0], PHP_URL_PATH ) : '/';
			$lines[] = sprintf(
				isset( Liberonda_Privacy_Scanner::STORED[ $row->type ] )
					/* translators: 1: name of a cookie, 2: path of a page */
					? __( 'Cookie %1$s on %2$s: we do not know what it is for.', 'liberonda-privacy' )
					/* translators: 1: host, 2: path of a page */
					: __( 'Address %1$s on %2$s: we do not know what it is for.', 'liberonda-privacy' ),
				$row->value,
				$path
			);
		}
		return $lines;
	}

	private static function tell( $lines ) {
		$locale = Liberonda_Privacy_Languages::owner();
		Liberonda_Privacy_Languages::in( $locale, function () use ( $lines, $locale ) {
			Liberonda_Privacy_Request_Mail::send(
				Liberonda_Privacy_Request_Mail::inbox(),
				/* translators: %s: name of the site */
				sprintf( __( 'Something new on %s', 'liberonda-privacy' ), Liberonda_Privacy_Settings::site_name() ),
				array(
					array( 'text', __( 'The weekly look at your pages found something that was not there before:', 'liberonda-privacy' ) ),
					array( 'list', $lines ),
					array( 'text', __( 'If you added it, check that the description is right. If you did not, find out which plugin or page brought it.', 'liberonda-privacy' ) ),
					array( 'button', __( 'Look at the list', 'liberonda-privacy' ), admin_url( 'admin.php?page=liberonda-privacy-services#scan' ) ),
					array( 'small', __( 'You are told about each item once. You can switch these messages off in the settings of Liberonda Privacy.', 'liberonda-privacy' ) ),
				),
				$locale
			);
		} );
	}
}
