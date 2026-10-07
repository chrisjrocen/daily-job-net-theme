<?php
/**
 * Editor choice. Classic Editor stays the default (posts and jobs), but pages,
 * Blocksy Content Blocks and synced patterns are built with blocks.
 */
add_filter( 'use_block_editor_for_post_type', function ( $use, $post_type ) {
	return in_array( $post_type, [ 'page', 'ct_content_block', 'wp_block' ], true ) ? true : $use;
}, 200, 2 );

add_filter( 'use_block_editor_for_post', function ( $use, $post ) {
	return in_array( get_post_type( $post ), [ 'page', 'ct_content_block', 'wp_block' ], true ) ? true : $use;
}, 200, 2 );

// The DJN blocks are rendered in PHP; this lists them for the editor so they can be inserted and moved.
add_action( 'enqueue_block_editor_assets', function () {
	$blocks = [];
	foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
		if ( 0 === strpos( $name, 'djn/' ) ) {
			$blocks[] = [ 'name' => $name, 'title' => $type->title, 'attributes' => $type->attributes ?: (object) [] ];
		}
	}
	wp_enqueue_script( 'djn-editor', get_stylesheet_directory_uri() . '/assets/editor.js', [ 'wp-blocks', 'wp-element', 'wp-block-editor' ], filemtime( get_stylesheet_directory() . '/assets/editor.js' ), true );
	wp_add_inline_script( 'djn-editor', 'window.djnBlocks = ' . wp_json_encode( $blocks ) . ';', 'before' );
} );
