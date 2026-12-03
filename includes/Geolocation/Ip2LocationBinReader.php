<?php
/**
 * Reader for IP2Location / IP2Location LITE BIN databases (country, region, city).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Geolocation;

use CustomGeoBlock\Network\IpUtils;

defined( 'ABSPATH' ) || exit;

/**
 * Binary-search reader for the IP2Location BIN format. Only the country,
 * region and city columns are read.
 */
final class Ip2LocationBinReader {

	/** @var resource */
	private $fh;

	/** @var array */
	public $header;

	/** @var int */
	private $file_size;

	/**
	 * Column positions by database type (1-based columns, 0 = absent).
	 *
	 * @var array
	 */
	private static $region_pos = array( 0, 0, 0, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3 );

	/** @var array */
	private static $city_pos = array( 0, 0, 0, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4 );

	/**
	 * Open.
	 *
	 * @param string $path File.
	 * @throws \RuntimeException When invalid.
	 */
	public function __construct( $path ) {
		if ( ! is_readable( $path ) ) {
			throw new \RuntimeException( 'Database file is not readable.' );
		}
		$this->fh        = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$this->file_size = (int) filesize( $path );
		if ( ! $this->fh || $this->file_size < 64 ) {
			throw new \RuntimeException( 'Invalid IP2Location BIN file.' );
		}
		$h            = unpack( 'Cdbtype/Ccolumns/Cyear/Cmonth/Cday/Vv4count/Vv4addr/Vv6count/Vv6addr/Vv4index/Vv6index/Cproduct/Clicense/Vsize', $this->read( 0, 35 ) );
		$this->header = $h;
		if ( $h['dbtype'] < 1 || $h['dbtype'] > 26 || $h['columns'] < 2 || $h['month'] > 12 ) {
			throw new \RuntimeException( 'Invalid IP2Location BIN header.' );
		}
		if ( ( $h['v4count'] && $h['v4addr'] + $h['v4count'] * $h['columns'] * 4 > $this->file_size + 1 ) ) {
			throw new \RuntimeException( 'Truncated IP2Location BIN file.' );
		}
	}

	/**
	 * Close.
	 */
	public function __destruct() {
		if ( is_resource( $this->fh ) ) {
			fclose( $this->fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * Release date (Y-m-d).
	 *
	 * @return string
	 */
	public function date() {
		return sprintf( '20%02d-%02d-%02d', $this->header['year'], $this->header['month'], $this->header['day'] );
	}

	/**
	 * Read bytes.
	 *
	 * @param int $offset 0-based offset.
	 * @param int $len    Length.
	 * @throws \RuntimeException On a truncated database.
	 * @return string
	 */
	private function read( $offset, $len ) {
		if ( $offset < 0 || $offset + $len > $this->file_size ) {
			throw new \RuntimeException( 'IP2Location read out of bounds.' );
		}
		fseek( $this->fh, $offset );
		return (string) fread( $this->fh, $len ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
	}

	/**
	 * Read a length-prefixed string at a 0-based pointer.
	 *
	 * @param int $ptr Pointer.
	 * @return string
	 */
	private function str( $ptr ) {
		$len = ord( $this->read( $ptr, 1 ) );
		return $len ? $this->read( $ptr + 1, $len ) : '';
	}

	/**
	 * Look up an address.
	 *
	 * @param string $ip Address.
	 * @return array|null { country_code, country_name, region, city }
	 */
	public function get( $ip ) {
		$bin = IpUtils::to_binary( $ip );
		if ( null === $bin ) {
			return null;
		}
		$h = $this->header;
		if ( 4 === strlen( $bin ) && $h['v4count'] > 0 ) {
			$width = 4;
			$base  = $h['v4addr'];
			$count = $h['v4count'];
			$key   = $bin;
		} else {
			if ( 4 === strlen( $bin ) ) {
				$bin = str_repeat( "\0", 10 ) . "\xff\xff" . $bin;
			}
			if ( ! $h['v6count'] ) {
				return null;
			}
			$width = 16;
			$base  = $h['v6addr'];
			$count = $h['v6count'];
			$key   = $bin;
		}
		$row_size = $width + ( $h['columns'] - 1 ) * 4;
		$low      = 0;
		$high     = $count - 1;
		while ( $low <= $high ) {
			$mid  = (int) ( ( $low + $high ) / 2 );
			$row  = $base - 1 + $mid * $row_size;
			$from = strrev( $this->read( $row, $width ) );
			$to   = $mid + 1 < $count ? strrev( $this->read( $row + $row_size, $width ) ) : str_repeat( "\xff", $width );
			if ( strcmp( $key, $from ) >= 0 && strcmp( $key, $to ) < 0 ) {
				return $this->row( $row + $width, $h['dbtype'] );
			}
			if ( strcmp( $key, $from ) < 0 ) {
				$high = $mid - 1;
			} else {
				$low = $mid + 1;
			}
		}
		return null;
	}

	/**
	 * Decode the columns of a row.
	 *
	 * @param int $offset 0-based offset of column 2.
	 * @param int $type   Database type.
	 * @return array|null
	 */
	private function row( $offset, $type ) {
		$cptr = unpack( 'V', $this->read( $offset, 4 ) );
		$cc   = $this->str( $cptr[1] );
		if ( '' === $cc || '-' === $cc ) {
			return null;
		}
		$out = array(
			'country_code' => strtoupper( $cc ),
			'country_name' => $this->str( $cptr[1] + 3 ),
			'region'       => null,
			'city'         => null,
		);
		foreach ( array( 'region' => self::$region_pos, 'city' => self::$city_pos ) as $field => $positions ) {
			$pos = isset( $positions[ $type ] ) ? $positions[ $type ] : 0;
			if ( $pos ) {
				$p             = unpack( 'V', $this->read( $offset + ( $pos - 2 ) * 4, 4 ) );
				$v             = $this->str( $p[1] );
				$out[ $field ] = ( '' === $v || '-' === $v ) ? null : $v;
			}
		}
		return $out;
	}

	/**
	 * Validate a file before installing it.
	 *
	 * @param string $path File.
	 * @return true|string
	 */
	public static function validate( $path ) {
		try {
			$r = new self( $path );
			$r->get( '8.8.8.8' );
			return true;
		} catch ( \Throwable $e ) {
			return $e->getMessage();
		}
	}
}
