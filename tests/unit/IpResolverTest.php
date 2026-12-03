<?php
namespace CustomGeoBlock\Tests\Unit;

use CustomGeoBlock\Security\IpResolver;
use PHPUnit\Framework\TestCase;

class IpResolverTest extends TestCase {

	private $cf = array( '173.245.48.0/20', '2400:cb00::/32' );

	public function test_direct_connection_ignores_spoofed_headers() {
		$r   = new IpResolver( array(), true, $this->cf );
		$out = $r->resolve(
			array(
				'REMOTE_ADDR'           => '198.51.100.20',
				'HTTP_X_FORWARDED_FOR'  => '1.2.3.4',
				'HTTP_CF_CONNECTING_IP' => '5.6.7.8',
				'HTTP_X_REAL_IP'        => '9.9.9.9',
			)
		);
		$this->assertSame( '198.51.100.20', $out['ip'] );
		$this->assertSame( 'REMOTE_ADDR', $out['source'] );
		$this->assertNotEmpty( $out['notes'] );
		$this->assertFalse( $out['via_cloudflare'] );
	}

	public function test_cloudflare_peer_uses_cf_connecting_ip() {
		$r   = new IpResolver( array(), true, $this->cf );
		$out = $r->resolve( array( 'REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => '2001:db8::5', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6' ) );
		$this->assertSame( '2001:db8::5', $out['ip'] );
		$this->assertTrue( $out['via_cloudflare'] );
	}

	public function test_cloudflare_header_ignored_when_cloudflare_not_trusted() {
		$r   = new IpResolver( array(), false, $this->cf );
		$out = $r->resolve( array( 'REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => '2001:db8::5' ) );
		$this->assertSame( '173.245.48.10', $out['ip'] );
	}

	public function test_trusted_proxy_chain_walks_right_to_left() {
		$r   = new IpResolver( array( '10.0.0.0/8', '127.0.0.1' ), false, array() );
		// Client spoofs a leading value; real client is 203.0.113.9 added by the proxy.
		$out = $r->resolve( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8, 203.0.113.9, 10.0.0.2' ) );
		$this->assertSame( '203.0.113.9', $out['ip'] );
		$this->assertSame( 'X-Forwarded-For', $out['source'] );
	}

	public function test_all_hops_trusted_returns_leftmost() {
		$r   = new IpResolver( array( '10.0.0.0/8' ), false, array() );
		$out = $r->resolve( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '10.0.0.9, 10.0.0.5' ) );
		$this->assertSame( '10.0.0.9', $out['ip'] );
	}

	public function test_invalid_hop_stops_walk() {
		$r   = new IpResolver( array( '10.0.0.0/8' ), false, array() );
		$out = $r->resolve( array( 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'garbage, 10.0.0.5' ) );
		$this->assertSame( '10.0.0.5', $out['ip'] );
		$this->assertNotEmpty( $out['notes'] );
	}

	public function test_cloudflare_behind_local_proxy() {
		$r   = new IpResolver( array( '127.0.0.1' ), true, $this->cf );
		$out = $r->resolve( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.50, 173.245.48.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.50' ) );
		$this->assertSame( '203.0.113.50', $out['ip'] );
		$this->assertTrue( $out['via_cloudflare'] );
	}

	public function test_x_real_ip_and_forwarded_headers() {
		$r = new IpResolver( array( '127.0.0.1' ), false, array(), 'x-real-ip' );
		$this->assertSame( '203.0.113.1', $r->resolve( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '203.0.113.1' ) )['ip'] );

		$r = new IpResolver( array( '127.0.0.1' ), false, array(), 'forwarded' );
		$out = $r->resolve( array( 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_FORWARDED' => 'for=192.0.2.60;proto=http, for="[2001:db8:cafe::17]:4711"' ) );
		$this->assertSame( '2001:db8:cafe::17', $out['ip'] );
	}

	public function test_ipv4_mapped_remote_addr() {
		$r = new IpResolver( array( '127.0.0.1' ), false, array() );
		$out = $r->resolve( array( 'REMOTE_ADDR' => '::ffff:127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '::ffff:203.0.113.4' ) );
		$this->assertSame( '203.0.113.4', $out['ip'] );
	}

	public function test_missing_remote_addr() {
		$r = new IpResolver( array(), false, array() );
		$this->assertNull( $r->resolve( array() )['ip'] );
	}
}
