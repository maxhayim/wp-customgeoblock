<?php
/**
 * Optional third-party HTTP JSON geolocation service.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Security\Credentials;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Generic adapter for services that answer GET https://…/{ip} with JSON.
 * Disabled by default: it sends visitor IP addresses to a third party.
 * URL placeholders: {ip}, {key} (secret stored encrypted).
 */
class HttpJsonGeoProvider implements GeoProviderInterface {

	/** {@inheritDoc} */
	public function id() {
		return 'http';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'Third-party HTTP JSON service (optional)', 'customgeoblock' );
	}

	/** {@inheritDoc} */
	public function capabilities() {
		if ( ! $this->is_available() ) {
			return array();
		}
		$caps = array( 'country', 'continent' );
		if ( Settings::get( 'http_provider_region' ) ) {
			$caps[] = 'subdivisions';
		}
		if ( Settings::get( 'http_provider_city' ) ) {
			$caps[] = 'city';
		}
		if ( Settings::get( 'http_provider_asn' ) ) {
			$caps[] = 'asn';
		}
		return $caps;
	}

	/** {@inheritDoc} */
	public function is_available() {
		$url = (string) Settings::get( 'http_provider_url' );
		return '' !== $url && false !== strpos( $url, '{ip}' );
	}

	/** {@inheritDoc} */
	public function is_external() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $ip      Normalised address.
	 * @param array  $context Request context: server (array), via_cloudflare (bool).
	 * @return array|null Normalised record or null.
	 */
	public function lookup( $ip, array $context ) {
		$data = self::fetch_json( (string) Settings::get( 'http_provider_url' ), $ip, (int) Settings::get( 'http_provider_timeout', 2 ) );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$out = array();
		$cc  = self::path( $data, (string) Settings::get( 'http_provider_country' ) );
		if ( is_string( $cc ) && preg_match( '/^[A-Za-z]{2}$/', $cc ) ) {
			$out['country'] = strtoupper( $cc );
		}
		$region = self::path( $data, (string) Settings::get( 'http_provider_region' ) );
		if ( isset( $out['country'] ) && is_string( $region ) && preg_match( '/^[A-Za-z0-9]{1,3}$/', $region ) ) {
			$out['subdivisions'] = array( $out['country'] . '-' . strtoupper( $region ) );
		}
		$city = self::path( $data, (string) Settings::get( 'http_provider_city' ) );
		if ( is_string( $city ) && '' !== $city ) {
			$out['city'] = sanitize_text_field( $city );
		}
		$asn = self::path( $data, (string) Settings::get( 'http_provider_asn' ) );
		if ( null !== $asn && Settings::asn( $asn ) ) {
			$out['asn'] = Settings::asn( $asn );
		}
		return $out ? $out : null;
	}

	/**
	 * GET JSON from a templated HTTPS URL with SSRF protection.
	 *
	 * @param string $template URL with {ip} / {key}.
	 * @param string $ip       Address.
	 * @param int    $timeout  Seconds.
	 * @return array|null
	 */
	public static function fetch_json( $template, $ip, $timeout ) {
		if ( 0 !== stripos( $template, 'https://' ) ) {
			return null;
		}
		$url  = str_replace( array( '{ip}', '{key}' ), array( rawurlencode( $ip ), rawurlencode( Credentials::get( 'http_provider_key' ) ) ), $template );
		$resp = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => max( 1, min( 10, $timeout ) ),
				'redirection' => 0,
				'user-agent'  => 'CustomGeoBlock/' . CUSTOMGEOBLOCK_VERSION,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return null;
		}
		$body = wp_remote_retrieve_body( $resp );
		if ( strlen( $body ) > 65536 ) {
			return null;
		}
		$data = json_decode( $body, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Dot-path accessor ("location.country.code").
	 *
	 * @param array  $data Data.
	 * @param string $path Path.
	 * @return mixed
	 */
	public static function path( array $data, $path ) {
		if ( '' === $path ) {
			return null;
		}
		$cur = $data;
		foreach ( explode( '.', $path ) as $seg ) {
			if ( ! is_array( $cur ) || ! array_key_exists( $seg, $cur ) ) {
				return null;
			}
			$cur = $cur[ $seg ];
		}
		return is_scalar( $cur ) ? $cur : null;
	}

	/** {@inheritDoc} */
	public function health() {
		if ( ! $this->is_available() ) {
			return array(
				'status'  => 'inactive',
				'message' => __( 'Not configured (optional).', 'customgeoblock' ),
				'details' => array(),
			);
		}
		$host = wp_parse_url( (string) Settings::get( 'http_provider_url' ), PHP_URL_HOST );
		return array(
			'status'  => 'warning',
			/* translators: %s: host name */
			'message' => sprintf( __( 'Configured: visitor IP addresses are sent to %s for lookups not answered by local providers. Disclose this in your privacy policy.', 'customgeoblock' ), $host ),
			'details' => array(),
		);
	}

	/** {@inheritDoc} */
	public function license() {
		return __( 'Governed by the terms of the service you configure.', 'customgeoblock' );
	}
}
