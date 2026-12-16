<?php
/**
 * The three taxonomies (plan section 4.2).
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ggaia_register_taxonomies', 9 );

/**
 * Register cycle, entry_route and faq_group.
 */
function ggaia_register_taxonomies(): void {
	register_taxonomy(
		'cycle',
		array( 'winner' ),
		array(
			'labels'            => array(
				'name'          => __( 'Cycles', 'ggaia' ),
				'singular_name' => __( 'Cycle', 'ggaia' ),
				'add_new_item'  => __( 'Add cycle', 'ggaia' ),
				'edit_item'     => __( 'Edit cycle', 'ggaia' ),
				'menu_name'     => __( 'Cycles', 'ggaia' ),
			),
			'description'       => __( 'The award year. Drives /winners/{year}/ and the "WINNER · 2026" kicker. Add next year as a term, no code change.', 'ggaia' ),
			'public'            => true,
			'hierarchical'      => false,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'rewrite'           => array(
				'slug'       => 'winners',
				'with_front' => false,
			),
		)
	);

	register_taxonomy(
		'entry_route',
		array( 'winner', 'award_category' ),
		array(
			'labels'            => array(
				'name'          => __( 'Entry routes', 'ggaia' ),
				'singular_name' => __( 'Entry route', 'ggaia' ),
				'menu_name'     => __( 'Entry routes', 'ggaia' ),
			),
			'description'       => __( 'Solution providers, implementers, creators. Labels changed between cycles, so the three terms are shared and each record carries the one its cycle used.', 'ggaia' ),
			'public'            => true,
			'hierarchical'      => false,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'rewrite'           => array(
				'slug'       => 'route',
				'with_front' => false,
			),
		)
	);

	register_taxonomy(
		'faq_group',
		array( 'faq' ),
		array(
			'labels'            => array(
				'name'          => __( 'FAQ groups', 'ggaia' ),
				'singular_name' => __( 'FAQ group', 'ggaia' ),
				'menu_name'     => __( 'Groups', 'ggaia' ),
			),
			'description'       => __( 'The three headings on the FAQ page.', 'ggaia' ),
			'public'            => false,
			'show_ui'           => true,
			'hierarchical'      => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
		)
	);
}

/**
 * The terms the plan names, created once per schema version.
 */
function ggaia_seed_terms(): void {
	$terms = array(
		'cycle'       => array(
			'2023' => '2023',
			'2024' => '2024',
			'2025' => '2025',
			'2026' => '2026',
			'2027' => '2027',
		),
		'entry_route' => array(
			'solution-providers' => __( 'Solution providers', 'ggaia' ),
			'implementers'       => __( 'Implementers', 'ggaia' ),
			'creators'           => __( 'Creators', 'ggaia' ),
		),
		'faq_group'   => array(
			'eligibility-categories' => __( 'Eligibility and categories', 'ggaia' ),
			'preparing-evidence'     => __( 'Preparing your evidence', 'ggaia' ),
			'fees-benefits'          => __( 'Fees and benefits', 'ggaia' ),
		),
	);

	foreach ( $terms as $taxonomy => $labels ) {
		foreach ( $labels as $slug => $name ) {
			if ( ! term_exists( $slug, $taxonomy ) ) {
				wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
			}
		}
	}
}

/**
 * The cycle terms, oldest first, as the theme's single list of cycles.
 *
 * Everything that names a cycle or a range of years reads this, so a new cycle is a
 * new term in the admin and nothing else.
 *
 * @param bool $include_empty Whether to include cycles with no winners yet.
 * @return WP_Term[]
 */
function ggaia_cycle_terms( bool $include_empty = false ): array {
	$terms = get_terms(
		array(
			'taxonomy'   => 'cycle',
			'hide_empty' => ! $include_empty,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);

	return is_array( $terms ) ? $terms : array();
}

/**
 * Where a cycle sits in the run, counting from the oldest.
 *
 * @param string $year Cycle name, for example 2026.
 * @return int Rank starting at 1, or 0 when the term is unknown.
 */
function ggaia_cycle_rank( string $year ): int {
	$rank = 0;

	foreach ( ggaia_cycle_terms( true ) as $index => $term ) {
		if ( (string) $term->name === (string) $year ) {
			$rank = $index + 1;
			break;
		}
	}

	return $rank;
}

/**
 * The design's word for a cycle position: first, second, third, fourth, fifth.
 *
 * The design only supplies five words. Past that the caller uses "Cycle 6", so this
 * returns an empty string and the templates switch wording.
 *
 * @param string $year Cycle name.
 * @return string
 */
function ggaia_cycle_ordinal( string $year ): string {
	$words = array(
		1 => __( 'first', 'ggaia' ),
		2 => __( 'second', 'ggaia' ),
		3 => __( 'third', 'ggaia' ),
		4 => __( 'fourth', 'ggaia' ),
		5 => __( 'fifth', 'ggaia' ),
	);

	$rank = ggaia_cycle_rank( $year );

	return $words[ $rank ] ?? '';
}

/**
 * The cycle lead sentence, in the design's wording for the five cycles it supplies and
 * in plain "Cycle 6" wording past that.
 *
 * @param string $year Cycle name.
 * @return string
 */
function ggaia_cycle_lead( string $year ): string {
	$ordinal = ggaia_cycle_ordinal( $year );

	if ( '' !== $ordinal ) {
		return sprintf(
			/* translators: %s: ordinal word for the cycle. */
			__( 'Browse the %s cycle results by recipient, country or award. Recipients appear in alphabetical order.', 'ggaia' ),
			$ordinal
		);
	}

	return sprintf(
		/* translators: %d: cycle number. */
		__( 'Browse the Cycle %d results by recipient, country or award. Recipients appear in alphabetical order.', 'ggaia' ),
		max( 1, ggaia_cycle_rank( $year ) )
	);
}

/**
 * The span of years that have winners, for the winners index kicker.
 *
 * @return string
 */
function ggaia_cycle_span(): string {
	$terms = ggaia_cycle_terms();

	if ( ! $terms ) {
		return '';
	}

	$years = wp_list_pluck( $terms, 'name' );

	return (string) reset( $years ) === (string) end( $years )
		? (string) reset( $years )
		: sprintf( '%s to %s', reset( $years ), end( $years ) );
}
