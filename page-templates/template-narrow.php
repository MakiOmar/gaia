<?php
/**
 * Template Name: Narrow page
 * Template Post Type: page
 *
 * One column for prose pages: About, Terms, Privacy, Contact. The design puts these
 * on the same measure as every other sub-page, with label/value rows supplied by the
 * ggaia/rows pattern (phase 6).
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	get_template_part( 'parts/components/breadcrumb' );
	get_template_part( 'parts/components/page-banner', null, array( 'lead' => ggaia_page_lead() ) );
	$ggaia_content = get_the_content();
	$ggaia_block   = is_string( $ggaia_content ) && false !== strpos( $ggaia_content, '<section' );

	if ( $ggaia_block ) {
		// The design puts these sections straight into main, so the page template must
		// not add a wrapper of its own: an extra <section> changes every rule that
		// depends on main's children.
		echo apply_filters( 'the_content', $ggaia_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filtered post content.
	} else {
		?>
		<section>
			<article <?php post_class( 'entry' ); ?>>
				<?php the_content(); ?>
			</article>
		</section>
		<?php
	}
endwhile;

get_footer();
