<?php
/**
 * A winner profile: banner, optional voice section, award record.
 *
 * The voice section only renders when voice_enabled is on, so a record without
 * one has no empty heading and no stray markup (plan 12.1).
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	$ggaia_id     = get_the_ID();
	$ggaia_cycles = wp_get_post_terms( $ggaia_id, 'cycle' );
	$ggaia_cycles = is_array( $ggaia_cycles ) ? $ggaia_cycles : array();
	$ggaia_year   = $ggaia_cycles ? $ggaia_cycles[0]->name : '';
	$ggaia_recog    = (string) get_post_meta( $ggaia_id, 'award_recognition', true );
	$ggaia_country  = (string) get_post_meta( $ggaia_id, 'award_country', true );
	$ggaia_routes   = wp_get_post_terms( $ggaia_id, 'entry_route', array( 'fields' => 'names' ) );
	$ggaia_route    = is_array( $ggaia_routes ) && $ggaia_routes ? $ggaia_routes[0] : '';
	$ggaia_voice    = get_post_meta( $ggaia_id, 'voice_enabled', true );
	$ggaia_media    = (string) get_post_meta( $ggaia_id, 'voice_media', true );
	$ggaia_cycle_link = $ggaia_cycles ? get_term_link( (int) $ggaia_cycles[0]->term_id, 'cycle' ) : '';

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
					'label' => __( 'Winners', 'ggaia' ),
					'url'   => get_post_type_archive_link( 'winner' ),
				),
				array(
					'label' => get_the_title(),
					'url'   => '',
				),
			),
		)
	);

	get_template_part(
		'parts/components/page-banner',
		null,
		array(
			'kicker' => sprintf( /* translators: %s: cycle year. */ __( 'Winner · %s', 'ggaia' ), $ggaia_year ),
			'title'  => get_the_title(),
			'lead'   => $ggaia_recog,
		)
	);

	// The block only renders when there is something to show. A winner with the toggle
	// on but no video source and no statement gets no empty player and no empty section.
	$ggaia_statement = trim( (string) get_post_meta( $ggaia_id, 'voice_statement', true ) );
	$ggaia_has_media = 'statement' === $ggaia_media
		? '' !== $ggaia_statement
		: '' !== ggaia_media_url( get_post_meta( $ggaia_id, 'voice_video_file', true ) ) || '' !== trim( (string) get_post_meta( $ggaia_id, 'voice_video_url', true ) );

	if ( $ggaia_voice && $ggaia_has_media ) :
		$ggaia_person   = (string) get_post_meta( $ggaia_id, 'voice_person_name', true );
		$ggaia_role     = (string) get_post_meta( $ggaia_id, 'voice_person_role', true );
		$ggaia_credit   = trim( (string) get_post_meta( $ggaia_id, 'voice_credit', true ) );

		if ( '' === $ggaia_credit ) {
			$ggaia_credit = trim( implode( ' · ', array_filter( array( $ggaia_person, $ggaia_role ) ) ) );
		}
		$ggaia_poster   = (int) get_post_meta( $ggaia_id, 'voice_poster', true );
		// The media fields accept either an attachment ID (what the admin's file picker
		// stores) or a full URL (what the original import wrote), so a record saved from
		// either side still plays.
		$ggaia_video    = ggaia_media_url( get_post_meta( $ggaia_id, 'voice_video_file', true ) );
		$ggaia_url      = (string) get_post_meta( $ggaia_id, 'voice_video_url', true );
		$ggaia_captions = ggaia_media_url( get_post_meta( $ggaia_id, 'voice_captions', true ) );
		// Stored attachment URLs can carry the scheme they were written with; the page is
		// https, so the media URLs are matched to the request or the browser blocks them
		// as mixed content.
		$ggaia_source   = set_url_scheme( $ggaia_video ? $ggaia_video : $ggaia_url );
		?>
		<section id="voices" class="message">
			<p class="kicker"><?php echo esc_html( mb_strtoupper( sprintf( /* translators: %s: cycle year. */ __( 'In their own words · %s', 'ggaia' ), $ggaia_year ) ) ); ?></p>
			<h2><?php echo esc_html( 'statement' === $ggaia_media ? __( 'Winner statement', 'ggaia' ) : __( 'Video message', 'ggaia' ) ); ?></h2>
			<?php if ( $ggaia_credit ) : ?>
				<p><?php echo esc_html( $ggaia_credit ); ?></p>
			<?php endif; ?>
			<?php if ( 'statement' === $ggaia_media ) : ?>
				<?php echo wp_kses_post( $ggaia_statement ); ?>
			<?php else : ?>
				<video preload="none" controls playsinline aria-label="<?php echo esc_attr( get_the_title() ); ?>"<?php echo $ggaia_poster ? ' poster="' . esc_url( (string) wp_get_attachment_image_url( $ggaia_poster, 'full' ) ) . '"' : ''; ?> src="<?php echo esc_url( $ggaia_source ); ?>">
					<?php if ( $ggaia_captions ) : ?>
						<track kind="captions" src="<?php echo esc_url( set_url_scheme( $ggaia_captions ) ); ?>" srclang="en" label="English" default>
					<?php endif; ?>
				</video>
				<?php $ggaia_transcript = (string) get_post_meta( $ggaia_id, 'voice_transcript', true ); ?>
				<?php if ( $ggaia_transcript ) : ?>
					<details><summary><?php esc_html_e( 'Read transcript', 'ggaia' ); ?></summary><?php echo wp_kses_post( $ggaia_transcript ); ?></details>
				<?php endif; ?>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<section>
		<h2><?php esc_html_e( 'Award record', 'ggaia' ); ?></h2>
		<div class="row"><h3><?php esc_html_e( 'Award year', 'ggaia' ); ?></h3><div><?php echo esc_html( $ggaia_year ); ?></div></div>
		<div class="row"><h3><?php esc_html_e( 'Country', 'ggaia' ); ?></h3><div><?php echo esc_html( $ggaia_country ); ?></div></div>
		<?php if ( $ggaia_route ) : ?>
			<div class="row"><h3><?php esc_html_e( 'Route', 'ggaia' ); ?></h3><div><?php echo esc_html( $ggaia_route ); ?></div></div>
		<?php endif; ?>
		<div class="row"><h3><?php esc_html_e( 'Recognition', 'ggaia' ); ?></h3><div><?php echo esc_html( $ggaia_recog ); ?></div></div>
		<?php
		get_template_part(
			'parts/components/cta-end',
			null,
			array(
				'primary_label' => sprintf( /* translators: %s: cycle year. */ __( 'View %s winners', 'ggaia' ), $ggaia_year ),
				'primary_url'   => is_string( $ggaia_cycle_link ) ? $ggaia_cycle_link : get_post_type_archive_link( 'winner' ),
				'under_label'   => __( 'All winners', 'ggaia' ),
				'under_url'     => get_post_type_archive_link( 'winner' ),
			)
		);
		?>
	</section>
	<?php
endwhile;

get_footer();
