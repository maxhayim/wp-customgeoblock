<?php
/**
 * Merges evidence from network providers.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Network;

use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Providers\NetworkProviderInterface;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * For each category: unknown when no provider covers it; otherwise the
 * strongest evidence (detected > suspected > not_detected) wins, with the
 * responsible provider recorded.
 */
class NetworkClassifier {

	/** @var NetworkProviderInterface[] */
	private $providers = array();

	/**
	 * Register a provider.
	 *
	 * @param NetworkProviderInterface $p Provider.
	 */
	public function add( NetworkProviderInterface $p ) {
		$this->providers[ $p->id() ] = $p;
	}

	/**
	 * Providers.
	 *
	 * @return NetworkProviderInterface[]
	 */
	public function providers() {
		return $this->providers;
	}

	/**
	 * Classify an IP.
	 *
	 * @param string|null $ip      Address.
	 * @param array       $context server, via_cloudflare, peer_trusted, geo.
	 * @return array category => result.
	 */
	public function classify( $ip, array $context ) {
		$results = array();
		foreach ( Classification::CATEGORIES as $cat ) {
			$results[ $cat ] = array( Classification::result( Classification::UNKNOWN ) );
		}
		if ( ! $ip ) {
			return array_map( array( Classification::class, 'merge' ), $results );
		}
		$cache_key = 'net_' . md5( get_option( 'customgeoblock_data_version', 0 ) . '|' . $ip . '|' . ( empty( $context['via_cloudflare'] ) ? '' : 'cf' ) . '|' . ( isset( $context['geo']['asn'] ) ? $context['geo']['asn'] : '' ) );
		$ttl       = (int) Settings::get( 'lookup_cache_ttl', 3600 );
		$cacheable = $ttl > 0 && empty( $context['via_cloudflare'] ) && ! Settings::get( 'proxy_header_heuristic' );
		if ( $cacheable ) {
			$cached = wp_cache_get( $cache_key, 'customgeoblock' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		foreach ( $this->providers as $p ) {
			try {
				$covers = $p->covers();
				foreach ( $covers as $cat ) {
					if ( isset( $results[ $cat ] ) ) {
						$results[ $cat ][] = Classification::result( Classification::NOT_DETECTED, $p->id() );
					}
				}
				foreach ( (array) $p->classify( $ip, $context ) as $cat => $r ) {
					if ( isset( $results[ $cat ] ) && is_array( $r ) && isset( $r['status'] ) ) {
						$results[ $cat ][] = $r;
					}
				}
			} catch ( \Throwable $e ) {
				continue; // A failing provider never disables the others.
			}
		}
		$out = array();
		foreach ( $results as $cat => $list ) {
			$out[ $cat ] = Classification::merge( $list );
		}
		/**
		 * Filter network classification.
		 *
		 * @param array  $out     category => result.
		 * @param string $ip      Address.
		 * @param array  $context Context.
		 */
		$out = apply_filters( 'customgeoblock_network_classification', $out, $ip, $context );
		if ( $cacheable ) {
			wp_cache_set( $cache_key, $out, 'customgeoblock', $ttl );
		}
		return $out;
	}
}
