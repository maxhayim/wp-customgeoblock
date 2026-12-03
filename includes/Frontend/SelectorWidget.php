<?php
/**
 * Classic widget for the selector.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Language / region selector widget.
 */
class SelectorWidget extends \WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'customgeoblock_selector', __( 'CustomGeoBlock language / region selector', 'customgeoblock' ), array( 'description' => __( 'Lets visitors choose a language or region version of the site.', 'customgeoblock' ) ) );
	}

	/**
	 * Output.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! empty( $instance['title'] ) ) {
			echo $args['before_title'] . esc_html( $instance['title'] ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo Selector::render( (array) $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$i = wp_parse_args( (array) $instance, array( 'title' => '', 'type' => 'language', 'languages' => '', 'regions' => '', 'style' => 'list' ) );
		foreach ( array( 'title' => __( 'Title', 'customgeoblock' ), 'languages' => __( 'Languages (comma-separated tags, e.g. en, zh-CN)', 'customgeoblock' ), 'regions' => __( 'Regions (country codes)', 'customgeoblock' ) ) as $k => $label ) {
			printf( '<p><label for="%1$s">%2$s</label><input class="widefat" id="%1$s" name="%3$s" value="%4$s"></p>', esc_attr( $this->get_field_id( $k ) ), esc_html( $label ), esc_attr( $this->get_field_name( $k ) ), esc_attr( $i[ $k ] ) );
		}
		printf( '<p><label for="%1$s">%2$s</label> <select id="%1$s" name="%3$s">', esc_attr( $this->get_field_id( 'type' ) ), esc_html__( 'Type', 'customgeoblock' ), esc_attr( $this->get_field_name( 'type' ) ) );
		foreach ( array( 'language' => __( 'Language', 'customgeoblock' ), 'region' => __( 'Region', 'customgeoblock' ), 'both' => __( 'Both', 'customgeoblock' ) ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $i['type'], $v, false ), esc_html( $l ) );
		}
		echo '</select></p>';
		printf( '<p><label for="%1$s">%2$s</label> <select id="%1$s" name="%3$s">', esc_attr( $this->get_field_id( 'style' ) ), esc_html__( 'Style', 'customgeoblock' ), esc_attr( $this->get_field_name( 'style' ) ) );
		foreach ( array( 'list' => __( 'Links', 'customgeoblock' ), 'dropdown' => __( 'Dropdown', 'customgeoblock' ) ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $i['style'], $v, false ), esc_html( $l ) );
		}
		echo '</select></p>';
		return '';
	}

	/**
	 * Save.
	 *
	 * @param array $new_instance New.
	 * @param array $old_instance Old.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title'     => sanitize_text_field( isset( $new_instance['title'] ) ? $new_instance['title'] : '' ),
			'type'      => in_array( isset( $new_instance['type'] ) ? $new_instance['type'] : '', array( 'language', 'region', 'both' ), true ) ? $new_instance['type'] : 'language',
			'languages' => sanitize_text_field( isset( $new_instance['languages'] ) ? $new_instance['languages'] : '' ),
			'regions'   => sanitize_text_field( isset( $new_instance['regions'] ) ? $new_instance['regions'] : '' ),
			'style'     => isset( $new_instance['style'] ) && 'dropdown' === $new_instance['style'] ? 'dropdown' : 'list',
		);
	}
}
