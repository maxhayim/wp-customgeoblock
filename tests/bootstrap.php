<?php
/**
 * PHPUnit bootstrap for unit tests (no WordPress loaded).
 *
 * @package CustomGeoBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/wp-stubs.php';
