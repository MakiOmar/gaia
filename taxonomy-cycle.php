<?php
/**
 * One cycle: /winners/2026/ and the other three.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

$ggaia_term    = get_queried_object();
$ggaia_year    = $ggaia_term instanceof WP_Term ? $ggaia_term->name : '';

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
				'label' => __( 'Winners', 'ggaia' ),
				'url'   => get_post_type_archive_link( 'winner' ),
			),
			array(
				'label' => sprintf( /* translators: %s: cycle year. */ __( '%s award winners', 'ggaia' ), $ggaia_year ),
				'url'   => '',
			),
		),
	)
);

get_template_part(
	'parts/components/page-banner',
	null,
	array(
		'kicker' => __( 'Award archive', 'ggaia' ),
		'title'  => sprintf( /* translators: %s: cycle year. */ __( '%s award winners', 'ggaia' ), $ggaia_year ),
		'lead'   => ggaia_cycle_lead( $ggaia_year ),
	)
);

$ggaia_cycles = array_reverse( ggaia_cycle_terms() );
?>
<section>
	<div class="years">
		<a href="<?php echo esc_url( get_post_type_archive_link( 'winner' ) ); ?>"><?php esc_html_e( 'All cycles', 'ggaia' ); ?></a>
		<?php foreach ( $ggaia_cycles as $ggaia_cycle_term ) : ?>
			<a class="<?php echo $ggaia_cycle_term->term_id === $ggaia_term->term_id ? 'selected' : ''; ?>" href="<?php echo esc_url( get_term_link( $ggaia_cycle_term ) ); ?>"><?php echo esc_html( $ggaia_cycle_term->name ); ?></a>
		<?php endforeach; ?>
	</div>
	<div class="tools">
		<label><?php esc_html_e( 'Search results', 'ggaia' ); ?><input type="search" id="search" placeholder="<?php esc_attr_e( 'Name, country or award', 'ggaia' ); ?>"></label>
		<output id="count"></output>
	</div>
	<div class="batch" data-year="<?php echo esc_attr( $ggaia_year ); ?>">
		<h2><a href="<?php echo esc_url( get_term_link( $ggaia_term ) ); ?>"><?php echo esc_html( $ggaia_year . ' ' . __( 'winners', 'ggaia' ) ); ?></a></h2>
		<div class="grid">
			<?php
			while ( have_posts() ) :
				the_post();
				get_template_part( 'parts/components/winner-card', null, array( 'post_id' => get_the_ID(), 'listen' => true ) );
			endwhile;
			?>
		</div>
	</div>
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
