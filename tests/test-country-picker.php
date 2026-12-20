<?php
/**
 * Country picker: the list, the form contract, and how the script is loaded.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

/**
 * Country names shipped in the picker script.
 *
 * @return string[]
 */
function ggaia_test_country_names(): array {
	$js = (string) file_get_contents( GGAIA_DIR . '/assets/js/country-picker.js' );
	if ( ! preg_match( '/const COUNTRIES = Object\.freeze\(\[(.*?)\n  \]\)/s', $js, $block ) ) {
		throw new RuntimeException( 'COUNTRIES list not found in country-picker.js' );
	}

	if ( ! preg_match_all( '/\'([^\']+)\'|"([^"]+)"/', $block[1], $rows, PREG_SET_ORDER ) ) {
		throw new RuntimeException( 'no country names in COUNTRIES list' );
	}

	$names = array();
	foreach ( $rows as $row ) {
		$names[] = '' !== $row[1] ? $row[1] : $row[2];
	}

	return $names;
}

test(
	'country picker: list includes the names the form already uses',
	static function () {
		$names = ggaia_test_country_names();

		assert_true( count( $names ) >= 190, 'expected a full country list' );
		assert_true( in_array( 'United Arab Emirates', $names, true ) );
		assert_true( in_array( 'United Kingdom', $names, true ) );
		assert_true( in_array( 'United States', $names, true ) );
		assert_true( in_array( 'Egypt', $names, true ) );
		assert_true( in_array( "Côte d'Ivoire", $names, true ) );
	}
);

test(
	'country picker: list has unique names',
	static function () {
		$names  = ggaia_test_country_names();
		$unique = array_values( array_unique( $names ) );
		assert_same( $names, $unique, 'duplicate country names' );
	}
);

test(
	'country picker: named field stays a required country input on the label',
	static function () {
		$template = (string) file_get_contents( GGAIA_DIR . '/page-templates/template-entry.php' );

		assert_true( (bool) preg_match( '/<label for="country-search">.*<input required name="country"/s', $template ) );
		assert_contains( 'id="country-search"', $template );
		assert_contains( 'id="country-list"', $template );
		assert_true( (bool) preg_match( '/<input id="country-search"[^>]*class="country-search"/', $template ) );
		assert_false( (bool) preg_match( '/<input id="country-search"[^>]*\sname=/', $template ), 'search field must not have a name' );
	}
);

test(
	'country picker: entry.js still reads the named field by name and value',
	static function () {
		$js = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry.js' );

		assert_contains( "all('#entry [name]')", $js );
		assert_contains( 'x.value=store(x)[x.name]||\'\'', $js );
		assert_contains( 'x.required&&!x.value.trim()', $js );
	}
);

test(
	'country picker: submit and payment still read country from the named field',
	static function () {
		$submit  = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-submit.js' );
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );

		assert_contains( "country: common.country || value('country')", $submit );
		assert_contains( "country: common.country || value('country')", $payment );
		assert_contains( 'form.elements.namedItem(name)', $submit );
		assert_contains( 'form.elements.namedItem(name)', $payment );
	}
);

test(
	'country picker: script loads before entry.js on the entry page',
	static function () {
		$php = (string) file_get_contents( GGAIA_DIR . '/inc/entry.php' );

		assert_contains( "'ggaia-country-picker'", $php );
		assert_contains( "ggaia_asset( 'js/country-picker.js' )", $php );
		assert_contains( "array( 'ggaia-country-picker' )", $php );
	}
);
