<?php
/**
 * Robots directive model (pure; no WordPress calls).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\SEO;

defined( 'ABSPATH' ) || exit;

/**
 * Page SEO settings → consistent robots directives for meta tags and
 * X-Robots-Tag headers.
 *
 * Settings array (post meta _cgb_seo):
 *   managed (bool), index (index|noindex), follow (follow|nofollow),
 *   nosnippet, noimageindex, noarchive (bool), max_snippet (int|''),
 *   max_image_preview (''|none|standard|large), max_video_preview (int|''),
 *   canonical (url|''), sitemap (default|include|exclude),
 *   hreflang (default|exclude), engines => [ bot => [index, follow] ].
 */
final class Directives {

	/**
	 * Search engines with crawler names and supported directives.
	 * Support is what each engine documents; honouring is up to the engine.
	 *
	 * @return array
	 */
	public static function engines() {
		return array(
			'googlebot'   => array(
				'label'      => 'Google',
				'supports'   => array( 'noindex', 'nofollow', 'nosnippet', 'noimageindex', 'max-snippet', 'max-image-preview', 'max-video-preview' ),
				'x_robots'   => true,
			),
			'bingbot'     => array(
				'label'      => 'Bing',
				'supports'   => array( 'noindex', 'nofollow', 'nosnippet', 'noarchive', 'max-snippet', 'max-image-preview', 'max-video-preview' ),
				'x_robots'   => true,
			),
			'baiduspider' => array(
				'label'      => 'Baidu',
				'supports'   => array( 'noindex', 'nofollow', 'noarchive' ),
				'x_robots'   => false,
			),
			'yandex'      => array(
				'label'      => 'Yandex',
				'supports'   => array( 'noindex', 'nofollow', 'noarchive' ),
				'x_robots'   => true,
			),
		);
	}

	/**
	 * Defaults (unmanaged: WordPress / SEO plugin settings apply).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'managed'           => false,
			'index'             => 'index',
			'follow'            => 'follow',
			'nosnippet'         => false,
			'noimageindex'      => false,
			'noarchive'         => false,
			'max_snippet'       => '',
			'max_image_preview' => '',
			'max_video_preview' => '',
			'canonical'         => '',
			'sitemap'           => 'default',
			'hreflang'          => 'default',
			'engines'           => array(),
		);
	}

	/**
	 * Recommended settings for a page purpose.
	 *
	 * @param string $purpose Purpose.
	 * @return array|null Null = leave untouched.
	 */
	public static function for_purpose( $purpose ) {
		if ( in_array( $purpose, array( 'welcome', 'access_denied', 'maintenance', 'vpn_info' ), true ) ) {
			return array_merge(
				self::defaults(),
				array(
					'managed'  => true,
					'index'    => 'noindex',
					'follow'   => 'follow',
					'sitemap'  => 'exclude',
					'hreflang' => 'exclude',
				)
			);
		}
		return null;
	}

	/**
	 * Sanitise settings.
	 *
	 * @param mixed $in Input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = self::defaults();

		$out['managed']           = ! empty( $in['managed'] );
		$out['index']             = isset( $in['index'] ) && 'noindex' === $in['index'] ? 'noindex' : 'index';
		$out['follow']            = isset( $in['follow'] ) && 'nofollow' === $in['follow'] ? 'nofollow' : 'follow';
		$out['nosnippet']         = ! empty( $in['nosnippet'] );
		$out['noimageindex']      = ! empty( $in['noimageindex'] );
		$out['noarchive']         = ! empty( $in['noarchive'] );
		$out['max_snippet']       = isset( $in['max_snippet'] ) && '' !== $in['max_snippet'] ? max( -1, (int) $in['max_snippet'] ) : '';
		$out['max_image_preview'] = isset( $in['max_image_preview'] ) && in_array( $in['max_image_preview'], array( 'none', 'standard', 'large' ), true ) ? $in['max_image_preview'] : '';
		$out['max_video_preview'] = isset( $in['max_video_preview'] ) && '' !== $in['max_video_preview'] ? max( -1, (int) $in['max_video_preview'] ) : '';
		$out['canonical']         = isset( $in['canonical'] ) && preg_match( '#^https?://#i', (string) $in['canonical'] ) ? (string) $in['canonical'] : '';
		$out['sitemap']           = isset( $in['sitemap'] ) && in_array( $in['sitemap'], array( 'include', 'exclude' ), true ) ? $in['sitemap'] : 'default';
		$out['hreflang']          = isset( $in['hreflang'] ) && 'exclude' === $in['hreflang'] ? 'exclude' : 'default';
		foreach ( array_keys( self::engines() ) as $bot ) {
			if ( ! empty( $in['engines'][ $bot ] ) && is_array( $in['engines'][ $bot ] ) ) {
				$e = $in['engines'][ $bot ];
				$v = array(
					'index'  => isset( $e['index'] ) && in_array( $e['index'], array( 'index', 'noindex' ), true ) ? $e['index'] : '',
					'follow' => isset( $e['follow'] ) && in_array( $e['follow'], array( 'follow', 'nofollow' ), true ) ? $e['follow'] : '',
				);
				if ( $v['index'] || $v['follow'] ) {
					$out['engines'][ $bot ] = $v;
				}
			}
		}
		return $out;
	}

	/**
	 * Universal robots directives as a wp_robots-style array.
	 *
	 * @param array $s Settings.
	 * @return array directive => true|string
	 */
	public static function robots_array( array $s ) {
		$r = array();
		if ( 'noindex' === $s['index'] ) {
			$r['noindex'] = true;
		}
		$r[ 'nofollow' === $s['follow'] ? 'nofollow' : 'follow' ] = true;
		foreach ( array( 'nosnippet', 'noimageindex', 'noarchive' ) as $flag ) {
			if ( ! empty( $s[ $flag ] ) ) {
				$r[ $flag ] = true;
			}
		}
		if ( '' !== $s['max_snippet'] ) {
			$r['max-snippet'] = (string) $s['max_snippet'];
		}
		if ( '' !== $s['max_image_preview'] ) {
			$r['max-image-preview'] = $s['max_image_preview'];
		}
		if ( '' !== $s['max_video_preview'] ) {
			$r['max-video-preview'] = (string) $s['max_video_preview'];
		}
		return $r;
	}

	/**
	 * Directive string: "noindex, follow, max-snippet:50".
	 *
	 * @param array $robots robots_array().
	 * @return string
	 */
	public static function to_string( array $robots ) {
		$parts = array();
		foreach ( $robots as $k => $v ) {
			$parts[] = true === $v ? $k : $k . ':' . $v;
		}
		return implode( ', ', $parts );
	}

	/**
	 * Per-engine directive strings (only engines with overrides), limited to
	 * the directives each engine documents.
	 *
	 * @param array $s Settings.
	 * @return array bot => string
	 */
	public static function engine_strings( array $s ) {
		$out = array();
		foreach ( self::engines() as $bot => $def ) {
			if ( empty( $s['engines'][ $bot ] ) ) {
				continue;
			}
			$e     = $s['engines'][ $bot ];
			$parts = array();
			$index = $e['index'] ? $e['index'] : $s['index'];
			$follow = $e['follow'] ? $e['follow'] : $s['follow'];
			if ( 'noindex' === $index && in_array( 'noindex', $def['supports'], true ) ) {
				$parts[] = 'noindex';
			} elseif ( 'index' === $index ) {
				$parts[] = 'index';
			}
			if ( 'nofollow' === $follow && in_array( 'nofollow', $def['supports'], true ) ) {
				$parts[] = 'nofollow';
			} else {
				$parts[] = 'follow';
			}
			$out[ $bot ] = implode( ', ', $parts );
		}
		return $out;
	}

	/**
	 * Does this configuration change anything versus the site defaults?
	 *
	 * @param array $s Settings.
	 * @return bool
	 */
	public static function is_restrictive( array $s ) {
		if ( empty( $s['managed'] ) ) {
			return false;
		}
		$r = self::robots_array( $s );
		unset( $r['follow'] );
		return (bool) $r || ! empty( $s['engines'] );
	}

	/**
	 * Is the page excluded from sitemaps?
	 *
	 * @param array $s                Settings.
	 * @param bool  $exclude_noindex  Exclude noindex pages automatically.
	 * @return bool
	 */
	public static function excluded_from_sitemap( array $s, $exclude_noindex ) {
		if ( empty( $s['managed'] ) ) {
			return false;
		}
		if ( 'exclude' === $s['sitemap'] ) {
			return true;
		}
		if ( 'include' === $s['sitemap'] ) {
			return false;
		}
		return $exclude_noindex && 'noindex' === $s['index'];
	}

	/**
	 * Is the page excluded from generated hreflang?
	 *
	 * @param array $s               Settings.
	 * @param bool  $exclude_noindex Exclude noindex pages automatically.
	 * @return bool
	 */
	public static function excluded_from_hreflang( array $s, $exclude_noindex ) {
		if ( empty( $s['managed'] ) ) {
			return false;
		}
		return 'exclude' === $s['hreflang'] || ( $exclude_noindex && 'noindex' === $s['index'] );
	}
}
