<?php
/**
 * The fee card used on the home page and on How to enter.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

$ggaia_fees = array(
	__( 'Early entry', 'ggaia' )              => ggaia_cycle( 'fee_early' ),
	__( 'Standard entry', 'ggaia' )           => ggaia_cycle( 'fee_standard' ),
	__( 'Each additional project', 'ggaia' )  => ggaia_cycle( 'fee_additional' ),
	__( 'Three-project package', 'ggaia' )    => ggaia_cycle( 'fee_package' ),
);
?>
<div class="prices"><h3><?php esc_html_e( 'Entry fees · USD', 'ggaia' ); ?></h3>
	<dl>
		<?php foreach ( $ggaia_fees as $ggaia_label => $ggaia_amount ) : ?>
			<div><dt><?php echo esc_html( $ggaia_label ); ?></dt><dd>$<?php echo esc_html( number_format_i18n( (float) $ggaia_amount ) ); ?></dd></div>
		<?php endforeach; ?>
	</dl>
	<p><?php esc_html_e( 'Pay online only. Fees are non-refundable once paid.', 'ggaia' ); ?></p>
	<a href="<?php echo esc_url( home_url( '/application-process/#fees' ) ); ?>"><?php esc_html_e( 'View fees and deadlines', 'ggaia' ); ?></a>
</div>
