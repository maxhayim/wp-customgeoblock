<?php
/**
 * Test-only MaxMind DB writer used to build fixture databases.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Tests\Support;

/**
 * Writes a small IPv6 MMDB (24-bit records) with IPv4 at ::/96.
 * Networks must not overlap. Repeated strings are written as pointers so the
 * reader's pointer decoding is exercised.
 */
final class MmdbWriter {

	/** @var array */
	private $nodes = array( array( null, null ) );

	/** @var array */
	private $records = array();

	/** @var string */
	private $data = '';

	/** @var array */
	private $string_offsets = array();

	/**
	 * Add a network.
	 *
	 * @param string $cidr Network.
	 * @param array  $data Record.
	 */
	public function insert( $cidr, array $data ) {
		list( $addr, $bits ) = explode( '/', $cidr );
		$bin                 = inet_pton( $addr );
		$bits                = (int) $bits;
		if ( 4 === strlen( $bin ) ) {
			$bin   = str_repeat( "\0", 12 ) . $bin;
			$bits += 96;
		}
		$this->records[] = array( $bin, $bits, $data );
	}

	/**
	 * Serialise to a file.
	 *
	 * @param string $path   Output.
	 * @param string $type   database_type.
	 * @param int    $record Record size (24 only).
	 */
	public function write( $path, $type = 'CGB-Test-City' ) {
		$data_refs = array();
		foreach ( $this->records as $i => $rec ) {
			$data_refs[ $i ] = strlen( $this->data );
			$this->data     .= $this->encode( $rec[2] );
		}
		foreach ( $this->records as $i => $rec ) {
			list( $bin, $bits ) = $rec;
			$node               = 0;
			for ( $b = 0; $b < $bits; $b++ ) {
				$bit = 1 & ( ord( $bin[ $b >> 3 ] ) >> ( 7 - ( $b % 8 ) ) );
				if ( $b === $bits - 1 ) {
					$this->nodes[ $node ][ $bit ] = array( 'data', $data_refs[ $i ] );
					break;
				}
				$next = $this->nodes[ $node ][ $bit ];
				if ( ! is_int( $next ) ) {
					$this->nodes[]                = array( null, null );
					$next                         = count( $this->nodes ) - 1;
					$this->nodes[ $node ][ $bit ] = $next;
				}
				$node = $next;
			}
		}
		$count = count( $this->nodes );
		$tree  = '';
		foreach ( $this->nodes as $n ) {
			foreach ( $n as $rec ) {
				if ( is_int( $rec ) ) {
					$v = $rec;
				} elseif ( is_array( $rec ) ) {
					$v = $count + 16 + $rec[1];
				} else {
					$v = $count;
				}
				$tree .= substr( pack( 'N', $v ), 1 );
			}
		}
		$this->string_offsets = array(); // No pointers inside metadata.
		$meta                 = $this->encode(
			array(
				'binary_format_major_version' => array( 'u16', 2 ),
				'binary_format_minor_version' => array( 'u16', 0 ),
				'build_epoch'                 => array( 'u64', 1700000000 ),
				'database_type'               => $type,
				'description'                 => array( 'en' => 'CustomGeoBlock test fixture' ),
				'ip_version'                  => array( 'u16', 6 ),
				'languages'                   => array( 'list', array( 'en' ) ),
				'node_count'                  => array( 'u32', $count ),
				'record_size'                 => array( 'u16', 24 ),
			),
			false
		);
		file_put_contents( $path, $tree . str_repeat( "\0", 16 ) . $this->data . "\xAB\xCD\xEFMaxMind.com" . $meta );
	}

	/** @var string Buffer being written. */
	private $buf = '';

	/** @var bool Emit pointers for repeated strings. */
	private $pointers = true;

	/**
	 * Encode a value into a fresh buffer.
	 *
	 * @param mixed $v        Value.
	 * @param bool  $pointers Use pointers.
	 * @return string
	 */
	private function encode( $v, $pointers = true ) {
		$this->pointers = $pointers;
		$this->buf      = $pointers ? $this->data : '';
		$before         = strlen( $this->buf );
		$this->emit( $v );
		return substr( $this->buf, $before );
	}

	/**
	 * Append a value. Typed values: array('u16'|'u32'|'u64'|'bool'|'double', x), array('list', [...]).
	 *
	 * @param mixed $v Value.
	 */
	private function emit( $v ) {
		if ( is_array( $v ) && isset( $v[0] ) && is_string( $v[0] ) && 2 === count( $v ) && in_array( $v[0], array( 'u16', 'u32', 'u64', 'list', 'bool', 'double' ), true ) ) {
			switch ( $v[0] ) {
				case 'u16':
					$this->buf .= chr( ( 5 << 5 ) | 2 ) . pack( 'n', $v[1] );
					return;
				case 'u32':
					$this->buf .= chr( ( 6 << 5 ) | 4 ) . pack( 'N', $v[1] );
					return;
				case 'u64':
					$this->buf .= chr( 8 ) . chr( 9 - 7 ) . pack( 'J', $v[1] );
					return;
				case 'bool':
					$this->buf .= chr( $v[1] ? 1 : 0 ) . chr( 14 - 7 );
					return;
				case 'double':
					$this->buf .= chr( ( 3 << 5 ) | 8 ) . pack( 'E', $v[1] );
					return;
				case 'list':
					$this->buf .= chr( count( $v[1] ) ) . chr( 11 - 7 );
					foreach ( $v[1] as $item ) {
						$this->emit( $item );
					}
					return;
			}
		}
		if ( is_array( $v ) ) {
			$this->buf .= chr( ( 7 << 5 ) | count( $v ) );
			foreach ( $v as $k => $item ) {
				$this->emit( (string) $k );
				$this->emit( $item );
			}
			return;
		}
		if ( is_int( $v ) ) {
			$this->buf .= chr( ( 6 << 5 ) | 4 ) . pack( 'N', $v );
			return;
		}
		$s = (string) $v;
		if ( $this->pointers && isset( $this->string_offsets[ $s ] ) && $this->string_offsets[ $s ] < 2048 ) {
			$off        = $this->string_offsets[ $s ];
			$this->buf .= chr( ( 1 << 5 ) | ( ( $off >> 8 ) & 7 ) ) . chr( $off & 0xFF );
			return;
		}
		if ( $this->pointers ) {
			$this->string_offsets[ $s ] = strlen( $this->buf );
		}
		$len        = strlen( $s );
		$this->buf .= ( $len < 29 ? chr( ( 2 << 5 ) | $len ) : chr( ( 2 << 5 ) | 29 ) . chr( $len - 29 ) ) . $s;
	}
}
