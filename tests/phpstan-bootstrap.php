<?php
define( 'CUSTOMGEOBLOCK_VERSION', '0.1.0' );
define( 'CUSTOMGEOBLOCK_DB_VERSION', 1 );
define( 'CUSTOMGEOBLOCK_FILE', __DIR__ . '/../customgeoblock.php' );
define( 'CUSTOMGEOBLOCK_DIR', __DIR__ . '/../' );
define( 'CUSTOMGEOBLOCK_URL', 'https://example.org/wp-content/plugins/customgeoblock/' );
define( 'CUSTOMGEOBLOCK_MIN_PHP', '7.4' );
define( 'COOKIEPATH', '/' );
// WooCommerce functions are only called behind function_exists() checks.
if ( ! function_exists( 'is_cart' ) ) {
	function is_cart() { return false; }
	function is_checkout() { return false; }
	function is_account_page() { return false; }
	function is_wc_endpoint_url() { return false; }
}
