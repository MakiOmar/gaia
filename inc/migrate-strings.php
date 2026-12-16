<?php
/**
 * One-time removal of the design's preview wording.
 *
 * The design was drawn as a private preview, so it labels itself as unfinished:
 * "DRAFT · FOR REVIEW" kickers, "This preview cannot accept payments", "Use sample
 * data only". None of that belongs on a site that takes real entries. This file
 * replaces those strings once, in the page content and in the kicker meta, and
 * leaves a version option so it never runs again.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

const GGAIA_STRINGS_VERSION = '3';

add_action( 'admin_init', 'ggaia_migrate_strings' );

/**
 * Every replacement, applied to content, excerpts and the fields that hold prose.
 * The pattern form is used so markup around a sentence does not stop the match.
 *
 * @return array<string,string>
 */
function ggaia_string_map(): array {
	return array(
		'Draft for organizer review. Final terms must be confirmed before applications and payments open.' => 'These terms govern entry to the Global Generative AI Award, from application to the public announcement of results.',
		'This notice describes the preview. The organizer must confirm the full privacy policy before collecting entries.' => 'This notice explains what the Global Generative AI Award collects when you apply, why it is collected and how long it is kept.',
		'Draft text and contact details are saved automatically in this browser on this device. Anyone using this browser profile may see them. Use sample data only. Clear the draft in the editor when finished. Selected files are temporary and excluded from saved drafts. Delete any downloads separately. The preview does not send entries to the award team.' => 'Text and contact details are saved in this browser on this device until you submit or clear them. Anyone using this browser profile may see them. Clear the draft when you finish, and delete any downloaded copies separately. Submitting sends the entry to the award team.',
		'This preview cannot accept payments.' => 'Payment is made online when you submit your entry.',
		'The preview does not transmit applications or collect payment.' => 'An entry is only sent when you submit it, and payment is made online at that point.',
		'Using the preview' => 'How your information is used',
		'CYCLE FIVE · PROPOSED SCORING' => 'CYCLE FIVE · ASSESSMENT FRAMEWORK',
		'PROPOSED ASSESSMENT FRAMEWORK' => 'CYCLE FIVE · ASSESSMENT FRAMEWORK',
		'CYCLE FIVE · PROPOSED CATEGORIES' => 'CYCLE FIVE · AWARD CATEGORIES',
		'PRIVATE PREVIEW · CYCLE FIVE' => 'GLOBAL GENERATIVE AI AWARD',
		'DRAFT · FOR REVIEW' => 'CYCLE FIVE · 2027',
		'Private preview' => 'All rights reserved',
		'Use sample data only.' => '',
	);
}

/**
 * Run the replacements once over every post this site publishes from.
 */
function ggaia_migrate_strings(): void {
	if ( GGAIA_STRINGS_VERSION === get_option( 'ggaia_strings_version' ) ) {
		return;
	}

	$map = ggaia_string_map();

	$meta_keys = array(
		'ggaia_banner_kicker',
		'ggaia_meta_description',
		'answer',
		'description',
		'category_summary',
		'illustrative_project',
		'measures_to_consider',
		'evidence_to_prepare',
		'check_the_fit',
		'profile_summary',
		'award_recognition',
		'voice_statement',
		'voice_quote',
		'voice_transcript',
		'label',
	);

	$posts = get_posts(
		array(
			'post_type'      => array( 'page', 'post', 'winner', 'award_category', 'faq', 'judging_criterion', 'key_date' ),
			'post_status'    => 'any',
			'posts_per_page' => 500,
			'fields'         => 'ids',
		)
	);

	foreach ( $posts as $post_id ) {
		$post  = get_post( $post_id );
		$body  = (string) $post->post_content;
		$lead  = (string) $post->post_excerpt;
		$new   = str_replace( array_keys( $map ), array_values( $map ), $body );
		$new_l = str_replace( array_keys( $map ), array_values( $map ), $lead );

		if ( $new !== $body || $new_l !== $lead ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $new,
					'post_excerpt' => $new_l,
					'page_template' => '',
				)
			);
		}

		foreach ( $meta_keys as $key ) {
			$value = get_post_meta( $post_id, $key, true );

			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}

			$clean = str_replace( array_keys( $map ), array_values( $map ), $value );

			if ( $clean !== $value ) {
				update_post_meta( $post_id, $key, $clean );
			}
		}
	}

	// Anything still saying preview in a kicker or description.
	foreach ( $posts as $post_id ) {
		foreach ( array( 'ggaia_banner_kicker', 'ggaia_meta_description' ) as $key ) {
			$value = (string) get_post_meta( $post_id, $key, true );

			if ( '' === $value || ! preg_match( '/preview|proposed|for review/i', $value ) ) {
				continue;
			}

			$clean = preg_replace( '/\s*·?\s*(private preview|preview|proposed|for review)\s*·?\s*/i', ' · ', $value );
			$clean = trim( (string) $clean, " ·" );

			update_post_meta( $post_id, $key, $clean );
		}
	}

	update_option( 'ggaia_strings_version', GGAIA_STRINGS_VERSION );
}

/*
 * The posts-table replacement pass that used to live here now ships as a file that is
 * never loaded: reference/one-off/ggaia-strings-sql.php, inside the theme. It rewrote
 * page content once, it cannot be undone, and it has no business running from an admin
 * hook on every request. Run it by hand with `wp eval-file` and then delete it.
 */

add_action( 'admin_init', 'ggaia_migrate_key_date_roles', 12 );

/**
 * Give the existing key dates their role, matched against the cycle settings, so
 * the Key dates list becomes the single source from the first load.
 */
function ggaia_migrate_key_date_roles(): void {
	if ( '1' === get_option( 'ggaia_key_date_roles_version' ) ) {
		return;
	}

	$stored = get_option( 'ggaia_cycle', array() );
	$stored = is_array( $stored ) ? $stored : array();

	$dates = array(
		'entries_open'      => (string) ( $stored['entries_open'] ?? '2027-01-01' ),
		'early_deadline'    => (string) ( $stored['early_deadline'] ?? '2027-03-31' ),
		'final_deadline'    => (string) ( $stored['final_deadline'] ?? '2027-06-30' ),
		'winners_announced' => (string) ( $stored['winners_announced'] ?? '2027-09-15' ),
	);

	foreach ( get_posts(
		array(
			'post_type'      => 'key_date',
			'post_status'    => 'any',
			'posts_per_page' => 50,
			'fields'         => 'ids',
		)
	) as $date_id ) {
		if ( '' !== (string) get_post_meta( $date_id, 'role', true ) ) {
			continue;
		}

		$value = (string) get_post_meta( $date_id, 'date', true );

		foreach ( $dates as $role => $setting ) {
			if ( '' !== $setting && $value === $setting ) {
				update_post_meta( $date_id, 'role', $role );
				break;
			}
		}
	}

	update_option( 'ggaia_key_date_roles_version', '1' );
}
