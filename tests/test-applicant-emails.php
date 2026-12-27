<?php
/**
 * Applicant confirmation and receipt emails.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_sanitize_cycle' ) ) {
	require_once GGAIA_DIR . '/inc/settings.php';
}

/**
 * A typical stored entry for mail tests.
 */
function stub_applicant_row( array $over = array() ): array {
	return array_merge(
		array(
			'email'        => 'applicant@example.com',
			'organization' => 'Acme Labs',
			'contact'      => 'Ada',
			'total'        => 549,
			'early'        => 1,
			'status'       => 'received',
			'paid_at'      => '',
		),
		$over
	);
}

/**
 * One project as the form posts it.
 */
function stub_applicant_valid(): array {
	return array(
		'projects' => array(
			array(
				'project'       => 'Voice notes',
				'route'         => 'product',
				'category'      => 'product-design',
				'category_name' => 'Product design',
			),
		),
	);
}

test(
	'applicant mail: confirmation is on by default',
	static function () {
		stub_reset();

		assert_true( ggaia_applicant_mail_enabled( 'confirm' ) );
		assert_true( ggaia_applicant_mail_enabled( 'receipt' ) );
		assert_same( '1', (string) ggaia_cycle( 'applicant_confirm' ) );
		assert_same( '1', (string) ggaia_cycle( 'applicant_receipt' ) );
	}
);

test(
	'applicant mail: confirmation body carries reference, org, project, fee and dates',
	static function () {
		stub_reset();

		$body = ggaia_applicant_confirmation_body( 7, stub_applicant_row(), stub_applicant_valid() );

		assert_contains( 'Hello Ada,', $body );
		assert_contains( 'Acme Labs', $body );
		assert_contains( 'GGAIA-0007', $body );
		assert_contains( '2027', $body );
		assert_contains( 'Project 1: Voice notes (product · Product design)', $body );
		assert_contains( 'Fee: USD 549 (early period)', $body );
		assert_contains( 'The early period ends on 31 March 2027.', $body );
		assert_contains( 'Entries close on 30 June 2027.', $body );
		assert_contains( 'Winners are announced on 15 September 2027.', $body );
		assert_contains( 'The award team will review your entry.', $body );
		assert_contains( 'Write to info@generativeaiawards.com if you have a question.', $body );
		assert_false( false !== strpos( $body, 'still outstanding' ) );
		assert_false( false !== strpos( $body, 'pay later' ) );
	}
);

test(
	'applicant mail: outstanding fee is stated when payments are on and the entry is unpaid',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'payments_enabled' => '1' ) ) );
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

		$body = ggaia_applicant_confirmation_body( 1, stub_applicant_row(), stub_applicant_valid() );

		assert_contains( 'The fee of USD 549 is still outstanding. The award team will follow up about payment.', $body );
		assert_false( false !== strpos( $body, 'http' ) );
	}
);

test(
	'applicant mail: confirmation sends to the applicant with Reply-To the contact address',
	static function () {
		stub_reset();

		ggaia_mail_applicant_confirmation( 12, stub_applicant_row(), stub_applicant_valid() );

		assert_same( 1, count( $GLOBALS['ggaia_stub']['mail'] ) );
		$mail = $GLOBALS['ggaia_stub']['mail'][0];
		assert_same( 'applicant@example.com', $mail['to'] );
		assert_same( 'Your entry GGAIA-0012 has been received', $mail['subject'] );
		assert_contains( 'Reply-To: info@generativeaiawards.com', (string) implode( "\n", (array) $mail['headers'] ) );
		assert_contains( 'GGAIA-0012', $mail['message'] );
	}
);

test(
	'applicant mail: the confirmation switch skips the send',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'applicant_confirm' => '' ) ) );

		ggaia_mail_applicant_confirmation( 3, stub_applicant_row(), stub_applicant_valid() );

		assert_same( array(), $GLOBALS['ggaia_stub']['mail'] );
	}
);

test(
	'applicant mail: a failed send is logged and does not throw',
	static function () {
		stub_reset();
		$GLOBALS['ggaia_stub']['mail_fail'] = true;

		ggaia_mail_applicant_confirmation( 4, stub_applicant_row(), stub_applicant_valid() );

		assert_same( 1, count( $GLOBALS['ggaia_stub']['mail'] ) );
		$php = (string) file_get_contents( GGAIA_DIR . '/inc/entry.php' );
		assert_contains( "ggaia_log_security( 'applicant mail failed'", $php );
	}
);

test(
	'applicant mail: receipt body is a receipt',
	static function () {
		stub_reset();

		$body = ggaia_applicant_receipt_body(
			9,
			stub_applicant_row(
				array(
					'status'  => 'paid',
					'total'   => 599,
					'paid_at' => '2027-04-02 09:00:00',
				)
			)
		);

		assert_contains( 'Hello Ada,', $body );
		assert_contains( 'USD 599', $body );
		assert_contains( 'Acme Labs', $body );
		assert_contains( 'GGAIA-0009', $body );
		assert_contains( 'This entry is now complete.', $body );
		assert_contains( 'Paid on 2 April 2027.', $body );
	}
);

test(
	'applicant mail: a second paid transition sends nothing',
	static function () {
		stub_reset();

		ggaia_maybe_mail_applicant_receipt( false, 5, stub_applicant_row( array( 'status' => 'paid' ) ) );

		assert_same( array(), $GLOBALS['ggaia_stub']['mail'] );
	}
);

test(
	'applicant mail: the first paid transition sends one receipt',
	static function () {
		stub_reset();

		ggaia_maybe_mail_applicant_receipt(
			true,
			8,
			stub_applicant_row(
				array(
					'status'  => 'paid',
					'total'   => 599,
					'paid_at' => '2027-04-02 09:00:00',
				)
			)
		);

		assert_same( 1, count( $GLOBALS['ggaia_stub']['mail'] ) );
		$mail = $GLOBALS['ggaia_stub']['mail'][0];
		assert_same( 'applicant@example.com', $mail['to'] );
		assert_same( 'Payment received for entry GGAIA-0008', $mail['subject'] );
		assert_contains( 'Reply-To: info@generativeaiawards.com', (string) implode( "\n", (array) $mail['headers'] ) );
	}
);

test(
	'applicant mail: the receipt switch skips the send',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'applicant_receipt' => '' ) ) );

		ggaia_maybe_mail_applicant_receipt( true, 6, stub_applicant_row( array( 'status' => 'paid' ) ) );

		assert_same( array(), $GLOBALS['ggaia_stub']['mail'] );
	}
);

test(
	'applicant mail: unticking confirmation is stored',
	static function () {
		stub_reset(
			array(
				'ggaia_cycle' => array(
					'applicant_confirm' => '1',
					'cycle_year'        => '2027',
				),
			)
		);

		$clean = ggaia_sanitize_cycle( array( 'applicant_confirm' => '' ) );

		assert_same( '', $clean['applicant_confirm'] );
		assert_same( '2027', $clean['cycle_year'] );
	}
);

test(
	'applicant mail: a save that omits the switches keeps the stored values',
	static function () {
		stub_reset(
			array(
				'ggaia_cycle' => array(
					'applicant_confirm' => '',
					'applicant_receipt' => '1',
				),
			)
		);

		$clean = ggaia_sanitize_cycle( array( 'cycle_year' => '2027' ) );

		assert_same( '', $clean['applicant_confirm'] );
		assert_same( '1', $clean['applicant_receipt'] );
	}
);

test(
	'applicant mail: the settings screen has both checkboxes',
	static function () {
		$html = (string) file_get_contents( GGAIA_DIR . '/inc/settings.php' );

		assert_contains( 'id="ggaia-applicant-confirm"', $html );
		assert_contains( 'id="ggaia-applicant-receipt"', $html );
		assert_contains( 'type="hidden" name="ggaia_cycle[applicant_confirm]"', $html );
		assert_contains( 'type="hidden" name="ggaia_cycle[applicant_receipt]"', $html );
		assert_contains( 'Email a confirmation when an entry is stored', $html );
		assert_contains( 'Email a receipt when payment is confirmed', $html );
	}
);

test(
	'applicant mail: the insert path mails after the row is stored',
	static function () {
		$php = (string) file_get_contents( GGAIA_DIR . '/inc/submissions.php' );
		$pos_insert = strpos( $php, '$id = (int) $wpdb->insert_id;' );
		$pos_notify = strpos( $php, 'ggaia_notify_entry( $id, $row, $valid, $clean_payload );' );
		$pos_mail   = strpos( $php, 'ggaia_mail_applicant_confirmation( $id, $row, $valid );' );

		assert_true( false !== $pos_insert );
		assert_true( false !== $pos_notify );
		assert_true( false !== $pos_mail );
		assert_true( $pos_insert < $pos_mail, 'confirmation must run after the insert' );
		assert_true( $pos_notify < $pos_mail, 'confirmation must not replace the team notification' );
	}
);

test(
	'applicant mail: mark_paid mails only after a successful transition',
	static function () {
		$php = (string) file_get_contents( GGAIA_DIR . '/inc/entry.php' );
		$pos_fail = strpos( $php, 'if ( (int) $wpdb->rows_affected < 1 )' );
		$pos_mail = strpos( $php, 'ggaia_mail_applicant_receipt( $id );' );

		assert_true( false !== $pos_fail );
		assert_true( false !== $pos_mail );
		assert_true( $pos_fail < $pos_mail );
		assert_contains( 'ggaia_maybe_mail_applicant_receipt( true, $id )', $php );
	}
);

test(
	'applicant mail: the on-screen line says the applicant was emailed',
	static function () {
		$js = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-submit.js' );

		assert_contains( 'We have emailed this reference to you, and a copy to the award team.', $js );
		assert_false( false !== strpos( $js, 'We have emailed a copy of this reference to the award team.' ) );
	}
);
