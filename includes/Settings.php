<?php
/**
 * Plugin settings with a typed schema.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock;

use CustomGeoBlock\Network\IpUtils;

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one autoloaded option. Secrets are stored separately
 * (see Security\Credentials) and never appear here or in exports.
 */
final class Settings {

	const OPTION         = 'customgeoblock_settings';
	const NETWORK_OPTION = 'customgeoblock_network_defaults';
	const EMERGENCY      = 'customgeoblock_emergency';

	/** @var array|null */
	private static $cache;

	/**
	 * Defaults. New installations never block anyone.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General.
			'bypass_roles'            => array( 'administrator' ),
			'preferences_override'    => true,
			'cookie_days'             => 180,
			'protect_woocommerce'     => true,
			'protected_paths'         => array(),
			'redirect_allowed_hosts'  => array(),
			'welcome_continue_bar'    => true,
			'uninstall_delete_data'   => false,
			// IP resolution.
			'trusted_proxies'         => array(),
			'trust_cloudflare'        => false,
			'forward_header'          => 'x-forwarded-for',
			'cloudflare_ranges'       => array(),
			// Geolocation.
			'geo_providers'           => array( 'cloudflare', 'maxmind', 'ip2location', 'http' ),
			'geo_enabled'             => array(
				'cloudflare'  => true,
				'maxmind'     => true,
				'ip2location' => true,
				'http'        => false,
			),
			'maxmind_account_id'      => '',
			'maxmind_editions'        => array( 'GeoLite2-Country', 'GeoLite2-ASN' ),
			'ip2location_package'     => 'DB1LITEBINIPV6',
			'http_provider_url'       => '',
			'http_provider_country'   => 'country_code',
			'http_provider_region'    => '',
			'http_provider_city'      => '',
			'http_provider_asn'       => '',
			'http_provider_timeout'   => 2,
			'auto_update'             => false,
			'update_frequency'        => 'weekly',
			'lookup_cache_ttl'        => 3600,
			// Network classification.
			'tor_enabled'             => false,
			'vpn_lists'               => array(),
			'hosting_asns'            => array(),
			'datacenter_suggests_vpn' => false,
			'proxy_header_heuristic'  => false,
			'anonymous_ip_enabled'    => true,
			'http_network_url'        => '',
			'http_network_vpn_path'   => '',
			'http_network_proxy_path' => '',
			// Restrictions.
			'restrictions'            => array(
				'geo'       => array(
					'mode'          => 'off',
					'countries'     => array(),
					'continents'    => array(),
					'subdivisions'  => array(),
					'unknown'       => 'allow',
					'exception_ips' => array(),
					'paths'         => array(),
					'start'         => '',
					'end'           => '',
				),
				'asn_allow' => array(),
				'asn_block' => array(),
				'response'  => array(
					'status'      => 403,
					'page_id'     => 0,
					'message'     => '',
					'contact_url' => '',
				),
			),
			// Cache.
			'cache_mode'              => 'auto',
			'cloudflare_apo_bypass'   => true,
			// Logging.
			'log_enabled'             => false,
			'log_all_requests'        => false,
			'log_ip'                  => 'none',
			'log_retention_days'      => 30,
			'log_max_rows'            => 100000,
			'stats_enabled'           => false,
			// SEO.
			'sitemap_exclude_noindex' => true,
			'hreflang_exclude_noindex' => true,
			'hreflang_output'         => false,
			'replacement_canonical'   => 'original',
			// Setup.
			'wizard_done'             => false,
		);
	}

	/**
	 * All settings merged with network defaults and plugin defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored  = get_option( self::OPTION, array() );
			$network = is_multisite() ? get_site_option( self::NETWORK_OPTION, array() ) : array();
			$base    = self::defaults();
			if ( is_array( $network ) && $network ) {
				$base = self::merge( $base, $network );
			}
			self::$cache = is_array( $stored ) ? self::merge( $base, $stored ) : $base;
		}
		return self::$cache;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Update settings (partial). Values are sanitised against the schema.
	 *
	 * @param array $values Values.
	 * @return array Sanitised stored settings.
	 */
	public static function update( array $values ) {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $values as $k => $v ) {
			if ( array_key_exists( $k, self::defaults() ) ) {
				$stored[ $k ] = self::sanitize( $k, $v );
			}
		}
		update_option( self::OPTION, $stored, true );
		self::flush();
		do_action( 'customgeoblock_settings_updated', $stored );
		return $stored;
	}

	/**
	 * Replace all stored settings (import / restore).
	 *
	 * @param array $values Values.
	 */
	public static function replace( array $values ) {
		$clean = array();
		foreach ( $values as $k => $v ) {
			if ( array_key_exists( $k, self::defaults() ) ) {
				$clean[ $k ] = self::sanitize( $k, $v );
			}
		}
		update_option( self::OPTION, $clean, true );
		self::flush();
	}

	/**
	 * Clear the runtime cache.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Is enforcement switched off (constant or emergency option)?
	 *
	 * @return bool
	 */
	public static function enforcement_disabled() {
		if ( defined( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT' ) && CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT ) {
			return true;
		}
		return (bool) get_option( self::EMERGENCY, false );
	}

	/**
	 * Recursive merge where stored scalars/lists replace defaults.
	 *
	 * @param array $base     Base.
	 * @param array $override Override.
	 * @return array
	 */
	private static function merge( array $base, array $override ) {
		foreach ( $override as $k => $v ) {
			if ( isset( $base[ $k ] ) && is_array( $base[ $k ] ) && is_array( $v ) && self::is_assoc( $base[ $k ] ) ) {
				$base[ $k ] = self::merge( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/**
	 * Associative array?
	 *
	 * @param array $a Array.
	 * @return bool
	 */
	private static function is_assoc( array $a ) {
		return $a && array_keys( $a ) !== range( 0, count( $a ) - 1 );
	}

	/**
	 * Sanitise a value by key.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function sanitize( $key, $value ) {
		$default = self::defaults()[ $key ];
		switch ( $key ) {
			case 'trusted_proxies':
			case 'cloudflare_ranges':
				return self::ip_list( $value );
			case 'bypass_roles':
				return array_values( array_filter( array_map( 'sanitize_key', self::to_list( $value ) ) ) );
			case 'redirect_allowed_hosts':
				$hosts = array();
				foreach ( self::to_list( $value ) as $h ) {
					$h = strtolower( trim( preg_replace( '#^https?://#i', '', (string) $h ), '/ ' ) );
					if ( preg_match( '/^[a-z0-9.-]+(:\d+)?$/', $h ) ) {
						$hosts[] = $h;
					}
				}
				return array_values( array_unique( $hosts ) );
			case 'protected_paths':
				return array_values(
					array_filter(
						array_map(
							static function ( $p ) {
								$p = trim( (string) $p );
								return '' === $p ? '' : '/' . ltrim( sanitize_text_field( $p ), '/' );
							},
							self::to_list( $value )
						)
					)
				);
			case 'hosting_asns':
				return array_values( array_unique( array_filter( array_map( array( __CLASS__, 'asn' ), self::to_list( $value ) ) ) ) );
			case 'maxmind_editions':
				$allowed = array( 'GeoLite2-Country', 'GeoLite2-City', 'GeoLite2-ASN', 'GeoIP2-Country', 'GeoIP2-City', 'GeoIP2-Anonymous-IP' );
				return array_values( array_intersect( $allowed, self::to_list( $value ) ) );
			case 'geo_providers':
				$known = array_keys( self::defaults()['geo_enabled'] );
				$list  = array_values( array_unique( array_intersect( self::to_list( $value ), $known ) ) );
				return array_values( array_unique( array_merge( $list, $known ) ) );
			case 'geo_enabled':
				$out = array();
				foreach ( $default as $k => $v ) {
					$out[ $k ] = ! empty( $value[ $k ] );
				}
				return $out;
			case 'vpn_lists':
				$out = array();
				foreach ( (array) $value as $row ) {
					$url = isset( $row['url'] ) ? esc_url_raw( trim( (string) $row['url'] ) ) : '';
					$cat = isset( $row['category'] ) && in_array( $row['category'], array( 'vpn', 'proxy', 'datacenter', 'tor' ), true ) ? $row['category'] : 'vpn';
					if ( $url && 0 === stripos( $url, 'https://' ) ) {
						$out[] = array(
							'url'        => $url,
							'category'   => $cat,
							'confidence' => isset( $row['confidence'] ) && 'suspected' === $row['confidence'] ? 'suspected' : 'detected',
						);
					}
				}
				return array_slice( $out, 0, 20 );
			case 'restrictions':
				return self::sanitize_restrictions( is_array( $value ) ? $value : array() );
			case 'forward_header':
				return in_array( $value, array( 'x-forwarded-for', 'x-real-ip', 'forwarded' ), true ) ? $value : $default;
			case 'ip2location_package':
				return preg_match( '/^DB\d{1,2}(LITE)?BIN(IPV6)?$/', (string) $value ) ? (string) $value : $default;
			case 'update_frequency':
				return in_array( $value, array( 'daily', 'weekly', 'monthly' ), true ) ? $value : $default;
			case 'cache_mode':
				return in_array( $value, array( 'auto', 'all', 'off' ), true ) ? $value : $default;
			case 'log_ip':
				return in_array( $value, array( 'none', 'anonymized', 'full' ), true ) ? $value : $default;
			case 'replacement_canonical':
				return in_array( $value, array( 'original', 'none' ), true ) ? $value : $default;
			case 'http_provider_url':
			case 'http_network_url':
				$url = esc_url_raw( trim( (string) $value ) );
				return ( $url && 0 === stripos( $url, 'https://' ) ) ? $url : '';
		}
		if ( is_bool( $default ) ) {
			return (bool) $value;
		}
		if ( is_int( $default ) ) {
			$n = (int) $value;
			$limits = array(
				'cookie_days'           => array( 0, 3650 ),
				'lookup_cache_ttl'      => array( 0, 86400 * 7 ),
				'log_retention_days'    => array( 1, 3650 ),
				'log_max_rows'          => array( 1000, 5000000 ),
				'http_provider_timeout' => array( 1, 10 ),
			);
			if ( isset( $limits[ $key ] ) ) {
				$n = max( $limits[ $key ][0], min( $limits[ $key ][1], $n ) );
			}
			return $n;
		}
		if ( is_string( $default ) ) {
			return sanitize_text_field( (string) $value );
		}
		return $default;
	}

	/**
	 * Sanitise the restrictions block.
	 *
	 * @param array $v Value.
	 * @return array
	 */
	public static function sanitize_restrictions( array $v ) {
		$d   = self::defaults()['restrictions'];
		$geo = isset( $v['geo'] ) && is_array( $v['geo'] ) ? $v['geo'] : array();
		$out = $d;

		$out['geo']['mode']          = isset( $geo['mode'] ) && in_array( $geo['mode'], array( 'off', 'block', 'allow' ), true ) ? $geo['mode'] : 'off';
		$out['geo']['countries']     = self::codes( isset( $geo['countries'] ) ? $geo['countries'] : array(), '/^[A-Z]{2}$/' );
		$out['geo']['continents']    = self::codes( isset( $geo['continents'] ) ? $geo['continents'] : array(), '/^(AF|AN|AS|EU|NA|OC|SA)$/' );
		$out['geo']['subdivisions']  = self::codes( isset( $geo['subdivisions'] ) ? $geo['subdivisions'] : array(), '/^[A-Z]{2}-[A-Z0-9]{1,3}$/' );
		$out['geo']['unknown']       = isset( $geo['unknown'] ) && 'block' === $geo['unknown'] ? 'block' : 'allow';
		$out['geo']['exception_ips'] = self::ip_list( isset( $geo['exception_ips'] ) ? $geo['exception_ips'] : array() );
		$out['geo']['paths']         = array_values( array_filter( array_map( 'sanitize_text_field', self::to_list( isset( $geo['paths'] ) ? $geo['paths'] : array() ) ) ) );
		$out['geo']['start']         = self::datetime_local( isset( $geo['start'] ) ? $geo['start'] : '' );
		$out['geo']['end']           = self::datetime_local( isset( $geo['end'] ) ? $geo['end'] : '' );
		$out['asn_allow']            = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'asn' ), self::to_list( isset( $v['asn_allow'] ) ? $v['asn_allow'] : array() ) ) ) ) );
		$out['asn_block']            = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'asn' ), self::to_list( isset( $v['asn_block'] ) ? $v['asn_block'] : array() ) ) ) ) );
		$resp                        = isset( $v['response'] ) && is_array( $v['response'] ) ? $v['response'] : array();
		$out['response']['status']   = isset( $resp['status'] ) && 451 === (int) $resp['status'] ? 451 : 403;
		$out['response']['page_id']  = isset( $resp['page_id'] ) ? absint( $resp['page_id'] ) : 0;
		$out['response']['message']  = isset( $resp['message'] ) ? wp_kses_post( (string) $resp['message'] ) : '';
		$out['response']['contact_url'] = isset( $resp['contact_url'] ) ? esc_url_raw( (string) $resp['contact_url'] ) : '';
		return $out;
	}

	/**
	 * Normalise "a, b\nc" or arrays into a list of trimmed strings.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	public static function to_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,]+/', $value );
		}
		$out = array();
		foreach ( (array) $value as $item ) {
			if ( is_scalar( $item ) ) {
				$item = trim( (string) $item );
				if ( '' !== $item ) {
					$out[] = $item;
				}
			}
		}
		return $out;
	}

	/**
	 * Valid IP/range specs only, canonicalised.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	public static function ip_list( $value ) {
		$out = array();
		foreach ( self::to_list( $value ) as $spec ) {
			$r = IpUtils::parse_range( $spec );
			if ( $r ) {
				$out[] = $r['spec'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Upper-cased codes matching a pattern.
	 *
	 * @param mixed  $value   Value.
	 * @param string $pattern Regex.
	 * @return string[]
	 */
	public static function codes( $value, $pattern ) {
		$out = array();
		foreach ( self::to_list( $value ) as $c ) {
			$c = strtoupper( $c );
			if ( preg_match( $pattern, $c ) ) {
				$out[] = $c;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Parse "AS13335" or "13335".
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	public static function asn( $v ) {
		$n = (int) preg_replace( '/^AS/i', '', trim( (string) $v ) );
		return ( $n > 0 && $n < 4294967296 ) ? $n : 0;
	}

	/**
	 * Y-m-d\TH:i or ''.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	public static function datetime_local( $v ) {
		$v = trim( (string) $v );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2})?/', $v, $m ) ) {
			return str_replace( ' ', 'T', strlen( $m[0] ) === 10 ? $m[0] . 'T00:00' : $m[0] );
		}
		return '';
	}
}
