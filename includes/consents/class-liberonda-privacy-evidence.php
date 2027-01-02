<?php
/**
 * One ZIP with what an authority may ask about consent: the choices, the
 * notices as people saw them, the proofs of the forms, the services with their
 * purposes, and a list of fingerprints. Nothing is sent to anybody.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Evidence {

	public static function init() {
		add_action( 'rest_api_init', function () {
			Liberonda_Privacy_REST::admin( 'GET', '/evidence', array( __CLASS__, 'download' ) );
		} );
	}

	/** Sends the file and stops. */
	public static function download( WP_REST_Request $r ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions -- blocked on some hosts.
		}
		$day  = function ( $v ) {
			return is_string( $v ) && preg_match( '/^\d{4}-\d\d-\d\d$/', $v ) ? $v : '';
		};
		$file = self::build( $day( $r['from'] ), $day( $r['to'] ) );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="consent-evidence-' . wp_date( 'Y-m-d' ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $file );
		exit;
	}

	/**
	 * @param string $from Day, or '' for everything.
	 * @param string $to   Day, or ''.
	 * @return string|WP_Error Path of a temporary ZIP. Whoever asks deletes it.
	 */
	public static function build( $from = '', $to = '' ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'liberonda_privacy_no_zip', __( 'Your server cannot make ZIP files. Ask your hosting company to switch on the PHP extension “zip”, or download the two lists one by one.', 'liberonda-privacy' ), array( 'status' => 501 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$temp = array();
		$path = function ( $name ) use ( &$temp ) {
			$temp[ $name ] = wp_tempnam( 'lbp-evidence' );
			return $temp[ $name ];
		};
		$write = function ( $name, $content ) use ( $path ) {
			file_put_contents( $path( $name ), $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		};
		$range = array( 'from' => $from, 'to' => $to );

		// phpcs:disable WordPress.WP.AlternativeFunctions -- temporary files outside the site.
		$out     = fopen( $path( 'cookie-choices.csv' ), 'w' );
		$notices = Liberonda_Privacy_Consent::write_csv( $out, $range );
		fclose( $out );
		$out = fopen( $path( 'form-consents.csv' ), 'w' );
		Liberonda_Privacy_REST_Consents::write_csv( $out, $range );
		fclose( $out );
		// phpcs:enable

		foreach ( $notices as $id ) {
			$notice = Liberonda_Privacy_Notices::get( $id );
			if ( $notice ) {
				$write( "notices/$id.json", wp_json_encode( $notice, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				$write( "notices/$id.html", self::notice_html( $notice ) );
			}
		}
		$services = array();
		foreach ( Liberonda_Privacy_Services::active() as $slug => $s ) {
			$services[ $slug ] = array( 'name' => $s['name'], 'provider' => $s['provider'], 'category' => $s['category'], 'purpose' => Liberonda_Privacy_Services::purpose( $s ), 'waits_for_consent' => Liberonda_Privacy_Services::needs_consent( $slug ), 'privacy' => $s['privacy_url'] );
		}
		$general = array_intersect_key( Liberonda_Privacy_Settings::get( 'general' ), array_flip( array( 'enabled', 'blocking', 'consent_duration', 'policy_version', 'respect_gpc', 'consent_mode', 'consent_mode_advanced', 'log_retention_days', 'records_retention_days' ) ) );
		$write( 'today.json', wp_json_encode( array(
			'site'        => home_url( '/' ),
			'made_at'     => gmdate( 'c' ),
			'period'      => $range,
			'plugin'      => LIBERONDA_PRIVACY_VERSION,
			'settings'    => $general,
			'services'    => $services,
			'first_visit' => Liberonda_Privacy_First_Visit::result(),
		), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		$write( 'README.txt', self::readme( $range ) );

		$list = '';
		foreach ( $temp as $name => $file ) {
			$list .= hash_file( 'sha256', $file ) . '  ' . $name . "\n";
		}
		$write( 'SHA256SUMS.txt', $list );

		$zip  = new ZipArchive();
		$name = wp_tempnam( 'lbp-evidence-zip' );
		$ok   = true === $zip->open( $name, ZipArchive::CREATE | ZipArchive::OVERWRITE );
		foreach ( $ok ? $temp : array() as $entry => $file ) {
			$ok = $zip->addFile( $file, $entry ) && $ok;
		}
		$ok = $ok && $zip->close();
		array_map( 'wp_delete_file', $temp );
		if ( ! $ok ) {
			wp_delete_file( $name );
			return new WP_Error( 'liberonda_privacy_no_zip', __( 'The file could not be written. The disk of your server may be full.', 'liberonda-privacy' ), array( 'status' => 500 ) );
		}
		return $name;
	}

	private static function readme( $range ) {
		$lines = array(
			Liberonda_Privacy_Settings::site_name() . ' - ' . home_url( '/' ),
			/* translators: %s: date and time */
			sprintf( __( 'Made on %s (UTC).', 'liberonda-privacy' ), gmdate( 'Y-m-d H:i:s' ) ),
			$range['from'] || $range['to']
				/* translators: 1: first day, 2: last day */
				? sprintf( __( 'Period: from %1$s to %2$s.', 'liberonda-privacy' ), $range['from'] ? $range['from'] : '...', $range['to'] ? $range['to'] : wp_date( 'Y-m-d' ) )
				: __( 'Period: everything in the registers.', 'liberonda-privacy' ),
			'',
			'cookie-choices.csv: ' . __( 'the choices made in the cookie notice. The column “notice” is the number of the notice that was shown.', 'liberonda-privacy' ),
			'notices/: ' . __( 'each of those notices, as data and as a page to read.', 'liberonda-privacy' ),
			'form-consents.csv: ' . __( 'consents given in forms, with the text that was shown. The person is not named.', 'liberonda-privacy' ),
			'today.json: ' . __( 'services and settings on the day this file was made, and the last trial of a first visit.', 'liberonda-privacy' ),
			'SHA256SUMS.txt: ' . __( 'a fingerprint of every file. To be able to prove the date later, have this list dated by a third party, for example with a time stamp or a certified e-mail.', 'liberonda-privacy' ),
			'',
			__( 'Network addresses are shortened. The file still contains data about people: send it only to those who may ask for it.', 'liberonda-privacy' ),
		);
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/** The words of a notice on a plain page. */
	private static function notice_html( $notice ) {
		$c    = (array) $notice->content + array( 'texts' => array(), 'vars' => array(), 'categories' => array(), 'services' => array(), 'links' => array(), 'version' => '' );
		$t    = function ( $key ) use ( $c ) {
			$text = isset( $c['texts'][ $key ] ) ? strtr( (string) $c['texts'][ $key ], array_filter( $c['vars'], 'is_string' ) ) : '';
			return preg_replace( '/\[([^\]\[]+)\]\([^()\s]+\)/', '$1', $text );
		};
		$what = implode( ', ', array_filter( array_map( function ( $cat ) use ( $t ) {
			return $t( 'purpose_' . $cat );
		}, $c['categories'] ) ) );
		// A file for the ZIP of the proofs, opened outside WordPress: its style has to be inside.
		$html = '<!DOCTYPE html><html lang="' . esc_attr( $notice->locale ) . '"><head><meta charset="utf-8"><title>' . (int) $notice->id . '</title><style>body{max-width:46rem;margin:2rem auto;padding:0 1rem;font:16px/1.55 system-ui,sans-serif}table{width:100%;border-collapse:collapse}td,th{padding:.4rem;border-bottom:1px solid #ccc;text-align:left;vertical-align:top}small{color:#555}</style></head><body>'
			. '<p><small>' . (int) $notice->id . ' · ' . esc_html( $notice->created_at ) . ' UTC · ' . esc_html( $c['version'] ) . '<br>SHA-256 ' . esc_html( $notice->hash ) . '</small></p>'
			. '<h1>' . esc_html( $t( 'banner_title' ) ) . '</h1><p>' . nl2br( esc_html( strtr( $t( 'banner_message' ), array( '{purposes}' => $what ) ) ) ) . '</p>'
			. '<p>' . esc_html( implode( ' | ', array_filter( array_map( $t, array( 'banner_accept', 'banner_reject', 'banner_customize' ) ) ) ) ) . '</p>';
		foreach ( $c['categories'] as $cat ) {
			$html .= '<h2>' . esc_html( $t( 'cat_' . $cat ) ) . '</h2><p>' . esc_html( $t( 'cat_' . $cat . '_desc' ) ) . '</p>';
			$rows  = '';
			foreach ( $c['services'] as $s ) {
				if ( isset( $s['category'], $s['name'] ) && $cat === $s['category'] ) {
					$rows .= '<tr><td>' . esc_html( $s['name'] ) . '</td><td>' . esc_html( isset( $s['purpose'] ) ? $s['purpose'] : '' ) . '</td></tr>';
				}
			}
			$html .= $rows ? '<table>' . $rows . '</table>' : '';
		}
		return $html . '</body></html>';
	}
}
