<?php
namespace CustomGeoBlock\Tests\Unit;

use CustomGeoBlock\Network\IpUtils;
use PHPUnit\Framework\TestCase;

class IpUtilsTest extends TestCase {

	public function test_normalize_handles_v4_v6_mapped_brackets_ports_and_zones() {
		$this->assertSame( '203.0.113.5', IpUtils::normalize( ' 203.0.113.5 ' ) );
		$this->assertSame( '203.0.113.5', IpUtils::normalize( '203.0.113.5:8080' ) );
		$this->assertSame( '203.0.113.5', IpUtils::normalize( '::ffff:203.0.113.5' ) );
		$this->assertSame( '2001:db8::1', IpUtils::normalize( '[2001:DB8:0:0::1]:443' ) );
		$this->assertSame( 'fe80::1', IpUtils::normalize( 'fe80::1%eth0' ) );
		$this->assertNull( IpUtils::normalize( '999.1.1.1' ) );
		$this->assertNull( IpUtils::normalize( 'unknown' ) );
		$this->assertNull( IpUtils::normalize( '' ) );
	}

	public function test_cidr_ranges_v4_and_v6() {
		$r = IpUtils::parse_range( '198.51.100.0/24' );
		$this->assertSame( 4, $r['version'] );
		$this->assertTrue( IpUtils::matches_any( '198.51.100.255', array( $r ) ) );
		$this->assertFalse( IpUtils::matches_any( '198.51.101.0', array( $r ) ) );

		$this->assertTrue( IpUtils::matches_any( '2001:db8:abcd::1', array( '2001:db8::/32' ) ) );
		$this->assertFalse( IpUtils::matches_any( '2001:db9::1', array( '2001:db8::/32' ) ) );
		$this->assertTrue( IpUtils::matches_any( '::ffff:198.51.100.7', array( '198.51.100.0/24' ) ), 'mapped address matches v4 CIDR' );
		$this->assertTrue( IpUtils::matches_any( '198.51.100.7', array( '::ffff:198.51.100.0/120' ) ), 'mapped CIDR becomes v4 CIDR' );
		$this->assertFalse( IpUtils::matches_any( '198.51.100.7', array( '2001:db8::/32' ) ), 'v4 never matches v6 range' );
		$this->assertTrue( IpUtils::matches_any( '10.1.2.3', array( '0.0.0.0/0' ) ) );
		$this->assertNull( IpUtils::parse_range( '10.0.0.0/33' ) );
		$this->assertNull( IpUtils::parse_range( '10.0.0.0/abc' ) );
	}

	public function test_explicit_ranges_and_single_addresses() {
		$this->assertTrue( IpUtils::matches_any( '192.0.2.50', array( '192.0.2.10 - 192.0.2.99' ) ) );
		$this->assertTrue( IpUtils::matches_any( '192.0.2.50', array( '192.0.2.99-192.0.2.10' ) ), 'reversed range is accepted' );
		$this->assertFalse( IpUtils::matches_any( '192.0.2.100', array( '192.0.2.10 - 192.0.2.99' ) ) );
		$this->assertNull( IpUtils::parse_range( '192.0.2.1 - 2001:db8::1' ) );
		$this->assertTrue( IpUtils::matches_any( '2001:db8::1', array( '2001:0db8::0001' ) ) );
	}

	public function test_anonymize_and_public() {
		$this->assertSame( '203.0.113.0', IpUtils::anonymize( '203.0.113.77' ) );
		$this->assertSame( '2001:db8:abcd::', IpUtils::anonymize( '2001:db8:abcd:1234::1' ) );
		$this->assertFalse( IpUtils::is_public( '10.0.0.1' ) );
		$this->assertFalse( IpUtils::is_public( '127.0.0.1' ) );
		$this->assertTrue( IpUtils::is_public( '8.8.8.8' ) );
	}
}
