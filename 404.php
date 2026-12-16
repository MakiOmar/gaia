<?php
/**
 * 404: the design has no 404 page, so this is its banner plus the two routes out.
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
				'label' => __( 'Page unavailable', 'ggaia' ),
				'url'   => '',
			),
		),
	)
);

get_template_part(
	'parts/components/page-banner',
	null,
	array(
		'kicker' => '404',
		'title'  => __( 'Page unavailable', 'ggaia' ),
		'lead'   => __( 'Return to the award or find entry information.', 'ggaia' ),
	)
);
?>
<div class="actions end">
	<a class="primary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'ggaia' ); ?></a>
	<a class="under" href="<?php echo esc_url( home_url( '/application-process/' ) ); ?>"><?php esc_html_e( 'Entry guide', 'ggaia' ); ?></a>
</div>
<?php
get_footer();
