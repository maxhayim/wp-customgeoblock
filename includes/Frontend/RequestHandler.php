<?php
/**
 * Front-end request processing.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Frontend;

use CustomGeoBlock\Detection\AcceptLanguage;
use CustomGeoBlock\Detection\Visitor;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Rules\Destinations;
use CustomGeoBlock\Rules\RequestInfo;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on template_redirect (priority 1: after the main query, before
 * redirect_canonical and before any template output).
 */
class RequestHandler {

	const PREF_COOKIE    = 'cgb_pref';
	const VISITED_COOKIE = 'cgb_v';

	/** @var Plugin */
	private $plugin;

	/** @var Visitor|null */
	private $visitor;

	/** @var \CustomGeoBlock\Rules\Decision|null */
	private $decision;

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
		add_action( 'init', array( $this, 'handle_preference_request' ), 1 );
		add_action( 'template_redirect', array( $this, 'handle' ), 1 );
	}

	/**
	 * Decision for the current request (after template_redirect).
	 *
	 * @return \CustomGeoBlock\Rules\Decision|null
	 */
	public function decision() {
		return $this->decision;
	}

	/**
	 * Main entry.
	 */
	public function handle() {
		if ( Settings::enforcement_disabled() || $this->is_protected() || ! $this->has_active_configuration() ) {
			return;
		}
		$visitor = $this->visitor();
		$request = $this->request_info();
		/**
		 * Short-circuit: return a Decision to skip evaluation, or null.
		 *
		 * @param null        $pre     Null.
		 * @param Visitor     $visitor Visitor.
		 * @param RequestInfo $request Request.
		 */
		$decision = apply_filters( 'customgeoblock_pre_decision', null, $visitor, $request );
		if ( ! $decision instanceof \CustomGeoBlock\Rules\Decision ) {
			$decision = $this->plugin->engine(
				null,
				array(
					'welcome_seen'     => array( $this, 'welcome_seen' ),
					'notice_dismissed' => array( $this, 'notice_dismissed' ),
				)
			)->evaluate( $visitor, $request );
		}
		/**
		 * Filter the decision before it is applied.
		 *
		 * @param \CustomGeoBlock\Rules\Decision $decision Decision.
		 * @param Visitor                        $visitor  Visitor.
		 * @param RequestInfo                    $request  Request.
		 */
		$decision       = apply_filters( 'customgeoblock_decision', $decision, $visitor, $request );
		$this->decision = $decision;

		$this->maybe_mark_visited();
		$this->plugin->cache()->apply( $decision );
		$this->plugin->logger()->record( $decision, $visitor, $request );
		/**
		 * Fires before the decision is applied.
		 *
		 * @param \CustomGeoBlock\Rules\Decision $decision Decision.
		 * @param Visitor                        $visitor  Visitor.
		 * @param RequestInfo                    $request  Request.
		 */
		do_action( 'customgeoblock_before_response', $decision, $visitor, $request );
		$this->plugin->renderer()->apply( $decision, $request );
	}

	/**
	 * Anything to enforce? Avoids all work on sites with nothing configured.
	 *
	 * @return bool
	 */
	public function has_active_configuration() {
		if ( $this->plugin->rules()->enabled() ) {
			return true;
		}
		$r = (array) Settings::get( 'restrictions' );
		if ( ! empty( $r['geo']['mode'] ) && 'off' !== $r['geo']['mode'] ) {
			return true;
		}
		if ( ! empty( $r['asn_allow'] ) || ! empty( $r['asn_block'] ) ) {
			return true;
		}
		$totals = $this->plugin->ip_lists()->totals();
		return ! empty( $totals['allow'] ) || ! empty( $totals['block'] );
	}

	/**
	 * Requests CustomGeoBlock never touches.
	 *
	 * @return bool
	 */
	public function is_protected() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return true;
		}
		if ( is_robots() || is_favicon() || get_query_var( 'sitemap' ) || get_query_var( 'sitemap-stylesheet' ) ) {
			return true;
		}
		$path = RequestInfo::normalize_path( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$rel  = '/' . ltrim( substr( $path, strlen( rtrim( $home, '/' ) ) ), '/' );
		$protected = array( '/wp-login.php', '/wp-admin', '/wp-json', '/wp-cron.php', '/xmlrpc.php', '/wp-signup.php', '/wp-activate.php', '/wp-comments-post.php', '/wp-sitemap', '/sitemap_index.xml', '/sitemap.xml', '/robots.txt', '/.well-known/' );
		foreach ( $protected as $p ) {
			if ( 0 === strpos( $rel, $p ) ) {
				return true;
			}
		}
		if ( preg_match( '/\.(css|js|mjs|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|otf|mp4|webm|mp3|pdf|zip|xml|txt)$/i', $rel ) ) {
			return true;
		}
		// WooCommerce: payment callbacks, webhooks, AJAX and (by default) cart/checkout/account.
		if ( isset( $_GET['wc-api'] ) || isset( $_GET['wc-ajax'] ) || 0 === strpos( $rel, '/wc-api/' ) || 0 === strpos( $rel, '/wc-auth/' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( Settings::get( 'protect_woocommerce' ) && function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ) ) {
			return true;
		}
		foreach ( (array) Settings::get( 'protected_paths', array() ) as $p ) {
			if ( false !== strpos( $p, '*' ) ? \CustomGeoBlock\Conditions\ConditionRegistry::wildcard( $p, $rel ) : 0 === strpos( $rel, $p ) ) {
				return true;
			}
		}
		// Loopback requests from this server (Site Health, cron spawners).
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$local  = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';
		if ( $remote && $local && $remote === $local && isset( $_SERVER['HTTP_USER_AGENT'] ) && 0 === strpos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 'WordPress/' ) ) {
			return true;
		}
		/**
		 * Filter whether this request is exempt from CustomGeoBlock.
		 *
		 * @param bool   $protected Protected.
		 * @param string $path      Site-relative path.
		 */
		return (bool) apply_filters( 'customgeoblock_is_protected_request', false, $rel );
	}

	/**
	 * Current visitor (lazy attributes).
	 *
	 * @return Visitor
	 */
	public function visitor() {
		if ( null === $this->visitor ) {
			$this->visitor = $this->build_visitor( $_SERVER, $_COOKIE ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		return $this->visitor;
	}

	/**
	 * Build a visitor from server variables and cookies.
	 *
	 * @param array $server  Server vars.
	 * @param array $cookies Cookies.
	 * @return Visitor
	 */
	public function build_visitor( array $server, array $cookies ) {
		$plugin = $this->plugin;
		$clean  = array();
		foreach ( $cookies as $k => $v ) {
			if ( is_string( $k ) && is_scalar( $v ) && strlen( $k ) < 128 ) {
				$clean[ $k ] = substr( (string) $v, 0, 512 );
			}
		}
		$pref = self::parse_pref( isset( $clean[ self::PREF_COOKIE ] ) ? $clean[ self::PREF_COOKIE ] : '' );
		$user = wp_get_current_user();

		$geo_field = static function ( $field ) {
			return static function ( Visitor $v ) use ( $field ) {
				$geo = $v->get( 'geo' );
				return isset( $geo[ $field ] ) ? $geo[ $field ] : null;
			};
		};
		$net_field = static function ( $cat ) {
			return static function ( Visitor $v ) use ( $cat ) {
				$net = $v->get( 'net' );
				return isset( $net[ $cat ] ) ? $net[ $cat ] : null;
			};
		};
		$context = static function ( Visitor $v ) use ( $server ) {
			$info = $v->get( 'ip_info' );
			return array(
				'server'         => $server,
				'via_cloudflare' => ! empty( $info['via_cloudflare'] ),
				'peer_trusted'   => isset( $info['source'] ) && 'REMOTE_ADDR' !== $info['source'],
			);
		};

		return new Visitor(
			array(
				'accept_language' => isset( $server['HTTP_ACCEPT_LANGUAGE'] ) ? substr( (string) $server['HTTP_ACCEPT_LANGUAGE'], 0, 1024 ) : '',
				'cookies'         => $clean,
				'pref_language'   => $pref['lang'],
				'pref_region'     => $pref['region'],
				'pref_original'   => $pref['original'],
				'logged_in'       => $user && $user->exists(),
				'roles'           => $user && $user->exists() ? array_values( (array) $user->roles ) : array(),
				'returning'       => isset( $clean[ self::VISITED_COOKIE ] ),
				'now'             => current_datetime(),
			),
			array(
				'ip_info'          => static function () use ( $plugin, $server ) {
					return $plugin->ip_resolver()->resolve( $server );
				},
				'ip'               => static function ( Visitor $v ) {
					$info = $v->get( 'ip_info' );
					return isset( $info['ip'] ) ? $info['ip'] : null;
				},
				'languages'        => static function ( Visitor $v ) {
					return AcceptLanguage::parse( (string) $v->get( 'accept_language' ) );
				},
				'geo'              => static function ( Visitor $v ) use ( $plugin, $context ) {
					return $plugin->geo()->lookup( $v->get( 'ip' ), $context( $v ) );
				},
				'country'          => $geo_field( 'country' ),
				'continent'        => $geo_field( 'continent' ),
				'subdivisions'     => $geo_field( 'subdivisions' ),
				'region_name'      => $geo_field( 'region_name' ),
				'city'             => $geo_field( 'city' ),
				'asn'              => $geo_field( 'asn' ),
				'network_provider' => $geo_field( 'network_provider' ),
				'net'              => static function ( Visitor $v ) use ( $plugin, $context ) {
					$ctx        = $context( $v );
					$ctx['geo'] = $v->get( 'geo' );
					return $plugin->network()->classify( $v->get( 'ip' ), $ctx );
				},
				'vpn'              => $net_field( 'vpn' ),
				'proxy'            => $net_field( 'proxy' ),
				'tor'              => $net_field( 'tor' ),
				'datacenter'       => $net_field( 'datacenter' ),
			)
		);
	}

	/**
	 * Describe the current request from WordPress's main query.
	 *
	 * @return RequestInfo
	 */
	public function request_info() {
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$query  = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$obj    = get_queried_object();
		$terms  = array();
		if ( is_category() || is_tag() || is_tax() ) {
			$terms[] = (int) get_queried_object_id();
		} elseif ( is_singular() && $obj instanceof \WP_Post ) {
			$terms = array_map( 'intval', wp_get_post_categories( $obj->ID ) );
		}
		return RequestInfo::from_array(
			array(
				'path'           => $uri,
				'url'            => Destinations::safe_return( $uri ),
				'query'          => $query,
				'method'         => isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET',
				'is_front_page'  => is_front_page(),
				'object_id'      => is_singular() ? (int) get_queried_object_id() : 0,
				'post_type'      => is_singular() && $obj instanceof \WP_Post ? $obj->post_type : '',
				'is_singular'    => is_singular(),
				'term_ids'       => $terms,
				'is_woocommerce' => function_exists( 'is_woocommerce' ) && ( is_woocommerce() || ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) ),
				'is_404'         => is_404(),
			)
		);
	}

	/**
	 * Build a RequestInfo for an arbitrary URL (simulator, CLI).
	 *
	 * @param string $url    URL or path.
	 * @param string $method Method.
	 * @return RequestInfo
	 */
	public static function request_for_url( $url, $method = 'GET' ) {
		$url   = (string) $url;
		$parts = wp_parse_url( $url );
		$path  = isset( $parts['path'] ) ? $parts['path'] : '/';
		$abs   = isset( $parts['host'] ) ? $url : Destinations::safe_return( $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
		$id    = url_to_postid( $abs );
		$post  = $id ? get_post( $id ) : null;
		$home  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$front = RequestInfo::normalize_path( $path ) === RequestInfo::normalize_path( $home ) || ( $id && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $id );
		if ( ! $id && $front && 'page' === get_option( 'show_on_front' ) ) {
			$id   = (int) get_option( 'page_on_front' );
			$post = get_post( $id );
		}
		return RequestInfo::from_array(
			array(
				'path'          => $path,
				'url'           => $abs,
				'query'         => isset( $parts['query'] ) ? $parts['query'] : '',
				'method'        => $method,
				'is_front_page' => $front,
				'object_id'     => $post ? (int) $post->ID : 0,
				'post_type'     => $post ? $post->post_type : '',
				'is_singular'   => (bool) $post,
				'term_ids'      => $post ? array_map( 'intval', wp_get_post_categories( $post->ID ) ) : array(),
			)
		);
	}

	/**
	 * Parse the preference cookie.
	 *
	 * @param string $raw Cookie.
	 * @return array lang, region, original.
	 */
	public static function parse_pref( $raw ) {
		$out = array(
			'lang'     => null,
			'region'   => null,
			'original' => false,
		);
		if ( '' === $raw ) {
			return $out;
		}
		parse_str( (string) $raw, $p );
		if ( ! empty( $p['l'] ) && \CustomGeoBlock\Detection\LanguageTag::parse( (string) $p['l'] ) ) {
			$out['lang'] = \CustomGeoBlock\Detection\LanguageTag::parse( (string) $p['l'] )->tag;
		}
		if ( ! empty( $p['r'] ) && preg_match( '/^[A-Z]{2}$/', strtoupper( (string) $p['r'] ) ) ) {
			$out['region'] = strtoupper( (string) $p['r'] );
		}
		$out['original'] = ! empty( $p['o'] );
		return $out;
	}

	/**
	 * Handle ?cgb_pref=… from the selector: set / clear the preference cookie
	 * and return to a same-site URL. Preferences only steer content rules;
	 * they never bypass restrictions, so no nonce is required.
	 */
	public function handle_preference_request() {
		if ( is_admin() || ! isset( $_GET['cgb_pref'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$action = sanitize_key( wp_unslash( $_GET['cgb_pref'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$value  = isset( $_GET['value'] ) ? sanitize_text_field( wp_unslash( $_GET['value'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$return = isset( $_GET['cgb_return'] ) ? wp_unslash( $_GET['cgb_return'] ) : '/'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cur    = self::parse_pref( isset( $_COOKIE[ self::PREF_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::PREF_COOKIE ] ) ) : '' );
		$p      = array(
			'l' => $cur['lang'],
			'r' => $cur['region'],
			'o' => $cur['original'] ? 1 : null,
		);
		switch ( $action ) {
			case 'lang':
				$tag    = \CustomGeoBlock\Detection\LanguageTag::parse( $value );
				$p['l'] = $tag ? $tag->tag : null;
				$p['o'] = null;
				break;
			case 'region':
				$p['r'] = preg_match( '/^[A-Z]{2}$/', strtoupper( $value ) ) ? strtoupper( $value ) : null;
				$p['o'] = null;
				break;
			case 'original':
				$p['o'] = 1;
				break;
			case 'clear':
				$p = array();
				break;
			default:
				return;
		}
		$p    = array_filter( $p );
		$days = (int) Settings::get( 'cookie_days', 180 );
		if ( $p ) {
			self::set_cookie( self::PREF_COOKIE, http_build_query( $p ), $days ? time() + $days * DAY_IN_SECONDS : 0, true );
		} else {
			self::set_cookie( self::PREF_COOKIE, '', time() - YEAR_IN_SECONDS, true );
		}
		nocache_headers();
		$target = remove_query_arg( array( 'cgb_pref', 'value', 'cgb_return' ), Destinations::safe_return( $return ) );
		wp_safe_redirect( $target, 302, 'CustomGeoBlock' );
		exit;
	}

	/**
	 * Set the returning-visitor cookie only when a rule uses it.
	 */
	private function maybe_mark_visited() {
		if ( isset( $_COOKIE[ self::VISITED_COOKIE ] ) ) {
			return;
		}
		if ( false === strpos( (string) wp_json_encode( $this->plugin->rules()->enabled() ), '"visitor_status"' ) ) {
			return;
		}
		$days = (int) Settings::get( 'cookie_days', 180 );
		self::set_cookie( self::VISITED_COOKIE, '1', time() + max( 1, $days ) * DAY_IN_SECONDS, true );
	}

	/**
	 * Cookie name for a rule's welcome flag.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function welcome_cookie( array $rule ) {
		return 'cgb_w_' . substr( md5( $rule['id'] ), 0, 10 );
	}

	/**
	 * Cookie name for a dismissed notice.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function notice_cookie( array $rule ) {
		return 'cgb_n_' . substr( md5( $rule['id'] ), 0, 10 );
	}

	/**
	 * Has this visitor already seen the welcome?
	 *
	 * @param array $rule Rule.
	 * @return bool
	 */
	public function welcome_seen( array $rule ) {
		return isset( $_COOKIE[ self::welcome_cookie( $rule ) ] );
	}

	/**
	 * Has this visitor dismissed the notice?
	 *
	 * @param array $rule Rule.
	 * @return bool
	 */
	public function notice_dismissed( array $rule ) {
		return isset( $_COOKIE[ self::notice_cookie( $rule ) ] );
	}

	/**
	 * Set a first-party cookie.
	 *
	 * @param string $name     Name.
	 * @param string $value    Value.
	 * @param int    $expires  Expiry (0 = session).
	 * @param bool   $httponly HttpOnly.
	 */
	public static function set_cookie( $name, $value, $expires, $httponly ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => $httponly,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ $name ] = $value;
	}
}
