<?php
/**
 * Employer "Post a job" form: JobBoardWP already insists on a company name and (for on-site jobs)
 * a location. A company logo and an application deadline are required here as well.
 */
add_action( 'jb-job-submission-validation', function ( $form ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- JobBoardWP has verified the nonce before this hook.
	if ( empty( $_POST['company_logo'] ) ) {
		$form->add_error( 'company_logo', 'Please add the company logo (square, at least 200×200).' );
	}
	$expiry = isset( $_POST['job_expire'] ) ? sanitize_text_field( wp_unslash( $_POST['job_expire'] ) ) : '';
	if ( ! $expiry ) {
		$form->add_error( 'job_expire', 'Please give the application deadline.' );
	} elseif ( strtotime( $expiry ) && strtotime( $expiry ) < strtotime( 'today' ) ) {
		$form->add_error( 'job_expire', 'The deadline has already passed.' );
	}
	// phpcs:enable
} );
