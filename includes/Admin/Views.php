<?php
/**
 * Admin screens.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Admin;

use CustomGeoBlock\Cache\CacheManager;
use CustomGeoBlock\Diagnostics\Diagnostics;
use CustomGeoBlock\Diagnostics\Simulator;
use CustomGeoBlock\Geolocation\GeoResolver;
use CustomGeoBlock\ImportExport\ConfigTransfer;
use CustomGeoBlock\Pages\CustomPages;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Rules\Examples;
use CustomGeoBlock\Rules\RuleEngine;
use CustomGeoBlock\Security\Credentials;
use CustomGeoBlock\SEO\Directives;
use CustomGeoBlock\SEO\SeoManager;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Screen renderers. All output is escaped at the point of output.
 */
class Views {

	/** @var Plugin */
	private $p;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->p = $plugin;
	}

	/**
	 * Action labels.
	 *
	 * @return array
	 */
	public static function action_labels() {
		return array(
			'allow'       => __( 'Allow access', 'customgeoblock' ),
			'block'       => __( 'Block access', 'customgeoblock' ),
			'page'        => __( 'Show a custom page (same URL)', 'customgeoblock' ),
			'redirect'    => __( 'Redirect', 'customgeoblock' ),
			'welcome'     => __( 'Welcome page', 'customgeoblock' ),
			'maintenance' => __( 'Maintenance mode', 'customgeoblock' ),
			'notice'      => __( 'Notice / popup', 'customgeoblock' ),
		);
	}

	/**
	 * Small status badge.
	 *
	 * @param string $text  Text.
	 * @param string $class good|warn|bad|info|muted.
	 * @return string HTML.
	 */
	private static function badge( $text, $class ) {
		return '<span class="cgb-badge cgb-badge--' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Button-form for a one-click admin-post action.
	 *
	 * @param string $action  Action.
	 * @param array  $hidden  Fields.
	 * @param string $label   Label.
	 * @param string $class   Button class.
	 * @param string $confirm Confirmation text (data attribute; handled by admin.js without blocking dialogs).
	 */
	private static function action_button( $action, array $hidden, $label, $class = 'button', $confirm = '' ) {
		Form::open( $action, $hidden );
		echo '<button type="submit" class="' . esc_attr( $class ) . '"' . ( $confirm ? ' data-cgb-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * Update status entry → [ok, text].
	 *
	 * @param array|null $st Status entry.
	 * @return array|null
	 */
	private static function st( $st ) {
		if ( ! is_array( $st ) || empty( $st['last_attempt'] ) ) {
			return null;
		}
		$ok   = empty( $st['last_error'] );
		$when = $ok && ! empty( $st['last_success'] ) ? (int) $st['last_success'] : (int) $st['last_attempt'];
		/* translators: %s: time difference */
		$ago = sprintf( __( '%s ago', 'customgeoblock' ), human_time_diff( $when ) );
		return array( $ok, $ok ? $ago : $st['last_error'] . ' (' . $ago . ')' );
	}

	/**
	 * Data for the rule builder.
	 *
	 * @return array
	 */
	public function builder_data() {
		$langs = array();
		foreach ( require CUSTOMGEOBLOCK_DIR . 'includes/Data/languages.php' as $tag => $name ) {
			$langs[] = array( $tag, $name );
		}
		$roles = array();
		foreach ( wp_roles()->get_names() as $k => $n ) {
			$roles[ $k ] = translate_user_role( $n );
		}
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $k => $o ) {
			$types[ $k ] = $o->labels->singular_name;
		}
		$cats = array();
		foreach ( get_categories( array( 'hide_empty' => false, 'number' => 500 ) ) as $c ) {
			$cats[ $c->term_id ] = $c->name;
		}
		$pages = array();
		foreach ( get_pages( array( 'post_status' => 'publish,draft,private', 'number' => 1000 ) ) as $pg ) {
			$pages[] = array( $pg->ID, $pg->post_title ? $pg->post_title : '#' . $pg->ID, $pg->post_status );
		}
		$rules = $this->p->rules()->all();
		return array(
			'conditions' => $this->p->conditions()->definitions(),
			'countries'  => Form::country_options(),
			'continents' => GeoResolver::continents(),
			'languages'  => $langs,
			'roles'      => $roles,
			'postTypes'  => $types,
			'categories' => $cats,
			'pages'      => $pages,
			'actions'    => self::action_labels(),
			'rules'      => $rules,
			'statuses'   => array(
				'redirect' => array( 302, 307, 301, 308 ),
				'block'    => array( 403, 451 ),
			),
			'adminUrl'   => Admin::url( 'rules' ),
			'simUrl'     => Admin::url( 'simulator' ),
			'homeUrl'    => home_url( '/' ),
			'newAction'  => isset( $_GET['new'] ) ? sanitize_key( wp_unslash( $_GET['new'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'editId'     => isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'hasGeo'     => $this->has_geo(),
			'hasNetwork' => (bool) array_filter( $this->p->ip_lists()->totals() ) || Settings::get( 'tor_enabled' ),
		);
	}

	/**
	 * Is any country source available?
	 *
	 * @return bool
	 */
	private function has_geo() {
		foreach ( $this->p->geo()->providers() as $id => $pr ) {
			if ( $this->p->geo()->enabled( $id ) && $pr->is_available() && in_array( 'country', $pr->capabilities(), true ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Dashboard.
	 */
	public function screen_dashboard() {
		if ( ! Settings::get( 'wizard_done' ) ) {
			$this->wizard();
			return;
		}
		$rules   = $this->p->rules()->all();
		$enabled = $this->p->rules()->enabled();
		$ip      = $this->p->ip_resolver()->resolve( $_SERVER ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$geo     = $this->p->geo()->lookup( $ip['ip'], array( 'server' => $_SERVER, 'via_cloudflare' => $ip['via_cloudflare'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		echo '<p class="cgb-tagline">' . esc_html__( 'Global access control. Custom pages. Your rules.', 'customgeoblock' ) . '</p>';
		echo '<div class="cgb-cards">';
		// Enforcement.
		echo '<div class="cgb-card"><h2>' . esc_html__( 'Enforcement', 'customgeoblock' ) . '</h2>';
		if ( Settings::enforcement_disabled() ) {
			echo '<p>' . self::badge( __( 'Off', 'customgeoblock' ), 'bad' ) . ' ' . esc_html__( 'No visitor is affected.', 'customgeoblock' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p>' . self::badge( __( 'On', 'customgeoblock' ), 'good' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		/* translators: 1: enabled, 2: total */
		echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d rules enabled', 'customgeoblock' ), count( $enabled ), count( $rules ) ) ) . '</p>';
		$restr = (array) Settings::get( 'restrictions' );
		echo '<p>' . esc_html__( 'Geographic restrictions:', 'customgeoblock' ) . ' ' . ( 'off' === $restr['geo']['mode'] ? self::badge( __( 'off', 'customgeoblock' ), 'muted' ) : self::badge( $restr['geo']['mode'], 'warn' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><a class="button button-primary" href="' . esc_url( Admin::url( 'rules', array( 'new' => 'redirect' ) ) ) . '">' . esc_html__( 'Add rule', 'customgeoblock' ) . '</a> <a class="button" href="' . esc_url( Admin::url( 'simulator' ) ) . '">' . esc_html__( 'Test in simulator', 'customgeoblock' ) . '</a></p></div>';
		// Your visit.
		echo '<div class="cgb-card"><h2>' . esc_html__( 'Your current visit', 'customgeoblock' ) . '</h2><dl class="cgb-dl">';
		echo '<dt>' . esc_html__( 'IP address', 'customgeoblock' ) . '</dt><dd><code>' . esc_html( (string) $ip['ip'] ) . '</code> <small>(' . esc_html( $ip['source'] ) . ')</small></dd>';
		echo '<dt>' . esc_html__( 'Country', 'customgeoblock' ) . '</dt><dd>' . esc_html( $geo['country'] ? GeoResolver::country_name( $geo['country'] ) . ' (' . $geo['country'] . ')' : __( 'unknown', 'customgeoblock' ) ) . '</dd>';
		$al = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';
		echo '<dt>' . esc_html__( 'Browser languages', 'customgeoblock' ) . '</dt><dd><code>' . esc_html( $al ? $al : '—' ) . '</code></dd></dl>';
		echo '<p><a href="' . esc_url( Admin::url( 'system' ) . '#ip' ) . '">' . esc_html__( 'IP detection diagnostics', 'customgeoblock' ) . '</a></p></div>';
		// Detection.
		echo '<div class="cgb-card"><h2>' . esc_html__( 'Detection', 'customgeoblock' ) . '</h2><ul class="cgb-list">';
		foreach ( $this->p->geo()->providers() as $id => $pr ) {
			if ( ! $this->p->geo()->enabled( $id ) ) {
				continue;
			}
			$h = $pr->health();
			echo '<li>' . self::badge( $h['status'], 'ok' === $h['status'] ? 'good' : ( 'error' === $h['status'] ? 'bad' : 'muted' ) ) . ' ' . esc_html( $pr->label() ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</ul>';
		if ( ! $this->has_geo() ) {
			echo '<p class="cgb-warn">' . esc_html__( 'No country source is available yet: country conditions evaluate as unknown.', 'customgeoblock' ) . '</p>';
		}
		echo '<p><a href="' . esc_url( Admin::url( 'providers' ) ) . '">' . esc_html__( 'Detection providers', 'customgeoblock' ) . '</a></p></div>';
		// Cache.
		$layers = CacheManager::detect();
		echo '<div class="cgb-card"><h2>' . esc_html__( 'Caching', 'customgeoblock' ) . '</h2>';
		echo '<p>' . ( $layers ? esc_html( implode( ', ', $layers ) ) : esc_html__( 'No page cache detected.', 'customgeoblock' ) ) . '</p>';
		/* translators: %s: mode */
		echo '<p>' . esc_html( sprintf( __( 'Cache isolation mode: %s', 'customgeoblock' ), Settings::get( 'cache_mode' ) ) ) . '</p></div>';
		echo '</div>';

		$broken = CustomPages::broken_destinations( $enabled );
		if ( $broken ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Enabled rules with destination problems:', 'customgeoblock' ) . '</strong></p><ul>';
			foreach ( $broken as $b ) {
				echo '<li><a href="' . esc_url( Admin::url( 'rules', array( 'edit' => $b['rule']['id'] ) ) ) . '">' . esc_html( $b['rule']['name'] ) . '</a>: ' . esc_html( $b['problem'] ) . '</li>';
			}
			echo '</ul></div>';
		}
		$front = (int) get_option( 'page_on_front' );
		if ( $front && 'noindex' === SeoManager::get( $front )['index'] && SeoManager::get( $front )['managed'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Your homepage is set to noindex by CustomGeoBlock. It will drop out of search results.', 'customgeoblock' ) . '</p></div>';
		}
		if ( Settings::get( 'stats_enabled' ) ) {
			$stats = $this->p->logger()->stats( 30 );
			echo '<h2>' . esc_html__( 'Last 30 days', 'customgeoblock' ) . '</h2><div class="cgb-cards">';
			foreach ( array( 'action' => __( 'Actions', 'customgeoblock' ), 'country' => __( 'Countries', 'customgeoblock' ), 'language' => __( 'Languages', 'customgeoblock' ), 'rule' => __( 'Rules', 'customgeoblock' ) ) as $m => $label ) {
				echo '<div class="cgb-card"><h3>' . esc_html( $label ) . '</h3>' . $this->bars( $this->metric( $stats, $m, 8 ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div>';
		}
	}

	/**
	 * Top entries of one statistics metric, with rule IDs shown as rule names.
	 *
	 * @param array  $stats  Stats from Logger::stats().
	 * @param string $metric Metric key.
	 * @param int    $limit  Max rows.
	 * @return array label => count
	 */
	private function metric( array $stats, $metric, $limit ) {
		$data = isset( $stats[ $metric ] ) ? (array) $stats[ $metric ] : array();
		if ( 'rule' === $metric ) {
			$named = array();
			foreach ( $data as $id => $n ) {
				$rule = $this->p->rules()->get( (string) $id );
				/* translators: %s: rule ID */
				$label           = $rule ? ( '' !== $rule['name'] ? $rule['name'] : (string) $id ) : sprintf( __( 'Deleted rule (%s)', 'customgeoblock' ), $id );
				$named[ $label ] = ( isset( $named[ $label ] ) ? $named[ $label ] : 0 ) + (int) $n;
			}
			arsort( $named );
			$data = $named;
		}
		return array_slice( $data, 0, $limit, true );
	}

	/**
	 * Accessible bar list.
	 *
	 * @param array $data label => n.
	 * @return string HTML.
	 */
	private function bars( array $data ) {
		if ( ! $data ) {
			return '<p class="description">' . esc_html__( 'No data yet.', 'customgeoblock' ) . '</p>';
		}
		$max = max( $data );
		$h   = '<table class="cgb-bars"><tbody>';
		foreach ( $data as $k => $n ) {
			$h .= '<tr><th scope="row">' . esc_html( '' === (string) $k ? '—' : (string) $k ) . '</th><td><span class="cgb-bar" style="width:' . esc_attr( (string) max( 2, round( 100 * $n / max( 1, $max ) ) ) ) . '%"></span></td><td class="num">' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		return $h . '</tbody></table>';
	}

	/**
	 * First-run setup.
	 */
	private function wizard() {
		$ip  = $this->p->ip_resolver()->resolve( $_SERVER ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cf  = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) || isset( $_SERVER['HTTP_CF_RAY'] );
		$xff = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		echo '<div class="cgb-wizard"><h2>' . esc_html__( 'Welcome to CustomGeoBlock', 'customgeoblock' ) . '</h2>';
		echo '<p>' . esc_html__( 'Nothing is active yet. This short setup only configures detection; it does not create any rules.', 'customgeoblock' ) . '</p>';
		Form::open( 'wizard' );
		echo '<h3>1. ' . esc_html__( 'How visitors reach this site', 'customgeoblock' ) . '</h3><table class="form-table" role="presentation">';
		/* translators: 1: IP, 2: source */
		echo '<tr><th>' . esc_html__( 'Detected', 'customgeoblock' ) . '</th><td>' . esc_html( sprintf( __( 'Your IP appears as %1$s (from %2$s).', 'customgeoblock' ), (string) $ip['ip'], $ip['source'] ) ) . '<br>';
		if ( $cf ) {
			echo esc_html__( 'Cloudflare headers are present on this request.', 'customgeoblock' );
		} elseif ( $xff ) {
			echo esc_html__( 'An X-Forwarded-For header is present: a proxy or load balancer is probably in front of this site.', 'customgeoblock' );
		} else {
			echo esc_html__( 'No proxy headers were seen: visitors probably connect directly.', 'customgeoblock' );
		}
		echo '</td></tr>';
		Form::checkbox( 'trust_cloudflare', __( 'Site is behind Cloudflare', 'customgeoblock' ), __( 'Trust CF-Connecting-IP and CF-IPCountry, but only when the request really comes from a Cloudflare IP range.', 'customgeoblock' ), $cf );
		Form::lines( 'trusted_proxies', __( 'Other trusted proxies', 'customgeoblock' ), __( 'IP addresses or CIDR ranges of your own load balancers or reverse proxies. Forwarding headers from anyone else are ignored.', 'customgeoblock' ) );
		echo '</table><h3>2. ' . esc_html__( 'Logging & cache', 'customgeoblock' ) . '</h3><table class="form-table" role="presentation">';
		Form::checkbox( 'stats_enabled', __( 'Aggregate statistics', 'customgeoblock' ), __( 'Daily counts per country, language, rule and action. No IP addresses.', 'customgeoblock' ) );
		Form::checkbox( 'log_enabled', __( 'Visitor log', 'customgeoblock' ), __( 'Off by default. Logs rule matches only, without IP addresses unless you change it in Settings.', 'customgeoblock' ) );
		Form::select( 'cache_mode', __( 'Cache isolation', 'customgeoblock' ), array( 'auto' => __( 'Automatic (recommended)', 'customgeoblock' ), 'all' => __( 'Never cache when rules are active', 'customgeoblock' ), 'off' => __( 'Off (I configure my cache myself)', 'customgeoblock' ) ) );
		echo '</table><h3>3. ' . esc_html__( 'Geolocation', 'customgeoblock' ) . '</h3><p>';
		echo esc_html__( 'Country detection needs Cloudflare’s country header or a local database (MaxMind GeoLite2 or IP2Location LITE, both free with registration). You can set this up next under Detection Providers.', 'customgeoblock' ) . '</p>';
		Form::close( __( 'Save and continue', 'customgeoblock' ) );
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Rules.
	 */
	public function screen_rules() {
		$rules = RuleEngine::sort_rules( $this->p->rules()->all() );
		echo '<p>' . esc_html__( 'Rules run from top to bottom by priority. The first matching rule decides; notices are added on top without stopping evaluation. Allowlists, blocklists and geographic restrictions run before rules.', 'customgeoblock' ) . '</p>';
		echo '<div id="cgb-rules-app" class="cgb-app" aria-live="polite"></div>';
		echo '<noscript><p>' . esc_html__( 'The visual rule builder needs JavaScript. You can still enable, disable, duplicate and delete rules below, or manage them with WP-CLI and the REST API.', 'customgeoblock' ) . '</p></noscript>';
		echo '<div class="cgb-nojs"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Priority', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Rule', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Action', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Status', 'customgeoblock' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $rules ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No rules yet.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $rules as $r ) {
			echo '<tr><td>' . esc_html( (string) $r['priority'] ) . '</td><td><strong>' . esc_html( $r['name'] ) . '</strong><br><code>' . esc_html( $r['id'] ) . '</code></td><td>' . esc_html( self::action_labels()[ $r['action']['type'] ] ) . '</td><td>';
			echo $r['enabled'] ? self::badge( __( 'Enabled', 'customgeoblock' ), 'good' ) : self::badge( __( 'Disabled', 'customgeoblock' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</td><td class="cgb-row-actions">';
			self::action_button( 'rule_toggle', array( 'rule' => $r['id'], 'enable' => $r['enabled'] ? '' : '1' ), $r['enabled'] ? __( 'Disable', 'customgeoblock' ) : __( 'Enable', 'customgeoblock' ) );
			self::action_button( 'rule_duplicate', array( 'rule' => $r['id'] ), __( 'Duplicate', 'customgeoblock' ) );
			self::action_button( 'rule_delete', array( 'rule' => $r['id'] ), __( 'Delete', 'customgeoblock' ), 'button button-link-delete', __( 'Delete this rule?', 'customgeoblock' ) );
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->examples();
	}

	/**
	 * Example library.
	 *
	 * @param string[] $only Limit to these keys.
	 */
	private function examples( array $only = array() ) {
		echo '<h2 id="examples">' . esc_html__( 'Example library', 'customgeoblock' ) . '</h2>';
		echo '<p>' . esc_html__( 'Examples are added as disabled rules. Pick the destination page, test with the simulator, then enable.', 'customgeoblock' ) . '</p><div class="cgb-examples">';
		foreach ( Examples::all() as $key => $e ) {
			if ( $only && ! in_array( $key, $only, true ) ) {
				continue;
			}
			echo '<div class="cgb-example"><h3>' . esc_html( $e[0] ) . '</h3><p>' . esc_html( $e[1] ) . '</p>';
			self::action_button( 'example_add', array( 'key' => $key ), __( 'Add as disabled rule', 'customgeoblock' ) );
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Rules of one action type, with a short explanation.
	 *
	 * @param string $type Action.
	 */
	private function rules_of_type( $type ) {
		$rules = array_filter(
			RuleEngine::sort_rules( $this->p->rules()->all() ),
			static function ( $r ) use ( $type ) {
				return $r['action']['type'] === $type;
			}
		);
		echo '<p><a class="button button-primary" href="' . esc_url( Admin::url( 'rules', array( 'new' => $type ) ) ) . '">' . esc_html__( 'Add rule', 'customgeoblock' ) . '</a></p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Rule', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Page', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Status', 'customgeoblock' ) . '</th></tr></thead><tbody>';
		if ( ! $rules ) {
			echo '<tr><td colspan="3">' . esc_html__( 'None yet.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $rules as $r ) {
			$pid = isset( $r['action']['page_id'] ) ? (int) $r['action']['page_id'] : 0;
			echo '<tr><td><a href="' . esc_url( Admin::url( 'rules', array( 'edit' => $r['id'] ) ) ) . '">' . esc_html( $r['name'] ) . '</a></td><td>' . ( $pid ? '<a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>' : esc_html__( 'Built-in', 'customgeoblock' ) ) . '</td><td>';
			echo $r['enabled'] ? self::badge( __( 'Enabled', 'customgeoblock' ), 'good' ) : self::badge( __( 'Disabled', 'customgeoblock' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Welcome pages.
	 */
	public function screen_welcome() {
		echo '<p>' . esc_html__( 'Welcome pages greet matching visitors once (per session, once ever, every N days or on every visit) and then let them continue. Three display modes are available: redirect to the welcome page and return, replace the requested page’s content at the same URL, or an interstitial with a Continue button.', 'customgeoblock' ) . '</p>';
		echo '<p>' . esc_html__( 'The visitor’s choice is remembered in a first-party cookie, so the welcome page is not shown again after they continue. Search engines are never sent to the welcome page by a welcome rule unless they match its conditions; give the welcome page noindex under SEO & Indexing.', 'customgeoblock' ) . '</p>';
		$this->rules_of_type( 'welcome' );
		$this->examples( array( 'es_welcome', 'br_first' ) );
	}

	/**
	 * Maintenance.
	 */
	public function screen_maintenance() {
		echo '<p>' . esc_html__( 'Conditional maintenance shows a maintenance page only to the visitors and URLs that match, with HTTP 503 and a Retry-After header so search engines retry later instead of dropping the page. CustomGeoBlock never adds noindex to a maintenance response.', 'customgeoblock' ) . '</p>';
		echo '<ul class="ul-disc"><li>' . esc_html__( 'Use a schedule (start / end, with time zone) so maintenance ends automatically.', 'customgeoblock' ) . '</li><li>' . esc_html__( 'Logged-in roles in the bypass list (administrators by default) still see the normal site.', 'customgeoblock' ) . '</li><li>' . esc_html__( 'Keep maintenance windows short: long-running 503s can eventually affect rankings.', 'customgeoblock' ) . '</li></ul>';
		$this->rules_of_type( 'maintenance' );
		$this->examples( array( 'jp_maintenance' ) );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Custom pages.
	 */
	public function screen_pages() {
		$ids   = CustomPages::ids();
		$rules = $this->p->rules()->all();
		echo '<p>' . esc_html__( 'Custom pages are ordinary WordPress pages, edited with the block editor or classic editor. Registering them here records their purpose and language, and lets you set SEO defaults suited to the purpose.', 'customgeoblock' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Purpose', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Language', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Indexing', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Used by rules', 'customgeoblock' ) . '</th><th></th></tr></thead><tbody>';
		if ( ! $ids ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No custom pages yet. Create one from a template below or register an existing page.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$m    = CustomPages::get( $id );
			$seo  = SeoManager::get( $id );
			$used = CustomPages::rules_using( $id, $rules );
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '"><strong>' . esc_html( $post->post_title ? $post->post_title : '#' . $id ) . '</strong></a> ';
			echo 'publish' === $post->post_status ? '' : self::badge( $post->post_status, 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<br><a href="' . esc_url( (string) get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ) ) . '</a></td>';
			echo '<td>' . esc_html( CustomPages::purposes()[ $m['purpose'] ] ) . '</td><td>' . esc_html( $m['language'] ? $m['language'] : '—' ) . '</td>';
			echo '<td>' . ( $seo['managed'] ? '<code>' . esc_html( Directives::to_string( Directives::robots_array( $seo ) ) ) . '</code>' : esc_html__( 'site default', 'customgeoblock' ) ) . '</td><td>';
			if ( ! $used ) {
				echo '—';
			}
			foreach ( $used as $u ) {
				echo '<div>' . esc_html( $u['name'] ) . ( $u['enabled'] ? '' : ' <em>(' . esc_html__( 'disabled', 'customgeoblock' ) . ')</em>' ) . '</div>';
			}
			echo '</td><td>';
			self::action_button( 'page_unregister', array( 'page_id' => $id ), __( 'Remove from list', 'customgeoblock' ), 'button button-small' );
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		$broken = CustomPages::broken_destinations( $rules );
		if ( $broken ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Rules with destination problems', 'customgeoblock' ) . '</strong></p><ul>';
			foreach ( $broken as $b ) {
				echo '<li>' . esc_html( $b['rule']['name'] . ': ' . $b['problem'] ) . '</li>';
			}
			echo '</ul></div>';
		}

		echo '<div class="cgb-columns"><div><h2>' . esc_html__( 'Create from a template', 'customgeoblock' ) . '</h2>';
		echo '<p>' . esc_html__( 'Creates a draft page with starter content you can edit. Welcome, access-denied, VPN and maintenance templates get noindex, follow and are excluded from sitemaps (this page only).', 'customgeoblock' ) . '</p><ul class="cgb-starters">';
		foreach ( CustomPages::starters() as $key => $s ) {
			echo '<li>';
			self::action_button( 'page_create', array( 'starter' => $key ), $s[0] );
			echo '</li>';
		}
		echo '</ul></div><div><h2>' . esc_html__( 'Register an existing page', 'customgeoblock' ) . '</h2>';
		Form::open( 'page_register' );
		echo '<table class="form-table" role="presentation"><tr><th><label for="cgb-reg-page">' . esc_html__( 'Page', 'customgeoblock' ) . '</label></th><td>';
		wp_dropdown_pages( array( 'name' => 'page_id', 'id' => 'cgb-reg-page', 'post_status' => array( 'publish', 'draft', 'private' ) ) );
		echo '</td></tr><tr><th><label for="cgb-reg-purpose">' . esc_html__( 'Purpose', 'customgeoblock' ) . '</label></th><td><select id="cgb-reg-purpose" name="purpose">';
		foreach ( CustomPages::purposes() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr><tr><th><label for="cgb-reg-lang">' . esc_html__( 'Language', 'customgeoblock' ) . '</label></th><td><input type="text" id="cgb-reg-lang" name="language" class="regular-text" placeholder="zh-Hans, es, de-DE"></td></tr>';
		echo '<tr><th><label for="cgb-reg-cc">' . esc_html__( 'Intended countries', 'customgeoblock' ) . '</label></th><td><input type="text" id="cgb-reg-cc" name="countries" class="regular-text" placeholder="CN, SG"><p class="description">' . esc_html__( 'Informational; rules decide who sees the page.', 'customgeoblock' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'SEO', 'customgeoblock' ) . '</th><td><label><input type="checkbox" name="apply_seo" value="1"> ' . esc_html__( 'Apply the recommended SEO settings for this purpose (if the page has none yet)', 'customgeoblock' ) . '</label></td></tr></table>';
		Form::close( __( 'Register page', 'customgeoblock' ) );
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Geographic restrictions.
	 */
	public function screen_geo() {
		$r = (array) Settings::get( 'restrictions' );
		echo '<p>' . esc_html__( 'Site-wide geographic restrictions run before rules. For page-specific behaviour, use rules instead.', 'customgeoblock' ) . '</p>';
		if ( ! $this->has_geo() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No country source is configured, so every visitor’s country is unknown. Set "Unknown location" carefully.', 'customgeoblock' ) . '</p></div>';
		}
		Form::open( 'save_restrictions' );
		echo '<table class="form-table" role="presentation">';
		Form::select(
			'restrictions.geo.mode',
			__( 'Mode', 'customgeoblock' ),
			array(
				'off'       => __( 'Off', 'customgeoblock' ),
				'allowlist' => __( 'Allow only the selected locations', 'customgeoblock' ),
				'blocklist' => __( 'Block the selected locations', 'customgeoblock' ),
			)
		);
		Form::multiselect( 'restrictions.geo.countries', __( 'Countries', 'customgeoblock' ), Form::country_options() );
		Form::multiselect( 'restrictions.geo.continents', __( 'Continents', 'customgeoblock' ), GeoResolver::continents() );
		Form::lines( 'restrictions.geo.subdivisions', __( 'Regions (ISO 3166-2)', 'customgeoblock' ), __( 'One per line, e.g. US-CA. Needs a City database or a provider that supplies regions.', 'customgeoblock' ) );
		Form::select( 'restrictions.geo.unknown', __( 'Unknown location', 'customgeoblock' ), array( 'allow' => __( 'Allow (recommended)', 'customgeoblock' ), 'block' => __( 'Block', 'customgeoblock' ) ), __( 'What to do when the location cannot be determined (private networks, missing database).', 'customgeoblock' ) );
		Form::lines( 'restrictions.geo.exception_ips', __( 'Exception IPs', 'customgeoblock' ), __( 'Always allowed, e.g. your office. Your current IP:', 'customgeoblock' ) . ' <code>' . esc_html( (string) $this->p->ip_resolver()->resolve( $_SERVER )['ip'] ) . '</code>' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		Form::lines( 'restrictions.geo.paths', __( 'Limit to paths', 'customgeoblock' ), __( 'Empty = whole site. One path per line, * wildcards allowed (e.g. /shop/*).', 'customgeoblock' ) );
		Form::input( 'restrictions.geo.start', __( 'Active from', 'customgeoblock' ), __( 'Optional, site time zone.', 'customgeoblock' ), 'datetime-local' );
		Form::input( 'restrictions.geo.end', __( 'Active until', 'customgeoblock' ), '', 'datetime-local' );
		Form::heading( __( 'ASN restrictions', 'customgeoblock' ) );
		Form::lines( 'restrictions.asn_allow', __( 'Always allow ASNs', 'customgeoblock' ), __( 'e.g. AS15169. Needs an ASN database.', 'customgeoblock' ) );
		Form::lines( 'restrictions.asn_block', __( 'Block ASNs', 'customgeoblock' ) );
		Form::heading( __( 'Response', 'customgeoblock' ) );
		Form::select( 'restrictions.response.status', __( 'HTTP status', 'customgeoblock' ), array( 403 => '403 Forbidden', 451 => '451 Unavailable For Legal Reasons' ) );
		Form::page( 'restrictions.response.page_id', __( 'Page to show', 'customgeoblock' ), __( 'Shown at the requested URL with the status above. Give it noindex under SEO & Indexing.', 'customgeoblock' ) );
		Form::input( 'restrictions.response.message', __( 'Built-in page message', 'customgeoblock' ) );
		Form::input( 'restrictions.response.contact_url', __( 'Contact link', 'customgeoblock' ), '', 'url' );
		echo '<tr><th>' . esc_html__( 'Lockout check', 'customgeoblock' ) . '</th><td><label><input type="checkbox" name="confirm_lockout" value="1"> ' . esc_html__( 'Save even if my own front-end visits would be blocked (the dashboard always stays reachable).', 'customgeoblock' ) . '</label></td></tr>';
		echo '</table>';
		Form::close( __( 'Save restrictions', 'customgeoblock' ) );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * IP access control.
	 */
	public function screen_ip() {
		$list   = isset( $_GET['list'] ) && 'allow' === $_GET['list'] ? 'allow' : 'block'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data   = $this->p->ip_lists()->all( $list, $paged, 50, $search );
		echo '<p>' . esc_html__( 'The allowlist bypasses every restriction and rule. The blocklist returns 403 before rules run. Both accept single IPv4/IPv6 addresses, CIDR ranges and "start - end" ranges, with optional expiry.', 'customgeoblock' ) . '</p>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( array( 'block' => __( 'Blocklist', 'customgeoblock' ), 'allow' => __( 'Allowlist', 'customgeoblock' ) ) as $k => $l ) {
			echo '<a class="nav-tab' . ( $k === $list ? ' nav-tab-active' : '' ) . '" href="' . esc_url( Admin::url( 'ip', array( 'list' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav><div class="cgb-columns"><div>';
		echo '<h2>' . esc_html__( 'Add entry', 'customgeoblock' ) . '</h2>';
		Form::open( 'ip_add', array( 'list' => $list ) );
		echo '<p><label>' . esc_html__( 'IP, CIDR or range', 'customgeoblock' ) . '<br><input type="text" name="spec" class="regular-text" required placeholder="203.0.113.0/24"></label></p>';
		echo '<p><label>' . esc_html__( 'Note', 'customgeoblock' ) . '<br><input type="text" name="note" class="regular-text"></label></p>';
		echo '<p><label>' . esc_html__( 'Expires (optional)', 'customgeoblock' ) . '<br><input type="datetime-local" name="expires"></label></p>';
		Form::close( __( 'Add', 'customgeoblock' ) );
		echo '</div><div><h2>' . esc_html__( 'Bulk import', 'customgeoblock' ) . '</h2>';
		Form::open( 'ip_bulk', array( 'list' => $list ), true );
		echo '<p><label>' . esc_html__( 'One entry per line; "spec, note" and # comments allowed.', 'customgeoblock' ) . '<br><textarea name="bulk" rows="6" class="large-text code"></textarea></label></p>';
		echo '<p><label>' . esc_html__( 'Or upload a .txt / .csv file', 'customgeoblock' ) . ' <input type="file" name="bulk_file" accept=".txt,.csv,text/plain,text/csv"></label></p>';
		Form::close( __( 'Import', 'customgeoblock' ), 'secondary' );
		self::action_button( 'ip_export', array( 'list' => $list ), __( 'Export this list', 'customgeoblock' ) );
		echo '</div></div>';

		echo '<form method="get" class="cgb-search"><input type="hidden" name="page" value="customgeoblock-ip"><input type="hidden" name="list" value="' . esc_attr( $list ) . '"><label class="screen-reader-text" for="cgb-ip-search">' . esc_html__( 'Search', 'customgeoblock' ) . '</label><input type="search" id="cgb-ip-search" name="s" value="' . esc_attr( $search ) . '"> <button class="button">' . esc_html__( 'Search', 'customgeoblock' ) . '</button></form>';
		Form::open( 'ip_delete' );
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" data-cgb-checkall aria-label="' . esc_attr__( 'Select all', 'customgeoblock' ) . '"></td><th>' . esc_html__( 'Entry', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Note', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Source', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Expires', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Added', 'customgeoblock' ) . '</th></tr></thead><tbody>';
		if ( ! $data['rows'] ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No entries.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $data['rows'] as $row ) {
			echo '<tr><th class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( $row['id'] ) . '" aria-label="' . esc_attr( $row['spec'] ) . '"></th><td><code>' . esc_html( $row['spec'] ) . '</code></td><td>' . esc_html( $row['note'] ) . '</td><td>' . esc_html( $row['source'] ) . '</td><td>' . esc_html( $row['expires_at'] ? get_date_from_gmt( $row['expires_at'] ) : '—' ) . '</td><td>' . esc_html( get_date_from_gmt( $row['created_at'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		Form::close( __( 'Delete selected', 'customgeoblock' ), 'delete' );
		$this->pager( $data['total'], $paged, 50, Admin::url( 'ip', array( 'list' => $list, 's' => $search ) ) );
	}

	/**
	 * Pagination.
	 *
	 * @param int    $total Total.
	 * @param int    $page  Page.
	 * @param int    $per   Per page.
	 * @param string $base  Base URL.
	 */
	private function pager( $total, $page, $per, $base ) {
		$pages = (int) ceil( $total / $per );
		if ( $pages < 2 ) {
			return;
		}
		echo '<nav class="cgb-pager" aria-label="' . esc_attr__( 'Pagination', 'customgeoblock' ) . '">';
		/* translators: 1: page, 2: pages, 3: total */
		echo esc_html( sprintf( __( 'Page %1$d of %2$d (%3$d items)', 'customgeoblock' ), $page, $pages, $total ) ) . ' ';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1, $base ) ) . '">' . esc_html__( 'Previous', 'customgeoblock' ) . '</a> ';
		}
		if ( $page < $pages ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1, $base ) ) . '">' . esc_html__( 'Next', 'customgeoblock' ) . '</a>';
		}
		echo '</nav>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * VPN / proxy / Tor.
	 */
	public function screen_network() {
		$totals = $this->p->ip_lists()->totals();
		$status = $this->p->databases()->status();
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'VPN and proxy detection is probabilistic. No source is complete: residential VPNs, new servers and private proxies are often missed, and shared addresses can be misclassified. Results are therefore "detected", "suspected", "not detected" or "unknown", and rules can choose how to treat each. Avoid blocking on suspicion alone.', 'customgeoblock' ) . '</p></div>';
		echo '<table class="widefat striped cgb-sources"><thead><tr><th>' . esc_html__( 'Source', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Provides', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Status', 'customgeoblock' ) . '</th></tr></thead><tbody>';
		foreach ( $this->p->network()->providers() as $id => $pr ) {
			$h = $pr->health();
			echo '<tr><td>' . esc_html( $pr->label() ) . ( $pr->is_external() ? ' ' . self::badge( __( 'external', 'customgeoblock' ), 'info' ) : '' ) . '</td><td>' . esc_html( implode( ', ', $pr->covers() ) ) . '</td><td>' . self::badge( $h['status'], 'ok' === $h['status'] ? 'good' : ( 'error' === $h['status'] ? 'bad' : 'muted' ) ) . ' ' . esc_html( $h['message'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
		Form::open( 'save_settings' );
		echo '<table class="form-table" role="presentation">';
		Form::checkbox( 'tor_enabled', __( 'Tor exit list', 'customgeoblock' ), __( 'Downloads the official exit-node list from check.torproject.org (no account needed). Updated with other databases.', 'customgeoblock' ) );
		/* translators: %d: entries */
		echo '<tr><th></th><td>' . esc_html( sprintf( __( '%d Tor exit addresses loaded.', 'customgeoblock' ), isset( $totals['tor'] ) ? $totals['tor'] : 0 ) ) . ( self::st( isset( $status['tor'] ) ? $status['tor'] : null ) ? ' ' . esc_html( self::st( $status['tor'] )[1] ) : '' ) . '</td></tr>';
		Form::checkbox( 'anonymous_ip_enabled', __( 'MaxMind Anonymous IP', 'customgeoblock' ), __( 'Used automatically when GeoIP2-Anonymous-IP.mmdb (commercial) is installed.', 'customgeoblock' ) );
		Form::lines( 'hosting_asns', __( 'Hosting / datacenter ASNs', 'customgeoblock' ), __( 'Visitors from these ASNs are classified as datacenter traffic (needs an ASN database). A starter list of large cloud providers is in the documentation; review it for your audience.', 'customgeoblock' ) );
		Form::checkbox( 'datacenter_suggests_vpn', __( 'Datacenter ⇒ suspected VPN', 'customgeoblock' ), __( 'Many commercial VPNs run in datacenters, but so do bots, corporate proxies and cloud apps.', 'customgeoblock' ) );
		Form::checkbox( 'proxy_header_heuristic', __( 'Proxy header heuristic', 'customgeoblock' ), __( 'Mark requests with Via / X-Forwarded-For from untrusted peers as suspected proxy. Many mobile carriers and corporate networks add these headers.', 'customgeoblock' ) );
		echo '</table><h2>' . esc_html__( 'Your own IP lists', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'HTTPS URLs of plain-text lists (one IP or CIDR per line) that you are licensed to use.', 'customgeoblock' ) . '</p>';
		echo '<table class="widefat cgb-feeds"><thead><tr><th>URL</th><th>' . esc_html__( 'Category', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Confidence', 'customgeoblock' ) . '</th></tr></thead><tbody>';
		$feeds   = (array) Settings::get( 'vpn_lists' );
		$feeds[] = array( 'url' => '', 'category' => 'vpn', 'confidence' => 'detected' );
		foreach ( $feeds as $i => $f ) {
			echo '<tr><td><input type="url" class="large-text" name="cgb[vpn_lists][' . (int) $i . '][url]" value="' . esc_attr( $f['url'] ) . '" placeholder="https://"></td><td><select name="cgb[vpn_lists][' . (int) $i . '][category]">';
			foreach ( array( 'vpn', 'proxy', 'datacenter', 'tor' ) as $c ) {
				echo '<option' . selected( $f['category'], $c, false ) . '>' . esc_html( $c ) . '</option>';
			}
			echo '</select></td><td><select name="cgb[vpn_lists][' . (int) $i . '][confidence]"><option value="detected"' . selected( $f['confidence'], 'detected', false ) . '>' . esc_html__( 'detected', 'customgeoblock' ) . '</option><option value="suspected"' . selected( $f['confidence'], 'suspected', false ) . '>' . esc_html__( 'suspected', 'customgeoblock' ) . '</option></select></td></tr>';
		}
		echo '</tbody></table>';
		Form::close( __( 'Save', 'customgeoblock' ) );
		echo '<p>';
		self::action_button( 'db_update', array( 'item' => 'tor' ), __( 'Update Tor list now', 'customgeoblock' ) );
		self::action_button( 'db_update', array( 'item' => 'feeds' ), __( 'Update my lists now', 'customgeoblock' ) );
		echo '</p><h2>' . esc_html__( 'Loaded entries', 'customgeoblock' ) . '</h2><ul>';
		foreach ( array( 'tor', 'vpn', 'vpn_suspected', 'proxy', 'proxy_suspected', 'datacenter', 'datacenter_suspected' ) as $l ) {
			echo '<li><code>' . esc_html( $l ) . '</code>: ' . esc_html( number_format_i18n( isset( $totals[ $l ] ) ? $totals[ $l ] : 0 ) ) . '</li>';
		}
		echo '</ul>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * SEO & indexing.
	 */
	public function screen_seo() {
		$index = SeoManager::index();
		$front = (int) get_option( 'page_on_front' );
		echo '<p>' . esc_html__( 'Search settings here apply to individual pages only. Your homepage and the rest of your site keep their normal indexing unless you change those pages explicitly.', 'customgeoblock' ) . '</p>';
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Settings → Reading → "Discourage search engines" is on. The whole site asks not to be indexed, regardless of these settings.', 'customgeoblock' ) . '</p></div>';
		}
		$plugins = SeoManager::detected_plugins();
		/* translators: %s: plugin list */
		echo '<p>' . esc_html( $plugins ? sprintf( __( 'SEO plugins detected: %s. CustomGeoBlock’s per-page settings take precedence on managed pages and are passed to their sitemaps and robots output.', 'customgeoblock' ), implode( ', ', $plugins ) ) : __( 'No SEO plugin detected; WordPress core robots and sitemaps are used.', 'customgeoblock' ) ) . '</p>';
		echo '<h2>' . esc_html__( 'Pages with managed indexing', 'customgeoblock' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Robots', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Sitemap', 'customgeoblock' ) . '</th><th>hreflang</th><th>' . esc_html__( 'Notes', 'customgeoblock' ) . '</th></tr></thead><tbody>';
		if ( ! $index ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No pages have managed indexing. Use the CustomGeoBlock box on a page’s edit screen.', 'customgeoblock' ) . '</td></tr>';
		}
		$excluded = SeoManager::sitemap_excluded_ids();
		foreach ( $index as $id => $s ) {
			$notes = SeoManager::conflicts( $id );
			if ( $id === $front && 'noindex' === $s['index'] ) {
				array_unshift( $notes, __( 'This is the homepage!', 'customgeoblock' ) );
			}
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a><br><small>' . esc_html( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ) ) . '</small></td>';
			echo '<td><code>' . esc_html( Directives::to_string( Directives::robots_array( $s ) ) ) . '</code>';
			foreach ( Directives::engine_strings( $s ) as $bot => $str ) {
				echo '<br><small>' . esc_html( $bot . ': ' . $str ) . '</small>';
			}
			echo '</td><td>' . ( in_array( (int) $id, $excluded, true ) ? esc_html__( 'excluded', 'customgeoblock' ) : esc_html__( 'included', 'customgeoblock' ) ) . '</td><td>' . ( Directives::excluded_from_hreflang( $s, (bool) Settings::get( 'hreflang_exclude_noindex' ) ) ? esc_html__( 'excluded', 'customgeoblock' ) : esc_html__( 'default', 'customgeoblock' ) ) . '</td><td>' . esc_html( implode( ' ', $notes ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<h2>' . esc_html__( 'Rule destinations', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'Pages that rules send visitors to, and how search engines see them.', 'customgeoblock' ) . '</p><ul class="ul-disc">';
		$any = false;
		foreach ( $this->p->rules()->all() as $r ) {
			$pid = ! empty( $r['action']['page_id'] ) ? (int) $r['action']['page_id'] : 0;
			if ( ! $pid ) {
				continue;
			}
			$any = true;
			$s   = SeoManager::get( $pid );
			$txt = $s['managed'] ? Directives::to_string( Directives::robots_array( $s ) ) : __( 'site default (indexable)', 'customgeoblock' );
			echo '<li>' . esc_html( $r['name'] ) . ' → <a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>: <code>' . esc_html( $txt ) . '</code>';
			if ( 'page' === $r['action']['type'] ) {
				echo ' <em>' . esc_html__( '(same-URL replacement: the original URL keeps its own indexing)', 'customgeoblock' ) . '</em>';
			}
			echo '</li>';
		}
		if ( ! $any ) {
			echo '<li>' . esc_html__( 'No rules use a page destination yet.', 'customgeoblock' ) . '</li>';
		}
		echo '</ul>';
		Form::open( 'save_settings' );
		echo '<h2>' . esc_html__( 'Global SEO behaviour', 'customgeoblock' ) . '</h2><table class="form-table" role="presentation">';
		Form::checkbox( 'sitemap_exclude_noindex', __( 'Exclude noindex pages from sitemaps', 'customgeoblock' ), __( 'Applies to pages managed by CustomGeoBlock (core sitemaps, Yoast, Rank Math, AIOSEO, SEOPress).', 'customgeoblock' ) );
		Form::checkbox( 'hreflang_exclude_noindex', __( 'Exclude noindex pages from hreflang', 'customgeoblock' ), __( 'Removes them from WPML / Polylang alternates.', 'customgeoblock' ) );
		Form::checkbox( 'hreflang_output', __( 'Output hreflang for registered language pages', 'customgeoblock' ), __( 'Only when no multilingual plugin is active. Uses the language and "alternate of" fields of custom pages.', 'customgeoblock' ) );
		Form::select( 'replacement_canonical', __( 'Canonical during same-URL replacement', 'customgeoblock' ), array( 'original' => __( 'The requested (original) URL', 'customgeoblock' ), 'none' => __( 'No canonical', 'customgeoblock' ) ) );
		echo '</table>';
		Form::close( __( 'Save', 'customgeoblock' ) );
		echo '<h2>' . esc_html__( 'How CustomGeoBlock protects your rankings', 'customgeoblock' ) . '</h2><ul class="ul-disc">';
		foreach ( array(
			__( 'Redirects are 302 by default, so the original URL stays the one search engines index.', 'customgeoblock' ),
			__( 'noindex is only ever output on pages you set it on, and never on maintenance (503) responses.', 'customgeoblock' ),
			__( 'Same-URL replacement keeps the original page’s canonical and does not carry the replacement page’s noindex to the original URL.', 'customgeoblock' ),
			__( 'Visitor-dependent responses are marked private / no-store, so a cache never serves one country’s page to everyone.', 'customgeoblock' ),
			__( 'robots.txt, sitemaps, feeds, REST and admin URLs are never redirected or blocked by rules.', 'customgeoblock' ),
		) as $li ) {
			echo '<li>' . esc_html( $li ) . '</li>';
		}
		echo '</ul>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Detection providers & databases.
	 */
	public function screen_providers() {
		$db     = $this->p->databases();
		$status = $db->status();
		echo '<h2>' . esc_html__( 'Geolocation providers', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'Providers are tried in this order; the first one that knows a field wins. Local providers never send visitor IPs anywhere.', 'customgeoblock' ) . '</p>';
		Form::open( 'save_settings' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Order', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Provider', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Enabled', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Provides', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Status', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Licence', 'customgeoblock' ) . '</th></tr></thead><tbody data-cgb-sortable>';
		$enabled = (array) Settings::get( 'geo_enabled' );
		foreach ( $this->p->geo()->providers() as $id => $pr ) {
			$h = $pr->health();
			echo '<tr><td><input type="hidden" name="cgb[geo_providers_order][]" value="' . esc_attr( $id ) . '"><button type="button" class="button-link cgb-move" data-dir="-1" aria-label="' . esc_attr__( 'Move up', 'customgeoblock' ) . '">▲</button> <button type="button" class="button-link cgb-move" data-dir="1" aria-label="' . esc_attr__( 'Move down', 'customgeoblock' ) . '">▼</button></td>';
			echo '<td><strong>' . esc_html( $pr->label() ) . '</strong>' . ( $pr->is_external() ? ' ' . self::badge( __( 'sends IPs to a third party', 'customgeoblock' ), 'warn' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
			echo '<td>' . ( isset( $enabled[ $id ] ) ? '<input type="hidden" name="cgb[geo_enabled][' . esc_attr( $id ) . ']" value="0"><input type="checkbox" name="cgb[geo_enabled][' . esc_attr( $id ) . ']" value="1"' . checked( ! empty( $enabled[ $id ] ), true, false ) . ' aria-label="' . esc_attr( $pr->label() ) . '">' : '—' ) . '</td>';
			echo '<td>' . esc_html( implode( ', ', $pr->capabilities() ) ) . '</td><td>' . self::badge( $h['status'], 'ok' === $h['status'] ? 'good' : ( 'error' === $h['status'] ? 'bad' : 'muted' ) ) . ' ' . esc_html( $h['message'] ) . '</td><td><small>' . esc_html( $pr->license() ) . '</small></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
		echo '<table class="form-table" role="presentation">';
		Form::checkbox( 'auto_update', __( 'Automatic updates', 'customgeoblock' ), __( 'Downloads configured databases and lists with WP-Cron. Failed updates keep the current version.', 'customgeoblock' ) );
		Form::select( 'update_frequency', __( 'Frequency', 'customgeoblock' ), array( 'daily' => __( 'Daily', 'customgeoblock' ), 'weekly' => __( 'Weekly', 'customgeoblock' ), 'monthly' => __( 'Monthly', 'customgeoblock' ) ) );
		Form::input( 'lookup_cache_ttl', __( 'Lookup cache (seconds)', 'customgeoblock' ), __( 'Caches results per IP in the object cache. 0 disables.', 'customgeoblock' ), 'number' );
		Form::heading( __( 'Custom HTTP provider (optional, external)', 'customgeoblock' ) );
		Form::input( 'http_provider_url', __( 'Endpoint', 'customgeoblock' ), __( 'HTTPS URL with {ip} and optional {key}, e.g. https://api.example.com/{ip}?key={key}. Every uncached lookup sends the visitor IP to this service: disclose it in your privacy policy.', 'customgeoblock' ), 'url' );
		Form::input( 'http_provider_country', __( 'JSON path: country', 'customgeoblock' ), __( 'Dot path such as country_code or location.country.iso_code.', 'customgeoblock' ) );
		Form::input( 'http_provider_region', __( 'JSON path: region', 'customgeoblock' ) );
		Form::input( 'http_provider_city', __( 'JSON path: city', 'customgeoblock' ) );
		Form::input( 'http_provider_asn', __( 'JSON path: ASN', 'customgeoblock' ) );
		Form::input( 'http_provider_timeout', __( 'Timeout (seconds)', 'customgeoblock' ), '', 'number' );
		echo '</table>';
		Form::close( __( 'Save providers', 'customgeoblock' ) );

		echo '<h2>' . esc_html__( 'Credentials', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'Stored encrypted with your site’s salts. They can also be set in wp-config.php (see Help), which takes precedence.', 'customgeoblock' ) . '</p>';
		Form::open( 'credentials' );
		echo '<table class="form-table" role="presentation">';
		Form::input( 'maxmind_account_id', __( 'MaxMind account ID', 'customgeoblock' ), '', 'text', null, array( 'autocomplete' => 'off' ) );
		foreach ( array( 'maxmind_license_key' => __( 'MaxMind license key', 'customgeoblock' ), 'ip2location_token' => __( 'IP2Location download token', 'customgeoblock' ), 'http_provider_key' => __( 'HTTP provider API key', 'customgeoblock' ) ) as $k => $label ) {
			echo '<tr><th><label for="cgb-cred-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( Credentials::from_constant( $k ) ) {
				echo esc_html__( 'Set in wp-config.php', 'customgeoblock' );
			} else {
				echo '<input type="password" id="cgb-cred-' . esc_attr( $k ) . '" name="cred[' . esc_attr( $k ) . ']" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr( Credentials::has( $k ) ? Credentials::masked( $k ) : '' ) . '">';
				if ( Credentials::has( $k ) ) {
					echo ' <label><input type="checkbox" name="cred[' . esc_attr( $k ) . '_clear]" value="1"> ' . esc_html__( 'Remove', 'customgeoblock' ) . '</label>';
				}
			}
			echo '</td></tr>';
		}
		Form::multiselect( 'maxmind_editions', __( 'MaxMind editions to download', 'customgeoblock' ), array( 'GeoLite2-Country' => 'GeoLite2 Country', 'GeoLite2-City' => 'GeoLite2 City', 'GeoLite2-ASN' => 'GeoLite2 ASN', 'GeoIP2-Country' => 'GeoIP2 Country', 'GeoIP2-City' => 'GeoIP2 City', 'GeoIP2-Anonymous-IP' => 'GeoIP2 Anonymous IP' ), __( 'GeoIP2 editions need a paid subscription.', 'customgeoblock' ) );
		Form::input( 'ip2location_package', __( 'IP2Location package code', 'customgeoblock' ), __( 'e.g. DB1LITEBINIPV6 (country, free) or DB3LITEBINIPV6 (city, free).', 'customgeoblock' ) );
		echo '</table>';
		Form::close( __( 'Save credentials', 'customgeoblock' ) );

		echo '<h2 id="databases">' . esc_html__( 'Installed databases', 'customgeoblock' ) . '</h2>';
		/* translators: %s: directory */
		echo '<p>' . esc_html( sprintf( __( 'Stored outside the web-served uploads folder in %s.', 'customgeoblock' ), str_replace( ABSPATH, '', $db->dir() ) ) ) . '</p>';
		if ( $db->dir_is_public() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The data directory may be reachable over HTTP (your server ignores .htaccess). Define CUSTOMGEOBLOCK_DATA_DIR outside the web root or deny access in your server configuration.', 'customgeoblock' ) . '</p></div>';
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'File', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Type', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Build / age', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Size', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Last update', 'customgeoblock' ) . '</th><th></th></tr></thead><tbody>';
		$installed = $db->installed();
		if ( ! $installed ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No databases installed.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $installed as $name => $i ) {
			$st = self::st( isset( $status[ $name ] ) ? $status[ $name ] : null );
			echo '<tr><td><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( (string) $i['type'] ) . '</td><td>' . esc_html( $i['build'] ? wp_date( get_option( 'date_format' ), $i['build'] ) : '—' );
			/* translators: %d: days */
			echo ' (' . esc_html( sprintf( _n( '%d day', '%d days', $i['age_days'], 'customgeoblock' ), $i['age_days'] ) ) . ')' . ( $i['age_days'] > 45 ? ' ' . self::badge( __( 'outdated', 'customgeoblock' ), 'warn' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td>' . esc_html( size_format( $i['size'] ) ) . '</td><td>' . ( $st ? self::badge( $st[0] ? __( 'ok', 'customgeoblock' ) : __( 'failed', 'customgeoblock' ), $st[0] ? 'good' : 'bad' ) . ' ' . esc_html( $st[1] ) : '—' ) . '</td><td class="cgb-row-actions">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $i['can_revert'] ) {
				self::action_button( 'db_rollback', array( 'file' => $name ), __( 'Roll back', 'customgeoblock' ), 'button button-small' );
			}
			self::action_button( 'db_remove', array( 'file' => $name ), __( 'Remove', 'customgeoblock' ), 'button button-small button-link-delete', __( 'Remove this database?', 'customgeoblock' ) );
			echo '</td></tr>';
		}
		echo '</tbody></table><div class="cgb-columns"><div><h3>' . esc_html__( 'Download now', 'customgeoblock' ) . '</h3><p>';
		self::action_button( 'db_update', array( 'item' => 'all' ), __( 'Update all configured sources', 'customgeoblock' ), 'button button-primary' );
		echo '</p><p class="description">' . esc_html__( 'MaxMind needs an account ID and license key (free GeoLite2 account). IP2Location needs a download token (free LITE account). Downloads are verified (SHA-256 for MaxMind) and validated before they replace the current file.', 'customgeoblock' ) . '</p>';
		foreach ( $status as $item => $raw ) {
			$st = self::st( $raw );
			if ( $st ) {
				echo '<p><small><code>' . esc_html( $item ) . '</code>: ' . ( $st[0] ? esc_html__( 'ok', 'customgeoblock' ) : esc_html__( 'failed', 'customgeoblock' ) ) . ' – ' . esc_html( $st[1] ) . '</small></p>';
			}
		}
		echo '</div><div><h3>' . esc_html__( 'Manual upload', 'customgeoblock' ) . '</h3>';
		Form::open( 'db_upload', array(), true );
		/* translators: %s: max size */
		echo '<p><input type="file" name="database" accept=".mmdb,.bin,.BIN,.gz,.tgz,.zip" required></p><p class="description">' . esc_html( sprintf( __( '.mmdb, IP2Location .BIN, or the vendor’s .tar.gz / .zip. Maximum upload size: %s. For larger files, copy them to the data directory via SFTP.', 'customgeoblock' ), size_format( wp_max_upload_size() ) ) ) . '</p>';
		Form::close( __( 'Upload and validate', 'customgeoblock' ), 'secondary' );
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Logs.
	 */
	public function screen_logs() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$f = array();
		foreach ( array( 'from', 'to', 'country', 'language', 'rule', 'action' ) as $k ) {
			$f[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		}
		$f['page']     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$f['per_page'] = 50;
		if ( ! Settings::get( 'log_enabled' ) ) {
			echo '<div class="notice notice-info inline"><p>' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Visitor logging is off. <a href="%s">Enable it in Settings</a>. Aggregate statistics can be enabled separately.', 'customgeoblock' ), esc_url( Admin::url( 'settings' ) . '#logging' ) ) ) . '</p></div>';
		}
		echo '<form method="get" class="cgb-filters"><input type="hidden" name="page" value="customgeoblock-logs">';
		foreach ( array( 'from' => array( __( 'From', 'customgeoblock' ), 'date' ), 'to' => array( __( 'To', 'customgeoblock' ), 'date' ), 'country' => array( __( 'Country', 'customgeoblock' ), 'text' ), 'language' => array( __( 'Language', 'customgeoblock' ), 'text' ), 'rule' => array( __( 'Rule ID', 'customgeoblock' ), 'text' ) ) as $k => $d ) {
			echo '<label>' . esc_html( $d[0] ) . ' <input type="' . esc_attr( $d[1] ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $f[ $k ] ) . '" size="10"></label> ';
		}
		echo '<label>' . esc_html__( 'Action', 'customgeoblock' ) . ' <select name="action"><option value="">' . esc_html__( 'All', 'customgeoblock' ) . '</option>';
		foreach ( array_merge( array_keys( self::action_labels() ), array( 'pass' ) ) as $a ) {
			echo '<option' . selected( $f['action'], $a, false ) . '>' . esc_html( $a ) . '</option>';
		}
		echo '</select></label> <button class="button">' . esc_html__( 'Filter', 'customgeoblock' ) . '</button></form>';
		$res = $this->p->logger()->query( $f );
		echo '<div class="cgb-table-scroll"><table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Time', 'customgeoblock' ), 'IP', __( 'Country', 'customgeoblock' ), __( 'Language', 'customgeoblock' ), 'VPN / Proxy / Tor', __( 'Rule', 'customgeoblock' ), __( 'Action', 'customgeoblock' ), __( 'Path', 'customgeoblock' ), __( 'Destination', 'customgeoblock' ), 'HTTP' ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $res['rows'] ) {
			echo '<tr><td colspan="10">' . esc_html__( 'No log entries.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $res['rows'] as $r ) {
			echo '<tr><td>' . esc_html( get_date_from_gmt( $r['created_at'] ) ) . '</td><td>' . esc_html( (string) $r['ip'] ) . '</td><td>' . esc_html( (string) $r['country'] ) . ( $r['region'] ? ' / ' . esc_html( $r['region'] ) : '' ) . '</td><td>' . esc_html( (string) $r['language'] ) . '</td><td>' . esc_html( implode( ' / ', array( (string) $r['vpn'], (string) $r['proxy'], (string) $r['tor'] ) ) ) . '</td><td>' . esc_html( (string) $r['rule_name'] ) . '</td><td>' . esc_html( $r['action'] ) . '</td><td>' . esc_html( $r['path'] ) . '</td><td>' . esc_html( $r['destination'] ) . '</td><td>' . esc_html( (string) $r['status'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$this->pager( $res['total'], $f['page'], 50, Admin::url( 'logs', array_filter( array_diff_key( $f, array( 'page' => 1, 'per_page' => 1 ) ) ) ) );
		echo '<p class="cgb-inline-forms">';
		foreach ( array( 'csv' => __( 'Export CSV', 'customgeoblock' ), 'json' => __( 'Export JSON', 'customgeoblock' ) ) as $fmt => $label ) {
			Form::open( 'logs_export', array( 'format' => $fmt ) );
			foreach ( array_diff_key( $f, array( 'page' => 1, 'per_page' => 1 ) ) as $k => $v ) {
				echo '<input type="hidden" name="f[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '">';
			}
			echo '<button class="button">' . esc_html( $label ) . '</button></form>';
		}
		self::action_button( 'logs_purge', array(), __( 'Delete all logs', 'customgeoblock' ), 'button button-link-delete', __( 'Delete all visitor logs?', 'customgeoblock' ) );
		self::action_button( 'logs_purge', array( 'stats' => 1 ), __( 'Delete logs and statistics', 'customgeoblock' ), 'button button-link-delete', __( 'Delete all logs and statistics?', 'customgeoblock' ) );
		echo '</p>';
		if ( Settings::get( 'stats_enabled' ) ) {
			$stats = $this->p->logger()->stats( 30 );
			echo '<h2>' . esc_html__( 'Statistics (30 days)', 'customgeoblock' ) . '</h2><div class="cgb-cards">';
			foreach ( array( 'action' => __( 'Actions', 'customgeoblock' ), 'country' => __( 'Countries', 'customgeoblock' ), 'language' => __( 'Primary languages', 'customgeoblock' ), 'rule' => __( 'Rules', 'customgeoblock' ), 'vpn' => 'VPN', 'proxy' => __( 'Proxy', 'customgeoblock' ), 'tor' => 'Tor' ) as $m => $label ) {
				echo '<div class="cgb-card"><h3>' . esc_html( $label ) . '</h3>' . $this->bars( $this->metric( $stats, $m, 10 ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div>';
		}
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Simulator (server-rendered GET form; works without JavaScript).
	 */
	public function screen_simulator() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only simulation.
		$keys = array( 'url', 'ip', 'country', 'region', 'city', 'asn', 'accept_language', 'vpn', 'proxy', 'tor', 'datacenter', 'role', 'returning', 'pref_language', 'pref_region', 'date', 'time', 'welcome_seen' );
		$in   = array();
		foreach ( $keys as $k ) {
			$in[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		}
		$run = isset( $_GET['run'] );
		// phpcs:enable
		$presets = array(
			__( 'China, Simplified Chinese', 'customgeoblock' )       => array( 'country' => 'CN', 'accept_language' => 'zh-CN,zh;q=0.9,en;q=0.6' ),
			__( 'US, Chinese browser', 'customgeoblock' )             => array( 'country' => 'US', 'accept_language' => 'zh-CN,zh;q=0.9,en-US;q=0.8' ),
			__( 'Taiwan, Traditional Chinese', 'customgeoblock' )     => array( 'country' => 'TW', 'accept_language' => 'zh-TW,zh;q=0.9' ),
			__( 'China via VPN (US exit)', 'customgeoblock' )         => array( 'country' => 'US', 'accept_language' => 'zh-CN,zh;q=0.9', 'vpn' => 'detected' ),
			__( 'Googlebot (US, English)', 'customgeoblock' )         => array( 'country' => 'US', 'accept_language' => '' ),
			__( 'Unknown location', 'customgeoblock' )                => array( 'country' => '', 'accept_language' => 'en' ),
			__( 'Tor exit', 'customgeoblock' )                        => array( 'country' => 'DE', 'tor' => 'detected', 'accept_language' => 'en' ),
			__( 'Germany, German', 'customgeoblock' )                 => array( 'country' => 'DE', 'accept_language' => 'de-DE,de;q=0.9,en;q=0.5' ),
		);
		echo '<p>' . esc_html__( 'Test how rules treat a hypothetical visitor. Nothing is logged, no cookies are set and no rules change. Detection values you enter override what the IP lookup returns.', 'customgeoblock' ) . '</p>';
		echo '<p class="cgb-presets">' . esc_html__( 'Presets:', 'customgeoblock' ) . ' ';
		foreach ( $presets as $label => $vals ) {
			echo '<a class="button button-small" href="' . esc_url( Admin::url( 'simulator', array_merge( $vals, array( 'run' => 1, 'url' => $in['url'] ? $in['url'] : home_url( '/' ) ) ) ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p><form method="get" class="cgb-sim"><input type="hidden" name="page" value="customgeoblock-simulator"><input type="hidden" name="run" value="1"><table class="form-table" role="presentation">';
		$field = static function ( $k, $label, $type = 'text', $ph = '' ) use ( $in ) {
			echo '<tr><th><label for="cgb-sim-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input type="' . esc_attr( $type ) . '" id="cgb-sim-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $in[ $k ] ) . '" class="regular-text" placeholder="' . esc_attr( $ph ) . '"></td></tr>';
		};
		$select = static function ( $k, $label, array $opts ) use ( $in ) {
			echo '<tr><th><label for="cgb-sim-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><select id="cgb-sim-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '">';
			foreach ( $opts as $v => $l ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( $in[ $k ], $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td></tr>';
		};
		$field( 'url', __( 'Requested URL', 'customgeoblock' ), 'text', home_url( '/' ) );
		$field( 'ip', __( 'IP address', 'customgeoblock' ), 'text', '203.0.113.10' );
		$select( 'country', __( 'Country', 'customgeoblock' ), array( '' => __( '— From IP lookup / unknown —', 'customgeoblock' ) ) + Form::country_options() );
		$field( 'region', __( 'Region (ISO 3166-2)', 'customgeoblock' ), 'text', 'CN-GD' );
		$field( 'city', __( 'City', 'customgeoblock' ) );
		$field( 'asn', 'ASN', 'text', 'AS4134' );
		$field( 'accept_language', 'Accept-Language', 'text', 'zh-CN,zh;q=0.9,en;q=0.8' );
		$cls = array( '' => __( '— From detection —', 'customgeoblock' ), 'detected' => __( 'detected', 'customgeoblock' ), 'suspected' => __( 'suspected', 'customgeoblock' ), 'not_detected' => __( 'not detected', 'customgeoblock' ), 'unknown' => __( 'unknown', 'customgeoblock' ) );
		foreach ( array( 'vpn' => 'VPN', 'proxy' => 'Proxy', 'tor' => 'Tor', 'datacenter' => __( 'Datacenter', 'customgeoblock' ) ) as $k => $l ) {
			$select( $k, $l, $cls );
		}
		$roles = array( '' => __( 'Logged out', 'customgeoblock' ) );
		foreach ( wp_roles()->get_names() as $rk => $rn ) {
			$roles[ $rk ] = translate_user_role( $rn );
		}
		$select( 'role', __( 'User', 'customgeoblock' ), $roles );
		$select( 'returning', __( 'Visitor', 'customgeoblock' ), array( '' => __( 'First visit', 'customgeoblock' ), '1' => __( 'Returning', 'customgeoblock' ) ) );
		$select( 'welcome_seen', __( 'Welcome page', 'customgeoblock' ), array( '' => __( 'Not seen yet', 'customgeoblock' ), '1' => __( 'Already seen', 'customgeoblock' ) ) );
		$field( 'pref_language', __( 'Language chosen by visitor', 'customgeoblock' ), 'text', 'en' );
		$field( 'pref_region', __( 'Region chosen by visitor', 'customgeoblock' ), 'text', 'US' );
		$field( 'date', __( 'Date', 'customgeoblock' ), 'date' );
		$field( 'time', __( 'Time', 'customgeoblock' ), 'time' );
		echo '</table><p><button class="button button-primary">' . esc_html__( 'Run simulation', 'customgeoblock' ) . '</button></p></form>';
		if ( ! $run ) {
			return;
		}
		$res = Simulator::run( $in );
		$d   = $res['decision'];
		$r   = $res['response'];
		echo '<div class="cgb-result" role="region" aria-label="' . esc_attr__( 'Simulation result', 'customgeoblock' ) . '"><h2>' . esc_html__( 'Result', 'customgeoblock' ) . '</h2>';
		if ( $res['protected'] ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'This URL is always excluded from CustomGeoBlock (admin, login, REST, sitemaps, robots.txt…). Real requests to it are never affected.', 'customgeoblock' ) . '</p></div>';
		}
		echo '<dl class="cgb-dl">';
		echo '<dt>' . esc_html__( 'Decision', 'customgeoblock' ) . '</dt><dd><strong>' . esc_html( $d['type'] ) . '</strong>' . ( $d['rule'] ? ' — ' . esc_html( $d['rule'] ) : '' ) . ' <small>(' . esc_html( $d['stage'] ) . ')</small></dd>';
		echo '<dt>' . esc_html__( 'Why', 'customgeoblock' ) . '</dt><dd>' . esc_html( $d['reason'] ) . '</dd>';
		echo '<dt>' . esc_html__( 'HTTP response', 'customgeoblock' ) . '</dt><dd><code>' . esc_html( (string) $r['status'] ) . '</code>' . ( $r['location'] ? ' → <code>' . esc_html( $r['location'] ) . '</code>' : '' ) . ( $r['retry_after'] ? ' <code>Retry-After: ' . esc_html( (string) $r['retry_after'] ) . '</code>' : '' ) . '</dd>';
		echo '<dt>' . esc_html__( 'Robots on this URL', 'customgeoblock' ) . '</dt><dd>' . esc_html( $r['robots'] ) . '</dd>';
		if ( $r['canonical'] ) {
			echo '<dt>' . esc_html__( 'Canonical', 'customgeoblock' ) . '</dt><dd><code>' . esc_html( $r['canonical'] ) . '</code></dd>';
		}
		echo '<dt>' . esc_html__( 'Caching', 'customgeoblock' ) . '</dt><dd>' . esc_html( $r['cache'] ) . '</dd>';
		echo '<dt>' . esc_html__( 'Sitemap (this URL)', 'customgeoblock' ) . '</dt><dd>' . esc_html( $r['sitemap'] ) . '</dd>';
		if ( $r['destination'] ) {
			$dest = $r['destination'];
			echo '<dt>' . esc_html__( 'Destination page', 'customgeoblock' ) . '</dt><dd><code>' . esc_html( $dest['url'] ) . '</code><br>' . esc_html__( 'robots:', 'customgeoblock' ) . ' ' . esc_html( $dest['robots'] ) . '; ' . esc_html__( 'sitemap:', 'customgeoblock' ) . ' ' . esc_html( $dest['sitemap'] ) . ( $dest['x_robots_tag'] ? '; X-Robots-Tag: ' . esc_html( $dest['x_robots_tag'] ) : '' ) . '</dd>';
		}
		if ( $d['notices'] ) {
			echo '<dt>' . esc_html__( 'Notices', 'customgeoblock' ) . '</dt><dd>' . esc_html( implode( ', ', wp_list_pluck( $d['notices'], 'name' ) ) ) . '</dd>';
		}
		foreach ( $r['notes'] as $n ) {
			echo '<dt>' . esc_html__( 'Note', 'customgeoblock' ) . '</dt><dd>' . esc_html( $n ) . '</dd>';
		}
		echo '</dl><h3>' . esc_html__( 'Detected visitor attributes', 'customgeoblock' ) . '</h3><table class="widefat striped"><tbody>';
		foreach ( array( 'ip', 'country', 'continent', 'subdivisions', 'city', 'asn', 'network_provider', 'languages' ) as $k ) {
			$v = isset( $res['visitor'][ $k ] ) ? $res['visitor'][ $k ] : null;
			if ( 'languages' === $k && is_array( $v ) ) {
				$v = implode(
					', ',
					array_map(
						static function ( $l ) {
							return is_object( $l ) ? $l->tag . ( isset( $l->q ) && $l->q < 1 ? ';q=' . $l->q : '' ) : ( is_array( $l ) ? $l['tag'] : (string) $l );
						},
						$v
					)
				);
			}
			$src = isset( $res['sources'][ $k ] ) ? $res['sources'][ $k ] : '';
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . esc_html( is_array( $v ) ? implode( ', ', $v ) : ( null === $v || '' === $v ? __( 'unknown', 'customgeoblock' ) : (string) $v ) ) . '</td><td><small>' . esc_html( $src ) . '</small></td></tr>';
		}
		foreach ( $res['network'] as $cat => $c ) {
			echo '<tr><th scope="row">' . esc_html( $cat ) . '</th><td>' . esc_html( $c['status'] ) . '</td><td><small>' . esc_html( isset( $c['source'] ) ? (string) $c['source'] : '' ) . '</small></td></tr>';
		}
		echo '</tbody></table><h3>' . esc_html__( 'Rule trace', 'customgeoblock' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Rule', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Action', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Result', 'customgeoblock' ) . '</th><th>' . esc_html__( 'Reason', 'customgeoblock' ) . '</th></tr></thead><tbody>';
		if ( ! $d['trace'] ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No rules were evaluated.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $d['trace'] as $t ) {
			$cls = 'matched' === $t['result'] ? 'good' : ( in_array( $t['result'], array( 'not_reached', 'disabled', 'skipped' ), true ) ? 'muted' : 'info' );
			echo '<tr><td>' . esc_html( $t['name'] ) . '</td><td>' . esc_html( $t['action'] ) . '</td><td>' . self::badge( $t['result'], $cls ) . '</td><td>' . esc_html( $t['reason'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table></div>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Import / export.
	 */
	public function screen_transfer() {
		$prev = isset( $_GET['preview'] ) ? get_transient( 'cgb_import_' . get_current_user_id() . '_preview' ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_array( $prev ) ) {
			echo '<div class="cgb-card cgb-preview"><h2>' . esc_html__( 'Import preview', 'customgeoblock' ) . '</h2><ul>';
			foreach ( $prev['summary'] as $k => $v ) {
				echo '<li><strong>' . esc_html( $k ) . '</strong>: ' . esc_html( (string) $v ) . '</li>';
			}
			echo '</ul>';
			foreach ( $prev['warnings'] as $w ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html( $w ) . '</p></div>';
			}
			Form::open( 'import', array( 'apply' => 1, 'mode' => $prev['summary']['mode'] ) );
			echo '<p><label><input type="checkbox" name="keep_enabled" value="1"> ' . esc_html__( 'Keep imported rules enabled, keep restrictions on and import blocklists (not recommended until you have reviewed them)', 'customgeoblock' ) . '</label></p>';
			Form::close( __( 'Apply import', 'customgeoblock' ) );
			echo '</div>';
		}
		echo '<div class="cgb-columns"><div><h2>' . esc_html__( 'Export', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'Versioned JSON. Credentials and environment-specific values are never exported.', 'customgeoblock' ) . '</p>';
		Form::open( 'export' );
		foreach ( array( 'rules' => __( 'Rules', 'customgeoblock' ), 'settings' => __( 'Settings & restrictions', 'customgeoblock' ), 'ip_lists' => __( 'IP allowlist & blocklist', 'customgeoblock' ), 'pages' => __( 'Custom page & SEO settings', 'customgeoblock' ) ) as $k => $l ) {
			echo '<p><label><input type="checkbox" name="parts[]" value="' . esc_attr( $k ) . '" checked> ' . esc_html( $l ) . '</label></p>';
		}
		Form::close( __( 'Download export', 'customgeoblock' ) );
		echo '</div><div><h2>' . esc_html__( 'Import', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'You will see a preview first. By default imported rules are disabled, restrictions are switched off and blocklists are skipped, so an import cannot lock anyone out. Pages are matched by path or slug.', 'customgeoblock' ) . '</p>';
		Form::open( 'import', array(), true );
		echo '<p><input type="file" name="config" accept=".json,application/json" required></p><p><label><input type="radio" name="mode" value="merge" checked> ' . esc_html__( 'Merge with current configuration', 'customgeoblock' ) . '</label><br><label><input type="radio" name="mode" value="replace"> ' . esc_html__( 'Replace current configuration', 'customgeoblock' ) . '</label></p>';
		Form::close( __( 'Preview import', 'customgeoblock' ), 'secondary' );
		echo '</div></div><h2>' . esc_html__( 'Backups', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'A backup is taken automatically before every import, restore and WP-CLI reset (last 5 kept).', 'customgeoblock' ) . '</p>';
		echo '<table class="widefat striped"><tbody>';
		$backups = ConfigTransfer::backups();
		if ( ! $backups ) {
			echo '<tr><td>' . esc_html__( 'No backups yet.', 'customgeoblock' ) . '</td></tr>';
		}
		foreach ( $backups as $b ) {
			/* translators: %d: rules */
			echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $b['time'] ) ) . '</td><td>' . esc_html( $b['label'] ) . '</td><td>' . esc_html( sprintf( _n( '%d rule', '%d rules', $b['rules'], 'customgeoblock' ), $b['rules'] ) ) . '</td><td>';
			self::action_button( 'backup_restore', array( 'backup' => $b['id'] ), __( 'Restore', 'customgeoblock' ), 'button button-small', __( 'Replace the current configuration with this backup?', 'customgeoblock' ) );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Settings.
	 */
	public function screen_settings() {
		$roles = array();
		foreach ( wp_roles()->get_names() as $k => $n ) {
			$roles[ $k ] = translate_user_role( $n );
		}
		Form::open( 'save_settings' );
		echo '<h2>' . esc_html__( 'General', 'customgeoblock' ) . '</h2><table class="form-table" role="presentation">';
		Form::multiselect( 'bypass_roles', __( 'Roles that bypass restrictions', 'customgeoblock' ), $roles, __( 'Logged-in users with these roles are never blocked or shown maintenance pages. Content rules (redirects, pages, notices) still apply so you can preview them.', 'customgeoblock' ) );
		Form::checkbox( 'preferences_override', __( 'Visitor choices override detection', 'customgeoblock' ), __( 'When a visitor picks a language or region with the selector (or chooses "original site"), content rules marked "respect visitor choice" follow that choice.', 'customgeoblock' ) );
		Form::input( 'cookie_days', __( 'Remember visitor choice (days)', 'customgeoblock' ), '', 'number' );
		Form::checkbox( 'welcome_continue_bar', __( 'Return bar after welcome redirect', 'customgeoblock' ), __( 'Shows a "Continue to the page you requested" bar on the welcome page.', 'customgeoblock' ) );
		Form::checkbox( 'protect_woocommerce', __( 'Protect WooCommerce checkout', 'customgeoblock' ), __( 'Cart, checkout, account and payment callbacks are never redirected or replaced.', 'customgeoblock' ) );
		Form::lines( 'protected_paths', __( 'Additional protected paths', 'customgeoblock' ), __( 'Paths never touched by rules, one per line (prefix match).', 'customgeoblock' ) );
		Form::lines( 'redirect_allowed_hosts', __( 'Allowed external redirect hosts', 'customgeoblock' ), __( 'Rules can redirect only to this site or to these hosts.', 'customgeoblock' ) );
		Form::heading( __( 'Visitor IP address', 'customgeoblock' ), 'ip' );
		Form::checkbox( 'trust_cloudflare', __( 'Behind Cloudflare', 'customgeoblock' ), __( 'Trust CF-Connecting-IP and CF-IPCountry from Cloudflare’s published IP ranges only.', 'customgeoblock' ) );
		Form::lines( 'trusted_proxies', __( 'Trusted proxies', 'customgeoblock' ), __( 'Forwarding headers are only read when the connection comes from one of these addresses or ranges.', 'customgeoblock' ) );
		Form::select( 'forward_header', __( 'Forwarding header', 'customgeoblock' ), array( 'x-forwarded-for' => 'X-Forwarded-For', 'x-real-ip' => 'X-Real-IP', 'forwarded' => 'Forwarded (RFC 7239)' ) );
		Form::heading( __( 'Caching', 'customgeoblock' ), 'cache' );
		Form::select( 'cache_mode', __( 'Cache isolation', 'customgeoblock' ), array( 'auto' => __( 'Automatic: no-store only for visitor-dependent responses', 'customgeoblock' ), 'all' => __( 'Strict: no-store on every front-end page while rules are active', 'customgeoblock' ), 'off' => __( 'Off: I handle cache variation myself', 'customgeoblock' ) ), __( 'Full-page caches that answer before WordPress runs (Cloudflare APO / cache-everything, Varnish, Nginx FastCGI cache, some host caches) need bypass rules; see docs/caching.md.', 'customgeoblock' ) );
		Form::checkbox( 'cloudflare_apo_bypass', __( 'Cloudflare APO bypass header', 'customgeoblock' ), __( 'Sends cf-edge-cache: no-cache on visitor-dependent responses.', 'customgeoblock' ) );
		Form::heading( __( 'Logging & privacy', 'customgeoblock' ), 'logging' );
		Form::checkbox( 'stats_enabled', __( 'Aggregate statistics', 'customgeoblock' ), __( 'Daily counters only, no personal data.', 'customgeoblock' ) );
		Form::checkbox( 'log_enabled', __( 'Visitor log', 'customgeoblock' ) );
		Form::checkbox( 'log_all_requests', __( 'Log requests without a matching rule', 'customgeoblock' ), __( 'Greatly increases database writes. Use briefly for troubleshooting.', 'customgeoblock' ) );
		Form::select( 'log_ip', __( 'IP addresses in logs', 'customgeoblock' ), array( 'none' => __( 'Do not store', 'customgeoblock' ), 'anonymized' => __( 'Anonymised (/24, /48)', 'customgeoblock' ), 'full' => __( 'Full address', 'customgeoblock' ) ) );
		Form::input( 'log_retention_days', __( 'Keep logs (days)', 'customgeoblock' ), '', 'number' );
		Form::input( 'log_max_rows', __( 'Maximum log rows', 'customgeoblock' ), '', 'number' );
		Form::heading( __( 'Uninstall', 'customgeoblock' ) );
		Form::checkbox( 'uninstall_delete_data', __( 'Delete all data on uninstall', 'customgeoblock' ), __( 'Rules, settings, logs, tables, databases and page meta are removed when the plugin is deleted. Pages themselves are kept.', 'customgeoblock' ) );
		echo '</table>';
		Form::close( __( 'Save settings', 'customgeoblock' ) );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * System information.
	 */
	public function screen_system() {
		$r = Diagnostics::report( false );
		echo '<div class="cgb-columns"><div><h2>' . esc_html__( 'Emergency switch', 'customgeoblock' ) . '</h2>';
		if ( get_option( Settings::EMERGENCY ) ) {
			echo '<p>' . self::badge( __( 'Enforcement disabled', 'customgeoblock' ), 'bad' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			self::action_button( 'emergency', array( 'state' => 'off' ), __( 'Re-enable enforcement', 'customgeoblock' ), 'button button-primary' );
		} else {
			echo '<p>' . esc_html__( 'Stops all blocking, redirects, pages and notices immediately, without changing rules.', 'customgeoblock' ) . '</p>';
			self::action_button( 'emergency', array( 'state' => 'on' ), __( 'Disable all enforcement', 'customgeoblock' ), 'button button-secondary', __( 'Disable all CustomGeoBlock enforcement?', 'customgeoblock' ) );
		}
		echo '<p class="description">' . esc_html__( 'Locked out of the front end or need a fallback? Add define( \'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT\', true ); to wp-config.php, or run: wp customgeoblock emergency-disable', 'customgeoblock' ) . '</p></div>';
		echo '<div><h2>' . esc_html__( 'Diagnostics report', 'customgeoblock' ) . '</h2><p>' . esc_html__( 'A JSON report for support. IP addresses are anonymised and credentials, URLs and site identifiers are removed.', 'customgeoblock' ) . '</p>';
		self::action_button( 'report', array(), __( 'Download report', 'customgeoblock' ), 'button button-primary' );
		echo '</div></div>';
		echo '<h2 id="ip">' . esc_html__( 'IP detection', 'customgeoblock' ) . '</h2><table class="widefat striped"><tbody>';
		$ipr = $r['ip_resolution'];
		foreach ( array( __( 'Resolved visitor IP', 'customgeoblock' ) => $ipr['resolved_ip'], __( 'Taken from', 'customgeoblock' ) => $ipr['source'], 'REMOTE_ADDR' => $ipr['remote_addr'], __( 'Request came via Cloudflare', 'customgeoblock' ) => $ipr['via_cloudflare'] ? __( 'yes', 'customgeoblock' ) : __( 'no', 'customgeoblock' ) ) as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td><code>' . esc_html( (string) $v ) . '</code></td></tr>';
		}
		foreach ( $ipr['headers'] as $h => $v ) {
			echo '<tr><th scope="row">' . esc_html( $h ) . '</th><td><code>' . esc_html( $v ) . '</code></td></tr>';
		}
		foreach ( $ipr['notes'] as $n ) {
			echo '<tr><th scope="row">' . esc_html__( 'Note', 'customgeoblock' ) . '</th><td>' . esc_html( $n ) . '</td></tr>';
		}
		echo '</tbody></table><h2>' . esc_html__( 'Environment', 'customgeoblock' ) . '</h2><table class="widefat striped"><tbody>';
		$rows = array(
			'CustomGeoBlock'                         => $r['plugin_version'] . ' (schema ' . $r['db_schema'] . ')',
			'WordPress'                              => $r['wordpress'] . ( $r['multisite'] ? ' multisite' : '' ),
			'PHP'                                    => $r['php'],
			__( 'Database', 'customgeoblock' )       => $r['database'],
			__( 'PHP extensions', 'customgeoblock' ) => implode(
				', ',
				array_map(
					static function ( $k, $v ) {
						return $k . ( $v ? ' ✓' : ' ✗' );
					},
					array_keys( $r['php_extensions'] ),
					$r['php_extensions']
				)
			),
			__( 'Cache layers', 'customgeoblock' )   => $r['cache_layers'] ? implode( ', ', $r['cache_layers'] ) : '—',
			__( 'SEO plugins', 'customgeoblock' )    => $r['seo_plugins'] ? implode( ', ', $r['seo_plugins'] ) : '—',
			__( 'Search engine visibility', 'customgeoblock' ) => $r['blog_public'] ? __( 'allowed', 'customgeoblock' ) : __( 'discouraged', 'customgeoblock' ),
			__( 'Data directory', 'customgeoblock' ) => str_replace( ABSPATH, '', $this->p->databases()->dir() ) . ( $r['data_dir_public'] ? ' ⚠ ' . __( 'may be web-accessible', 'customgeoblock' ) : '' ),
			__( 'IP list entries', 'customgeoblock' ) => wp_json_encode( $r['ip_lists'] ),
			__( 'Rules', 'customgeoblock' )          => $r['rules']['enabled'] . ' / ' . $r['rules']['total'],
			__( 'Next database update', 'customgeoblock' ) => $r['cron']['updates'] ? wp_date( 'Y-m-d H:i', $r['cron']['updates'] ) : '—',
			__( 'Next log cleanup', 'customgeoblock' ) => $r['cron']['cleanup'] ? wp_date( 'Y-m-d H:i', $r['cron']['cleanup'] ) : '—',
		);
		foreach ( $r['credentials'] as $k => $v ) {
			$rows[ $k ] = $v;
		}
		foreach ( $rows as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . esc_html( (string) $v ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Help.
	 */
	public function screen_help() {
		$sections = array(
			__( 'Getting started', 'customgeoblock' ) => array(
				__( '1. Set up detection (Detection Providers): Cloudflare country header, or a free MaxMind GeoLite2 / IP2Location LITE database.', 'customgeoblock' ),
				__( '2. Create the destination page (Custom Pages → template), edit and publish it.', 'customgeoblock' ),
				__( '3. Add a rule, or start from the example library. Examples are added disabled.', 'customgeoblock' ),
				__( '4. Test with the Rule Simulator, then enable the rule.', 'customgeoblock' ),
			),
			__( 'Chinese visitors', 'customgeoblock' ) => array(
				__( 'Use "Country is CN OR browser language matches zh-Hans / zh". Many visitors from China use VPNs, so the language condition catches them even when the country is elsewhere.', 'customgeoblock' ),
				__( 'zh-CN, zh-SG and zh-Hans are Simplified; zh-TW, zh-HK, zh-MO and zh-Hant are Traditional. Smart matching treats zh-CN as zh-Hans-CN.', 'customgeoblock' ),
				__( 'Redirect with 302 (temporary) to /zh-cn/, and set /zh-cn/ to noindex, follow and exclude it from sitemaps if it should not appear in search. Your homepage stays indexable.', 'customgeoblock' ),
				__( 'Visitors can switch back with the language selector ([customgeoblock_selector] or the block), which disables the redirect for them.', 'customgeoblock' ),
			),
			__( 'Recovery', 'customgeoblock' ) => array(
				__( 'wp-admin and wp-login.php are never blocked, so you can always log in and disable a rule.', 'customgeoblock' ),
				__( 'wp-config.php: define( \'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT\', true );', 'customgeoblock' ),
				__( 'WP-CLI: wp customgeoblock emergency-disable, wp customgeoblock disable --all, wp customgeoblock reset-access', 'customgeoblock' ),
				__( 'Last resort: rename wp-content/plugins/customgeoblock via SFTP.', 'customgeoblock' ),
			),
			__( 'wp-config.php constants', 'customgeoblock' ) => array(
				'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT',
				'CUSTOMGEOBLOCK_MAXMIND_LICENSE_KEY',
				'CUSTOMGEOBLOCK_IP2LOCATION_TOKEN',
				'CUSTOMGEOBLOCK_HTTP_PROVIDER_KEY',
				'CUSTOMGEOBLOCK_DATA_DIR',
			),
			__( 'Limitations', 'customgeoblock' ) => array(
				__( 'Geolocation databases are approximate, especially below country level.', 'customgeoblock' ),
				__( 'VPN detection is never complete; treat it as a signal, not proof.', 'customgeoblock' ),
				__( 'Caches that answer before WordPress runs must be configured to bypass or vary; the plugin cannot control them.', 'customgeoblock' ),
				__( 'Rules decide per request in PHP; static files served directly by the web server are not affected.', 'customgeoblock' ),
			),
		);
		foreach ( $sections as $title => $items ) {
			echo '<h2>' . esc_html( $title ) . '</h2><ul class="ul-disc">';
			foreach ( $items as $i ) {
				echo '<li>' . ( 0 === strpos( $i, 'CUSTOMGEOBLOCK_' ) ? '<code>' . esc_html( $i ) . '</code>' : esc_html( $i ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p>' . esc_html__( 'Full documentation is in the docs folder of the plugin repository: getting started, rules, SEO, caching, providers, privacy, REST API, WP-CLI, troubleshooting.', 'customgeoblock' ) . ' <a href="https://github.com/maxhayim/wp-customgeoblock" target="_blank" rel="noopener">github.com/maxhayim/wp-customgeoblock</a></p>';
	}
}
