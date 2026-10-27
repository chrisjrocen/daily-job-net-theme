<?php
/**
 * Small blocks for job list pages: the H1 and the category chips.
 */
function djn_render_category_chips( $attributes = [] ) {
	$limit   = (int) ( $attributes['limit'] ?? 0 );
	$current = is_tax( 'jb-job-category' ) ? get_queried_object_id() : 0;
	$terms   = djn_job_categories( $limit ? [ 'number' => $limit, 'hide_empty' => true ] : [] );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$out = '<nav class="djn-catchips" aria-label="Job categories"><ul>';
	if ( ! $limit ) {
		$out .= sprintf( '<li><a href="%s"%s>All jobs</a></li>', esc_url( get_post_type_archive_link( 'jb-job' ) ), is_post_type_archive( 'jb-job' ) ? ' aria-current="page"' : '' );
	}
	foreach ( $terms as $term ) {
		$out .= sprintf( '<li><a href="%s"%s>%s</a></li>', esc_url( get_term_link( $term ) ), $term->term_id === $current ? ' aria-current="page"' : '', esc_html( html_entity_decode( $term->name ) ) );
	}
	return $out . '</ul></nav>';
}

/** Shown when a job list has nothing open: says so, offers other categories, then the latest jobs for a failed search. */
function djn_render_empty_state() {
	if ( is_search() ) {
		$title = 'No jobs match your search';
		$text  = 'Try a shorter word, or browse a category.';
	} else {
		$name  = is_tax() ? html_entity_decode( single_term_title( '', false ) ) . ' ' : '';
		$title = sprintf( 'No open %sjobs right now', $name );
		$text  = 'New jobs are added every day. Have a look at these categories, or get alerts so you hear first.';
	}
	$out = '<div class="djn-empty"><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $text ) . '</p>' . djn_render_category_chips( [ 'limit' => is_search() ? 8 : 4 ] ) . '</div>';
	if ( is_search() ) {
		$latest = get_posts( djn_open_jobs_query_args( [ 'numberposts' => 6, 'fields' => 'ids', 'suppress_filters' => false ] ) );
		if ( $latest ) {
			$out .= '<h2 class="djn-section-title">Latest jobs</h2><ul class="djn-job-list">';
			foreach ( $latest as $id ) {
				$out .= '<li>' . djn_render_job_card( $id ) . '</li>';
			}
			$out .= '</ul>';
		}
	}
	return $out;
}

/**
 * "Recently closed {Category} jobs" under a category's open jobs. Fills thin categories and links to
 * closed job pages that are still indexable (they keep ranking for "{category} jobs in Uganda").
 */
function djn_render_recently_closed( $limit = 8 ) {
	static $done = false;
	if ( $done || ! is_tax( 'jb-job-category' ) || is_paged() ) {
		return '';
	}
	$done = true;
	$term = get_queried_object();
	$ids  = get_posts( [
		'post_type' => 'jb-job', 'post_status' => 'jb-expired', 'numberposts' => $limit * 2, 'fields' => 'ids',
		'orderby'   => 'date', 'order' => 'DESC', 'suppress_filters' => false,
		'tax_query' => [ [ 'taxonomy' => 'jb-job-category', 'terms' => $term->term_id ] ],
	] );
	$ids = array_slice( array_values( array_filter( $ids, function ( $id ) {
		return ! function_exists( 'djn_job_is_long_closed' ) || ! djn_job_is_long_closed( $id );
	} ) ), 0, $limit );
	if ( ! $ids ) {
		return '';
	}
	$out = '<section class="djn-recent-closed"><h2 class="djn-section-title">' . esc_html( 'Recently closed ' . html_entity_decode( $term->name ) . ' jobs' ) . '</h2>'
		. '<p class="djn-recent-closed__note">These have closed, but show who is hiring in this field. Get alerts so you see the next one first.</p><ul class="djn-job-list">';
	foreach ( $ids as $id ) {
		$out .= '<li>' . djn_render_job_card( $id ) . '</li>';
	}
	return $out . '</ul></section>';
}

// Category pages: after the open-jobs list, or after the "nothing open" message.
add_filter( 'render_block_core/post-template', function ( $html, $block ) {
	if ( false === strpos( $block['attrs']['className'] ?? '', 'djn-job-list' ) || ! is_main_query() ) {
		return $html;
	}
	return $html . djn_render_recently_closed();
}, 20, 2 );
add_filter( 'render_block_djn/empty-state', function ( $html ) {
	return $html . djn_render_recently_closed();
} );

add_action( 'init', function () {
	register_block_type( 'djn/empty-state', [
		'api_version'     => 3,
		'title'           => 'DJN – Job list empty state',
		'category'        => 'theme',
		'render_callback' => 'djn_render_empty_state',
	] );
	register_block_type( 'djn/list-heading', [
		'api_version'     => 3,
		'title'           => 'DJN – Job list heading',
		'category'        => 'theme',
		'render_callback' => function () {
			return '<h1 class="djn-list-heading">' . esc_html( djn_job_list_title() ) . '</h1>';
		},
	] );
	register_block_type( 'djn/category-chips', [
		'api_version'     => 3,
		'title'           => 'DJN – Category chips',
		'category'        => 'theme',
		'attributes'      => [ 'limit' => [ 'type' => 'number', 'default' => 0 ] ],
		'render_callback' => 'djn_render_category_chips',
	] );
} );
