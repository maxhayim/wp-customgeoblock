<?php
/**
 * Result of rule evaluation.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Outcome of the engine for one request.
 */
final class Decision {

	/** @var string none|allow|block|page|redirect|welcome|maintenance */
	public $type = 'none';

	/** @var array|null Matching rule (or synthetic rule for global stages). */
	public $rule;

	/** @var array Action settings. */
	public $action = array();

	/** @var string Stage that decided: disabled, protected, bypass, ip_allow, ip_block, asn_block, geo, rule, default. */
	public $stage = 'default';

	/** @var string Human-readable reason. */
	public $reason = '';

	/** @var array[] Non-terminal notice rules that also matched. */
	public $notices = array();

	/** @var array[] Per-rule evaluation trace (simulator). */
	public $trace = array();

	/** @var bool Whether the outcome could differ between visitors on this URL. */
	public $varies = false;

	/**
	 * Is this the normal website?
	 *
	 * @return bool
	 */
	public function is_passthrough() {
		return in_array( $this->type, array( 'none', 'allow' ), true );
	}

	/**
	 * Array form.
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'type'    => $this->type,
			'rule_id' => $this->rule && isset( $this->rule['id'] ) ? $this->rule['id'] : null,
			'rule'    => $this->rule && isset( $this->rule['name'] ) ? $this->rule['name'] : null,
			'stage'   => $this->stage,
			'reason'  => $this->reason,
			'action'  => $this->action,
			'notices' => array_map(
				static function ( $r ) {
					return array(
						'id'   => $r['id'],
						'name' => $r['name'],
					);
				},
				$this->notices
			),
			'varies'  => $this->varies,
			'trace'   => $this->trace,
		);
	}
}
