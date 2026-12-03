<?php
/**
 * IPv4 / IPv6 parsing, normalisation and range helpers.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Network;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless IP helpers. All binary values are packed network-order strings
 * (4 bytes for IPv4, 16 bytes for IPv6) so ranges compare with strcmp().
 */
final class IpUtils {

	/**
	 * Normalise an IP string: trims, strips IPv6 brackets, ports and zone ids,
	 * and converts IPv4-mapped IPv6 (::ffff:a.b.c.d) to plain IPv4.
	 *
	 * @param string $ip Raw value.
	 * @return string|null Canonical address or null when invalid.
	 */
	public static function normalize( $ip ) {
		if ( ! is_string( $ip ) ) {
			return null;
		}
		$ip = trim( $ip );
		if ( '' === $ip || strlen( $ip ) > 64 ) {
			return null;
		}
		// Bracketed IPv6, with or without a port.
		if ( '[' === $ip[0] ) {
			$end = strpos( $ip, ']' );
			if ( false === $end ) {
				return null;
			}
			$ip = substr( $ip, 1, $end - 1 );
		} elseif ( substr_count( $ip, ':' ) === 1 && strpos( $ip, '.' ) !== false ) {
			// v4:port.
			$ip = substr( $ip, 0, strpos( $ip, ':' ) );
		}
		// Zone id (fe80::1%eth0).
		$pct = strpos( $ip, '%' );
		if ( false !== $pct ) {
			$ip = substr( $ip, 0, $pct );
		}
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $bin ) {
			return null;
		}
		$bin = self::unmap( $bin );
		$out = inet_ntop( $bin );
		return false === $out ? null : strtolower( $out );
	}

	/**
	 * Packed binary representation of a (normalised) address.
	 *
	 * @param string $ip Address.
	 * @return string|null
	 */
	public static function to_binary( $ip ) {
		$norm = self::normalize( $ip );
		if ( null === $norm ) {
			return null;
		}
		return inet_pton( $norm );
	}

	/**
	 * Convert an IPv4-mapped IPv6 binary to a 4-byte IPv4 binary.
	 *
	 * @param string $bin Packed address.
	 * @return string
	 */
	public static function unmap( $bin ) {
		if ( 16 === strlen( $bin ) && substr( $bin, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) {
			return substr( $bin, 12 );
		}
		return $bin;
	}

	/**
	 * 4 or 6, or 0 when invalid.
	 *
	 * @param string $ip Address.
	 * @return int
	 */
	public static function version( $ip ) {
		$bin = self::to_binary( $ip );
		if ( null === $bin ) {
			return 0;
		}
		return 4 === strlen( $bin ) ? 4 : 6;
	}

	/**
	 * Parse "1.2.3.4", "1.2.3.0/24", "2001:db8::/32" or "1.2.3.4 - 1.2.3.9".
	 *
	 * @param string $spec Range specification.
	 * @return array|null { start: binary, end: binary, version: int, spec: canonical string }
	 */
	public static function parse_range( $spec ) {
		if ( ! is_string( $spec ) ) {
			return null;
		}
		$spec = trim( $spec );
		if ( '' === $spec || strlen( $spec ) > 100 ) {
			return null;
		}
		if ( preg_match( '/^(\S+)\s*-\s*(\S+)$/', $spec, $m ) && strpos( $m[1], '/' ) === false ) {
			$a = self::to_binary( $m[1] );
			$b = self::to_binary( $m[2] );
			if ( null === $a || null === $b || strlen( $a ) !== strlen( $b ) ) {
				return null;
			}
			if ( strcmp( $a, $b ) > 0 ) {
				list( $a, $b ) = array( $b, $a );
			}
			return array(
				'start'   => $a,
				'end'     => $b,
				'version' => 4 === strlen( $a ) ? 4 : 6,
				'spec'    => inet_ntop( $a ) . ' - ' . inet_ntop( $b ),
			);
		}
		if ( strpos( $spec, '/' ) !== false ) {
			list( $addr, $bits ) = explode( '/', $spec, 2 );
			if ( ! preg_match( '/^\d{1,3}$/', $bits ) ) {
				return null;
			}
			$bits = (int) $bits;
			$raw  = @inet_pton( trim( $addr, '[] ' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $raw ) {
				return null;
			}
			// IPv4-mapped CIDR (::ffff:0:0/96 + n) becomes an IPv4 CIDR.
			if ( 16 === strlen( $raw ) && 4 === strlen( self::unmap( $raw ) ) && $bits >= 96 ) {
				$raw   = self::unmap( $raw );
				$bits -= 96;
			}
			$max = strlen( $raw ) * 8;
			if ( $bits > $max ) {
				return null;
			}
			list( $start, $end ) = self::cidr_bounds( $raw, $bits );
			return array(
				'start'   => $start,
				'end'     => $end,
				'version' => 4 === strlen( $raw ) ? 4 : 6,
				'spec'    => inet_ntop( $start ) . '/' . $bits,
			);
		}
		$bin = self::to_binary( $spec );
		if ( null === $bin ) {
			return null;
		}
		return array(
			'start'   => $bin,
			'end'     => $bin,
			'version' => 4 === strlen( $bin ) ? 4 : 6,
			'spec'    => inet_ntop( $bin ),
		);
	}

	/**
	 * First and last address of a CIDR block.
	 *
	 * @param string $bin  Packed network address.
	 * @param int    $bits Prefix length.
	 * @return string[]
	 */
	public static function cidr_bounds( $bin, $bits ) {
		$len   = strlen( $bin );
		$start = '';
		$end   = '';
		for ( $i = 0; $i < $len; $i++ ) {
			$byte_bits = max( 0, min( 8, $bits - $i * 8 ) );
			$mask      = $byte_bits ? ( 0xFF << ( 8 - $byte_bits ) ) & 0xFF : 0;
			$b         = ord( $bin[ $i ] );
			$start    .= chr( $b & $mask );
			$end      .= chr( ( $b & $mask ) | ( ~$mask & 0xFF ) );
		}
		return array( $start, $end );
	}

	/**
	 * Whether a packed address lies inside a parsed range.
	 *
	 * @param string $bin   Packed address.
	 * @param array  $range Output of parse_range().
	 * @return bool
	 */
	public static function in_range( $bin, array $range ) {
		if ( strlen( $bin ) !== strlen( $range['start'] ) ) {
			return false;
		}
		return strcmp( $bin, $range['start'] ) >= 0 && strcmp( $bin, $range['end'] ) <= 0;
	}

	/**
	 * Whether an address matches any of the given specs.
	 *
	 * @param string              $ip    Address.
	 * @param array<string|array> $specs Range specs, or ranges already parsed by parse_range().
	 * @return bool
	 */
	public static function matches_any( $ip, array $specs ) {
		$bin = self::to_binary( $ip );
		if ( null === $bin ) {
			return false;
		}
		foreach ( $specs as $spec ) {
			$range = is_array( $spec ) ? $spec : self::parse_range( (string) $spec );
			if ( $range && self::in_range( $bin, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Public (globally routable) address check.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function is_public( $ip ) {
		$norm = self::normalize( $ip );
		if ( null === $norm ) {
			return false;
		}
		return false !== filter_var( $norm, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Anonymise: IPv4 keeps /24, IPv6 keeps /48.
	 *
	 * @param string $ip Address.
	 * @return string
	 */
	public static function anonymize( $ip ) {
		$bin = self::to_binary( $ip );
		if ( null === $bin ) {
			return '';
		}
		$prefix        = 4 === strlen( $bin ) ? 24 : 48;
		list( $start ) = self::cidr_bounds( $bin, $prefix );
		return inet_ntop( $start );
	}
}
