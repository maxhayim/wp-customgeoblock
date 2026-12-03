<?php
/**
 * E2E scenarios (test-only). Each returns data the test runner needs.
 */
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Settings;
use CustomGeoBlock\SEO\SeoManager;

$page = static function ( $slug, $title, $content = 'Test content.' ) {
	$p = get_page_by_path( $slug );
	if ( $p ) {
		return (int) $p->ID;
	}
	return (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title, 'post_content' => '<!-- wp:paragraph --><p>' . $content . '</p><!-- /wp:paragraph -->' ) );
};

$base = static function () use ( $page ) {
	$plugin = Plugin::instance();
	delete_option( Settings::EMERGENCY );
	update_option( 'customgeoblock_rules', array() );
	foreach ( array( 'allow', 'block' ) as $l ) {
		$plugin->ip_lists()->clear( $l );
	}
	Settings::replace(
		array(
			'wizard_done'       => true,
			'trust_cloudflare'  => true,
			// Loopback stands in for Cloudflare's edge in the test environment.
			'cloudflare_ranges' => array( '127.0.0.0/8', '::1/128' ),
			'stats_enabled'     => true,
			'log_enabled'       => true,
			'log_ip'            => 'anonymized',
		)
	);
	$ids = array(
		'home'  => $page( 'home', 'Home', 'Welcome to the original English site.' ),
		'zh'    => $page( 'zh-cn', '中文', '这是简体中文页面。' ),
		'about' => $page( 'about', 'About', 'About us.' ),
		'blog'  => $page( 'news', 'News', '' ),
	);
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $ids['home'] );
	update_option( 'page_for_posts', $ids['blog'] );
	update_option( 'blog_public', 1 );
	SeoManager::save( $ids['home'], array() ); // Homepage unmanaged.
	SeoManager::save( $ids['about'], array() );
	SeoManager::save( $ids['zh'], array( 'managed' => true, 'index' => 'noindex', 'follow' => 'follow', 'sitemap' => 'exclude', 'hreflang' => 'exclude' ) );
	return $ids;
};

$chinese_rule = array(
	'name'       => 'Chinese Visitor Landing Page',
	'enabled'    => true,
	'priority'   => 20,
	'conditions' => array(
		'type'  => 'group',
		'match' => 'any',
		'items' => array(
			array( 'type' => 'condition', 'field' => 'country', 'operator' => 'in', 'value' => array( 'CN' ) ),
			array( 'type' => 'condition', 'field' => 'language', 'operator' => 'matches', 'value' => array( 'zh-Hans', 'zh' ) ),
		),
	),
	'action'     => array( 'type' => 'redirect', 'target' => 'url', 'url' => '/zh-cn/', 'status' => 302 ),
);

return array(
	'reset'       => $base,
	'chinese'     => static function () use ( $base, $chinese_rule ) {
		$ids = $base();
		$res = Plugin::instance()->rules()->save( $chinese_rule );
		return array( 'ids' => $ids, 'rule' => $res );
	},
	'maintenance' => static function () use ( $base ) {
		$ids = $base();
		$res = Plugin::instance()->rules()->save(
			array(
				'name'       => 'Japan maintenance on About',
				'enabled'    => true,
				'conditions' => array( 'type' => 'group', 'match' => 'all', 'items' => array( array( 'type' => 'condition', 'field' => 'country', 'operator' => 'in', 'value' => array( 'JP' ) ) ) ),
				'scope'      => array( 'type' => 'group', 'match' => 'all', 'items' => array( array( 'type' => 'condition', 'field' => 'url_path', 'operator' => 'starts_with', 'value' => array( '/about' ) ) ) ),
				'action'     => array( 'type' => 'maintenance', 'retry_after' => 600, 'title' => 'Maintenance', 'message' => 'Back soon.' ),
			)
		);
		return array( 'ids' => $ids, 'rule' => $res );
	},
	'replace'     => static function () use ( $base ) {
		$ids = $base();
		$res = Plugin::instance()->rules()->save(
			array(
				'name'       => 'German replacement on About',
				'enabled'    => true,
				'conditions' => array( 'type' => 'group', 'match' => 'all', 'items' => array( array( 'type' => 'condition', 'field' => 'country', 'operator' => 'in', 'value' => array( 'DE' ) ) ) ),
				'scope'      => array( 'type' => 'group', 'match' => 'all', 'items' => array( array( 'type' => 'condition', 'field' => 'url_path', 'operator' => 'equals', 'value' => array( '/about/' ) ) ) ),
				'action'     => array( 'type' => 'page', 'page_id' => $ids['zh'] ),
			)
		);
		return array( 'ids' => $ids, 'rule' => $res );
	},
	'block'       => static function () use ( $base ) {
		$ids = $base();
		$res = Plugin::instance()->rules()->save(
			array(
				'name'       => 'Block RU',
				'enabled'    => true,
				'conditions' => array( 'type' => 'group', 'match' => 'all', 'items' => array( array( 'type' => 'condition', 'field' => 'country', 'operator' => 'in', 'value' => array( 'RU' ) ) ) ),
				'action'     => array( 'type' => 'block', 'status' => 451 ),
			)
		);
		return array( 'ids' => $ids, 'rule' => $res );
	},
	'emergency'   => static function () {
		update_option( Settings::EMERGENCY, true );
		return array( 'emergency' => true );
	},
	'untrusted'   => static function () {
		Settings::update( array( 'trust_cloudflare' => false ) );
		return array( 'trust_cloudflare' => false );
	},
	'examples'    => static function () use ( $base ) {
		$base();
		$out = array();
		foreach ( \CustomGeoBlock\Rules\Examples::all() as $k => $e ) {
			$r            = $e[2];
			$r['enabled'] = false;
			$out[ $k ]    = Plugin::instance()->rules()->save( $r )['rule']['enabled'];
		}
		return $out;
	},
	'state'       => static function () {
		return array(
			'rules'       => Plugin::instance()->rules()->all(),
			'front'       => (int) get_option( 'page_on_front' ),
			'seo_index'   => SeoManager::index(),
			'sitemap_ids' => SeoManager::sitemap_excluded_ids(),
		);
	},
);
