<?php
/**
 * Uninstall: data is removed only when "Delete all data on uninstall" is on.
 *
 * @package CustomGeoBlock
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove data for the current site.
 */
function customgeoblock_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'customgeoblock_settings', array() );
	if ( empty( $settings['uninstall_delete_data'] ) ) {
		return;
	}
	foreach ( array( 'cgb_ip_ranges', 'cgb_logs', 'cgb_stats' ) as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . $t ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'customgeoblock_' ) . '%', $wpdb->esc_like( '_transient_cgb_' ) . '%', $wpdb->esc_like( '_transient_timeout_cgb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_post_meta_by_key( '_cgb_seo' );
	delete_post_meta_by_key( '_cgb_page' );
	foreach ( array( 'customgeoblock_update_databases', 'customgeoblock_cleanup' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

/**
 * Remove the shared data directory (databases).
 */
function customgeoblock_uninstall_files() {
	$dir = defined( 'CUSTOMGEOBLOCK_DATA_DIR' ) ? CUSTOMGEOBLOCK_DATA_DIR : WP_CONTENT_DIR . '/customgeoblock-data';
	$dir = rtrim( (string) $dir, '/\\' );
	if ( ! is_dir( $dir ) || basename( $dir ) === basename( WP_CONTENT_DIR ) ) {
		return;
	}
	foreach ( (array) glob( $dir . '/{,.}*', GLOB_BRACE ) as $f ) {
		if ( is_file( $f ) ) {
			wp_delete_file( $f );
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

$customgeoblock_delete_files = false;
if ( is_multisite() ) {
	$customgeoblock_all = true;
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $customgeoblock_site ) {
		switch_to_blog( $customgeoblock_site );
		$customgeoblock_s = get_option( 'customgeoblock_settings', array() );
		$customgeoblock_all = $customgeoblock_all && ! empty( $customgeoblock_s['uninstall_delete_data'] );
		customgeoblock_uninstall_site();
		restore_current_blog();
	}
	if ( $customgeoblock_all ) {
		delete_site_option( 'customgeoblock_network_defaults' );
		$customgeoblock_delete_files = true;
	}
} else {
	$customgeoblock_s            = get_option( 'customgeoblock_settings', array() );
	$customgeoblock_delete_files = ! empty( $customgeoblock_s['uninstall_delete_data'] );
	customgeoblock_uninstall_site();
}
if ( $customgeoblock_delete_files ) {
	customgeoblock_uninstall_files();
}
