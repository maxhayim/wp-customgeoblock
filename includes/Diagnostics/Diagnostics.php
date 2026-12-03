<?php
/**
 * System information and downloadable diagnostics (no secrets, no full IPs).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Diagnostics;

use CustomGeoBlock\Cache\CacheManager;
use CustomGeoBlock\Network\IpUtils;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Security\Credentials;
use CustomGeoBlock\SEO\SeoManager;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the System Information report.
 */
final class Diagnostics {

	/**
	 * Report.
	 *
	 * @param bool $redact Anonymise IPs and remove site identifiers.
	 * @return array
	 */
	public static function report( $redact = true ) {
		global $wpdb, $wp_version;
		$plugin = Plugin::instance();
		$ip     = $plugin->ip_resolver()->resolve( $_SERVER ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$mask   = static function ( $v ) use ( $redact ) {
			return $redact && $v ? IpUtils::anonymize( $v ) . ' (anonymised)' : $v;
		};
		$headers = array();
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_CF_IPCOUNTRY', 'HTTP_ACCEPT_LANGUAGE' ) as $h ) {
			if ( isset( $_SERVER[ $h ] ) ) {
				$headers[ $h ] = in_array( $h, array( 'HTTP_CF_IPCOUNTRY', 'HTTP_ACCEPT_LANGUAGE' ), true ) ? sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) : ( $redact ? '[present]' : sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) );
			}
		}
		$providers = array();
		foreach ( $plugin->geo()->providers() as $id => $p ) {
			$providers[ 'geo:' . $id ] = array(
				'enabled'      => $plugin->geo()->enabled( $id ),
				'available'    => $p->is_available(),
				'external'     => $p->is_external(),
				'capabilities' => $p->capabilities(),
				'health'       => $p->health(),
			);
		}
		foreach ( $plugin->network()->providers() as $id => $p ) {
			$providers[ 'network:' . $id ] = array(
				'covers'   => $p->covers(),
				'external' => $p->is_external(),
				'health'   => $p->health(),
			);
		}
		$settings = Settings::all();
		if ( $redact ) {
			$settings['trusted_proxies']        = count( (array) $settings['trusted_proxies'] ) . ' entries';
			$settings['maxmind_account_id']     = $settings['maxmind_account_id'] ? '[set]' : '';
			$settings['http_provider_url']      = $settings['http_provider_url'] ? '[set]' : '';
			$settings['http_network_url']       = $settings['http_network_url'] ? '[set]' : '';
			$settings['cloudflare_ranges']      = count( (array) $settings['cloudflare_ranges'] ) . ' entries';
			$settings['restrictions']['geo']['exception_ips'] = count( (array) $settings['restrictions']['geo']['exception_ips'] ) . ' entries';
		}
		$rules = $plugin->rules()->all();
		return array(
			'generated'         => gmdate( 'c' ),
			'plugin_version'    => CUSTOMGEOBLOCK_VERSION,
			'db_schema'         => (int) get_option( 'customgeoblock_db_version' ),
			'wordpress'         => $wp_version,
			'php'               => PHP_VERSION,
			'database'          => $wpdb->db_server_info(),
			'multisite'         => is_multisite(),
			'site'              => $redact ? '[redacted]' : home_url( '/' ),
			'php_extensions'    => array(
				'sodium' => extension_loaded( 'sodium' ),
				'zlib'   => extension_loaded( 'zlib' ),
				'zip'    => class_exists( '\ZipArchive' ),
				'intl'   => extension_loaded( 'intl' ),
			),
			'enforcement'       => array(
				'constant_disabled'  => defined( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT' ) && CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT,
				'emergency_disabled' => (bool) get_option( Settings::EMERGENCY ),
			),
			'ip_resolution'     => array(
				'resolved_ip'    => $mask( $ip['ip'] ),
				'source'         => $ip['source'],
				'remote_addr'    => $mask( $ip['peer'] ),
				'via_cloudflare' => $ip['via_cloudflare'],
				'chain_length'   => count( $ip['chain'] ),
				'notes'          => $redact ? array_map( array( __CLASS__, 'redact_ips' ), $ip['notes'] ) : $ip['notes'],
				'headers'        => $headers,
			),
			'credentials'       => array_map(
				static function ( $k ) {
					return Credentials::has( $k ) ? ( Credentials::from_constant( $k ) ? 'set (constant)' : 'set' ) : 'not set';
				},
				array_combine( Credentials::KEYS, Credentials::KEYS )
			),
			'data_dir_public'   => $plugin->databases()->dir_is_public(),
			'databases'         => $plugin->databases()->installed(),
			'update_status'     => $plugin->databases()->status(),
			'providers'         => $providers,
			'ip_lists'          => $plugin->ip_lists()->totals(),
			'rules'             => array(
				'total'   => count( $rules ),
				'enabled' => count( $plugin->rules()->enabled() ),
				'actions' => array_count_values(
					array_map(
						static function ( $r ) {
							return $r['action']['type'];
						},
						$rules
					)
				),
			),
			'seo_plugins'       => SeoManager::detected_plugins(),
			'seo_managed_pages' => count( SeoManager::index() ),
			'blog_public'       => (bool) get_option( 'blog_public' ),
			'cache_layers'      => CacheManager::detect(),
			'settings'          => $settings,
			'cron'              => array(
				'updates' => wp_next_scheduled( \CustomGeoBlock\Database\DatabaseManager::CRON_HOOK ),
				'cleanup' => wp_next_scheduled( \CustomGeoBlock\Logging\Logger::CRON_HOOK ),
			),
		);
	}

	/**
	 * Replace IP addresses in a string with anonymised versions.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function redact_ips( $s ) {
		return preg_replace_callback(
			'/\b(?:\d{1,3}\.){3}\d{1,3}\b|\b[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7}\b/i',
			static function ( $m ) {
				$a = IpUtils::anonymize( $m[0] );
				return $a ? $a . '/x' : $m[0];
			},
			(string) $s
		);
	}
}
