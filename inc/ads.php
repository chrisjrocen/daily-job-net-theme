<?php
/**
 * Ad slots (guide section 6). Each slot's content is a Blocksy Content Block, looked up by slug:
 *
 *   djn-ad-<slot>          the AdSense unit for that slot
 *   djn-ad-<slot>-direct   a direct-sold banner; while it is published it replaces the AdSense unit
 *   djn-ad-house           the "Advertise on Daily Job Net" house banner (slot "house")
 *
 * Slots: top, list, job-summary, job-apply, house, blog-3, blog-end, sidebar.
 *
 * "top" (under the key facts / home chips) is the most visible slot. A sold banner
 * (djn-ad-top-direct) wins; otherwise it shows AdSense from djn-ad-top, or — until that block
 * exists — the djn-ad-job-summary unit. The house banner lives in its own slot below the apply box.
 */
function djn_ad_block_content( $slug ) {
	$found = get_posts( [ 'post_type' => 'ct_content_block', 'name' => $slug, 'post_status' => 'publish', 'numberposts' => 1 ] );
	return $found ? do_blocks( $found[0]->post_content ) : '';
}

function djn_render_ad( $slot ) {
	static $cache = [];
	if ( ! isset( $cache[ $slot ] ) ) {
		if ( 'house' === $slot ) {
			$direct = djn_ad_block_content( 'djn-ad-house' ); // house banner: shown as-is, never AdSense
			$inner  = $direct;
		} else {
			$direct = djn_ad_block_content( "djn-ad-$slot-direct" );
			$inner  = $direct ?: djn_ad_block_content( "djn-ad-$slot" );
			if ( ! $inner && 'top' === $slot ) {
				$inner = djn_ad_block_content( 'djn-ad-job-summary' ); // reuse an existing AdSense unit
			}
		}
		if ( ! $direct && 'production' !== wp_get_environment_type() && $inner ) {
			// Off production the AdSense marker is shown as a labelled box so placement can be checked.
			$inner = '<div class="djn-ad__placeholder">Ad slot: ' . esc_html( $slot ) . '</div>';
		}
		$cache[ $slot ] = trim( $inner ) ? sprintf(
			'<aside class="djn-ad djn-ad--%1$s%2$s" aria-label="Advertisement"><span class="djn-ad__label">Advertisement</span>%3$s</aside>',
			esc_attr( $slot ), $direct ? ' djn-ad--direct' : '', $inner
		) : '';
	}
	return $cache[ $slot ];
}

add_action( 'init', function () {
	register_block_type( 'djn/ad-slot', [
		'api_version'     => 3,
		'title'           => 'DJN – Ad slot',
		'category'        => 'theme',
		'attributes'      => [ 'slot' => [ 'type' => 'string', 'default' => 'list' ] ],
		'render_callback' => function ( $attributes ) { return djn_render_ad( sanitize_key( $attributes['slot'] ) ); },
	] );
} );

// Job lists: an ad after every 6th card, but never as the last thing in a list.
add_filter( 'render_block_core/post-template', function ( $html, $block ) {
	if ( false === strpos( $block['attrs']['className'] ?? '', 'djn-job-list' ) ) {
		return $html;
	}
	$ad    = djn_render_ad( 'list' );
	$total = substr_count( $html, '</li>' );
	if ( ! $ad || $total <= 6 ) {
		return $html;
	}
	$i = 0;
	return preg_replace_callback( '#</li>#', function ( $m ) use ( &$i, $ad, $total ) {
		$i++;
		return ( 0 === $i % 6 && $i < $total ) ? '</li><li class="djn-ad-item">' . $ad . '</li>' : '</li>';
	}, $html );
}, 10, 2 );

/** Insert $first after the first paragraph and $second before a heading matching $before (or the last h2). */
function djn_insert_ads( $content, $first, $after_paragraph, $second, $before_pattern ) {
	if ( $first ) {
		$n       = 0;
		$content = preg_replace_callback( '#</p>#', function ( $m ) use ( &$n, $first, $after_paragraph ) {
			return ++$n === $after_paragraph ? '</p>' . $first : '</p>';
		}, $content );
	}
	if ( $second ) {
		if ( $before_pattern && preg_match( $before_pattern, $content, $m, PREG_OFFSET_CAPTURE ) ) {
			$content = substr_replace( $content, $second, $m[0][1], 0 );
		} elseif ( ! $before_pattern && false !== ( $pos = strripos( $content, '<h2' ) ) ) {
			$content = substr_replace( $content, $second, $pos, 0 );
		}
	}
	return $content;
}

// Single job: the "top" slot sits above the text, so the in-text ad goes after the third paragraph
// (keeps the two units apart). The job-apply ad sits in the template, just above the apply box.
add_filter( 'djn_job_content', function ( $content ) {
	if ( substr_count( $content, '</p>' ) < 5 ) {
		return $content; // short adverts carry no in-text ad (top + apply ads still show)
	}
	return djn_insert_ads( $content, djn_render_ad( 'job-summary' ), 3, '', '' );
} );

// House banner ("Advertise on Daily Job Net") directly after the apply box on job pages.
// On closed jobs the apply box renders nothing, but the banner still shows in the same place.
add_filter( 'render_block_djn/job-apply', function ( $html ) {
	return $html . djn_render_ad( 'house' );
} );

// Blog posts: after paragraph 3 and before the last heading.
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() || substr_count( $content, '</p>' ) < 6 ) {
		return $content;
	}
	return djn_insert_ads( $content, djn_render_ad( 'blog-3' ), 3, djn_render_ad( 'blog-end' ), '' );
}, 20 );
