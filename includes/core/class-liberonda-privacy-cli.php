<?php
/**
 * Commands for WP-CLI: wp liberonda-privacy <command>. Each one calls what the admin app calls.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Cookie notice, services, documents and proofs of consent. */
class Liberonda_Privacy_CLI {

	/**
	 * Print versions, settings, tables and the last results, as for support.
	 */
	public function status() {
		WP_CLI::line( Liberonda_Privacy_Site_Health::text() );
	}

	/**
	 * Run the checks. Ends with code 1 if something has failed.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 */
	public function checks( $args, $assoc ) {
		$items = array_map( function ( $i ) {
			return array( 'id' => $i['id'], 'area' => $i['area'], 'status' => $i['status'], 'title' => $i['title'], 'why' => $i['why'] );
		}, Liberonda_Privacy_Checks::run()['items'] );
		$format = isset( $assoc['format'] ) ? $assoc['format'] : 'table';
		WP_CLI\Utils\format_items( $format, $items, 'table' === $format ? array( 'status', 'id', 'title' ) : array( 'id', 'area', 'status', 'title', 'why' ) );
		if ( wp_list_filter( $items, array( 'status' => 'fail' ) ) ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Read pages as an anonymous visitor and add what they load to the list.
	 *
	 * Sees what the server sends. What scripts load later is seen only by the
	 * scan in the admin area.
	 *
	 * ## OPTIONS
	 *
	 * [--pages=<number>]
	 * : At most this many pages.
	 * ---
	 * default: 30
	 * ---
	 */
	public function scan( $args, $assoc ) {
		$limit = max( 1, isset( $assoc['pages'] ) ? (int) $assoc['pages'] : 30 );
		$size  = 'all';
		foreach ( Liberonda_Privacy_Scan_Plan::SIZES as $name => $max ) {
			if ( $limit <= $max ) {
				$size = $name;
				break;
			}
		}
		$known = wp_list_pluck( Liberonda_Privacy_Scanner::findings(), 'id' );
		$read  = 0;
		$urls  = array_slice( Liberonda_Privacy_Scan_Plan::build( $size )['urls'], 0, $limit );
		foreach ( $urls as $url ) {
			$r = Liberonda_Privacy_Scanner::scan_url( $url );
			if ( is_wp_error( $r ) || ! $r['read'] ) {
				WP_CLI::warning( $url . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['reason'] ) );
			} else {
				$read++;
			}
		}
		if ( ! $read ) {
			WP_CLI::error( 'The server could not open any of its own pages.' );
		}
		$new = array_values( array_filter( Liberonda_Privacy_Scanner::findings(), function ( $f ) use ( $known ) {
			return ! in_array( $f['id'], $known, true );
		} ) );
		if ( $new ) {
			WP_CLI\Utils\format_items( 'table', $new, array( 'status', 'type', 'value', 'service' ) );
		}
		WP_CLI::success( sprintf( '%d of %d pages read, %d new items.', $read, count( $urls ), count( $new ) ) );
	}

	/**
	 * See what the server sends to somebody who has not chosen yet. Ends with code 1 if something starts before the choice.
	 *
	 * ## OPTIONS
	 *
	 * [--page=<address>]
	 * : One page of the site. Without it, a few that tell most.
	 *
	 * @subcommand first-visit
	 */
	public function first_visit( $args, $assoc ) {
		$pages = Liberonda_Privacy_First_Visit::start();
		if ( isset( $assoc['page'] ) ) {
			$pages = array( $assoc['page'] );
		}
		foreach ( $pages as $url ) {
			$r = Liberonda_Privacy_First_Visit::read( $url );
			if ( is_wp_error( $r ) || ! $r['read'] ) {
				WP_CLI::warning( $url . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['reason'] ) );
			}
		}
		$r = Liberonda_Privacy_First_Visit::result();
		if ( 'never' === $r['state'] ) {
			WP_CLI::error( 'The server could not open any of its own pages.' );
		}
		if ( $r['items'] ) {
			WP_CLI\Utils\format_items( 'table', $r['items'], array( 'level', 'type', 'name', 'value', 'page' ) );
		}
		foreach ( $r['faults'] as $f ) {
			WP_CLI::warning( $f['page'] . ': ' . $f['fault'] );
		}
		if ( in_array( $r['state'], array( 'fail', 'stale' ), true ) ) {
			WP_CLI::error( 'stale' === $r['state'] ? 'A cache serves an old copy of the pages.' : 'Something starts before the choice, or the notice does not work.' );
		}
		WP_CLI::success( 'Nothing known starts before the choice in the pages of the server.' );
	}

	/**
	 * Print the settings as JSON.
	 */
	public function export() {
		WP_CLI::line( wp_json_encode( Liberonda_Privacy_REST::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Replace the settings with those of a file. Needs --user with an administrator.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : File made by the export, or - for the standard input.
	 */
	public function import( $args ) {
		if ( ! current_user_can( Liberonda_Privacy_REST::CAP ) ) {
			WP_CLI::error( 'Add --user=<administrator>: what a file may change depends on the rights of a person.' );
		}
		$json = '-' === $args[0] ? file_get_contents( 'php://stdin' ) : ( is_readable( $args[0] ) ? file_get_contents( $args[0] ) : '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file.
		$r    = new WP_REST_Request( 'POST', '/' . Liberonda_Privacy_REST::NS . '/import' );
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( (string) $json );
		$done = Liberonda_Privacy_REST::import( $r );
		if ( is_wp_error( $done ) ) {
			WP_CLI::error( $done->get_error_message() );
		}
		WP_CLI::success( 'Settings replaced.' );
	}

	/**
	 * Empty the page caches we know.
	 *
	 * @subcommand purge-cache
	 */
	public function purge_cache() {
		$bad = 0;
		$all = Liberonda_Privacy_Caches::purge();
		foreach ( $all as $cache ) {
			if ( ! $cache['ok'] ) {
				$bad++;
				WP_CLI::warning( $cache['name'] . ': ' . $cache['error'] );
			} else {
				WP_CLI::line( $cache['name'] );
			}
		}
		if ( $bad ) {
			WP_CLI::halt( 1 );
		}
		WP_CLI::success( $all ? 'Caches emptied.' : 'No cache known to the plugin is in use.' );
	}

	/**
	 * Print the register of cookie choices as CSV.
	 *
	 * ## OPTIONS
	 *
	 * <export>
	 * : The word "export".
	 *
	 * [--from=<day>]
	 * : First day, as 2026-01-31.
	 *
	 * [--to=<day>]
	 * : Last day.
	 */
	public function log( $args, $assoc ) {
		if ( 'export' !== $args[0] ) {
			WP_CLI::error( 'Use: wp liberonda-privacy log export [--from=<day>] [--to=<day>]' );
		}
		$filters = array();
		foreach ( array( 'from', 'to' ) as $end ) {
			$filters[ $end ] = isset( $assoc[ $end ] ) ? $assoc[ $end ] : '';
			if ( '' !== $filters[ $end ] && ! preg_match( '/^\d{4}-\d\d-\d\d$/', $filters[ $end ] ) ) {
				WP_CLI::error( "--$end is a day such as 2026-01-31." );
			}
		}
		Liberonda_Privacy_Consent::write_csv( fopen( 'php://output', 'w' ), $filters ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}

WP_CLI::add_command( 'liberonda-privacy', 'Liberonda_Privacy_CLI' );
