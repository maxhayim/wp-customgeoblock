<?php
/**
 * Administrator lockout prevention.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Security;

use CustomGeoBlock\Plugin;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a configuration against the current administrator.
 *
 * The wp-admin, wp-login.php, REST, AJAX and cron are always exempt, so the
 * administrator can always reach the dashboard. This guard checks whether a
 * configuration would block or redirect the current administrator's own
 * front-end visits (logged in and logged out) and reports it before saving.
 */
final class LockoutGuard {

	/**
	 * Check a candidate configuration against the current administrator.
	 *
	 * @param array[]    $rules        Rules.
	 * @param array|null $restrictions Restrictions.
	 * @return string[] Warnings.
	 */
	public static function check( array $rules, $restrictions = null ) {
		$plugin   = Plugin::instance();
		$warnings = array();
		$engine   = $plugin->engine( $rules, array(), $restrictions );
		$request  = \CustomGeoBlock\Frontend\RequestHandler::request_for_url( home_url( '/' ) );
		foreach ( array( true, false ) as $logged_in ) {
			$v = $plugin->request_handler()->build_visitor( $_SERVER, array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! $logged_in ) {
				$v->set( 'logged_in', false );
				$v->set( 'roles', array() );
			}
			$d = $engine->evaluate( $v, $request );
			if ( in_array( $d->type, array( 'block', 'maintenance' ), true ) ) {
				$warnings[] = $logged_in
					/* translators: %s: reason */
					? sprintf( __( 'Lockout risk: with this configuration YOUR front-end visits (logged in) would be restricted: %s The dashboard stays reachable.', 'customgeoblock' ), $d->reason )
					/* translators: %s: reason */
					: sprintf( __( 'When you are logged out, your front-end visits from this IP would be restricted: %s', 'customgeoblock' ), $d->reason );
			}
		}
		if ( empty( Settings::get( 'bypass_roles' ) ) ) {
			$warnings[] = __( 'No roles bypass restrictions. Consider keeping "administrator" in the bypass list.', 'customgeoblock' );
		}
		return $warnings;
	}
}
