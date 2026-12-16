<?php
/**
 * Stripe webhook signature and entry matching helpers.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'stripe: signature accepts the first of two v1 values',
	static function () {
		$secret  = 'whsec_test_secret';
		$payload = '{"id":"evt_1"}';
		$t       = (string) time();
		$good    = hash_hmac( 'sha256', $t . '.' . $payload, $secret );
		$header  = ggaia_stripe_parse_signature_header( 't=' . $t . ',v1=' . $good . ',v1=deadbeef' );

		assert_true( ggaia_stripe_signature_valid( $payload, $header['t'], $header['v1'], array( $secret ) ) );
	}
);

test(
	'stripe: signature accepts the second of two v1 values',
	static function () {
		$secret  = 'whsec_test_secret';
		$payload = '{"id":"evt_2"}';
		$t       = (string) time();
		$good    = hash_hmac( 'sha256', $t . '.' . $payload, $secret );
		$header  = ggaia_stripe_parse_signature_header( 't=' . $t . ',v1=deadbeef,v1=' . $good );

		assert_true( ggaia_stripe_signature_valid( $payload, $header['t'], $header['v1'], array( $secret ) ) );
	}
);

test(
	'stripe: signature refuses when neither v1 matches',
	static function () {
		$header = ggaia_stripe_parse_signature_header( 't=' . time() . ',v1=aaa,v1=bbb' );
		assert_false( ggaia_stripe_signature_valid( '{}', $header['t'], $header['v1'], array( 'whsec_x' ) ) );
	}
);

test(
	'stripe: match requires usd amount livemode false and entry id',
	static function () {
		$entry = array(
			'id'             => 12,
			'total'          => 599,
			'payment_intent' => 'pi_abc',
		);
		$intent = array(
			'id'       => 'pi_abc',
			'amount'   => 59900,
			'currency' => 'usd',
			'livemode' => false,
			'metadata' => array( 'entry_id' => '12' ),
		);

		assert_true( ggaia_stripe_event_matches_entry( $intent, $entry ) );
	}
);

test(
	'stripe: match refuses wrong amount',
	static function () {
		$entry  = array( 'id' => 12, 'total' => 599, 'payment_intent' => 'pi_abc' );
		$intent = array(
			'id'       => 'pi_abc',
			'amount'   => 100,
			'currency' => 'usd',
			'livemode' => false,
			'metadata' => array( 'entry_id' => '12' ),
		);

		assert_false( ggaia_stripe_event_matches_entry( $intent, $entry ) );
	}
);

test(
	'stripe: match refuses livemode true when live mode is off',
	static function () {
		$entry  = array( 'id' => 12, 'total' => 599, 'payment_intent' => 'pi_abc' );
		$intent = array(
			'id'       => 'pi_abc',
			'amount'   => 59900,
			'currency' => 'usd',
			'livemode' => true,
			'metadata' => array( 'entry_id' => '12' ),
		);

		assert_false( ggaia_stripe_is_live() );
		assert_false( ggaia_stripe_event_matches_entry( $intent, $entry ) );
	}
);

test(
	'stripe: match accepts livemode true when live mode is on',
	static function () {
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_live'] = array(
			array(
				'callback' => static function () {
					return true;
				},
				'priority' => 10,
				'args'     => 1,
			),
		);

		$entry  = array( 'id' => 12, 'total' => 599, 'payment_intent' => 'pi_abc' );
		$intent = array(
			'id'       => 'pi_abc',
			'amount'   => 59900,
			'currency' => 'usd',
			'livemode' => true,
			'metadata' => array( 'entry_id' => '12' ),
		);

		assert_true( ggaia_stripe_is_live() );
		assert_true( ggaia_stripe_event_matches_entry( $intent, $entry ) );

		unset( $GLOBALS['ggaia_stub']['filters']['ggaia_stripe_live'] );
	}
);

test(
	'stripe: match refuses livemode false when live mode is on',
	static function () {
		$GLOBALS['ggaia_stub']['filters']['ggaia_stripe_live'] = array(
			array(
				'callback' => static function () {
					return true;
				},
				'priority' => 10,
				'args'     => 1,
			),
		);

		$entry  = array( 'id' => 12, 'total' => 599, 'payment_intent' => 'pi_abc' );
		$intent = array(
			'id'       => 'pi_abc',
			'amount'   => 59900,
			'currency' => 'usd',
			'livemode' => false,
			'metadata' => array( 'entry_id' => '12' ),
		);

		assert_false( ggaia_stripe_event_matches_entry( $intent, $entry ) );

		unset( $GLOBALS['ggaia_stub']['filters']['ggaia_stripe_live'] );
	}
);

test(
	'stripe: match refuses a different intent id when one is stored',
	static function () {
		$entry  = array( 'id' => 12, 'total' => 599, 'payment_intent' => 'pi_abc' );
		$intent = array(
			'id'       => 'pi_other',
			'amount'   => 59900,
			'currency' => 'usd',
			'livemode' => false,
			'metadata' => array( 'entry_id' => '12' ),
		);

		assert_false( ggaia_stripe_event_matches_entry( $intent, $entry ) );
	}
);

test(
	'stripe: match allows empty stored intent when amount and entry match',
	static function () {
		$entry  = array( 'id' => 12, 'total' => 599, 'payment_intent' => '' );
		$intent = array(
			'id'       => 'pi_race',
			'amount'   => 59900,
			'currency' => 'usd',
			'livemode' => false,
			'metadata' => array( 'entry_id' => '12' ),
		);

		assert_true( ggaia_stripe_event_matches_entry( $intent, $entry ) );
	}
);
