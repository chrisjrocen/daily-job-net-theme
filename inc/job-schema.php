<?php
/**
 * JobPosting structured data for Google for Jobs. JobBoardWP builds the base; this corrects it:
 * Google's employmentType values, employer logo, a real postal address, a deadline on every
 * open job, and nothing at all for closed jobs.
 */
add_filter( 'jb-job-structured-data', function ( $data, $job ) {
	$id = $job->ID;
	if ( djn_job_is_closed( $id ) ) {
		return []; // JobBoardWP prints nothing when the data is empty
	}

	$types = [
		'full-time' => 'FULL_TIME', 'part-time' => 'PART_TIME', 'contract' => 'CONTRACTOR', 'consultancy' => 'CONTRACTOR',
		'internship-graduate' => 'INTERN', 'casual' => 'TEMPORARY', 'volunteer' => 'VOLUNTEER',
	];
	$type                   = djn_job_term( $id, 'jb-job-type' );
	$data['employmentType'] = $types[ $type ? $type->slug : '' ] ?? 'OTHER';

	$org = [ '@type' => 'Organization', 'name' => djn_job_company( $id ) ?: get_bloginfo( 'name' ) ];
	if ( has_post_thumbnail( $id ) ) {
		$org['logo'] = get_the_post_thumbnail_url( $id, 'full' );
	}
	$site = get_post_meta( $id, 'jb-company-website', true );
	if ( $site && wp_http_validate_url( $site ) ) {
		$org['sameAs'] = esc_url_raw( $site );
	}
	$data['hiringOrganization'] = $org;

	$address  = [ '@type' => 'PostalAddress', 'addressCountry' => 'UG' ];
	$locality = trim( preg_replace( '/,?\s*Uganda\.?$/i', '', (string) get_post_meta( $id, 'jb-location', true ) ), " ,\t" );
	if ( $locality && 0 !== strcasecmp( $locality, 'Uganda' ) ) {
		$address['addressLocality'] = $locality;
	}
	$data['jobLocation'] = [ '@type' => 'Place', 'address' => $address ];
	if ( '1' === (string) get_post_meta( $id, 'jb-location-type', true ) ) {
		$data['jobLocationType']                 = 'TELECOMMUTE';
		$data['applicantLocationRequirements'] = [ '@type' => 'Country', 'name' => 'Uganda' ];
	}

	// Every open job carries a deadline; jobs without one close 30 days after posting (posting rule).
	$deadline             = djn_job_deadline( $id ) ?: get_post_timestamp( $id ) + 30 * DAY_IN_SECONDS;
	$data['validThrough'] = wp_date( 'c', $deadline );
	$data['datePosted']   = get_post_time( 'c', false, $id );
	$data['directApply']  = false;

	$min = get_post_meta( $id, 'jb-salary-min-amount', true ); $max = get_post_meta( $id, 'jb-salary-max-amount', true ); $one = get_post_meta( $id, 'jb-salary-amount', true );
	if ( $one || $min || $max ) {
		$units = [ 'hour' => 'HOUR', 'day' => 'DAY', 'week' => 'WEEK', 'month' => 'MONTH', 'year' => 'YEAR' ];
		$value = [ '@type' => 'QuantitativeValue', 'unitText' => $units[ get_post_meta( $id, 'jb-salary-period', true ) ] ?? 'MONTH' ];
		if ( $one ) { $value['value'] = (float) $one; } else { if ( $min ) { $value['minValue'] = (float) $min; } if ( $max ) { $value['maxValue'] = (float) $max; } }
		$data['baseSalary'] = [ '@type' => 'MonetaryAmount', 'currency' => 'UGX', 'value' => $value ];
	}
	return $data;
}, 20, 2 );
