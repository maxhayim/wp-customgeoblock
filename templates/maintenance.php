<?php
/**
 * Built-in maintenance page (HTTP 503 with Retry-After). No robots directive
 * is added: the URL keeps its normal indexing. Override with
 * your-theme/customgeoblock/maintenance.php. Variables: $cgb.
 *
 * @package CustomGeoBlock
 */

defined( 'ABSPATH' ) || exit;
require __DIR__ . '/partials-head.php';
?>
<body class="cgb-standalone cgb-maintenance">
<main class="cgb-card" role="main">
	<h1><?php echo esc_html( $cgb['title'] ); ?></h1>
	<div class="cgb-message"><?php echo wp_kses_post( wpautop( $cgb['message'] ) ); ?></div>
	<?php if ( ! empty( $cgb['until'] ) ) : ?>
		<p class="cgb-countdown" data-cgb-until="<?php echo esc_attr( $cgb['until'] ); ?>" aria-live="polite">
			<?php
			/* translators: %s: date and time */
			printf( esc_html__( 'Expected back: %s', 'customgeoblock' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $cgb['until'] ) ) ) );
			?>
		</p>
		<?php // Standalone document rendered without wp_head(), so assets are linked directly. ?>
		<script src="<?php echo esc_url( CUSTOMGEOBLOCK_URL . 'assets/js/front.js?ver=' . CUSTOMGEOBLOCK_VERSION ); ?>"></script><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript ?>
	<?php endif; ?>
</main>
</body>
</html>
