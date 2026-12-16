<?php
/**
 * Admin experience for the content types (plan 4.7).
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'manage_winner_posts_columns', 'ggaia_winner_columns' );

/**
 * Winner list columns: country, recognition and whether a voice section exists.
 *
 * @param array $columns Default columns.
 * @return array
 */
function ggaia_winner_columns( array $columns ): array {
	$new = array();

	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;

		if ( 'title' === $key ) {
			$new['award_country']     = __( 'Country', 'ggaia' );
			$new['award_recognition'] = __( 'Recognition', 'ggaia' );
			$new['voice']             = __( 'Voice', 'ggaia' );
			$new['cycle']             = __( 'Cycle', 'ggaia' );
		}
	}

	return $new;
}

add_action( 'manage_winner_posts_custom_column', 'ggaia_winner_column_content', 10, 2 );

/**
 * Fill the custom columns.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 */
function ggaia_winner_column_content( string $column, int $post_id ): void {
	if ( 'award_country' === $column ) {
		echo esc_html( (string) get_post_meta( $post_id, 'award_country', true ) );
	}

	if ( 'award_recognition' === $column ) {
		echo esc_html( (string) get_post_meta( $post_id, 'award_recognition', true ) );
	}

	if ( 'cycle' === $column ) {
		$terms = get_the_terms( $post_id, 'cycle' );
		echo esc_html( is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '—' );
	}

	if ( 'voice' === $column ) {
		echo get_post_meta( $post_id, 'voice_enabled', true ) ? esc_html__( 'Yes', 'ggaia' ) : '—';
	}
}

add_action( 'restrict_manage_posts', 'ggaia_winner_filters' );

/**
 * Cycle and route dropdowns above the winner list.
 *
 * @param string $post_type Current post type.
 */
function ggaia_winner_filters( $post_type = '' ): void {
	if ( 'winner' !== $post_type ) {
		return;
	}

	foreach ( array( 'cycle', 'entry_route' ) as $taxonomy ) {
		$tax = get_taxonomy( $taxonomy );

		if ( ! $tax ) {
			continue;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$selected = isset( $_GET[ $taxonomy ] ) ? sanitize_text_field( wp_unslash( $_GET[ $taxonomy ] ) ) : '';

		wp_dropdown_categories(
			array(
				'taxonomy'        => $taxonomy,
				'name'            => $taxonomy,
				'value_field'     => 'slug',
				'show_option_all' => $tax->labels->all_items ? $tax->labels->all_items : sprintf( /* translators: %s: taxonomy name. */ __( 'All %s', 'ggaia' ), strtolower( $tax->labels->name ) ),
				'selected'        => $selected,
				'hide_empty'      => false,
				'hierarchical'    => $tax->hierarchical,
			)
		);
	}
}

add_action( 'pre_get_posts', 'ggaia_admin_list_order' );

/**
 * Admin lists sort by the order attribute, so the position field decides the order
 * an editor sees and the order the front end prints.
 *
 * @param WP_Query $query Query.
 */
function ggaia_admin_list_order( WP_Query $query ): void {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}

	$ordered = array( 'award_category', 'faq', 'judging_criterion', 'key_date' );

	if ( in_array( $query->get( 'post_type' ), $ordered, true ) && ! $query->get( 'orderby' ) ) {
		$query->set( 'orderby', 'menu_order' );
		$query->set( 'order', 'ASC' );
	}
}

add_action( 'save_post', 'ggaia_sync_position', 20, 3 );

/**
 * Mirror the position field into the order attribute.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 * @param bool    $update  Whether this is an update.
 */
function ggaia_sync_position( int $post_id, WP_Post $post, bool $update ): void {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	if ( ! in_array( $post->post_type, array( 'award_category', 'faq', 'judging_criterion', 'key_date' ), true ) ) {
		return;
	}

	$position = get_post_meta( $post_id, 'position', true );

	if ( '' === $position ) {
		return;
	}

	remove_action( 'save_post', 'ggaia_sync_position', 20 );

	try {
		wp_update_post(
			array(
				'ID'         => $post_id,
				'menu_order' => (int) $position,
			)
		);
	} finally {
		// Put it back even when the update throws, or every later save in this
		// request stops syncing position.
		add_action( 'save_post', 'ggaia_sync_position', 20, 3 );
	}
}

add_action( 'admin_notices', 'ggaia_weight_notice' );

/**
 * The rubric has to total 100. Say so where the criteria are edited.
 */
function ggaia_weight_notice(): void {
	$screen = get_current_screen();

	if ( ! $screen || 'judging_criterion' !== $screen->post_type ) {
		return;
	}

	$total = ggaia_weight_total();

	if ( 100 === $total ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: current total, 2: number of criteria. */
				__( 'The judging weights currently total %1$d%%, not 100%%. The rubric bar and the published page assume 100.', 'ggaia' ),
				$total
			)
		)
	);
}
