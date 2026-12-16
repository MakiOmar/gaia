<?php
/**
 * Search results. The design has no search page; this is the banner plus a result
 * list, server-rendered, so it works with JavaScript off (9.3).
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
		'kicker' => ggaia_kicker(),
		'title'  => __( 'Search results', 'ggaia' ),
		'lead'   => sprintf(
			/* translators: %s: search query. */
			__( 'Results for “%s”.', 'ggaia' ),
			get_search_query()
		),
	)
);
?>
<section>
	<?php get_search_form(); ?>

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

		<nav class="pagination" aria-label="<?php esc_attr_e( 'Search results pages', 'ggaia' ); ?>">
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
		<p class="context"><?php esc_html_e( 'Nothing matched that search. Try a shorter phrase, or browse the winners and categories.', 'ggaia' ); ?></p>
		<div class="actions end">
			<a class="primary" href="<?php echo esc_url( home_url( '/winners/' ) ); ?>"><?php esc_html_e( 'All winners', 'ggaia' ); ?></a>
			<a class="under" href="<?php echo esc_url( home_url( '/award-categories/' ) ); ?>"><?php esc_html_e( 'Categories', 'ggaia' ); ?></a>
		</div>
	<?php endif; ?>
</section>
<?php
get_footer();
