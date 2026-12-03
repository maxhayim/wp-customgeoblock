<?php
/**
 * Applies a decision to the response.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Frontend;

use CustomGeoBlock\Plugin;
use CustomGeoBlock\Rules\Decision;
use CustomGeoBlock\Rules\Destinations;
use CustomGeoBlock\Rules\RequestInfo;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Redirects, same-URL page replacement (block / page / maintenance / welcome),
 * built-in templates and non-blocking notices.
 */
class ResponseRenderer {

	/** @var Plugin */
	private $plugin;

	/** @var array[] Notices to print in the footer. */
	private $notices = array();

	/** @var string|null Return URL shown on welcome pages. */
	private $continue_url;

	/** @var string Continue button label. */
	private $continue_label = '';

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Apply.
	 *
	 * @param Decision    $d Decision.
	 * @param RequestInfo $r Request.
	 */
	public function apply( Decision $d, RequestInfo $r ) {
		$this->maybe_continue_bar( $r );
		if ( $d->notices ) {
			$this->queue_notices( $d->notices );
		}
		$a = $d->action;
		switch ( $d->type ) {
			case 'redirect':
				$this->redirect( $a, $r );
				return;
			case 'page':
				$this->replace_with_page( (int) $a['page_id'], 200 );
				return;
			case 'block':
				$this->block( $a );
				return;
			case 'maintenance':
				$this->maintenance( $a );
				return;
			case 'welcome':
				$this->welcome( $d->rule, $a, $r );
				return;
		}
	}

	/**
	 * Redirect.
	 *
	 * @param array       $a Action.
	 * @param RequestInfo $r Request.
	 */
	private function redirect( array $a, RequestInfo $r ) {
		$dest = Destinations::for_action( $a );
		if ( ! $dest ) {
			return;
		}
		if ( ! empty( $a['preserve_query'] ) && '' !== $r->query ) {
			$query = preg_replace( '/[\r\n<>"]/', '', $r->query );
			$dest .= ( false === strpos( $dest, '?' ) ? '?' : '&' ) . $query;
		}
		$status = in_array( (int) $a['status'], array( 301, 302, 307, 308 ), true ) ? (int) $a['status'] : 302;
		wp_redirect( $dest, $status, 'CustomGeoBlock' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- host validated by Destinations.
		exit;
	}

	/**
	 * Block.
	 *
	 * @param array $a Action.
	 */
	private function block( array $a ) {
		$status = isset( $a['status'] ) && 451 === (int) $a['status'] ? 451 : 403;
		if ( ! empty( $a['page_id'] ) && $this->replace_with_page( (int) $a['page_id'], $status ) ) {
			return;
		}
		$this->template(
			'blocked',
			$status,
			array(
				'title'       => 451 === $status ? __( 'Unavailable in your region', 'customgeoblock' ) : __( 'Access restricted', 'customgeoblock' ),
				'message'     => ! empty( $a['message'] ) ? $a['message'] : __( 'This website is not available to you.', 'customgeoblock' ),
				'contact_url' => isset( $a['contact_url'] ) ? $a['contact_url'] : '',
			)
		);
	}

	/**
	 * Maintenance (HTTP 503 + Retry-After; never adds noindex to the URL).
	 *
	 * @param array $a Action.
	 */
	private function maintenance( array $a ) {
		$until = '';
		$retry = isset( $a['retry_after'] ) ? (int) $a['retry_after'] : 3600;
		if ( ! empty( $a['until'] ) ) {
			try {
				$end   = new \DateTimeImmutable( $a['until'], wp_timezone() );
				$until = $end->format( 'c' );
				$diff  = $end->getTimestamp() - time();
				if ( $diff > 0 ) {
					$retry = min( $diff, 604800 );
				}
			} catch ( \Exception $e ) {
				$until = '';
			}
		}
		if ( ! headers_sent() && $retry > 0 ) {
			header( 'Retry-After: ' . (int) $retry );
		}
		if ( ! empty( $a['page_id'] ) && $this->replace_with_page( (int) $a['page_id'], 503 ) ) {
			return;
		}
		$this->template(
			'maintenance',
			503,
			array(
				'title'     => ! empty( $a['title'] ) ? $a['title'] : __( 'Down for maintenance', 'customgeoblock' ),
				'message'   => ! empty( $a['message'] ) ? $a['message'] : __( 'We are performing scheduled maintenance. Please check back soon.', 'customgeoblock' ),
				'until'     => ! empty( $a['countdown'] ) ? $until : '',
			)
		);
	}

	/**
	 * Welcome page.
	 *
	 * @param array       $rule Rule.
	 * @param array       $a    Action.
	 * @param RequestInfo $r    Request.
	 */
	private function welcome( array $rule, array $a, RequestInfo $r ) {
		$this->mark_welcome_seen( $rule, $a );
		$here  = remove_query_arg( array( 'cgb_return' ), $r->url );
		$label = ! empty( $a['continue_label'] ) ? $a['continue_label'] : __( 'Continue to website', 'customgeoblock' );
		if ( 'redirect' === $a['mode'] ) {
			$dest = Destinations::for_action( $a );
			if ( $dest ) {
				$rel = (string) wp_parse_url( $here, PHP_URL_PATH ) . ( $r->query ? '?' . $r->query : '' );
				wp_redirect( add_query_arg( 'cgb_return', rawurlencode( $rel ), $dest ), 302, 'CustomGeoBlock' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit;
			}
			return;
		}
		if ( 'replace' === $a['mode'] ) {
			$this->continue_url   = $here;
			$this->continue_label = $label;
			$this->replace_with_page( (int) $a['page_id'], 200 );
			return;
		}
		$this->template(
			'welcome',
			200,
			array(
				'title'          => ! empty( $a['title'] ) ? $a['title'] : get_bloginfo( 'name' ),
				'message'        => isset( $a['message'] ) ? $a['message'] : '',
				'continue_url'   => $here,
				'continue_label' => $label,
				'selector'       => ! empty( $a['show_selector'] ) ? Selector::render( array( 'type' => 'both', 'return' => (string) wp_parse_url( $here, PHP_URL_PATH ) ) ) : '',
			)
		);
	}

	/**
	 * Set the per-rule "seen" cookie according to the frequency.
	 *
	 * @param array $rule Rule.
	 * @param array $a    Action.
	 */
	private function mark_welcome_seen( array $rule, array $a ) {
		switch ( isset( $a['frequency'] ) ? $a['frequency'] : 'session' ) {
			case 'once':
				$exp = time() + max( 1, (int) Settings::get( 'cookie_days', 180 ) ) * DAY_IN_SECONDS;
				break;
			case 'days':
				$exp = time() + max( 1, (int) $a['days'] ) * DAY_IN_SECONDS;
				break;
			case 'every_visit':
				$exp = time() + 30 * MINUTE_IN_SECONDS;
				break;
			default:
				$exp = 0;
		}
		RequestHandler::set_cookie( RequestHandler::welcome_cookie( $rule ), '1', $exp, true );
	}

	/**
	 * Render another page at the current URL by re-running the main query.
	 *
	 * Theme templates, blocks, shortcodes and page builders see a normal
	 * singular page. The canonical points at the original URL and the
	 * destination's robots directives are not applied (see SeoManager).
	 *
	 * @param int $page_id Page id.
	 * @param int $status  HTTP status.
	 * @return bool
	 */
	public function replace_with_page( $page_id, $status ) {
		$post = get_post( $page_id );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		global $wp_query, $wp_the_query;
		$original_url = isset( $_SERVER['REQUEST_URI'] ) ? Destinations::safe_return( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : home_url( '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$original_id  = is_singular() ? (int) get_queried_object_id() : 0;
		remove_action( 'template_redirect', 'redirect_canonical' );
		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		$args = 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array( 'p' => $post->ID, 'post_type' => $post->post_type );
		$wp_the_query->query( $args );
		$wp_query        = $wp_the_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['post'] = $wp_query->post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( $wp_query->post ) {
			setup_postdata( $wp_query->post );
		}
		status_header( $status );
		$this->plugin->seo()->enter_replacement( $original_url, $page_id, $original_id );
		/**
		 * Fires after the main query was replaced with a CustomGeoBlock page.
		 *
		 * @param int    $page_id      Page shown.
		 * @param string $original_url Requested URL.
		 * @param int    $status       HTTP status.
		 */
		do_action( 'customgeoblock_page_replaced', $page_id, $original_url, $status );
		return true;
	}

	/**
	 * Render a built-in template and stop.
	 *
	 * @param string $name   Template.
	 * @param int    $status Status.
	 * @param array  $vars   Variables.
	 */
	private function template( $name, $status, array $vars ) {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		$file = locate_template( array( 'customgeoblock/' . $name . '.php' ) );
		if ( ! $file ) {
			$file = CUSTOMGEOBLOCK_DIR . 'templates/' . $name . '.php';
		}
		/**
		 * Filter template variables.
		 *
		 * @param array  $vars Variables.
		 * @param string $name Template name.
		 */
		$cgb = apply_filters( 'customgeoblock_template_vars', $vars, $name );
		include $file;
		exit;
	}

	/**
	 * Show a "continue to website" bar on welcome pages reached by redirect.
	 *
	 * @param RequestInfo $r Request.
	 */
	private function maybe_continue_bar( RequestInfo $r ) {
		if ( ! Settings::get( 'welcome_continue_bar' ) || ! isset( $_GET['cgb_return'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$this->continue_url = Destinations::safe_return( rawurldecode( wp_unslash( $_GET['cgb_return'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		add_action( 'wp_footer', array( $this, 'print_continue_bar' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front' ) );
	}

	/**
	 * Continue URL for the current welcome page (for the shortcode).
	 *
	 * @return string|null
	 */
	public function continue_url() {
		return $this->continue_url;
	}

	/**
	 * Print the continue bar.
	 */
	public function print_continue_bar() {
		if ( ! $this->continue_url ) {
			return;
		}
		$label = $this->continue_label ? $this->continue_label : __( 'Continue to website', 'customgeoblock' );
		echo '<div class="cgb-continue-bar" role="region" aria-label="' . esc_attr__( 'Continue', 'customgeoblock' ) . '"><a class="cgb-button" href="' . esc_url( $this->continue_url ) . '">' . esc_html( $label ) . '</a></div>';
	}

	/**
	 * Queue notice rules.
	 *
	 * @param array[] $rules Rules.
	 */
	private function queue_notices( array $rules ) {
		$this->notices = $rules;
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front' ) );
		add_action( 'wp_footer', array( $this, 'print_notices' ), 20 );
	}

	/**
	 * Front-end assets (local only, no CDNs).
	 */
	public function enqueue_front() {
		wp_enqueue_style( 'customgeoblock-front', CUSTOMGEOBLOCK_URL . 'assets/css/front.css', array(), CUSTOMGEOBLOCK_VERSION );
		wp_enqueue_script( 'customgeoblock-front', CUSTOMGEOBLOCK_URL . 'assets/js/front.js', array(), CUSTOMGEOBLOCK_VERSION, true );
	}

	/**
	 * Print notices / popups.
	 */
	public function print_notices() {
		foreach ( $this->notices as $rule ) {
			$a       = $rule['action'];
			$id      = 'cgb-notice-' . sanitize_html_class( $rule['id'] );
			$modal   = 'modal' === $a['style'];
			$cookie  = RequestHandler::notice_cookie( $rule );
			$classes = 'cgb-notice cgb-notice--' . ( $modal ? 'modal' : 'banner cgb-notice--' . $a['position'] );
			echo '<div id="' . esc_attr( $id ) . '" class="' . esc_attr( $classes ) . '" data-cgb-notice data-cookie="' . esc_attr( $cookie ) . '" data-days="' . (int) $a['dismiss_days'] . '"';
			if ( $modal ) {
				echo ' role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $id ) . '-title"';
			} else {
				echo ' role="region" aria-label="' . esc_attr( $a['title'] ? $a['title'] : __( 'Notice', 'customgeoblock' ) ) . '"';
			}
			echo '><div class="cgb-notice__box">';
			if ( $a['title'] ) {
				echo '<h2 class="cgb-notice__title" id="' . esc_attr( $id ) . '-title">' . esc_html( $a['title'] ) . '</h2>';
			} elseif ( $modal ) {
				echo '<h2 class="screen-reader-text" id="' . esc_attr( $id ) . '-title">' . esc_html__( 'Notice', 'customgeoblock' ) . '</h2>';
			}
			echo '<div class="cgb-notice__body">' . wp_kses_post( wpautop( $a['message'] ) ) . '</div><div class="cgb-notice__actions">';
			if ( $a['link_url'] ) {
				$href = '/' === $a['link_url'][0] ? home_url( $a['link_url'] ) : $a['link_url'];
				echo '<a class="cgb-button" href="' . esc_url( $href ) . '">' . esc_html( $a['link_label'] ? $a['link_label'] : __( 'Go', 'customgeoblock' ) ) . '</a>';
			}
			if ( $a['dismissible'] ) {
				echo '<button type="button" class="cgb-button cgb-button--secondary" data-cgb-dismiss>' . esc_html__( 'Dismiss', 'customgeoblock' ) . '</button>';
			}
			echo '</div></div></div>';
		}
	}
}
