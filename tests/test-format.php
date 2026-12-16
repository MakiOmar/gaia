<?php
/**
 * Dates, cycle wording and the calendar file.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'date: ACF Ymd becomes Y-m-d',
	static function () {
		stub_reset();
		assert_same( '2027-03-31', ggaia_normalize_date( '20270331' ) );
	}
);

test(
	'date: an already normalised date is left alone',
	static function () {
		stub_reset();
		assert_same( '2027-03-31', ggaia_normalize_date( '2027-03-31' ) );
	}
);

test(
	'date: a date that does not exist is refused',
	static function () {
		stub_reset();
		assert_same( '', ggaia_normalize_date( '2027-02-31' ) );
	}
);

test(
	'date: a slashed date is refused rather than guessed',
	static function () {
		stub_reset();
		assert_same( '', ggaia_normalize_date( '31/03/2027' ) );
	}
);

test(
	'date: empty stays empty',
	static function () {
		stub_reset();
		assert_same( '', ggaia_normalize_date( '' ) );
	}
);

/**
 * Six cycle terms, named as the site names them.
 */
function stub_six_cycles(): void {
	stub_reset();

	foreach ( array( '2022', '2023', '2024', '2025', '2026', '2027' ) as $year ) {
		$term       = new stdClass();
		$term->name = $year;
		$term->slug = $year;
		$GLOBALS['ggaia_stub']['terms'][] = $term;
	}
}

test(
	'cycle: the first five cycles read as ordinal words',
	static function () {
		stub_six_cycles();

		assert_same( 'first', ggaia_cycle_ordinal( '2022' ) );
		assert_same( 'second', ggaia_cycle_ordinal( '2023' ) );
		assert_same( 'third', ggaia_cycle_ordinal( '2024' ) );
		assert_same( 'fourth', ggaia_cycle_ordinal( '2025' ) );
		assert_same( 'fifth', ggaia_cycle_ordinal( '2026' ) );
	}
);

test(
	'cycle: a sixth cycle has no ordinal word',
	static function () {
		stub_six_cycles();
		assert_same( '', ggaia_cycle_ordinal( '2027' ) );
	}
);

test(
	'cycle: the lead sentence uses the ordinal word where there is one',
	static function () {
		stub_six_cycles();
		assert_contains( 'fifth cycle', ggaia_cycle_lead( '2026' ) );
	}
);

test(
	'cycle: the lead sentence falls back to the number for a sixth cycle',
	static function () {
		stub_six_cycles();
		assert_contains( 'Cycle 6', ggaia_cycle_lead( '2027' ) );
	}
);

test(
	'ics: a short line is not folded',
	static function () {
		$line = 'SUMMARY:' . str_repeat( 'a', 20 );
		assert_same( $line, ggaia_ics_fold( $line ) );
	}
);

test(
	'ics: a line of exactly 75 octets is left whole',
	static function () {
		$line = str_repeat( 'a', 75 );
		assert_same( $line, ggaia_ics_fold( $line ) );
		assert_same( 75, strlen( ggaia_ics_fold( $line ) ) );
	}
);

test(
	'ics: a longer line is folded at 75 octets with a leading space',
	static function () {
		$folded = ggaia_ics_fold( str_repeat( 'a', 100 ) );
		$parts  = explode( "\r\n", $folded );

		assert_same( 2, count( $parts ) );
		assert_same( 75, strlen( $parts[0] ) );
		assert_same( ' ', substr( $parts[1], 0, 1 ) );

		foreach ( $parts as $part ) {
			assert_true( strlen( $part ) <= 75, 'every folded line is 75 octets or fewer' );
		}
	}
);

test(
	'ics: a multi-byte character on the fold boundary is not split',
	static function () {
		// 74 ASCII bytes then an accented letter: the 75th octet is mid-character.
		$folded = ggaia_ics_fold( 'DESCRIPTION:' . str_repeat( 'a', 62 ) . 'é' . str_repeat( 'b', 40 ) );

		if ( function_exists( 'mb_check_encoding' ) ) {
			assert_true( mb_check_encoding( $folded, 'UTF-8' ), 'the folded line is still valid UTF-8' );
		}

		foreach ( explode( "\r\n", $folded ) as $part ) {
			assert_true( strlen( $part ) <= 75, 'every folded line is 75 octets or fewer' );
		}
	}
);
