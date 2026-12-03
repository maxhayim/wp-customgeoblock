<?php
/**
 * Secure visitor IP resolution.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Security;

use CustomGeoBlock\Network\IpUtils;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the client address from REMOTE_ADDR and, only when the immediate
 * peer is a trusted proxy, from forwarding headers. Forwarded chains are walked
 * right to left; the first untrusted hop is the client.
 */
final class IpResolver {

	/** @var array[] Parsed trusted proxy ranges. */
	private $trusted = array();

	/** @var array[] Parsed Cloudflare ranges. */
	private $cloudflare = array();

	/** @var bool */
	private $trust_cloudflare;

	/** @var string Header used behind a non-Cloudflare trusted proxy. */
	private $header;

	/**
	 * Constructor.
	 *
	 * @param string[] $trusted_proxies  Admin-configured proxy IPs / CIDRs.
	 * @param bool     $trust_cloudflare Trust Cloudflare's published ranges.
	 * @param string[] $cloudflare_ranges Cloudflare IP ranges.
	 * @param string   $header           x-forwarded-for | x-real-ip | forwarded.
	 */
	public function __construct( array $trusted_proxies, $trust_cloudflare, array $cloudflare_ranges, $header = 'x-forwarded-for' ) {
		foreach ( $trusted_proxies as $spec ) {
			$r = IpUtils::parse_range( $spec );
			if ( $r ) {
				$this->trusted[] = $r;
			}
		}
		foreach ( $cloudflare_ranges as $spec ) {
			$r = IpUtils::parse_range( $spec );
			if ( $r ) {
				$this->cloudflare[] = $r;
			}
		}
		$this->trust_cloudflare = (bool) $trust_cloudflare;
		$this->header           = in_array( $header, array( 'x-forwarded-for', 'x-real-ip', 'forwarded' ), true ) ? $header : 'x-forwarded-for';
	}

	/**
	 * Resolve the visitor address.
	 *
	 * @param array $server $_SERVER-like array.
	 * @return array { ip: ?string, source: string, peer: ?string, chain: string[], via_cloudflare: bool, notes: string[] }
	 */
	public function resolve( array $server ) {
		$peer   = IpUtils::normalize( isset( $server['REMOTE_ADDR'] ) ? (string) $server['REMOTE_ADDR'] : '' );
		$result = array(
			'ip'             => $peer,
			'source'         => 'REMOTE_ADDR',
			'peer'           => $peer,
			'chain'          => array(),
			'via_cloudflare' => false,
			'notes'          => array(),
		);
		if ( null === $peer ) {
			$result['notes'][] = 'REMOTE_ADDR missing or invalid; visitor IP unknown.';
			return $result;
		}

		$forward_headers = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED' );
		$present         = array();
		foreach ( $forward_headers as $h ) {
			if ( ! empty( $server[ $h ] ) ) {
				$present[] = $h;
			}
		}

		$peer_is_cf      = $this->is_cloudflare( $peer );
		$peer_is_trusted = $this->is_trusted( $peer );
		if ( ! $peer_is_trusted ) {
			if ( $present ) {
				$result['notes'][] = sprintf( 'Ignored %s: the connecting address %s is not a trusted proxy.', implode( ', ', $present ), $peer );
			}
			return $result;
		}

		// Immediate peer is Cloudflare: CF-Connecting-IP is authoritative.
		if ( $peer_is_cf && ! empty( $server['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = IpUtils::normalize( (string) $server['HTTP_CF_CONNECTING_IP'] );
			if ( null !== $ip ) {
				$result['ip']             = $ip;
				$result['source']         = 'CF-Connecting-IP';
				$result['chain']          = array( $ip, $peer );
				$result['via_cloudflare'] = true;
				return $result;
			}
			$result['notes'][] = 'CF-Connecting-IP was not a valid address.';
		}

		$chain = $this->header_chain( $server );
		if ( ! $chain ) {
			$result['notes'][] = 'Trusted proxy sent no usable forwarding header; using REMOTE_ADDR.';
			$result['via_cloudflare'] = $peer_is_cf;
			return $result;
		}

		// Walk right to left past trusted hops.
		$hops   = array_merge( $chain, array( $peer ) );
		$client = null;
		$via_cf = $peer_is_cf;
		for ( $i = count( $hops ) - 2; $i >= 0; $i-- ) {
			$hop = $hops[ $i ];
			if ( null === $hop ) {
				$result['notes'][] = 'Forwarding chain contains an invalid or obfuscated hop; stopped there.';
				break;
			}
			if ( $this->is_trusted( $hop ) ) {
				$via_cf = $via_cf || $this->is_cloudflare( $hop );
				$client = $hop; // Provisional: leftmost trusted hop when all are trusted.
				continue;
			}
			$client = $hop;
			break;
		}
		if ( null === $client ) {
			$client = $peer;
		}
		// Prefer CF-Connecting-IP when the chain passed through Cloudflare.
		if ( $via_cf && ! empty( $server['HTTP_CF_CONNECTING_IP'] ) ) {
			$cf = IpUtils::normalize( (string) $server['HTTP_CF_CONNECTING_IP'] );
			if ( null !== $cf && $cf !== $client ) {
				$result['notes'][] = sprintf( 'CF-Connecting-IP (%s) differs from the forwarded chain (%s); using CF-Connecting-IP.', $cf, $client );
				$client            = $cf;
			}
		}
		$result['ip']             = $client;
		$result['source']         = $this->header_label();
		$result['chain']          = array_values( array_filter( $hops ) );
		$result['via_cloudflare'] = $via_cf;
		return $result;
	}

	/**
	 * Addresses from the configured forwarding header, client first.
	 *
	 * @param array $server Server vars.
	 * @return array List of normalised addresses (null for invalid hops).
	 */
	private function header_chain( array $server ) {
		switch ( $this->header ) {
			case 'x-real-ip':
				if ( empty( $server['HTTP_X_REAL_IP'] ) ) {
					return array();
				}
				return array( IpUtils::normalize( (string) $server['HTTP_X_REAL_IP'] ) );
			case 'forwarded':
				return empty( $server['HTTP_FORWARDED'] ) ? array() : self::parse_forwarded( (string) $server['HTTP_FORWARDED'] );
			default:
				if ( empty( $server['HTTP_X_FORWARDED_FOR'] ) ) {
					return array();
				}
				$parts = array_slice( explode( ',', (string) $server['HTTP_X_FORWARDED_FOR'] ), -32 );
				return array_map(
					static function ( $p ) {
						return IpUtils::normalize( $p );
					},
					$parts
				);
		}
	}

	/**
	 * Parse RFC 7239 Forwarded header "for" values.
	 *
	 * @param string $value Header value.
	 * @return array
	 */
	public static function parse_forwarded( $value ) {
		$out = array();
		foreach ( array_slice( explode( ',', $value ), -32 ) as $element ) {
			$found = false;
			foreach ( explode( ';', $element ) as $pair ) {
				$pair = trim( $pair );
				if ( stripos( $pair, 'for=' ) === 0 ) {
					$v     = trim( substr( $pair, 4 ), '"' );
					$out[] = IpUtils::normalize( $v );
					$found = true;
				}
			}
			if ( ! $found ) {
				$out[] = null;
			}
		}
		return $out;
	}

	/**
	 * Human label for the configured header.
	 *
	 * @return string
	 */
	private function header_label() {
		$map = array(
			'x-forwarded-for' => 'X-Forwarded-For',
			'x-real-ip'       => 'X-Real-IP',
			'forwarded'       => 'Forwarded',
		);
		return $map[ $this->header ];
	}

	/**
	 * Trusted proxy (admin list, or Cloudflare when enabled).
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public function is_trusted( $ip ) {
		return IpUtils::matches_any( $ip, $this->trusted ) || ( $this->trust_cloudflare && $this->is_cloudflare( $ip ) );
	}

	/**
	 * In Cloudflare ranges (and Cloudflare trust enabled).
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public function is_cloudflare( $ip ) {
		return $this->trust_cloudflare && IpUtils::matches_any( $ip, $this->cloudflare );
	}
}
