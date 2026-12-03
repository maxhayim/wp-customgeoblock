<?php
namespace CustomGeoBlock\Tests\Unit;

use CustomGeoBlock\Geolocation\Ip2LocationBinReader;
use CustomGeoBlock\Geolocation\MmdbReader;
use CustomGeoBlock\Tests\Support\Ip2LocationWriter;
use CustomGeoBlock\Tests\Support\MmdbWriter;
use PHPUnit\Framework\TestCase;

class GeoDatabaseTest extends TestCase {

	private static $dir;

	public static function setUpBeforeClass(): void {
		self::$dir = sys_get_temp_dir() . '/cgb-tests-' . getmypid();
		@mkdir( self::$dir );
	}

	private function mmdb() {
		$path = self::$dir . '/city.mmdb';
		$w    = new MmdbWriter();
		$w->insert( '203.0.113.0/24', array( 'country' => array( 'iso_code' => 'CN', 'names' => array( 'en' => 'China' ) ), 'continent' => array( 'code' => 'AS' ), 'subdivisions' => array( 'list', array( array( 'iso_code' => 'GD' ) ) ), 'city' => array( 'names' => array( 'en' => 'Shenzhen' ) ) ) );
		$w->insert( '198.51.100.0/25', array( 'country' => array( 'iso_code' => 'US' ), 'continent' => array( 'code' => 'NA' ), 'is_anycast' => array( 'bool', true ) ) );
		$w->insert( '2001:db8:1::/48', array( 'country' => array( 'iso_code' => 'TW' ), 'continent' => array( 'code' => 'AS' ), 'location' => array( 'latitude' => array( 'double', 25.03 ) ) ) );
		$w->write( $path );
		return $path;
	}

	public function test_mmdb_lookups() {
		$r = new MmdbReader( $this->mmdb() );
		$this->assertSame( 'CGB-Test-City', $r->type() );
		$this->assertSame( 1700000000, $r->build_epoch() );
		$cn = $r->get( '203.0.113.77' );
		$this->assertSame( 'CN', $cn['country']['iso_code'] );
		$this->assertSame( 'GD', $cn['subdivisions'][0]['iso_code'] );
		$this->assertSame( 'Shenzhen', $cn['city']['names']['en'] );
		$us = $r->get( '198.51.100.1' );
		$this->assertSame( 'US', $us['country']['iso_code'], 'repeated key read through pointer' );
		$this->assertTrue( $us['is_anycast'] );
		$this->assertNull( $r->get( '198.51.100.200' ), 'outside /25' );
		$tw = $r->get( '2001:db8:1:ffff::1' );
		$this->assertSame( 'TW', $tw['country']['iso_code'] );
		$this->assertEqualsWithDelta( 25.03, $tw['location']['latitude'], 0.0001 );
		$this->assertSame( 'CN', $r->get( '::ffff:203.0.113.1' )['country']['iso_code'] );
		$this->assertNull( $r->get( 'not an ip' ) );
		$this->assertTrue( MmdbReader::validate( $this->mmdb(), 'City' ) );
		$this->assertIsString( MmdbReader::validate( $this->mmdb(), 'ASN' ) );
	}

	public function test_mmdb_rejects_invalid_and_truncated_files() {
		$bad = self::$dir . '/bad.mmdb';
		file_put_contents( $bad, str_repeat( 'x', 1000 ) );
		$this->assertIsString( MmdbReader::validate( $bad ) );
		$good = file_get_contents( $this->mmdb() );
		$trunc = self::$dir . '/trunc.mmdb';
		file_put_contents( $trunc, substr( $good, 0, 200 ) );
		$this->assertIsString( MmdbReader::validate( $trunc ) );
	}

	public function test_official_maxmind_test_database_when_available() {
		$path = dirname( __DIR__ ) . '/fixtures/GeoIP2-City-Test.mmdb';
		if ( ! file_exists( $path ) ) {
			$this->markTestSkipped( 'Run scripts/fetch-test-fixtures.sh to download MaxMind test databases.' );
		}
		$r   = new MmdbReader( $path );
		$rec = $r->get( '81.2.69.142' );
		$this->assertSame( 'GB', $rec['country']['iso_code'] );
		$this->assertSame( 'London', $rec['city']['names']['en'] );
		$rec = $r->get( '2001:218::1' );
		$this->assertSame( 'JP', $rec['country']['iso_code'] );
	}

	public function test_ip2location_bin() {
		$path = self::$dir . '/db3.bin';
		Ip2LocationWriter::write(
			$path,
			array(
				array( '0.0.0.0', '-', '-', '-', '-' ),
				array( '1.0.0.0', 'AU', 'Australia', 'Queensland', 'Brisbane' ),
				array( '1.0.1.0', 'CN', 'China', 'Fujian', 'Fuzhou' ),
				array( '1.0.4.0', 'US', 'United States of America', 'California', 'Los Angeles' ),
			),
			array(
				array( '::', '-', '-', '-', '-' ),
				array( '2001:db8::', 'HK', 'Hong Kong', 'Hong Kong', 'Hong Kong' ),
				array( '2001:db9::', '-', '-', '-', '-' ),
			)
		);
		$r = new Ip2LocationBinReader( $path );
		$this->assertSame( '2025-11-01', $r->date() );
		$this->assertSame( 'AU', $r->get( '1.0.0.200' )['country_code'] );
		$cn = $r->get( '1.0.3.255' );
		$this->assertSame( 'CN', $cn['country_code'] );
		$this->assertSame( 'Fujian', $cn['region'] );
		$this->assertSame( 'Fuzhou', $cn['city'] );
		$this->assertSame( 'US', $r->get( '200.1.1.1' )['country_code'] );
		$this->assertNull( $r->get( '0.1.2.3' ) );
		$this->assertSame( 'HK', $r->get( '2001:db8:ffff::1' )['country_code'] );
		$this->assertNull( $r->get( '2001:dba::1' ) );
		$this->assertTrue( Ip2LocationBinReader::validate( $path ) );
		$bad = self::$dir . '/bad.bin';
		file_put_contents( $bad, str_repeat( "\0", 100 ) );
		$this->assertIsString( Ip2LocationBinReader::validate( $bad ) );
	}
}
