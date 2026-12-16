<?php
/**
 * The weighted rubric. The design builds the bar and the legend in JavaScript;
 * here they are server rendered with the same markup and colours, so the page is
 * complete without JavaScript.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_criteria = ggaia_criteria();

if ( ! $ggaia_criteria ) {
	return;
}

$ggaia_shades = array( '#ff93c7', '#ffc28a', '#b8acf9', '#81d7f6', '#9de4c9' );
?>
<div class="score-layout">
	<aside class="score-view" aria-labelledby="weights-title">
		<h3 id="weights-title"><?php esc_html_e( 'What judges look for', 'ggaia' ); ?></h3>
		<div class="weight-bar" aria-hidden="true">
			<?php foreach ( $ggaia_criteria as $ggaia_index => $ggaia_criterion ) : ?>
				<span style="flex:<?php echo esc_attr( (string) (int) get_post_meta( $ggaia_criterion->ID, 'weight', true ) ); ?>;--chip:<?php echo esc_attr( $ggaia_shades[ $ggaia_index % 5 ] ); ?>"></span>
			<?php endforeach; ?>
		</div>
		<ul class="key-weights">
			<?php foreach ( $ggaia_criteria as $ggaia_index => $ggaia_criterion ) : ?>
				<?php
				$ggaia_weight = (int) get_post_meta( $ggaia_criterion->ID, 'weight', true );
				$ggaia_anchor = sanitize_title( get_the_title( $ggaia_criterion ) );
				?>
				<li style="--chip:<?php echo esc_attr( $ggaia_shades[ $ggaia_index % 5 ] ); ?>">
					<a href="#<?php echo esc_attr( $ggaia_anchor ); ?>"><?php echo esc_html( get_the_title( $ggaia_criterion ) ); ?><strong><?php echo esc_html( $ggaia_weight . '%' ); ?></strong></a>
				</li>
			<?php endforeach; ?>
		</ul>
	</aside>
	<div class="rubric" aria-label="<?php esc_attr_e( 'Judging questions', 'ggaia' ); ?>">
		<?php foreach ( $ggaia_criteria as $ggaia_criterion ) : ?>
			<?php $ggaia_anchor = sanitize_title( get_the_title( $ggaia_criterion ) ); ?>
			<div id="<?php echo esc_attr( $ggaia_anchor ); ?>" tabindex="-1"><strong><?php echo esc_html( (int) get_post_meta( $ggaia_criterion->ID, 'weight', true ) . '%' ); ?></strong><h3><?php echo esc_html( get_the_title( $ggaia_criterion ) ); ?></h3><p><?php echo esc_html( (string) get_post_meta( $ggaia_criterion->ID, 'description', true ) ); ?></p></div>
		<?php endforeach; ?>
	</div>
</div>
