<?php
/**
 * Rule sanitisation, validation and conflict warnings.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rules;

use CustomGeoBlock\Conditions\ConditionRegistry;
use CustomGeoBlock\Detection\LanguageTag;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Turns untrusted rule input into a clean rule array and reports problems.
 */
class RuleValidator {

	/** @var ConditionRegistry */
	private $conditions;

	/**
	 * Constructor.
	 *
	 * @param ConditionRegistry $conditions Registry.
	 */
	public function __construct( ConditionRegistry $conditions ) {
		$this->conditions = $conditions;
	}

	/**
	 * Generate a rule id.
	 *
	 * @return string
	 */
	public static function new_id() {
		return 'r_' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 );
	}

	/**
	 * Sanitise a rule.
	 *
	 * @param array $in Input.
	 * @return array
	 */
	public function sanitize( array $in ) {
		$id   = isset( $in['id'] ) && preg_match( '/^[a-z0-9_\-]{3,40}$/i', (string) $in['id'] ) ? (string) $in['id'] : self::new_id();
		$rule = array(
			'id'                  => $id,
			'name'                => isset( $in['name'] ) ? substr( sanitize_text_field( (string) $in['name'] ), 0, 190 ) : '',
			'description'         => isset( $in['description'] ) ? substr( sanitize_textarea_field( (string) $in['description'] ), 0, 2000 ) : '',
			'enabled'             => ! empty( $in['enabled'] ),
			'priority'            => isset( $in['priority'] ) ? max( -1000, min( 1000, (int) $in['priority'] ) ) : 10,
			'conditions'          => $this->sanitize_group( isset( $in['conditions'] ) ? $in['conditions'] : array(), false ),
			'exceptions'          => $this->sanitize_group( isset( $in['exceptions'] ) ? $in['exceptions'] : array(), false ),
			'scope'               => $this->sanitize_group( isset( $in['scope'] ) ? $in['scope'] : array(), true ),
			'action'              => $this->sanitize_action( isset( $in['action'] ) && is_array( $in['action'] ) ? $in['action'] : array() ),
			'schedule'            => array(
				'start'    => Settings::datetime_local( isset( $in['schedule']['start'] ) ? $in['schedule']['start'] : '' ),
				'end'      => Settings::datetime_local( isset( $in['schedule']['end'] ) ? $in['schedule']['end'] : '' ),
				'timezone' => isset( $in['schedule']['timezone'] ) && self::valid_timezone( $in['schedule']['timezone'] ) ? (string) $in['schedule']['timezone'] : '',
			),
			'unknown'             => isset( $in['unknown'] ) && 'match' === $in['unknown'] ? 'match' : 'no_match',
			'respect_preferences' => ! isset( $in['respect_preferences'] ) || ! empty( $in['respect_preferences'] ),
			'tags'                => array_values( array_filter( array_map( 'sanitize_key', isset( $in['tags'] ) ? (array) $in['tags'] : array() ) ) ),
			'created'             => isset( $in['created'] ) ? (int) $in['created'] : time(),
			'modified'            => time(),
		);
		if ( '' === $rule['name'] ) {
			$rule['name'] = __( 'Untitled rule', 'customgeoblock' );
		}
		return $rule;
	}

	/**
	 * Valid timezone identifier?
	 *
	 * @param string $tz Timezone.
	 * @return bool
	 */
	private static function valid_timezone( $tz ) {
		return is_string( $tz ) && in_array( $tz, timezone_identifiers_list(), true );
	}

	/**
	 * Sanitise a group recursively.
	 *
	 * @param mixed $g            Group.
	 * @param bool  $request_only Only request fields allowed (scope).
	 * @param int   $depth        Depth.
	 * @return array
	 */
	public function sanitize_group( $g, $request_only, $depth = 0 ) {
		$g     = is_array( $g ) ? $g : array();
		$out   = array(
			'type'   => 'group',
			'match'  => isset( $g['match'] ) && 'any' === $g['match'] ? 'any' : 'all',
			'negate' => ! empty( $g['negate'] ),
			'items'  => array(),
		);
		$items = isset( $g['items'] ) && is_array( $g['items'] ) ? array_slice( $g['items'], 0, 50 ) : array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( isset( $item['type'] ) && 'group' === $item['type'] ) {
				if ( $depth < 4 ) {
					$out['items'][] = $this->sanitize_group( $item, $request_only, $depth + 1 );
				}
				continue;
			}
			$c = $this->sanitize_condition( $item );
			if ( $c && ( ! $request_only || in_array( $c['field'], $this->conditions->request_fields(), true ) ) ) {
				$out['items'][] = $c;
			}
		}
		return $out;
	}

	/**
	 * Sanitise one condition.
	 *
	 * @param array $c Condition.
	 * @return array|null
	 */
	public function sanitize_condition( array $c ) {
		$defs  = $this->conditions->definitions();
		$field = isset( $c['field'] ) ? (string) $c['field'] : '';
		if ( ! isset( $defs[ $field ] ) ) {
			return null;
		}
		$def = $defs[ $field ];
		$op  = isset( $c['operator'] ) && in_array( $c['operator'], $def['operators'], true ) ? $c['operator'] : $def['operators'][0];
		$raw = isset( $c['value'] ) ? $c['value'] : array();
		$opt = isset( $c['options'] ) && is_array( $c['options'] ) ? $c['options'] : array();

		$value   = array();
		$options = array();
		switch ( $def['value'] ) {
			case 'countries':
				$value = Settings::codes( $raw, '/^[A-Z]{2}$/' );
				break;
			case 'continents':
				$value = Settings::codes( $raw, '/^(AF|AN|AS|EU|NA|OC|SA)$/' );
				break;
			case 'languages':
				foreach ( Settings::to_list( $raw ) as $t ) {
					$tag = LanguageTag::parse( $t );
					if ( $tag ) {
						$value[] = $tag->tag;
					}
				}
				if ( isset( $opt['scope'] ) ) {
					$options['scope'] = 'primary' === $opt['scope'] ? 'primary' : 'any';
				}
				if ( isset( $opt['min_q'] ) && '' !== $opt['min_q'] ) {
					$options['min_q'] = max( 0, min( 1, round( (float) $opt['min_q'], 3 ) ) );
				}
				if ( isset( $opt['mode'] ) ) {
					$options['mode'] = 'exact' === $opt['mode'] ? 'exact' : 'smart';
				}
				break;
			case 'ips':
				$value = Settings::ip_list( $raw );
				break;
			case 'numbers':
				$value = array_values( array_filter( array_map( array( Settings::class, 'asn' ), Settings::to_list( $raw ) ) ) );
				break;
			case 'classification':
				$v     = is_array( $raw ) ? reset( $raw ) : $raw;
				$value = array( in_array( $v, array( 'detected', 'suspected', 'detected_or_suspected', 'not_detected' ), true ) ? $v : 'detected' );
				break;
			case 'boolean':
				$v     = is_array( $raw ) ? reset( $raw ) : $raw;
				$value = array( false === $v ? false : filter_var( $v, FILTER_VALIDATE_BOOLEAN ) );
				break;
			case 'pages':
			case 'posts':
			case 'categories':
				$value = array_values( array_filter( array_map( 'absint', Settings::to_list( $raw ) ) ) );
				break;
			case 'post_types':
			case 'roles':
				$value = array_values( array_filter( array_map( 'sanitize_key', Settings::to_list( $raw ) ) ) );
				break;
			case 'weekdays':
				$value = array_values(
					array_filter(
						array_map( 'intval', Settings::to_list( $raw ) ),
						static function ( $d ) {
							return $d >= 1 && $d <= 7;
						}
					)
				);
				break;
			case 'visitor_status':
				$v     = is_array( $raw ) ? reset( $raw ) : $raw;
				$value = array( 'returning' === $v ? 'returning' : 'first_time' );
				break;
			case 'date_range':
				$list  = Settings::to_list( $raw );
				$value = array(
					isset( $list[0] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $list[0] ) ? $list[0] : '',
					isset( $list[1] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $list[1] ) ? $list[1] : '',
				);
				break;
			case 'time_range':
				$list  = Settings::to_list( $raw );
				$value = array(
					isset( $list[0] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $list[0] ) ? $list[0] : '00:00',
					isset( $list[1] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $list[1] ) ? $list[1] : '23:59',
				);
				break;
			case 'cookie':
				$options['name']  = isset( $opt['name'] ) ? preg_replace( '/[^A-Za-z0-9_\-\.]/', '', (string) $opt['name'] ) : '';
				$options['value'] = isset( $opt['value'] ) ? substr( sanitize_text_field( (string) $opt['value'] ), 0, 200 ) : '';
				break;
			default: // tags / text.
				$value = array_slice( array_map( 'sanitize_text_field', Settings::to_list( $raw ) ), 0, 200 );
				if ( 'regex' === $op ) {
					$value = array_values( array_filter( $value, array( ConditionRegistry::class, 'regex_is_valid' ) ) );
				}
				if ( 'subdivision' === $field ) {
					$value = Settings::codes( $value, '/^[A-Z]{2}-[A-Z0-9]{1,3}$/' );
				}
		}
		$out = array(
			'type'     => 'condition',
			'field'    => $field,
			'operator' => $op,
			'value'    => $value,
			'negate'   => ! empty( $c['negate'] ),
		);
		if ( $options ) {
			$out['options'] = $options;
		}
		return $out;
	}

	/**
	 * Sanitise an action.
	 *
	 * @param array $a Action.
	 * @return array
	 */
	public function sanitize_action( array $a ) {
		$type = isset( $a['type'] ) && in_array( $a['type'], RuleEngine::ACTIONS, true ) ? $a['type'] : 'allow';
		$out  = array( 'type' => $type );
		$page = isset( $a['page_id'] ) ? absint( $a['page_id'] ) : 0;
		switch ( $type ) {
			case 'block':
				$out['status']      = isset( $a['status'] ) && 451 === (int) $a['status'] ? 451 : 403;
				$out['page_id']     = $page;
				$out['message']     = isset( $a['message'] ) ? wp_kses_post( (string) $a['message'] ) : '';
				$out['contact_url'] = isset( $a['contact_url'] ) ? esc_url_raw( (string) $a['contact_url'] ) : '';
				break;
			case 'page':
				$out['page_id'] = $page;
				break;
			case 'redirect':
				$out['target']         = isset( $a['target'] ) && 'url' === $a['target'] ? 'url' : 'page';
				$out['page_id']        = $page;
				$out['url']            = isset( $a['url'] ) ? self::sanitize_url_or_path( $a['url'] ) : '';
				$out['status']         = isset( $a['status'] ) && in_array( (int) $a['status'], array( 301, 302, 307, 308 ), true ) ? (int) $a['status'] : 302;
				$out['preserve_query'] = ! empty( $a['preserve_query'] );
				$out['allow_non_get']  = ! empty( $a['allow_non_get'] );
				break;
			case 'welcome':
				$out['mode']           = isset( $a['mode'] ) && in_array( $a['mode'], array( 'redirect', 'replace', 'interstitial' ), true ) ? $a['mode'] : 'interstitial';
				$out['page_id']        = $page;
				$out['frequency']      = isset( $a['frequency'] ) && in_array( $a['frequency'], array( 'session', 'once', 'days', 'every_visit' ), true ) ? $a['frequency'] : 'session';
				$out['days']           = isset( $a['days'] ) ? max( 1, min( 365, (int) $a['days'] ) ) : 7;
				$out['title']          = isset( $a['title'] ) ? sanitize_text_field( (string) $a['title'] ) : '';
				$out['message']        = isset( $a['message'] ) ? wp_kses_post( (string) $a['message'] ) : '';
				$out['continue_label'] = isset( $a['continue_label'] ) ? sanitize_text_field( (string) $a['continue_label'] ) : '';
				$out['show_selector']  = ! empty( $a['show_selector'] );
				break;
			case 'maintenance':
				$out['page_id']     = $page;
				$out['title']       = isset( $a['title'] ) ? sanitize_text_field( (string) $a['title'] ) : '';
				$out['message']     = isset( $a['message'] ) ? wp_kses_post( (string) $a['message'] ) : '';
				$out['retry_after'] = isset( $a['retry_after'] ) ? max( 0, min( 604800, (int) $a['retry_after'] ) ) : 3600;
				$out['countdown']   = ! empty( $a['countdown'] );
				$out['until']       = Settings::datetime_local( isset( $a['until'] ) ? $a['until'] : '' );
				break;
			case 'notice':
				$out['style']        = isset( $a['style'] ) && in_array( $a['style'], array( 'banner', 'modal' ), true ) ? $a['style'] : 'banner';
				$out['position']     = isset( $a['position'] ) && 'bottom' === $a['position'] ? 'bottom' : 'top';
				$out['title']        = isset( $a['title'] ) ? sanitize_text_field( (string) $a['title'] ) : '';
				$out['message']      = isset( $a['message'] ) ? wp_kses_post( (string) $a['message'] ) : '';
				$out['link_url']     = isset( $a['link_url'] ) ? self::sanitize_url_or_path( $a['link_url'] ) : '';
				$out['link_label']   = isset( $a['link_label'] ) ? sanitize_text_field( (string) $a['link_label'] ) : '';
				$out['dismissible']  = ! isset( $a['dismissible'] ) || ! empty( $a['dismissible'] );
				$out['dismiss_days'] = isset( $a['dismiss_days'] ) ? max( 0, min( 365, (int) $a['dismiss_days'] ) ) : 30;
				break;
		}
		return $out;
	}

	/**
	 * Accept "/path", "https://host/path"; reject other schemes.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function sanitize_url_or_path( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( '/' === $v[0] && ( ! isset( $v[1] ) || '/' !== $v[1] ) && false === strpos( $v, '\\' ) ) {
			return '/' . ltrim( preg_replace( '/[\s<>"]/', '', $v ), '/' );
		}
		$url = esc_url_raw( $v, array( 'http', 'https' ) );
		return $url ? $url : '';
	}

	/**
	 * Errors that prevent enabling a rule.
	 *
	 * @param array $rule Clean rule.
	 * @return string[]
	 */
	public function errors( array $rule ) {
		$e = array();
		$a = $rule['action'];
		switch ( $a['type'] ) {
			case 'page':
				if ( ! $this->published_page( $a['page_id'] ) ) {
					$e[] = __( 'Choose a published WordPress page to display.', 'customgeoblock' );
				}
				break;
			case 'redirect':
				if ( 'page' === $a['target'] && ! $this->published_page( $a['page_id'] ) ) {
					$e[] = __( 'Choose a published destination page.', 'customgeoblock' );
				}
				if ( 'url' === $a['target'] && null === Destinations::resolve_url( $a['url'] ) ) {
					$e[] = __( 'The redirect URL must be on this site or on a host listed under Settings → Allowed redirect hosts.', 'customgeoblock' );
				}
				break;
			case 'welcome':
				if ( in_array( $a['mode'], array( 'redirect', 'replace' ), true ) && ! $this->published_page( $a['page_id'] ) ) {
					$e[] = __( 'Choose a published welcome page, or use the built-in interstitial.', 'customgeoblock' );
				}
				break;
		}
		if ( in_array( $a['type'], array( 'block', 'maintenance' ), true ) && ! empty( $a['page_id'] ) && ! $this->published_page( $a['page_id'] ) ) {
			$e[] = __( 'The selected page is not published.', 'customgeoblock' );
		}
		if ( $rule['schedule']['start'] && $rule['schedule']['end'] && $rule['schedule']['end'] <= $rule['schedule']['start'] ) {
			$e[] = __( 'The expiration date must be after the activation date.', 'customgeoblock' );
		}
		return $e;
	}

	/**
	 * Non-blocking warnings: SEO risks, overlaps, unreachable rules.
	 *
	 * @param array   $rule  Clean rule.
	 * @param array[] $rules All rules (including this one).
	 * @return string[]
	 */
	public function warnings( array $rule, array $rules ) {
		$w = array();
		$a = $rule['action'];
		if ( empty( $rule['conditions']['items'] ) && in_array( $a['type'], array( 'block', 'redirect', 'page', 'maintenance' ), true ) ) {
			$w[] = __( 'This rule has no conditions, so it applies to every visitor in its scope.', 'customgeoblock' );
		}
		if ( 'redirect' === $a['type'] && in_array( $a['status'], array( 301, 308 ), true ) ) {
			$w[] = __( 'Permanent redirects (301/308) are cached by browsers and tell search engines to replace the original URL. Use 302 for visitor-dependent redirects.', 'customgeoblock' );
		}
		if ( in_array( $a['type'], array( 'page', 'welcome' ), true ) && ! empty( $a['page_id'] ) && ( 'page' === $a['type'] || 'replace' === $a['mode'] ) ) {
			$seo = get_post_meta( (int) $a['page_id'], '_cgb_seo', true );
			if ( is_array( $seo ) && ! empty( $seo['managed'] ) && 'noindex' === ( isset( $seo['index'] ) ? $seo['index'] : '' ) ) {
				$w[] = __( 'Same-URL replacement with a noindex page: the replacement page’s robots settings are NOT applied to the original URL. If the custom page needs its own indexing, redirect (302) to its dedicated URL instead.', 'customgeoblock' );
			}
		}
		if ( 'redirect' === $a['type'] && 'page' === $a['target'] && (int) get_option( 'page_on_front' ) === (int) $a['page_id'] && 'page' === get_option( 'show_on_front' ) ) {
			$w[] = __( 'The destination is the homepage.', 'customgeoblock' );
		}
		// Unreachable: an earlier enabled, unconditional, terminal rule with whole-site scope.
		$sorted = RuleEngine::sort_rules( $rules );
		foreach ( $sorted as $other ) {
			if ( $other['id'] === $rule['id'] ) {
				break;
			}
			if ( ! empty( $other['enabled'] ) && empty( $other['conditions']['items'] ) && empty( $other['scope']['items'] ) && empty( $other['schedule']['start'] ) && empty( $other['schedule']['end'] ) && 'notice' !== $other['action']['type'] && 'welcome' !== $other['action']['type'] ) {
				/* translators: %s: rule name */
				$w[] = sprintf( __( 'Unreachable: the earlier rule "%s" matches every visitor and stops evaluation.', 'customgeoblock' ), $other['name'] );
				break;
			}
			if ( ! empty( $other['enabled'] ) && 'notice' !== $other['action']['type'] && wp_json_encode( $other['conditions'] ) === wp_json_encode( $rule['conditions'] ) && wp_json_encode( $other['scope'] ) === wp_json_encode( $rule['scope'] ) ) {
				/* translators: %s: rule name */
				$w[] = sprintf( __( 'Overlap: the earlier rule "%s" has identical conditions and scope, so this rule can only act when that one is suppressed.', 'customgeoblock' ), $other['name'] );
			}
		}
		return $w;
	}

	/**
	 * Is a page published?
	 *
	 * @param int $id Page id.
	 * @return bool
	 */
	private function published_page( $id ) {
		$p = $id ? get_post( (int) $id ) : null;
		return $p && 'publish' === $p->post_status && in_array( $p->post_type, array( 'page', 'post' ), true ) && '' === $p->post_password;
	}
}
