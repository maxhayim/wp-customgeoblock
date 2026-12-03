<?php
/**
 * Optional third-party VPN / proxy detection service (HTTP JSON).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Works with commercial services that return booleans such as
 * {"security": {"vpn": true, "proxy": false}}. Disabled by default because it
 * sends visitor IP addresses to a third party.
 */
class HttpJsonNetworkProvider implements NetworkProviderInterface {

	/** {@inheritDoc} */
	public function id() {
		return 'http_network';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'Third-party VPN/proxy service (optional, HTTP JSON)', 'customgeoblock' );
	}

	/** {@inheritDoc} */
	public function covers() {
		$url = (string) Settings::get( 'http_network_url' );
		if ( '' === $url || false === strpos( $url, '{ip}' ) ) {
			return array();
		}
		$c = array();
		if ( Settings::get( 'http_network_vpn_path' ) ) {
			$c[] = 'vpn';
		}
		if ( Settings::get( 'http_network_proxy_path' ) ) {
			$c[] = 'proxy';
		}
		return $c;
	}

	/** {@inheritDoc} */
	public function is_external() {
		return true;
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
		$data = HttpJsonGeoProvider::fetch_json( (string) Settings::get( 'http_network_url' ), $ip, (int) Settings::get( 'http_provider_timeout', 2 ) );
		if ( ! is_array( $data ) ) {
			return array(); // Provider failure: stay unknown, never block on it.
		}
		$out = array();
		foreach ( $covers as $cat ) {
			$v = HttpJsonGeoProvider::path( $data, (string) Settings::get( 'http_network_' . $cat . '_path' ) );
			if ( null === $v ) {
				continue;
			}
			$flag        = filter_var( $v, FILTER_VALIDATE_BOOLEAN ) || 'yes' === strtolower( (string) $v );
			$out[ $cat ] = Classification::result( $flag ? Classification::DETECTED : Classification::NOT_DETECTED, $this->id() );
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function health() {
		$c = $this->covers();
		return array(
			'status'  => $c ? 'warning' : 'inactive',
			'message' => $c ? __( 'Configured: visitor IP addresses are sent to the configured service.', 'customgeoblock' ) : __( 'Not configured (optional).', 'customgeoblock' ),
			'details' => array(),
		);
	}
}
