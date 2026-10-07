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
