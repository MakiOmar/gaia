<?php
/**
 * One winner card. $args['listen'] adds the voice link the index uses.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_card = wp_parse_args(
	is_array( $args ?? null ) ? $args : array(),
	array(
		'post_id' => get_the_ID(),
		'listen'  => false,
		'variant' => 'index',
	)
);

$ggaia_card_id       = (int) $ggaia_card['post_id'];
$ggaia_card_country  = (string) get_post_meta( $ggaia_card_id, 'award_country', true );
$ggaia_card_recog    = (string) get_post_meta( $ggaia_card_id, 'award_recognition', true );
$ggaia_card_terms    = wp_get_post_terms( $ggaia_card_id, 'entry_route' );
$ggaia_card_terms    = is_array( $ggaia_card_terms ) ? $ggaia_card_terms : array();
$ggaia_card_route    = $ggaia_card_terms ? $ggaia_card_terms[0]->name : '';
$ggaia_card_voice    = get_post_meta( $ggaia_card_id, 'voice_enabled', true );
$ggaia_card_media    = (string) get_post_meta( $ggaia_card_id, 'voice_media', true );
$ggaia_card_duration = (string) get_post_meta( $ggaia_card_id, 'voice_duration', true );
$ggaia_card_link     = get_permalink( $ggaia_card_id );
$ggaia_card_route_k  = 'provider';

if ( $ggaia_card_terms ) {
	foreach ( $ggaia_card_terms as $ggaia_route_term ) {
		if ( false !== strpos( $ggaia_route_term->slug, 'implementer' ) ) {
			$ggaia_card_route_k = 'implementer';
		}
	}
}
?>
<article class="winner" data-route="<?php echo esc_attr( $ggaia_card_route_k ); ?>">
	<small><?php echo esc_html( $ggaia_card_country ); ?></small>
	<h3><a href="<?php echo esc_url( $ggaia_card_link ); ?>"><?php echo esc_html( get_the_title( $ggaia_card_id ) ); ?></a></h3>
	<?php
	$ggaia_card_voice_label = 'video' === $ggaia_card_media
		? trim( __( 'Watch video', 'ggaia' ) . ( $ggaia_card_duration ? ' · ' . $ggaia_card_duration : '' ) )
		: __( 'Read statement', 'ggaia' );

	if ( 'home' !== $ggaia_card['variant'] && $ggaia_card['listen'] && $ggaia_card_voice ) :
		?>
		<p class="listen"><a href="<?php echo esc_url( $ggaia_card_link . '#voices' ); ?>"><?php echo esc_html( $ggaia_card_voice_label ); ?></a></p>
	<?php endif; ?>
	<p><?php echo esc_html( $ggaia_card_recog ); ?></p>
	<?php if ( 'home' === $ggaia_card['variant'] ) : ?>
		<?php if ( $ggaia_card_voice ) : ?>
			<a class="under" href="<?php echo esc_url( $ggaia_card_link . '#voices' ); ?>"><?php echo esc_html( $ggaia_card_voice_label ); ?></a>
		<?php endif; ?>
	<?php else : ?>
		<span><?php echo esc_html( $ggaia_card_route ); ?></span>
	<?php endif; ?>
</article>
