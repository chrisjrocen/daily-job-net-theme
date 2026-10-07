<?php
/**
 * Search-result titles and descriptions for jobs, as Rank Math variables:
 *   %djn_job_title%  "Accountant at ABC Ltd – Kampala"   (parts that are missing or repeated are left out)
 *   %djn_job_desc%   "ABC Ltd is hiring an Accountant in Kampala. Full-time. Apply by 22 October 2026."
 */
function djn_seo_job_title() {
	$id = get_queried_object_id(); $title = html_entity_decode( get_post_field( 'post_title', $id ) );
	$company = djn_job_company( $id ); $location = trim( (string) get_post_meta( $id, 'jb-location', true ) );
	if ( $company && false === stripos( $title, $company ) ) {
		$title .= ' at ' . $company;
	}
	if ( $location && false === stripos( $title, $location ) ) {
		$title .= ' – ' . $location;
	}
	return $title;
}

function djn_seo_job_desc() {
	$id = get_queried_object_id(); $title = html_entity_decode( get_post_field( 'post_title', $id ) );
	$company = djn_job_company( $id ); $location = djn_job_location( $id ); $type = djn_job_term( $id, 'jb-job-type' );
	$lead = $company && false === stripos( $title, $company ) ? "$company is hiring: $title" : $title;
	$out  = $lead . ( $location ? " in $location" : '' ) . '.';
	if ( $type ) {
		$out .= ' ' . $type->name . '.';
	}
	if ( djn_job_is_closed( $id ) ) {
		return $out . ' This job has closed; see similar open jobs on Daily Job Net.';
	}
	$deadline = djn_job_deadline( $id );
	return $out . ( $deadline ? ' Apply by ' . wp_date( 'j F Y', $deadline ) . '.' : ' Open until filled.' ) . ' See how to apply.';
}

add_action( 'rank_math/vars/register_extra_replacements', function () {
	rank_math_register_var_replacement( 'djn_job_title', [ 'name' => 'DJN job title', 'description' => 'Job title with company and location', 'variable' => 'djn_job_title', 'example' => 'Accountant at ABC Ltd – Kampala' ], 'djn_seo_job_title' );
	rank_math_register_var_replacement( 'djn_job_desc', [ 'name' => 'DJN job description', 'description' => 'One-line summary of the job', 'variable' => 'djn_job_desc', 'example' => 'ABC Ltd is hiring: Accountant in Kampala.' ], 'djn_seo_job_desc' );
} );

// Paginated job lists point their canonical at themselves (page 2 is not a copy of page 1).
add_filter( 'rank_math/frontend/canonical', function ( $canonical ) {
	if ( djn_is_job_list() && is_paged() ) {
		return get_pagenum_link( get_query_var( 'paged' ) );
	}
	return $canonical;
} );
