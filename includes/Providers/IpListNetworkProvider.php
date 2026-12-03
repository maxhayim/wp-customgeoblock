<?php
/**
 * Network classification from stored IP lists (Tor exit list, VPN/proxy feeds,
 * administrator-maintained network lists).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Network\IpListStore;

defined( 'ABSPATH' ) || exit;

/**
 * A category is covered once at least one range is stored for it (or, for
 * Tor, once the official exit list has been downloaded). Lists named
 * "{category}_suspected" yield "suspected" instead of "detected".
 */
class IpListNetworkProvider implements NetworkProviderInterface {

	/** @var IpListStore */
	private $store;

	/** @var array|null */
	private $covered;

	/**
	 * Constructor.
	 *
	 * @param IpListStore $store Store.
	 */
	public function __construct( IpListStore $store ) {
		$this->store = $store;
	}

	/** {@inheritDoc} */
	public function id() {
		return 'ip_lists';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'IP intelligence lists (Tor exit list, VPN/proxy feeds, your network lists)', 'customgeoblock' );
	}

	/**
	 * Which lists have entries.
	 *
	 * @return array list_key => count
	 */
	private function list_counts() {
		if ( null === $this->covered ) {
			$this->covered = $this->store->totals();
		}
		return $this->covered;
	}

	/** {@inheritDoc} */
	public function covers() {
		$out = array();
		foreach ( Classification::CATEGORIES as $cat ) {
			if ( ! empty( $this->list_counts()[ $cat ] ) || ! empty( $this->list_counts()[ $cat . '_suspected' ] ) ) {
				$out[] = $cat;
			}
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function is_external() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|null $ip      Visitor IP.
	 * @param array       $context Request context (server, via_cloudflare, geo).
	 * @return array
	 */
	public function classify( $ip, array $context ) {
		$out = array();
		foreach ( $this->covers() as $cat ) {
			$hit = $this->store->lookup( $ip, $cat );
			if ( $hit ) {
				$out[ $cat ] = Classification::result( Classification::DETECTED, $this->id() . ':' . $hit['source'], $hit['spec'] );
				continue;
			}
			$hit = $this->store->lookup( $ip, $cat . '_suspected' );
			$out[ $cat ] = $hit
				? Classification::result( Classification::SUSPECTED, $this->id() . ':' . $hit['source'], $hit['spec'] )
				: Classification::result( Classification::NOT_DETECTED, $this->id() );
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function health() {
		$counts = $this->list_counts();
		$parts  = array();
		foreach ( $counts as $k => $n ) {
			if ( ! in_array( $k, array( 'allow', 'block' ), true ) ) {
				$parts[ $k ] = $n;
			}
		}
		return array(
			'status'  => $parts ? 'ok' : 'inactive',
			'message' => $parts ? __( 'Lists loaded.', 'customgeoblock' ) : __( 'No lists loaded. Enable the Tor exit list or add VPN/proxy list feeds.', 'customgeoblock' ),
			'details' => $parts,
		);
	}
}
