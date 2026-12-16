<?php
/**
 * The four cycle dates as the design's ordered list. The section around it
 * (headline, calendar link, deadline note) stays in the page content.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_dates = ggaia_key_dates();

if ( ! $ggaia_dates ) {
	return;
}
?>
<ol class="milestones" aria-label="<?php echo esc_attr( ggaia_cycle( 'cycle_year' ) . ' award calendar' ); ?>">
	<?php foreach ( $ggaia_dates as $ggaia_date ) : ?>
		<?php
		$ggaia_stamp = (string) $ggaia_date['date'];
		$ggaia_label = (string) $ggaia_date['label'];

		if ( '' === $ggaia_stamp ) {
			continue;
		}

		// Deadlines carry a time in the design; the rest are dates.
		$ggaia_datetime = false !== stripos( $ggaia_label, 'deadline' ) ? $ggaia_stamp . 'T23:59:00Z' : $ggaia_stamp;
		$ggaia_display  = date_i18n( 'j F', strtotime( $ggaia_stamp ) );
		?>
		<li>
			<time datetime="<?php echo esc_attr( $ggaia_datetime ); ?>"><?php echo esc_html( $ggaia_display ); ?></time>
			<span><?php echo esc_html( $ggaia_label ); ?></span>
		</li>
	<?php endforeach; ?>
</ol>
