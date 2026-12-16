<?php
/**
 * One category: the four "building your case" rows.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	$ggaia_id     = get_the_ID();
	$ggaia_routes = wp_get_post_terms( $ggaia_id, 'entry_route', array( 'fields' => 'names' ) );
	$ggaia_route  = is_array( $ggaia_routes ) && $ggaia_routes ? $ggaia_routes[0] : '';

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
					'label' => __( 'Categories', 'ggaia' ),
					'url'   => get_post_type_archive_link( 'award_category' ),
				),
				array(
					'label' => get_the_title(),
					'url'   => '',
				),
			),
		)
	);

	get_template_part(
		'parts/components/page-banner',
		null,
		array(
			'kicker' => trim( strtoupper( $ggaia_route ) . ' · ' . __( '2027 proposal', 'ggaia' ) ),
			'title'  => get_the_title(),
			'lead'   => (string) get_post_meta( $ggaia_id, 'category_summary', true ),
		)
	);

	$ggaia_rows = array(
		__( 'Illustrative project', 'ggaia' )  => 'illustrative_project',
		__( 'Measures to consider', 'ggaia' )  => 'measures_to_consider',
		__( 'Evidence to prepare', 'ggaia' )   => 'evidence_to_prepare',
		__( 'Check the fit', 'ggaia' )         => 'check_the_fit',
	);
	?>
	<section>
		<h2><?php esc_html_e( 'Building your case', 'ggaia' ); ?></h2>
		<?php foreach ( $ggaia_rows as $ggaia_label => $ggaia_key ) : ?>
			<?php $ggaia_value = (string) get_post_meta( $ggaia_id, $ggaia_key, true ); ?>
			<?php if ( '' === $ggaia_value ) : ?>
				<?php continue; ?>
			<?php endif; ?>
			<div class="row"><h3><?php echo esc_html( $ggaia_label ); ?></h3><div><?php echo 'check_the_fit' === $ggaia_key ? wp_kses_post( $ggaia_value ) : esc_html( $ggaia_value ); ?></div></div>
		<?php endforeach; ?>
		<?php
		get_template_part(
			'parts/components/cta-end',
			null,
			array(
				'primary_label' => __( 'Draft in this category', 'ggaia' ),
				'primary_url'   => add_query_arg( 'category', get_post_field( 'post_name', $ggaia_id ), ggaia_entry_url() ),
				'under_label'   => __( 'Review scoring', 'ggaia' ),
				'under_url'     => home_url( '/award-criteria/' ),
			)
		);
		?>
	</section>
	<?php
endwhile;

get_footer();
