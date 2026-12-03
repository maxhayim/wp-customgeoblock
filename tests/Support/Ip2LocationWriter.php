<?php
/**
 * Test-only IP2Location BIN (DB3 layout: country, region, city) writer.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Tests\Support;

/**
 * Writes IPv4 + IPv6 sections with a terminating sentinel row.
 */
final class Ip2LocationWriter {

	/**
	 * Write a file.
	 *
	 * @param string $path Output.
	 * @param array  $v4   List of [from_ip, cc, name, region, city] sorted, contiguous to the next row.
	 * @param array  $v6   Same for IPv6.
	 */
	public static function write( $path, array $v4, array $v6 ) {
		$columns = 4;
		$header  = 64;
		$rows4   = array_merge( $v4, array( array( '255.255.255.255', '-', '-', '-', '-' ) ) );
		$rows6   = array_merge( $v6, array( array( 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff', '-', '-', '-', '-' ) ) );
		$size4   = 4 + ( $columns - 1 ) * 4;
		$size6   = 16 + ( $columns - 1 ) * 4;
		$addr4   = $header + 1;
		$addr6   = $addr4 + count( $rows4 ) * $size4;
		$strings = $addr6 - 1 + count( $rows6 ) * $size6;
		$pool    = '';
		$ptrs    = array();
		$str     = static function ( $key, $bytes ) use ( &$pool, &$ptrs, $strings ) {
			if ( ! isset( $ptrs[ $key ] ) ) {
				$ptrs[ $key ] = $strings + strlen( $pool );
				$pool        .= $bytes;
			}
			return $ptrs[ $key ];
		};
		$body = '';
		foreach ( array( array( $rows4, 4 ), array( $rows6, 16 ) ) as $section ) {
			foreach ( $section[0] as $row ) {
				$bin   = inet_pton( $row[0] );
				$body .= strrev( $bin );
				$body .= pack( 'V', $str( 'c:' . $row[1], chr( strlen( $row[1] ) ) . $row[1] . chr( strlen( $row[2] ) ) . $row[2] ) );
				$body .= pack( 'V', $str( 's:' . $row[3], chr( strlen( $row[3] ) ) . $row[3] ) );
				$body .= pack( 'V', $str( 's:' . $row[4], chr( strlen( $row[4] ) ) . $row[4] ) );
			}
		}
		$file_size = $header + strlen( $body ) + strlen( $pool );
		$h         = pack( 'CCCCC', 3, $columns, 25, 11, 1 )
			. pack( 'VVVVVV', count( $rows4 ), $addr4, count( $rows6 ), $addr6, 0, 0 )
			. pack( 'CC', 1, 1 ) . pack( 'V', $file_size );
		$h         = str_pad( $h, $header, "\0" );
		file_put_contents( $path, $h . $body . $pool );
	}
}
