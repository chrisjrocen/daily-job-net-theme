<?php
/**
 * Closed jobs stay live for visitors. They stay indexable for 60 days after closing,
 * then become "noindex, follow" and drop out of the sitemap.
 */
function djn_job_is_long_closed( $post_id ) {
	if ( ! djn_job_is_closed( $post_id ) ) {
		return false;
	}
	$closed = djn_job_deadline( $post_id ) ?: (int) get_post_modified_time( 'U', true, $post_id );
	return $closed < time() - 60 * DAY_IN_SECONDS;
}

add_filter( 'rank_math/frontend/robots', function ( $robots ) {
	if ( is_singular( 'jb-job' ) && djn_job_is_long_closed( get_queried_object_id() ) ) {
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';
	}
	return $robots;
} );

// Sitemap: open jobs and jobs closed in the last 60 days only.
add_filter( 'rank_math/sitemap/entry', function ( $url, $type, $object ) {
	if ( 'post' === $type && isset( $object->ID ) && 'jb-job' === get_post_type( $object->ID ) && djn_job_is_long_closed( $object->ID ) ) {
		return false;
	}
	return $url;
}, 10, 3 );
