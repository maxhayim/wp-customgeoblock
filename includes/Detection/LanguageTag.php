<?php
/**
 * BCP 47 language tag model and matching.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * A parsed BCP 47 tag (language[-script][-region][-variants...]).
 */
final class LanguageTag {

	/** @var string Full tag, canonical case (zh-Hant-TW). */
	public $tag;

	/** @var string Lower-case primary language subtag. */
	public $language;

	/** @var string|null Title-case script subtag. */
	public $script;

	/** @var string|null Upper-case region subtag (or 3-digit UN M.49). */
	public $region;

	/** @var float Quality weight from Accept-Language. */
	public $q = 1.0;

	/**
	 * Default scripts for macrolanguages whose region implies a script.
	 * Only applied when the tag has no explicit script.
	 *
	 * @var array
	 */
	private static $region_scripts = array(
		'zh' => array(
			'CN' => 'Hans',
			'SG' => 'Hans',
			'MY' => 'Hans',
			'TW' => 'Hant',
			'HK' => 'Hant',
			'MO' => 'Hant',
		),
		'sr' => array(
			'RS' => 'Cyrl',
			'ME' => 'Latn',
		),
		'pa' => array(
			'IN' => 'Guru',
			'PK' => 'Arab',
		),
	);

	/**
	 * Parse a tag string.
	 *
	 * @param string $raw Tag.
	 * @return self|null
	 */
	public static function parse( $raw ) {
		$raw = trim( (string) $raw );
		$raw = str_replace( '_', '-', $raw );
		if ( '*' === $raw ) {
			$t           = new self();
			$t->tag      = '*';
			$t->language = '*';
			return $t;
		}
		if ( ! preg_match( '/^[A-Za-z]{2,8}(-[A-Za-z0-9]{1,8}){0,8}$/', $raw ) ) {
			return null;
		}
		$parts       = explode( '-', $raw );
		$t           = new self();
		$t->language = strtolower( array_shift( $parts ) );
		$canon       = array( $t->language );
		$stage       = 0; // 0 = expect extlang/script, 1 = expect region, 2 = rest.
		foreach ( $parts as $p ) {
			$len = strlen( $p );
			if ( $stage <= 0 && 4 === $len && ctype_alpha( $p ) ) {
				$t->script = ucfirst( strtolower( $p ) );
				$canon[]   = $t->script;
				$stage     = 1;
				continue;
			}
			if ( $stage <= 1 && ( ( 2 === $len && ctype_alpha( $p ) ) || ( 3 === $len && ctype_digit( $p ) ) ) ) {
				$t->region = strtoupper( $p );
				$canon[]   = $t->region;
				$stage     = 2;
				continue;
			}
			if ( 0 === $stage && 3 === $len && ctype_alpha( $p ) ) {
				$canon[] = strtolower( $p ); // extlang.
				continue;
			}
			$canon[] = strtolower( $p );
			$stage   = 2;
		}
		$t->tag = implode( '-', $canon );
		return $t;
	}

	/**
	 * Explicit script, or the script implied by language + region.
	 *
	 * @return string|null
	 */
	public function effective_script() {
		if ( $this->script ) {
			return $this->script;
		}
		if ( $this->region && isset( self::$region_scripts[ $this->language ][ $this->region ] ) ) {
			return self::$region_scripts[ $this->language ][ $this->region ];
		}
		return null;
	}

	/**
	 * Match this (visitor) tag against an administrator pattern.
	 *
	 * Smart mode compares only the subtags present in the pattern:
	 *  - "zh"      matches every Chinese tag;
	 *  - "zh-Hans" matches zh-Hans, zh-CN, zh-SG, zh-Hans-HK;
	 *  - "zh-TW"   matches zh-TW and zh-Hant-TW;
	 *  - "*"       matches any tag.
	 * Exact mode requires the whole tag to be equal (case-insensitive).
	 *
	 * @param string $pattern Pattern tag.
	 * @param string $mode    smart|exact.
	 * @return bool
	 */
	public function matches( $pattern, $mode = 'smart' ) {
		$p = self::parse( $pattern );
		if ( ! $p || '*' === $this->tag ) {
			return false;
		}
		if ( '*' === $p->tag ) {
			return true;
		}
		if ( 'exact' === $mode ) {
			return strtolower( $p->tag ) === strtolower( $this->tag );
		}
		if ( $p->language !== $this->language ) {
			return false;
		}
		if ( $p->script && $p->script !== $this->effective_script() ) {
			return false;
		}
		if ( $p->region && $p->region !== $this->region ) {
			return false;
		}
		return true;
	}
}
