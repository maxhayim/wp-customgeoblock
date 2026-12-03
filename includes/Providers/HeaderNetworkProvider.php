<?php
/**
 * Request-header signals (Cloudflare Tor country, proxy headers).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * - Cloudflare sets CF-IPCountry: T1 for Tor exit nodes (trusted only when the
 *   request came through Cloudflare): tor = detected.
 * - Optional heuristic: proxy headers (Via, X-Forwarded-For…) sent by an
 *   untrusted client suggest an intermediate proxy: proxy = suspected. Off by
 *   default; it never yields "detected" and never "not detected".
 */
class HeaderNetworkProvider implements NetworkProviderInterface {

	/** {@inheritDoc} */
	public function id() {
		return 'headers';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'Request headers (Cloudflare Tor flag, optional proxy-header heuristic)', 'customgeoblock' );
	}

	/** {@inheritDoc} */
	public function covers() {
		return array();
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
		$s   = isset( $context['server'] ) ? (array) $context['server'] : array();
		$out = array();
		if ( ! empty( $context['via_cloudflare'] ) && isset( $s['HTTP_CF_IPCOUNTRY'] ) && 'T1' === strtoupper( (string) $s['HTTP_CF_IPCOUNTRY'] ) ) {
			$out['tor'] = Classification::result( Classification::DETECTED, 'cloudflare', 'CF-IPCountry: T1' );
		}
		if ( Settings::get( 'proxy_header_heuristic' ) && empty( $context['peer_trusted'] ) ) {
			foreach ( array( 'HTTP_VIA', 'HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED', 'HTTP_X_PROXY_ID', 'HTTP_PROXY_CONNECTION' ) as $h ) {
				if ( ! empty( $s[ $h ] ) ) {
					$out['proxy'] = Classification::result( Classification::SUSPECTED, $this->id(), str_replace( 'HTTP_', '', $h ) . ' header from an untrusted client' );
					break;
				}
			}
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function health() {
		return array(
			'status'  => Settings::get( 'trust_cloudflare' ) || Settings::get( 'proxy_header_heuristic' ) ? 'ok' : 'inactive',
			'message' => __( 'Evidence from request headers only; never conclusive on its own.', 'customgeoblock' ),
			'details' => array(),
		);
	}
}
