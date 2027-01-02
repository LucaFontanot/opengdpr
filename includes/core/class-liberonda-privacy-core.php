<?php
/**
 * Boots the modules, installs the tables and schedules maintenance.
 *
 * A module is a class with a static init(). If it owns tables it also has a
 * static install().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Core {

	const MODULES = array(
		'Liberonda_Privacy_Language',
		'Liberonda_Privacy_Languages',
		'Liberonda_Privacy_REST',
		'Liberonda_Privacy_Services',
		'Liberonda_Privacy_Signals',
		'Liberonda_Privacy_Blocker',
		'Liberonda_Privacy_Caches',
		'Liberonda_Privacy_Theme_Scripts',
		'Liberonda_Privacy_Server_Cookies',
		'Liberonda_Privacy_Scripts',
		'Liberonda_Privacy_Connections',
		'Liberonda_Privacy_Ads',
		'Liberonda_Privacy_Advertising',
		'Liberonda_Privacy_Vendor_Signals',
		'Liberonda_Privacy_Conversions',
		'Liberonda_Privacy_Opt_Out',
		'Liberonda_Privacy_GPP',
		'Liberonda_Privacy_TCF',
		'Liberonda_Privacy_Consent',
		'Liberonda_Privacy_Design',
		'Liberonda_Privacy_Public',
		'Liberonda_Privacy_Links',
		'Liberonda_Privacy_Cross_Domain',
		'Liberonda_Privacy_Notice_Stats',
		'Liberonda_Privacy_Evidence',
		'Liberonda_Privacy_Integrations',
		'Liberonda_Privacy_REST_Consents',
		'Liberonda_Privacy_Scanner',
		'Liberonda_Privacy_Scan_Weekly',
		'Liberonda_Privacy_Documents',
		'Liberonda_Privacy_Geo',
		'Liberonda_Privacy_Editions',
		'Liberonda_Privacy_Requests',
		'Liberonda_Privacy_Withdrawal',
		'Liberonda_Privacy_Account',
		'Liberonda_Privacy_Privacy_Tools',
		'Liberonda_Privacy_Captcha',
		'Liberonda_Privacy_First_Visit',
		'Liberonda_Privacy_Checks',
		'Liberonda_Privacy_Site_Health',
		'Liberonda_Privacy_Setup',
		'Liberonda_Privacy_Admin',
	);

	const TABLE_OWNERS = array( 'Liberonda_Privacy_Logger', 'Liberonda_Privacy_Notices', 'Liberonda_Privacy_Notice_Stats', 'Liberonda_Privacy_Records', 'Liberonda_Privacy_Cookie_Database', 'Liberonda_Privacy_Scanner', 'Liberonda_Privacy_Documents', 'Liberonda_Privacy_Requests' );

	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// Not earlier: the installation needs the language of the site.
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 0 );
		add_action( 'init', array( __CLASS__, 'load_textdomain' ), 1 );
		add_action( 'liberonda_privacy_daily_event', array( 'Liberonda_Privacy_Logger', 'purge_old' ) );
		add_action( 'liberonda_privacy_daily_event', array( 'Liberonda_Privacy_Records', 'purge_old' ) );

		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'site_tables' ), 10, 2 );

		foreach ( self::MODULES as $class ) {
			if ( is_callable( array( $class, 'init' ) ) ) {
				call_user_func( array( $class, 'init' ) );
			}
		}
	}

	public static function load_textdomain() {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- before 6.8 WordPress does not find the languages included in a plugin by itself.
		load_plugin_textdomain( 'liberonda-privacy', false, dirname( LIBERONDA_PRIVACY_PLUGIN_BASENAME ) . '/languages' );
	}

	public static function activate() {
		self::install();
		Liberonda_Privacy_Cookie_Database::maybe_load();
		// Rewrite endpoints are registered on init, which already ran.
		do_action( 'liberonda_privacy_register_endpoints' );
		flush_rewrite_rules();
		if ( 'new' === Liberonda_Privacy_Settings::get( 'setup', 'status' ) ) {
			set_transient( 'liberonda_privacy_open_setup', 1, MINUTE_IN_SECONDS );
		}
	}

	private static function install() {
		global $wpdb;
		// Several visitors can arrive in the first second after an update.
		if ( ! Liberonda_Privacy_Lock::get( 'install', 20 ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- asks whether the cached value is out of date.
		if ( $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'liberonda_privacy_db_version'" ) === Liberonda_Privacy_Settings::DB_VERSION && get_option( 'liberonda_privacy_db_version' ) !== Liberonda_Privacy_Settings::DB_VERSION ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'liberonda_privacy_db_version', 'options' );
			Liberonda_Privacy_Lock::release( 'install' );
			return;
		}
		foreach ( self::TABLE_OWNERS as $class ) {
			if ( is_callable( array( $class, 'install' ) ) ) {
				call_user_func( array( $class, 'install' ) );
			}
		}
		self::schedule();
		// An option that does not exist costs a query on every page.
		foreach ( array( 'liberonda_privacy_design', 'liberonda_privacy_texts', 'liberonda_privacy_requests', 'liberonda_privacy_captcha', 'liberonda_privacy_scripts', 'liberonda_privacy_custom_services', 'liberonda_privacy_connections', 'liberonda_privacy_connections_twice', 'liberonda_privacy_languages', 'liberonda_privacy_editions', 'liberonda_privacy_geo', 'liberonda_privacy_advertising', 'liberonda_privacy_tcf_state' ) as $option ) {
			add_option( $option, array() );
		}
		update_option( 'liberonda_privacy_db_version', Liberonda_Privacy_Settings::DB_VERSION );
		Liberonda_Privacy_Lock::release( 'install' );
	}

	private static function schedule() {
		if ( ! wp_next_scheduled( 'liberonda_privacy_daily_event' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'liberonda_privacy_daily_event' );
		}
	}

	/** Files can be updated without an activation, so check on every load. */
	public static function maybe_upgrade() {
		if ( get_option( 'liberonda_privacy_db_version' ) !== Liberonda_Privacy_Settings::DB_VERSION ) {
			self::install();
			add_action( 'init', 'flush_rewrite_rules', 9999 );
		}
		Liberonda_Privacy_Cookie_Database::maybe_load();
		// Another copy of the plugin takes the event along when it is switched off.
		self::schedule();
	}

	/** A site deleted from a network takes its tables along. */
	public static function site_tables( $tables, $site_id ) {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->get_blog_prefix( $site_id ) . 'liberonda_privacy_' ) . '%';
		return array_merge( $tables, $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function for this.
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'liberonda_privacy_daily_event' );
		do_action( 'liberonda_privacy_deactivated' );
		flush_rewrite_rules();
	}
}
