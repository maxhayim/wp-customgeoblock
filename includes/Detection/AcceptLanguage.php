<?php
/**
 * Accept-Language header parser (RFC 9110 §12.5.4).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Parses Accept-Language into LanguageTag objects ordered by preference.
 */
final class AcceptLanguage {

	const MAX_HEADER = 1024;
	const MAX_TAGS   = 24;

	/**
	 * Parse a header value.
	 *
	 * Entries with q=0 ("not acceptable") are dropped. Invalid entries are
	 * ignored. Ties keep header order.
	 *
	 * @param string $header Header value.
	 * @return LanguageTag[]
	 */
	public static function parse( $header ) {
		$header = substr( trim( (string) $header ), 0, self::MAX_HEADER );
		if ( '' === $header ) {
			return array();
		}
		$items = array();
		$pos   = 0;
		foreach ( explode( ',', $header ) as $entry ) {
			if ( count( $items ) >= self::MAX_TAGS ) {
				break;
			}
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}
			$segments = array_map( 'trim', explode( ';', $entry ) );
			$tag      = LanguageTag::parse( array_shift( $segments ) );
			if ( ! $tag ) {
				continue;
			}
			$q     = 1.0;
			$valid = true;
			foreach ( $segments as $param ) {
				if ( preg_match( '/^q\s*=\s*(.*)$/i', $param, $m ) ) {
					if ( ! preg_match( '/^(0(\.\d{0,3})?|1(\.0{0,3})?)$/', $m[1] ) ) {
						$valid = false;
						break;
					}
					$q = (float) $m[1];
				}
			}
			if ( ! $valid || $q <= 0.0 ) {
				continue;
			}
			$tag->q  = $q;
			$items[] = array( $tag, $pos++ );
		}
		usort(
			$items,
			static function ( $a, $b ) {
				if ( $a[0]->q === $b[0]->q ) {
					return $a[1] - $b[1];
				}
				return $a[0]->q < $b[0]->q ? 1 : -1;
			}
		);
		return array_map(
			static function ( $i ) {
				return $i[0];
			},
			$items
		);
	}

	/**
	 * Whether any of the visitor's tags match any pattern.
	 *
	 * @param LanguageTag[] $tags     Parsed tags.
	 * @param string[]      $patterns Pattern tags.
	 * @param string        $scope    any|primary.
	 * @param float         $min_q    Minimum weight (inclusive) for "any".
	 * @param string        $mode     smart|exact.
	 * @return bool
	 */
	public static function matches( array $tags, array $patterns, $scope = 'any', $min_q = 0.0, $mode = 'smart' ) {
		$candidates = array_values(
			array_filter(
				$tags,
				static function ( $t ) {
					return '*' !== $t->tag;
				}
			)
		);
		if ( 'primary' === $scope ) {
			$candidates = $candidates ? array( $candidates[0] ) : array();
		}
		foreach ( $candidates as $tag ) {
			if ( 'primary' !== $scope && $tag->q < $min_q ) {
				continue;
			}
			foreach ( $patterns as $p ) {
				if ( $tag->matches( $p, $mode ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
