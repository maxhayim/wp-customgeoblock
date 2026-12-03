<?php
/**
 * Cache isolation.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Cache;

use CustomGeoBlock\Rules\Decision;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A response whose content depends on who the visitor is must not be stored
 * in a shared cache. When the decision is visitor-dependent (or always, in
 * "all" mode) this sends private/no-store headers and the "do not cache"
 * signals understood by common page-cache plugins. These signals only work
 * when the request reaches WordPress: edge caches that answer before PHP
 * runs must be configured separately (see docs/caching.md).
 */
class CacheManager {

	/** @var bool */
	private $applied = false;

	/**
	 * Hooks.
	 */
	public function register() {
		add_filter( 'rocket_override_donotcachepage', '__return_true' );
	}

	/**
	 * Apply for a decision.
	 *
	 * @param Decision $d Decision.
	 */
	public function apply( Decision $d ) {
		$mode = (string) Settings::get( 'cache_mode', 'auto' );
		if ( 'off' === $mode && $d->is_passthrough() ) {
			return;
		}
		if ( 'all' === $mode || ! $d->is_passthrough() || $d->varies || $d->notices ) {
			$this->no_store();
		}
	}

	/**
	 * Mark the response uncacheable for shared caches.
	 */
	public function no_store() {
		if ( $this->applied ) {
			return;
		}
		$this->applied = true;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared convention read by WP Rocket, W3 Total Cache, WP Super Cache and many hosts.
		}
		if ( ! defined( 'DONOTCDN' ) ) {
			define( 'DONOTCDN', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared cache-plugin convention.
		}
		do_action( 'litespeed_control_set_nocache', 'CustomGeoBlock: visitor-dependent response' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's public API.
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
			header( 'Vary: Accept-Language, Cookie', false );
			header( 'X-Accel-Expires: 0' ); // Nginx FastCGI / proxy cache.
			if ( Settings::get( 'cloudflare_apo_bypass' ) ) {
				header( 'cf-edge-cache: no-cache' ); // Cloudflare APO.
			}
		}
		/**
		 * Fires when a response was marked uncacheable (custom cache integrations).
		 */
		do_action( 'customgeoblock_no_store' );
	}

	/**
	 * Was no-store applied in this request?
	 *
	 * @return bool
	 */
	public function applied() {
		return $this->applied;
	}

	/**
	 * Detected caching layers, with notes.
	 *
	 * @return array name => note
	 */
	public static function detect() {
		$out = array();
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$out['WP Rocket'] = __( 'Honours DONOTCACHEPAGE. Expected compatible.', 'customgeoblock' );
		}
		if ( defined( 'LSCWP_V' ) ) {
			$out['LiteSpeed Cache'] = __( 'Receives litespeed_control_set_nocache. If LiteSpeed server-level cache serves pages without PHP, add a cache vary or exclude the affected URLs.', 'customgeoblock' );
		}
		if ( defined( 'W3TC' ) ) {
			$out['W3 Total Cache'] = __( 'Honours DONOTCACHEPAGE for page cache (disk: enhanced mode may serve files before PHP; check the guide).', 'customgeoblock' );
		}
		if ( defined( 'WPCACHEHOME' ) ) {
			$out['WP Super Cache'] = __( 'Honours DONOTCACHEPAGE. In "Expert" (mod_rewrite) mode cached files are served before PHP; use "Simple" mode or exclude affected URLs.', 'customgeoblock' );
		}
		if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) ) {
			$out['Cloudflare (APO)'] = __( 'CustomGeoBlock sends "cf-edge-cache: no-cache" on visitor-dependent responses. Verify with the testing procedure.', 'customgeoblock' );
		}
		if ( defined( 'WP_CACHE' ) && WP_CACHE && ! $out ) {
			$out['advanced-cache.php'] = __( 'A page cache drop-in is active. Confirm it honours DONOTCACHEPAGE or Cache-Control: private.', 'customgeoblock' );
		}
		if ( isset( $_SERVER['HTTP_X_VARNISH'] ) || isset( $_SERVER['HTTP_X_CACHE'] ) ) {
			$out['HTTP cache (Varnish / proxy)'] = __( 'An HTTP cache sits in front of WordPress. It must not cache responses with Cache-Control: private, or must vary on the attributes your rules use.', 'customgeoblock' );
		}
		return $out;
	}
}
