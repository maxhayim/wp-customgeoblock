<?php
/**
 * Small, escaped form helpers for admin screens.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Admin;

use CustomGeoBlock\Geolocation\GeoResolver;
use CustomGeoBlock\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * All values are escaped here; callers pass raw values.
 */
final class Form {

	/**
	 * Open a form posting to admin-post.php.
	 *
	 * @param string $action  Action (without cgb_ prefix).
	 * @param array  $hidden  Hidden fields.
	 * @param bool   $upload  multipart.
	 */
	public static function open( $action, array $hidden = array(), $upload = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $upload ? ' enctype="multipart/form-data"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="cgb_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'cgb_' . $action );
		foreach ( $hidden as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
	}

	/**
	 * Close form.
	 *
	 * @param string|null $button Submit label (null = none).
	 * @param string      $class  Button class.
	 */
	public static function close( $button = null, $class = 'primary' ) {
		if ( null !== $button ) {
			submit_button( $button, $class, 'submit', true );
		}
		echo '</form>';
	}

	/**
	 * Row start.
	 *
	 * @param string $label Label.
	 * @param string $for   Field id.
	 */
	private static function row( $label, $for ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label></th><td>';
	}

	/**
	 * Row end.
	 *
	 * @param string $desc Description (may contain safe HTML).
	 */
	private static function end( $desc ) {
		if ( $desc ) {
			echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Field name for a key path ("restrictions.geo.mode" → cgb[restrictions][geo][mode]).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function name( $key ) {
		$parts = explode( '.', $key );
		return 'cgb[' . implode( '][', $parts ) . ']';
	}

	/**
	 * Current value for a key path.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$parts = explode( '.', $key );
		$v     = Settings::get( array_shift( $parts ) );
		foreach ( $parts as $p ) {
			$v = is_array( $v ) && isset( $v[ $p ] ) ? $v[ $p ] : null;
		}
		return $v;
	}

	/**
	 * Id from key.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function id( $key ) {
		return 'cgb-' . str_replace( array( '.', '_' ), '-', $key );
	}

	/**
	 * Checkbox.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param mixed  $value Override value.
	 */
	public static function checkbox( $key, $label, $desc = '', $value = null ) {
		$v = null === $value ? self::value( $key ) : $value;
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><input type="hidden" name="' . esc_attr( self::name( $key ) ) . '" value="0">';
		echo '<label><input type="checkbox" id="' . esc_attr( self::id( $key ) ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="1"' . checked( (bool) $v, true, false ) . '> ' . esc_html__( 'Enabled', 'customgeoblock' ) . '</label>';
		self::end( $desc );
	}

	/**
	 * Text / number / url input.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param string $type  Input type.
	 * @param mixed  $value Override.
	 * @param array  $attrs Extra attributes.
	 */
	public static function input( $key, $label, $desc = '', $type = 'text', $value = null, array $attrs = array() ) {
		$v = null === $value ? self::value( $key ) : $value;
		self::row( $label, self::id( $key ) );
		$extra = '';
		foreach ( $attrs as $a => $av ) {
			$extra .= ' ' . esc_attr( $a ) . '="' . esc_attr( $av ) . '"';
		}
		echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( self::id( $key ) ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( is_array( $v ) ? implode( ', ', $v ) : (string) $v ) . '" class="' . ( 'number' === $type ? 'small-text' : 'regular-text' ) . '"' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is built from esc_attr() values above.
		self::end( $desc );
	}

	/**
	 * Textarea for lists (one per line).
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param mixed  $value Override.
	 */
	public static function lines( $key, $label, $desc = '', $value = null ) {
		$v = null === $value ? self::value( $key ) : $value;
		self::row( $label, self::id( $key ) );
		echo '<textarea id="' . esc_attr( self::id( $key ) ) . '" name="' . esc_attr( self::name( $key ) ) . '" rows="4" class="large-text code">' . esc_textarea( is_array( $v ) ? implode( "\n", $v ) : (string) $v ) . '</textarea>';
		self::end( $desc );
	}

	/**
	 * Select.
	 *
	 * @param string $key     Key.
	 * @param string $label   Label.
	 * @param array  $options value => label.
	 * @param string $desc    Description.
	 * @param mixed  $value   Override.
	 */
	public static function select( $key, $label, array $options, $desc = '', $value = null ) {
		$v = null === $value ? self::value( $key ) : $value;
		self::row( $label, self::id( $key ) );
		echo '<select id="' . esc_attr( self::id( $key ) ) . '" name="' . esc_attr( self::name( $key ) ) . '">';
		foreach ( $options as $ov => $ol ) {
			echo '<option value="' . esc_attr( $ov ) . '"' . selected( (string) $v, (string) $ov, false ) . '>' . esc_html( $ol ) . '</option>';
		}
		echo '</select>';
		self::end( $desc );
	}

	/**
	 * Searchable multi-select (native <select multiple>, enhanced by admin.js).
	 *
	 * @param string $key      Key.
	 * @param string $label    Label.
	 * @param array  $options  value => label.
	 * @param string $desc     Description.
	 * @param mixed  $value    Override.
	 */
	public static function multiselect( $key, $label, array $options, $desc = '', $value = null ) {
		$v = (array) ( null === $value ? self::value( $key ) : $value );
		self::row( $label, self::id( $key ) );
		echo '<select multiple data-cgb-multiselect id="' . esc_attr( self::id( $key ) ) . '" name="' . esc_attr( self::name( $key ) ) . '[]" size="8" class="cgb-multiselect">';
		foreach ( $options as $ov => $ol ) {
			echo '<option value="' . esc_attr( $ov ) . '"' . ( in_array( (string) $ov, array_map( 'strval', $v ), true ) ? ' selected' : '' ) . '>' . esc_html( $ol ) . '</option>';
		}
		echo '</select>';
		self::end( $desc );
	}

	/**
	 * Page dropdown.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $desc  Description.
	 * @param mixed  $value Override.
	 */
	public static function page( $key, $label, $desc = '', $value = null ) {
		$v = null === $value ? self::value( $key ) : $value;
		self::row( $label, self::id( $key ) );
		wp_dropdown_pages(
			array(
				'name'              => esc_attr( self::name( $key ) ),
				'id'                => esc_attr( self::id( $key ) ),
				'selected'          => (int) $v,
				'show_option_none'  => esc_html__( '— Built-in page —', 'customgeoblock' ),
				'option_none_value' => '0',
			)
		);
		self::end( $desc );
	}

	/**
	 * Countries for selectors.
	 *
	 * @return array code => "Name (CODE)"
	 */
	public static function country_options() {
		$out = array();
		foreach ( GeoResolver::countries() as $cc => $d ) {
			$out[ $cc ] = GeoResolver::country_name( $cc ) . ' (' . $cc . ')';
		}
		asort( $out );
		return $out;
	}

	/**
	 * Section heading inside a form table.
	 *
	 * @param string $title Title.
	 * @param string $id    Anchor.
	 */
	public static function heading( $title, $id = '' ) {
		echo '</table><h2' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . esc_html( $title ) . '</h2><table class="form-table" role="presentation">';
	}
}
