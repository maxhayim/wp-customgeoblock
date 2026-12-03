<?php
/**
 * WordPress privacy integration.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Suggests privacy-policy text. CustomGeoBlock stores no data linked to a
 * user account or e-mail address, so personal-data exporters/erasers (which
 * are keyed by e-mail) have nothing to return; logs can be deleted from
 * Visitor Logs → Delete all logs.
 */
class Privacy {

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'policy_text' ) );
	}

	/**
	 * Add suggested policy text.
	 */
	public function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'CustomGeoBlock suggests the following. Adjust it to match the features you enabled. This text is not legal advice.', 'customgeoblock' ) . '</p>';
		$text .= '<p>' . esc_html__( 'This website uses your IP address and your browser’s language setting to decide which version of a page to show you or whether access is available in your region. Location is estimated from your IP address using a database stored on this server; it is not precise and may be wrong, for example when you use a VPN.', 'customgeoblock' ) . '</p>';
		$text .= '<p>' . esc_html__( 'We may set these first-party cookies: cgb_pref (your chosen language or region, up to the configured number of days), cgb_w_* (whether you have seen a welcome page), cgb_n_* (whether you dismissed a notice) and cgb_v (whether you visited before, only if a rule uses it). They contain no personal data.', 'customgeoblock' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If request logging is enabled, we store the time, the page requested, the estimated country, browser language, network classification and the action taken. IP addresses are not stored unless the site owner enables anonymised or full IP logging. Logs are deleted automatically after the configured retention period.', 'customgeoblock' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If the site owner enables an external geolocation or VPN detection service, your IP address is sent to that service to look up your location or network type.', 'customgeoblock' ) . '</p>';
		wp_add_privacy_policy_content( 'CustomGeoBlock', wp_kses_post( wpautop( $text, false ) ) );
	}
}
