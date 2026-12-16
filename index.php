<?php
/**
 * Fallback template: anything without a more specific template.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

get_template_part( 'parts/components/breadcrumb' );

get_template_part(
	'parts/components/page-banner',
	null,
	array(
		'title' => is_home() ? __( 'Latest', 'ggaia' ) : wp_strip_all_tags( get_the_archive_title() ),
	)
);
?>
<section>
	<?php if ( have_posts() ) : ?>
		<ul class="result-list">
			<?php
			while ( have_posts() ) :
				the_post();
				?>
				<li>
					<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
					<p><?php echo esc_html( wp_trim_words( get_the_excerpt(), 28 ) ); ?></p>
				</li>
				<?php
			endwhile;
			?>
		</ul>
		<nav class="pagination" aria-label="<?php esc_attr_e( 'Pages', 'ggaia' ); ?>">
			<?php
			the_posts_pagination(
				array(
					'mid_size'  => 1,
					'prev_text' => __( 'Previous', 'ggaia' ),
					'next_text' => __( 'Next', 'ggaia' ),
				)
			);
			?>
		</nav>
	<?php else : ?>
		<p class="context"><?php esc_html_e( 'Nothing here yet.', 'ggaia' ); ?></p>
	<?php endif; ?>
</section>
<?php
get_footer();
