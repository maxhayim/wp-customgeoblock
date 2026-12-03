<?php
/**
 * Administration: menu, assets, notices.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Admin;

use CustomGeoBlock\Plugin;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the CustomGeoBlock menu and routes each screen to Views.
 */
class Admin {

	const SLUG = 'customgeoblock';

	/** @var Plugin */
	private $plugin;

	/** @var Views */
	private $views;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
		$this->views  = new Views( $plugin );
	}

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CUSTOMGEOBLOCK_FILE ), array( $this, 'action_links' ) );
		( new Handlers( $this->plugin ) )->register();
		( new PageMetaBox() )->register();
	}

	/**
	 * Screens: slug => [menu title, page title].
	 *
	 * @return array
	 */
	public static function screens() {
		return array(
			''            => array( __( 'Dashboard', 'customgeoblock' ), __( 'CustomGeoBlock', 'customgeoblock' ) ),
			'rules'       => array( __( 'Rules', 'customgeoblock' ), __( 'Rules', 'customgeoblock' ) ),
			'pages'       => array( __( 'Custom Pages', 'customgeoblock' ), __( 'Custom Pages', 'customgeoblock' ) ),
			'welcome'     => array( __( 'Welcome Pages', 'customgeoblock' ), __( 'Welcome Pages', 'customgeoblock' ) ),
			'maintenance' => array( __( 'Maintenance Mode', 'customgeoblock' ), __( 'Conditional Maintenance Mode', 'customgeoblock' ) ),
			'geo'         => array( __( 'Geographic Restrictions', 'customgeoblock' ), __( 'Geographic Restrictions', 'customgeoblock' ) ),
			'ip'          => array( __( 'IP Access Control', 'customgeoblock' ), __( 'IP Access Control', 'customgeoblock' ) ),
			'network'     => array( __( 'VPN & Proxy Detection', 'customgeoblock' ), __( 'VPN, Proxy & Tor Detection', 'customgeoblock' ) ),
			'seo'         => array( __( 'SEO & Indexing', 'customgeoblock' ), __( 'SEO & Indexing', 'customgeoblock' ) ),
			'providers'   => array( __( 'Detection Providers', 'customgeoblock' ), __( 'Detection Providers', 'customgeoblock' ) ),
			'logs'        => array( __( 'Visitor Logs', 'customgeoblock' ), __( 'Visitor Logs & Statistics', 'customgeoblock' ) ),
			'simulator'   => array( __( 'Rule Simulator', 'customgeoblock' ), __( 'Rule Simulator', 'customgeoblock' ) ),
			'transfer'    => array( __( 'Import / Export', 'customgeoblock' ), __( 'Import / Export', 'customgeoblock' ) ),
			'settings'    => array( __( 'Settings', 'customgeoblock' ), __( 'Settings', 'customgeoblock' ) ),
			'system'      => array( __( 'System Information', 'customgeoblock' ), __( 'System Information', 'customgeoblock' ) ),
			'help'        => array( __( 'Help & Documentation', 'customgeoblock' ), __( 'Help & Documentation', 'customgeoblock' ) ),
		);
	}

	/**
	 * Menu icon (monochrome SVG data URI; WordPress recolours it).
	 *
	 * @return string
	 */
	private function icon() {
		$svg = (string) file_get_contents( CUSTOMGEOBLOCK_DIR . 'assets/icon-menu.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Menu.
	 */
	public function menu() {
		add_menu_page( __( 'CustomGeoBlock', 'customgeoblock' ), __( 'CustomGeoBlock', 'customgeoblock' ), Plugin::CAPABILITY, self::SLUG, array( $this, 'render' ), $this->icon(), 81 );
		foreach ( self::screens() as $key => $titles ) {
			add_submenu_page( self::SLUG, $titles[1], $titles[0], Plugin::CAPABILITY, $key ? self::SLUG . '-' . $key : self::SLUG, array( $this, 'render' ) );
		}
	}

	/**
	 * Current screen key.
	 *
	 * @return string|null
	 */
	public static function current() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG === $page ) {
			return '';
		}
		if ( 0 === strpos( $page, self::SLUG . '-' ) ) {
			$key = substr( $page, strlen( self::SLUG ) + 1 );
			return isset( self::screens()[ $key ] ) ? $key : null;
		}
		return null;
	}

	/**
	 * URL of a screen.
	 *
	 * @param string $key  Screen.
	 * @param array  $args Query args.
	 * @return string
	 */
	public static function url( $key, array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . ( $key ? self::SLUG . '-' . $key : self::SLUG ) ) );
	}

	/**
	 * Render a screen.
	 */
	public function render() {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage CustomGeoBlock.', 'customgeoblock' ) );
		}
		$key = self::current();
		if ( null === $key ) {
			return;
		}
		$titles = self::screens()[ $key ];
		echo '<div class="wrap cgb-wrap">';
		echo '<h1 class="cgb-title"><img src="' . esc_url( CUSTOMGEOBLOCK_URL . 'assets/icon.svg' ) . '" alt="" width="32" height="32"> ' . esc_html( $titles[1] ) . '</h1>';
		$this->flash();
		$method = 'screen_' . ( $key ? $key : 'dashboard' );
		$this->views->$method();
		echo '</div>';
	}

	/**
	 * Assets on CustomGeoBlock screens only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		$key = self::current();
		if ( null === $key ) {
			return;
		}
		wp_enqueue_style( 'customgeoblock-admin', CUSTOMGEOBLOCK_URL . 'assets/css/admin.css', array(), CUSTOMGEOBLOCK_VERSION );
		wp_enqueue_script( 'customgeoblock-admin', CUSTOMGEOBLOCK_URL . 'assets/js/admin.js', array( 'wp-i18n' ), CUSTOMGEOBLOCK_VERSION, true );
		wp_set_script_translations( 'customgeoblock-admin', 'customgeoblock', CUSTOMGEOBLOCK_DIR . 'languages' );
		if ( 'rules' === $key ) {
			wp_enqueue_script( 'customgeoblock-rules', CUSTOMGEOBLOCK_URL . 'assets/js/admin-rules.js', array( 'wp-api-fetch', 'wp-i18n', 'customgeoblock-admin' ), CUSTOMGEOBLOCK_VERSION, true );
			wp_set_script_translations( 'customgeoblock-rules', 'customgeoblock', CUSTOMGEOBLOCK_DIR . 'languages' );
			wp_add_inline_script( 'customgeoblock-rules', 'window.CGB_DATA = ' . wp_json_encode( $this->views->builder_data() ) . ';', 'before' );
		}
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'rules' ) ) . '">' . esc_html__( 'Rules', 'customgeoblock' ) . '</a>', '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'customgeoblock' ) . '</a>' );
		return $links;
	}

	/**
	 * Site-wide admin notices (only to managers).
	 */
	public function notices() {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			return;
		}
		if ( Settings::enforcement_disabled() ) {
			$why = defined( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT' ) && CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT
				? __( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT is set in wp-config.php.', 'customgeoblock' )
				: __( 'The emergency switch is on (System Information).', 'customgeoblock' );
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'CustomGeoBlock enforcement is OFF.', 'customgeoblock' ) . '</strong> ' . esc_html( $why ) . '</p></div>';
		}
		if ( null === self::current() ) {
			return;
		}
		$rules     = $this->plugin->rules()->enabled();
		$needs_geo = false !== strpos( (string) wp_json_encode( $rules ), '"field":"country"' ) || 'off' !== Settings::get( 'restrictions' )['geo']['mode'];
		if ( $needs_geo ) {
			$has = false;
			foreach ( $this->plugin->geo()->providers() as $id => $p ) {
				if ( $this->plugin->geo()->enabled( $id ) && $p->is_available() && in_array( 'country', $p->capabilities(), true ) ) {
					$has = true;
				}
			}
			if ( ! $has ) {
				echo '<div class="notice notice-error"><p>' . wp_kses_post(
					sprintf(
						/* translators: %s: link */
						__( 'Rules use the visitor country, but no geolocation source is available, so country is always "unknown" and those conditions never match. <a href="%s">Set up a detection provider</a>.', 'customgeoblock' ),
						esc_url( self::url( 'providers' ) )
					)
				) . '</p></div>';
			}
		}
		if ( $rules && \CustomGeoBlock\Cache\CacheManager::detect() && ! get_option( 'customgeoblock_cache_ack' ) ) {
			echo '<div class="notice notice-info"><p>' . wp_kses_post(
				sprintf(
					/* translators: %s: link */
					__( 'A page cache was detected. Visitor-dependent pages are sent with "private, no-store", but caches that answer before WordPress runs need configuration. <a href="%s">Review cache compatibility</a>.', 'customgeoblock' ),
					esc_url( self::url( 'settings', array( 'tab' => 'cache' ) ) . '#cache' )
				)
			) . '</p></div>';
		}
	}

	/**
	 * Queue a message for the next screen.
	 *
	 * @param string $type    success|error|warning|info.
	 * @param string $message Message.
	 */
	public static function add_flash( $type, $message ) {
		$key  = 'cgb_flash_' . get_current_user_id();
		$list = get_transient( $key );
		$list = is_array( $list ) ? $list : array();
		$list[] = array( $type, $message );
		set_transient( $key, $list, 120 );
	}

	/**
	 * Print queued messages.
	 */
	private function flash() {
		$key  = 'cgb_flash_' . get_current_user_id();
		$list = get_transient( $key );
		if ( ! is_array( $list ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $list as $m ) {
			echo '<div class="notice notice-' . esc_attr( $m[0] ) . ' is-dismissible"><p>' . wp_kses_post( $m[1] ) . '</p></div>';
		}
	}
}
