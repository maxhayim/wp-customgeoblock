<?php
/**
 * Activation, deactivation and per-site installation.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock;

use CustomGeoBlock\Database\DatabaseManager;
use CustomGeoBlock\Database\Schema;
use CustomGeoBlock\Logging\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Activation never enables rules or restrictions.
 */
final class Lifecycle {

	/**
	 * Activation (network-wide activation installs on every site).
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Install for the current site.
	 */
	public static function install_site() {
		Schema::install();
		update_option( Schema::VERSION_OPTION, CUSTOMGEOBLOCK_DB_VERSION, true );
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, array(), '', true );
		}
		if ( false === get_option( Rules\RuleRepository::OPTION, false ) ) {
			add_option( Rules\RuleRepository::OPTION, array(), '', true );
		}
		if ( ! wp_next_scheduled( Logger::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Logger::CRON_HOOK );
		}
		update_option( 'customgeoblock_version', CUSTOMGEOBLOCK_VERSION, true );
	}

	/**
	 * Deactivation: stop cron jobs; keep data.
	 *
	 * @param bool $network_wide Network deactivation.
	 */
	public static function deactivate( $network_wide = false ) {
		$clear = static function () {
			wp_clear_scheduled_hook( DatabaseManager::CRON_HOOK );
			wp_clear_scheduled_hook( Logger::CRON_HOOK );
		};
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				$clear();
				restore_current_blog();
			}
			return;
		}
		$clear();
	}
}
