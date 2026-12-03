<?php
/**
 * Geographic detection across providers in priority order.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Geolocation;

use CustomGeoBlock\Providers\GeoProviderInterface;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Asks providers in the configured order; for each attribute the first
 * provider that knows it wins. Continent is derived from the country when no
 * provider supplied it. Nothing is ever fabricated: attributes nobody knows
 * remain null.
 */
class GeoResolver {

	const FIELDS = array( 'country', 'continent', 'subdivisions', 'region_name', 'city', 'asn', 'network_provider' );

	/** @var GeoProviderInterface[] */
	private $providers = array();

	/**
	 * Register a provider.
	 *
	 * @param GeoProviderInterface $p Provider.
	 */
	public function add( GeoProviderInterface $p ) {
		$this->providers[ $p->id() ] = $p;
	}

	/**
	 * Providers in priority order.
	 *
	 * @return GeoProviderInterface[]
	 */
	public function providers() {
		$order = (array) Settings::get( 'geo_providers', array() );
		$out   = array();
		foreach ( $order as $id ) {
			if ( isset( $this->providers[ $id ] ) ) {
				$out[ $id ] = $this->providers[ $id ];
			}
		}
		foreach ( $this->providers as $id => $p ) {
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $p;
			}
		}
		return $out;
	}

	/**
	 * Is a provider enabled by the administrator?
	 *
	 * @param string $id Provider id.
	 * @return bool
	 */
	public function enabled( $id ) {
		$enabled = (array) Settings::get( 'geo_enabled', array() );
		return ! array_key_exists( $id, $enabled ) || ! empty( $enabled[ $id ] );
	}

	/**
	 * Resolve geography for an IP.
	 *
	 * @param string|null $ip      Address.
	 * @param array       $context server, via_cloudflare.
	 * @return array Fields (null = unknown) plus "sources" => field => provider id.
	 */
	public function lookup( $ip, array $context ) {
		$out = array_fill_keys( self::FIELDS, null );
		$out['sources'] = array();
		$out['errors']  = array();
		if ( ! $ip ) {
			return $out;
		}
		$cache_key = 'geo_' . md5( get_option( 'customgeoblock_data_version', 0 ) . '|' . $ip . '|' . ( empty( $context['via_cloudflare'] ) ? '' : 'cf' ) );
		$ttl       = (int) Settings::get( 'lookup_cache_ttl', 3600 );
		// Cloudflare headers are per request; do not serve cached CF data to another request.
		$cacheable = $ttl > 0 && empty( $context['via_cloudflare'] );
		if ( $cacheable ) {
			$cached = wp_cache_get( $cache_key, 'customgeoblock' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		foreach ( $this->providers() as $id => $p ) {
			if ( ! $this->enabled( $id ) || ! $p->is_available() ) {
				continue;
			}
			$missing = array_filter(
				array_intersect( $p->capabilities(), self::FIELDS ),
				static function ( $f ) use ( $out ) {
					return null === $out[ $f ];
				}
			);
			if ( ! $missing ) {
				continue;
			}
			// External services are only asked for what local providers could not answer.
			if ( $p->is_external() && null !== $out['country'] ) {
				continue;
			}
			try {
				$rec = $p->lookup( $ip, $context );
			} catch ( \Throwable $e ) {
				$out['errors'][ $id ] = $e->getMessage();
				continue;
			}
			if ( ! is_array( $rec ) ) {
				continue;
			}
			foreach ( self::FIELDS as $f ) {
				if ( null === $out[ $f ] && isset( $rec[ $f ] ) && '' !== $rec[ $f ] && array() !== $rec[ $f ] ) {
					$out[ $f ]             = $rec[ $f ];
					$out['sources'][ $f ] = $id;
				}
			}
		}
		if ( null === $out['continent'] && null !== $out['country'] ) {
			$c = self::country_continent( $out['country'] );
			if ( $c ) {
				$out['continent']            = $c;
				$out['sources']['continent'] = 'derived';
			}
		}
		/**
		 * Filter the resolved geography (e.g. to add a custom provider).
		 *
		 * @param array  $out     Result.
		 * @param string $ip      Address.
		 * @param array  $context Context.
		 */
		$out = apply_filters( 'customgeoblock_geo_lookup', $out, $ip, $context );
		if ( $cacheable ) {
			wp_cache_set( $cache_key, $out, 'customgeoblock', $ttl );
		}
		return $out;
	}

	/**
	 * Countries data.
	 *
	 * @return array code => [name, continent]
	 */
	public static function countries() {
		static $data;
		if ( null === $data ) {
			$data = require CUSTOMGEOBLOCK_DIR . 'includes/Data/countries.php';
		}
		return $data;
	}

	/**
	 * Continent of a country.
	 *
	 * @param string $cc Code.
	 * @return string|null
	 */
	public static function country_continent( $cc ) {
		$c = self::countries();
		return isset( $c[ $cc ] ) ? $c[ $cc ][1] : null;
	}

	/**
	 * Localised country name when the intl extension is present.
	 *
	 * @param string $cc Code.
	 * @return string
	 */
	public static function country_name( $cc ) {
		$c = self::countries();
		if ( class_exists( '\Locale' ) && function_exists( 'determine_locale' ) ) {
			$name = \Locale::getDisplayRegion( '-' . $cc, determine_locale() );
			if ( $name && $name !== $cc ) {
				return $name;
			}
		}
		return isset( $c[ $cc ] ) ? $c[ $cc ][0] : $cc;
	}

	/**
	 * Continent labels.
	 *
	 * @return array
	 */
	public static function continents() {
		return array(
			'AF' => __( 'Africa', 'customgeoblock' ),
			'AN' => __( 'Antarctica', 'customgeoblock' ),
			'AS' => __( 'Asia', 'customgeoblock' ),
			'EU' => __( 'Europe', 'customgeoblock' ),
			'NA' => __( 'North America', 'customgeoblock' ),
			'OC' => __( 'Oceania', 'customgeoblock' ),
			'SA' => __( 'South America', 'customgeoblock' ),
		);
	}
}
