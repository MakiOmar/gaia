<?php
/**
 * Fees: the numbers that cost the entrant money if they are wrong.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'fee: one project in the early period is the early fee',
	static function () {
		stub_reset();
		assert_same( 549, ggaia_entry_total( 1, true ) );
	}
);

test(
	'fee: one project in the standard period is the standard fee',
	static function () {
		stub_reset();
		assert_same( 599, ggaia_entry_total( 1, false ) );
	}
);

test(
	'fee: a second project adds the additional-project fee',
	static function () {
		stub_reset();
		assert_same( 1048, ggaia_entry_total( 2, true ) );
		assert_same( 1098, ggaia_entry_total( 2, false ) );
	}
);

test(
	'fee: three projects switch to the package price',
	static function () {
		stub_reset();
		assert_same( 1499, ggaia_entry_total( 3, true ) );
		assert_same( 1499, ggaia_entry_total( 3, false ) );
	}
);

test(
	'fee: a fourth project adds the additional fee on top of the package',
	static function () {
		stub_reset();
		assert_same( 1998, ggaia_entry_total( 4, true ) );
	}
);

test(
	'fee: the feedback report is added per project that asks for it',
	static function () {
		stub_reset();
		assert_same( 848, ggaia_entry_total( 1, true, 1 ) );
		assert_same( 2097, ggaia_entry_total( 3, true, 2 ) );
	}
);

test(
	'fee: zero projects is charged as one, never as free',
	static function () {
		stub_reset();
		assert_same( 549, ggaia_entry_total( 0, true ) );
	}
);

test(
	'fee: a changed fee in the settings changes the total',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'fee_early' => 600 ) ) );
		assert_same( 600, ggaia_entry_total( 1, true ) );
	}
);
