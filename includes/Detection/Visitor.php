<?php
/**
 * Lazily resolved visitor attributes.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Holds visitor attributes. Expensive attributes (geolocation, network
 * classification) are resolved on first use only, so rules that never look at
 * them cost nothing. A null value always means "unknown", never a guess.
 *
 * Keys: ip, ip_info, country, continent, subdivisions, city, asn,
 * network_provider, geo_provider, languages (LanguageTag[]), accept_language,
 * pref_language, pref_region, pref_original, vpn, proxy, tor, datacenter
 * (each Classification::result array), logged_in, roles, cookies, returning,
 * now (DateTimeImmutable).
 */
final class Visitor {

	/** @var array */
	private $values;

	/** @var callable[] */
	private $loaders;

	/** @var string[] Keys that were actually read (for cache-variance decisions). */
	private $read = array();

	/**
	 * Constructor.
	 *
	 * @param array      $values  Known values.
	 * @param callable[] $loaders key => callable(Visitor): mixed.
	 */
	public function __construct( array $values, array $loaders = array() ) {
		$this->values  = $values;
		$this->loaders = $loaders;
	}

	/**
	 * Get an attribute (null = unknown).
	 *
	 * @param string $key Attribute.
	 * @return mixed
	 */
	public function get( $key ) {
		$this->read[ $key ] = true;
		if ( ! array_key_exists( $key, $this->values ) ) {
			$this->values[ $key ] = isset( $this->loaders[ $key ] ) ? call_user_func( $this->loaders[ $key ], $this ) : null;
		}
		return $this->values[ $key ];
	}

	/**
	 * Whether a value is already known without triggering a loader.
	 *
	 * @param string $key Attribute.
	 * @return bool
	 */
	public function has_loaded( $key ) {
		return array_key_exists( $key, $this->values );
	}

	/**
	 * Override a value.
	 *
	 * @param string $key   Attribute.
	 * @param mixed  $value Value.
	 */
	public function set( $key, $value ) {
		$this->values[ $key ] = $value;
	}

	/**
	 * Attributes that were read.
	 *
	 * @return string[]
	 */
	public function read_keys() {
		return array_keys( $this->read );
	}

	/**
	 * Snapshot of resolved attributes for diagnostics.
	 *
	 * @return array
	 */
	public function snapshot() {
		$out = array();
		foreach ( $this->values as $k => $v ) {
			if ( 'languages' === $k ) {
				$v = array_map(
					static function ( $t ) {
						return $t->tag . ';q=' . $t->q;
					},
					(array) $v
				);
			} elseif ( $v instanceof \DateTimeInterface ) {
				$v = $v->format( 'c' );
			} elseif ( 'cookies' === $k ) {
				$v = array_keys( (array) $v );
			}
			$out[ $k ] = $v;
		}
		return $out;
	}
}
