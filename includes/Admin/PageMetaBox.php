<?php
/**
 * "CustomGeoBlock" meta box on pages and posts: per-page SEO and custom page
 * registration. Works in the block editor (as a legacy meta box) and classic.
 *
 * @package CustomGeoBlock
 */

namespace CustomGeoBlock\Admin;

use CustomGeoBlock\Pages\CustomPages;
use CustomGeoBlock\Plugin;
use CustomGeoBlock\SEO\Directives;
use CustomGeoBlock\SEO\SeoManager;

defined( 'ABSPATH' ) || exit;

/**
 * Meta box.
 */
class PageMetaBox {

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Add box.
	 *
	 * @param string $post_type Type.
	 */
	public function add( $post_type ) {
		if ( ! current_user_can( Plugin::CAPABILITY ) || ! in_array( $post_type, array( 'page', 'post' ), true ) ) {
			return;
		}
		add_meta_box( 'customgeoblock', __( 'CustomGeoBlock: page SEO & purpose', 'customgeoblock' ), array( $this, 'render' ), $post_type, 'normal', 'low' );
	}

	/**
	 * Render.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render( $post ) {
		$s     = SeoManager::get( $post->ID );
		$page  = CustomPages::get( $post->ID );
		$front = in_array( (int) $post->ID, array_filter( array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) ), true );
		wp_nonce_field( 'cgb_meta_' . $post->ID, 'cgb_meta_nonce' );
		$sel = static function ( $name, $value, array $opts ) {
			$h = '<select name="' . esc_attr( $name ) . '">';
			foreach ( $opts as $v => $l ) {
				$h .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			return $h . '</select>';
		};
		echo '<p>' . esc_html__( 'These settings apply to this page only. The rest of your site keeps its normal indexing.', 'customgeoblock' ) . '</p>';
		if ( $front ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'This is your homepage or posts page.', 'customgeoblock' ) . '</strong> ' . esc_html__( 'noindex here would remove your main page from search results and is refused unless you confirm it below.', 'customgeoblock' ) . '</p></div>';
		}
		foreach ( SeoManager::conflicts( $post->ID ) as $c ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html( $c ) . '</p></div>';
		}
		echo '<table class="form-table cgb-meta" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Purpose', 'customgeoblock' ) . '</th><td>';
		echo $sel( 'cgb_page[purpose]', get_post_meta( $post->ID, CustomPages::META, true ) ? $page['purpose'] : '', array( '' => __( '— Not a CustomGeoBlock page —', 'customgeoblock' ) ) + CustomPages::purposes() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo ' <label>' . esc_html__( 'Language (BCP 47)', 'customgeoblock' ) . ' <input type="text" name="cgb_page[language]" value="' . esc_attr( $page['language'] ) . '" class="small-text" style="width:8em" placeholder="zh-Hans"></label>';
		echo ' <label>' . esc_html__( 'Alternate of page ID', 'customgeoblock' ) . ' <input type="number" min="0" name="cgb_page[alternate_of]" value="' . esc_attr( $page['alternate_of'] ? $page['alternate_of'] : '' ) . '" class="small-text"></label>';
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Manage indexing', 'customgeoblock' ) . '</th><td><label><input type="checkbox" name="cgb_seo[managed]" value="1"' . checked( $s['managed'], true, false ) . ' data-cgb-toggle=".cgb-seo-fields"> ' . esc_html__( 'Override robots settings for this page', 'customgeoblock' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Unticked: WordPress and your SEO plugin decide, as usual.', 'customgeoblock' ) . '</p></td></tr>';
		echo '</tbody><tbody class="cgb-seo-fields">';
		echo '<tr><th scope="row">' . esc_html__( 'Robots', 'customgeoblock' ) . '</th><td>';
		echo $sel( 'cgb_seo[index]', $s['index'], array( 'index' => 'index', 'noindex' => 'noindex' ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $sel( 'cgb_seo[follow]', $s['follow'], array( 'follow' => 'follow', 'nofollow' => 'nofollow' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		foreach ( array( 'nosnippet', 'noimageindex', 'noarchive' ) as $flag ) {
			echo ' <label><input type="checkbox" name="cgb_seo[' . esc_attr( $flag ) . ']" value="1"' . checked( $s[ $flag ], true, false ) . '> ' . esc_html( $flag ) . '</label>';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Snippet limits', 'customgeoblock' ) . '</th><td>';
		echo '<label>max-snippet <input type="number" min="-1" name="cgb_seo[max_snippet]" value="' . esc_attr( (string) $s['max_snippet'] ) . '" class="small-text"></label> ';
		echo '<label>max-image-preview ' . $sel( 'cgb_seo[max_image_preview]', $s['max_image_preview'], array( '' => '—', 'none' => 'none', 'standard' => 'standard', 'large' => 'large' ) ) . '</label> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<label>max-video-preview <input type="number" min="-1" name="cgb_seo[max_video_preview]" value="' . esc_attr( (string) $s['max_video_preview'] ) . '" class="small-text"></label>';
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Sitemaps & hreflang', 'customgeoblock' ) . '</th><td>';
		echo $sel( 'cgb_seo[sitemap]', $s['sitemap'], array( 'default' => __( 'Sitemap: automatic (excluded when noindex)', 'customgeoblock' ), 'include' => __( 'Sitemap: include', 'customgeoblock' ), 'exclude' => __( 'Sitemap: exclude', 'customgeoblock' ) ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $sel( 'cgb_seo[hreflang]', $s['hreflang'], array( 'default' => __( 'hreflang: automatic', 'customgeoblock' ), 'exclude' => __( 'hreflang: exclude', 'customgeoblock' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="cgb-canonical">' . esc_html__( 'Canonical URL', 'customgeoblock' ) . '</label></th><td><input type="url" id="cgb-canonical" name="cgb_seo[canonical]" value="' . esc_attr( $s['canonical'] ) . '" class="large-text" placeholder="' . esc_attr__( 'Default (this page’s own URL)', 'customgeoblock' ) . '"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Per search engine', 'customgeoblock' ) . '</th><td>';
		foreach ( Directives::engines() as $bot => $def ) {
			$e = isset( $s['engines'][ $bot ] ) ? $s['engines'][ $bot ] : array( 'index' => '', 'follow' => '' );
			echo '<div class="cgb-engine"><strong>' . esc_html( $def['label'] ) . '</strong> <code>' . esc_html( $bot ) . '</code> ';
			echo $sel( 'cgb_seo[engines][' . $bot . '][index]', $e['index'], array( '' => __( 'same as above', 'customgeoblock' ), 'index' => 'index', 'noindex' => 'noindex' ) ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $sel( 'cgb_seo[engines][' . $bot . '][follow]', $e['follow'], array( '' => __( 'same as above', 'customgeoblock' ), 'follow' => 'follow', 'nofollow' => 'nofollow' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div>';
		}
		echo '<p class="description">' . esc_html__( 'Each engine decides how it honours directives; Baidu does not document X-Robots-Tag support, so only the meta tag is relied on for Baidu.', 'customgeoblock' ) . '</p></td></tr>';
		if ( $front ) {
			echo '<tr><th scope="row">' . esc_html__( 'Confirm', 'customgeoblock' ) . '</th><td><label><input type="checkbox" name="cgb_confirm_front" value="1"> ' . esc_html__( 'I understand that noindex on this page can remove my site from search results.', 'customgeoblock' ) . '</label></td></tr>';
		}
		echo '</tbody></table>';
		if ( $s['managed'] ) {
			echo '<p><strong>' . esc_html__( 'Output on this page:', 'customgeoblock' ) . '</strong> <code>&lt;meta name="robots" content="' . esc_html( Directives::to_string( Directives::robots_array( $s ) ) ) . '"&gt;</code>';
			if ( Directives::is_restrictive( $s ) ) {
				echo ' + <code>X-Robots-Tag: ' . esc_html( Directives::to_string( Directives::robots_array( $s ) ) ) . '</code>';
			}
			echo '</p>';
		}
	}

	/**
	 * Save.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public function save( $post_id, $post ) {
		if ( ! isset( $_POST['cgb_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cgb_meta_nonce'] ) ), 'cgb_meta_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( Plugin::CAPABILITY ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by Directives::sanitize / CustomPages::save.
		$page = isset( $_POST['cgb_page'] ) ? (array) wp_unslash( $_POST['cgb_page'] ) : array();
		if ( ! empty( $page['purpose'] ) ) {
			CustomPages::save( $post_id, $page );
		} else {
			CustomPages::remove( $post_id );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$seo = isset( $_POST['cgb_seo'] ) ? (array) wp_unslash( $_POST['cgb_seo'] ) : array();
		$res = SeoManager::save( $post_id, $seo, ! empty( $_POST['cgb_confirm_front'] ) );
		if ( true !== $res ) {
			set_transient( 'cgb_meta_error_' . get_current_user_id(), $res, 60 );
		}
	}

	/**
	 * Show a refused-save notice (classic editor).
	 */
	public function notice() {
		$e = get_transient( 'cgb_meta_error_' . get_current_user_id() );
		if ( $e ) {
			delete_transient( 'cgb_meta_error_' . get_current_user_id() );
			foreach ( (array) $e as $msg ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $msg ) . '</p></div>';
			}
		}
	}
}
