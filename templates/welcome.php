<?php
/**
 * Built-in welcome interstitial. Override with
 * your-theme/customgeoblock/welcome.php. Variables: $cgb.
 *
 * @package CustomGeoBlock
 */

defined( 'ABSPATH' ) || exit;
require __DIR__ . '/partials-head.php';
?>
<body class="cgb-standalone cgb-welcome">
<main class="cgb-card" role="main">
	<h1><?php echo esc_html( $cgb['title'] ); ?></h1>
	<?php if ( ! empty( $cgb['message'] ) ) : ?>
		<div class="cgb-message"><?php echo wp_kses_post( wpautop( $cgb['message'] ) ); ?></div>
	<?php endif; ?>
	<?php
	if ( ! empty( $cgb['selector'] ) ) {
		echo wp_kses_post( $cgb['selector'] );
	}
	?>
	<p><a class="cgb-button" href="<?php echo esc_url( $cgb['continue_url'] ); ?>"><?php echo esc_html( $cgb['continue_label'] ); ?></a></p>
</main>
</body>
</html>
