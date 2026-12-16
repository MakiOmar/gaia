<?php
/**
 * Navigation walker and the no-menu fallback.
 *
 * The design's header item is a link plus a separate disclosure button, with the
 * submenu in its own panel:
 *
 *   <div class="group"><a>The award</a><button class="expand" aria-expanded="false">⌄</button>
 *     <div class="submenu" hidden>…</div></div>
 *
 * That is deliberate (9.9 of the plan): a hover menu would lose the keyboard path,
 * so the walker prints the button rather than collapsing the two controls.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Walks a menu into the design's header markup.
 */
class GGAIA_Nav_Walker extends Walker_Nav_Menu {

	/**
	 * Open a submenu panel.
	 *
	 * @param string   $output Output, by reference.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 */
	public function start_lvl( &$output, $depth = 0, $args = null ) {
		$output .= 0 === $depth ? '<div class="submenu" hidden>' : '<div class="submenu">';
	}

	/**
	 * Close a submenu panel.
	 *
	 * @param string   $output Output, by reference.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 */
	public function end_lvl( &$output, $depth = 0, $args = null ) {
		$output .= '</div>';
	}

	/**
	 * One item.
	 *
	 * @param string   $output Output, by reference.
	 * @param WP_Post  $item   Menu item.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 * @param int      $id     Item id.
	 */
	public function start_el( &$output, $item, $depth = 0, $args = null, $id = 0 ) {
		$classes      = array_filter( (array) $item->classes );
		$has_children = in_array( 'menu-item-has-children', $classes, true );
		$is_current   = in_array( 'current-menu-item', $classes, true )
			|| in_array( 'current-menu-parent', $classes, true )
			|| in_array( 'current-menu-ancestor', $classes, true );

		$link  = '<a href="' . esc_url( $item->url ) . '"';
		$link .= $is_current ? ' aria-current="page"' : '';
		$link .= '>' . esc_html( $item->title ) . '</a>';

		if ( 0 === $depth ) {
			$output .= '<div class="group' . ( $is_current ? ' current' : '' ) . '">' . $link;

			if ( $has_children ) {
				$output .= sprintf(
					'<button class="expand" type="button" aria-label="%1$s" aria-expanded="false" aria-controls="%2$s">%3$s</button>',
					esc_attr( sprintf( /* translators: %s: menu item title. */ __( '%s menu', 'ggaia' ), wp_strip_all_tags( $item->title ) ) ),
					esc_attr( 'submenu-' . (int) $item->ID ),
					'<span aria-hidden="true">⌄</span>'
				);
			}

			return;
		}

		$output .= $link;
	}

	/**
	 * Close a top-level group.
	 *
	 * @param string   $output Output, by reference.
	 * @param WP_Post  $item   Menu item.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 */
	public function end_el( &$output, $item, $depth = 0, $args = null ) {
		if ( 0 === $depth ) {
			$output .= '</div>';
		}
	}
}

/**
 * The design's own navigation, printed when no menu is assigned to the primary
 * location yet. Editors replace it by assigning a menu in Appearance → Menus
 * (phase 10 of the plan); until then the shell still renders the real structure.
 */
function ggaia_primary_menu_fallback(): void {
	$groups = array(
		array(
			'label' => __( 'The award', 'ggaia' ),
			'url'   => '/about/',
			'items' => array(
				array( __( 'About the award', 'ggaia' ), '/about/' ),
				array( __( 'Why enter', 'ggaia' ), '/benefits-for-winners/' ),
				array( __( 'Contact', 'ggaia' ), '/contact/' ),
			),
		),
		array(
			'label' => __( 'Categories', 'ggaia' ),
			'url'   => '/award-categories/',
			'items' => array(
				array( __( 'All categories', 'ggaia' ), '/award-categories/' ),
				array( __( 'Solution providers', 'ggaia' ), '/award-categories/#provider' ),
				array( __( 'Implementers', 'ggaia' ), '/award-categories/#implementer' ),
			),
		),
		array(
			'label' => __( 'How to enter', 'ggaia' ),
			'url'   => '/application-process/',
			'items' => array(
				array( __( 'Entry guide', 'ggaia' ), '/application-process/' ),
				array( __( 'Eligibility', 'ggaia' ), '/application-process/#eligibility' ),
				array( __( 'Entry fees', 'ggaia' ), '/application-process/#fees' ),
				array( __( 'Key dates', 'ggaia' ), '/application-process/#dates' ),
				array( __( 'FAQs', 'ggaia' ), '/faqs/' ),
			),
		),
		array(
			'label' => __( 'Judging', 'ggaia' ),
			'url'   => '/award-criteria/',
			'items' => array(
				array( __( 'Criteria & weights', 'ggaia' ), '/award-criteria/' ),
				array( __( 'Selection process', 'ggaia' ), '/award-criteria/#process' ),
			),
		),
		array(
			'label' => __( 'Winners', 'ggaia' ),
			'url'   => '/winners/',
			'items' => array(
				array( __( 'All winners', 'ggaia' ), '/winners/' ),
				...ggaia_cycle_menu_links(),
			),
		),
	);

	foreach ( $groups as $group ) {
		$is_current = ggaia_is_current_url( home_url( $group['url'] ) );
		printf(
			'<div class="group%1$s"><a href="%2$s"%3$s>%4$s</a><button class="expand" type="button" aria-label="%5$s" aria-expanded="false"><span aria-hidden="true">⌄</span></button><div class="submenu" hidden>',
			$is_current ? ' current' : '',
			esc_url( home_url( $group['url'] ) ),
			$is_current ? ' aria-current="page"' : '',
			esc_html( $group['label'] ),
			esc_attr( sprintf( /* translators: %s: menu item title. */ __( '%s menu', 'ggaia' ), $group['label'] ) )
		);

		foreach ( $group['items'] as $item ) {
			printf( '<a href="%1$s">%2$s</a>', esc_url( home_url( $item[1] ) ), esc_html( $item[0] ) );
		}

		echo '</div></div>';
	}
}

/**
 * Footer directory columns, used when no menu is assigned to the footer location.
 */
function ggaia_footer_menu_fallback(): void {
	$columns = array(
		__( 'The award', 'ggaia' )   => array(
			array( __( 'About the award', 'ggaia' ), '/about/' ),
			array( __( 'Why enter', 'ggaia' ), '/benefits-for-winners/' ),
			array( __( 'Contact', 'ggaia' ), '/contact/' ),
		),
		__( 'Categories', 'ggaia' )  => array(
			array( __( 'All categories', 'ggaia' ), '/award-categories/' ),
			array( __( 'Solution providers', 'ggaia' ), '/award-categories/#provider' ),
			array( __( 'Implementers', 'ggaia' ), '/award-categories/#implementer' ),
		),
		__( 'How to enter', 'ggaia' ) => array(
			array( __( 'Entry guide', 'ggaia' ), '/application-process/' ),
			array( __( 'Eligibility', 'ggaia' ), '/application-process/#eligibility' ),
			array( __( 'Entry fees', 'ggaia' ), '/application-process/#fees' ),
			array( __( 'Key dates', 'ggaia' ), '/application-process/#dates' ),
			array( __( 'FAQs', 'ggaia' ), '/faqs/' ),
		),
		__( 'Judging', 'ggaia' )     => array(
			array( __( 'Criteria & weights', 'ggaia' ), '/award-criteria/' ),
			array( __( 'Selection process', 'ggaia' ), '/award-criteria/#process' ),
		),
		__( 'Winners', 'ggaia' )     => array(
			array( __( 'All winners', 'ggaia' ), '/winners/' ),
			...ggaia_cycle_menu_links(),
		),
	);

	foreach ( $columns as $heading => $links ) {
		echo '<div><b>' . esc_html( $heading ) . '</b>';
		foreach ( $links as $link ) {
			printf( '<a href="%1$s">%2$s</a>', esc_url( home_url( $link[1] ) ), esc_html( $link[0] ) );
		}
		echo '</div>';
	}
}

/**
 * Walks the footer directory: one column per top-level item, children underneath.
 */
class GGAIA_Footer_Walker extends Walker_Nav_Menu {

	/**
	 * Footer columns need no list wrapper.
	 *
	 * @param string   $output Output, by reference.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 */
	public function start_lvl( &$output, $depth = 0, $args = null ) {}

	/**
	 * No list wrapper to close.
	 *
	 * @param string   $output Output, by reference.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 */
	public function end_lvl( &$output, $depth = 0, $args = null ) {}

	/**
	 * One footer link, or the column heading for a top-level item.
	 *
	 * @param string   $output Output, by reference.
	 * @param WP_Post  $item   Menu item.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 * @param int      $id     Item id.
	 */
	public function start_el( &$output, $item, $depth = 0, $args = null, $id = 0 ) {
		if ( 0 === $depth ) {
			$output .= '<div><b>' . esc_html( $item->title ) . '</b>';
			return;
		}

		$output .= sprintf(
			'<a href="%1$s"%2$s>%3$s</a>',
			esc_url( $item->url ),
			in_array( 'current-menu-item', (array) $item->classes, true ) ? ' aria-current="page"' : '',
			esc_html( $item->title )
		);
	}

	/**
	 * Close a footer column.
	 *
	 * @param string   $output Output, by reference.
	 * @param WP_Post  $item   Menu item.
	 * @param int      $depth  Depth.
	 * @param stdClass $args   Menu args.
	 */
	public function end_el( &$output, $item, $depth = 0, $args = null ) {
		if ( 0 === $depth ) {
			$output .= '</div>';
		}
	}
}

/**
 * One menu entry per cycle, newest first, built from the cycle terms.
 *
 * The design lists the four past cycles under Winners. Building them from the terms
 * means a new cycle appears in the menu without a code change.
 *
 * @return array[]
 */
function ggaia_cycle_menu_links(): array {
	$links = array();

	foreach ( array_reverse( ggaia_cycle_terms() ) as $term ) {
		$links[] = array(
			sprintf( /* translators: %s: cycle year. */ __( '%s winners', 'ggaia' ), $term->name ),
			'/winners/' . $term->name . '/',
		);
	}

	return $links;
}
