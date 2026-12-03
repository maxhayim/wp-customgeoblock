<?php
/**
 * Cloudflare IP geolocation headers.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads CF-IPCountry (always sent when IP Geolocation is on) and, when the
 * "Add visitor location headers" Managed Transform is enabled, CF-IPContinent,
 * CF-Region-Code and CF-IPCity. Headers are only trusted when the request
 * reached WordPress through a verified Cloudflare address.
 */
class CloudflareGeoProvider implements GeoProviderInterface {

	/** {@inheritDoc} */
	public function id() {
		return 'cloudflare';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'Cloudflare geolocation headers', 'customgeoblock' );
	}

	/** {@inheritDoc} */
	public function capabilities() {
		return array( 'country', 'continent', 'subdivisions', 'city' );
	}

	/** {@inheritDoc} */
	public function is_available() {
		return (bool) Settings::get( 'trust_cloudflare' );
	}

	/** {@inheritDoc} */
	public function is_external() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $ip      Normalised address.
	 * @param array  $context Request context: server (array), via_cloudflare (bool).
	 * @return array|null Normalised record or null.
	 */
	public function lookup( $ip, array $context ) {
		if ( empty( $context['via_cloudflare'] ) ) {
			return null;
		}
		$s  = isset( $context['server'] ) ? (array) $context['server'] : array();
		$cc = isset( $s['HTTP_CF_IPCOUNTRY'] ) ? strtoupper( substr( (string) $s['HTTP_CF_IPCOUNTRY'], 0, 2 ) ) : '';
		// XX = unknown, T1 = Tor (reported by the Tor provider, not as a country).
		if ( ! preg_match( '/^[A-Z]{2}$/', $cc ) || in_array( $cc, array( 'XX', 'T1' ), true ) ) {
			$cc = '';
		}
		$out = array();
		if ( $cc ) {
			$out['country'] = $cc;
		}
		if ( ! empty( $s['HTTP_CF_IPCONTINENT'] ) && preg_match( '/^(AF|AN|AS|EU|NA|OC|SA)$/', (string) $s['HTTP_CF_IPCONTINENT'] ) ) {
			$out['continent'] = (string) $s['HTTP_CF_IPCONTINENT'];
		}
		if ( $cc && ! empty( $s['HTTP_CF_REGION_CODE'] ) && preg_match( '/^[A-Z0-9]{1,3}$/', (string) $s['HTTP_CF_REGION_CODE'] ) ) {
			$out['subdivisions'] = array( $cc . '-' . $s['HTTP_CF_REGION_CODE'] );
		}
		if ( ! empty( $s['HTTP_CF_IPCITY'] ) ) {
			$out['city'] = sanitize_text_field( rawurldecode( (string) $s['HTTP_CF_IPCITY'] ) );
		}
		return $out ? $out : null;
	}

	/** {@inheritDoc} */
	public function health() {
		if ( ! $this->is_available() ) {
			return array(
				'status'  => 'inactive',
				'message' => __( 'Enable "Trust Cloudflare" under Settings → Visitor IP if this site is behind Cloudflare.', 'customgeoblock' ),
				'details' => array(),
			);
		}
		return array(
			'status'  => 'ok',
			'message' => __( 'Used for requests that arrive from Cloudflare addresses.', 'customgeoblock' ),
			'details' => array(),
		);
	}

	/** {@inheritDoc} */
	public function license() {
		return __( 'Part of your Cloudflare plan; no extra licence. Region and city need the "Add visitor location headers" Managed Transform.', 'customgeoblock' );
	}
}
