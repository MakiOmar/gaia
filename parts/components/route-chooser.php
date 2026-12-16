<?php
/**
 * The two entry routes with their three categories each.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_routes = ggaia_categories_by_route();

$ggaia_meta = array(
	'solution-providers' => array(
		'title' => __( 'A product we built', 'ggaia' ),
		'note'  => __( 'For solution providers', 'ggaia' ),
		'lead'  => __( 'Choose this route if you built a product that other organizations or users can adopt. Show how it performs in use.', 'ggaia' ),
		'link'  => __( 'See how to demonstrate product performance', 'ggaia' ),
		'icon'  => '<path d="M16 3 29 10 16 17 3 10Z M3 16l13 7 13-7M3 22l13 7 13-7"/>',
	),
	'implementers'       => array(
		'title' => __( 'Results we achieved', 'ggaia' ),
		'note'  => __( 'For organizations using AI', 'ggaia' ),
		'lead'  => __( 'Choose this route if you can show how using generative AI changed a specific organization or service. Select the main outcome you measured.', 'ggaia' ),
		'link'  => __( 'See how to demonstrate a result', 'ggaia' ),
		'icon'  => '<circle cx="16" cy="16" r="13"/><circle cx="16" cy="16" r="7"/><circle cx="16" cy="16" r="1.6" fill="currentColor"/>',
	),
);
?>
<div class="routes">
	<?php foreach ( $ggaia_meta as $ggaia_slug => $ggaia_route ) : ?>
		<?php $ggaia_terms = $ggaia_routes[ $ggaia_slug ] ?? array( 'categories' => array() ); ?>
		<details id="<?php echo esc_attr( 'solution-providers' === $ggaia_slug ? 'provider' : 'implementer' ); ?>">
			<summary class="route-choice"><svg aria-hidden="true" viewBox="0 0 32 32"><?php echo $ggaia_route['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static path data. ?></svg>
			<span><strong><?php echo esc_html( $ggaia_route['title'] ); ?></strong><?php echo esc_html( $ggaia_route['note'] ); ?></span><span class="toggle-symbol" aria-hidden="true"></span></summary>
			<p><?php echo esc_html( $ggaia_route['lead'] ); ?></p>
			<dl>
				<?php foreach ( $ggaia_terms['categories'] as $ggaia_category ) : ?>
					<dt><a href="<?php echo esc_url( get_permalink( $ggaia_category ) ); ?>"><?php echo esc_html( get_the_title( $ggaia_category ) ); ?></a></dt>
					<dd><?php echo esc_html( (string) get_post_meta( $ggaia_category->ID, 'category_summary', true ) ); ?></dd>
				<?php endforeach; ?>
			</dl>
			<a href="<?php echo esc_url( home_url( '/award-criteria/' ) ); ?>"><?php echo esc_html( $ggaia_route['link'] ); ?></a>
		</details>
	<?php endforeach; ?>
</div>
