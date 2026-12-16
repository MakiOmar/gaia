<?php
/**
 * /award-categories/: the two routes and their six categories, numbered.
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
				'label' => __( 'Award categories', 'ggaia' ),
				'url'   => '',
			),
		),
	)
);

get_template_part(
	'parts/components/page-banner',
	null,
	array(
		'kicker' => __( '2027 proposal · two routes', 'ggaia' ),
		'title'  => __( 'Award categories', 'ggaia' ),
		'lead'   => __( 'Choose a product if you built the solution for others. Choose an implementation if you want judges to assess what changed in your organization.', 'ggaia' ),
	)
);

$ggaia_routes = ggaia_categories_by_route();
$ggaia_number = 0;
?>
<section class="catalog">
	<?php foreach ( $ggaia_routes as $ggaia_slug => $ggaia_route ) : ?>
		<?php if ( ! $ggaia_route['categories'] ) : ?>
			<?php continue; ?>
		<?php endif; ?>
		<h2 id="<?php echo esc_attr( 'solution-providers' === $ggaia_slug ? 'provider' : 'implementer' ); ?>"><?php echo esc_html( $ggaia_route['term'] ? $ggaia_route['term']->name : $ggaia_slug ); ?></h2>
		<?php foreach ( $ggaia_route['categories'] as $ggaia_category ) : ?>
			<?php ++$ggaia_number; ?>
			<a class="category" href="<?php echo esc_url( get_permalink( $ggaia_category ) ); ?>"><b><?php echo esc_html( str_pad( (string) $ggaia_number, 2, '0', STR_PAD_LEFT ) ); ?></b><span><strong><?php echo esc_html( get_the_title( $ggaia_category ) ); ?></strong><?php echo esc_html( (string) get_post_meta( $ggaia_category->ID, 'category_summary', true ) ); ?></span><i>↗</i></a>
		<?php endforeach; ?>
	<?php endforeach; ?>
	<?php
	get_template_part(
		'parts/components/cta-end',
		null,
		array(
			'primary_label' => __( 'How to enter', 'ggaia' ),
			'primary_url'   => home_url( '/application-process/' ),
			'under_label'   => __( 'Ask about category fit', 'ggaia' ),
			'under_url'     => home_url( '/contact/' ),
		)
	);
	?>
</section>
<?php
get_footer();
