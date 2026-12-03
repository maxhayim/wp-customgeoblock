<?php
/**
 * Condition definitions and evaluators.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Conditions;

use CustomGeoBlock\Detection\AcceptLanguage;
use CustomGeoBlock\Detection\Classification;
use CustomGeoBlock\Detection\LanguageTag;
use CustomGeoBlock\Detection\Visitor;
use CustomGeoBlock\Network\IpUtils;
use CustomGeoBlock\Rules\RequestInfo;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates single conditions with three-valued results:
 * true, false, or null (unknown — the attribute could not be determined).
 *
 * A condition is array( field, operator, value, negate, options ).
 */
class ConditionRegistry {

	/** @var array|null Cached definitions. */
	private $defs;

	/** @var array Third-party conditions: field => definition with 'callback'. */
	private $custom = array();

	/**
	 * Register a custom condition.
	 *
	 * @param string $field Field key.
	 * @param array  $def   Definition: label, group, operators, value, callback(cond, Visitor, RequestInfo): ?bool.
	 */
	public function register( $field, array $def ) {
		if ( isset( $def['callback'] ) && is_callable( $def['callback'] ) ) {
			$this->custom[ $field ] = $def;
			$this->defs             = null;
		}
	}

	/**
	 * All condition definitions (for the builder UI and validation).
	 *
	 * @return array
	 */
	public function definitions() {
		if ( null !== $this->defs ) {
			return $this->defs;
		}
		$list_ops = array( 'in', 'not_in' );
		$class    = array( 'is' );
		$defs     = array(
			'country'          => array( 'group' => 'visitor', 'label' => __( 'Country', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'countries', 'needs' => 'geo' ),
			'continent'        => array( 'group' => 'visitor', 'label' => __( 'Continent', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'continents', 'needs' => 'geo' ),
			'subdivision'      => array( 'group' => 'visitor', 'label' => __( 'State / province / region (ISO 3166-2)', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'tags', 'needs' => 'geo', 'placeholder' => 'US-CA, CN-GD, DE-BY' ),
			'city'             => array( 'group' => 'visitor', 'label' => __( 'City', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'tags', 'needs' => 'geo' ),
			'language'         => array( 'group' => 'visitor', 'label' => __( 'Browser language', 'customgeoblock' ), 'operators' => array( 'matches', 'not_matches' ), 'value' => 'languages', 'options' => array( 'scope', 'min_q', 'mode' ) ),
			'primary_language' => array( 'group' => 'visitor', 'label' => __( 'Primary preferred language', 'customgeoblock' ), 'operators' => array( 'matches', 'not_matches' ), 'value' => 'languages', 'options' => array( 'mode' ) ),
			'ip'               => array( 'group' => 'network', 'label' => __( 'IP address, range or CIDR', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'ips' ),
			'vpn'              => array( 'group' => 'network', 'label' => __( 'VPN classification', 'customgeoblock' ), 'operators' => $class, 'value' => 'classification', 'needs' => 'network' ),
			'proxy'            => array( 'group' => 'network', 'label' => __( 'Proxy classification', 'customgeoblock' ), 'operators' => $class, 'value' => 'classification', 'needs' => 'network' ),
			'tor'              => array( 'group' => 'network', 'label' => __( 'Tor exit node', 'customgeoblock' ), 'operators' => $class, 'value' => 'classification', 'needs' => 'network' ),
			'datacenter'       => array( 'group' => 'network', 'label' => __( 'Hosting / datacenter network', 'customgeoblock' ), 'operators' => $class, 'value' => 'classification', 'needs' => 'network' ),
			'asn'              => array( 'group' => 'network', 'label' => __( 'ASN', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'numbers', 'needs' => 'geo' ),
			'network_provider' => array( 'group' => 'network', 'label' => __( 'Network provider (organisation)', 'customgeoblock' ), 'operators' => array( 'contains', 'not_contains' ), 'value' => 'tags', 'needs' => 'geo' ),
			'front_page'       => array( 'group' => 'request', 'label' => __( 'Homepage', 'customgeoblock' ), 'operators' => array( 'is' ), 'value' => 'boolean' ),
			'page'             => array( 'group' => 'request', 'label' => __( 'Requested page', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'pages' ),
			'post'             => array( 'group' => 'request', 'label' => __( 'Requested post', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'posts' ),
			'post_type'        => array( 'group' => 'request', 'label' => __( 'Post type', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'post_types' ),
			'category'         => array( 'group' => 'request', 'label' => __( 'Post category', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'categories' ),
			'url_path'         => array( 'group' => 'request', 'label' => __( 'URL path', 'customgeoblock' ), 'operators' => array( 'equals', 'starts_with', 'wildcard', 'regex' ), 'value' => 'tags', 'placeholder' => '/shop/*' ),
			'url'              => array( 'group' => 'request', 'label' => __( 'Requested URL (with query)', 'customgeoblock' ), 'operators' => array( 'contains', 'wildcard', 'regex' ), 'value' => 'tags' ),
			'woocommerce'      => array( 'group' => 'request', 'label' => __( 'WooCommerce page', 'customgeoblock' ), 'operators' => array( 'is' ), 'value' => 'boolean' ),
			'logged_in'        => array( 'group' => 'user', 'label' => __( 'Logged in', 'customgeoblock' ), 'operators' => array( 'is' ), 'value' => 'boolean' ),
			'role'             => array( 'group' => 'user', 'label' => __( 'User role', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'roles' ),
			'visitor_status'   => array( 'group' => 'user', 'label' => __( 'First-time or returning visitor', 'customgeoblock' ), 'operators' => array( 'is' ), 'value' => 'visitor_status' ),
			'pref_language'    => array( 'group' => 'user', 'label' => __( 'Visitor-selected language', 'customgeoblock' ), 'operators' => array( 'matches', 'not_matches' ), 'value' => 'languages' ),
			'pref_region'      => array( 'group' => 'user', 'label' => __( 'Visitor-selected region', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'countries' ),
			'cookie'           => array( 'group' => 'user', 'label' => __( 'Cookie', 'customgeoblock' ), 'operators' => array( 'exists', 'not_exists', 'equals', 'contains' ), 'value' => 'cookie' ),
			'date'             => array( 'group' => 'time', 'label' => __( 'Date', 'customgeoblock' ), 'operators' => array( 'between' ), 'value' => 'date_range' ),
			'time'             => array( 'group' => 'time', 'label' => __( 'Time of day', 'customgeoblock' ), 'operators' => array( 'between' ), 'value' => 'time_range' ),
			'weekday'          => array( 'group' => 'time', 'label' => __( 'Day of the week', 'customgeoblock' ), 'operators' => $list_ops, 'value' => 'weekdays' ),
		);
		foreach ( $this->custom as $field => $def ) {
			$defs[ $field ] = array_merge( array( 'group' => 'custom', 'operators' => array( 'is' ), 'value' => 'text' ), $def );
		}
		$this->defs = $defs;
		return $defs;
	}

	/**
	 * Request-only fields (usable in rule scope).
	 *
	 * @return string[]
	 */
	public function request_fields() {
		$out = array();
		foreach ( $this->definitions() as $k => $d ) {
			if ( 'request' === $d['group'] ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	/**
	 * Evaluate a condition.
	 *
	 * @param array       $c Condition.
	 * @param Visitor     $v Visitor.
	 * @param RequestInfo $r Request.
	 * @return bool|null
	 */
	public function evaluate( array $c, Visitor $v, RequestInfo $r ) {
		$field  = isset( $c['field'] ) ? (string) $c['field'] : '';
		$op     = isset( $c['operator'] ) ? (string) $c['operator'] : 'in';
		$value  = isset( $c['value'] ) ? $c['value'] : null;
		$opts   = isset( $c['options'] ) && is_array( $c['options'] ) ? $c['options'] : array();
		$values = is_array( $value ) ? array_values( $value ) : ( null === $value || '' === $value ? array() : array( $value ) );

		if ( isset( $this->custom[ $field ] ) ) {
			$res = call_user_func( $this->custom[ $field ]['callback'], $c, $v, $r );
			return null === $res ? null : (bool) $res;
		}

		switch ( $field ) {
			case 'country':
				return $this->in_list( $v->get( 'country' ), $values, $op, true );
			case 'continent':
				return $this->in_list( $v->get( 'continent' ), $values, $op, true );
			case 'subdivision':
				$subs = $v->get( 'subdivisions' );
				if ( null === $subs ) {
					return null;
				}
				$hit = (bool) array_intersect( array_map( 'strtoupper', (array) $subs ), array_map( 'strtoupper', $values ) );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'city':
				$city = $v->get( 'city' );
				if ( null === $city ) {
					return null;
				}
				$hit = in_array( self::lower( $city ), array_map( array( __CLASS__, 'lower' ), $values ), true );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'language':
			case 'primary_language':
			case 'pref_language':
				if ( 'pref_language' === $field ) {
					$pref = $v->get( 'pref_language' );
					if ( null === $pref || '' === $pref ) {
						return null;
					}
					$tag  = LanguageTag::parse( $pref );
					$tags = $tag ? array( $tag ) : array();
				} else {
					$tags = $v->get( 'languages' );
				}
				if ( ! $tags ) {
					return null; // No Accept-Language header: unknown, not "other language".
				}
				$scope = 'primary_language' === $field ? 'primary' : ( isset( $opts['scope'] ) && 'primary' === $opts['scope'] ? 'primary' : 'any' );
				$min_q = isset( $opts['min_q'] ) ? max( 0.0, min( 1.0, (float) $opts['min_q'] ) ) : 0.0;
				$mode  = isset( $opts['mode'] ) && 'exact' === $opts['mode'] ? 'exact' : 'smart';
				$hit   = AcceptLanguage::matches( $tags, array_map( 'strval', $values ), $scope, $min_q, $mode );
				return 'not_matches' === $op ? ! $hit : $hit;
			case 'ip':
				$ip = $v->get( 'ip' );
				if ( null === $ip ) {
					return null;
				}
				$hit = IpUtils::matches_any( $ip, array_map( 'strval', $values ) );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'vpn':
			case 'proxy':
			case 'tor':
			case 'datacenter':
				return Classification::test( $v->get( $field ), $values ? (string) $values[0] : 'detected' );
			case 'asn':
				$asn = $v->get( 'asn' );
				if ( null === $asn ) {
					return null;
				}
				$nums = array_map(
					static function ( $n ) {
						return (int) preg_replace( '/^AS/i', '', (string) $n );
					},
					$values
				);
				$hit  = in_array( (int) $asn, $nums, true );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'network_provider':
				$org = $v->get( 'network_provider' );
				if ( null === $org ) {
					return null;
				}
				$hit = false;
				foreach ( $values as $needle ) {
					if ( '' !== $needle && false !== stripos( $org, (string) $needle ) ) {
						$hit = true;
						break;
					}
				}
				return 'not_contains' === $op ? ! $hit : $hit;
			case 'front_page':
				return $this->bool_is( $r->is_front_page, $values );
			case 'woocommerce':
				return $this->bool_is( $r->is_woocommerce, $values );
			case 'page':
			case 'post':
				$ids = array_map( 'intval', $values );
				$hit = $r->is_singular && $r->object_id && in_array( (int) $r->object_id, $ids, true );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'post_type':
				$hit = $r->is_singular && in_array( $r->post_type, $values, true );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'category':
				$hit = (bool) array_intersect( array_map( 'intval', $r->term_ids ), array_map( 'intval', $values ) );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'url_path':
				return $this->match_strings( $r->path, $values, $op );
			case 'url':
				return $this->match_strings( $r->url, $values, $op );
			case 'logged_in':
				return $this->bool_is( (bool) $v->get( 'logged_in' ), $values );
			case 'role':
				$hit = (bool) array_intersect( (array) $v->get( 'roles' ), $values );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'visitor_status':
				$returning = $v->get( 'returning' );
				if ( null === $returning ) {
					return null;
				}
				$want = $values ? (string) $values[0] : 'first_time';
				return 'returning' === $want ? (bool) $returning : ! $returning;
			case 'pref_region':
				return $this->in_list( $v->get( 'pref_region' ), $values, $op, true );
			case 'cookie':
				$cookies = (array) $v->get( 'cookies' );
				$name    = isset( $opts['name'] ) ? (string) $opts['name'] : ( $values ? (string) $values[0] : '' );
				$needle  = isset( $opts['value'] ) ? (string) $opts['value'] : '';
				$exists  = '' !== $name && array_key_exists( $name, $cookies );
				switch ( $op ) {
					case 'exists':
						return $exists;
					case 'not_exists':
						return ! $exists;
					case 'equals':
						return $exists && (string) $cookies[ $name ] === $needle;
					case 'contains':
						return $exists && '' !== $needle && false !== strpos( (string) $cookies[ $name ], $needle );
				}
				return false;
			case 'date':
				$now   = $v->get( 'now' );
				$from  = isset( $opts['from'] ) ? (string) $opts['from'] : ( isset( $values[0] ) ? (string) $values[0] : '' );
				$to    = isset( $opts['to'] ) ? (string) $opts['to'] : ( isset( $values[1] ) ? (string) $values[1] : '' );
				$today = $now->format( 'Y-m-d' );
				return ( '' === $from || $today >= $from ) && ( '' === $to || $today <= $to );
			case 'time':
				$now  = $v->get( 'now' );
				$from = isset( $opts['from'] ) ? (string) $opts['from'] : ( isset( $values[0] ) ? (string) $values[0] : '00:00' );
				$to   = isset( $opts['to'] ) ? (string) $opts['to'] : ( isset( $values[1] ) ? (string) $values[1] : '23:59' );
				$t    = $now->format( 'H:i' );
				if ( $from <= $to ) {
					return $t >= $from && $t <= $to;
				}
				return $t >= $from || $t <= $to; // Overnight window.
			case 'weekday':
				$now = $v->get( 'now' );
				$hit = in_array( (int) $now->format( 'N' ), array_map( 'intval', $values ), true );
				return 'not_in' === $op ? ! $hit : $hit;
		}
		return false; // Unknown field never matches.
	}

	/**
	 * Case-insensitive membership with unknown handling.
	 *
	 * @param string|null $actual Value.
	 * @param array       $values List.
	 * @param string      $op     in|not_in.
	 * @param bool        $upper  Compare upper-case.
	 * @return bool|null
	 */
	private function in_list( $actual, array $values, $op, $upper ) {
		if ( null === $actual || '' === $actual ) {
			return null;
		}
		$norm = $upper ? 'strtoupper' : 'strval';
		$hit  = in_array( $norm( (string) $actual ), array_map( $norm, array_map( 'strval', $values ) ), true );
		return 'not_in' === $op ? ! $hit : $hit;
	}

	/**
	 * Boolean comparison.
	 *
	 * @param bool  $actual Value.
	 * @param array $values [ true|false|'1'|'0' ].
	 * @return bool
	 */
	private function bool_is( $actual, array $values ) {
		$want = $values ? filter_var( $values[0], FILTER_VALIDATE_BOOLEAN ) : true;
		return (bool) $actual === $want;
	}

	/**
	 * String pattern matching.
	 *
	 * @param string $subject Subject.
	 * @param array  $values  Patterns.
	 * @param string $op      Operator.
	 * @return bool
	 */
	private function match_strings( $subject, array $values, $op ) {
		foreach ( $values as $p ) {
			$p = (string) $p;
			if ( '' === $p ) {
				continue;
			}
			switch ( $op ) {
				case 'equals':
					$hit = self::untrail( strtolower( $subject ) ) === self::untrail( strtolower( $p ) );
					break;
				case 'starts_with':
					$hit = 0 === stripos( $subject, $p );
					break;
				case 'contains':
					$hit = false !== stripos( $subject, $p );
					break;
				case 'regex':
					$hit = self::safe_regex( $p, $subject );
					break;
				default:
					$hit = self::wildcard( $p, $subject );
			}
			if ( $hit ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Wildcard (*) match, case-insensitive, anchored.
	 *
	 * @param string $pattern Pattern.
	 * @param string $subject Subject.
	 * @return bool
	 */
	public static function wildcard( $pattern, $subject ) {
		$re = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
		return 1 === preg_match( $re, $subject );
	}

	/**
	 * Validate a regular expression supplied by an administrator.
	 *
	 * @param string $pattern Pattern body (delimiters added).
	 * @return bool
	 */
	public static function regex_is_valid( $pattern ) {
		return false !== @preg_match( '#' . str_replace( '#', '\#', $pattern ) . '#i', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Run an admin regex with backtrack limits.
	 *
	 * @param string $pattern Pattern body.
	 * @param string $subject Subject.
	 * @return bool
	 */
	public static function safe_regex( $pattern, $subject ) {
		$old = ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.backtrack_limit', '10000' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$res = @preg_match( '#' . str_replace( '#', '\#', $pattern ) . '#i', $subject ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		ini_set( 'pcre.backtrack_limit', (string) $old ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		return 1 === $res;
	}

	/**
	 * Multibyte-safe lower case.
	 *
	 * @param string $s String.
	 * @return string
	 */
	public static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
	}

	/**
	 * Remove a trailing slash except for the root path.
	 *
	 * @param string $s Path.
	 * @return string
	 */
	private static function untrail( $s ) {
		return '/' === $s ? $s : rtrim( $s, '/' );
	}
}
