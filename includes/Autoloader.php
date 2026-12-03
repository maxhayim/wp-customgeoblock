<?php
/**
 * PSR-4 autoloader for the CustomGeoBlock namespace (no Composer needed at runtime).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock;

defined( 'ABSPATH' ) || exit;

/**
 * Maps CustomGeoBlock\Foo\Bar to includes/Foo/Bar.php.
 */
final class Autoloader {

	/**
	 * Register.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a class.
	 *
	 * @param string $class Class name.
	 */
	public static function load( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Za-z0-9_\\\\]+$/', $relative ) ) {
			return;
		}
		$file = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
