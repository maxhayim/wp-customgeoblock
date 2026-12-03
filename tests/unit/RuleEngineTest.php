<?php
namespace CustomGeoBlock\Tests\Unit;

use CustomGeoBlock\Conditions\ConditionRegistry;
use CustomGeoBlock\Detection\AcceptLanguage;
use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Detection\Visitor;
use CustomGeoBlock\Network\IpUtils;
use CustomGeoBlock\Rules\RequestInfo;
use CustomGeoBlock\Rules\RuleEngine;
use PHPUnit\Framework\TestCase;

class RuleEngineTest extends TestCase {

	private function visitor( array $v ) {
		$base = array(
			'ip'            => '198.51.100.1',
			'country'       => null,
			'continent'     => null,
			'subdivisions'  => null,
			'roles'         => array(),
			'logged_in'     => false,
			'cookies'       => array(),
			'pref_language' => null,
			'pref_original' => false,
			'vpn'           => Classification::result( Classification::UNKNOWN ),
			'now'           => new \DateTimeImmutable( '2026-12-02T10:00:00', new \DateTimeZone( 'UTC' ) ),
		);
		if ( isset( $v['lang'] ) ) {
			$v['languages'] = AcceptLanguage::parse( $v['lang'] );
			unset( $v['lang'] );
		}
		return new Visitor( array_merge( $base, $v ) );
	}

	private function req( $path = '/', array $extra = array() ) {
		return RequestInfo::from_array( array_merge( array( 'path' => $path, 'url' => 'https://example.com' . $path, 'is_front_page' => '/' === $path ), $extra ) );
	}

	private function cond( $field, $value, $op = 'in', array $extra = array() ) {
		return array_merge( array( 'type' => 'condition', 'field' => $field, 'operator' => $op, 'value' => $value ), $extra );
	}

	private function group( $match, array $items, $negate = false ) {
		return array( 'type' => 'group', 'match' => $match, 'negate' => $negate, 'items' => $items );
	}

	private function chinese_rules() {
		return array(
			array(
				'id'         => 'zh-hant',
				'name'       => 'Traditional Chinese',
				'enabled'    => true,
				'priority'   => 5,
				'conditions' => $this->group( 'any', array( $this->cond( 'language', array( 'zh-Hant' ), 'matches', array( 'options' => array( 'scope' => 'primary' ) ) ) ) ),
				'action'     => array( 'type' => 'redirect', 'url' => '/zh-tw/', 'status' => 302 ),
			),
			array(
				'id'         => 'zh-hans',
				'name'       => 'Chinese Visitor Landing Page',
				'enabled'    => true,
				'priority'   => 10,
				'conditions' => $this->group( 'any', array( $this->cond( 'country', array( 'CN' ) ), $this->cond( 'language', array( 'zh-Hans', 'zh' ), 'matches' ) ) ),
				'action'     => array( 'type' => 'redirect', 'url' => '/zh-cn/', 'status' => 302 ),
			),
		);
	}

	private function engine( array $rules, array $config = array(), array $env = array() ) {
		$env = array_merge(
			array(
				'destination' => function ( $a ) {
					return isset( $a['url'] ) ? $a['url'] : ( ! empty( $a['page_id'] ) ? '/page-' . $a['page_id'] . '/' : null );
				},
			),
			$env
		);
		return new RuleEngine( new ConditionRegistry(), array_merge( array( 'rules' => $rules ), $config ), $env );
	}

	/**
	 * The visitor scenario table from the specification.
	 *
	 * @dataProvider chinese_scenarios
	 */
	public function test_chinese_visitor_scenarios( $country, $lang, $expected_rule ) {
		$d = $this->engine( $this->chinese_rules() )->evaluate( $this->visitor( array( 'country' => $country, 'lang' => $lang ) ), $this->req() );
		$this->assertSame( $expected_rule, $d->rule ? $d->rule['id'] : null, $d->reason );
	}

	public function chinese_scenarios() {
		return array(
			'China, Simplified'          => array( 'CN', 'zh-CN,zh;q=0.9', 'zh-hans' ),
			'China, English'             => array( 'CN', 'en-US,en;q=0.9', 'zh-hans' ),
			'US via VPN, Simplified'     => array( 'US', 'zh-CN,zh;q=0.9,en;q=0.8', 'zh-hans' ),
			'Singapore, Simplified'      => array( 'SG', 'zh-SG,en;q=0.5', 'zh-hans' ),
			'Taiwan, Traditional'        => array( 'TW', 'zh-TW,zh;q=0.9', 'zh-hant' ),
			'Hong Kong, Traditional'     => array( 'HK', 'zh-HK,en;q=0.6', 'zh-hant' ),
			'US, English'                => array( 'US', 'en-US,en;q=0.9', null ),
			'Unknown country, Simplified' => array( null, 'zh-CN', 'zh-hans' ),
			'Unknown country, no header' => array( null, '', null ),
		);
	}

	public function test_redirect_loop_prevented_on_destination() {
		$d = $this->engine( $this->chinese_rules() )->evaluate( $this->visitor( array( 'country' => 'CN', 'lang' => 'zh-CN' ) ), $this->req( '/zh-cn/' ) );
		$this->assertSame( 'none', $d->type );
		$d = $this->engine( $this->chinese_rules() )->evaluate( $this->visitor( array( 'country' => 'CN', 'lang' => 'zh-CN' ) ), $this->req( '/zh-cn' ), true );
		$this->assertSame( 'none', $d->type, 'trailing slash variant' );
		$this->assertSame( 'suppressed', $d->trace[1]['result'] );
	}

	public function test_non_get_requests_are_not_redirected() {
		$d = $this->engine( $this->chinese_rules() )->evaluate( $this->visitor( array( 'country' => 'CN' ) ), $this->req( '/', array( 'method' => 'POST' ) ) );
		$this->assertSame( 'none', $d->type );
	}

	public function test_country_and_language_and_not() {
		$rule = array(
			'id'         => 'de',
			'name'       => 'German',
			'enabled'    => true,
			'conditions' => $this->group( 'all', array( $this->cond( 'country', array( 'DE' ) ), $this->cond( 'language', array( 'de' ), 'matches' ) ) ),
			'action'     => array( 'type' => 'page', 'page_id' => 7 ),
		);
		$e = $this->engine( array( $rule ) );
		$this->assertSame( 'page', $e->evaluate( $this->visitor( array( 'country' => 'DE', 'lang' => 'de-DE' ) ), $this->req() )->type );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'country' => 'DE', 'lang' => 'en' ) ), $this->req() )->type );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'country' => 'AT', 'lang' => 'de' ) ), $this->req() )->type );

		$rule['conditions'] = $this->group( 'all', array( $this->cond( 'language', array( 'de' ), 'matches' ), $this->group( 'any', array( $this->cond( 'country', array( 'DE' ) ) ), true ) ) );
		$e = $this->engine( array( $rule ) );
		$this->assertSame( 'page', $e->evaluate( $this->visitor( array( 'country' => 'AT', 'lang' => 'de' ) ), $this->req() )->type, 'German speaker NOT in Germany' );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'country' => 'DE', 'lang' => 'de' ) ), $this->req() )->type );
	}

	public function test_three_valued_logic_and_unknown_policy() {
		$rule = array(
			'id'         => 'cn',
			'name'       => 'CN',
			'enabled'    => true,
			'conditions' => $this->group( 'all', array( $this->cond( 'country', array( 'CN' ) ) ) ),
			'action'     => array( 'type' => 'block', 'status' => 403 ),
		);
		$v = $this->visitor( array( 'country' => null ) );
		$this->assertSame( 'none', $this->engine( array( $rule ) )->evaluate( $v, $this->req() )->type, 'unknown => no match by default' );
		$rule['unknown'] = 'match';
		$this->assertSame( 'block', $this->engine( array( $rule ) )->evaluate( $v, $this->req() )->type );

		// NOT unknown stays unknown.
		$rule['unknown']    = 'no_match';
		$rule['conditions'] = $this->group( 'all', array( $this->cond( 'country', array( 'CN' ) ) ), true );
		$this->assertSame( 'none', $this->engine( array( $rule ) )->evaluate( $v, $this->req() )->type );
		// any(unknown, true) = true; all(unknown, false) = false.
		$rule['conditions'] = $this->group( 'any', array( $this->cond( 'country', array( 'CN' ) ), $this->cond( 'front_page', array( true ), 'is' ) ) );
		$this->assertSame( 'block', $this->engine( array( $rule ) )->evaluate( $v, $this->req() )->type );
	}

	public function test_priority_first_terminal_wins_and_allow_terminates() {
		$block = array( 'id' => 'b', 'name' => 'Block CN', 'enabled' => true, 'priority' => 20, 'conditions' => $this->group( 'all', array( $this->cond( 'country', array( 'CN' ) ) ) ), 'action' => array( 'type' => 'block' ) );
		$allow = array( 'id' => 'a', 'name' => 'Office', 'enabled' => true, 'priority' => 10, 'conditions' => $this->group( 'all', array( $this->cond( 'ip', array( '198.51.100.0/24' ) ) ) ), 'action' => array( 'type' => 'allow' ) );
		$notice = array( 'id' => 'n', 'name' => 'Notice', 'enabled' => true, 'priority' => 1, 'conditions' => $this->group( 'all', array() ), 'action' => array( 'type' => 'notice' ) );
		$d = $this->engine( array( $block, $allow, $notice ) )->evaluate( $this->visitor( array( 'country' => 'CN' ) ), $this->req(), true );
		$this->assertSame( 'allow', $d->type );
		$this->assertSame( 'a', $d->rule['id'] );
		$this->assertCount( 1, $d->notices, 'notices are non-terminal' );
		$this->assertSame( 'not_reached', end( $d->trace )['result'] );
		$d = $this->engine( array( $block, $allow ) )->evaluate( $this->visitor( array( 'country' => 'CN', 'ip' => '203.0.113.1' ) ), $this->req() );
		$this->assertSame( 'block', $d->type );
	}

	public function test_disabled_scheduled_scope_and_exceptions() {
		$rule = array( 'id' => 'r', 'name' => 'R', 'enabled' => false, 'conditions' => $this->group( 'all', array() ), 'action' => array( 'type' => 'maintenance' ) );
		$this->assertSame( 'none', $this->engine( array( $rule ) )->evaluate( $this->visitor( array() ), $this->req() )->type );
		$rule['enabled']  = true;
		$rule['schedule'] = array( 'start' => '2027-01-01T00:00', 'timezone' => 'UTC' );
		$this->assertSame( 'none', $this->engine( array( $rule ) )->evaluate( $this->visitor( array() ), $this->req() )->type );
		$rule['schedule'] = array( 'start' => '2026-12-01T00:00', 'end' => '2026-12-02T09:59', 'timezone' => 'UTC' );
		$this->assertSame( 'none', $this->engine( array( $rule ) )->evaluate( $this->visitor( array() ), $this->req() )->type, 'expired' );
		$rule['schedule'] = array( 'start' => '2026-12-01T00:00', 'end' => '2026-12-03T00:00', 'timezone' => 'Asia/Tokyo' );
		$this->assertSame( 'maintenance', $this->engine( array( $rule ) )->evaluate( $this->visitor( array() ), $this->req() )->type );
		$rule['scope'] = $this->group( 'all', array( $this->cond( 'url_path', array( '/shop/*' ), 'wildcard' ) ) );
		$this->assertSame( 'none', $this->engine( array( $rule ) )->evaluate( $this->visitor( array() ), $this->req( '/' ) )->type );
		$this->assertSame( 'maintenance', $this->engine( array( $rule ) )->evaluate( $this->visitor( array() ), $this->req( '/shop/item' ) )->type );
		$rule['exceptions'] = $this->group( 'any', array( $this->cond( 'ip', array( '198.51.100.1' ) ) ) );
		$this->assertSame( 'none', $this->engine( array( $rule ) )->evaluate( $this->visitor( array() ), $this->req( '/shop/item' ) )->type );
	}

	public function test_bypass_roles_skip_restrictive_rules_only() {
		$m = array( 'id' => 'm', 'name' => 'M', 'enabled' => true, 'priority' => 1, 'conditions' => $this->group( 'all', array() ), 'action' => array( 'type' => 'maintenance' ) );
		$p = array( 'id' => 'p', 'name' => 'P', 'enabled' => true, 'priority' => 2, 'conditions' => $this->group( 'all', array() ), 'action' => array( 'type' => 'page', 'page_id' => 3 ) );
		$d = $this->engine( array( $m, $p ) )->evaluate( $this->visitor( array( 'roles' => array( 'administrator' ) ) ), $this->req() );
		$this->assertSame( 'page', $d->type );
		$d = $this->engine( array( $m, $p ) )->evaluate( $this->visitor( array( 'roles' => array( 'subscriber' ) ) ), $this->req() );
		$this->assertSame( 'maintenance', $d->type );
	}

	public function test_ip_lists_and_geo_restrictions() {
		$lists = function ( $ip, $list ) {
			$data = array( 'allow' => array( '192.0.2.0/24' ), 'block' => array( '203.0.113.0/24', '2001:db8::/32' ) );
			foreach ( $data[ $list ] as $spec ) {
				if ( IpUtils::matches_any( $ip, array( $spec ) ) ) {
					return array( 'spec' => $spec );
				}
			}
			return null;
		};
		$geo = array( 'geo' => array( 'mode' => 'block', 'countries' => array( 'KP' ) ), 'response' => array( 'status' => 451 ) );
		$e   = $this->engine( array(), array( 'restrictions' => $geo ), array( 'ip_list' => $lists ) );
		$this->assertSame( 'ip_block', $e->evaluate( $this->visitor( array( 'ip' => '203.0.113.5' ) ), $this->req() )->stage );
		$this->assertSame( 'ip_block', $e->evaluate( $this->visitor( array( 'ip' => '2001:db8::5' ) ), $this->req() )->stage );
		$this->assertSame( 'allow', $e->evaluate( $this->visitor( array( 'ip' => '192.0.2.9', 'country' => 'KP' ) ), $this->req() )->type, 'allowlist beats geo block' );
		$d = $e->evaluate( $this->visitor( array( 'country' => 'KP' ) ), $this->req() );
		$this->assertSame( 'geo', $d->stage );
		$this->assertSame( 451, $d->action['status'] );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'country' => null ) ), $this->req() )->type, 'unknown location allowed by default' );

		$allow = array( 'geo' => array( 'mode' => 'allow', 'countries' => array( 'US', 'CA' ), 'unknown' => 'block' ) );
		$e     = $this->engine( array(), array( 'restrictions' => $allow ) );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'country' => 'CA' ) ), $this->req() )->type );
		$this->assertSame( 'block', $e->evaluate( $this->visitor( array( 'country' => 'FR' ) ), $this->req() )->type );
		$this->assertSame( 'block', $e->evaluate( $this->visitor( array( 'country' => null ) ), $this->req() )->type );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'country' => 'FR', 'roles' => array( 'administrator' ) ) ), $this->req() )->type, 'admin bypass' );
	}

	public function test_visitor_preferences_override_content_rules_but_not_blocks() {
		$rules = $this->chinese_rules();
		$rules[1]['respect_preferences'] = true;
		$v = $this->visitor( array( 'country' => 'US', 'lang' => 'zh-CN', 'pref_language' => 'en' ) );
		$this->assertSame( 'none', $this->engine( $rules )->evaluate( $v, $this->req() )->type, 'visitor chose English' );
		$v = $this->visitor( array( 'country' => 'US', 'lang' => 'en', 'pref_language' => 'zh-CN' ) );
		$this->assertSame( 'zh-hans', $this->engine( $rules )->evaluate( $v, $this->req() )->rule['id'] );
		$v = $this->visitor( array( 'country' => 'US', 'lang' => 'zh-CN', 'pref_original' => true ) );
		$this->assertSame( 'none', $this->engine( $rules )->evaluate( $v, $this->req() )->type, 'return to original site' );

		$block = array( 'id' => 'b', 'name' => 'B', 'enabled' => true, 'respect_preferences' => true, 'conditions' => $this->group( 'all', array( $this->cond( 'language', array( 'ru' ), 'matches' ) ) ), 'action' => array( 'type' => 'block' ) );
		$v     = $this->visitor( array( 'lang' => 'ru', 'pref_language' => 'en', 'pref_original' => true ) );
		$this->assertSame( 'block', $this->engine( array( $block ) )->evaluate( $v, $this->req() )->type, 'preferences never bypass restrictions' );
	}

	public function test_vpn_classification_conditions() {
		$rule = array( 'id' => 'v', 'name' => 'VPN', 'enabled' => true, 'conditions' => $this->group( 'all', array( $this->cond( 'vpn', array( 'detected_or_suspected' ), 'is' ) ) ), 'action' => array( 'type' => 'page', 'page_id' => 9 ) );
		$e    = $this->engine( array( $rule ) );
		$this->assertSame( 'page', $e->evaluate( $this->visitor( array( 'vpn' => Classification::result( 'suspected', 'asn' ) ) ), $this->req() )->type );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'vpn' => Classification::result( 'not_detected', 'list' ) ) ), $this->req() )->type );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array() ), $this->req() )->type, 'unknown is not a match' );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array( 'vpn' => Classification::result( 'detected' ) ) ), $this->req( '/page-9/', array( 'is_singular' => true, 'object_id' => 9 ) ) )->type, 'already on destination' );
	}

	public function test_welcome_seen_and_notice_dismissed_are_suppressed() {
		$w = array( 'id' => 'w', 'name' => 'W', 'enabled' => true, 'priority' => 1, 'conditions' => $this->group( 'all', array() ), 'action' => array( 'type' => 'welcome', 'mode' => 'redirect', 'page_id' => 4 ) );
		$e = $this->engine( array( $w ), array(), array( 'welcome_seen' => function () { return true; } ) );
		$this->assertSame( 'none', $e->evaluate( $this->visitor( array() ), $this->req() )->type );
		$e = $this->engine( array( $w ) );
		$this->assertSame( 'welcome', $e->evaluate( $this->visitor( array() ), $this->req() )->type );
	}

	public function test_time_and_request_conditions() {
		$c = new ConditionRegistry();
		$v = $this->visitor( array( 'cookies' => array( 'ab' => 'variant-b' ), 'roles' => array( 'editor' ), 'logged_in' => true, 'returning' => true ) );
		$r = $this->req( '/shop/cart', array( 'is_singular' => true, 'object_id' => 12, 'post_type' => 'page', 'term_ids' => array( 3 ) ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'time', array( '09:00', '17:00' ), 'between' ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'time', array( '22:00', '11:00' ), 'between' ), $v, $r ), 'overnight' );
		$this->assertFalse( $c->evaluate( $this->cond( 'time', array( '11:00', '12:00' ), 'between' ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'weekday', array( 3 ) ), $v, $r ), '2026-12-02 is a Wednesday' );
		$this->assertTrue( $c->evaluate( $this->cond( 'date', array( '2026-12-01', '2026-12-31' ), 'between' ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'cookie', array(), 'contains', array( 'options' => array( 'name' => 'ab', 'value' => '-b' ) ) ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'role', array( 'editor' ) ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'visitor_status', array( 'returning' ), 'is' ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'page', array( 12 ) ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'category', array( 3 ) ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'url_path', array( '/shop/' ), 'starts_with' ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'url_path', array( '^/shop/(cart|checkout)$' ), 'regex' ), $v, $r ) );
		$this->assertFalse( $c->evaluate( $this->cond( 'url_path', array( '/shop' ), 'equals' ), $v, $r ) );
		$this->assertTrue( $c->evaluate( $this->cond( 'url_path', array( '/shop/cart/' ), 'equals' ), $v, $r ) );
		$this->assertNull( $c->evaluate( $this->cond( 'asn', array( 'AS13335' ) ), $v, $r ), 'unknown ASN' );
		$this->assertFalse( $c->evaluate( $this->cond( 'nonexistent', array( 1 ) ), $v, $r ) );
	}

	public function test_custom_conditions_can_be_registered() {
		$c = new ConditionRegistry();
		$c->register( 'is_bot', array( 'label' => 'Bot', 'callback' => function () { return null; } ) );
		$this->assertArrayHasKey( 'is_bot', $c->definitions() );
		$this->assertNull( $c->evaluate( $this->cond( 'is_bot', array( 1 ), 'is' ), $this->visitor( array() ), $this->req() ) );
	}
}
