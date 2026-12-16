<?php
/**
 * Query helpers.
 *
 * Most content is asked for here, but not all of it: a handful of templates and
 * registration files still call get_posts() or get_terms() themselves where the
 * query is local to that file (archive-winner.php, winners-grid.php, faq-list.php,
 * entry.php, cycle.php, rewrite.php, taxonomies.php, voice-media.php). The rule is
 * that a loop carries its arguments where they belong, not that every query in the
 * theme passes through this file.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

/**
 * A value built once per request and reused, with a flush on anything that can
 * change it. Cheaper than rebuilding the same lists several times a page.
 *
 * @param string   $key   Cache key.
 * @param callable $build Builder.
 * @return mixed
 */
function ggaia_request_cached( string $key, callable $build ) {
	global $ggaia_request_cache;

	if ( ! is_array( $ggaia_request_cache ) ) {
		$ggaia_request_cache = array();
	}

	if ( ! array_key_exists( $key, $ggaia_request_cache ) ) {
		$ggaia_request_cache[ $key ] = $build();
	}

	return $ggaia_request_cache[ $key ];
}

/**
 * Drop the request cache when content changes.
 */
function ggaia_flush_request_cache(): void {
	$GLOBALS['ggaia_request_cache'] = array();
}

add_action( 'save_post', 'ggaia_flush_request_cache', 99 );
add_action( 'deleted_post', 'ggaia_flush_request_cache' );
add_action( 'set_object_terms', 'ggaia_flush_request_cache' );
add_action( 'edited_term', 'ggaia_flush_request_cache' );
add_action( 'update_option_ggaia_cycle', 'ggaia_flush_request_cache' );

/**
 * Winners, newest cycle first.
 *
 * posts_per_page => -1 is deliberate: the winners archive, cycle archives and the
 * home grid load the full card set so the in-page search/filter in filters.js can
 * hide cards without a second request. Revisit server pagination only if one cycle
 * grows past a few hundred winners (that change would also need a new filter UX).
 *
 * @param array $args Overrides for WP_Query.
 * @return WP_Query
 */
function ggaia_winners( array $args = array() ): WP_Query {
	$defaults = array(
		'post_type'      => 'winner',
		'posts_per_page' => -1,
		'orderby'        => array(
			'menu_order' => 'ASC',
			'title'      => 'ASC',
		),
		'no_found_rows'  => true,
	);

	return new WP_Query( wp_parse_args( $args, $defaults ) );
}

/**
 * The weighted rubric, in display order.
 *
 * @return WP_Post[]
 */
function ggaia_criteria(): array {
	return ggaia_request_cached(
		'criteria',
		static fn(): array => get_posts(
			array(
				'post_type'      => 'judging_criterion',
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
			)
		)
	);
}

/**
 * The cycle dates, in display order, with their fields resolved.
 *
 * @return array<int, array{label: string, date: string, highlight: bool}>
 */
function ggaia_key_dates(): array {
	return ggaia_request_cached( 'key_dates', 'ggaia_build_key_dates' );
}

/**
 * Build the key dates list. Cached by ggaia_key_dates().
 *
 * @return array<int, array{label: string, date: string, highlight: bool}>
 */
function ggaia_build_key_dates(): array {
	$posts = get_posts(
		array(
			'post_type'      => 'key_date',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
		)
	);

	$dates = array();

	foreach ( $posts as $post ) {
		$dates[] = array(
			'label'     => get_the_title( $post ),
			'date'      => (string) get_post_meta( $post->ID, 'date', true ),
			'highlight' => (bool) get_post_meta( $post->ID, 'highlight', true ),
		);
	}

	return $dates;
}

/**
 * Categories grouped by entry route, in the route order the design uses.
 *
 * @return array<string, array{term: WP_Term|null, categories: WP_Post[]}>
 */
function ggaia_categories_by_route(): array {
	return ggaia_request_cached( 'categories_by_route', 'ggaia_build_categories_by_route' );
}

/**
 * Build the route → categories map. Cached by ggaia_categories_by_route().
 *
 * @return array<string, array{term: WP_Term|null, categories: WP_Post[]}>
 */
function ggaia_build_categories_by_route(): array {
	$routes = array( 'solution-providers', 'implementers', 'creators' );
	$out    = array();

	foreach ( $routes as $slug ) {
		$term = get_term_by( 'slug', $slug, 'entry_route' );

		$posts = get_posts(
			array(
				'post_type'      => 'award_category',
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'tax_query'      => array(
					array(
						'taxonomy' => 'entry_route',
						'field'    => 'slug',
						'terms'    => $slug,
					),
				),
			)
		);

		$out[ $slug ] = array(
			'term'       => $term instanceof WP_Term ? $term : null,
			'categories' => $posts,
		);
	}

	return $out;
}

/**
 * Total of the rubric weights, used by the admin notice.
 *
 * @return int
 */
function ggaia_weight_total(): int {
	$total = 0;

	foreach ( ggaia_criteria() as $criterion ) {
		$total += (int) get_post_meta( $criterion->ID, 'weight', true );
	}

	return $total;
}
