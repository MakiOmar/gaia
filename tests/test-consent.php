<?php
/**
 * Consent boxes on the entry form: the server decides, the template requires them.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'consent: both flags true are accepted with a timestamp',
	static function () {
		$state = ggaia_entry_consent_state(
			array(
				'consent_truth' => true,
				'consent_terms' => true,
			)
		);

		assert_false( is_wp_error( $state ) );
		assert_same( true, $state['truth'] );
		assert_same( true, $state['terms'] );
		assert_true( is_string( $state['at'] ) && '' !== $state['at'] );
		assert_contains( 'T', $state['at'] );
	}
);

test(
	'consent: a missing truth flag is refused',
	static function () {
		$result = ggaia_entry_consent_state( array( 'consent_terms' => true ) );

		assert_true( is_wp_error( $result ) );
		assert_same( 'ggaia_missing_consent', $result->get_error_code() );
	}
);

test(
	'consent: a missing terms flag is refused',
	static function () {
		$result = ggaia_entry_consent_state( array( 'consent_truth' => true ) );

		assert_true( is_wp_error( $result ) );
		assert_same( 'ggaia_missing_consent', $result->get_error_code() );
	}
);

test(
	'consent: an empty payload is refused',
	static function () {
		$result = ggaia_entry_consent_state( array() );

		assert_same( 'ggaia_missing_consent', $result->get_error_code() );
	}
);

test(
	'consent: the string false is not agreement',
	static function () {
		$result = ggaia_entry_consent_state(
			array(
				'consent_truth' => 'false',
				'consent_terms' => 'false',
			)
		);

		assert_same( 'ggaia_missing_consent', $result->get_error_code() );
	}
);

test(
	'consent: numeric 1 is accepted',
	static function () {
		$state = ggaia_entry_consent_state(
			array(
				'consent_truth' => 1,
				'consent_terms' => '1',
			)
		);

		assert_false( is_wp_error( $state ) );
	}
);

test(
	'consent: the entries screen records what was agreed',
	static function () {
		assert_same( 'Not recorded', ggaia_entry_consent_label( array() ) );
		assert_same(
			'Accuracy and terms accepted at 2026-12-22T12:00:00+00:00',
			ggaia_entry_consent_label(
				array(
					'consent' => array(
						'truth' => true,
						'terms' => true,
						'at'    => '2026-12-22T12:00:00+00:00',
					),
				)
			)
		);
	}
);

test(
	'consent: both boxes are required in the template',
	static function () {
		$html = (string) file_get_contents( GGAIA_DIR . '/page-templates/template-entry.php' );

		assert_contains( 'id="truth" required', $html );
		assert_contains( 'id="terms" required', $html );
		assert_false( false !== strpos( $html, 'name="consent_truth"' ) );
		assert_false( false !== strpos( $html, 'name="consent_terms"' ) );
	}
);

test(
	'consent: both submit scripts send the flags',
	static function () {
		$submit  = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-submit.js' );
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );

		assert_contains( 'consent_truth', $submit );
		assert_contains( 'consent_terms', $submit );
		assert_contains( 'consent_truth', $payment );
		assert_contains( 'consent_terms', $payment );
		assert_contains( 'Tick both boxes to confirm the information and accept the terms before submitting.', $submit );
		assert_contains( 'Tick both boxes to confirm the information and accept the terms before submitting.', $payment );
	}
);
