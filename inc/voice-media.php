<?php
/**
 * Voices media: one resolver, and the one-time move to attachment IDs.
 *
 * The content import wrote the voice video and caption meta as full URLs, but the ACF
 * fields that edit them are file fields, which store an attachment ID. ACF could not
 * resolve a URL, so the fields showed empty in the admin and any save wrote 0 over the
 * value. The template now accepts either shape; this file converts the records that
 * still hold URLs, once, so the admin shows the real files from then on.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolve a media meta value that may be an attachment ID or a URL.
 *
 * @param mixed $value Stored value.
 * @return string URL, or an empty string when there is nothing to point at.
 */
function ggaia_media_url( $value ): string {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';

	if ( '' === $value || '0' === $value ) {
		return '';
	}

	if ( ctype_digit( $value ) ) {
		$url = wp_get_attachment_url( (int) $value );

		return $url ? (string) $url : '';
	}

	return esc_url_raw( $value );
}

add_action( 'admin_init', 'ggaia_migrate_voice_media' );

/**
 * Convert voice video and caption meta from URLs to attachment IDs, once.
 */
function ggaia_migrate_voice_media(): void {
	if ( '1' === (string) get_option( 'ggaia_voice_media_ids', '' ) ) {
		return;
	}

	$winners = get_posts(
		array(
			'post_type'      => 'winner',
			'posts_per_page' => 100,
			'post_status'    => 'any',
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => 'voice_enabled',
					'value'   => '1',
					'compare' => '=',
				),
			),
		)
	);

	foreach ( $winners as $winner_id ) {
		foreach ( array( 'voice_video_file', 'voice_captions' ) as $key ) {
			$value = (string) get_post_meta( $winner_id, $key, true );

			if ( '' === $value || ctype_digit( $value ) ) {
				continue;
			}

			$attachment_id = attachment_url_to_postid( $value );

			if ( $attachment_id ) {
				update_post_meta( $winner_id, $key, $attachment_id );
			}
		}
	}

	update_option( 'ggaia_voice_media_ids', '1', false );
}
