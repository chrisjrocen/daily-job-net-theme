<?php
/**
 * Blocks for the home page and blog: open-jobs count, category grid, latest career advice.
 */

/** Blog categories that are notices, not advice. Kept out of "Career advice" lists; still reachable at their own URLs. */
function djn_notice_category_ids() {
	$ids = [];
	foreach ( [ 'shortlists', 'scholarships-grants' ] as $slug ) {
		$term = get_term_by( 'slug', $slug, 'category' );
		if ( $term ) {
			$ids[] = (int) $term->term_id;
		}
	}
	return $ids;
}

// The blog page ("Career advice") lists advice only.
add_action( 'pre_get_posts', function ( $query ) {
	if ( ! is_admin() && $query->is_main_query() && $query->is_home() ) {
		$query->set( 'category__not_in', djn_notice_category_ids() );
	}
} );

add_action( 'init', function () {
	register_block_type( 'djn/open-count', [
		'api_version' => 3, 'title' => 'DJN – Open jobs count', 'category' => 'theme',
		'render_callback' => function () {
			$count = (int) wp_count_posts( 'jb-job' )->publish;
			return $count ? '<p class="djn-open-count"><strong>' . number_format_i18n( $count ) . '</strong> open jobs today</p>' : '';
		},
	] );
	register_block_type( 'djn/category-grid', [
		'api_version' => 3, 'title' => 'DJN – Category grid with job counts', 'category' => 'theme',
		'render_callback' => function () {
			$out = '<ul class="djn-catgrid">';
			foreach ( djn_job_categories( [ 'orderby' => 'name', 'order' => 'ASC' ] ) as $term ) {
				$out .= sprintf( '<li><a href="%s"><span>%s</span><span class="djn-catgrid__count">%s</span></a></li>', esc_url( get_term_link( $term ) ), esc_html( html_entity_decode( $term->name ) ), $term->count ? sprintf( '%d open', $term->count ) : 'None open' );
			}
			return $out . '</ul>';
		},
	] );
	register_block_type( 'djn/advice-posts', [
		'api_version' => 3, 'title' => 'DJN – Latest career advice', 'category' => 'theme',
		'render_callback' => function () {
			$posts = get_posts( [ 'numberposts' => 3, 'category__not_in' => djn_notice_category_ids() ] );
			$out   = '<ul class="djn-advice">';
			foreach ( $posts as $post ) {
				$out .= sprintf( '<li><a href="%s"><span class="djn-advice__title">%s</span><span class="djn-advice__date">%s</span></a></li>', esc_url( get_permalink( $post ) ), esc_html( html_entity_decode( get_the_title( $post ) ) ), esc_html( get_the_date( 'j M Y', $post ) ) );
			}
			return $out . '</ul>';
		},
	] );
} );
