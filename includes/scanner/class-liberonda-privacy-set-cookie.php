<?php
/**
 * Reads Set-Cookie headers. Only names, lifetimes and flags are kept, never values.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Set_Cookie {

	/**
	 * @param string $line Content of a Set-Cookie header.
	 * @return array|null { name, seconds (0: until the browser closes), deleted, domain, path, http_only, secure }
	 */
	public static function parse( $line ) {
		$parts = explode( ';', (string) $line );
		$pair  = explode( '=', array_shift( $parts ), 2 );
		$name  = trim( $pair[0] );
		if ( '' === $name || ! isset( $pair[1] ) ) {
			return null;
		}
		$age  = null;
		$ends = null;
		$out  = array( 'name' => $name, 'seconds' => 0, 'deleted' => false, 'domain' => '', 'path' => '', 'http_only' => false, 'secure' => false );
		foreach ( $parts as $part ) {
			$bits  = explode( '=', $part, 2 );
			$value = isset( $bits[1] ) ? trim( $bits[1], " \t\"" ) : '';
			switch ( strtolower( trim( $bits[0] ) ) ) {
				case 'max-age':
					$age = preg_match( '/^-?\d+$/', $value ) ? (int) $value : $age;
					break;
				case 'expires':
					$time = strtotime( $value );
					$ends = false === $time ? $ends : $time - time();
					break;
				case 'domain':
					$out['domain'] = strtolower( ltrim( $value, '.' ) );
					break;
				case 'path':
					$out['path'] = $value;
					break;
				case 'httponly':
					$out['http_only'] = true;
					break;
				case 'secure':
					$out['secure'] = true;
					break;
			}
		}
		// Max-Age wins over Expires, in whatever order they come.
		$left = null !== $age ? $age : $ends;
		if ( null !== $left ) {
			$out['deleted'] = $left <= 0;
			$out['seconds'] = max( 0, $left );
		}
		return $out;
	}

	/** Cookies set by the answer to wp_remote_get(), deletions included. */
	public static function of_response( $response ) {
		$lines = array_filter( (array) wp_remote_retrieve_header( $response, 'set-cookie' ) );
		if ( $lines ) {
			return array_values( array_filter( array_map( array( __CLASS__, 'parse' ), $lines ) ) );
		}
		$out = array();
		foreach ( wp_remote_retrieve_cookies( $response ) as $c ) {
			$left  = null === $c->expires ? null : (int) $c->expires - time();
			$out[] = array(
				'name'      => $c->name,
				'seconds'   => max( 0, (int) $left ),
				'deleted'   => null !== $left && $left <= 0,
				'domain'    => ltrim( (string) $c->domain, '.' ),
				'path'      => (string) $c->path,
				'http_only' => false,
				'secure'    => false,
			);
		}
		return $out;
	}

	/** Cookies this request is sending to the browser, deletions included. */
	public static function being_sent() {
		$out = array();
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'set-cookie:' ) ) {
				$out[] = self::parse( substr( $header, 11 ) );
			}
		}
		return array_values( array_filter( $out ) );
	}
}
