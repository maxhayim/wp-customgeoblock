<?php
/**
 * Shared <head> for built-in templates. Variables: $cgb (array).
 *
 * @package CustomGeoBlock
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $cgb['title'] . ' – ' . get_bloginfo( 'name' ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( CUSTOMGEOBLOCK_URL . 'assets/css/front.css?ver=' . CUSTOMGEOBLOCK_VERSION ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- standalone document without wp_head(). ?>
</head>
