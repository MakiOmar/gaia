<?php
/**
 * The home page's 2026 winners grid: server rendered, then filtered in place.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_cycle_year = (string) ( $args['cycle'] ?? '' );

// The design's home grid shows the last cycle that has winners, which is not the
// open cycle while entries are still being taken.
if ( '' === $ggaia_cycle_year ) {
	$ggaia_latest = get_terms(
		array(
			'taxonomy'   => 'cycle',
			'hide_empty' => true,
			'orderby'    => 'name',
			'order'      => 'DESC',
			'number'     => 1,
		)
	);

	$ggaia_cycle_year = ( ! is_wp_error( $ggaia_latest ) && $ggaia_latest ) ? $ggaia_latest[0]->slug : (string) ggaia_cycle( 'cycle_year' );
}
$ggaia_query      = ggaia_winners(
	array(
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
		'tax_query'      => array(
			array(
				'taxonomy' => 'cycle',
				'field'    => 'slug',
				'terms'    => $ggaia_cycle_year,
			),
		),
	)
);
?>
<div class="grid" id="gallery">
	<?php
	while ( $ggaia_query->have_posts() ) :
		$ggaia_query->the_post();
		get_template_part( 'parts/components/winner-card', null, array( 'post_id' => get_the_ID(), 'variant' => 'home' ) );
	endwhile;
	wp_reset_postdata();
	?>
</div>
