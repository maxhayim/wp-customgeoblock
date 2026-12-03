<?php
/**
 * Built-in access-denied page (HTTP 403 / 451). Override by copying to
 * your-theme/customgeoblock/blocked.php. Variables: $cgb.
 *
 * @package CustomGeoBlock
 */

defined( 'ABSPATH' ) || exit;
require __DIR__ . '/partials-head.php';
?>
<body class="cgb-standalone cgb-blocked">
<main class="cgb-card" role="main">
	<h1><?php echo esc_html( $cgb['title'] ); ?></h1>
	<div class="cgb-message"><?php echo wp_kses_post( wpautop( $cgb['message'] ) ); ?></div>
	<?php if ( ! empty( $cgb['contact_url'] ) ) : ?>
		<p><a class="cgb-button" href="<?php echo esc_url( $cgb['contact_url'] ); ?>"><?php esc_html_e( 'Contact us', 'customgeoblock' ); ?></a></p>
	<?php endif; ?>
</main>
</body>
</html>
