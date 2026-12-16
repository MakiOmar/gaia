<?php
/**
 * The early/standard decision and the entry window, at the exact boundaries.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

/**
 * Set the four dates the logic uses.
 */
function stub_cycle_dates(): void {
	stub_reset(
		array(
			'ggaia_cycle' => array(
				'entries_open'   => '2027-01-01',
				'early_deadline' => '2027-03-31',
				'final_deadline' => '2027-06-30',
			),
		)
	);
}

test(
	'early: 23:58 GMT on the deadline day is early',
	static function () {
		stub_cycle_dates();
		assert_true( ggaia_entry_is_early( strtotime( '2027-03-31 23:58:00 UTC' ) ) );
	}
);

test(
	'early: 23:59:59 GMT on the deadline day is still early',
	static function () {
		stub_cycle_dates();
		assert_true( ggaia_entry_is_early( strtotime( '2027-03-31 23:59:59 UTC' ) ) );
	}
);

test(
	'early: 00:00:30 GMT the next day is standard',
	static function () {
		stub_cycle_dates();
		assert_false( ggaia_entry_is_early( strtotime( '2027-04-01 00:00:30 UTC' ) ) );
	}
);

test(
	'early: a site timezone of UTC+4 does not move the boundary',
	static function () {
		stub_cycle_dates();
		$GLOBALS['ggaia_stub']['options']['gmt_offset'] = 4;

		assert_true( ggaia_entry_is_early( strtotime( '2027-03-31 23:59:59 UTC' ) ) );
		assert_false( ggaia_entry_is_early( strtotime( '2027-04-01 00:00:30 UTC' ) ) );
	}
);

test(
	'window: before the opening date it is closed and says so',
	static function () {
		stub_cycle_dates();
		$window = ggaia_entry_window( strtotime( '2026-12-31 12:00:00 UTC' ) );

		assert_false( $window['is_open'] );
		assert_same( 'before', $window['state'] );
	}
);

test(
	'window: at the opening instant it is open',
	static function () {
		stub_cycle_dates();
		$window = ggaia_entry_window( strtotime( '2027-01-01 00:00:00 UTC' ) );

		assert_true( $window['is_open'] );
		assert_same( 'open', $window['state'] );
	}
);

test(
	'window: the last second of the final deadline is still open',
	static function () {
		stub_cycle_dates();
		assert_true( ggaia_entry_window( strtotime( '2027-06-30 23:59:59 UTC' ) )['is_open'] );
	}
);

test(
	'window: after the final deadline it is closed and reports the closing state',
	static function () {
		stub_cycle_dates();
		$window = ggaia_entry_window( strtotime( '2027-07-01 00:00:30 UTC' ) );

		assert_false( $window['is_open'] );
		assert_same( 'after', $window['state'] );
	}
);

test(
	'window: the accept-entries filter can open a closed window',
	static function () {
		stub_cycle_dates();
		$GLOBALS['ggaia_stub']['filters']['ggaia_accept_entries'] = array(
			array( 'callback' => static fn( $open ) => true, 'priority' => 10, 'args' => 1 ),
		);

		assert_true( ggaia_entry_window( strtotime( '2026-12-31 12:00:00 UTC' ) )['is_open'] );
	}
);

test(
	'dates: a published key date role overrides the setting',
	static function () {
		stub_cycle_dates();
		$GLOBALS['ggaia_stub']['posts'] = array( 21 );
		$GLOBALS['ggaia_stub']['meta'][21] = array(
			'post_status' => 'publish',
			'role'        => 'entries_open',
			'date'        => '2027-02-15',
			'post_title'  => 'Entries open',
		);

		assert_same( '2027-02-15', ggaia_cycle( 'entries_open' ) );
	}
);

test(
	'dates: a draft key date role does not override the setting',
	static function () {
		stub_cycle_dates();
		$GLOBALS['ggaia_stub']['posts'] = array( 22 );
		$GLOBALS['ggaia_stub']['meta'][22] = array(
			'post_status' => 'draft',
			'role'        => 'entries_open',
			'date'        => '2027-02-15',
			'post_title'  => 'Draft open',
		);

		assert_same( '2027-01-01', ggaia_cycle( 'entries_open' ) );
	}
);
