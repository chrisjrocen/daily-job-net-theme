<?php
/**
 * Read-only helpers for JobBoardWP jobs, shared by the card, lists, single job and alerts.
 */

/** The 20 job categories as terms, most open jobs first. */
function djn_job_categories( $args = [] ) {
	return get_terms( wp_parse_args( $args, [ 'taxonomy' => 'jb-job-category', 'hide_empty' => false, 'orderby' => 'count', 'order' => 'DESC' ] ) );
}

/** A job is closed when it has expired or the team ticked Filled. */
function djn_job_is_closed( $post_id ) {
	return 'jb-expired' === get_post_status( $post_id ) || '1' === (string) get_post_meta( $post_id, 'jb-is-filled', true );
}

/** Deadline as a Unix timestamp (end of that day, site timezone), or 0 when the job has none. */
function djn_job_deadline( $post_id ) {
	$raw = get_post_meta( $post_id, 'jb-expiry-date', true );
	if ( ! $raw ) {
		return 0;
	}
	$date = date_create( $raw . ' 23:59:59', wp_timezone() );
	return $date ? $date->getTimestamp() : 0;
}

/** Whole days left until the deadline; 0 means it closes today, negative means it has passed. */
function djn_job_days_left( $post_id ) {
	$deadline = djn_job_deadline( $post_id );
	return $deadline ? (int) floor( ( $deadline - time() ) / DAY_IN_SECONDS ) : null;
}

function djn_job_company( $post_id ) {
	return trim( (string) get_post_meta( $post_id, 'jb-company-name', true ) );
}

function djn_job_location( $post_id ) {
	$location = trim( (string) get_post_meta( $post_id, 'jb-location', true ) );
	if ( '1' === (string) get_post_meta( $post_id, 'jb-location-type', true ) ) {
		return $location ? 'Remote · ' . $location : 'Remote';
	}
	return $location;
}

function djn_job_term( $post_id, $taxonomy ) {
	$terms = get_the_terms( $post_id, $taxonomy );
	return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
}

/** Company logo (the job's featured image) or the site-wide default. Alt text is the company name. */
function djn_job_logo( $post_id, $size = 48 ) {
	$alt = djn_job_company( $post_id );
	if ( has_post_thumbnail( $post_id ) ) {
		$html = get_the_post_thumbnail( $post_id, [ $size * 2, $size * 2 ], [ 'class' => 'djn-logo', 'alt' => $alt, 'width' => $size, 'height' => $size, 'loading' => 'lazy', 'sizes' => $size . 'px' ] );
		if ( $html ) {
			return $html; // empty when the image file was deleted: fall through to the default logo
		}
	}
	return sprintf( '<img class="djn-logo djn-logo--default" src="%s" alt="%s" width="%d" height="%d" loading="lazy">', esc_url( get_stylesheet_directory_uri() . '/assets/default-logo.svg' ), esc_attr( $alt ), $size, $size );
}

/** Query arguments every list of open jobs shares: published, not filled, featured first, newest first. */
function djn_open_jobs_query_args( $args = [] ) {
	$meta = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : [];
	$meta['djn_not_filled'] = [
		'relation' => 'OR',
		[ 'key' => 'jb-is-filled', 'compare' => 'NOT EXISTS' ],
		[ 'key' => 'jb-is-filled', 'value' => '1', 'compare' => '!=' ],
	];
	$meta['djn_featured'] = [
		'relation'          => 'OR',
		'djn_featured_flag' => [ 'key' => 'jb-is-featured', 'compare' => 'EXISTS' ],
		[ 'key' => 'jb-is-featured', 'compare' => 'NOT EXISTS' ],
	];
	return array_merge( $args, [
		'post_type'   => 'jb-job',
		'post_status' => 'publish',
		'meta_query'  => $meta,
		'orderby'     => [ 'djn_featured_flag' => 'DESC', 'date' => 'DESC' ],
	] );
}

// WordPress gives closed jobs a "?post_type=jb-job&p=123" link because "jb-expired" is not a
// built-in published status. They are served at /job/<slug>/, so links and canonicals say so.
add_filter( 'post_type_link', function ( $link, $post ) {
	if ( 'jb-job' === $post->post_type && 'jb-expired' === $post->post_status && $post->post_name && false !== strpos( $link, '?' ) ) {
		return home_url( user_trailingslashit( 'job/' . $post->post_name ) );
	}
	return $link;
}, 10, 2 );
