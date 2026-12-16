<?php
/**
 * The FAQ page's grouped questions.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_groups = get_terms(
	array(
		'taxonomy'   => 'faq_group',
		'hide_empty' => false,
		'orderby'    => 'term_id',
	)
);

if ( is_wp_error( $ggaia_groups ) ) {
	return;
}

// One query for every question, then grouped by term in PHP: the old shape ran a
// query per group.
$ggaia_all = get_posts(
	array(
		'post_type'      => 'faq',
		'posts_per_page' => -1,
		'orderby'        => 'menu_order',
		'order'          => 'ASC',
	)
);

$ggaia_by_group = array();

foreach ( $ggaia_all as $ggaia_item ) {
	foreach ( (array) get_the_terms( $ggaia_item, 'faq_group' ) as $ggaia_term ) {
		$ggaia_by_group[ $ggaia_term->term_id ][] = $ggaia_item;
	}
}

foreach ( $ggaia_groups as $ggaia_group ) {
	$ggaia_items = $ggaia_by_group[ $ggaia_group->term_id ] ?? array();

	if ( ! $ggaia_items ) {
		continue;
	}
	?>
	<div class="batch">
		<h2><?php echo esc_html( $ggaia_group->name ); ?></h2>
		<?php foreach ( $ggaia_items as $ggaia_item ) : ?>
			<details class="decision">
				<summary><?php echo esc_html( get_the_title( $ggaia_item ) ); ?></summary>
				<?php echo wp_kses_post( (string) get_post_meta( $ggaia_item->ID, 'answer', true ) ); ?>
			</details>
		<?php endforeach; ?>
	</div>
	<?php
}
