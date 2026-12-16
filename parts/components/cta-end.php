<?php
/**
 * The "primary plus under link" pair that closes most pages.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_cta = wp_parse_args(
	is_array( $args ?? null ) ? $args : array(),
	array(
		'primary_label' => __( 'Prepare entry', 'ggaia' ),
		'primary_url'   => ggaia_entry_url(),
		'under_label'   => __( 'How judging works', 'ggaia' ),
		'under_url'     => home_url( '/award-criteria/' ),
	)
);
?>
<div class="actions end">
	<a class="primary" href="<?php echo esc_url( $ggaia_cta['primary_url'] ); ?>"><?php echo esc_html( $ggaia_cta['primary_label'] ); ?></a>
	<a class="under" href="<?php echo esc_url( $ggaia_cta['under_url'] ); ?>"><?php echo esc_html( $ggaia_cta['under_label'] ); ?></a>
</div>
