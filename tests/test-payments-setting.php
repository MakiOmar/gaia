<?php
/**
 * Settings → Award cycle: the take-payments checkbox.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_sanitize_cycle' ) ) {
	require_once GGAIA_DIR . '/inc/settings.php';
}

/**
 * Test Stripe keys for the current mode, or clear them.
 */
function stub_payment_keys( bool $on = true ): void {
	if ( $on ) {
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_test_secret'] = array(
			array(
				'callback' => static function () {
					return 'sk_test_dummy';
				},
			),
		);
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_test_publishable'] = array(
			array(
				'callback' => static function () {
					return 'pk_test_dummy';
				},
			),
		);
		return;
	}

	unset(
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_test_secret'],
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_test_publishable'],
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_enable']
	);
}

test(
	'payments: off by default even when Stripe keys are present',
	static function () {
		stub_reset();
		stub_payment_keys( true );

		assert_false( ggaia_entry_payment_available() );

		stub_payment_keys( false );
	}
);

test(
	'payments: the checkbox plus keys turns the paid path on',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'payments_enabled' => '1' ) ) );
		stub_payment_keys( true );

		assert_true( ggaia_entry_payment_available() );

		stub_payment_keys( false );
	}
);

test(
	'payments: the checkbox without keys still stays off',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'payments_enabled' => '1' ) ) );
		stub_payment_keys( false );

		assert_false( ggaia_entry_payment_available() );
	}
);

test(
	'payments: the filter can turn the paid path on while the box is off',
	static function () {
		stub_reset();
		stub_payment_keys( true );
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_enable'] = array(
			array(
				'callback' => static function () {
					return true;
				},
			),
		);

		assert_true( ggaia_entry_payment_available() );

		stub_payment_keys( false );
	}
);

test(
	'payments: unticking is stored',
	static function () {
		stub_reset(
			array(
				'ggaia_cycle' => array(
					'payments_enabled' => '1',
					'cycle_year'       => '2027',
				),
			)
		);

		$clean = ggaia_sanitize_cycle( array( 'payments_enabled' => '' ) );

		assert_same( '', $clean['payments_enabled'] );
		assert_same( '2027', $clean['cycle_year'] );
	}
);

test(
	'payments: ticking is stored as 1',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'payments_enabled' => '' ) ) );

		$clean = ggaia_sanitize_cycle( array( 'payments_enabled' => '1' ) );

		assert_same( '1', $clean['payments_enabled'] );
	}
);

test(
	'payments: a save that omits the field keeps the stored value',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'payments_enabled' => '1' ) ) );

		$clean = ggaia_sanitize_cycle( array( 'cycle_year' => '2027' ) );

		assert_same( '1', $clean['payments_enabled'] );
	}
);

test(
	'payments: the settings screen has the checkbox',
	static function () {
		$html = (string) file_get_contents( GGAIA_DIR . '/inc/settings.php' );

		assert_contains( 'id="ggaia-payments-enabled"', $html );
		assert_contains( 'Take payments for entries', $html );
		assert_contains( 'name="ggaia_cycle[payments_enabled]"', $html );
		assert_contains( 'type="hidden" name="ggaia_cycle[payments_enabled]"', $html );
	}
);
