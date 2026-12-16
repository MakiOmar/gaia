<?php
/**
 * Theme supports, menus and image sizes.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', 'ggaia_setup' );

/**
 * Register what the shell needs. Post types and taxonomies are phase 2.
 */
function ggaia_setup(): void {
	load_theme_textdomain( 'ggaia', GGAIA_DIR . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' )
	);

	register_nav_menus(
		array(
			'primary' => __( 'Primary navigation', 'ggaia' ),
			'footer'  => __( 'Footer directory', 'ggaia' ),
		)
	);

	// Only the sizes the design uses: hero, three-up card, two-up card, thumbnail.
	add_image_size( 'ggaia-hero', 1600, 900, true );
	add_image_size( 'ggaia-card-3up', 600, 400, true );
	add_image_size( 'ggaia-card-2up', 900, 600, true );
	add_image_size( 'ggaia-thumb', 400, 400, true );

	$GLOBALS['content_width'] = 820;
}

add_filter( 'use_block_editor_for_post', 'ggaia_disable_block_editor_for_pages', 10, 2 );

/**
 * Keep design pages on the Classic Editor so stored section markup is not rewritten.
 *
 * @param bool    $use  Whether to use the block editor.
 * @param WP_Post $post Post.
 * @return bool
 */
function ggaia_disable_block_editor_for_pages( $use, $post ) {
	if ( $post instanceof WP_Post && 'page' === $post->post_type ) {
		return false;
	}

	return $use;
}
