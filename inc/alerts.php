<?php
/**
 * Job alerts by email.
 *
 * MailPoet is the list manager: it stores subscribers, sends the confirmation email, and provides
 * the unsubscribe and "manage subscription" pages. A subscriber's choices are MailPoet lists:
 *
 *   "DJN Daily" or "DJN Weekly"        how often
 *   "DJN Cat – <category>" (20 lists)  which categories; none ticked means all
 *
 * This file adds what MailPoet cannot do: a two-step signup box, and one digest email per person
 * containing only the jobs in that person's categories. Emails go out through wp_mail(), which
 * MailPoet routes through its own sending method (Amazon SES on live, Mailpit on staging).
 *
 * Nothing is sent unless the option "djn_alerts_enabled" is 1.
 */
const DJN_ALERTS_BATCH    = 100;
const DJN_ALERTS_MAX_JOBS = 20;

function djn_alerts_api() {
	return class_exists( '\MailPoet\API\API' ) ? \MailPoet\API\API::MP( 'v1' ) : null;
}

/** MailPoet list IDs by role: [ 'daily' => id, 'weekly' => id, 'cats' => [ category slug => id ] ]. Found by list name. */
function djn_alerts_lists() {
	static $lists = null;
	if ( null !== $lists ) {
		return $lists;
	}
	$lists = [ 'daily' => 0, 'weekly' => 0, 'cats' => [] ];
	$api   = djn_alerts_api();
	if ( ! $api ) {
		return $lists;
	}
	$names = [];
	foreach ( djn_job_categories() as $term ) {
		$names[ 'DJN Cat – ' . html_entity_decode( $term->name ) ] = $term->slug;
	}
	foreach ( $api->getLists() as $list ) {
		if ( 'DJN Daily' === $list['name'] ) {
			$lists['daily'] = (int) $list['id'];
		} elseif ( 'DJN Weekly' === $list['name'] ) {
			$lists['weekly'] = (int) $list['id'];
		} elseif ( isset( $names[ $list['name'] ] ) ) {
			$lists['cats'][ $names[ $list['name'] ] ] = (int) $list['id'];
		}
	}
	return $lists;
}

/** Short-lived proof that the browser just subscribed this address, so step 2 cannot edit someone else's choices. */
function djn_alerts_token( $email, $expires = 0 ) {
	$expires = $expires ?: time() + HOUR_IN_SECONDS;
	return $expires . '.' . hash_hmac( 'sha256', strtolower( $email ) . '|' . $expires, wp_salt( 'auth' ) );
}

function djn_alerts_token_valid( $email, $token ) {
	list( $expires ) = array_pad( explode( '.', (string) $token ), 2, '' );
	return (int) $expires > time() && hash_equals( djn_alerts_token( $email, (int) $expires ), (string) $token );
}

/* ---------------------------------------------------------------- Signup ---------------------------------------------------------------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'djn/v1', '/alerts/subscribe', [ 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'djn_alerts_rest_subscribe' ] );
	register_rest_route( 'djn/v1', '/alerts/preferences', [ 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'djn_alerts_rest_preferences' ] );
} );

function djn_alerts_respond( $request, $ok, $message, $extra = [] ) {
	if ( $request->get_param( 'redirect' ) ) { // form posted without JavaScript
		wp_safe_redirect( add_query_arg( 'alerts', $ok ? 'check-inbox' : 'error', wp_validate_redirect( $request->get_param( 'redirect' ), home_url( '/' ) ) ) . '#djn-signup' );
		exit;
	}
	return new WP_REST_Response( array_merge( [ 'ok' => $ok, 'message' => $message ], $extra ), $ok ? 200 : 400 );
}

function djn_alerts_rest_subscribe( WP_REST_Request $request ) {
	$api   = djn_alerts_api(); $lists = djn_alerts_lists();
	$email = sanitize_email( (string) $request->get_param( 'email' ) );
	$done  = 'Check your inbox and tap the link to confirm.';

	if ( $request->get_param( 'website' ) ) { // honeypot: real people leave it empty
		return djn_alerts_respond( $request, true, $done );
	}
	if ( ! $api || ! $lists['daily'] ) {
		return djn_alerts_respond( $request, false, 'Email alerts are not available right now.' );
	}
	if ( ! is_email( $email ) ) {
		return djn_alerts_respond( $request, false, 'Please enter a valid email address.' );
	}
	$key  = 'djn_alerts_ip_' . md5( $_SERVER['REMOTE_ADDR'] ?? '' );
	$hits = (int) get_transient( $key );
	if ( $hits >= 5 ) {
		return djn_alerts_respond( $request, false, 'Too many attempts. Please try again in an hour.' );
	}
	set_transient( $key, $hits + 1, HOUR_IN_SECONDS );

	$wanted = [ $lists['daily'] ];
	$cat    = sanitize_key( (string) $request->get_param( 'category' ) );
	if ( isset( $lists['cats'][ $cat ] ) ) {
		$wanted[] = $lists['cats'][ $cat ];
	}
	$is_new = true;
	try {
		$api->addSubscriber( [ 'email' => $email ], $wanted, [ 'send_confirmation_email' => true, 'schedule_welcome_email' => false, 'skip_subscriber_notification' => true ] );
	} catch ( \Exception $e ) {
		$is_new = false;
		// Already on the list: same answer either way, so nobody can test which addresses are subscribed.
		try {
			$existing = $api->getSubscriber( $email );
			if ( ! array_intersect( [ $lists['daily'], $lists['weekly'] ], array_map( 'intval', wp_list_pluck( $existing['subscriptions'] ?? [], 'segment_id' ) ) ) ) {
				$api->subscribeToLists( $existing['id'], [ $lists['daily'] ], [ 'send_confirmation_email' => true, 'schedule_welcome_email' => false, 'skip_subscriber_notification' => true ] );
			}
		} catch ( \Exception $e2 ) {
			return djn_alerts_respond( $request, false, 'That did not work. Please try again.' );
		}
	}
	// Only a brand-new subscriber gets the step-2 token. Otherwise anyone could type a known address
	// and change that person's choices; existing subscribers use the link in their emails instead.
	return djn_alerts_respond( $request, true, $done, $is_new ? [ 'token' => djn_alerts_token( $email ) ] : [] );
}

function djn_alerts_rest_preferences( WP_REST_Request $request ) {
	$api   = djn_alerts_api(); $lists = djn_alerts_lists();
	$email = sanitize_email( (string) $request->get_param( 'email' ) );
	if ( ! $api || ! djn_alerts_token_valid( $email, $request->get_param( 'token' ) ) ) {
		return djn_alerts_respond( $request, false, 'This page has expired. Use the link in any alert email to change your choices.' );
	}
	try {
		$subscriber = $api->getSubscriber( $email );
		$chosen     = array_values( array_intersect_key( $lists['cats'], array_flip( array_map( 'sanitize_key', (array) $request->get_param( 'categories' ) ) ) ) );
		$frequency  = 'weekly' === $request->get_param( 'frequency' ) ? 'weekly' : 'daily';
		$quiet      = [ 'send_confirmation_email' => false, 'schedule_welcome_email' => false, 'skip_subscriber_notification' => true ];
		$drop       = array_diff( array_merge( array_values( $lists['cats'] ), [ $lists[ 'daily' === $frequency ? 'weekly' : 'daily' ] ] ), $chosen );
		$api->unsubscribeFromLists( $subscriber['id'], array_values( $drop ) );
		$api->subscribeToLists( $subscriber['id'], array_merge( [ $lists[ $frequency ] ], $chosen ), $quiet );
	} catch ( \Exception $e ) {
		return djn_alerts_respond( $request, false, 'Your choices could not be saved. Please try again.' );
	}
	return djn_alerts_respond( $request, true, 'Saved. You will get ' . $frequency . ' alerts' . ( $chosen ? ' for the categories you picked.' : ' for all categories.' ) );
}

/** The inline signup box: WhatsApp channel button plus a one-field email form that grows into step 2. */
function djn_render_signup() {
	static $n = 0;
	$n++;
	$lists   = djn_alerts_lists();
	$current = is_tax( 'jb-job-category' ) ? get_queried_object() : ( is_singular( 'jb-job' ) ? djn_job_term( get_the_ID(), 'jb-job-category' ) : null );
	$wa      = get_theme_mod( 'whatsapp', '' );
	$state   = isset( $_GET['alerts'] ) ? sanitize_key( $_GET['alerts'] ) : '';
	ob_start();
	?>
	<section class="djn-signup" <?php echo 1 === $n ? 'id="djn-signup"' : ''; ?> aria-labelledby="djn-signup-title-<?php echo (int) $n; ?>">
		<h2 id="djn-signup-title-<?php echo (int) $n; ?>">Get new jobs sent to you</h2>
		<p>Free. <?php echo $current ? esc_html( html_entity_decode( $current->name ) ) . ' jobs, or any category you choose.' : 'Pick your categories, daily or weekly.'; ?></p>
		<?php if ( $lists['daily'] ) : ?>
		<form class="djn-signup__form" method="post" action="<?php echo esc_url( rest_url( 'djn/v1/alerts/subscribe' ) ); ?>" data-prefs="<?php echo esc_url( rest_url( 'djn/v1/alerts/preferences' ) ); ?>">
			<label class="screen-reader-text" for="djn-email-<?php echo (int) $n; ?>">Email address</label>
			<input id="djn-email-<?php echo (int) $n; ?>" type="email" name="email" placeholder="you@example.com" autocomplete="email" required>
			<input type="text" name="website" tabindex="-1" autocomplete="off" class="djn-hp" aria-hidden="true">
			<input type="hidden" name="category" value="<?php echo esc_attr( $current ? $current->slug : '' ); ?>">
			<input type="hidden" name="redirect" value="<?php echo esc_url( home_url( add_query_arg( [] ) ) ); ?>">
			<button type="submit" class="djn-btn djn-btn--primary">Get email alerts</button>
		</form>
		<p class="djn-signup__status" role="status" aria-live="polite"><?php echo 'check-inbox' === $state ? 'Check your inbox and tap the link to confirm.' : ( 'error' === $state ? 'That did not work. Please check the address and try again.' : '' ); ?></p>
		<form class="djn-signup__prefs" hidden>
			<fieldset>
				<legend>Which jobs do you want?</legend>
				<div class="djn-signup__cats">
				<?php foreach ( djn_job_categories( [ 'orderby' => 'name', 'order' => 'ASC' ] ) as $term ) : ?>
					<label><input type="checkbox" name="categories[]" value="<?php echo esc_attr( $term->slug ); ?>" <?php checked( $current && $current->slug === $term->slug ); ?>> <?php echo esc_html( html_entity_decode( $term->name ) ); ?></label>
				<?php endforeach; ?>
				</div>
				<p class="djn-signup__hint">Tick none to get every category.</p>
			</fieldset>
			<fieldset>
				<legend>How often?</legend>
				<label><input type="radio" name="frequency" value="daily" checked> Daily</label>
				<label><input type="radio" name="frequency" value="weekly"> Weekly (Mondays)</label>
			</fieldset>
			<button type="submit" class="djn-btn djn-btn--primary">Save my choices</button>
		</form>
		<?php endif; ?>
		<?php if ( $wa ) : ?>
			<p class="djn-signup__or"><a class="djn-btn djn-btn--wa" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener">Join our WhatsApp channel</a></p>
		<?php endif; ?>
	</section>
	<?php
	wp_enqueue_script( 'djn-alerts', get_stylesheet_directory_uri() . '/assets/alerts.js', [], filemtime( get_stylesheet_directory() . '/assets/alerts.js' ), [ 'strategy' => 'defer', 'in_footer' => true ] );
	return ob_get_clean();
}

add_action( 'init', function () {
	register_block_type( 'djn/signup', [ 'api_version' => 3, 'title' => 'DJN – Job alerts signup box', 'category' => 'theme', 'render_callback' => 'djn_render_signup' ] );
} );

/* ---------------------------------------------------------------- Digest ---------------------------------------------------------------- */

/** Open jobs published since $since, newest first, featured first. */
function djn_alerts_new_jobs( $since ) {
	return get_posts( djn_open_jobs_query_args( [
		'numberposts' => 200, 'fields' => 'ids', 'suppress_filters' => false,
		'date_query'  => [ [ 'after' => gmdate( 'Y-m-d H:i:s', $since ), 'column' => 'post_date_gmt', 'inclusive' => false ] ],
	] ) );
}

function djn_alerts_email_html( $job_ids, $heading, $note, $manage_url, $unsubscribe_url, $campaign ) {
	$utm  = [ 'utm_source' => 'alerts', 'utm_medium' => 'email', 'utm_campaign' => $campaign ];
	$rows = '';
	foreach ( array_slice( $job_ids, 0, DJN_ALERTS_MAX_JOBS ) as $id ) {
		$bits = array_filter( [ djn_job_company( $id ), djn_job_location( $id ), djn_job_deadline( $id ) ? 'Closes ' . wp_date( 'j M', djn_job_deadline( $id ) ) : '' ] );
		$rows .= sprintf(
			'<tr><td style="padding:14px 0;border-bottom:1px solid #e2e6ec;"><a href="%s" style="color:#1f66ee;font-size:17px;font-weight:600;text-decoration:none;">%s</a><br><span style="color:#5b6676;font-size:14px;">%s</span></td></tr>',
			esc_url( add_query_arg( $utm, get_permalink( $id ) ) ), esc_html( html_entity_decode( get_post_field( 'post_title', $id ) ) ), esc_html( implode( ' · ', $bits ) )
		);
	}
	$more = count( $job_ids ) > DJN_ALERTS_MAX_JOBS ? sprintf( '<p style="color:#5b6676;font-size:14px;">Plus %d more on the site.</p>', count( $job_ids ) - DJN_ALERTS_MAX_JOBS ) : '';
	return '<!doctype html><html><body style="margin:0;background:#f6f7f9;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#192a3d;">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:16px;">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #e2e6ec;border-radius:12px;"><tr><td style="padding:24px;">'
		. '<p style="margin:0 0 4px;font-size:14px;color:#5b6676;">Daily Job Net</p>'
		. '<h1 style="margin:0 0 8px;font-size:22px;line-height:1.3;">' . esc_html( $heading ) . '</h1>'
		. ( $note ? '<p style="margin:0 0 8px;color:#5b6676;font-size:15px;">' . esc_html( $note ) . '</p>' : '' )
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>' . $more
		. '<p style="margin:24px 0 0;"><a href="' . esc_url( add_query_arg( $utm, get_post_type_archive_link( 'jb-job' ) ) ) . '" style="display:inline-block;padding:12px 20px;background:#1f66ee;color:#ffffff;border-radius:10px;font-weight:600;text-decoration:none;">See all open jobs</a></p>'
		. '</td></tr></table>'
		. '<p style="max-width:600px;margin:16px auto 0;color:#5b6676;font-size:13px;line-height:1.6;">You are getting this because you subscribed to job alerts at dailyjobnet.com. Never pay to apply for a job.<br>'
		. '<a href="' . esc_url( $manage_url ) . '" style="color:#5b6676;">Change categories or frequency</a> · <a href="' . esc_url( $unsubscribe_url ) . '" style="color:#5b6676;">Unsubscribe</a></p>'
		. '</td></tr></table></body></html>';
}

/** Start a digest run: note which jobs are new, then hand over to batches. $frequency is 'daily' or 'weekly'. */
function djn_alerts_start( $frequency ) {
	$lists = djn_alerts_lists();
	if ( ! get_option( 'djn_alerts_enabled' ) || empty( $lists[ $frequency ] ) ) {
		return 'disabled';
	}
	$period = 'weekly' === $frequency ? WEEK_IN_SECONDS : DAY_IN_SECONDS;
	$since  = max( (int) get_option( "djn_alerts_last_$frequency", 0 ), time() - $period - HOUR_IN_SECONDS );
	$jobs   = djn_alerts_new_jobs( $since );
	update_option( "djn_alerts_last_$frequency", time(), false );
	if ( ! $jobs ) {
		return 'no new jobs'; // nothing new: nobody gets an email
	}
	update_option( "djn_alerts_run_$frequency", [ 'jobs' => $jobs, 'last_id' => 0, 'sent' => 0, 'started' => time() ], false );
	djn_alerts_queue_batch( $frequency );
	return count( $jobs ) . ' new jobs queued';
}

function djn_alerts_queue_batch( $frequency ) {
	if ( function_exists( 'as_enqueue_async_action' ) ) {
		as_enqueue_async_action( 'djn_alerts_batch', [ $frequency ], 'djn-alerts' );
	} else {
		wp_schedule_single_event( time() + 30, 'djn_alerts_batch', [ $frequency ] );
	}
}

/** Send to the next DJN_ALERTS_BATCH subscribers of this run, then queue the following batch. */
function djn_alerts_batch( $frequency ) {
	global $wpdb;
	$run   = get_option( "djn_alerts_run_$frequency" ); $lists = djn_alerts_lists();
	if ( ! $run || ! get_option( 'djn_alerts_enabled' ) || empty( $lists[ $frequency ] ) ) {
		return;
	}
	// Trial run: put comma-separated addresses in the option "djn_alerts_only" and only they are emailed.
	$only = array_filter( array_map( 'sanitize_email', explode( ',', (string) get_option( 'djn_alerts_only', '' ) ) ) );
	$only = $only ? " AND s.email IN ('" . implode( "','", array_map( 'esc_sql', $only ) ) . "')" : '';
	$subs = $wpdb->get_results( $wpdb->prepare(
		"SELECT s.id, s.email FROM {$wpdb->prefix}mailpoet_subscribers s
		 JOIN {$wpdb->prefix}mailpoet_subscriber_segment ss ON ss.subscriber_id = s.id AND ss.segment_id = %d AND ss.status = 'subscribed'
		 WHERE s.status = 'subscribed' AND s.deleted_at IS NULL AND s.id > %d $only ORDER BY s.id LIMIT %d",
		$lists[ $frequency ], $run['last_id'], DJN_ALERTS_BATCH
	) );
	if ( ! $subs ) {
		delete_option( "djn_alerts_run_$frequency" );
		update_option( "djn_alerts_report_$frequency", [ 'finished' => time(), 'sent' => $run['sent'], 'jobs' => count( $run['jobs'] ) ], false );
		return;
	}
	$ids      = implode( ',', array_map( 'intval', wp_list_pluck( $subs, 'id' ) ) );
	$cat_list = array_flip( $lists['cats'] ); // list id => category slug
	$chosen   = [];
	if ( $cat_list ) {
		foreach ( $wpdb->get_results( "SELECT subscriber_id, segment_id FROM {$wpdb->prefix}mailpoet_subscriber_segment WHERE status = 'subscribed' AND subscriber_id IN ($ids) AND segment_id IN (" . implode( ',', array_map( 'intval', array_keys( $cat_list ) ) ) . ')' ) as $row ) {
			$chosen[ $row->subscriber_id ][] = $cat_list[ $row->segment_id ];
		}
	}
	$job_cats = [];
	foreach ( $run['jobs'] as $job ) {
		$term             = djn_job_term( $job, 'jb-job-category' );
		$job_cats[ $job ] = $term ? $term->slug : '';
	}
	$urls   = class_exists( '\MailPoet\Subscription\SubscriptionUrlFactory' ) ? \MailPoet\Subscription\SubscriptionUrlFactory::getInstance() : null;
	$repo   = $urls ? \MailPoet\DI\ContainerWrapper::getInstance()->get( \MailPoet\Subscribers\SubscribersRepository::class ) : null;
	$period = 'weekly' === $frequency ? 'this week' : 'today';
	foreach ( $subs as $sub ) {
		$cats  = $chosen[ $sub->id ] ?? [];
		$mine  = $cats ? array_values( array_filter( $run['jobs'], function ( $job ) use ( $job_cats, $cats ) { return in_array( $job_cats[ $job ], $cats, true ); } ) ) : $run['jobs'];
		$note  = '';
		if ( ! $mine ) { // nothing in their categories: show the newest overall and say so
			$mine = $run['jobs'];
			$note = 'Nothing new in your categories ' . $period . ', so here are the latest jobs across the site.';
		}
		$count   = count( $mine );
		$heading = sprintf( '%d new job%s in Uganda %s', $count, 1 === $count ? '' : 's', $period );
		$entity  = $repo ? $repo->findOneById( (int) $sub->id ) : null;
		$manage  = $entity ? $urls->getManageUrl( $entity ) : home_url( '/' );
		$unsub   = $entity ? $urls->getUnsubscribeUrl( $entity ) : home_url( '/' );
		wp_mail( $sub->email, $heading, djn_alerts_email_html( $mine, $heading, $note, $manage, $unsub, "$frequency-digest" ), [
			'Content-Type: text/html; charset=UTF-8',
			'List-Unsubscribe: <' . $unsub . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		] );
		$run['sent']++; $run['last_id'] = (int) $sub->id;
	}
	update_option( "djn_alerts_run_$frequency", $run, false );
	djn_alerts_queue_batch( $frequency );
}
add_action( 'djn_alerts_batch', 'djn_alerts_batch' );
add_action( 'djn_alerts_daily', function () { djn_alerts_start( 'daily' ); } );
add_action( 'djn_alerts_weekly', function () { djn_alerts_start( 'weekly' ); } );

// 07:00 Africa/Kampala is 04:00 UTC: every day, and Mondays for the weekly digest.
add_action( 'init', function () {
	if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_cron_action' ) ) {
		return;
	}
	if ( ! as_has_scheduled_action( 'djn_alerts_daily', [], 'djn-alerts' ) ) {
		as_schedule_cron_action( time(), '0 4 * * *', 'djn_alerts_daily', [], 'djn-alerts' );
	}
	if ( ! as_has_scheduled_action( 'djn_alerts_weekly', [], 'djn-alerts' ) ) {
		as_schedule_cron_action( time(), '0 4 * * 1', 'djn_alerts_weekly', [], 'djn-alerts' );
	}
}, 20 );
