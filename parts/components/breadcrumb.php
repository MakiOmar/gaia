<?php
/**
 * Breadcrumb trail. Same markup as the design: Home / ancestor / this page.
 *
 * Pass $args['items'] as an array of array( 'label' => string, 'url' => string )
 * to override the automatic trail; an empty url prints the current page as text.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : null;

if ( null === $ggaia_items ) {
	$ggaia_items = array(
		array(
			'label' => __( 'Home', 'ggaia' ),
			'url'   => home_url( '/' ),
		),
	);

	if ( is_front_page() ) {
		// The trail on the front page would read "Home / Home".
	} elseif ( is_404() ) {
		$ggaia_items[] = array( 'label' => __( 'Page unavailable', 'ggaia' ), 'url' => '' );
	} elseif ( is_search() ) {
		$ggaia_items[] = array( 'label' => __( 'Search results', 'ggaia' ), 'url' => '' );
	} elseif ( is_singular() ) {
		foreach ( array_reverse( get_post_ancestors( get_the_ID() ) ) as $ggaia_parent ) {
			$ggaia_items[] = array(
				'label' => get_the_title( $ggaia_parent ),
				'url'   => get_permalink( $ggaia_parent ),
			);
		}
		$ggaia_items[] = array( 'label' => get_the_title(), 'url' => '' );
	} elseif ( is_archive() ) {
		$ggaia_items[] = array( 'label' => wp_strip_all_tags( get_the_archive_title() ), 'url' => '' );
	}
}
?>
<div class="trail">
	<?php foreach ( $ggaia_items as $ggaia_index => $ggaia_item ) : ?>
		<?php if ( $ggaia_index > 0 ) : ?> / <?php endif; ?>
		<?php if ( ! empty( $ggaia_item['url'] ) ) : ?>
			<a href="<?php echo esc_url( $ggaia_item['url'] ); ?>"><?php echo esc_html( $ggaia_item['label'] ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $ggaia_item['label'] ); ?>
		<?php endif; ?>
	<?php endforeach; ?>
</div>
