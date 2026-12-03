<?php
/**
 * Independent search-engine visibility for custom pages.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\SEO;

use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Applies page-level robots settings ONLY to pages the administrator manages
 * here, and only on those pages' own URLs:
 *  - robots meta via the WordPress robots API (and Yoast / Rank Math / AIOSEO /
 *    SEOPress filters when those plugins print robots themselves);
 *  - optional per-engine meta tags (googlebot, bingbot, baiduspider, yandex);
 *  - matching X-Robots-Tag headers;
 *  - exclusion from core, Yoast, Rank Math, AIOSEO and SEOPress sitemaps;
 *  - exclusion from WPML / Polylang hreflang.
 * When a custom page is shown at another URL (same-URL replacement, block or
 * maintenance), its directives are NOT applied to that URL and the canonical
 * points at the requested URL. Nothing is ever written to robots.txt.
 */
class SeoManager {

	const META        = '_cgb_seo';
	const INDEX_OPTION = 'customgeoblock_seo_pages';

	/** @var array|null Replacement state: original_url, page_id, original_id. */
	private $replacement;

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'wp_robots', array( $this, 'filter_wp_robots' ), 9999 );
		add_action( 'wp_head', array( $this, 'engine_meta_tags' ), 2 );
		add_action( 'template_redirect', array( $this, 'send_header' ), 99 );
		add_filter( 'get_canonical_url', array( $this, 'filter_canonical' ), 9999, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'core_sitemap_args' ), 10, 2 );

		// Yoast SEO.
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( $this, 'excluded_ids_merge' ) );
		add_filter( 'wpseo_robots', array( $this, 'plugin_robots_string' ), 9999 );
		add_filter( 'wpseo_canonical', array( $this, 'plugin_canonical' ), 9999 );
		// Rank Math.
		add_filter( 'rank_math/sitemap/entry', array( $this, 'rank_math_sitemap_entry' ), 10, 3 );
		add_filter( 'rank_math/frontend/robots', array( $this, 'plugin_robots_array' ), 9999 );
		add_filter( 'rank_math/frontend/canonical', array( $this, 'plugin_canonical' ), 9999 );
		// All in One SEO.
		add_filter( 'aioseo_sitemap_exclude_posts', array( $this, 'excluded_ids_merge' ) );
		add_filter( 'aioseo_canonical_url', array( $this, 'plugin_canonical' ), 9999 );
		add_filter( 'aioseo_robots_meta', array( $this, 'aioseo_robots' ), 9999 );
		// SEOPress.
		add_filter( 'seopress_sitemaps_single_query', array( $this, 'seopress_sitemap_args' ) );
		add_filter( 'seopress_titles_robots', array( $this, 'seopress_robots' ), 9999 );
		// Hreflang (translation plugins).
		add_filter( 'wpml_hreflangs', array( $this, 'filter_hreflang_map' ), 9999 );
		add_filter( 'pll_rel_hreflang_attributes', array( $this, 'filter_hreflang_map' ), 9999 );
		add_action( 'wp_head', array( $this, 'own_hreflang' ), 3 );
	}

	/**
	 * Settings for a post.
	 *
	 * @param int $post_id Post.
	 * @return array
	 */
	public static function get( $post_id ) {
		$s = get_post_meta( (int) $post_id, self::META, true );
		return is_array( $s ) ? array_merge( Directives::defaults(), $s ) : Directives::defaults();
	}

	/**
	 * Save settings with safety checks.
	 *
	 * @param int   $post_id       Post.
	 * @param array $input         Input.
	 * @param bool  $confirm_front Administrator confirmed noindex on the homepage / posts page.
	 * @return true|string[] Errors.
	 */
	public static function save( $post_id, array $input, $confirm_front = false ) {
		$s      = Directives::sanitize( $input );
		$errors = array();
		$front  = (int) get_option( 'page_on_front' );
		$posts  = (int) get_option( 'page_for_posts' );
		if ( $s['managed'] && 'noindex' === $s['index'] && in_array( (int) $post_id, array_filter( array( $front, $posts ) ), true ) && ! $confirm_front ) {
			$errors[] = __( 'This page is your homepage or posts page. Applying noindex would remove your main site from search results. Tick the confirmation box if you really want this.', 'customgeoblock' );
			return $errors;
		}
		if ( $s['managed'] ) {
			update_post_meta( (int) $post_id, self::META, $s );
		} else {
			delete_post_meta( (int) $post_id, self::META );
		}
		self::rebuild_index();
		return true;
	}

	/**
	 * Rebuild the id => settings index of managed pages.
	 */
	public static function rebuild_index() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$idx = array();
		foreach ( $ids as $id ) {
			$s = self::get( (int) $id );
			if ( $s['managed'] ) {
				$idx[ (int) $id ] = $s;
			}
		}
		update_option( self::INDEX_OPTION, $idx, true );
	}

	/**
	 * Managed pages index.
	 *
	 * @return array
	 */
	public static function index() {
		$i = get_option( self::INDEX_OPTION, array() );
		return is_array( $i ) ? $i : array();
	}

	/**
	 * Post ids excluded from sitemaps.
	 *
	 * @return int[]
	 */
	public static function sitemap_excluded_ids() {
		$out = array();
		foreach ( self::index() as $id => $s ) {
			if ( Directives::excluded_from_sitemap( $s, (bool) Settings::get( 'sitemap_exclude_noindex' ) ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Called by the renderer after a same-URL replacement.
	 *
	 * @param string $original_url Requested URL.
	 * @param int    $page_id      Page shown.
	 * @param int    $original_id  Originally queried object id (0 if none).
	 */
	public function enter_replacement( $original_url, $page_id, $original_id = 0 ) {
		$this->replacement = array(
			'original_url' => $original_url,
			'page_id'      => (int) $page_id,
			'original_id'  => (int) $original_id,
		);
	}

	/**
	 * Is this response a replacement?
	 *
	 * @return bool
	 */
	public function in_replacement() {
		return null !== $this->replacement;
	}

	/**
	 * Settings that govern the current URL, or null to leave WordPress / SEO
	 * plugins alone.
	 *
	 * @return array|null
	 */
	public function current_settings() {
		if ( $this->replacement ) {
			// The URL keeps the ORIGINAL object's settings (if we manage it).
			$id = $this->replacement['original_id'];
			if ( $id ) {
				$s = self::get( $id );
				if ( $s['managed'] ) {
					return $s;
				}
			}
			return null;
		}
		if ( ! is_singular() ) {
			return null;
		}
		$s = self::get( (int) get_queried_object_id() );
		return $s['managed'] ? $s : null;
	}

	/**
	 * Core robots API.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function filter_wp_robots( $robots ) {
		$robots = (array) $robots;
		if ( $this->replacement ) {
			// Never let the replacement page's noindex leak onto the original URL.
			unset( $robots['noindex'], $robots['nofollow'], $robots['none'] );
		}
		$s = $this->current_settings();
		if ( ! $s ) {
			return $robots;
		}
		unset( $robots['noindex'], $robots['index'], $robots['nofollow'], $robots['follow'], $robots['none'] );
		$mine = Directives::robots_array( $s );
		if ( isset( $mine['max-image-preview'] ) ) {
			unset( $robots['max-image-preview'] );
		}
		return array_merge( $robots, $mine );
	}

	/**
	 * Per-engine meta tags.
	 */
	public function engine_meta_tags() {
		$s = $this->current_settings();
		if ( ! $s ) {
			return;
		}
		foreach ( Directives::engine_strings( $s ) as $bot => $content ) {
			printf( "<meta name=\"%s\" content=\"%s\">\n", esc_attr( $bot ), esc_attr( $content ) );
		}
	}

	/**
	 * X-Robots-Tag header, consistent with the meta tags.
	 */
	public function send_header() {
		if ( headers_sent() ) {
			return;
		}
		$s = $this->current_settings();
		if ( ! $s || ! Directives::is_restrictive( $s ) ) {
			return;
		}
		header( 'X-Robots-Tag: ' . Directives::to_string( Directives::robots_array( $s ) ), false );
		$engines = Directives::engines();
		foreach ( Directives::engine_strings( $s ) as $bot => $content ) {
			if ( ! empty( $engines[ $bot ]['x_robots'] ) ) {
				header( 'X-Robots-Tag: ' . $bot . ': ' . $content, false );
			}
		}
	}

	/**
	 * Canonical (core).
	 *
	 * @param string   $url  Canonical.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public function filter_canonical( $url, $post = null ) {
		return $this->plugin_canonical( $url );
	}

	/**
	 * Canonical (core and SEO plugins).
	 *
	 * @param string $url Canonical.
	 * @return string
	 */
	public function plugin_canonical( $url ) {
		if ( $this->replacement ) {
			if ( 'none' === Settings::get( 'replacement_canonical' ) ) {
				return $url;
			}
			return $this->replacement['original_url'];
		}
		$s = $this->current_settings();
		if ( $s && '' !== $s['canonical'] ) {
			return $s['canonical'];
		}
		return $url;
	}

	/**
	 * Yoast / SEOPress robots string.
	 *
	 * @param string $value Robots.
	 * @return string
	 */
	public function plugin_robots_string( $value ) {
		$s = $this->current_settings();
		if ( $s ) {
			return Directives::to_string( Directives::robots_array( $s ) );
		}
		if ( $this->replacement && is_string( $value ) ) {
			return trim( preg_replace( '/\b(noindex|nofollow|none)\b,?\s*/i', '', $value ), ', ' );
		}
		return $value;
	}

	/**
	 * Rank Math robots array.
	 *
	 * @param array $robots Robots.
	 * @return array
	 */
	public function plugin_robots_array( $robots ) {
		$s = $this->current_settings();
		if ( $s ) {
			$out = array();
			foreach ( Directives::robots_array( $s ) as $k => $v ) {
				$out[ $k ] = true === $v ? $k : $k . ':' . $v;
			}
			if ( ! isset( $out['noindex'] ) ) {
				$out = array( 'index' => 'index' ) + $out;
			}
			return $out;
		}
		if ( $this->replacement && is_array( $robots ) ) {
			unset( $robots['noindex'], $robots['nofollow'] );
			$robots = array( 'index' => 'index', 'follow' => 'follow' ) + $robots;
		}
		return $robots;
	}

	/**
	 * AIOSEO robots attributes.
	 *
	 * @param array $attrs Attributes.
	 * @return array
	 */
	public function aioseo_robots( $attrs ) {
		$s = $this->current_settings();
		if ( ! is_array( $attrs ) ) {
			return $attrs;
		}
		if ( $s ) {
			$attrs['noindex']  = 'noindex' === $s['index'] ? 'noindex' : '';
			$attrs['nofollow'] = 'nofollow' === $s['follow'] ? 'nofollow' : '';
		} elseif ( $this->replacement ) {
			$attrs['noindex']  = '';
			$attrs['nofollow'] = '';
		}
		return $attrs;
	}

	/**
	 * SEOPress robots.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public function seopress_robots( $value ) {
		return is_string( $value ) ? $this->plugin_robots_string( $value ) : $value;
	}

	/**
	 * Core sitemap exclusion.
	 *
	 * @param array  $args      Query args.
	 * @param string $post_type Post type.
	 * @return array
	 */
	public function core_sitemap_args( $args, $post_type = '' ) {
		$ex = self::sitemap_excluded_ids();
		if ( $ex ) {
			$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $ex );
		}
		return $args;
	}

	/**
	 * SEOPress sitemap query.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	public function seopress_sitemap_args( $args ) {
		return is_array( $args ) ? $this->core_sitemap_args( $args ) : $args;
	}

	/**
	 * Merge excluded ids (Yoast, AIOSEO).
	 *
	 * @param array $ids Ids.
	 * @return array
	 */
	public function excluded_ids_merge( $ids ) {
		return array_values( array_unique( array_merge( array_map( 'intval', (array) $ids ), self::sitemap_excluded_ids() ) ) );
	}

	/**
	 * Rank Math sitemap entry.
	 *
	 * @param array|false $url    Entry.
	 * @param string      $type   Type.
	 * @param object      $object Object.
	 * @return array|false
	 */
	public function rank_math_sitemap_entry( $url, $type, $object ) {
		if ( 'post' === $type && is_object( $object ) && isset( $object->ID ) && in_array( (int) $object->ID, self::sitemap_excluded_ids(), true ) ) {
			return false;
		}
		return $url;
	}

	/**
	 * Remove excluded pages from translation-plugin hreflang maps.
	 *
	 * @param array $map lang => url.
	 * @return array
	 */
	public function filter_hreflang_map( $map ) {
		if ( ! is_array( $map ) ) {
			return $map;
		}
		$excluded = array();
		foreach ( self::index() as $id => $s ) {
			if ( Directives::excluded_from_hreflang( $s, (bool) Settings::get( 'hreflang_exclude_noindex' ) ) ) {
				$excluded[] = untrailingslashit( (string) get_permalink( $id ) );
			}
		}
		if ( ! $excluded ) {
			return $map;
		}
		foreach ( $map as $lang => $url ) {
			if ( is_string( $url ) && in_array( untrailingslashit( $url ), $excluded, true ) ) {
				unset( $map[ $lang ] );
			}
		}
		if ( $this->replacement ) {
			return array(); // Replacement responses never advertise alternates.
		}
		return $map;
	}

	/**
	 * Optional hreflang links between an original page and its language
	 * versions (custom pages with a language and "alternate of"). Disabled
	 * when a translation plugin manages hreflang.
	 */
	public function own_hreflang() {
		if ( ! Settings::get( 'hreflang_output' ) || $this->replacement || ! is_singular() || defined( 'ICL_SITEPRESS_VERSION' ) || function_exists( 'pll_the_languages' ) || class_exists( 'TRP_Translate_Press' ) ) {
			return;
		}
		$id    = (int) get_queried_object_id();
		$meta  = get_post_meta( $id, '_cgb_page', true );
		$root  = is_array( $meta ) && ! empty( $meta['alternate_of'] ) ? (int) $meta['alternate_of'] : $id;
		$group = array( $root => (string) get_bloginfo( 'language' ) );
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 50, 'meta_key' => '_cgb_page', 'fields' => 'ids' ) ) as $pid ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$m = get_post_meta( $pid, '_cgb_page', true );
			if ( is_array( $m ) && ! empty( $m['alternate_of'] ) && (int) $m['alternate_of'] === $root && ! empty( $m['language'] ) ) {
				$group[ (int) $pid ] = $m['language'];
			}
		}
		if ( count( $group ) < 2 || ! isset( $group[ $id ] ) ) {
			return;
		}
		foreach ( $group as $pid => $lang ) {
			$s = self::get( $pid );
			if ( Directives::excluded_from_hreflang( $s, (bool) Settings::get( 'hreflang_exclude_noindex' ) ) ) {
				continue;
			}
			printf( "<link rel=\"alternate\" hreflang=\"%s\" href=\"%s\">\n", esc_attr( $lang ), esc_url( get_permalink( $pid ) ) );
		}
		printf( "<link rel=\"alternate\" hreflang=\"x-default\" href=\"%s\">\n", esc_url( get_permalink( $root ) ) );
	}

	/**
	 * Conflicts between our settings and SEO plugins / site settings.
	 *
	 * @param int $post_id Post.
	 * @return string[]
	 */
	public static function conflicts( $post_id ) {
		$s   = self::get( $post_id );
		$out = array();
		if ( ! get_option( 'blog_public' ) ) {
			$out[] = __( 'Settings → Reading → "Discourage search engines" is on: the whole site is noindex regardless of page settings.', 'customgeoblock' );
		}
		if ( ! $s['managed'] ) {
			return $out;
		}
		$ours_noindex = 'noindex' === $s['index'];
		$yoast        = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
		if ( defined( 'WPSEO_VERSION' ) && '' !== $yoast && ( '1' === (string) $yoast ) !== $ours_noindex ) {
			$out[] = __( 'Yoast SEO has a different index setting for this page. CustomGeoBlock’s setting is output; consider aligning Yoast to avoid confusion.', 'customgeoblock' );
		}
		$rm = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( defined( 'RANK_MATH_VERSION' ) && is_array( $rm ) && $rm && in_array( 'noindex', $rm, true ) !== $ours_noindex ) {
			$out[] = __( 'Rank Math has a different index setting for this page. CustomGeoBlock’s setting is output.', 'customgeoblock' );
		}
		$sp = get_post_meta( $post_id, '_seopress_robots_index', true );
		if ( defined( 'SEOPRESS_VERSION' ) && '' !== $sp && ( 'yes' === $sp ) !== $ours_noindex ) {
			$out[] = __( 'SEOPress has a different index setting for this page. CustomGeoBlock’s setting is output.', 'customgeoblock' );
		}
		if ( 'noindex' === $s['index'] && 'include' === $s['sitemap'] ) {
			$out[] = __( 'A noindex page is set to appear in sitemaps. Search engines treat this as a mixed signal.', 'customgeoblock' );
		}
		if ( '' !== $s['canonical'] && 'noindex' === $s['index'] ) {
			$out[] = __( 'A canonical URL combined with noindex is a mixed signal; usually leave the canonical empty on noindex pages.', 'customgeoblock' );
		}
		return $out;
	}

	/**
	 * Detected SEO plugins.
	 *
	 * @return string[]
	 */
	public static function detected_plugins() {
		$out = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$out[] = 'Yoast SEO';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$out[] = 'Rank Math';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			$out[] = 'All in One SEO';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			$out[] = 'SEOPress';
		}
		return $out;
	}
}
