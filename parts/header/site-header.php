<?php
/**
 * Global header: brand, primary navigation, entry button, mobile toggle.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;
?>
<header>
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: site name. */ __( '%s home', 'ggaia' ), get_bloginfo( 'name' ) ) ); ?>">
		<img src="<?php echo esc_url( ggaia_asset( 'img/brand.webp' ) ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" width="263" height="40" decoding="async">
	</a>

	<button id="toggle" type="button" aria-expanded="false" aria-controls="menu"><?php esc_html_e( 'Menu', 'ggaia' ); ?> <span aria-hidden="true">☰</span></button>

	<nav id="menu" aria-label="<?php esc_attr_e( 'Main navigation', 'ggaia' ); ?>">
		<?php
		if ( has_nav_menu( 'primary' ) ) {
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'depth'          => 2,
					'items_wrap'     => '%3$s',
					'walker'         => new GGAIA_Nav_Walker(),
					'fallback_cb'    => false,
				)
			);
		} else {
			ggaia_primary_menu_fallback();
		}
		?>
	</nav>

	<a class="primary" href="<?php echo esc_url( ggaia_entry_url() ); ?>"><?php echo esc_html( ggaia_entry_label() ); ?></a>
</header>
