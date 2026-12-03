<?php
/**
 * What was requested.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Plain value object describing the request (independent of WP globals so
 * the simulator can build one from a URL).
 */
final class RequestInfo {

	/** @var string Path without query, leading slash, e.g. /zh-cn/. */
	public $path = '/';

	/** @var string Full URL including query. */
	public $url = '';

	/** @var string Query string (without ?). */
	public $query = '';

	/** @var string HTTP method. */
	public $method = 'GET';

	/** @var bool */
	public $is_front_page = false;

	/** @var int Queried object id (post/page id) or 0. */
	public $object_id = 0;

	/** @var string Post type of the queried singular object. */
	public $post_type = '';

	/** @var bool */
	public $is_singular = false;

	/** @var int[] Category / term ids relevant to the request. */
	public $term_ids = array();

	/** @var bool */
	public $is_woocommerce = false;

	/** @var bool */
	public $is_404 = false;

	/**
	 * Build from an array.
	 *
	 * @param array $data Properties.
	 * @return self
	 */
	public static function from_array( array $data ) {
		$r = new self();
		foreach ( $data as $k => $v ) {
			if ( property_exists( $r, $k ) ) {
				$r->$k = $v;
			}
		}
		$r->path = self::normalize_path( $r->path );
		return $r;
	}

	/**
	 * Normalise a path: leading slash, decoded, no query, collapsed slashes.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function normalize_path( $path ) {
		$path = (string) $path;
		$q    = strpos( $path, '?' );
		if ( false !== $q ) {
			$path = substr( $path, 0, $q );
		}
		$path = rawurldecode( $path );
		$path = preg_replace( '#/+#', '/', '/' . ltrim( $path, '/' ) );
		return $path;
	}

	/**
	 * Is the method safe to redirect (GET/HEAD)?
	 *
	 * @return bool
	 */
	public function is_idempotent() {
		return in_array( strtoupper( $this->method ), array( 'GET', 'HEAD' ), true );
	}
}
