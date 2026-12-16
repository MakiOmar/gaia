<?php
/**
 * /winners/: every cycle, with the search box, the cycle filter and a count.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

get_template_part(
	'parts/components/breadcrumb',
	null,
	array(
		'items' => array(
			array(
				'label' => __( 'Home', 'ggaia' ),
				'url'   => home_url( '/' ),
			),
			array(
				'label' => __( 'Award winners', 'ggaia' ),
				'url'   => '',
			),
		),
	)
);

get_template_part(
	'parts/components/page-banner',
	null,
	array(
		'kicker' => sprintf( /* translators: %s: span of years with winners, for example "2023 to 2026". */ __( 'Results · %s', 'ggaia' ), ggaia_cycle_span() ),
		'title'  => __( 'Award winners', 'ggaia' ),
		'lead'   => __( 'Explore four cycles of recognition. Each result reflects the category and country recorded in that edition.', 'ggaia' ),
	)
);

$ggaia_cycles = get_terms(
	array(
		'taxonomy'   => 'cycle',
		'hide_empty' => true,
		'orderby'    => 'name',
		'order'      => 'DESC',
	)
);
?>
<section>
	<div class="years">
		<a class="selected" href="<?php echo esc_url( get_post_type_archive_link( 'winner' ) ); ?>"><?php esc_html_e( 'All cycles', 'ggaia' ); ?></a>
		<?php foreach ( $ggaia_cycles as $ggaia_cycle_term ) : ?>
			<a href="<?php echo esc_url( get_term_link( $ggaia_cycle_term ) ); ?>"><?php echo esc_html( $ggaia_cycle_term->name ); ?></a>
		<?php endforeach; ?>
	</div>
	<div class="tools">
		<label><?php esc_html_e( 'Search results', 'ggaia' ); ?><input type="search" id="search" placeholder="<?php esc_attr_e( 'Name, country or award', 'ggaia' ); ?>"></label>
		<label><?php esc_html_e( 'Cycle', 'ggaia' ); ?><select id="cycle"><option value=""><?php esc_html_e( 'All years', 'ggaia' ); ?></option>
			<?php foreach ( $ggaia_cycles as $ggaia_cycle_term ) : ?>
				<option><?php echo esc_html( $ggaia_cycle_term->name ); ?></option>
			<?php endforeach; ?>
		</select></label>
		<output id="count"></output>
	</div>
	<?php
	// One query for every winner, then grouped by cycle in PHP: the old shape ran a
	// complete query per cycle term, so the page cost grew with each year added.
	$ggaia_all = ggaia_winners(
		array(
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);

	$ggaia_by_cycle = array();

	foreach ( $ggaia_all->posts as $ggaia_winner ) {
		foreach ( (array) get_the_terms( $ggaia_winner, 'cycle' ) as $ggaia_term ) {
			$ggaia_by_cycle[ $ggaia_term->term_id ][] = (int) $ggaia_winner->ID;
		}
	}

	foreach ( $ggaia_cycles as $ggaia_cycle_term ) :
		$ggaia_ids = $ggaia_by_cycle[ $ggaia_cycle_term->term_id ] ?? array();

		if ( ! $ggaia_ids ) {
			continue;
		}
		?>
		<div class="batch" data-year="<?php echo esc_attr( $ggaia_cycle_term->name ); ?>">
			<h2><a href="<?php echo esc_url( get_term_link( $ggaia_cycle_term ) ); ?>"><?php echo esc_html( $ggaia_cycle_term->name . ' ' . __( 'winners', 'ggaia' ) ); ?></a></h2>
			<div class="grid">
				<?php
				foreach ( $ggaia_ids as $ggaia_winner_id ) {
					get_template_part( 'parts/components/winner-card', null, array( 'post_id' => $ggaia_winner_id, 'listen' => true ) );
				}
				?>
			</div>
		</div>
	<?php endforeach; ?>
	<?php
	get_template_part(
		'parts/components/cta-end',
		null,
		array(
			'primary_label' => sprintf( /* translators: %s: cycle year. */ __( '%s categories', 'ggaia' ), ggaia_cycle( 'cycle_year' ) ),
			'primary_url'   => home_url( '/award-categories/' ),
			'under_label'   => __( 'About the award', 'ggaia' ),
			'under_url'     => home_url( '/about/' ),
		)
	);
	?>
</section>
<?php
get_footer();
