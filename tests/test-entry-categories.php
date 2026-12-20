<?php
/**
 * Entry form category list: readable names and route membership from the taxonomy.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

/**
 * A category post the form helper can read.
 *
 * @param int    $id         Post ID.
 * @param string $slug       Category slug.
 * @param string $title      Stored title.
 * @param string $route_slug entry_route term slug, empty to leave untagged.
 */
function stub_form_category( int $id, string $slug, string $title, string $route_slug ): void {
	$GLOBALS['ggaia_stub']['posts'][] = (object) array(
		'ID'         => $id,
		'post_name'  => $slug,
		'post_title' => $title,
	);
	$GLOBALS['ggaia_stub']['meta'][ $id ]['post_name']  = $slug;
	$GLOBALS['ggaia_stub']['meta'][ $id ]['post_title'] = $title;

	if ( '' !== $route_slug ) {
		$GLOBALS['ggaia_stub']['meta'][ $id ]['terms_entry_route'] = array(
			(object) array( 'slug' => $route_slug ),
		);
	}
}

test(
	'form categories: ampersands in the title stay ampersands',
	static function () {
		stub_reset();
		stub_form_category( 1, 'products-platforms', 'Generative AI Products &#038; Platforms', 'solution-providers' );

		$list = ggaia_entry_form_categories();

		assert_same( 1, count( $list ) );
		assert_same( 'products-platforms', $list[0][0] );
		assert_same( 'Generative AI Products & Platforms', $list[0][1] );
		assert_same( 'Solution providers', $list[0][2] );
	}
);

test(
	'form categories: a fourth solution-providers category stays on that route',
	static function () {
		stub_reset();
		stub_form_category( 1, 'products-platforms', 'Products & Platforms', 'solution-providers' );
		stub_form_category( 2, 'agents-workflow-automation', 'Agents', 'solution-providers' );
		stub_form_category( 3, 'infrastructure-security-trust', 'Infrastructure', 'solution-providers' );
		stub_form_category( 4, 'new-solution-category', 'A fourth solution', 'solution-providers' );
		stub_form_category( 5, 'operations-knowledge', 'Operations', 'implementers' );

		$list = ggaia_entry_form_categories();
		$by_slug = array();
		foreach ( $list as $row ) {
			$by_slug[ $row[0] ] = $row[2];
		}

		assert_same( 'Solution providers', $by_slug['new-solution-category'] );
		assert_same( 'Implementers', $by_slug['operations-knowledge'] );
		assert_same( 5, count( $list ) );
	}
);

test(
	'form categories: creators and untagged categories are not offered',
	static function () {
		stub_reset();
		stub_form_category( 1, 'products-platforms', 'Products', 'solution-providers' );
		stub_form_category( 2, 'a-creator-category', 'A creator work', 'creators' );
		stub_form_category( 3, 'orphan-category', 'No route', '' );

		$list = ggaia_entry_form_categories();

		assert_same( 1, count( $list ) );
		assert_same( 'products-platforms', $list[0][0] );
	}
);

test(
	'entry.js: category route comes from the list, not from position',
	static function () {
		$js = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry.js' );

		assert_false( (bool) preg_match( '/route=i=>i<3/', $js ), 'positional route helper is still in entry.js' );
		assert_contains( 'catRoute=c=>cat(c)?.[2]||\'\'', $js );
		assert_contains( 'if(routeLabel===el(\'route\').value)', $js );
	}
);

test(
	'form categories: tags in the title are stripped',
	static function () {
		stub_reset();
		stub_form_category( 1, 'products-platforms', 'Products <b>and</b> Platforms', 'solution-providers' );

		$list = ggaia_entry_form_categories();

		assert_same( 1, count( $list ) );
		assert_same( 'Products and Platforms', $list[0][1] );
	}
);

test(
	'category label: snapshot wins, empty snapshot keeps the slug',
	static function () {
		assert_same( 'Generative AI Products & Platforms', ggaia_entry_category_label( 'products-platforms', 'Generative AI Products & Platforms' ) );
		assert_same( 'products-platforms', ggaia_entry_category_label( 'products-platforms', '' ) );
		assert_same( 'products-platforms', ggaia_entry_category_label( 'products-platforms' ) );
	}
);

test(
	'admin list and notification email show the category snapshot',
	static function () {
		$php = (string) file_get_contents( GGAIA_DIR . '/inc/submissions.php' );

		assert_contains( 'category_name varchar(190)', $php );
		assert_contains( "'category_name' => (string) ( \$valid['category_name'] ?? '' )", $php );
		assert_contains( 'ggaia_entry_category_label(', $php );
		assert_contains( '(string) $row[\'category\'], (string) ( $row[\'category_name\'] ?? \'\' )', $php );
		assert_contains( '(string) ( $project[\'category\'] ?? \'\' ),', $php );
		assert_contains( '(string) ( $project[\'category_name\'] ?? \'\' )', $php );
	}
);
