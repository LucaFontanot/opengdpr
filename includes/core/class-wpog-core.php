<?php
/**
 * Boots the modules, installs the tables and schedules maintenance.
 *
 * A module is a class with a static init(). If it owns tables it also has a
 * static install(); if it keeps old data it listens to 'wpog_daily_event'.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Core {

	const MODULES = array(
		'WPOG_Language',
		'WPOG_Languages',
		'WPOG_REST',
		'WPOG_Migrate',
		'WPOG_Services',
		'WPOG_Signals',
		'WPOG_Blocker',
		'WPOG_Caches',
		'WPOG_Theme_Scripts',
		'WPOG_Server_Cookies',
		'WPOG_Scripts',
		'WPOG_Connections',
		'WPOG_Ads',
		'WPOG_Advertising',
		'WPOG_Vendor_Signals',
		'WPOG_Conversions',
		'WPOG_Opt_Out',
		'WPOG_GPP',
		'WPOG_TCF',
		'WPOG_Consent',
		'WPOG_Design',
		'WPOG_Public',
		'WPOG_Links',
		'WPOG_Cross_Domain',
		'WPOG_Notice_Stats',
		'WPOG_Evidence',
		'WPOG_Integrations',
		'WPOG_REST_Consents',
		'WPOG_Scanner',
		'WPOG_Scan_Weekly',
		'WPOG_Documents',
		'WPOG_Geo',
		'WPOG_Editions',
		'WPOG_Requests',
		'WPOG_Withdrawal',
		'WPOG_Account',
		'WPOG_Privacy_Tools',
		'WPOG_Captcha',
		'WPOG_First_Visit',
		'WPOG_Checks',
		'WPOG_Site_Health',
		'WPOG_Setup',
		'WPOG_Admin',
	);

	const TABLE_OWNERS = array( 'WPOG_Logger', 'WPOG_Notices', 'WPOG_Notice_Stats', 'WPOG_Records', 'WPOG_Cookie_Database', 'WPOG_Scanner', 'WPOG_Documents', 'WPOG_Requests' );

	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// Not earlier: the upgrade writes texts in the language of the site.
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 0 );
		add_action( 'init', array( __CLASS__, 'load_textdomain' ), 1 );
		add_action( 'wpog_daily_event', array( 'WPOG_Logger', 'purge_old' ) );
		add_action( 'wpog_daily_event', array( 'WPOG_Records', 'purge_old' ) );

		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'site_tables' ), 10, 2 );

		foreach ( self::MODULES as $class ) {
			if ( is_callable( array( $class, 'init' ) ) ) {
				call_user_func( array( $class, 'init' ) );
			}
		}
	}

	public static function load_textdomain() {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- before 6.8 WordPress does not find the languages included in a plugin by itself.
		load_plugin_textdomain( 'opengdpr', false, dirname( WPOG_PLUGIN_BASENAME ) . '/languages' );
	}

	public static function activate() {
		self::install();
		WPOG_Cookie_Database::maybe_load();
		// Rewrite endpoints are registered on init, which already ran.
		do_action( 'wpog_register_endpoints' );
		flush_rewrite_rules();
		if ( 'new' === WPOG_Settings::get( 'setup', 'status' ) ) {
			set_transient( 'wpog_open_setup', 1, MINUTE_IN_SECONDS );
		}
	}

	private static function install() {
		global $wpdb;
		// Several visitors can arrive in the first second after an update.
		if ( ! WPOG_Migrate::lock( 'install', 20 ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asks whether the cached value is out of date.
		if ( $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'wpog_db_version'" ) === WPOG_Settings::DB_VERSION && get_option( 'wpog_db_version' ) !== WPOG_Settings::DB_VERSION ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'wpog_db_version', 'options' );
			WPOG_Migrate::unlock( 'install' );
			return;
		}
		foreach ( self::TABLE_OWNERS as $class ) {
			if ( is_callable( array( $class, 'install' ) ) ) {
				call_user_func( array( $class, 'install' ) );
			}
		}
		self::schedule();
		$from = (string) get_option( 'wpog_db_version', '' );
		if ( '' !== $from && version_compare( $from, '2.0.0', '<' ) ) {
			WPOG_Migrate::from_v1();
		}
		if ( version_compare( $from, '2.0.2', '<' ) ) {
			WPOG_Migrate::keep_scripts();
		}
		// Until now the sites of a network shared one cookie: older choices are still read, see WPOG_Consent::cookie_config().
		add_option( WPOG_Consent::SINCE, '' === $from ? 0 : time() );
		// An option that does not exist costs a query on every page.
		foreach ( array( 'wpog_design', 'wpog_texts', 'wpog_requests', 'wpog_captcha', 'wpog_scripts', 'wpog_custom_services', 'wpog_connections', 'wpog_connections_twice', 'wpog_languages', 'wpog_editions', 'wpog_geo', 'wpog_advertising', 'wpog_tcf_state' ) as $option ) {
			add_option( $option, array() );
		}
		update_option( 'wpog_db_version', WPOG_Settings::DB_VERSION );
		WPOG_Migrate::unlock( 'install' );
	}

	private static function schedule() {
		if ( ! wp_next_scheduled( 'wpog_daily_event' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wpog_daily_event' );
		}
	}

	/** Files can be updated without an activation, so check on every load. */
	public static function maybe_upgrade() {
		if ( get_option( 'wpog_db_version' ) !== WPOG_Settings::DB_VERSION ) {
			self::install();
			add_action( 'init', 'flush_rewrite_rules', 9999 );
		}
		WPOG_Cookie_Database::maybe_load();
		// Another copy of the plugin takes the event along when it is switched off.
		self::schedule();
	}

	/** A site deleted from a network takes its tables along. */
	public static function site_tables( $tables, $site_id ) {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->get_blog_prefix( $site_id ) . 'wpog_' ) . '%';
		return array_merge( $tables, $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function for this.
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'wpog_daily_event' );
		wp_clear_scheduled_hook( 'wpog_monthly_cookie_db_refresh' );
		do_action( 'wpog_deactivated' );
		flush_rewrite_rules();
	}
}
