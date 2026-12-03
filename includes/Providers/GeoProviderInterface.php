<?php
/**
 * Geographic detection provider contract.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * A provider returns a normalised record. Every key is optional; a missing or
 * null value means "unknown" and is never guessed:
 *   country (ISO 3166-1 alpha-2), continent (AF|AN|AS|EU|NA|OC|SA),
 *   subdivisions (ISO 3166-2 codes like "US-CA"), region_name, city,
 *   asn (int), network_provider (string).
 */
interface GeoProviderInterface {

	/**
	 * Stable id (e.g. "maxmind").
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Attributes this provider can supply right now.
	 *
	 * @return string[]
	 */
	public function capabilities();

	/**
	 * Configured and usable?
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Does the lookup send the visitor IP to a third party?
	 *
	 * @return bool
	 */
	public function is_external();

	/**
	 * Look up an IP.
	 *
	 * @param string $ip      Normalised address.
	 * @param array  $context Request context: server (array), via_cloudflare (bool).
	 * @return array|null Normalised record or null.
	 */
	public function lookup( $ip, array $context );

	/**
	 * Health for the admin screen.
	 *
	 * @return array { status: ok|warning|error|inactive, message: string, details: array }
	 */
	public function health();

	/**
	 * Licence / attribution summary.
	 *
	 * @return string
	 */
	public function license();
}
