<?php
/**
 * The five content types (plan section 4.1).
 *
 * None of them is a page. Winners and categories are public; FAQs, criteria and
 * key dates are admin-managed only and never browsable.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ggaia_register_post_types' );

/**
 * Register winner, award_category, faq, judging_criterion and key_date.
 */
function ggaia_register_post_types(): void {
	register_post_type(
		'winner',
		array(
			'labels'       => array(
				'name'          => __( 'Winners', 'ggaia' ),
				'singular_name' => __( 'Winner', 'ggaia' ),
				'add_new_item'  => __( 'Add winner', 'ggaia' ),
				'edit_item'     => __( 'Edit winner', 'ggaia' ),
				'search_items'  => __( 'Search winners', 'ggaia' ),
				'not_found'     => __( 'No winners yet.', 'ggaia' ),
				'menu_name'     => __( 'Winners', 'ggaia' ),
			),
			'description'  => __( 'One record per winner. The cycle taxonomy puts it in /winners/{year}/ and the entry route taxonomy groups it for the filters.', 'ggaia' ),
			'public'       => true,
			'has_archive'  => 'winners',
			'show_in_rest' => true,
			'menu_icon'    => 'dashicons-awards',
			'supports'     => array( 'title', 'editor', 'thumbnail' ),
			'rewrite'      => array(
				'slug'       => 'winners/%cycle%',
				'with_front' => false,
			),
		)
	);

	register_post_type(
		'award_category',
		array(
			'labels'       => array(
				'name'          => __( 'Categories', 'ggaia' ),
				'singular_name' => __( 'Category', 'ggaia' ),
				'add_new_item'  => __( 'Add category', 'ggaia' ),
				'edit_item'     => __( 'Edit category', 'ggaia' ),
				'search_items'  => __( 'Search categories', 'ggaia' ),
				'not_found'     => __( 'No categories yet.', 'ggaia' ),
				'menu_name'     => __( 'Categories', 'ggaia' ),
			),
			'description'  => __( 'The six entry categories. The entry route taxonomy decides which group a category sits in.', 'ggaia' ),
			'public'       => true,
			'has_archive'  => 'award-categories',
			'show_in_rest' => true,
			'menu_icon'    => 'dashicons-category',
			'supports'     => array( 'title', 'editor', 'thumbnail', 'page-attributes' ),
			'rewrite'      => array(
				'slug'       => 'award-categories',
				'with_front' => false,
			),
		)
	);

	register_post_type(
		'faq',
		array(
			'labels'              => array(
				'name'          => __( 'FAQs', 'ggaia' ),
				'singular_name' => __( 'FAQ', 'ggaia' ),
				'add_new_item'  => __( 'Add question', 'ggaia' ),
				'edit_item'     => __( 'Edit question', 'ggaia' ),
				'search_items'  => __( 'Search questions', 'ggaia' ),
				'not_found'     => __( 'No questions yet.', 'ggaia' ),
				'menu_name'     => __( 'FAQs', 'ggaia' ),
			),
			'description'         => __( 'Questions for the FAQ page, grouped by the FAQ group taxonomy.', 'ggaia' ),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_rest'        => false,
			'menu_icon'           => 'dashicons-editor-help',
			'supports'            => array( 'title', 'page-attributes' ),
		)
	);

	register_post_type(
		'judging_criterion',
		array(
			'labels'              => array(
				'name'          => __( 'Judging criteria', 'ggaia' ),
				'singular_name' => __( 'Criterion', 'ggaia' ),
				'add_new_item'  => __( 'Add criterion', 'ggaia' ),
				'edit_item'     => __( 'Edit criterion', 'ggaia' ),
				'not_found'     => __( 'No criteria yet.', 'ggaia' ),
				'menu_name'     => __( 'Judging', 'ggaia' ),
			),
			'description'         => __( 'The weighted rubric. Weights must total 100.', 'ggaia' ),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_rest'        => false,
			'menu_icon'           => 'dashicons-chart-bar',
			'supports'            => array( 'title', 'page-attributes' ),
		)
	);

	register_post_type(
		'key_date',
		array(
			'labels'              => array(
				'name'          => __( 'Key dates', 'ggaia' ),
				'singular_name' => __( 'Key date', 'ggaia' ),
				'add_new_item'  => __( 'Add date', 'ggaia' ),
				'edit_item'     => __( 'Edit date', 'ggaia' ),
				'not_found'     => __( 'No dates yet.', 'ggaia' ),
				'menu_name'     => __( 'Key dates', 'ggaia' ),
			),
			'description'         => __( 'The cycle dates used on the home page, on How to enter and in the calendar file.', 'ggaia' ),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_rest'        => false,
			'menu_icon'           => 'dashicons-calendar-alt',
			'supports'            => array( 'title', 'page-attributes' ),
		)
	);
}

/**
 * Keep the design's slug when a winner is saved in the admin.
 *
 * The design repeats a name across cycles (Dubai Municipality appears in 2025 and 2026)
 * and both records live at the same slug, which the cycle in the URL distinguishes.
 * WordPress uniquifies post_name per post type, so saving such a winner in the admin
 * used to rename it to name-2, which silently moved the profile and made the design URL
 * serve the other cycle's record. wp_unique_post_slug runs before this filter, so
 * putting the base slug back here is enough.
 *
 * @param array $data    Slashed, processed post data.
 * @param array $postarr Raw post data.
 * @return array
 */
function ggaia_keep_winner_slug( array $data, array $postarr ): array {
	if ( 'winner' !== ( $data['post_type'] ?? '' ) || empty( $data['post_name'] ) ) {
		return $data;
	}

	if ( ! preg_match( '/-\d+$/', (string) $data['post_name'] ) ) {
		return $data;
	}

	$base = preg_replace( '/-\d+$/', '', (string) $data['post_name'] );

	// Only when another winner already holds the base slug: that is the repeated-name
	// case this exists for, not a genuine second post.
	$sibling = get_posts(
		array(
			'post_type'      => 'winner',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'name'           => $base,
			'post__not_in'   => array( (int) ( $postarr['ID'] ?? 0 ) ),
		)
	);

	if ( $sibling ) {
		$data['post_name'] = $base;
	}

	return $data;
}

add_filter( 'wp_insert_post_data', 'ggaia_keep_winner_slug', 10, 2 );
