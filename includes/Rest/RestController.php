<?php
/**
 * REST API (namespace customgeoblock/v1). Every route requires the
 * manage_customgeoblock capability (mapped to manage_options).
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Rest;

use CustomGeoBlock\Diagnostics\Simulator;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Rules\Examples;
use CustomGeoBlock\Security\LockoutGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Routes: see docs/api.md.
 */
class RestController {

	const NS = 'customgeoblock/v1';

	/** @var Plugin */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( Plugin::CAPABILITY );
	}

	/**
	 * Routes.
	 */
	public function routes() {
		$perm = array( $this, 'can_manage' );
		register_rest_route(
			self::NS,
			'/rules',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_rules' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_rule' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/rules/reorder',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reorder' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/rules/validate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'validate' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/rules/(?P<id>[A-Za-z0-9_\-]+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_rule' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'PUT,PATCH',
					'callback'            => array( $this, 'save_rule' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_rule' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/rules/(?P<id>[A-Za-z0-9_\-]+)/(?P<op>enable|disable|duplicate)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rule_op' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/examples',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'examples' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'add_example' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/simulate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'simulate' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/providers',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'providers' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/pages',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'pages' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * GET /rules.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_rules() {
		return rest_ensure_response( $this->plugin->rules()->all() );
	}

	/**
	 * GET /rules/{id}.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_rule( $req ) {
		$r = $this->plugin->rules()->get( (string) $req['id'] );
		return $r ? rest_ensure_response( $r ) : new \WP_Error( 'cgb_not_found', __( 'Rule not found.', 'customgeoblock' ), array( 'status' => 404 ) );
	}

	/**
	 * POST /rules, PUT /rules/{id}.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public function save_rule( $req ) {
		$data = (array) $req->get_json_params();
		if ( isset( $req['id'] ) ) {
			$data['id'] = (string) $req['id'];
		}
		$result = $this->plugin->rules()->save( $data );
		if ( ! empty( $result['rule']['enabled'] ) ) {
			$result['warnings'] = array_merge( $result['warnings'], LockoutGuard::check( $this->plugin->rules()->all() ) );
		}
		return rest_ensure_response( $result );
	}

	/**
	 * DELETE /rules/{id}.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public function delete_rule( $req ) {
		return rest_ensure_response( array( 'deleted' => $this->plugin->rules()->delete( (string) $req['id'] ) ) );
	}

	/**
	 * POST /rules/{id}/enable|disable|duplicate.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rule_op( $req ) {
		$id = (string) $req['id'];
		if ( 'duplicate' === $req['op'] ) {
			$r = $this->plugin->rules()->duplicate( $id );
			return $r ? rest_ensure_response( $r ) : new \WP_Error( 'cgb_not_found', __( 'Rule not found.', 'customgeoblock' ), array( 'status' => 404 ) );
		}
		$res = $this->plugin->rules()->set_enabled( $id, 'enable' === $req['op'] );
		if ( true !== $res ) {
			return new \WP_Error( 'cgb_invalid', implode( ' ', $res ), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'rule'     => $this->plugin->rules()->get( $id ),
				'warnings' => 'enable' === $req['op'] ? LockoutGuard::check( $this->plugin->rules()->all() ) : array(),
			)
		);
	}

	/**
	 * POST /rules/reorder {ids: []}.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public function reorder( $req ) {
		$ids = array_map( 'strval', (array) $req->get_param( 'ids' ) );
		$this->plugin->rules()->reorder( $ids );
		return rest_ensure_response( $this->plugin->rules()->all() );
	}

	/**
	 * POST /rules/validate: sanitise + errors + warnings without saving.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public function validate( $req ) {
		$v     = $this->plugin->rules()->validator();
		$rule  = $v->sanitize( (array) $req->get_json_params() );
		$rules = $this->plugin->rules()->all();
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
		return rest_ensure_response(
			array(
				'rule'     => $rule,
				'errors'   => $v->errors( $rule ),
				'warnings' => $v->warnings( $rule, $rules ),
			)
		);
	}

	/**
	 * GET /examples.
	 *
	 * @return \WP_REST_Response
	 */
	public function examples() {
		$out = array();
		foreach ( Examples::all() as $key => $e ) {
			$out[] = array(
				'key'     => $key,
				'title'   => $e[0],
				'summary' => $e[1],
				'rule'    => $e[2],
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * POST /examples {key}: add as a disabled rule.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_example( $req ) {
		$all = Examples::all();
		$key = (string) $req->get_param( 'key' );
		if ( ! isset( $all[ $key ] ) ) {
			return new \WP_Error( 'cgb_not_found', __( 'Unknown example.', 'customgeoblock' ), array( 'status' => 404 ) );
		}
		$rule            = $all[ $key ][2];
		$rule['enabled'] = false;
		$rule['tags']    = array( 'example' );
		$rule['description'] = $all[ $key ][1];
		return rest_ensure_response( $this->plugin->rules()->save( $rule ) );
	}

	/**
	 * POST /simulate.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public function simulate( $req ) {
		$p     = (array) $req->get_json_params();
		$rules = null;
		if ( isset( $p['rules'] ) && is_array( $p['rules'] ) ) {
			$v     = $this->plugin->rules()->validator();
			$rules = array_map( array( $v, 'sanitize' ), array_filter( $p['rules'], 'is_array' ) );
		}
		unset( $p['rules'] );
		$input = array();
		foreach ( $p as $k => $val ) {
			if ( is_scalar( $val ) ) {
				$input[ sanitize_key( $k ) ] = sanitize_text_field( (string) $val );
			}
		}
		return rest_ensure_response( Simulator::run( $input, $rules ) );
	}

	/**
	 * GET /providers.
	 *
	 * @return \WP_REST_Response
	 */
	public function providers() {
		$out = array();
		foreach ( $this->plugin->geo()->providers() as $id => $p ) {
			$out['geo'][ $id ] = array(
				'label'        => $p->label(),
				'enabled'      => $this->plugin->geo()->enabled( $id ),
				'available'    => $p->is_available(),
				'capabilities' => $p->capabilities(),
				'health'       => $p->health(),
				'license'      => $p->license(),
			);
		}
		foreach ( $this->plugin->network()->providers() as $id => $p ) {
			$out['network'][ $id ] = array(
				'label'  => $p->label(),
				'covers' => $p->covers(),
				'health' => $p->health(),
			);
		}
		$out['update_status'] = $this->plugin->databases()->status();
		return rest_ensure_response( $out );
	}

	/**
	 * GET /pages?search=.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response
	 */
	public function pages( $req ) {
		$q   = get_posts(
			array(
				'post_type'   => array( 'page', 'post' ),
				'post_status' => array( 'publish', 'draft', 'private' ),
				'numberposts' => 50,
				's'           => sanitize_text_field( (string) $req->get_param( 'search' ) ),
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$out = array();
		foreach ( $q as $p ) {
			$out[] = array(
				'id'     => $p->ID,
				'title'  => $p->post_title ? $p->post_title : '#' . $p->ID,
				'type'   => $p->post_type,
				'status' => $p->post_status,
				'url'    => get_permalink( $p ),
			);
		}
		return rest_ensure_response( $out );
	}
}
