<?php
/**
 * Page banner: kicker, title, lead, weave graphic.
 *
 * The design inlines a differently generated weave on every page. Section 9.2 of the
 * plan replaces that with one shared, cached SVG so the banner stops adding tens of
 * kilobytes to each response; the CSS gradient behind it still comes from the design.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_banner = wp_parse_args(
	is_array( $args ?? null ) ? $args : array(),
	array(
		'kicker' => is_singular() && get_post_meta( get_the_ID(), 'ggaia_banner_kicker', true ) ? (string) get_post_meta( get_the_ID(), 'ggaia_banner_kicker', true ) : ggaia_kicker(),
		'title'  => get_the_title(),
		'lead'   => '',
	)
);
?>
<div class="banner">
	<div>
		<span class="kicker"><?php echo esc_html( $ggaia_banner['kicker'] ); ?></span>
		<h1><?php echo esc_html( $ggaia_banner['title'] ); ?></h1>
		<?php if ( '' !== $ggaia_banner['lead'] ) : ?>
			<p><?php echo esc_html( $ggaia_banner['lead'] ); ?></p>
		<?php endif; ?>
	</div>
	<img class="weave" src="<?php echo esc_url( ggaia_asset( 'img/weave.svg' ) ); ?>" alt="" aria-hidden="true" width="420" height="210" decoding="async">
</div>
