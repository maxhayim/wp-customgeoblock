<?php
/**
 * Custom tables and migrations.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Tables (per site, using the site's table prefix):
 *  - cgb_ip_ranges: IP allow/block lists and network-intelligence lists.
 *  - cgb_logs:      optional request log.
 *  - cgb_stats:     optional daily aggregate counters.
 */
final class Schema {

	const VERSION_OPTION = 'customgeoblock_db_version';

	/**
	 * Table names for the current site.
	 *
	 * @return array
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'ip_ranges' => $wpdb->prefix . 'cgb_ip_ranges',
			'logs'      => $wpdb->prefix . 'cgb_logs',
			'stats'     => $wpdb->prefix . 'cgb_stats',
		);
	}

	/**
	 * Run migrations when the stored version is older.
	 */
	public static function maybe_upgrade() {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		if ( $current >= CUSTOMGEOBLOCK_DB_VERSION ) {
			return;
		}
		self::install();
		/**
		 * Fires after CustomGeoBlock database migrations ran.
		 *
		 * @param int $from Previous schema version.
		 * @param int $to   New schema version.
		 */
		do_action( 'customgeoblock_migrated', $current, CUSTOMGEOBLOCK_DB_VERSION );
		update_option( self::VERSION_OPTION, CUSTOMGEOBLOCK_DB_VERSION, true );
	}

	/**
	 * Create or update tables (dbDelta is idempotent).
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$t['ip_ranges']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  list_key varchar(32) NOT NULL,
  ip_version tinyint(1) unsigned NOT NULL,
  range_start varbinary(16) NOT NULL,
  range_end varbinary(16) NOT NULL,
  spec varchar(100) NOT NULL,
  source varchar(64) NOT NULL DEFAULT 'manual',
  note varchar(255) NOT NULL DEFAULT '',
  expires_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY lookup (list_key,ip_version,range_start),
  KEY source (source)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$t['logs']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  ip varchar(45) DEFAULT NULL,
  country char(2) DEFAULT NULL,
  region varchar(16) DEFAULT NULL,
  language varchar(35) DEFAULT NULL,
  vpn varchar(16) DEFAULT NULL,
  proxy varchar(16) DEFAULT NULL,
  tor varchar(16) DEFAULT NULL,
  rule_id varchar(40) DEFAULT NULL,
  rule_name varchar(190) DEFAULT NULL,
  action varchar(20) NOT NULL,
  stage varchar(20) NOT NULL DEFAULT '',
  path varchar(255) NOT NULL DEFAULT '',
  destination varchar(255) NOT NULL DEFAULT '',
  status smallint(3) unsigned NOT NULL DEFAULT 200,
  provider varchar(40) DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY country (country),
  KEY action (action),
  KEY rule_id (rule_id)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$t['stats']} (
  stat_date date NOT NULL,
  metric varchar(32) NOT NULL,
  dim varchar(64) NOT NULL DEFAULT '',
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (stat_date,metric,dim)
) $charset;"
		);
	}

	/**
	 * Drop all tables for the current site (uninstall).
	 */
	public static function drop() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		delete_option( self::VERSION_OPTION );
	}
}
