<?php
/**
 * One-off: the design's preview wording, replaced directly in the posts table.
 *
 * This ran once on staging (the ggaia_strings_sql_version option is set there). It is
 * kept here as a record, not as theme code: it rewrites post_content and post_excerpt
 * and cannot be undone, so it should only ever be run by hand, once, on a database
 * that has been backed up.
 *
 * Run with WP-CLI:
 *   wp eval-file reference/one-off/ggaia-strings-sql.php
 *
 * Or copy the body into a temporary plugin, load one admin page, then delete the plugin.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

function ggaia_migrate_strings_sql(): void {
	if ( '3' === get_option( 'ggaia_strings_sql_version' ) ) {
		return;
	}

	global $wpdb;

	$replacements = array(
		array( 'post_content', 'CYCLE FIVE · PROPOSED SCORING', 'CYCLE FIVE · ASSESSMENT FRAMEWORK' ),
		array( 'post_content', 'PROPOSED ASSESSMENT FRAMEWORK', 'CYCLE FIVE · ASSESSMENT FRAMEWORK' ),
		array( 'post_content', 'Using the preview', 'How your information is used' ),
		array( 'post_content', 'CYCLE FIVE · PROPOSED CATEGORIES', 'CYCLE FIVE · AWARD CATEGORIES' ),
		array( 'post_content', 'Private preview', 'All rights reserved' ),
		array( 'post_content', 'DRAFT · FOR REVIEW', 'CYCLE FIVE · 2027' ),
		array(
			'post_excerpt',
			'This notice describes the preview. The organizer must confirm the full privacy policy before collecting entries.',
			'This notice explains what the Global Generative AI Award collects when you apply, why it is collected and how long it is kept.',
		),
		array(
			'post_excerpt',
			'Draft for organizer review. Final terms must be confirmed before applications and payments open.',
			'These terms govern entry to the Global Generative AI Award, from application to the public announcement of results.',
		),
		array( 'post_excerpt', 'Private preview', 'All rights reserved' ),
	);

	foreach ( $replacements as $item ) {
		list( $column, $old, $new ) = $item;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET {$column} = REPLACE({$column}, %s, %s) WHERE {$column} LIKE %s",
				$old,
				$new,
				'%' . $wpdb->esc_like( $old ) . '%'
			)
		);
	}

	update_option( 'ggaia_strings_sql_version', '3' );
}


// The one call. Remove the version option first if it ever has to run again.
ggaia_migrate_strings_sql();
