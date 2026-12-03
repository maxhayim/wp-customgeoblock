<?php
/**
 * Network classification provider contract.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Classifies an IP for the categories it covers (vpn, proxy, tor, datacenter).
 * For a covered category the provider returns detected, suspected or
 * not_detected; categories it does not cover stay unknown.
 */
interface NetworkProviderInterface {

	/**
	 * Stable id.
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
	 * Categories covered right now (subset of vpn, proxy, tor, datacenter).
	 *
	 * @return string[]
	 */
	public function covers();

	/**
	 * Does the lookup send the visitor IP to a third party?
	 *
	 * @return bool
	 */
	public function is_external();

	/**
	 * Classify.
	 *
	 * @param string $ip      Address.
	 * @param array  $context server, via_cloudflare, geo (array).
	 * @return array category => Classification::result().
	 */
	public function classify( $ip, array $context );

	/**
	 * Health.
	 *
	 * @return array
	 */
	public function health();
}
