<?php
/**
 * Global footer: five-column directory plus the legal row.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;
?>
<footer>
	<div class="directory">
		<?php
		if ( has_nav_menu( 'footer' ) ) {
			wp_nav_menu(
				array(
					'theme_location' => 'footer',
					'container'      => false,
					'depth'          => 2,
					'items_wrap'     => '%3$s',
					'walker'         => new GGAIA_Footer_Walker(),
					'fallback_cb'    => false,
				)
			);
		} else {
			ggaia_footer_menu_fallback();
		}
		?>
	</div>

	<div class="legal">
		<?php
		// The legal line. It names the award and reserves rights; the design's
		// "Private preview" placeholder is gone.
		?>
		<span><?php echo esc_html( sprintf( /* translators: 1: award name. */ __( '%1$s · All rights reserved', 'ggaia' ), get_bloginfo( 'name' ) ) ); ?></span>
		<a href="<?php echo esc_url( home_url( '/terms-and-conditions/' ) ); ?>"><?php esc_html_e( 'Terms & conditions', 'ggaia' ); ?></a>
		<a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>"><?php esc_html_e( 'Privacy policy', 'ggaia' ); ?></a>
		<a href="<?php echo esc_url( ggaia_cycle( 'linkedin_url' ) ); ?>"><?php esc_html_e( 'LinkedIn', 'ggaia' ); ?> <span aria-hidden="true">↗</span></a>
	</div>
</footer>
