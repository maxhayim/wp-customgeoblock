<?php
/**
 * Service container and hook registration.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock;

use CustomGeoBlock\Admin\Admin;
use CustomGeoBlock\Cache\CacheManager;
use CustomGeoBlock\Conditions\ConditionRegistry;
use CustomGeoBlock\Database\DatabaseManager;
use CustomGeoBlock\Database\Schema;
use CustomGeoBlock\Frontend\RequestHandler;
use CustomGeoBlock\Frontend\ResponseRenderer;
use CustomGeoBlock\Frontend\Selector;
use CustomGeoBlock\Geolocation\GeoResolver;
use CustomGeoBlock\Logging\Logger;
use CustomGeoBlock\Multisite\Network;
use CustomGeoBlock\Network\IpListStore;
use CustomGeoBlock\Network\NetworkClassifier;
use CustomGeoBlock\Privacy\Privacy;
use CustomGeoBlock\Providers;
use CustomGeoBlock\Rest\RestController;
use CustomGeoBlock\Rules\Destinations;
use CustomGeoBlock\Rules\RuleEngine;
use CustomGeoBlock\Rules\RuleRepository;
use CustomGeoBlock\Rules\RuleValidator;
use CustomGeoBlock\Security\IpResolver;
use CustomGeoBlock\SEO\SeoManager;

defined( 'ABSPATH' ) || exit;

/**
 * Lazily built services, one instance per request.
 */
final class Plugin {

	const CAPABILITY = 'manage_customgeoblock';

	/** @var self|null */
	private static $instance;

	/** @var array */
	private $services = array();

	/**
	 * Instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot() {
		$p = self::instance();
		load_plugin_textdomain( 'customgeoblock', false, dirname( plugin_basename( CUSTOMGEOBLOCK_FILE ) ) . '/languages' );
		Schema::maybe_upgrade();
		$p->hooks();
		/**
		 * Fires when CustomGeoBlock is ready. Register custom conditions and
		 * providers here.
		 *
		 * @param Plugin $plugin Plugin.
		 */
		do_action( 'customgeoblock_loaded', $p );
	}

	/**
	 * Register hooks.
	 */
	private function hooks() {
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( DatabaseManager::CRON_HOOK, array( $this, 'cron_update_databases' ) );
		add_action( Logger::CRON_HOOK, array( $this, 'cron_cleanup' ) );
		add_action( 'customgeoblock_settings_updated', array( DatabaseManager::class, 'schedule' ) );
		add_filter( 'map_meta_cap', array( $this, 'map_meta_cap' ), 10, 2 );

		$this->request_handler()->register();
		$this->seo()->register();
		$this->cache()->register();
		( new Selector( $this ) )->register();
		( new Privacy() )->register();
		( new RestController( $this ) )->register();
		Network::register();

		if ( is_admin() ) {
			( new Admin( $this ) )->register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'customgeoblock', new Cli\Command( $this ) );
		}
	}

	/**
	 * Administrators (and network admins) get the plugin capability without
	 * touching roles, so the capability never outlives the plugin.
	 *
	 * @param string[] $caps Primitive caps.
	 * @param string   $cap  Requested cap.
	 * @return string[]
	 */
	public function map_meta_cap( $caps, $cap ) {
		if ( self::CAPABILITY === $cap ) {
			/**
			 * Filter the primitive capability required to manage CustomGeoBlock.
			 *
			 * @param string $cap Default manage_options.
			 */
			return array( apply_filters( 'customgeoblock_required_capability', 'manage_options' ) );
		}
		return $caps;
	}

	/**
	 * Monthly schedule.
	 *
	 * @param array $s Schedules.
	 * @return array
	 */
	public function cron_schedules( $s ) {
		$s['customgeoblock_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Once a month (CustomGeoBlock)', 'customgeoblock' ),
		);
		return $s;
	}

	/**
	 * Cron: databases.
	 */
	public function cron_update_databases() {
		$this->databases()->update_all();
	}

	/**
	 * Cron: cleanup.
	 */
	public function cron_cleanup() {
		$this->logger()->cleanup();
		$this->ip_lists()->purge_expired();
	}

	/**
	 * Lazy service.
	 *
	 * @param string   $id      Id.
	 * @param callable $factory Factory.
	 * @return mixed
	 */
	private function service( $id, $factory ) {
		if ( ! isset( $this->services[ $id ] ) ) {
			$this->services[ $id ] = $factory();
		}
		return $this->services[ $id ];
	}

	/**
	 * Conditions.
	 *
	 * @return ConditionRegistry
	 */
	public function conditions() {
		return $this->service(
			'conditions',
			function () {
				$r = new ConditionRegistry();
				/**
				 * Register custom conditions: $registry->register( 'field', array( 'label' => …, 'callback' => … ) ).
				 *
				 * @param ConditionRegistry $r Registry.
				 */
				do_action( 'customgeoblock_register_conditions', $r );
				return $r;
			}
		);
	}

	/**
	 * Rules.
	 *
	 * @return RuleRepository
	 */
	public function rules() {
		return $this->service(
			'rules',
			function () {
				return new RuleRepository( new RuleValidator( $this->conditions() ) );
			}
		);
	}

	/**
	 * IP lists.
	 *
	 * @return IpListStore
	 */
	public function ip_lists() {
		return $this->service(
			'ip_lists',
			function () {
				return new IpListStore();
			}
		);
	}

	/**
	 * Databases.
	 *
	 * @return DatabaseManager
	 */
	public function databases() {
		return $this->service(
			'databases',
			function () {
				return new DatabaseManager( $this->ip_lists() );
			}
		);
	}

	/**
	 * Geo resolver with providers.
	 *
	 * @return GeoResolver
	 */
	public function geo() {
		return $this->service(
			'geo',
			function () {
				$g = new GeoResolver();
				$g->add( new Providers\CloudflareGeoProvider() );
				$g->add( new Providers\MaxMindGeoProvider( $this->databases() ) );
				$g->add( new Providers\Ip2LocationGeoProvider( $this->databases() ) );
				$g->add( new Providers\HttpJsonGeoProvider() );
				/**
				 * Add geographic providers: $resolver->add( new MyProvider() ).
				 *
				 * @param GeoResolver $g Resolver.
				 */
				do_action( 'customgeoblock_register_geo_providers', $g );
				return $g;
			}
		);
	}

	/**
	 * Network classifier with providers.
	 *
	 * @return NetworkClassifier
	 */
	public function network() {
		return $this->service(
			'network',
			function () {
				$n = new NetworkClassifier();
				$n->add( new Providers\IpListNetworkProvider( $this->ip_lists() ) );
				$n->add( new Providers\MaxMindAnonymousNetworkProvider( $this->databases() ) );
				$n->add( new Providers\AsnNetworkProvider() );
				$n->add( new Providers\HeaderNetworkProvider() );
				$n->add( new Providers\HttpJsonNetworkProvider() );
				/**
				 * Add network (VPN / proxy / Tor / datacenter) providers.
				 *
				 * @param NetworkClassifier $n Classifier.
				 */
				do_action( 'customgeoblock_register_network_providers', $n );
				return $n;
			}
		);
	}

	/**
	 * IP resolver configured from settings.
	 *
	 * @return IpResolver
	 */
	public function ip_resolver() {
		return $this->service(
			'ip_resolver',
			function () {
				return new IpResolver(
					(array) Settings::get( 'trusted_proxies', array() ),
					(bool) Settings::get( 'trust_cloudflare' ),
					DatabaseManager::cloudflare_ranges(),
					(string) Settings::get( 'forward_header' )
				);
			}
		);
	}

	/**
	 * Build an engine for a rule set.
	 *
	 * @param array[]|null $rules   Rules (default: stored).
	 * @param array        $env     Environment overrides.
	 * @param array|null   $restrictions Restrictions (default: stored).
	 * @return RuleEngine
	 */
	public function engine( $rules = null, array $env = array(), $restrictions = null ) {
		$lists = $this->ip_lists();
		return new RuleEngine(
			$this->conditions(),
			array(
				'rules'                => null === $rules ? $this->rules()->all() : $rules,
				'restrictions'         => null === $restrictions ? (array) Settings::get( 'restrictions' ) : $restrictions,
				'bypass_roles'         => (array) Settings::get( 'bypass_roles' ),
				'preferences_override' => (bool) Settings::get( 'preferences_override' ),
			),
			array_merge(
				array(
					'ip_list'     => static function ( $ip, $list ) use ( $lists ) {
						return $lists->lookup( $ip, $list );
					},
					'destination' => array( Destinations::class, 'for_action' ),
				),
				$env
			)
		);
	}

	/**
	 * Front-end handler.
	 *
	 * @return RequestHandler
	 */
	public function request_handler() {
		return $this->service(
			'request_handler',
			function () {
				return new RequestHandler( $this );
			}
		);
	}

	/**
	 * Renderer.
	 *
	 * @return ResponseRenderer
	 */
	public function renderer() {
		return $this->service(
			'renderer',
			function () {
				return new ResponseRenderer( $this );
			}
		);
	}

	/**
	 * SEO.
	 *
	 * @return SeoManager
	 */
	public function seo() {
		return $this->service(
			'seo',
			function () {
				return new SeoManager();
			}
		);
	}

	/**
	 * Cache.
	 *
	 * @return CacheManager
	 */
	public function cache() {
		return $this->service(
			'cache',
			function () {
				return new CacheManager();
			}
		);
	}

	/**
	 * Logger.
	 *
	 * @return Logger
	 */
	public function logger() {
		return $this->service(
			'logger',
			function () {
				return new Logger();
			}
		);
	}
}
