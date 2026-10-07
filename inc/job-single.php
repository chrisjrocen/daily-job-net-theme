<?php
/**
 * Blocks for the single job page (guide section 4.4): closed banner, header card, key facts,
 * job text, apply box and similar open jobs. Assembled in the Content Block "djn-job-single".
 */

/** The job text without JobBoardWP's own wrapper, and without ad code pasted into old jobs. */
function djn_job_content( $post ) {
	if ( function_exists( 'JB' ) ) {
		$templates = JB()->frontend()->templates();
		remove_filter( 'the_content', [ $templates, 'cpt_content' ], 10 );
		remove_filter( 'the_content', [ $templates, 'before_job_content' ], 99999 );
		remove_filter( 'the_content', [ $templates, 'after_job_content' ], 99999 );
	}
	$raw = preg_replace( '#<script[^>]*>.*?</script>|<ins class="adsbygoogle"[^>]*>.*?</ins>#is', '', $post->post_content );
	return apply_filters( 'djn_job_content', apply_filters( 'the_content', $raw ), $post );
}

/** Email or URL the employer gave, plus the email subject when the advert states one. */
function djn_job_application( $post ) {
	$contact = trim( (string) get_post_meta( $post->ID, 'jb-application-contact', true ) );
	$out     = [ 'email' => '', 'url' => '', 'subject' => '' ];
	if ( is_email( $contact ) ) {
		$out['email'] = $contact;
	} elseif ( $contact && wp_http_validate_url( $contact ) ) {
		$out['url'] = $contact;
	}
	$text = wp_strip_all_tags( $post->post_content );
	if ( preg_match( '/subject(?: line)?(?: of (?:the|your) email)?\s*(?:should be|must be|as|:|-|–)\s*[“"\']?([^"”\'\n]{4,110}?)[”"\']?(?:[.\n]|$)/i', $text, $m ) ) {
		$out['subject'] = trim( $m[1] );
	}
	return $out;
}

function djn_job_salary( $post_id ) {
	$one = get_post_meta( $post_id, 'jb-salary-amount', true ); $min = get_post_meta( $post_id, 'jb-salary-min-amount', true ); $max = get_post_meta( $post_id, 'jb-salary-max-amount', true );
	if ( ! $one && ! $min && ! $max ) {
		return '';
	}
	$amount = $one ? number_format_i18n( (float) $one ) : implode( ' – ', array_map( 'number_format_i18n', array_filter( [ (float) $min, (float) $max ] ) ) );
	$period = get_post_meta( $post_id, 'jb-salary-period', true );
	return 'UGX ' . $amount . ( $period ? ' per ' . $period : '' );
}

/** "Closes in 3 days" style text. Urgency is always in the words, never colour alone. */
function djn_job_deadline_text( $post_id ) {
	$deadline = djn_job_deadline( $post_id );
	if ( ! $deadline ) {
		return [ 'Open until filled', false ];
	}
	$days = djn_job_days_left( $post_id );
	$date = wp_date( 'j F Y', $deadline );
	if ( $days < 0 ) {
		return [ 'Closed on ' . $date, false ];
	}
	$when = 0 === $days ? 'Closes today' : ( 1 === $days ? 'Closes tomorrow' : "Closes in $days days" );
	return [ $date . ' · ' . $when, $days < 3 ];
}

function djn_render_job_closed_banner() {
	$id = get_the_ID();
	if ( ! djn_job_is_closed( $id ) ) {
		return '';
	}
	$cat      = djn_job_term( $id, 'jb-job-category' );
	$deadline = djn_job_deadline( $id );
	$filled   = '1' === (string) get_post_meta( $id, 'jb-is-filled', true ) && 'jb-expired' !== get_post_status( $id );
	$text     = $filled ? 'This position has been filled.' : ( $deadline ? 'This job closed on ' . wp_date( 'j F Y', $deadline ) . '.' : 'This job is closed.' );
	$link     = $cat ? get_term_link( $cat ) : get_post_type_archive_link( 'jb-job' );
	$label    = $cat ? 'See open ' . html_entity_decode( $cat->name ) . ' jobs' : 'See open jobs';
	return sprintf( '<div class="djn-closed" role="status"><p><strong>%s</strong> It stays here for reference.</p><a class="djn-btn" href="%s">%s</a></div>', esc_html( $text ), esc_url( $link ), esc_html( $label ) );
}

function djn_render_job_header() {
	$id   = get_the_ID(); $post = get_post( $id );
	$open = ! djn_job_is_closed( $id );
	$out  = '<header class="djn-jobhead">' . djn_job_logo( $id, 64 ) . '<div class="djn-jobhead__text"><h1>' . esc_html( get_the_title( $post ) ) . '</h1>';
	if ( djn_job_company( $id ) ) {
		$out .= '<p class="djn-jobhead__company">' . esc_html( djn_job_company( $id ) ) . '</p>';
	}
	$out .= '<p class="djn-jobhead__posted">Posted <time datetime="' . esc_attr( get_post_time( 'c', false, $post ) ) . '">' . esc_html( human_time_diff( get_post_timestamp( $post ) ) ) . ' ago</time></p></div>';
	if ( $open ) {
		$out .= '<a class="djn-btn djn-btn--primary djn-jobhead__cta" href="#apply">How to apply <span aria-hidden="true">↓</span></a>';
	}
	return $out . '</header>';
}

function djn_render_job_facts() {
	$id   = get_the_ID();
	$type = djn_job_term( $id, 'jb-job-type' ); $cat = djn_job_term( $id, 'jb-job-category' );
	list( $deadline, $urgent ) = djn_job_deadline_text( $id );
	$rows = [];
	if ( djn_job_location( $id ) ) { $rows[] = [ 'Location', esc_html( djn_job_location( $id ) ) ]; }
	if ( $type ) { $rows[] = [ 'Job type', esc_html( $type->name ) ]; }
	$rows[] = [ 'Deadline', '<span class="' . ( $urgent ? 'djn-urgent' : '' ) . '">' . esc_html( $deadline ) . '</span>' ];
	if ( djn_job_salary( $id ) ) { $rows[] = [ 'Salary', esc_html( djn_job_salary( $id ) ) ]; }
	if ( $cat ) { $rows[] = [ 'Category', '<a href="' . esc_url( get_term_link( $cat ) ) . '">' . esc_html( html_entity_decode( $cat->name ) ) . '</a>' ]; }
	$out = '<dl class="djn-facts">';
	foreach ( $rows as $row ) {
		$out .= '<div><dt>' . esc_html( $row[0] ) . '</dt><dd>' . $row[1] . '</dd></div>';
	}
	return $out . '</dl>';
}

function djn_render_job_apply() {
	$id = get_the_ID(); $post = get_post( $id );
	if ( djn_job_is_closed( $id ) ) {
		return '';
	}
	$app = djn_job_application( $post );
	list( $deadline ) = djn_job_deadline_text( $id );
	$out = '<section class="djn-apply" id="apply" aria-labelledby="djn-apply-title"><h2 id="djn-apply-title">How to apply</h2>';
	if ( $app['email'] ) {
		$mailto = 'mailto:' . $app['email'] . '?subject=' . rawurlencode( $app['subject'] ?: 'Application: ' . html_entity_decode( get_the_title( $post ) ) );
		$out   .= '<p>Send your application by email' . ( $app['subject'] ? ' with the subject <strong>' . esc_html( $app['subject'] ) . '</strong>' : '' ) . '.</p>';
		$out   .= '<p><a class="djn-btn djn-btn--primary" href="' . esc_attr( $mailto ) . '">Email application</a></p><p class="djn-apply__addr">' . esc_html( $app['email'] ) . '</p>';
	} elseif ( $app['url'] ) {
		$out .= '<p>Apply on the employer’s website.</p><p><a class="djn-btn djn-btn--primary" href="' . esc_url( $app['url'] ) . '" target="_blank" rel="noopener nofollow">Apply online</a></p>';
	} else {
		$out .= '<p>Follow the application instructions in the job description above.</p>';
	}
	$out  .= '<p class="djn-apply__deadline"><strong>Deadline:</strong> ' . esc_html( $deadline ) . '</p>';
	$scam  = get_page_by_path( 'how-to-spot-job-scams-and-protect-yourself-in-your-job-search', OBJECT, 'post' );
	$out  .= '<p class="djn-apply__scam">Never pay to apply for a job or to attend an interview.' . ( $scam ? ' <a href="' . esc_url( get_permalink( $scam ) ) . '">How to spot job scams</a>' : '' ) . '</p>';
	return $out . '</section>';
}

function djn_render_similar_jobs() {
	$id  = get_the_ID(); $cat = djn_job_term( $id, 'jb-job-category' );
	$ids = get_posts( djn_open_jobs_query_args( [
		'numberposts' => 4, 'fields' => 'ids', 'post__not_in' => [ $id ], 'suppress_filters' => false,
		'tax_query'   => $cat ? [ [ 'taxonomy' => 'jb-job-category', 'terms' => $cat->term_id ] ] : [],
	] ) );
	if ( ! $ids ) {
		return '';
	}
	$title = djn_job_is_closed( $id ) ? 'Similar jobs still open' : 'Similar open jobs';
	$out   = '<section class="djn-similar"><h2 class="djn-section-title">' . esc_html( $title ) . '</h2><ul class="djn-job-list">';
	foreach ( $ids as $job ) {
		$out .= '<li>' . djn_render_job_card( $job ) . '</li>';
	}
	$out .= '</ul>';
	if ( $cat ) {
		$out .= '<p><a class="djn-more" href="' . esc_url( get_term_link( $cat ) ) . '">All ' . esc_html( html_entity_decode( $cat->name ) ) . ' jobs →</a></p>';
	}
	return $out . '</section>';
}

add_action( 'init', function () {
	$blocks = [
		'job-closed-banner' => [ 'DJN – Closed job banner', 'djn_render_job_closed_banner' ],
		'job-header'        => [ 'DJN – Job header', 'djn_render_job_header' ],
		'job-facts'         => [ 'DJN – Job key facts', 'djn_render_job_facts' ],
		'job-apply'         => [ 'DJN – How to apply box', 'djn_render_job_apply' ],
		'similar-jobs'      => [ 'DJN – Similar open jobs', 'djn_render_similar_jobs' ],
		// Shown above the text on closed jobs, below it on open ones.
		'similar-jobs-closed' => [ 'DJN – Similar jobs (closed jobs only)', function () { return djn_job_is_closed( get_the_ID() ) ? djn_render_similar_jobs() : ''; } ],
		'similar-jobs-open'   => [ 'DJN – Similar jobs (open jobs only)', function () { return djn_job_is_closed( get_the_ID() ) ? '' : djn_render_similar_jobs(); } ],
		'job-content'       => [ 'DJN – Job description', function () { return '<div class="djn-jobtext entry-content">' . djn_job_content( get_post() ) . '</div>'; } ],
	];
	foreach ( $blocks as $name => $def ) {
		register_block_type( "djn/$name", [ 'api_version' => 3, 'title' => $def[0], 'category' => 'theme', 'render_callback' => $def[1] ] );
	}
} );

// JobBoardWP blanks every title on a job page after wp_head and only restores it inside its own
// content wrapper, which this template does not use. Restore titles before the body renders.
add_action( 'wp_body_open', function () {
	if ( is_singular( 'jb-job' ) && function_exists( 'JB' ) ) {
		remove_filter( 'the_title', [ JB()->frontend()->templates(), 'clear_title' ], 10 );
	}
}, 1 );
