<?php
/**
 * Destination resolution with open-redirect protection.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rules;

use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an action into an absolute destination URL, or null when the target
 * is missing, unpublished or on a host the administrator has not allowed.
 */
final class Destinations {

	/**
	 * Destination for an action.
	 *
	 * @param array $action Action.
	 * @return string|null Absolute URL.
	 */
	public static function for_action( array $action ) {
		$type = isset( $action['type'] ) ? $action['type'] : '';
		if ( 'redirect' === $type && isset( $action['target'] ) && 'url' === $action['target'] ) {
			return self::resolve_url( isset( $action['url'] ) ? $action['url'] : '' );
		}
		if ( ! empty( $action['page_id'] ) ) {
			$post = get_post( (int) $action['page_id'] );
			if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
				return null;
			}
			$url = get_permalink( $post );
			return $url ? $url : null;
		}
		return null;
	}

	/**
	 * Resolve and authorise a URL or path.
	 *
	 * @param string $url URL or /path.
	 * @return string|null
	 */
	public static function resolve_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return null;
		}
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			return home_url( $url );
		}
		$parts = wp_parse_url( $url );
		if ( ! $parts || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$host = strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		if ( in_array( $host, self::allowed_hosts(), true ) ) {
			return $url;
		}
		return null;
	}

	/**
	 * Hosts redirects may go to: this site plus administrator-listed hosts.
	 *
	 * @return string[]
	 */
	public static function allowed_hosts() {
		$home  = wp_parse_url( home_url() );
		$hosts = array();
		if ( ! empty( $home['host'] ) ) {
			$hosts[] = strtolower( $home['host'] ) . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' );
			$hosts[] = strtolower( $home['host'] );
		}
		return array_values( array_unique( array_merge( $hosts, (array) Settings::get( 'redirect_allowed_hosts', array() ) ) ) );
	}

	/**
	 * Same-site return URL (for "continue"/"return" links). The value is a
	 * server-relative path such as REQUEST_URI (it already contains any
	 * sub-directory the site is installed in).
	 *
	 * @param string $value Untrusted value.
	 * @return string Safe absolute URL on this site (defaults to home).
	 */
	public static function safe_return( $value ) {
		$value = (string) $value;
		if ( '' !== $value && '/' === $value[0] && ( ! isset( $value[1] ) || ( '/' !== $value[1] && '\\' !== $value[1] ) ) && ! preg_match( '/[\x00-\x1f\s<>"]/', $value ) && strlen( $value ) < 2000 ) {
			$home = wp_parse_url( home_url() );
			return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' ) . $value;
		}
		return home_url( '/' );
	}
}
