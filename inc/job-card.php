<?php
/**
 * The job card used in every job list (guide section 4.3), as the block "djn/job-card".
 *
 * A block, not a shortcode: shortcodes inside a Query Loop run after the loop has finished
 * and would all show the last job.
 */
function djn_render_job_card( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'jb-job' !== $post->post_type ) {
		return '';
	}
	$type     = djn_job_term( $post_id, 'jb-job-type' );
	$location = djn_job_location( $post_id );
	$deadline = djn_job_deadline( $post_id );
	$featured = '1' === (string) get_post_meta( $post_id, 'jb-is-featured', true );
	$is_new   = wp_date( 'Y-m-d', get_post_timestamp( $post ) ) === wp_date( 'Y-m-d' );

	$chips = [];
	if ( $location ) {
		$chips[] = [ 'location', $location ];
	}
	if ( $type ) {
		$chips[] = [ 'type', $type->name ];
	}
	if ( djn_job_is_closed( $post_id ) ) {
		$chips[] = [ 'closed', $deadline ? 'Closed ' . wp_date( 'j M Y', $deadline ) : 'Closed' ];
		$is_new  = false;
	} else {
		$chips[] = [ 'deadline', $deadline ? 'Closes ' . wp_date( 'j M', $deadline ) : 'Open until filled' ];
	}

	ob_start();
	?>
	<article class="djn-card<?php echo $featured ? ' is-featured' : ''; ?>">
		<a class="djn-card__link" href="<?php echo esc_url( get_permalink( $post ) ); ?>">
			<?php echo djn_job_logo( $post_id, 48 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<span class="djn-card__body">
				<span class="djn-card__title"><?php echo esc_html( get_the_title( $post ) ); ?></span>
				<?php if ( djn_job_company( $post_id ) ) : ?>
					<span class="djn-card__company"><?php echo esc_html( djn_job_company( $post_id ) ); ?></span>
				<?php endif; ?>
				<span class="djn-chips">
					<?php foreach ( $chips as $chip ) : ?>
						<span class="djn-chip djn-chip--<?php echo esc_attr( $chip[0] ); ?>"><?php echo esc_html( $chip[1] ); ?></span>
					<?php endforeach; ?>
				</span>
			</span>
			<?php if ( $featured || $is_new ) : ?>
				<span class="djn-card__badges">
					<?php if ( $featured ) : ?><span class="djn-badge djn-badge--featured">Featured</span><?php endif; ?>
					<?php if ( $is_new ) : ?><span class="djn-badge djn-badge--new">New</span><?php endif; ?>
				</span>
			<?php endif; ?>
		</a>
	</article>
	<?php
	return ob_get_clean();
}

add_action( 'init', function () {
	register_block_type( 'djn/job-card', [
		'api_version'     => 3,
		'title'           => 'DJN – Job card',
		'category'        => 'theme',
		'uses_context'    => [ 'postId' ],
		'render_callback' => function ( $attributes, $content, $block ) {
			return djn_render_job_card( $block->context['postId'] ?? get_the_ID() );
		},
	] );
} );
