<?php
/**
 * Reads the compact list of networks and their country or region. The layout
 * is described in tools/geo.mjs. Nothing is loaded into memory: a search
 * reads about twenty small pieces of the file.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem cannot read a part of a file.

class Liberonda_Privacy_Geo_Database {

	const MAGIC = 'LBPGEO01';

	private $file;
	private $head = null;
	private $handle;

	/** Start of the columns of each family: { v4: { prefixes, starts, lows, codes }, v6 }. */
	private $at = array();

	public function __construct( $path ) {
		$this->file = is_readable( $path ) ? $path : '';
	}

	public function __destruct() {
		if ( is_resource( $this->handle ) ) {
			fclose( $this->handle );
		}
	}

	/** { date, source, codes, v4, v6 }, or null when the file is missing or cut short. */
	public function info() {
		if ( null === $this->head ) {
			$this->head = $this->open();
		}
		return $this->head ? $this->head : null;
	}

	/** Whole file as it was built. Reads everything: only after a download or an update. */
	public function intact() {
		if ( ! $this->info() ) {
			return false;
		}
		$data = (string) file_get_contents( $this->file );
		return hash( 'crc32b', substr( $data, 0, -4 ), true ) === substr( $data, -4 );
	}

	/** Code of the network of an address, '' when unknown. */
	public function find( $ip ) {
		// An IPv4 visitor seen through an IPv6 socket. PHP 8.5 calls these addresses reserved.
		$ip = preg_replace( '/^::ffff:(?=\d+\.)/i', '', (string) $ip );
		// Networks of offices and test sites belong to no country.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) || ! $this->info() ) {
			return '';
		}
		$ip = inet_pton( $ip );
		$family = 4 === strlen( $ip ) ? 'v4' : 'v6';
		$f      = $this->head[ $family ];
		$at     = $this->at[ $family ];

		// Strings of equal length compare like the numbers they hold, also where integers have 32 bits.
		$prefix = $this->last( $at['prefixes'], $f['prefix'], 0, $f['prefixes'], substr( $ip, 0, $f['prefix'] ), $same );
		if ( $prefix < 0 ) {
			return '';
		}
		$from = $this->number( $at['starts'], $prefix );
		$to   = $prefix + 1 < $f['prefixes'] ? $this->number( $at['starts'], $prefix + 1 ) : $f['entries'];
		// Under a prefix that is not listed, the last entry before it still holds.
		$entry = $same ? $this->last( $at['lows'], $f['low'], $from, $to, substr( $ip, $f['prefix'], $f['low'] ) ) : $to - 1;
		return $entry < 0 ? '' : $this->head['codes'][ ord( $this->read( $at['codes'] + $entry, 1 ) ) ];
	}

	/** Position of the last value up to $wanted between $from and $to; $from - 1 when all are greater. */
	private function last( $start, $size, $from, $to, $wanted, &$same = false ) {
		$low  = $from;
		$high = $to;
		$same = false;
		// The last steps are made in one piece of 512 bytes.
		while ( ( $high - $low ) * $size > 512 ) {
			$middle = ( $low + $high ) >> 1;
			if ( strcmp( $this->read( $start + $middle * $size, $size ), $wanted ) <= 0 ) {
				$low = $middle;
			} else {
				$high = $middle;
			}
		}
		$piece = $this->read( $start + $low * $size, ( $high - $low ) * $size );
		$shift = $low;
		$high -= $low;
		$low   = -1;
		while ( $high - $low > 1 ) {
			$middle  = ( $low + $high ) >> 1;
			$compare = strcmp( substr( $piece, $middle * $size, $size ), $wanted );
			if ( $compare <= 0 ) {
				$low  = $middle;
				$same = 0 === $compare;
			} else {
				$high = $middle;
			}
		}
		return $shift + $low;
	}

	private function number( $start, $index ) {
		return unpack( 'N', "\0" . $this->read( $start + 3 * $index, 3 ) )[1];
	}

	private function read( $at, $length ) {
		fseek( $this->handle, $at );
		return (string) fread( $this->handle, $length );
	}

	private function open() {
		$this->handle = $this->file ? fopen( $this->file, 'rb' ) : false;
		if ( ! $this->handle ) {
			return array();
		}
		// Otherwise PHP reads 8 KB for every piece.
		stream_set_read_buffer( $this->handle, 0 );
		$start = $this->read( 0, 12 );
		if ( 12 !== strlen( $start ) || self::MAGIC !== substr( $start, 0, 8 ) ) {
			return array();
		}
		$length = unpack( 'N', substr( $start, 8 ) )[1];
		$head   = $length < 1 || $length > 65536 ? null : json_decode( $this->read( 12, $length ), true );
		if ( ! isset( $head['date'], $head['codes'], $head['v4']['entries'], $head['v6']['entries'] ) ) {
			return array();
		}
		$at = 12 + $length;
		foreach ( array( 'v4', 'v6' ) as $family ) {
			$f   = $head[ $family ];
			$row = array( 'prefixes' => $f['prefixes'] * $f['prefix'], 'starts' => $f['prefixes'] * 3, 'lows' => $f['entries'] * $f['low'], 'codes' => $f['entries'] );
			foreach ( $row as $column => $size ) {
				$this->at[ $family ][ $column ] = $at;
				$at                            += $size;
			}
		}
		// An upload that was interrupted must not answer with another country.
		return filesize( $this->file ) === $at + 4 ? $head : array();
	}
}
