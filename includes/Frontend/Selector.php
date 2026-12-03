<?php
/**
 * Visitor language / region selector: shortcode, block, widget, PHP function.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Frontend;

use CustomGeoBlock\Detection\LanguageTag;
use CustomGeoBlock\Geolocation\GeoResolver;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Links set the cgb_pref cookie through ?cgb_pref=… (see RequestHandler).
 */
class Selector {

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
		add_shortcode( 'customgeoblock_selector', array( $this, 'shortcode' ) );
		add_shortcode( 'customgeoblock_continue', array( $this, 'continue_shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );
	}

	/**
	 * Shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'type'          => 'language',
				'languages'     => '',
				'regions'       => '',
				'style'         => 'list',
				'show_original' => '1',
				'label'         => '',
			),
			$atts,
			'customgeoblock_selector'
		);
		wp_enqueue_style( 'customgeoblock-front', CUSTOMGEOBLOCK_URL . 'assets/css/front.css', array(), CUSTOMGEOBLOCK_VERSION );
		wp_enqueue_script( 'customgeoblock-front', CUSTOMGEOBLOCK_URL . 'assets/js/front.js', array(), CUSTOMGEOBLOCK_VERSION, true );
		return self::render( $atts );
	}

	/**
	 * [customgeoblock_continue label="…"] — continue / return button for welcome pages.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function continue_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'label' => __( 'Continue to website', 'customgeoblock' ) ), $atts, 'customgeoblock_continue' );
		$url  = $this->plugin->renderer()->continue_url();
		if ( ! $url ) {
			$url = home_url( '/' );
		}
		return '<p class="cgb-continue"><a class="cgb-button" href="' . esc_url( $url ) . '">' . esc_html( $atts['label'] ) . '</a></p>';
	}

	/**
	 * Render.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	public static function render( array $args ) {
		$args = array_merge(
			array(
				'type'          => 'language',
				'languages'     => '',
				'regions'       => '',
				'style'         => 'list',
				'show_original' => '1',
				'label'         => '',
				'return'        => '',
			),
			$args
		);
		$return = $args['return'] ? $args['return'] : ( isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/' );
		$pref   = RequestHandler::parse_pref( isset( $_COOKIE[ RequestHandler::PREF_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ RequestHandler::PREF_COOKIE ] ) ) : '' );
		$items  = array();
		$type   = in_array( $args['type'], array( 'language', 'region', 'both' ), true ) ? $args['type'] : 'language';

		if ( 'language' === $type || 'both' === $type ) {
			$langs = Settings::to_list( $args['languages'] );
			if ( ! $langs ) {
				$langs = self::default_languages();
			}
			foreach ( $langs as $l ) {
				$tag = LanguageTag::parse( $l );
				if ( $tag ) {
					$items[] = array( 'lang', $tag->tag, self::language_name( $tag->tag ), $pref['lang'] === $tag->tag, $tag->tag );
				}
			}
		}
		if ( 'region' === $type || 'both' === $type ) {
			foreach ( Settings::codes( $args['regions'], '/^[A-Z]{2}$/' ) as $cc ) {
				$items[] = array( 'region', $cc, GeoResolver::country_name( $cc ), $pref['region'] === $cc, null );
			}
		}
		if ( '1' === (string) $args['show_original'] ) {
			$items[] = array( 'original', '1', __( 'Original website', 'customgeoblock' ), $pref['original'], null );
		}
		if ( ! $items ) {
			return '';
		}
		$label = $args['label'] ? $args['label'] : ( 'region' === $type ? __( 'Choose your region', 'customgeoblock' ) : __( 'Choose your language', 'customgeoblock' ) );
		$url   = static function ( $item ) use ( $return ) {
			return add_query_arg(
				array(
					'cgb_pref'   => $item[0],
					'value'      => $item[1],
					'cgb_return' => rawurlencode( $return ),
				),
				home_url( '/' )
			);
		};
		$html = '<nav class="cgb-selector" aria-label="' . esc_attr( $label ) . '">';
		if ( 'dropdown' === $args['style'] ) {
			$id    = 'cgb-sel-' . wp_rand( 1000, 99999 );
			$html .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label> <select id="' . esc_attr( $id ) . '" data-cgb-select><option value="">—</option>';
			foreach ( $items as $item ) {
				$html .= '<option value="' . esc_url( $url( $item ) ) . '"' . selected( $item[3], true, false ) . '>' . esc_html( $item[2] ) . '</option>';
			}
			$html .= '</select><noscript>';
			foreach ( $items as $item ) {
				$html .= ' <a href="' . esc_url( $url( $item ) ) . '">' . esc_html( $item[2] ) . '</a>';
			}
			$html .= '</noscript>';
		} else {
			$html .= '<span class="screen-reader-text">' . esc_html( $label ) . '</span><ul>';
			foreach ( $items as $item ) {
				$html .= '<li><a href="' . esc_url( $url( $item ) ) . '"' . ( $item[4] ? ' hreflang="' . esc_attr( $item[4] ) . '" lang="' . esc_attr( $item[4] ) . '"' : '' ) . ( $item[3] ? ' aria-current="true"' : '' ) . '>' . esc_html( $item[2] ) . '</a></li>';
			}
			$html .= '</ul>';
		}
		$html .= '</nav>';
		return $html;
	}

	/**
	 * Languages used by enabled rules (fallback list).
	 *
	 * @return string[]
	 */
	private static function default_languages() {
		$langs = array();
		$walk  = static function ( $node ) use ( &$walk, &$langs ) {
			if ( isset( $node['type'] ) && 'condition' === $node['type'] && in_array( $node['field'], array( 'language', 'primary_language', 'pref_language' ), true ) ) {
				$langs = array_merge( $langs, (array) $node['value'] );
			}
			foreach ( isset( $node['items'] ) ? (array) $node['items'] : array() as $i ) {
				$walk( $i );
			}
		};
		foreach ( Plugin::instance()->rules()->enabled() as $r ) {
			$walk( $r['conditions'] );
		}
		$site = str_replace( '_', '-', get_locale() );
		array_unshift( $langs, $site );
		return array_values( array_unique( $langs ) );
	}

	/**
	 * Endonym where intl is available ("简体中文", "Español").
	 *
	 * @param string $tag Tag.
	 * @return string
	 */
	public static function language_name( $tag ) {
		if ( class_exists( '\Locale' ) ) {
			$n = \Locale::getDisplayName( $tag, $tag );
			if ( $n && $n !== $tag ) {
				return function_exists( 'mb_convert_case' ) ? mb_convert_case( mb_substr( $n, 0, 1 ), MB_CASE_UPPER, 'UTF-8' ) . mb_substr( $n, 1 ) : $n;
			}
		}
		$list = require CUSTOMGEOBLOCK_DIR . 'includes/Data/languages.php';
		return isset( $list[ $tag ] ) ? $list[ $tag ] : $tag;
	}

	/**
	 * Gutenberg block (server-rendered; editor script has no build step).
	 */
	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'customgeoblock-selector-editor', CUSTOMGEOBLOCK_URL . 'assets/js/block-selector.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), CUSTOMGEOBLOCK_VERSION, true );
		wp_set_script_translations( 'customgeoblock-selector-editor', 'customgeoblock', CUSTOMGEOBLOCK_DIR . 'languages' );
		register_block_type(
			CUSTOMGEOBLOCK_DIR . 'public/blocks/selector',
			array(
				'editor_script'   => 'customgeoblock-selector-editor',
				'render_callback' => array( $this, 'shortcode' ),
			)
		);
	}

	/**
	 * Classic widget.
	 */
	public function register_widget() {
		register_widget( SelectorWidget::class );
	}
}
