<?php
/**
 * The home page: eight sections, in the design's order.
 *
 * The sections live in the page content so an editor owns the prose; the parts
 * that read content types are shortcodes. The hero's orbit canvas is drawn by
 * assets/js/orbit.js, enqueued on this template only.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	the_content();
endwhile;

get_footer();
