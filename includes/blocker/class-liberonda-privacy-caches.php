<?php
/**
 * Page caches of other plugins and of the host.
 *
 * A cached page holds the settings, the services and the scripts of the moment
 * it was stored. When one of these changes, every cache is asked to drop its
 * pages. Each request is isolated: a cache that fails does not stop the others.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Caches {

	/** Version of the plugin the cached pages were built with. */
	const VERSION = 'liberonda_privacy_caches_version';

	/** Time and result of the last purge. */
	const LAST = 'liberonda_privacy_caches_last';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'watch_version' ), 5 );
		add_action( 'liberonda_privacy_services_updated', array( __CLASS__, 'schedule_purge' ), 10, 0 );
		add_action( 'liberonda_privacy_settings_updated', array( __CLASS__, 'schedule_purge' ), 10, 0 );
		add_action( 'liberonda_privacy_document_published', array( __CLASS__, 'schedule_purge' ), 10, 0 );
		add_action( 'liberonda_privacy_deactivated', array( __CLASS__, 'purge' ), 10, 0 );
	}

	/** Pages stored before an update hold the old scripts, and the new ones expect other data. */
	public static function watch_version() {
		if ( LIBERONDA_PRIVACY_VERSION !== get_option( self::VERSION ) && update_option( self::VERSION, LIBERONDA_PRIVACY_VERSION, true ) ) {
			self::schedule_purge();
		}
	}

	/** Several changes in one request cost one purge. */
	public static function schedule_purge() {
		if ( doing_action( 'shutdown' ) || did_action( 'shutdown' ) ) {
			self::purge();
		} elseif ( ! has_action( 'shutdown', array( __CLASS__, 'purge' ) ) ) {
			// Early: some caches only take notes and do the work later in the same action.
			add_action( 'shutdown', array( __CLASS__, 'purge' ), 5, 0 );
		}
	}

	/**
	 * Caches in use on this site.
	 *
	 * @return string[] { key: name }
	 */
	public static function active() {
		$active = array();
		foreach ( self::products() as $key => $product ) {
			if ( self::is_active( $product ) ) {
				$active[ $key ] = $product['name'];
			}
		}
		return $active;
	}

	/**
	 * Empty every cache in use.
	 *
	 * @return array[] { key: { name, ok, error } }
	 */
	public static function purge() {
		$done = array();
		foreach ( self::products() as $key => $product ) {
			$row = array( 'name' => $product['name'], 'ok' => true, 'error' => '' );
			try {
				if ( ! call_user_func( $product['active'] ) ) {
					continue;
				}
				call_user_func( $product['purge'] );
			} catch ( \Throwable $e ) {
				$row['ok']    = false;
				$row['error'] = get_class( $e ) . ': ' . $e->getMessage();
			}
			$done[ $key ] = $row;
		}
		update_option( self::LAST, array( 'at' => time(), 'caches' => $done ), false );
		return $done;
	}

	/** @return array { at, caches } of the last purge; an empty list if there was none. */
	public static function last() {
		$last = get_option( self::LAST );
		return is_array( $last ) ? $last : array();
	}

	private static function is_active( $product ) {
		try {
			return (bool) call_user_func( $product['active'] );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** One row per product: its name, whether it is in use, how to empty it. */
	private static function products() {
		$products = array(
			// First: its merged files are part of the pages the others store.
			'autoptimize'        => array(
				'name'   => 'Autoptimize',
				'active' => function () {
					return is_callable( array( 'autoptimizeCache', 'clearall' ) );
				},
				'purge'  => function () {
					autoptimizeCache::clearall();
				},
			),
			'wp-rocket'          => self::by_function( 'WP Rocket', 'rocket_clean_domain' ),
			'wp-super-cache'     => array(
				'name'   => 'WP Super Cache',
				'active' => function () {
					return function_exists( 'wp_cache_clear_cache' );
				},
				'purge'  => function () {
					wp_cache_clear_cache( is_multisite() ? get_current_blog_id() : 0 );
				},
			),
			// Everything, not only the pages: the merged scripts are stored apart.
			'w3-total-cache'     => self::by_function( 'W3 Total Cache', 'w3tc_flush_all' ),
			'wp-fastest-cache'   => self::by_function( 'WP Fastest Cache', 'wpfc_clear_all_cache' ),
			'siteground'         => self::by_function( 'SiteGround Speed Optimizer', 'sg_cachepress_purge_cache' ),
			'wp-optimize'        => self::by_function( 'WP-Optimize', 'wpo_cache_flush' ),
			'litespeed'          => self::by_action( 'LiteSpeed Cache', 'litespeed_purge_all' ),
			'cache-enabler'      => self::by_action( 'Cache Enabler', 'cache_enabler_clear_complete_cache' ),
			'breeze'             => self::by_action( 'Breeze', 'breeze_clear_all_cache' ),
			'hummingbird'        => self::by_action( 'Hummingbird', 'wphb_clear_page_cache' ),
			'jetpack-boost'      => self::by_action( 'Jetpack Boost', 'jetpack_boost_clear_page_cache_all' ),
			'nginx-helper'       => self::by_action( 'Nginx Helper', 'rt_nginx_helper_purge_all' ),
			'cachify'            => self::by_action( 'Cachify', 'cachify_flush_cache' ),
			'super-page-cache'   => self::by_action( 'Super Page Cache', 'swcfpc_purge_cache' ),
			'comet-cache'        => array(
				'name'   => 'Comet Cache',
				'active' => function () {
					return is_callable( array( 'comet_cache', 'clear' ) );
				},
				'purge'  => function () {
					comet_cache::clear();
				},
			),
			'surge'              => array(
				'name'   => 'Surge',
				'active' => function () {
					return function_exists( 'Surge\expire' );
				},
				'purge'  => function () {
					\Surge\expire( '/' );
				},
			),
			'proxy-cache-purge'  => array(
				'name'   => 'Proxy Cache Purge',
				'active' => function () {
					return is_callable( array( 'VarnishPurger', 'purge_url' ) ) && is_callable( array( 'VarnishPurger', 'the_home_url' ) );
				},
				'purge'  => function () {
					VarnishPurger::purge_url( VarnishPurger::the_home_url() . '/?vhp-regex' );
				},
			),
			'spinupwp'           => array(
				'name'   => 'SpinupWP',
				'active' => function () {
					return function_exists( 'spinupwp' ) && isset( spinupwp()->cache ) && is_callable( array( spinupwp()->cache, 'purge_page_cache' ) );
				},
				'purge'  => function () {
					spinupwp()->cache->purge_page_cache();
				},
			),
			'flying-press'       => array(
				'name'   => 'FlyingPress',
				'active' => function () {
					return is_callable( array( 'FlyingPress\Purge', 'purge_everything' ) );
				},
				'purge'  => function () {
					\FlyingPress\Purge::purge_everything();
				},
			),
			'wp-engine'          => array(
				'name'   => 'WP Engine',
				'active' => function () {
					return is_callable( array( 'WpeCommon', 'purge_varnish_cache' ) );
				},
				'purge'  => function () {
					WpeCommon::purge_varnish_cache();
				},
			),
			'pantheon'           => self::by_function( 'Pantheon', 'pantheon_wp_clear_edge_all' ),
			'kinsta'             => array(
				'name'   => 'Kinsta',
				'active' => function () {
					return isset( $_SERVER['KINSTA_CACHE_ZONE'] );
				},
				'purge'  => function () {
					wp_remote_get( 'https://localhost/kinsta-clear-cache-all', array( 'sslverify' => false, 'timeout' => 3 ) ); // phpcs:ignore PluginCheck.CodeAnalysis.Localhost -- answered by the server of the site itself.
				},
			),
			// Last: in front of all the others.
			'cloudflare'         => array(
				'name'   => 'Cloudflare',
				'active' => function () {
					return isset( $GLOBALS['cloudflareHooks'] ) && is_callable( array( $GLOBALS['cloudflareHooks'], 'purgeCacheEverything' ) );
				},
				'purge'  => function () {
					$GLOBALS['cloudflareHooks']->purgeCacheEverything();
				},
			),
		);
		/**
		 * Caches to empty when the pages change.
		 *
		 * @param array[] $products { key: { name, active: callable, purge: callable } }
		 */
		return array_filter( (array) apply_filters( 'liberonda_privacy_caches', $products ), function ( $p ) {
			return isset( $p['name'], $p['active'], $p['purge'] ) && is_callable( $p['active'] ) && is_callable( $p['purge'] );
		} );
	}

	private static function by_function( $name, $function ) {
		return array(
			'name'   => $name,
			'active' => function () use ( $function ) {
				return function_exists( $function );
			},
			'purge'  => $function,
		);
	}

	private static function by_action( $name, $hook ) {
		return array(
			'name'   => $name,
			'active' => function () use ( $hook ) {
				return has_action( $hook );
			},
			'purge'  => function () use ( $hook ) {
				do_action( $hook ); // phpcs:ignore WordPress.NamingConventions -- public hook of the cache plugin.
			},
		);
	}
}
