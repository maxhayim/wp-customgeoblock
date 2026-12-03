<?php
/**
 * Custom page registry (purpose, language, countries) stored as post meta.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Pages;

use CustomGeoBlock\SEO\Directives;
use CustomGeoBlock\SEO\SeoManager;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Custom pages are normal WordPress pages with a _cgb_page meta entry.
 */
final class CustomPages {

	const META = '_cgb_page';

	/**
	 * Purposes.
	 *
	 * @return array
	 */
	public static function purposes() {
		return array(
			'regional'      => __( 'Regional landing page', 'customgeoblock' ),
			'language'      => __( 'Language-specific page', 'customgeoblock' ),
			'welcome'       => __( 'Welcome page', 'customgeoblock' ),
			'access_denied' => __( 'Access-denied page', 'customgeoblock' ),
			'vpn_info'      => __( 'VPN information page', 'customgeoblock' ),
			'maintenance'   => __( 'Maintenance page', 'customgeoblock' ),
			'legal'         => __( 'Legal notice', 'customgeoblock' ),
			'general'       => __( 'General custom page', 'customgeoblock' ),
		);
	}

	/**
	 * Meta for a page.
	 *
	 * @param int $id Page.
	 * @return array
	 */
	public static function get( $id ) {
		$m = get_post_meta( (int) $id, self::META, true );
		return array_merge(
			array(
				'purpose'      => 'general',
				'language'     => '',
				'countries'    => array(),
				'alternate_of' => 0,
			),
			is_array( $m ) ? $m : array()
		);
	}

	/**
	 * Register / update a page. When $apply_seo_defaults is set and the
	 * purpose has recommended defaults (noindex for welcome, access-denied,
	 * maintenance and VPN pages), they are applied — explicitly, on save.
	 *
	 * @param int   $id                 Page.
	 * @param array $in                 purpose, language, countries, alternate_of.
	 * @param bool  $apply_seo_defaults Apply purpose SEO defaults.
	 */
	public static function save( $id, array $in, $apply_seo_defaults = false ) {
		$purpose = isset( $in['purpose'] ) && isset( self::purposes()[ $in['purpose'] ] ) ? $in['purpose'] : 'general';
		$lang    = isset( $in['language'] ) ? \CustomGeoBlock\Detection\LanguageTag::parse( (string) $in['language'] ) : null;
		update_post_meta(
			(int) $id,
			self::META,
			array(
				'purpose'      => $purpose,
				'language'     => $lang ? $lang->tag : '',
				'countries'    => Settings::codes( isset( $in['countries'] ) ? $in['countries'] : array(), '/^[A-Z]{2}$/' ),
				'alternate_of' => isset( $in['alternate_of'] ) ? absint( $in['alternate_of'] ) : 0,
			)
		);
		if ( $apply_seo_defaults ) {
			$d = Directives::for_purpose( $purpose );
			if ( $d && ! SeoManager::get( $id )['managed'] ) {
				SeoManager::save( $id, $d );
			}
		}
	}

	/**
	 * Remove from the registry (the page itself stays).
	 *
	 * @param int $id Page.
	 */
	public static function remove( $id ) {
		delete_post_meta( (int) $id, self::META );
	}

	/**
	 * Registered page ids.
	 *
	 * @return int[]
	 */
	public static function ids() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Rules referencing a page (as destination or condition).
	 *
	 * @param int     $id    Page.
	 * @param array[] $rules Rules.
	 * @return array[]
	 */
	public static function rules_using( $id, array $rules ) {
		$out = array();
		foreach ( $rules as $r ) {
			if ( isset( $r['action']['page_id'] ) && (int) $r['action']['page_id'] === (int) $id ) {
				$out[] = $r;
			}
		}
		$restr = (array) Settings::get( 'restrictions' );
		if ( ! empty( $restr['response']['page_id'] ) && (int) $restr['response']['page_id'] === (int) $id ) {
			$out[] = array(
				'id'      => 'restrictions',
				'name'    => __( 'Global restriction response', 'customgeoblock' ),
				'enabled' => true,
				'action'  => array( 'type' => 'block' ),
			);
		}
		return $out;
	}

	/**
	 * Rules whose destination page is missing or unpublished.
	 *
	 * @param array[] $rules Rules.
	 * @return array[] rule + problem
	 */
	public static function broken_destinations( array $rules ) {
		$out = array();
		foreach ( $rules as $r ) {
			$pid = isset( $r['action']['page_id'] ) ? (int) $r['action']['page_id'] : 0;
			$needs = in_array( $r['action']['type'], array( 'page' ), true )
				|| ( 'redirect' === $r['action']['type'] && 'page' === $r['action']['target'] )
				|| ( 'welcome' === $r['action']['type'] && in_array( $r['action']['mode'], array( 'redirect', 'replace' ), true ) );
			if ( ! $pid && ! $needs ) {
				continue;
			}
			$p = $pid ? get_post( $pid ) : null;
			if ( ! $p ) {
				$out[] = array( 'rule' => $r, 'problem' => $pid ? __( 'Destination page was deleted.', 'customgeoblock' ) : __( 'No destination page selected.', 'customgeoblock' ) );
			} elseif ( 'publish' !== $p->post_status ) {
				/* translators: %s: post status */
				$out[] = array( 'rule' => $r, 'problem' => sprintf( __( 'Destination page is "%s", not published.', 'customgeoblock' ), $p->post_status ) );
			}
		}
		return $out;
	}

	/**
	 * Starter templates (editable block content).
	 *
	 * @return array key => [title, purpose, content]
	 */
	public static function starters() {
		$p = static function ( $t ) {
			return "<!-- wp:paragraph -->\n<p>" . $t . "</p>\n<!-- /wp:paragraph -->\n\n";
		};
		$h = static function ( $t ) {
			return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . $t . "</h2>\n<!-- /wp:heading -->\n\n";
		};
		$b = static function ( $label, $url ) {
			return "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"" . esc_url( $url ) . '">' . esc_html( $label ) . "</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->\n\n";
		};
		return array(
			'welcome'       => array( __( 'Welcome', 'customgeoblock' ), 'welcome', $h( __( 'Welcome!', 'customgeoblock' ) ) . $p( __( 'Thanks for visiting. Tell your visitors what this page is for.', 'customgeoblock' ) ) . "<!-- wp:shortcode -->\n[customgeoblock_continue]\n<!-- /wp:shortcode -->\n\n" ),
			'access_denied' => array( __( 'Access restricted', 'customgeoblock' ), 'access_denied', $h( __( 'This content is not available in your region', 'customgeoblock' ) ) . $p( __( 'Explain why access is restricted and how visitors can get help.', 'customgeoblock' ) ) . $b( __( 'Contact us', 'customgeoblock' ), home_url( '/contact/' ) ) ),
			'vpn_info'      => array( __( 'Using a VPN?', 'customgeoblock' ), 'vpn_info', $h( __( 'It looks like you are using a VPN or proxy', 'customgeoblock' ) ) . $p( __( 'Some features may be unavailable through VPNs. Explain what visitors can do, for example disconnect the VPN or contact support.', 'customgeoblock' ) ) ),
			'maintenance'   => array( __( 'Scheduled maintenance', 'customgeoblock' ), 'maintenance', $h( __( 'We will be back soon', 'customgeoblock' ) ) . $p( __( 'This part of the site is under scheduled maintenance.', 'customgeoblock' ) ) ),
			'zh_cn'         => array( '中文', 'language', $h( '欢迎访问' ) . $p( '这是我们网站的简体中文页面。请在此处添加您的内容。' ) . $b( 'English version', home_url( '/?cgb_pref=original&value=1' ) ) ),
			'regional'      => array( __( 'Regional information', 'customgeoblock' ), 'regional', $h( __( 'Information for your region', 'customgeoblock' ) ) . $p( __( 'Add region-specific details such as shipping, pricing or contacts.', 'customgeoblock' ) ) ),
			'legal'         => array( __( 'Legal notice', 'customgeoblock' ), 'legal', $h( __( 'Legal notice', 'customgeoblock' ) ) . $p( __( 'Add the legal information that applies to visitors from this region.', 'customgeoblock' ) ) ),
		);
	}

	/**
	 * Create a draft page from a starter.
	 *
	 * @param string $key Starter key.
	 * @return int|\WP_Error Page id.
	 */
	public static function create_from_starter( $key ) {
		$s = self::starters();
		if ( ! isset( $s[ $key ] ) ) {
			return new \WP_Error( 'cgb_starter', __( 'Unknown template.', 'customgeoblock' ) );
		}
		$args = array(
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => $s[ $key ][0],
			'post_content' => $s[ $key ][2],
		);
		if ( 'zh_cn' === $key ) {
			$args['post_name'] = 'zh-cn';
		}
		$id = wp_insert_post( wp_slash( $args ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::save( $id, array( 'purpose' => $s[ $key ][1], 'language' => 'zh_cn' === $key ? 'zh-Hans' : '' ), true );
		if ( 'zh_cn' === $key ) {
			SeoManager::save( $id, array( 'managed' => true, 'index' => 'noindex', 'follow' => 'follow', 'sitemap' => 'exclude', 'hreflang' => 'exclude' ) );
		}
		return $id;
	}
}
