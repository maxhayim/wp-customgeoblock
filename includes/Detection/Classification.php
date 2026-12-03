<?php
/**
 * Evidence-based network classification values.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Status constants and helpers. A classification result is
 * array( 'status' => string, 'provider' => ?string, 'detail' => ?string ).
 */
final class Classification {

	const DETECTED     = 'detected';
	const SUSPECTED    = 'suspected';
	const NOT_DETECTED = 'not_detected';
	const UNKNOWN      = 'unknown';

	const CATEGORIES = array( 'vpn', 'proxy', 'tor', 'datacenter' );

	/**
	 * Build a result.
	 *
	 * @param string      $status   Status.
	 * @param string|null $provider Provider id.
	 * @param string|null $detail   Detail.
	 * @return array
	 */
	public static function result( $status, $provider = null, $detail = null ) {
		return array(
			'status'   => $status,
			'provider' => $provider,
			'detail'   => $detail,
		);
	}

	/**
	 * Rank for merging (higher wins).
	 *
	 * @param string $status Status.
	 * @return int
	 */
	public static function rank( $status ) {
		$r = array(
			self::DETECTED     => 3,
			self::SUSPECTED    => 2,
			self::NOT_DETECTED => 1,
			self::UNKNOWN      => 0,
		);
		return isset( $r[ $status ] ) ? $r[ $status ] : 0;
	}

	/**
	 * Merge provider results: the strongest evidence wins.
	 *
	 * @param array[] $results Results.
	 * @return array
	 */
	public static function merge( array $results ) {
		$best = self::result( self::UNKNOWN );
		foreach ( $results as $r ) {
			if ( self::rank( $r['status'] ) > self::rank( $best['status'] ) ) {
				$best = $r;
			}
		}
		return $best;
	}

	/**
	 * Evaluate a condition value against a result.
	 *
	 * @param array  $result Classification.
	 * @param string $want   detected|detected_or_suspected|suspected|not_detected.
	 * @return bool|null Null when unknown.
	 */
	public static function test( $result, $want ) {
		$status = is_array( $result ) && isset( $result['status'] ) ? $result['status'] : self::UNKNOWN;
		if ( self::UNKNOWN === $status ) {
			return null;
		}
		switch ( $want ) {
			case 'detected':
				return self::DETECTED === $status;
			case 'suspected':
				return self::SUSPECTED === $status;
			case 'detected_or_suspected':
				return in_array( $status, array( self::DETECTED, self::SUSPECTED ), true );
			case 'not_detected':
				return self::NOT_DETECTED === $status;
		}
		return false;
	}
}
