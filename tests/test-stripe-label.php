<?php
/**
 * Entries list Stripe column and post-submit draft rotation.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'stripe column: a stored Stripe state is shown as-is',
	static function () {
		assert_same(
			'succeeded',
			ggaia_entry_stripe_label(
				array(
					'status'         => 'paid',
					'payment_state'  => 'succeeded',
					'payment_intent' => 'pi_abc',
				)
			)
		);
	}
);

test(
	'stripe column: a paid row with an empty state still reads as succeeded',
	static function () {
		assert_same(
			'succeeded',
			ggaia_entry_stripe_label(
				array(
					'status'         => 'paid',
					'payment_state'  => '',
					'payment_intent' => 'pi_abc',
				)
			)
		);
	}
);

test(
	'stripe column: an intent with no state reads as started, not a dash',
	static function () {
		assert_same(
			'started',
			ggaia_entry_stripe_label(
				array(
					'status'         => 'awaiting_payment',
					'payment_state'  => '',
					'payment_intent' => 'pi_abc',
				)
			)
		);
	}
);

test(
	'stripe column: no intent and no state is a dash',
	static function () {
		assert_same(
			'—',
			ggaia_entry_stripe_label(
				array(
					'status'         => 'received',
					'payment_state'  => '',
					'payment_intent' => '',
				)
			)
		);
	}
);

test(
	'payment copy: the confirmation does not promise a Stripe receipt',
	static function () {
		$js = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );

		assert_false( false !== strpos( $js, 'A receipt is on its way from Stripe.' ) );
		assert_contains( 'Keep this reference for your records.', $js );
	}
);

test(
	'payment copy: a saved entry mints a new draft id',
	static function () {
		$entry   = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry.js' );
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );
		$submit  = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-submit.js' );

		assert_contains( "addEventListener('ggaia:entry-submitted'", $entry );
		assert_contains( "ggaia:entry-submitted", $payment );
		assert_contains( "ggaia:entry-submitted", $submit );
	}
);
