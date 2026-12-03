<?php
/**
 * Multisite support.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Multisite;

use CustomGeoBlock\Lifecycle;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * - Rules, settings, logs, custom pages and SEO are per site (site tables/options).
 * - Network admins can set defaults that sites inherit until they override them.
 * - Detection databases are stored once (shared data directory).
 * - New sites get tables when the plugin is network-active.
 */
final class Network {

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! is_multisite() ) {
			return;
		}
		add_action( 'wp_initialize_site', array( __CLASS__, 'new_site' ), 200 );
		add_action( 'network_admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'network_admin_edit_customgeoblock_network', array( __CLASS__, 'save' ) );
	}

	/**
	 * Install tables for a new site when network-active.
	 *
	 * @param \WP_Site $site Site.
	 */
	public static function new_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( CUSTOMGEOBLOCK_FILE ) ) ) {
			switch_to_blog( (int) $site->blog_id );
			Lifecycle::install_site();
			restore_current_blog();
		}
	}

	/**
	 * Network admin page.
	 */
	public static function menu() {
		add_submenu_page( 'settings.php', __( 'CustomGeoBlock network defaults', 'customgeoblock' ), 'CustomGeoBlock', 'manage_network_options', 'customgeoblock-network', array( __CLASS__, 'render' ) );
	}

	/**
	 * Keys network admins may set as defaults (no secrets, no per-site data).
	 *
	 * @return array key => label
	 */
	public static function keys() {
		return array(
			'trust_cloudflare'     => __( 'Trust Cloudflare connecting IP', 'customgeoblock' ),
			'trusted_proxies'      => __( 'Trusted proxies (one per line)', 'customgeoblock' ),
			'cache_mode'           => __( 'Cache protection (auto, all, off)', 'customgeoblock' ),
			'log_enabled'          => __( 'Enable request logging by default', 'customgeoblock' ),
			'log_ip'               => __( 'IP logging (none, anonymized, full)', 'customgeoblock' ),
			'log_retention_days'   => __( 'Log retention (days)', 'customgeoblock' ),
			'tor_enabled'          => __( 'Tor exit list', 'customgeoblock' ),
			'protect_woocommerce'  => __( 'Protect WooCommerce cart/checkout/account', 'customgeoblock' ),
		);
	}

	/**
	 * Render.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}
		$d = get_site_option( Settings::NETWORK_OPTION, array() );
		echo '<div class="wrap"><h1>' . esc_html__( 'CustomGeoBlock network defaults', 'customgeoblock' ) . '</h1>';
		echo '<p>' . esc_html__( 'Sites inherit these values until a site administrator changes them. Rules, custom pages, SEO settings, logs and credentials always stay per site.', 'customgeoblock' ) . '</p>';
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'customgeoblock' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( network_admin_url( 'edit.php?action=customgeoblock_network' ) ) . '">';
		wp_nonce_field( 'customgeoblock_network' );
		echo '<table class="form-table">';
		foreach ( self::keys() as $k => $label ) {
			$v = isset( $d[ $k ] ) ? $d[ $k ] : Settings::defaults()[ $k ];
			$v = is_array( $v ) ? implode( "\n", $v ) : ( is_bool( $v ) ? ( $v ? '1' : '0' ) : (string) $v );
			echo '<tr><th><label for="cgb-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( is_array( Settings::defaults()[ $k ] ) ) {
				echo '<textarea id="cgb-' . esc_attr( $k ) . '" name="cgb[' . esc_attr( $k ) . ']" rows="3" class="large-text code">' . esc_textarea( $v ) . '</textarea>';
			} else {
				echo '<input id="cgb-' . esc_attr( $k ) . '" name="cgb[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '" class="regular-text">';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Save.
	 */
	public static function save() {
		check_admin_referer( 'customgeoblock_network' );
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'customgeoblock' ) );
		}
		$in  = isset( $_POST['cgb'] ) ? (array) wp_unslash( $_POST['cgb'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$out = array();
		foreach ( self::keys() as $k => $label ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = Settings::sanitize( $k, $in[ $k ] );
			}
		}
		update_site_option( Settings::NETWORK_OPTION, $out );
		wp_safe_redirect( add_query_arg( 'updated', '1', network_admin_url( 'settings.php?page=customgeoblock-network' ) ) );
		exit;
	}
}
