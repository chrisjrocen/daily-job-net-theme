<?php
if (! defined('WP_DEBUG')) {
	die( 'Direct access forbidden.' );
}
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'parent-style', get_template_directory_uri() . '/style.css' );
});

// Daily Job Net: one small file per feature in inc/. Nothing else belongs in this file.
foreach ( glob( __DIR__ . '/inc/*.php' ) as $djn_file ) {
	require_once $djn_file;
}
