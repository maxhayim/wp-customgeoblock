<?php
/**
 * Rule persistence.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Rules are stored as one autoloaded option (rule sets are small and read on
 * every front-end request, so one option read beats a table query).
 */
class RuleRepository {

	const OPTION = 'customgeoblock_rules';

	/** @var RuleValidator */
	private $validator;

	/** @var array|null */
	private $cache;

	/**
	 * Constructor.
	 *
	 * @param RuleValidator $validator Validator.
	 */
	public function __construct( RuleValidator $validator ) {
		$this->validator = $validator;
	}

	/**
	 * All rules (stored order).
	 *
	 * @return array[]
	 */
	public function all() {
		if ( null === $this->cache ) {
			$rules       = get_option( self::OPTION, array() );
			$this->cache = is_array( $rules ) ? array_values( $rules ) : array();
		}
		return $this->cache;
	}

	/**
	 * Enabled rules.
	 *
	 * @return array[]
	 */
	public function enabled() {
		return array_values(
			array_filter(
				$this->all(),
				static function ( $r ) {
					return ! empty( $r['enabled'] );
				}
			)
		);
	}

	/**
	 * Find by id.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public function get( $id ) {
		foreach ( $this->all() as $r ) {
			if ( $r['id'] === $id ) {
				return $r;
			}
		}
		return null;
	}

	/**
	 * Create or update. A rule with errors is saved disabled.
	 *
	 * @param array $input Raw rule.
	 * @return array { rule, errors, warnings }
	 */
	public function save( array $input ) {
		$existing = isset( $input['id'] ) ? $this->get( (string) $input['id'] ) : null;
		if ( $existing ) {
			$input['created'] = $existing['created'];
		} else {
			unset( $input['id'] );
		}
		$rule   = $this->validator->sanitize( $input );
		$errors = $this->validator->errors( $rule );
		if ( $errors ) {
			$rule['enabled'] = false;
		}
		$rules = $this->all();
		$found = false;
		foreach ( $rules as $i => $r ) {
			if ( $r['id'] === $rule['id'] ) {
				$rules[ $i ] = $rule;
				$found       = true;
			}
		}
		if ( ! $found ) {
			$rules[] = $rule;
		}
		$this->persist( $rules );
		return array(
			'rule'     => $rule,
			'errors'   => $errors,
			'warnings' => $this->validator->warnings( $rule, $rules ),
		);
	}

	/**
	 * Delete.
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public function delete( $id ) {
		$rules = array_values(
			array_filter(
				$this->all(),
				static function ( $r ) use ( $id ) {
					return $r['id'] !== $id;
				}
			)
		);
		$deleted = count( $rules ) !== count( $this->all() );
		$this->persist( $rules );
		return $deleted;
	}

	/**
	 * Enable / disable. Enabling a rule with errors fails.
	 *
	 * @param string $id      Id.
	 * @param bool   $enabled State.
	 * @return true|string[] True or errors.
	 */
	public function set_enabled( $id, $enabled ) {
		$rules = $this->all();
		foreach ( $rules as $i => $r ) {
			if ( $r['id'] === $id ) {
				if ( $enabled ) {
					$errors = $this->validator->errors( $r );
					if ( $errors ) {
						return $errors;
					}
				}
				$rules[ $i ]['enabled']  = (bool) $enabled;
				$rules[ $i ]['modified'] = time();
				$this->persist( $rules );
				return true;
			}
		}
		return array( __( 'Rule not found.', 'customgeoblock' ) );
	}

	/**
	 * Duplicate (copy is disabled).
	 *
	 * @param string $id Id.
	 * @return array|null New rule.
	 */
	public function duplicate( $id ) {
		$r = $this->get( $id );
		if ( ! $r ) {
			return null;
		}
		unset( $r['id'] );
		$r['enabled'] = false;
		/* translators: %s: rule name */
		$r['name'] = sprintf( __( '%s (copy)', 'customgeoblock' ), $r['name'] );
		$r['tags'] = array_values( array_diff( isset( $r['tags'] ) ? $r['tags'] : array(), array( 'example' ) ) );
		return $this->save( $r )['rule'];
	}

	/**
	 * Reorder: ids in the new order; priorities are rewritten in steps of 10.
	 *
	 * @param string[] $ids Ordered ids.
	 */
	public function reorder( array $ids ) {
		$by_id = array();
		foreach ( $this->all() as $r ) {
			$by_id[ $r['id'] ] = $r;
		}
		$out = array();
		$p   = 10;
		foreach ( $ids as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$by_id[ $id ]['priority'] = $p;
				$p                       += 10;
				$out[]                    = $by_id[ $id ];
				unset( $by_id[ $id ] );
			}
		}
		foreach ( $by_id as $r ) {
			$r['priority'] = $p;
			$p            += 10;
			$out[]         = $r;
		}
		$this->persist( $out );
	}

	/**
	 * Replace all rules (import / restore / reset). Rules are re-sanitised.
	 *
	 * @param array[] $rules Rules.
	 * @return array[] Stored rules.
	 */
	public function replace_all( array $rules ) {
		$clean = array();
		foreach ( $rules as $r ) {
			if ( is_array( $r ) ) {
				$c = $this->validator->sanitize( $r );
				if ( $this->validator->errors( $c ) ) {
					$c['enabled'] = false;
				}
				$clean[] = $c;
			}
		}
		$this->persist( $clean );
		return $clean;
	}

	/**
	 * Disable every rule (emergency / CLI).
	 *
	 * @return int Rules disabled.
	 */
	public function disable_all() {
		$n     = 0;
		$rules = $this->all();
		foreach ( $rules as $i => $r ) {
			if ( ! empty( $r['enabled'] ) ) {
				$rules[ $i ]['enabled'] = false;
				++$n;
			}
		}
		$this->persist( $rules );
		return $n;
	}

	/**
	 * Store and notify.
	 *
	 * @param array[] $rules Rules.
	 */
	private function persist( array $rules ) {
		update_option( self::OPTION, array_values( $rules ), true );
		$this->cache = array_values( $rules );
		/**
		 * Fires after rules change (cache plugins can purge here).
		 *
		 * @param array[] $rules Rules.
		 */
		do_action( 'customgeoblock_rules_updated', $this->cache );
	}

	/**
	 * Validator.
	 *
	 * @return RuleValidator
	 */
	public function validator() {
		return $this->validator;
	}
}
