<?php
/**
 * The voices row: winners with a video or a statement.
 *
 * Title, permalink and poster are read with an explicit winner ID. Binding the
 * global post with setup_postdata() and then calling get_the_title() /
 * get_permalink() with no ID falls back to the page being rendered.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

// The design's voices order is not alphabetical and does not follow the winners
// list, so it is read off the design's own DOM order and stored on the records.
$ggaia_voice_query = ggaia_winners(
	array(
		'posts_per_page' => 4,
		'orderby'        => array(
			'voice_pos' => 'ASC',
			'menu_order' => 'ASC',
		),
		'meta_query'     => array(
			'relation'  => 'AND',
			'voice_on'  => array(
				'key'     => 'voice_enabled',
				'value'   => '1',
				'compare' => '=',
			),
			'voice_pos' => array(
				'key'     => 'voice_order',
				'type'    => 'NUMERIC',
				'compare' => 'EXISTS',
			),
		),
	)
);

$ggaia_voice_queue = $ggaia_voice_query->posts;

if ( ! $ggaia_voice_queue ) {
	return;
}
?>
<div class="voices-list">
	<?php
	foreach ( $ggaia_voice_queue as $ggaia_voice_item ) :
		$ggaia_id       = (int) $ggaia_voice_item->ID;
		$ggaia_media    = (string) get_post_meta( $ggaia_id, 'voice_media', true );
		$ggaia_poster   = (int) get_post_meta( $ggaia_id, 'voice_poster', true );
		$ggaia_quote    = (string) get_post_meta( $ggaia_id, 'voice_quote', true );
		$ggaia_person   = (string) get_post_meta( $ggaia_id, 'voice_person_name', true );
		$ggaia_role     = (string) get_post_meta( $ggaia_id, 'voice_person_role', true );
		$ggaia_duration = (string) get_post_meta( $ggaia_id, 'voice_duration', true );
		$ggaia_title    = (string) get_the_title( $ggaia_id );
		$ggaia_link     = (string) get_permalink( $ggaia_id );
		$ggaia_cycle    = wp_get_post_terms( $ggaia_id, 'cycle', array( 'fields' => 'names' ) );
		$ggaia_year     = is_array( $ggaia_cycle ) && $ggaia_cycle ? $ggaia_cycle[0] : '';
		$ggaia_label    = 'video' === $ggaia_media
			? trim( __( 'Watch video', 'ggaia' ) . ( $ggaia_duration ? ' · ' . $ggaia_duration : '' ) )
			: __( 'Read statement', 'ggaia' );
		$ggaia_credit   = trim( (string) get_post_meta( $ggaia_id, 'voice_credit', true ) );

		if ( '' === $ggaia_credit ) {
			$ggaia_credit = trim( implode( ' · ', array_filter( array( $ggaia_person, $ggaia_role ) ) ) );
		}

		$ggaia_alt = trim( (string) get_post_meta( $ggaia_id, 'voice_poster_alt', true ) );

		if ( '' === $ggaia_alt ) {
			$ggaia_alt = '' !== $ggaia_credit ? $ggaia_credit : $ggaia_title;
		}
		?>
		<article class="voice">
			<a href="<?php echo esc_url( $ggaia_link . '#voices' ); ?>" aria-label="<?php echo esc_attr( $ggaia_title . ' · ' . $ggaia_label ); ?>" class="still">
				<?php if ( 'video' === $ggaia_media && $ggaia_poster ) : ?>
					<?php echo wp_get_attachment_image( $ggaia_poster, 'ggaia-card-3up', false, array( 'loading' => 'lazy', 'alt' => $ggaia_alt ) ); ?>
					<span aria-hidden="true">▶</span>
				<?php else : ?>
					<strong aria-hidden="true">“</strong><b><?php echo esc_html( $ggaia_title ); ?></b>
				<?php endif; ?>
			</a>
			<div>
				<p class="kicker"><?php echo esc_html( sprintf( /* translators: %s: cycle year. */ __( '%s WINNER', 'ggaia' ), $ggaia_year ) ); ?></p>
				<h3><?php echo esc_html( $ggaia_title ); ?></h3>
				<p><?php echo esc_html( '' !== $ggaia_credit ? $ggaia_credit : (string) get_post_meta( $ggaia_id, 'award_recognition', true ) ); ?></p>
				<?php if ( $ggaia_quote ) : ?>
					<blockquote>“<?php echo esc_html( $ggaia_quote ); ?>”</blockquote>
				<?php endif; ?>
				<a href="<?php echo esc_url( $ggaia_link . '#voices' ); ?>"><?php echo esc_html( $ggaia_label ); ?> ↗</a>
			</div>
		</article>
	<?php endforeach; ?>
</div>
