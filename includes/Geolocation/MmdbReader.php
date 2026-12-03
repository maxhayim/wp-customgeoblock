<?php
/**
 * Minimal, dependency-free MaxMind DB (MMDB v2) reader.
 *
 * Implements https://maxmind.github.io/MaxMind-DB/ : binary search tree with
 * 24/28/32-bit records and the data-section decoder.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Geolocation;

use CustomGeoBlock\Network\IpUtils;

defined( 'ABSPATH' ) || exit;

/**
 * Reads an .mmdb file with random-access file reads (no full load into memory).
 */
final class MmdbReader {

	const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";

	/** @var resource */
	private $fh;

	/** @var array */
	public $metadata;

	/** @var int */
	private $node_count;

	/** @var int */
	private $record_size;

	/** @var int */
	private $node_bytes;

	/** @var int */
	private $tree_size;

	/** @var int Absolute offset of the data section. */
	private $data_start;

	/** @var int|null Node where the IPv4 subtree starts. */
	private $ipv4_start;

	/** @var int */
	private $file_size;

	/**
	 * Open a database.
	 *
	 * @param string $path File path.
	 * @throws \RuntimeException When unreadable or invalid.
	 */
	public function __construct( $path ) {
		if ( ! is_readable( $path ) ) {
			throw new \RuntimeException( 'Database file is not readable.' );
		}
		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			throw new \RuntimeException( 'Cannot open database file.' );
		}
		$this->fh        = $fh;
		$this->file_size = (int) filesize( $path );
		$tail_len        = min( $this->file_size, 128 * 1024 );
		fseek( $fh, $this->file_size - $tail_len );
		$tail = (string) fread( $fh, $tail_len ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		$pos  = strrpos( $tail, self::METADATA_MARKER );
		if ( false === $pos ) {
			throw new \RuntimeException( 'Not a MaxMind DB file (metadata marker missing).' );
		}
		$meta_start = $this->file_size - $tail_len + $pos + strlen( self::METADATA_MARKER );
		list( $meta ) = $this->decode( $meta_start, $meta_start );
		if ( ! is_array( $meta ) || ! isset( $meta['node_count'], $meta['record_size'], $meta['ip_version'] ) ) {
			throw new \RuntimeException( 'Invalid MaxMind DB metadata.' );
		}
		$this->metadata    = $meta;
		$this->node_count  = (int) $meta['node_count'];
		$this->record_size = (int) $meta['record_size'];
		if ( ! in_array( $this->record_size, array( 24, 28, 32 ), true ) ) {
			throw new \RuntimeException( 'Unsupported MaxMind DB record size.' );
		}
		$this->node_bytes = (int) ( $this->record_size * 2 / 8 );
		$this->tree_size  = $this->node_bytes * $this->node_count;
		$this->data_start = $this->tree_size + 16;
		if ( $this->data_start > $this->file_size ) {
			throw new \RuntimeException( 'Truncated MaxMind DB file.' );
		}
	}

	/**
	 * Close the file.
	 */
	public function __destruct() {
		if ( is_resource( $this->fh ) ) {
			fclose( $this->fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * Database type from metadata (e.g. GeoLite2-Country).
	 *
	 * @return string
	 */
	public function type() {
		return isset( $this->metadata['database_type'] ) ? (string) $this->metadata['database_type'] : '';
	}

	/**
	 * Build timestamp.
	 *
	 * @return int
	 */
	public function build_epoch() {
		return isset( $this->metadata['build_epoch'] ) ? (int) $this->metadata['build_epoch'] : 0;
	}

	/**
	 * Look up an address.
	 *
	 * @param string $ip Address.
	 * @return array|null Record, or null when not found.
	 * @throws \RuntimeException On corrupt data.
	 */
	public function get( $ip ) {
		$bin = IpUtils::to_binary( $ip );
		if ( null === $bin ) {
			return null;
		}
		$bit_count = strlen( $bin ) * 8;
		if ( 4 === (int) $this->metadata['ip_version'] && 16 === strlen( $bin ) ) {
			return null; // IPv6 lookup in IPv4-only database.
		}
		$node = 0;
		if ( 6 === (int) $this->metadata['ip_version'] && 4 === strlen( $bin ) ) {
			$node = $this->ipv4_start_node();
		}
		for ( $i = 0; $i < $bit_count && $node < $this->node_count; $i++ ) {
			$bit  = 1 & ( ord( $bin[ $i >> 3 ] ) >> ( 7 - ( $i % 8 ) ) );
			$node = $this->read_node( $node, $bit );
		}
		if ( $node === $this->node_count ) {
			return null;
		}
		if ( $node > $this->node_count ) {
			$offset = $node - $this->node_count - 16 + $this->data_start;
			if ( $offset >= $this->file_size ) {
				throw new \RuntimeException( 'Invalid data pointer in MaxMind DB.' );
			}
			list( $value ) = $this->decode( $offset, $this->data_start );
			return is_array( $value ) ? $value : array( 'value' => $value );
		}
		throw new \RuntimeException( 'Invalid node in MaxMind DB search tree.' );
	}

	/**
	 * Node at which IPv4 addresses start in an IPv6 tree (96 zero bits).
	 *
	 * @return int
	 */
	private function ipv4_start_node() {
		if ( null === $this->ipv4_start ) {
			$node = 0;
			for ( $i = 0; $i < 96 && $node < $this->node_count; $i++ ) {
				$node = $this->read_node( $node, 0 );
			}
			$this->ipv4_start = $node;
		}
		return $this->ipv4_start;
	}

	/**
	 * Read one record of a node.
	 *
	 * @param int $node  Node number.
	 * @param int $index 0 = left, 1 = right.
	 * @throws \RuntimeException On a corrupt or truncated database.
	 * @return int
	 */
	private function read_node( $node, $index ) {
		fseek( $this->fh, $node * $this->node_bytes );
		$b = (string) fread( $this->fh, $this->node_bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( strlen( $b ) !== $this->node_bytes ) {
			throw new \RuntimeException( 'Truncated MaxMind DB search tree.' );
		}
		switch ( $this->record_size ) {
			case 24:
				$v = unpack( 'N', "\0" . substr( $b, $index * 3, 3 ) );
				return $v[1];
			case 28:
				if ( 0 === $index ) {
					$v = unpack( 'N', "\0" . substr( $b, 0, 3 ) );
					return ( ( ord( $b[3] ) & 0xF0 ) << 20 ) | $v[1];
				}
				$v = unpack( 'N', "\0" . substr( $b, 4, 3 ) );
				return ( ( ord( $b[3] ) & 0x0F ) << 24 ) | $v[1];
			default:
				$v = unpack( 'N', substr( $b, $index * 4, 4 ) );
				return $v[1];
		}
	}

	/**
	 * Read bytes at an absolute offset.
	 *
	 * @param int $offset Offset.
	 * @param int $len    Length.
	 * @throws \RuntimeException On a corrupt or truncated database.
	 * @return string
	 */
	private function read( $offset, $len ) {
		if ( 0 === $len ) {
			return '';
		}
		if ( $offset < 0 || $offset + $len > $this->file_size ) {
			throw new \RuntimeException( 'MaxMind DB read out of bounds.' );
		}
		fseek( $this->fh, $offset );
		return (string) fread( $this->fh, $len ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
	}

	/**
	 * Decode one value.
	 *
	 * @param int $offset  Absolute offset.
	 * @param int $base    Absolute offset that pointers are relative to.
	 * @param int $depth   Recursion guard.
	 * @throws \RuntimeException On a corrupt or truncated database.
	 * @return array [value, next offset]
	 */
	private function decode( $offset, $base, $depth = 0 ) {
		if ( $depth > 64 ) {
			throw new \RuntimeException( 'MaxMind DB data nested too deeply.' );
		}
		$ctrl = ord( $this->read( $offset, 1 ) );
		++$offset;
		$type = $ctrl >> 5;
		if ( 1 === $type ) {
			list( $pointer, $offset ) = $this->decode_pointer( $ctrl, $offset );
			list( $value )            = $this->decode( $base + $pointer, $base, $depth + 1 );
			return array( $value, $offset );
		}
		if ( 0 === $type ) {
			$type = 7 + ord( $this->read( $offset, 1 ) );
			++$offset;
		}
		$size = $ctrl & 0x1F;
		if ( $size >= 29 ) {
			$extra = $size - 28;
			$bytes = $this->read( $offset, $extra );
			$offset += $extra;
			$n       = unpack( 'N', str_pad( $bytes, 4, "\0", STR_PAD_LEFT ) );
			$size    = array( 29 => 29, 30 => 285, 31 => 65821 )[ $ctrl & 0x1F ] + $n[1];
		}
		switch ( $type ) {
			case 2: // utf8_string.
				return array( $this->read( $offset, $size ), $offset + $size );
			case 3: // double.
				$v = unpack( 'E', $this->read( $offset, 8 ) );
				return array( $v[1], $offset + 8 );
			case 4: // bytes.
				return array( $this->read( $offset, $size ), $offset + $size );
			case 5: // uint16.
			case 6: // uint32.
			case 8: // int32.
			case 9: // uint64.
			case 10: // uint128.
				$raw = $this->read( $offset, $size );
				$val = 0;
				for ( $i = 0; $i < $size; $i++ ) {
					$val = $val * 256 + ord( $raw[ $i ] );
				}
				if ( 8 === $type && 4 === $size && $val >= 0x80000000 ) {
					$val -= 0x100000000;
				}
				return array( $val, $offset + $size );
			case 7: // map.
				$map = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $k, $offset ) = $this->decode( $offset, $base, $depth + 1 );
					list( $v, $offset ) = $this->decode( $offset, $base, $depth + 1 );
					$map[ (string) $k ] = $v;
				}
				return array( $map, $offset );
			case 11: // array.
				$arr = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $v, $offset ) = $this->decode( $offset, $base, $depth + 1 );
					$arr[]              = $v;
				}
				return array( $arr, $offset );
			case 14: // boolean.
				return array( 0 !== $size, $offset );
			case 15: // float.
				$v = unpack( 'G', $this->read( $offset, 4 ) );
				return array( $v[1], $offset + 4 );
			default:
				throw new \RuntimeException( 'Unsupported MaxMind DB data type ' . (int) $type . '.' );
		}
	}

	/**
	 * Decode a pointer.
	 *
	 * @param int $ctrl   Control byte.
	 * @param int $offset Offset after the control byte.
	 * @return array [pointer, next offset]
	 */
	private function decode_pointer( $ctrl, $offset ) {
		$ss  = ( $ctrl >> 3 ) & 0x3;
		$vvv = $ctrl & 0x7;
		$len = $ss + 1;
		$b   = $this->read( $offset, $len );
		$offset += $len;
		switch ( $ss ) {
			case 0:
				$p = ( $vvv << 8 ) | ord( $b[0] );
				break;
			case 1:
				$p = ( ( $vvv << 16 ) | ( ord( $b[0] ) << 8 ) | ord( $b[1] ) ) + 2048;
				break;
			case 2:
				$p = ( ( $vvv << 24 ) | ( ord( $b[0] ) << 16 ) | ( ord( $b[1] ) << 8 ) | ord( $b[2] ) ) + 526336;
				break;
			default:
				$n = unpack( 'N', $b );
				$p = $n[1];
		}
		return array( $p, $offset );
	}

	/**
	 * Quick structural validation used before replacing a live database.
	 *
	 * @param string $path      File.
	 * @param string $type_hint Expected substring of database_type (e.g. "Country").
	 * @return true|string True or an error message.
	 */
	public static function validate( $path, $type_hint = '' ) {
		try {
			$r = new self( $path );
			if ( $type_hint && stripos( $r->type(), $type_hint ) === false ) {
				return sprintf( 'Unexpected database type "%s".', $r->type() );
			}
			// Exercise the tree and the decoder.
			$r->get( '1.1.1.1' );
			if ( 6 === (int) $r->metadata['ip_version'] ) {
				$r->get( '2001:4860:4860::8888' );
			}
			return true;
		} catch ( \Throwable $e ) {
			return $e->getMessage();
		}
	}
}
