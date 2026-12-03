<?php
/**
 * IP2Location / IP2Location LITE BIN database.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Database\DatabaseManager;
use CustomGeoBlock\Geolocation\Ip2LocationBinReader;

defined( 'ABSPATH' ) || exit;

/**
 * Country (DB1) and, for DB3 and above, region name and city.
 * IP2Location regions are names, not ISO 3166-2 codes, so they feed the
 * region_name attribute rather than subdivision conditions.
 */
class Ip2LocationGeoProvider implements GeoProviderInterface {

	const FILE = 'IP2LOCATION.BIN';

	/** @var DatabaseManager */
	private $db;

	/** @var Ip2LocationBinReader|null|false */
	private $reader = false;

	/**
	 * Constructor.
	 *
	 * @param DatabaseManager $db Database manager.
	 */
	public function __construct( DatabaseManager $db ) {
		$this->db = $db;
	}

	/** {@inheritDoc} */
	public function id() {
		return 'ip2location';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'IP2Location LITE / IP2Location (local BIN)', 'customgeoblock' );
	}

	/**
	 * Reader.
	 *
	 * @return Ip2LocationBinReader|null
	 */
	private function reader() {
		if ( false === $this->reader ) {
			$this->reader = null;
			$f            = $this->db->path( self::FILE );
			if ( is_readable( $f ) ) {
				try {
					$this->reader = new Ip2LocationBinReader( $f );
				} catch ( \Throwable $e ) {
					$this->reader = null;
				}
			}
		}
		return $this->reader;
	}

	/** {@inheritDoc} */
	public function capabilities() {
		$r = $this->reader();
		if ( ! $r ) {
			return array();
		}
		return $r->header['dbtype'] >= 3 ? array( 'country', 'continent', 'region_name', 'city' ) : array( 'country', 'continent' );
	}

	/** {@inheritDoc} */
	public function is_available() {
		return null !== $this->reader();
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
		$r = $this->reader();
		if ( ! $r ) {
			return null;
		}
		try {
			$rec = $r->get( $ip );
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( ! $rec || ! preg_match( '/^[A-Z]{2}$/', $rec['country_code'] ) ) {
			return null;
		}
		$out = array( 'country' => $rec['country_code'] );
		if ( $rec['region'] ) {
			$out['region_name'] = $rec['region'];
		}
		if ( $rec['city'] ) {
			$out['city'] = $rec['city'];
		}
		return $out;
	}

	/** {@inheritDoc} */
	public function health() {
		$info = $this->db->file_info( self::FILE );
		if ( ! $info ) {
			return array(
				'status'  => 'inactive',
				'message' => __( 'No IP2Location BIN file installed.', 'customgeoblock' ),
				'details' => array(),
			);
		}
		$r = $this->reader();
		if ( $r ) {
			$info['release'] = $r->date();
			$info['type']    = 'DB' . $r->header['dbtype'];
		}
		return array(
			'status'  => $r ? ( $info['age_days'] > 45 ? 'warning' : 'ok' ) : 'error',
			'message' => $r ? __( 'Database installed.', 'customgeoblock' ) : __( 'The installed file could not be read.', 'customgeoblock' ),
			'details' => array( self::FILE => $info ),
		);
	}

	/** {@inheritDoc} */
	public function license() {
		return __( 'IP2Location LITE is free under CC BY-SA 4.0 and requires the attribution "This site or product includes IP2Location LITE data available from https://lite.ip2location.com". Downloads need a free account token. Not bundled.', 'customgeoblock' );
	}
}
