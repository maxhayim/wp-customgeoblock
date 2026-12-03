<?php
/**
 * Test-only helper for the e2e suite. Mounted as a mu-plugin in WordPress
 * Playground; never part of the plugin package.
 *
 * GET /?cgb_e2e=log            → debug.log contents
 * GET /?cgb_e2e=clearlog       → truncate debug.log
 * GET /?cgb_e2e=probe          → write a known notice (proves logging works)
 * POST /?cgb_e2e=scenario&name=… → configure a scenario (see run.mjs)
 */
if ( empty( $_GET['cgb_e2e'] ) ) {
	return;
}
add_action(
	'init',
	static function () {
		$op  = sanitize_key( $_GET['cgb_e2e'] );
		$log = WP_CONTENT_DIR . '/debug.log';
		header( 'Content-Type: text/plain; charset=utf-8' );
		if ( 'log' === $op ) {
			echo file_exists( $log ) ? file_get_contents( $log ) : '';
			exit;
		}
		if ( 'probe' === $op ) {
			trigger_error( 'customgeoblock e2e logging probe', E_USER_NOTICE ); // phpcs:ignore
			exit( 'ok' );
		}
		if ( 'clearlog' === $op ) {
			@file_put_contents( $log, '' );
			exit( 'ok' );
		}
		if ( 'scenario' === $op ) {
			$file = __DIR__ . '/scenarios.php';
			$all  = require $file;
			$name = sanitize_key( $_GET['name'] );
			if ( ! isset( $all[ $name ] ) ) {
				status_header( 404 );
				exit( 'unknown scenario' );
			}
			echo wp_json_encode( call_user_func( $all[ $name ] ) );
			exit;
		}
	},
	0
);
