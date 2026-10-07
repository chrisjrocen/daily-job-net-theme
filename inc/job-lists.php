<?php
/**
 * Server-rendered job lists: a real /jobs/ archive, open jobs only, featured first, 18 per page.
 *
 * JobBoardWP registers "jb-expired" as a public status, so without this every archive
 * would list closed jobs too.
 */
const DJN_JOBS_PER_PAGE = 18;

add_filter( 'register_post_type_args', function ( $args, $post_type ) {
	if ( 'jb-job' === $post_type ) {
		$args['has_archive'] = 'jobs';
	}
	return $args;
}, 20, 2 );

function djn_is_job_list( $query = null ) {
	$query = $query ?: $GLOBALS['wp_query'];
	return $query->is_post_type_archive( 'jb-job' )
		|| $query->is_tax( [ 'jb-job-category', 'jb-job-type' ] )
		|| ( $query->is_search() && 'jb-job' === $query->get( 'post_type' ) );
}

add_action( 'pre_get_posts', function ( $query ) {
	if ( is_admin() || ! $query->is_main_query() || ! djn_is_job_list( $query ) ) {
		return;
	}
	foreach ( djn_open_jobs_query_args( [ 'meta_query' => (array) $query->get( 'meta_query' ) ] ) as $key => $value ) {
		$query->set( $key, $value );
	}
} );

// Blocksy sets posts_per_page on parse_tax_query (after pre_get_posts) from its Customizer value;
// job search uses Blocksy's "search" value, so pin every job list to the same page size here.
add_action( 'parse_tax_query', function ( $query ) {
	if ( ! is_admin() && $query->is_main_query() && djn_is_job_list( $query ) ) {
		$query->set( 'posts_per_page', DJN_JOBS_PER_PAGE );
	}
}, 20 );

// Query Loop blocks that do not inherit the main query (home page, similar jobs).
add_filter( 'query_loop_block_query_vars', function ( $vars ) {
	if ( 'jb-job' === ( $vars['post_type'] ?? '' ) ) {
		$vars = djn_open_jobs_query_args( $vars );
	}
	return $vars;
} );

// A general site search never returns closed jobs.
add_action( 'pre_get_posts', function ( $query ) {
	if ( ! is_admin() && $query->is_main_query() && $query->is_search() && ! $query->get( 'post_status' ) ) {
		$query->set( 'post_status', 'publish' );
	}
}, 5 );

/** Heading for a job list: "{Category} jobs in Uganda", "{Type} jobs in Uganda", "Jobs in Uganda". */
function djn_job_list_title() {
	if ( is_search() ) {
		return sprintf( 'Jobs matching “%s”', get_search_query() );
	}
	if ( is_tax( [ 'jb-job-category', 'jb-job-type' ] ) ) {
		return html_entity_decode( single_term_title( '', false ) ) . ' jobs in Uganda';
	}
	return 'Jobs in Uganda';
}

// JobBoardWP builds category and type addresses from the slug of its "Jobs page". That page is no
// longer used (the archive is), so the addresses are pinned here and can never drift.
add_filter( 'register_taxonomy_args', function ( $args, $taxonomy ) {
	$slugs = [ 'jb-job-category' => 'jobs/job-category', 'jb-job-type' => 'jobs/job-type' ];
	if ( isset( $slugs[ $taxonomy ] ) ) {
		$args['rewrite'] = array_merge( (array) ( $args['rewrite'] ?? [] ), [ 'slug' => $slugs[ $taxonomy ], 'with_front' => false ] );
	}
	return $args;
}, 20, 2 );
