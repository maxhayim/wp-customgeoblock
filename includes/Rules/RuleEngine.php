<?php
/**
 * Deterministic rule evaluation.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rules;

use CustomGeoBlock\Conditions\ConditionRegistry;
use CustomGeoBlock\Detection\LanguageTag;
use CustomGeoBlock\Detection\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluation order (documented in docs/rule-builder.md):
 *
 *  1. Trusted IP / ASN allowlist         → normal site, nothing else runs.
 *  2. IP / ASN blocklist                 → block.
 *  3. Geographic restrictions            → block.
 *  4. Rules, by priority (lowest number first, then list order):
 *     - "notice" rules are non-terminal: collected, evaluation continues;
 *     - every other action is terminal: the first match decides;
 *     - "allow" is terminal: it stops evaluation and shows the normal site.
 *  5. No match                           → normal site.
 *
 * Users with a bypass role skip stages 2–3 and block/maintenance rules.
 * Visitor-selected preferences never skip stages 1–3 or block/maintenance.
 */
class RuleEngine {

	const RESTRICTIVE = array( 'block', 'maintenance' );
	const CONTENT     = array( 'page', 'redirect', 'welcome', 'notice' );
	const ACTIONS     = array( 'allow', 'block', 'page', 'redirect', 'welcome', 'maintenance', 'notice' );

	/** @var ConditionRegistry */
	private $conditions;

	/** @var array */
	private $config;

	/** @var array Environment callbacks. */
	private $env;

	/**
	 * Constructor.
	 *
	 * @param ConditionRegistry $conditions Conditions.
	 * @param array             $config     rules, restrictions, bypass_roles, preferences_override.
	 * @param array             $env        Callbacks: ip_list(ip, list): ?array, destination(action): ?string path,
	 *                                      welcome_seen(rule): bool, notice_dismissed(rule): bool.
	 */
	public function __construct( ConditionRegistry $conditions, array $config, array $env = array() ) {
		$this->conditions = $conditions;
		$this->config     = array_merge(
			array(
				'rules'                => array(),
				'restrictions'         => array(),
				'bypass_roles'         => array( 'administrator' ),
				'preferences_override' => true,
			),
			$config
		);
		$this->env        = array_merge(
			array(
				'ip_list'          => static function () {
					return null;
				},
				'destination'      => static function () {
					return null;
				},
				'welcome_seen'     => static function () {
					return false;
				},
				'notice_dismissed' => static function () {
					return false;
				},
			),
			$env
		);
	}

	/**
	 * Rules sorted by priority then original position.
	 *
	 * @param array[] $rules Rules.
	 * @return array[]
	 */
	public static function sort_rules( array $rules ) {
		$i = 0;
		foreach ( $rules as &$r ) {
			$r['_pos'] = $i++;
		}
		unset( $r );
		usort(
			$rules,
			static function ( $a, $b ) {
				$pa = isset( $a['priority'] ) ? (int) $a['priority'] : 10;
				$pb = isset( $b['priority'] ) ? (int) $b['priority'] : 10;
				return $pa === $pb ? $a['_pos'] - $b['_pos'] : $pa - $pb;
			}
		);
		return $rules;
	}

	/**
	 * Evaluate a request.
	 *
	 * @param Visitor     $v     Visitor.
	 * @param RequestInfo $r     Request.
	 * @param bool        $trace Record a per-rule trace.
	 * @return Decision
	 */
	public function evaluate( Visitor $v, RequestInfo $r, $trace = false ) {
		$d      = new Decision();
		$res    = $this->config['restrictions'];
		$bypass = $this->is_bypass_user( $v );
		$ip     = $v->get( 'ip' );

		// 1. Trusted allowlist.
		if ( $ip ) {
			$entry = call_user_func( $this->env['ip_list'], $ip, 'allow' );
			if ( $entry ) {
				$d->varies = true;
				return $this->finish( $d, 'allow', 'ip_allow', null, array(), sprintf( 'IP %s is on the trusted allowlist (%s).', $ip, isset( $entry['spec'] ) ? $entry['spec'] : '' ) );
			}
		}
		if ( ! empty( $res['asn_allow'] ) ) {
			$asn = $v->get( 'asn' );
			if ( null !== $asn && in_array( (int) $asn, array_map( 'intval', $res['asn_allow'] ), true ) ) {
				$d->varies = true;
				return $this->finish( $d, 'allow', 'asn_allow', null, array(), sprintf( 'ASN %d is on the trusted allowlist.', $asn ) );
			}
		}

		$block_action = $this->global_block_action();

		if ( ! $bypass ) {
			// 2. Blocklists.
			if ( $ip ) {
				$entry = call_user_func( $this->env['ip_list'], $ip, 'block' );
				if ( $entry ) {
					$d->varies = true;
					return $this->finish( $d, 'block', 'ip_block', null, $block_action, sprintf( 'IP %s is on the blocklist (%s).', $ip, isset( $entry['spec'] ) ? $entry['spec'] : '' ) );
				}
			}
			if ( ! empty( $res['asn_block'] ) ) {
				$asn = $v->get( 'asn' );
				if ( null !== $asn && in_array( (int) $asn, array_map( 'intval', $res['asn_block'] ), true ) ) {
					$d->varies = true;
					return $this->finish( $d, 'block', 'asn_block', null, $block_action, sprintf( 'ASN %d is on the blocklist.', $asn ) );
				}
			}
			// 3. Geographic restrictions.
			$geo = $this->evaluate_geo_restriction( $v, $r );
			if ( null !== $geo ) {
				$d->varies = true;
				if ( $geo['block'] ) {
					return $this->finish( $d, 'block', 'geo', null, $block_action, $geo['reason'] );
				}
			}
		}

		// 4. Rules.
		$pref_lang     = $v->get( 'pref_language' );
		$pref_original = (bool) $v->get( 'pref_original' );
		$pref_visitor  = null;
		foreach ( self::sort_rules( $this->config['rules'] ) as $rule ) {
			$t = array(
				'id'       => isset( $rule['id'] ) ? $rule['id'] : '',
				'name'     => isset( $rule['name'] ) ? $rule['name'] : '',
				'priority' => isset( $rule['priority'] ) ? (int) $rule['priority'] : 10,
				'action'   => isset( $rule['action']['type'] ) ? $rule['action']['type'] : '',
				'result'   => 'skipped',
				'reason'   => '',
				'details'  => array(),
			);
			$type = $t['action'];
			if ( empty( $rule['enabled'] ) ) {
				$t['reason'] = 'Rule is disabled.';
				$this->push_trace( $d, $t, $trace );
				continue;
			}
			if ( ! in_array( $type, self::ACTIONS, true ) ) {
				$t['reason'] = 'Unknown action.';
				$this->push_trace( $d, $t, $trace );
				continue;
			}
			$sched = $this->schedule_state( $rule, $v );
			if ( true !== $sched ) {
				$t['reason'] = $sched;
				$this->push_trace( $d, $t, $trace );
				continue;
			}
			$scope = isset( $rule['scope'] ) && is_array( $rule['scope'] ) ? $rule['scope'] : null;
			if ( $scope && ! empty( $scope['items'] ) ) {
				$sd = array();
				if ( true !== $this->eval_node( $scope, $v, $r, $sd ) ) {
					$t['reason']             = 'Request is outside the rule scope.';
					$t['details']['scope']   = $sd;
					$this->push_trace( $d, $t, $trace );
					continue;
				}
			}
			if ( $bypass && in_array( $type, self::RESTRICTIVE, true ) ) {
				$d->varies   = true;
				$t['reason'] = 'Visitor has a bypass role.';
				$this->push_trace( $d, $t, $trace );
				continue;
			}
			$is_content = in_array( $type, self::CONTENT, true );
			if ( $is_content && $pref_original && ! empty( $rule['respect_preferences'] ) ) {
				$d->varies   = true;
				$t['reason'] = 'Visitor chose the original website.';
				$this->push_trace( $d, $t, $trace );
				continue;
			}

			// Visitor-selected language replaces Accept-Language for content rules only.
			$eval_visitor = $v;
			if ( $is_content && $this->config['preferences_override'] && $pref_lang && ! empty( $rule['respect_preferences'] ) ) {
				if ( null === $pref_visitor ) {
					$pref_visitor = clone $v;
					$tag          = LanguageTag::parse( $pref_lang );
					$pref_visitor->set( 'languages', $tag ? array( $tag ) : array() );
				}
				$eval_visitor = $pref_visitor;
			}

			$cd    = array();
			$match = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $this->eval_node( $rule['conditions'], $eval_visitor, $r, $cd ) : true;
			$t['details']['conditions'] = $cd;
			if ( $this->node_has_visitor_fields( isset( $rule['conditions'] ) ? $rule['conditions'] : array() ) ) {
				$d->varies = true;
			}
			if ( null === $match ) {
				$unknown = isset( $rule['unknown'] ) ? $rule['unknown'] : 'no_match';
				$match   = 'match' === $unknown;
				$t['details']['unknown_applied'] = $unknown;
			}
			if ( ! $match ) {
				$t['result'] = 'no_match';
				$t['reason'] = 'Conditions did not match.';
				$this->push_trace( $d, $t, $trace );
				continue;
			}
			if ( ! empty( $rule['exceptions']['items'] ) ) {
				$ed = array();
				if ( true === $this->eval_node( $rule['exceptions'], $eval_visitor, $r, $ed ) ) {
					$d->varies               = true;
					$t['result']             = 'excepted';
					$t['reason']             = 'An exception matched.';
					$t['details']['exceptions'] = $ed;
					$this->push_trace( $d, $t, $trace );
					continue;
				}
			}
			$action = isset( $rule['action'] ) && is_array( $rule['action'] ) ? $rule['action'] : array();

			// Loop prevention and per-visitor suppression.
			$skip = $this->suppression( $type, $rule, $action, $r );
			if ( $skip ) {
				$t['result'] = 'suppressed';
				$t['reason'] = $skip;
				$this->push_trace( $d, $t, $trace );
				continue;
			}

			if ( 'notice' === $type ) {
				$d->notices[] = $rule;
				$t['result']  = 'match';
				$t['reason']  = 'Matched (non-terminal notice).';
				$this->push_trace( $d, $t, $trace );
				continue;
			}

			$t['result'] = 'match';
			$t['reason'] = 'Matched: first terminal rule decides.';
			$this->push_trace( $d, $t, $trace );
			if ( $trace ) {
				$this->trace_remaining( $d, $rule );
			}
			return $this->finish( $d, $type, 'rule', $rule, $action, sprintf( 'Rule "%s" matched.', isset( $rule['name'] ) ? $rule['name'] : '' ) );
		}

		return $this->finish( $d, 'none', 'default', null, array(), 'No rule matched; the normal website is shown.' );
	}

	/**
	 * Mark remaining rules as not evaluated (simulator).
	 *
	 * @param Decision $d    Decision.
	 * @param array    $rule Deciding rule.
	 */
	private function trace_remaining( Decision $d, array $rule ) {
		$seen = false;
		foreach ( self::sort_rules( $this->config['rules'] ) as $other ) {
			if ( $seen ) {
				$d->trace[] = array(
					'id'       => $other['id'],
					'name'     => isset( $other['name'] ) ? $other['name'] : '',
					'priority' => isset( $other['priority'] ) ? (int) $other['priority'] : 10,
					'action'   => isset( $other['action']['type'] ) ? $other['action']['type'] : '',
					'result'   => 'not_reached',
					'reason'   => 'An earlier terminal rule already decided.',
					'details'  => array(),
				);
			}
			if ( $other['id'] === $rule['id'] ) {
				$seen = true;
			}
		}
	}

	/**
	 * Why a matched rule must not act on this request, or '' to act.
	 *
	 * @param string      $type   Action type.
	 * @param array       $rule   Rule.
	 * @param array       $action Action.
	 * @param RequestInfo $r      Request.
	 * @return string
	 */
	private function suppression( $type, array $rule, array $action, RequestInfo $r ) {
		$page_id = isset( $action['page_id'] ) ? (int) $action['page_id'] : 0;
		if ( in_array( $type, array( 'page', 'welcome', 'maintenance' ), true ) && $page_id && $r->is_singular && (int) $r->object_id === $page_id ) {
			return 'The visitor is already on the destination page.';
		}
		if ( 'redirect' === $type || ( 'welcome' === $type && isset( $action['mode'] ) && 'redirect' === $action['mode'] ) ) {
			$dest = call_user_func( $this->env['destination'], $action );
			if ( null === $dest ) {
				return 'Destination is missing or not allowed.';
			}
			if ( self::same_path( $dest, $r->path ) ) {
				return 'Destination is the current URL (redirect loop prevented).';
			}
			if ( ! $r->is_idempotent() && empty( $action['allow_non_get'] ) ) {
				return 'Request method is not GET/HEAD; redirects are skipped for non-idempotent requests.';
			}
		}
		if ( 'welcome' === $type && call_user_func( $this->env['welcome_seen'], $rule ) ) {
			return 'Welcome already shown to this visitor for the configured period.';
		}
		if ( 'notice' === $type && call_user_func( $this->env['notice_dismissed'], $rule ) ) {
			return 'Notice dismissed by this visitor.';
		}
		if ( 'page' === $type && ! $page_id ) {
			return 'No destination page selected.';
		}
		return '';
	}

	/**
	 * Compare a destination (URL or path) with the request path.
	 *
	 * @param string $dest Destination URL/path.
	 * @param string $path Request path.
	 * @return bool
	 */
	public static function same_path( $dest, $path ) {
		$p = parse_url( $dest, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$p = RequestInfo::normalize_path( $p ? $p : '/' );
		$a = '/' === $p ? $p : rtrim( strtolower( $p ), '/' );
		$b = '/' === $path ? $path : rtrim( strtolower( RequestInfo::normalize_path( $path ) ), '/' );
		return $a === $b;
	}

	/**
	 * Geographic restriction stage.
	 *
	 * @param Visitor     $v Visitor.
	 * @param RequestInfo $r Request.
	 * @return array|null null when restrictions are off or out of scope.
	 */
	private function evaluate_geo_restriction( Visitor $v, RequestInfo $r ) {
		$g = isset( $this->config['restrictions']['geo'] ) ? $this->config['restrictions']['geo'] : array();
		if ( empty( $g['mode'] ) || ! in_array( $g['mode'], array( 'block', 'allow' ), true ) ) {
			return null;
		}
		$countries  = array_map( 'strtoupper', isset( $g['countries'] ) ? (array) $g['countries'] : array() );
		$continents = array_map( 'strtoupper', isset( $g['continents'] ) ? (array) $g['continents'] : array() );
		$subs       = array_map( 'strtoupper', isset( $g['subdivisions'] ) ? (array) $g['subdivisions'] : array() );
		if ( ! $countries && ! $continents && ! $subs ) {
			return null;
		}
		$now = $v->get( 'now' );
		if ( ! empty( $g['start'] ) && $now && $now->format( 'Y-m-d\TH:i' ) < $g['start'] ) {
			return null;
		}
		if ( ! empty( $g['end'] ) && $now && $now->format( 'Y-m-d\TH:i' ) > $g['end'] ) {
			return null;
		}
		if ( ! empty( $g['paths'] ) ) {
			$in = false;
			foreach ( (array) $g['paths'] as $p ) {
				if ( ConditionRegistry::wildcard( $p, $r->path ) ) {
					$in = true;
					break;
				}
			}
			if ( ! $in ) {
				return null;
			}
		}
		$ip = $v->get( 'ip' );
		if ( $ip && ! empty( $g['exception_ips'] ) && \CustomGeoBlock\Network\IpUtils::matches_any( $ip, (array) $g['exception_ips'] ) ) {
			return array(
				'block'  => false,
				'reason' => 'IP is a geographic-restriction exception.',
			);
		}
		$country   = $v->get( 'country' );
		$continent = $v->get( 'continent' );
		$visitor_s = (array) $v->get( 'subdivisions' );
		if ( null === $country && null === $continent ) {
			$block = isset( $g['unknown'] ) && 'block' === $g['unknown'];
			return array(
				'block'  => $block,
				'reason' => $block ? 'Visitor location unknown; restrictions are set to block unknown locations.' : 'Visitor location unknown; allowed (default).',
			);
		}
		$listed = ( $country && in_array( strtoupper( $country ), $countries, true ) )
			|| ( $continent && in_array( strtoupper( $continent ), $continents, true ) )
			|| (bool) array_intersect( array_map( 'strtoupper', $visitor_s ), $subs );
		$block  = 'block' === $g['mode'] ? $listed : ! $listed;
		return array(
			'block'  => $block,
			'reason' => sprintf( 'Geographic %s: visitor location %s%s.', 'block' === $g['mode'] ? 'blocklist' : 'allowlist', $country ? $country : '?', $block ? ' is restricted' : ' is permitted' ),
		);
	}

	/**
	 * Response settings for global blocks.
	 *
	 * @return array
	 */
	private function global_block_action() {
		$r = isset( $this->config['restrictions']['response'] ) ? (array) $this->config['restrictions']['response'] : array();
		return array_merge(
			array(
				'type'    => 'block',
				'status'  => 403,
				'page_id' => 0,
				'message' => '',
			),
			$r
		);
	}

	/**
	 * Schedule check.
	 *
	 * @param array   $rule Rule.
	 * @param Visitor $v    Visitor.
	 * @return true|string True when active, else the reason.
	 */
	private function schedule_state( array $rule, Visitor $v ) {
		$s = isset( $rule['schedule'] ) ? (array) $rule['schedule'] : array();
		if ( empty( $s['start'] ) && empty( $s['end'] ) ) {
			return true;
		}
		$now = $v->get( 'now' );
		if ( ! $now instanceof \DateTimeInterface ) {
			return true;
		}
		try {
			$tz = new \DateTimeZone( ! empty( $s['timezone'] ) ? $s['timezone'] : $now->getTimezone()->getName() );
		} catch ( \Exception $e ) {
			$tz = $now->getTimezone();
		}
		$local = ( new \DateTimeImmutable( '@' . $now->getTimestamp() ) )->setTimezone( $tz )->format( 'Y-m-d\TH:i' );
		if ( ! empty( $s['start'] ) && $local < substr( $s['start'], 0, 16 ) ) {
			return 'Rule is not active yet (starts ' . $s['start'] . ').';
		}
		if ( ! empty( $s['end'] ) && $local >= substr( $s['end'], 0, 16 ) ) {
			return 'Rule has expired (ended ' . $s['end'] . ').';
		}
		return true;
	}

	/**
	 * Evaluate a group or condition node (Kleene three-valued logic).
	 *
	 * @param array       $node    Node.
	 * @param Visitor     $v       Visitor.
	 * @param RequestInfo $r       Request.
	 * @param array       $details Output trace.
	 * @param int         $depth   Depth guard.
	 * @return bool|null
	 */
	public function eval_node( array $node, Visitor $v, RequestInfo $r, &$details = array(), $depth = 0 ) {
		if ( $depth > 8 ) {
			return false;
		}
		$negate = ! empty( $node['negate'] );
		if ( isset( $node['type'] ) && 'condition' === $node['type'] ) {
			$res     = $this->conditions->evaluate( $node, $v, $r );
			$res     = null === $res ? null : ( $negate ? ! $res : $res );
			$details = array(
				'field'    => isset( $node['field'] ) ? $node['field'] : '',
				'operator' => isset( $node['operator'] ) ? $node['operator'] : '',
				'value'    => isset( $node['value'] ) ? $node['value'] : null,
				'negate'   => $negate,
				'result'   => self::label( $res ),
			);
			return $res;
		}
		$items   = isset( $node['items'] ) && is_array( $node['items'] ) ? $node['items'] : array();
		$any     = isset( $node['match'] ) && 'any' === $node['match'];
		$res     = $any ? false : true;
		$unknown = false;
		$kids    = array();
		if ( ! $items ) {
			$res = true; // Empty group matches.
		}
		foreach ( $items as $item ) {
			$kd = array();
			$kr = is_array( $item ) ? $this->eval_node( $item, $v, $r, $kd, $depth + 1 ) : false;
			$kids[] = $kd;
			if ( null === $kr ) {
				$unknown = true;
				continue;
			}
			if ( $any && $kr ) {
				$res = true;
				break;
			}
			if ( ! $any && ! $kr ) {
				$res = false;
				break;
			}
		}
		if ( $unknown && ( ( $any && ! $res ) || ( ! $any && $res ) ) ) {
			$res = null;
		}
		if ( null !== $res && $negate ) {
			$res = ! $res;
		}
		$details = array(
			'group'  => $any ? 'any' : 'all',
			'negate' => $negate,
			'result' => self::label( $res ),
			'items'  => $kids,
		);
		return $res;
	}

	/**
	 * Does a node reference visitor-dependent fields?
	 *
	 * @param array $node Node.
	 * @return bool
	 */
	public function node_has_visitor_fields( array $node ) {
		if ( isset( $node['type'] ) && 'condition' === $node['type'] ) {
			return ! in_array( isset( $node['field'] ) ? $node['field'] : '', $this->conditions->request_fields(), true );
		}
		foreach ( isset( $node['items'] ) ? (array) $node['items'] : array() as $item ) {
			if ( is_array( $item ) && $this->node_has_visitor_fields( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Bypass role check.
	 *
	 * @param Visitor $v Visitor.
	 * @return bool
	 */
	private function is_bypass_user( Visitor $v ) {
		$roles = (array) $v->get( 'roles' );
		return (bool) array_intersect( $roles, (array) $this->config['bypass_roles'] );
	}

	/**
	 * Push trace entry.
	 *
	 * @param Decision $d     Decision.
	 * @param array    $t     Entry.
	 * @param bool     $trace Enabled.
	 */
	private function push_trace( Decision $d, array $t, $trace ) {
		if ( $trace ) {
			$d->trace[] = $t;
		}
	}

	/**
	 * Finalise.
	 *
	 * @param Decision   $d      Decision.
	 * @param string     $type   Type.
	 * @param string     $stage  Stage.
	 * @param array|null $rule   Rule.
	 * @param array      $action Action.
	 * @param string     $reason Reason.
	 * @return Decision
	 */
	private function finish( Decision $d, $type, $stage, $rule, array $action, $reason ) {
		$d->type   = $type;
		$d->stage  = $stage;
		$d->rule   = $rule;
		$d->action = $action;
		$d->reason = $reason;
		return $d;
	}

	/**
	 * Tri-state label.
	 *
	 * @param bool|null $v Value.
	 * @return string
	 */
	public static function label( $v ) {
		return null === $v ? 'unknown' : ( $v ? 'true' : 'false' );
	}
}
