<?php
/**
 * Our checks in the Site Health of WordPress, and a report for support.
 *
 * The report has versions, states and numbers. It has no address of a person,
 * no key and nothing about visitors.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Site_Health {

	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
		add_filter( 'debug_information', array( __CLASS__, 'section' ) );
		add_action( 'rest_api_init', function () {
			Liberonda_Privacy_REST::admin( 'GET', '/report', function () {
				return array( 'text' => Liberonda_Privacy_Site_Health::text() );
			} );
		} );
	}

	public static function tests( $tests ) {
		$tests['direct']['liberonda-privacy'] = array( 'label' => 'Liberonda Privacy', 'test' => array( __CLASS__, 'summary' ) );
		return $tests;
	}

	/** Essential failures only: Site Health is not the place for the whole list. */
	public static function summary() {
		$items = Liberonda_Privacy_Checks::run()['items'];
		$bad   = array_filter( $items, function ( $i ) {
			return 'fail' === $i['status'] && ( in_array( $i['id'], Liberonda_Privacy_Checks::ESSENTIAL, true ) || in_array( $i['area'], array( 'banner', 'services', 'site' ), true ) );
		} );
		$text  = '';
		foreach ( $bad as $i ) {
			$text .= '<li><strong>' . esc_html( $i['title'] ) . '.</strong> ' . esc_html( $i['why'] ) . '</li>';
		}
		return array(
			'label'       => $bad ? __( 'Cookies and privacy need your attention', 'liberonda-privacy' ) : __( 'The basic checks on cookies and privacy found nothing wrong', 'liberonda-privacy' ),
			'status'      => $bad ? 'critical' : 'good',
			'badge'       => array( 'label' => __( 'Privacy', 'liberonda-privacy' ), 'color' => 'blue' ),
			'description' => $text ? '<ul>' . $text . '</ul>' : '<p>' . esc_html__( 'No automatic check sees everything: the overview of Liberonda Privacy also lists what only you can control.', 'liberonda-privacy' ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'admin.php?page=liberonda-privacy' ) ) . '">' . esc_html__( 'Open the overview of Liberonda Privacy', 'liberonda-privacy' ) . '</a></p>',
			'test'        => 'liberonda-privacy',
		);
	}

	public static function section( $info ) {
		$fields = array();
		foreach ( self::facts() as $key => $f ) {
			$fields[ $key ] = array( 'label' => $f[0], 'value' => $f[1], 'debug' => $f[1], 'private' => ! empty( $f[2] ) );
		}
		$info['liberonda-privacy'] = array( 'label' => 'Liberonda Privacy', 'fields' => $fields );
		return $info;
	}

	/** The same as text, without the private rows. In English, for whoever helps. */
	public static function text() {
		global $wp_version;
		$lines = array( 'Liberonda Privacy', 'WordPress: ' . $wp_version, 'PHP: ' . PHP_VERSION, 'Theme: ' . wp_get_theme()->get( 'Name' ) );
		foreach ( self::facts() as $key => $f ) {
			if ( empty( $f[2] ) ) {
				$lines[] = $key . ': ' . $f[1];
			}
		}
		$known = function_exists( 'get_plugins' ) ? get_plugins() : array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$lines[] = 'plugin: ' . ( isset( $known[ $file ] ) ? $known[ $file ]['Name'] . ' ' . $known[ $file ]['Version'] : $file );
		}
		return implode( "\n", $lines );
	}

	/** Tables that should exist and do not. */
	public static function missing_tables() {
		global $wpdb;
		$missing = array();
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asks about the table itself.
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}

	private static function tables() {
		return array_map( function ( $class ) {
			return is_callable( array( $class, 'table_name' ) ) ? $class::table_name() : $class::table();
		}, Liberonda_Privacy_Core::TABLE_OWNERS );
	}

	/** { key: { label, value, private } } */
	private static function facts() {
		global $wpdb;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$when = function ( $time ) {
			return $time ? gmdate( 'Y-m-d H:i', $time ) . ' UTC' : '-';
		};
		$g     = Liberonda_Privacy_Settings::get( 'general' );
		$on    = array();
		foreach ( $g as $key => $value ) {
			// Pages, addresses and lists say something about the site, the switches do not.
			if ( in_array( Liberonda_Privacy_Schema::groups()['general'][ $key ][0], array( 'bool', 'int', 'version' ), true ) ) {
				$on[] = $key . '=' . ( is_bool( $value ) ? (int) $value : $value );
			}
		}
		$rows = array();
		foreach ( self::tables() as $table ) {
			$quiet  = $wpdb->suppress_errors();
			$n      = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables.
			$wpdb->suppress_errors( $quiet );
			$rows[] = substr( $table, strlen( $wpdb->prefix ) ) . '=' . ( null === $n ? 'MISSING' : $n );
		}
		$last   = Liberonda_Privacy_Caches::last();
		$caches = array();
		foreach ( Liberonda_Privacy_Caches::active() as $key => $name ) {
			$caches[] = $name . ( ! empty( $last['caches'][ $key ]['error'] ) ? ' (' . $last['caches'][ $key ]['error'] . ')' : '' );
		}
		$visit  = Liberonda_Privacy_First_Visit::result();
		$weekly = Liberonda_Privacy_Scan_Weekly::state();
		$checks = array();
		foreach ( Liberonda_Privacy_Checks::run()['items'] as $i ) {
			if ( in_array( $i['status'], array( 'fail', 'warn' ), true ) ) {
				$checks[] = $i['id'] . '=' . $i['status'];
			}
		}
		$lost = 0;
		foreach ( Liberonda_Privacy_Consent::lost() as $day ) {
			$lost += ( isset( $day['origin'] ) ? $day['origin'] : 0 ) + ( isset( $day['limit'] ) ? $day['limit'] : 0 );
		}
		$scan = Liberonda_Privacy_Settings::get( 'setup', 'last_scan' );
		return array(
			'version'     => array( __( 'Version', 'liberonda-privacy' ), LIBERONDA_PRIVACY_VERSION . ', data ' . get_option( 'liberonda_privacy_db_version' ) ),
			'settings'    => array( __( 'Settings', 'liberonda-privacy' ), implode( ', ', $on ) ),
			'services'    => array( __( 'Services in use', 'liberonda-privacy' ), implode( ', ', array_keys( Liberonda_Privacy_Services::active() ) ) ),
			'languages'   => array( __( 'Languages', 'liberonda-privacy' ), implode( ', ', Liberonda_Privacy_Languages::locales() ) ),
			'forms'       => array( __( 'Integrations', 'liberonda-privacy' ), implode( ', ', wp_list_pluck( wp_list_filter( Liberonda_Privacy_Integrations::describe(), array( 'available' => true ) ), 'key' ) ) ),
			'tables'      => array( __( 'Tables and rows', 'liberonda-privacy' ), implode( ', ', $rows ) ),
			'daily'       => array( __( 'Next daily maintenance', 'liberonda-privacy' ), $when( wp_next_scheduled( 'liberonda_privacy_daily_event' ) ) ),
			'scan'        => array( __( 'Last scan', 'liberonda-privacy' ), $when( $scan ? strtotime( $scan ) : 0 ) ),
			'scan_weekly' => array( __( 'Last weekly scan', 'liberonda-privacy' ), $when( $weekly['at'] ) . ', ' . $weekly['read'] . ' pages read, ' . count( $weekly['left'] ) . ' left' ),
			'first_visit' => array( __( 'Trial of a first visit', 'liberonda-privacy' ), $visit['state'] . ( $visit['blind'] ? ', the server cannot open its own pages' : '' ) ),
			'caches'      => array( __( 'Page caches', 'liberonda-privacy' ), $caches ? implode( ', ', $caches ) : '-' ),
			'refused'     => array( __( 'Cookie choices refused in 30 days', 'liberonda-privacy' ), (string) $lost ),
			'checks'      => array( __( 'Checks to look at', 'liberonda-privacy' ), $checks ? implode( ', ', $checks ) : '-' ),
			'site'        => array( __( 'Address', 'liberonda-privacy' ), home_url( '/' ), true ),
		);
	}
}
