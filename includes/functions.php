<?php
/**
 * Public PHP API (documented in docs/api.md).
 *
 * @package CustomGeoBlock
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'customgeoblock' ) ) {
	/**
	 * Plugin service container.
	 *
	 * @return \CustomGeoBlock\Plugin
	 */
	function customgeoblock() {
		return \CustomGeoBlock\Plugin::instance();
	}
}

if ( ! function_exists( 'customgeoblock_visitor' ) ) {
	/**
	 * Detected attributes of the current visitor (null values are unknown).
	 * Calling this performs geolocation and network lookups if they have not
	 * happened yet.
	 *
	 * @return array country, continent, subdivisions, city, asn, languages, vpn, proxy, tor, datacenter…
	 */
	function customgeoblock_visitor() {
		$v = customgeoblock()->request_handler()->visitor();
		foreach ( array( 'country', 'continent', 'subdivisions', 'city', 'asn', 'network_provider', 'languages', 'vpn', 'proxy', 'tor', 'datacenter', 'pref_language', 'pref_region' ) as $k ) {
			$v->get( $k );
		}
		$snap = $v->snapshot();
		unset( $snap['ip_info'], $snap['cookies'], $snap['geo'], $snap['net'] );
		return $snap;
	}
}

if ( ! function_exists( 'customgeoblock_selector' ) ) {
	/**
	 * Render the language / region selector.
	 *
	 * @param array $args type (language|region|both), languages (csv), regions (csv), style (list|dropdown), show_original (bool).
	 * @return string HTML.
	 */
	function customgeoblock_selector( $args = array() ) {
		return \CustomGeoBlock\Frontend\Selector::render( (array) $args );
	}
}

if ( ! function_exists( 'customgeoblock_enforcement_disabled' ) ) {
	/**
	 * Whether rule enforcement is switched off (emergency mode or constant).
	 *
	 * @return bool
	 */
	function customgeoblock_enforcement_disabled() {
		return \CustomGeoBlock\Settings::enforcement_disabled();
	}
}
