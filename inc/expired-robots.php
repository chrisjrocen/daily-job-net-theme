<?php
/**
 * Closed jobs stay live for visitors. They stay indexable for DJN_CLOSED_INDEX_DAYS (default 365)
 * after closing, then become "noindex, follow" and drop out of the sitemap. Closed jobs that still
 * earn search traffic can be kept indexable forever via djn_closed_always_index_slugs().
 *
 * When the mu-plugin djn-closed-jobs.php is installed it is the single source of truth
 * (djn_is_indexable_closed_job); this file falls back to the same rules without it.
 */
if ( ! defined( 'DJN_CLOSED_INDEX_DAYS' ) ) {
	define( 'DJN_CLOSED_INDEX_DAYS', 365 );
}

function djn_job_is_long_closed( $post_id ) {
	if ( ! djn_job_is_closed( $post_id ) ) {
		return false;
	}
	if ( function_exists( 'djn_is_indexable_closed_job' ) && 'jb-expired' === get_post_status( $post_id ) ) {
		return ! djn_is_indexable_closed_job( $post_id );
	}
	if ( function_exists( 'djn_closed_always_index_slugs' ) && in_array( get_post_field( 'post_name', $post_id ), djn_closed_always_index_slugs(), true ) ) {
		return false;
	}
	$closed = djn_job_deadline( $post_id ) ?: (int) get_post_modified_time( 'U', true, $post_id );
	return $closed < time() - DJN_CLOSED_INDEX_DAYS * DAY_IN_SECONDS;
}

add_filter( 'rank_math/frontend/robots', function ( $robots ) {
	if ( is_singular( 'jb-job' ) && djn_job_is_long_closed( get_queried_object_id() ) ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';
	}
	return $robots;
} );

// Sitemap: open jobs and jobs closed within the index window only.
add_filter( 'rank_math/sitemap/entry', function ( $url, $type, $object ) {
	if ( 'post' === $type && isset( $object->ID ) && 'jb-job' === get_post_type( $object->ID ) && djn_job_is_long_closed( $object->ID ) ) {
		return false;
	}
	return $url;
}, 10, 3 );
