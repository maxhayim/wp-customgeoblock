<?php
/**
 * Example rule library. Examples are never enabled automatically: adding one
 * creates a disabled copy that needs a destination before it can be enabled.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Library definitions.
 */
final class Examples {

	/**
	 * Condition helper.
	 *
	 * @param string $field Field.
	 * @param array  $value Values.
	 * @param string $op    Operator.
	 * @param array  $opt   Options.
	 * @return array
	 */
	private static function c( $field, array $value, $op = 'in', array $opt = array() ) {
		$c = array(
			'type'     => 'condition',
			'field'    => $field,
			'operator' => $op,
			'value'    => $value,
			'negate'   => false,
		);
		if ( $opt ) {
			$c['options'] = $opt;
		}
		return $c;
	}

	/**
	 * Group helper.
	 *
	 * @param string $match all|any.
	 * @param array  $items Items.
	 * @return array
	 */
	private static function g( $match, array $items ) {
		return array(
			'type'   => 'group',
			'match'  => $match,
			'negate' => false,
			'items'  => $items,
		);
	}

	/**
	 * All examples.
	 *
	 * @return array key => array( title, summary, rule )
	 */
	public static function all() {
		$e = array(
			'zh_hans_landing' => array(
				__( 'Chinese visitors → Simplified Chinese landing page', 'customgeoblock' ),
				__( 'Country is China OR browser language is Simplified Chinese (zh-CN, zh-Hans, zh-SG) or any Chinese. 302 redirect to your /zh-cn/ page. Set that page to noindex, follow and exclude it from sitemaps under SEO & Indexing.', 'customgeoblock' ),
				array(
					'name'       => __( 'Chinese Visitor Landing Page', 'customgeoblock' ),
					'priority'   => 20,
					'conditions' => self::g( 'any', array( self::c( 'country', array( 'CN' ) ), self::c( 'language', array( 'zh-Hans', 'zh' ), 'matches' ) ) ),
					'action'     => array( 'type' => 'redirect', 'target' => 'url', 'url' => '/zh-cn/', 'status' => 302, 'preserve_query' => false ),
				),
			),
			'zh_hant'         => array(
				__( 'Traditional Chinese browser language → Traditional Chinese page', 'customgeoblock' ),
				__( 'Primary language zh-Hant (zh-TW, zh-HK, zh-MO). Place it above the Simplified rule so it wins for Traditional Chinese readers.', 'customgeoblock' ),
				array(
					'name'       => __( 'Traditional Chinese Page', 'customgeoblock' ),
					'priority'   => 10,
					'conditions' => self::g( 'any', array( self::c( 'language', array( 'zh-Hant' ), 'matches', array( 'scope' => 'primary' ) ) ) ),
					'action'     => array( 'type' => 'redirect', 'target' => 'url', 'url' => '/zh-tw/', 'status' => 302 ),
				),
			),
			'zh_regions'      => array(
				__( 'Hong Kong, Macau, Taiwan or Singapore → regional page', 'customgeoblock' ),
				__( 'Country-based variant for Chinese-speaking regions. Adjust the destination per region by duplicating the rule.', 'customgeoblock' ),
				array(
					'name'       => __( 'Chinese-speaking regions', 'customgeoblock' ),
					'priority'   => 15,
					'conditions' => self::g( 'any', array( self::c( 'country', array( 'HK', 'MO', 'TW', 'SG' ) ) ) ),
					'action'     => array( 'type' => 'page', 'page_id' => 0 ),
				),
			),
			'zh_vpn'          => array(
				__( 'Chinese-speaking visitors using a VPN → Chinese page with VPN notice', 'customgeoblock' ),
				__( 'Matches by browser language, so it works even when the VPN exit country is elsewhere. Needs a VPN data source for the VPN part.', 'customgeoblock' ),
				array(
					'name'       => __( 'Chinese speakers on VPN', 'customgeoblock' ),
					'priority'   => 18,
					'conditions' => self::g( 'all', array( self::c( 'language', array( 'zh' ), 'matches' ), self::c( 'vpn', array( 'detected_or_suspected' ), 'is' ) ) ),
					'action'     => array( 'type' => 'notice', 'style' => 'banner', 'title' => '中文版本', 'message' => '我们检测到您可能正在使用 VPN。中文版本页面可直接访问。', 'link_url' => '/zh-cn/', 'link_label' => '前往中文页面' ),
				),
			),
			'es_welcome'      => array(
				__( 'Ecuador OR Spanish browser language → Spanish welcome page', 'customgeoblock' ),
				__( 'Shows a Spanish welcome page once per session, then lets the visitor continue.', 'customgeoblock' ),
				array(
					'name'       => __( 'Spanish welcome', 'customgeoblock' ),
					'conditions' => self::g( 'any', array( self::c( 'country', array( 'EC' ) ), self::c( 'language', array( 'es' ), 'matches' ) ) ),
					'action'     => array( 'type' => 'welcome', 'mode' => 'redirect', 'page_id' => 0, 'frequency' => 'session', 'continue_label' => 'Continuar al sitio web' ),
				),
			),
			'de_page'         => array(
				__( 'Germany AND German browser language → German page', 'customgeoblock' ),
				__( 'Both conditions must match. Same-URL replacement keeps the visitor on the requested URL.', 'customgeoblock' ),
				array(
					'name'       => __( 'German page', 'customgeoblock' ),
					'conditions' => self::g( 'all', array( self::c( 'country', array( 'DE' ) ), self::c( 'language', array( 'de' ), 'matches' ) ) ),
					'action'     => array( 'type' => 'page', 'page_id' => 0 ),
				),
			),
			'vpn_info'        => array(
				__( 'Known VPN connection → VPN information page', 'customgeoblock' ),
				__( 'Detected (not merely suspected) VPN. VPN detection is probabilistic; never block on VPN use alone unless you have a strong reason.', 'customgeoblock' ),
				array(
					'name'       => __( 'VPN information', 'customgeoblock' ),
					'conditions' => self::g( 'all', array( self::c( 'vpn', array( 'detected' ), 'is' ) ) ),
					'action'     => array( 'type' => 'page', 'page_id' => 0 ),
				),
			),
			'tor_denied'      => array(
				__( 'Tor exit node → access-denied page', 'customgeoblock' ),
				__( 'Requires the official Tor exit list (VPN & Proxy Detection). Returns HTTP 403.', 'customgeoblock' ),
				array(
					'name'       => __( 'Tor access denied', 'customgeoblock' ),
					'conditions' => self::g( 'all', array( self::c( 'tor', array( 'detected' ), 'is' ) ) ),
					'action'     => array( 'type' => 'block', 'status' => 403, 'message' => __( 'Access through the Tor network is not available for this site.', 'customgeoblock' ) ),
				),
			),
			'ip_block'        => array(
				__( 'Configured IP range → block access', 'customgeoblock' ),
				__( 'Replace the documentation range 203.0.113.0/24 with the network to block.', 'customgeoblock' ),
				array(
					'name'       => __( 'Block IP range', 'customgeoblock' ),
					'conditions' => self::g( 'all', array( self::c( 'ip', array( '203.0.113.0/24' ) ) ) ),
					'action'     => array( 'type' => 'block', 'status' => 403 ),
				),
			),
			'office_allow'    => array(
				__( 'Trusted office IP → allow access', 'customgeoblock' ),
				__( 'An allow rule placed first stops evaluation, so later block or maintenance rules do not apply to this address. For a global bypass use IP Access Control → Allowlist.', 'customgeoblock' ),
				array(
					'name'       => __( 'Office allow', 'customgeoblock' ),
					'priority'   => 1,
					'conditions' => self::g( 'all', array( self::c( 'ip', array( '198.51.100.10' ) ) ) ),
					'action'     => array( 'type' => 'allow' ),
				),
			),
			'jp_maintenance'  => array(
				__( 'Japan during scheduled maintenance → Japanese maintenance page', 'customgeoblock' ),
				__( 'HTTP 503 with Retry-After for visitors in Japan only, during the scheduled window. Everyone else sees the normal site.', 'customgeoblock' ),
				array(
					'name'       => __( 'Japan maintenance', 'customgeoblock' ),
					'conditions' => self::g( 'all', array( self::c( 'country', array( 'JP' ) ) ) ),
					'schedule'   => array( 'start' => gmdate( 'Y-m-d', time() + WEEK_IN_SECONDS ) . 'T01:00', 'end' => gmdate( 'Y-m-d', time() + WEEK_IN_SECONDS ) . 'T05:00', 'timezone' => 'Asia/Tokyo' ),
					'action'     => array( 'type' => 'maintenance', 'title' => 'メンテナンス中', 'message' => 'ただいまメンテナンスを行っております。しばらくしてから再度アクセスしてください。', 'retry_after' => 3600, 'countdown' => true ),
				),
			),
			'eu_notice'       => array(
				__( 'Selected European countries → regional information notice', 'customgeoblock' ),
				__( 'A non-blocking banner linking to regional information.', 'customgeoblock' ),
				array(
					'name'       => __( 'European regional notice', 'customgeoblock' ),
					'conditions' => self::g( 'any', array( self::c( 'country', array( 'DE', 'FR', 'IT', 'ES', 'NL', 'BE', 'AT', 'IE', 'PT' ) ) ) ),
					'action'     => array( 'type' => 'notice', 'style' => 'banner', 'position' => 'bottom', 'message' => __( 'Shipping and pricing information for Europe is available.', 'customgeoblock' ), 'link_url' => '/europe/', 'link_label' => __( 'Learn more', 'customgeoblock' ) ),
				),
			),
			'br_first'        => array(
				__( 'First-time visitor from Brazil → Portuguese welcome page', 'customgeoblock' ),
				__( 'Uses a first-party cookie to recognise returning visitors.', 'customgeoblock' ),
				array(
					'name'       => __( 'Brazil first visit', 'customgeoblock' ),
					'conditions' => self::g( 'all', array( self::c( 'country', array( 'BR' ) ), self::c( 'visitor_status', array( 'first_time' ), 'is' ) ) ),
					'action'     => array( 'type' => 'welcome', 'mode' => 'interstitial', 'frequency' => 'once', 'title' => 'Bem-vindo!', 'message' => 'Obrigado pela visita.', 'continue_label' => 'Continuar' ),
				),
			),
		);
		/**
		 * Filter the example library.
		 *
		 * @param array $e Examples.
		 */
		return apply_filters( 'customgeoblock_examples', $e );
	}
}
