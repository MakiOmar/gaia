<?php
/**
 * Styles and scripts.
 *
 * One stylesheet set, no jQuery, no third-party origin. Versions come from file
 * modification times so a deploy can never serve a stale file.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', 'ggaia_enqueue_assets' );

/**
 * Enqueue the theme's CSS and JS.
 */
function ggaia_enqueue_assets(): void {
	$styles = array(
		'ggaia-tokens'     => 'css/tokens.css',
		'ggaia-base'       => 'css/base.css',
		'ggaia-components' => 'css/components.css',
		'ggaia-layout'     => 'css/layout.css',
	);

	// The theme header stylesheet is tiny (reset only) but must load for the header to resolve.
	wp_enqueue_style( 'ggaia-theme', get_stylesheet_uri(), array(), GGAIA_VERSION );

	foreach ( $styles as $handle => $file ) {
		wp_enqueue_style( $handle, ggaia_asset( $file ), array( 'ggaia-theme' ), ggaia_asset_version( $file ) );
	}

	if ( is_front_page() || is_post_type_archive( 'winner' ) || is_tax( 'cycle' ) ) {
		wp_enqueue_script(
			'ggaia-filters',
			ggaia_asset( 'js/filters.js' ),
			array(),
			ggaia_asset_version( 'js/filters.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	$need_details = is_singular( 'winner' );

	if ( ! $need_details && is_singular() ) {
		$content = (string) get_post_field( 'post_content', get_queried_object_id() );

		if (
			false !== strpos( $content, '<details' )
			|| has_shortcode( $content, 'ggaia_rubric' )
			|| has_shortcode( $content, 'ggaia_route_chooser' )
			|| has_shortcode( $content, 'ggaia_faq_list' )
		) {
			$need_details = true;
		}
	}

	if ( $need_details ) {
		wp_enqueue_script(
			'ggaia-details-hash',
			ggaia_asset( 'js/details-hash.js' ),
			array(),
			ggaia_asset_version( 'js/details-hash.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	if ( is_front_page() ) {
		wp_enqueue_script(
			'ggaia-orbit',
			ggaia_asset( 'js/orbit.js' ),
			array(),
			ggaia_asset_version( 'js/orbit.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	wp_enqueue_script(
		'ggaia-nav',
		ggaia_asset( 'js/nav.js' ),
		array(),
		ggaia_asset_version( 'js/nav.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}

add_action( 'wp_head', 'ggaia_head_meta', 1 );

/**
 * Browser chrome colour from the same token the CSS uses.
 */
function ggaia_head_meta(): void {
	printf(
		'<meta name="theme-color" content="%s">' . "\n",
		esc_attr( ggaia_token( 'color.bg', '#f9f8f5' ) )
	);

	$description = ggaia_meta_description();

	if ( '' !== $description ) {
		printf(
			'<meta name="description" content="%s">' . "\n",
			esc_attr( $description )
		);
	}
}

/**
 * The description the design gives each page, in its own words.
 *
 * Pages carry theirs in ggaia_meta_description, written by the import. Categories and
 * winners have no description in the design beyond their summary or recognition, and
 * the three listing screens use the design's own sentences.
 *
 * @return string
 */
function ggaia_meta_description(): string {
	$description = '';

	if ( is_singular() ) {
		$id          = get_queried_object_id();
		$description = (string) get_post_meta( $id, 'ggaia_meta_description', true );

		if ( '' === $description && is_singular( 'award_category' ) ) {
			$description = (string) get_post_meta( $id, 'category_summary', true );
		}

		if ( '' === $description && is_singular( 'winner' ) ) {
			$description = (string) get_post_meta( $id, 'award_recognition', true );
		}

		if ( '' === $description && has_excerpt( $id ) ) {
			$description = get_the_excerpt( $id );
		}

		// The entry page's description is the design's own line; the page has no excerpt.
		if ( '' === $description && function_exists( 'ggaia_is_entry_page' ) && ggaia_is_entry_page() ) {
			$description = __( 'Applications open on 1 January 2027. Prepare one or more projects in English, then review the estimated fees.', 'ggaia' );
		}
	} elseif ( is_post_type_archive( 'winner' ) ) {
		$description = __( 'Explore four cycles of recognition. Each result reflects the category and country recorded in that edition.', 'ggaia' );
	} elseif ( is_tax( 'cycle' ) ) {
		$description = __( 'Browse the cycle results by recipient, country or award. Recipients appear in alphabetical order.', 'ggaia' );
	} elseif ( is_404() ) {
		$description = __( 'Return to the award or find entry information.', 'ggaia' );
	}

	return trim( wp_strip_all_tags( (string) $description ) );
}

