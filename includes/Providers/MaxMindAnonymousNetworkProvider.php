<?php
/**
 * MaxMind GeoIP2 Anonymous IP database (commercial, optional).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Database\DatabaseManager;
use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Geolocation\MmdbReader;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Maps is_anonymous_vpn / is_public_proxy / is_residential_proxy /
 * is_tor_exit_node / is_hosting_provider to classifications. Addresses not in
 * the database are "not detected" for all four categories.
 */
class MaxMindAnonymousNetworkProvider implements NetworkProviderInterface {

	const FILE = 'GeoIP2-Anonymous-IP.mmdb';

	/** @var DatabaseManager */
	private $db;

	/** @var MmdbReader|null|false */
	private $reader = false;

	/**
	 * Constructor.
	 *
	 * @param DatabaseManager $db Manager.
	 */
	public function __construct( DatabaseManager $db ) {
		$this->db = $db;
	}

	/** {@inheritDoc} */
	public function id() {
		return 'maxmind_anonymous';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'MaxMind GeoIP2 Anonymous IP (commercial database, optional)', 'customgeoblock' );
	}

	/**
	 * Reader.
	 *
	 * @return MmdbReader|null
	 */
	private function reader() {
		if ( false === $this->reader ) {
			$this->reader = null;
			$f            = $this->db->path( self::FILE );
			if ( Settings::get( 'anonymous_ip_enabled' ) && is_readable( $f ) ) {
				try {
					$this->reader = new MmdbReader( $f );
				} catch ( \Throwable $e ) {
					$this->reader = null;
				}
			}
		}
		return $this->reader;
	}

	/** {@inheritDoc} */
	public function covers() {
		return $this->reader() ? array( 'vpn', 'proxy', 'tor', 'datacenter' ) : array();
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
		$r = $this->reader();
		if ( ! $r ) {
			return array();
		}
		try {
			$rec = (array) $r->get( $ip );
		} catch ( \Throwable $e ) {
			return array();
		}
		$id  = $this->id();
		$res = static function ( $flag, $detail = null ) use ( $id ) {
			return Classification::result( $flag ? Classification::DETECTED : Classification::NOT_DETECTED, $id, $flag ? $detail : null );
		};
		$proxy = ! empty( $rec['is_public_proxy'] ) || ! empty( $rec['is_residential_proxy'] );
		return array(
			'vpn'        => $res( ! empty( $rec['is_anonymous_vpn'] ), 'is_anonymous_vpn' ),
			'proxy'      => $res( $proxy, ! empty( $rec['is_residential_proxy'] ) ? 'is_residential_proxy' : 'is_public_proxy' ),
			'tor'        => $res( ! empty( $rec['is_tor_exit_node'] ), 'is_tor_exit_node' ),
			'datacenter' => $res( ! empty( $rec['is_hosting_provider'] ), 'is_hosting_provider' ),
		);
	}

	/** {@inheritDoc} */
	public function health() {
		$info = $this->db->file_info( self::FILE );
		return array(
			'status'  => $info ? ( $this->reader() ? 'ok' : 'error' ) : 'inactive',
			'message' => $info ? __( 'Database installed.', 'customgeoblock' ) : __( 'Not installed (commercial MaxMind product; optional).', 'customgeoblock' ),
			'details' => $info ? array( self::FILE => $info ) : array(),
		);
	}
}
