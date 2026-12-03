<?php
/**
 * MaxMind GeoLite2 / GeoIP2 local databases.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Providers;

use CustomGeoBlock\Database\DatabaseManager;
use CustomGeoBlock\Geolocation\MmdbReader;

defined( 'ABSPATH' ) || exit;

/**
 * Looks up City (preferred) or Country databases plus the ASN database.
 */
class MaxMindGeoProvider implements GeoProviderInterface {

	/** @var DatabaseManager */
	private $db;

	/** @var MmdbReader[] */
	private $readers = array();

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
		return 'maxmind';
	}

	/** {@inheritDoc} */
	public function label() {
		return __( 'MaxMind GeoLite2 / GeoIP2 (local)', 'customgeoblock' );
	}

	/**
	 * Location database file, City first.
	 *
	 * @return string|null
	 */
	private function location_file() {
		foreach ( array( 'GeoIP2-City', 'GeoLite2-City', 'GeoIP2-Country', 'GeoLite2-Country' ) as $edition ) {
			$f = $this->db->path( $edition . '.mmdb' );
			if ( is_readable( $f ) ) {
				return $f;
			}
		}
		return null;
	}

	/**
	 * Reader (memoised).
	 *
	 * @param string $file File.
	 * @return MmdbReader|null
	 */
	private function reader( $file ) {
		if ( ! $file ) {
			return null;
		}
		if ( ! isset( $this->readers[ $file ] ) ) {
			try {
				$this->readers[ $file ] = new MmdbReader( $file );
			} catch ( \Throwable $e ) {
				return null;
			}
		}
		return $this->readers[ $file ];
	}

	/** {@inheritDoc} */
	public function capabilities() {
		$caps = array();
		$loc  = $this->location_file();
		if ( $loc ) {
			$caps = array( 'country', 'continent' );
			if ( false !== stripos( $loc, 'City' ) ) {
				$caps = array_merge( $caps, array( 'subdivisions', 'city' ) );
			}
		}
		if ( is_readable( $this->db->path( 'GeoLite2-ASN.mmdb' ) ) ) {
			$caps[] = 'asn';
			$caps[] = 'network_provider';
		}
		return $caps;
	}

	/** {@inheritDoc} */
	public function is_available() {
		return (bool) $this->capabilities();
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
		$out = array();
		$r   = $this->reader( $this->location_file() );
		if ( $r ) {
			try {
				$rec = $r->get( $ip );
			} catch ( \Throwable $e ) {
				$rec = null;
			}
			if ( is_array( $rec ) ) {
				if ( ! empty( $rec['country']['iso_code'] ) ) {
					$out['country'] = strtoupper( $rec['country']['iso_code'] );
				}
				if ( ! empty( $rec['continent']['code'] ) ) {
					$out['continent'] = strtoupper( $rec['continent']['code'] );
				}
				if ( ! empty( $rec['subdivisions'] ) && ! empty( $out['country'] ) ) {
					foreach ( (array) $rec['subdivisions'] as $sub ) {
						if ( ! empty( $sub['iso_code'] ) ) {
							$out['subdivisions'][] = $out['country'] . '-' . strtoupper( $sub['iso_code'] );
						}
					}
					if ( ! empty( $rec['subdivisions'][0]['names']['en'] ) ) {
						$out['region_name'] = $rec['subdivisions'][0]['names']['en'];
					}
				}
				if ( ! empty( $rec['city']['names']['en'] ) ) {
					$out['city'] = $rec['city']['names']['en'];
				}
			}
		}
		$asn = $this->reader( is_readable( $this->db->path( 'GeoLite2-ASN.mmdb' ) ) ? $this->db->path( 'GeoLite2-ASN.mmdb' ) : null );
		if ( $asn ) {
			try {
				$rec = $asn->get( $ip );
			} catch ( \Throwable $e ) {
				$rec = null;
			}
			if ( ! empty( $rec['autonomous_system_number'] ) ) {
				$out['asn'] = (int) $rec['autonomous_system_number'];
			}
			if ( ! empty( $rec['autonomous_system_organization'] ) ) {
				$out['network_provider'] = (string) $rec['autonomous_system_organization'];
			}
		}
		return $out ? $out : null;
	}

	/** {@inheritDoc} */
	public function health() {
		$files = array();
		foreach ( array( 'GeoIP2-City', 'GeoLite2-City', 'GeoIP2-Country', 'GeoLite2-Country', 'GeoLite2-ASN', 'GeoIP2-Anonymous-IP' ) as $e ) {
			$info = $this->db->file_info( $e . '.mmdb' );
			if ( $info ) {
				$files[ $e ] = $info;
			}
		}
		if ( ! $files ) {
			return array(
				'status'  => 'inactive',
				'message' => __( 'No MaxMind database installed. Add a free GeoLite2 licence key or upload a .mmdb file.', 'customgeoblock' ),
				'details' => array(),
			);
		}
		$old = false;
		foreach ( $files as $f ) {
			if ( $f['age_days'] > 30 ) {
				$old = true;
			}
		}
		return array(
			'status'  => $old ? 'warning' : 'ok',
			'message' => $old ? __( 'A database is older than 30 days. The GeoLite2 EULA requires replacing databases within 30 days of a new release; update it.', 'customgeoblock' ) : __( 'Databases installed.', 'customgeoblock' ),
			'details' => $files,
		);
	}

	/** {@inheritDoc} */
	public function license() {
		return __( 'GeoLite2 is free with a MaxMind account and licence key under the GeoLite2 EULA (attribution required; databases must be kept up to date and may not be redistributed). CustomGeoBlock never bundles them. GeoIP2 databases are commercial.', 'customgeoblock' );
	}
}
