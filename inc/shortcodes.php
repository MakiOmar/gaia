<?php
/**
 * Shortcodes that print the query-driven sections.
 *
 * The design's prose stays in the page editor; the sections that read content
 * types are shortcodes, so an editor can move them but never has to maintain the
 * data twice (plan 4.6: a pattern that hardcodes seven winner cards is wrong
 * within a year).
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

/**
 * The imported pages are complete HTML. wpautop adds empty paragraphs between the
 * block elements, and those stray <p>s break the design's grids: two of them turned
 * the two-column fee block into two rows on the home page.
 */
add_filter( 'the_content', 'ggaia_suppress_wpautop', 1 );

/**
 * Turn wpautop off for this one run, then put it back: removing it without a
 * restore left every later render in the request (excerpts, widgets, anything
 * after the main content) without paragraph formatting.
 *
 * @param string $content Post content.
 * @return string
 */
function ggaia_suppress_wpautop( $content ) {
	if ( is_singular() && is_string( $content ) && false !== strpos( $content, '<section' ) ) {
		remove_filter( 'the_content', 'wpautop' );
		add_filter( 'the_content', 'ggaia_restore_wpautop', 99 );
	}

	return $content;
}

/**
 * Put wpautop back once the content filter has finished with this post.
 *
 * @param string $content Post content.
 * @return string
 */
function ggaia_restore_wpautop( $content ) {
	add_filter( 'the_content', 'wpautop' );
	remove_filter( 'the_content', 'ggaia_restore_wpautop', 99 );

	return $content;
}

add_action( 'init', 'ggaia_register_shortcodes' );

/**
 * Register them.
 */
function ggaia_register_shortcodes(): void {
	$parts = array(
		'ggaia_key_dates'     => 'key-dates',
		'ggaia_route_chooser' => 'route-chooser',
		'ggaia_voices'        => 'voices',
		'ggaia_winners_grid'  => 'winners-grid',
		'ggaia_rubric'        => 'rubric',
		'ggaia_fees_card'     => 'fees-card',
		'ggaia_faq_list'      => 'faq-list',
	);

	foreach ( $parts as $tag => $part ) {
		add_shortcode(
			$tag,
			static function ( $atts = array() ) use ( $part ) {
				ob_start();
				get_template_part( 'parts/components/' . $part, null, (array) $atts );
				return (string) ob_get_clean();
			}
		);
	}
}
