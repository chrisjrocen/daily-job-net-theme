<?php
/**
 * Front-end stylesheet for the Daily Job Net components (cards, chips, boxes, ad slots).
 */
add_action( 'wp_enqueue_scripts', function () {
	$file = get_stylesheet_directory() . '/assets/djn.css';
	wp_enqueue_style( 'djn', get_stylesheet_directory_uri() . '/assets/djn.css', [ 'parent-style' ], filemtime( $file ) );
}, 20 );
