<?php
/**
 * ASN-based hosting / datacenter classification.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * An IP whose ASN is on the administrator's hosting ASN list is classified as
 * datacenter: detected. It is NOT classified as a VPN unless the administrator
 * enables "treat hosting networks as suspected VPN", and even then only as
 * "suspected": many datacenter addresses are crawlers, APIs or corporate egress.
 */
class AsnNetworkProvider implements NetworkProviderInterface {

	/** {@inheritDoc} */
	public function id() {
		return 'asn';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'Hosting ASN list', 'customgeoblock' );
	}

	/** {@inheritDoc} */
	public function covers() {
		if ( ! Settings::get( 'hosting_asns' ) ) {
			return array();
		}
		return Settings::get( 'datacenter_suggests_vpn' ) ? array( 'datacenter', 'vpn' ) : array( 'datacenter' );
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
		$covers = $this->covers();
		if ( ! $covers ) {
			return array();
		}
		$asn = isset( $context['geo']['asn'] ) ? (int) $context['geo']['asn'] : 0;
		if ( ! $asn ) {
			return array(); // ASN unknown: stay unknown.
		}
		$hit = in_array( $asn, array_map( 'intval', (array) Settings::get( 'hosting_asns' ) ), true );
		$out = array(
			'datacenter' => Classification::result( $hit ? Classification::DETECTED : Classification::NOT_DETECTED, $this->id(), 'AS' . $asn ),
		);
		if ( in_array( 'vpn', $covers, true ) && $hit ) {
			$out['vpn'] = Classification::result( Classification::SUSPECTED, $this->id(), 'AS' . $asn . ' (hosting network)' );
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function health() {
		$n = count( (array) Settings::get( 'hosting_asns' ) );
		return array(
			'status'  => $n ? 'ok' : 'inactive',
			/* translators: %d: number of ASNs */
			'message' => $n ? sprintf( _n( '%d hosting ASN configured. Needs an ASN database (GeoLite2-ASN).', '%d hosting ASNs configured. Needs an ASN database (GeoLite2-ASN).', $n, 'customgeoblock' ), $n ) : __( 'No hosting ASNs configured.', 'customgeoblock' ),
			'details' => array(),
		);
	}
}
