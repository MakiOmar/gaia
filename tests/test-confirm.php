<?php
/**
 * Confirmation before submit, double-click lock, decline refresh.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'confirm: the review step has a confirmation panel',
	static function () {
		$html = (string) file_get_contents( GGAIA_DIR . '/page-templates/template-entry.php' );

		assert_contains( 'id="ggaia-confirm"', $html );
		assert_contains( 'id="ggaia-confirm-back"', $html );
		assert_contains( 'id="ggaia-confirm-go"', $html );
		assert_contains( 'Confirm your application', $html );
		assert_contains( 'Back to edit', $html );
	}
);

test(
	'confirm: pay and submit wait on the confirmation',
	static function () {
		$confirm = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-confirm.js' );
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );
		$submit  = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-submit.js' );

		assert_contains( 'window.ggaiaConfirmSubmit', $confirm );
		assert_contains( 'ggaiaConfirmSubmit', $payment );
		assert_contains( 'ggaiaConfirmSubmit', $submit );
		assert_contains( 'Confirm and pay', $confirm );
	}
);

test(
	'confirm: a second click is ignored while the first is in flight',
	static function () {
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );
		$submit  = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-submit.js' );

		assert_contains( "if (sending) return;\n    sending = true;", $payment );
		assert_contains( "if (sending) return;\n    sending = true;", $submit );
		assert_contains( 'if (paying) return;', $payment );
		assert_contains( 'paying = true;', $payment );
	}
);

test(
	'confirm: a declined card asks the server to read Stripe, not the browser',
	static function () {
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );
		$php     = (string) file_get_contents( GGAIA_DIR . '/inc/entry.php' );

		assert_contains( 'config.stateUrl', $payment );
		assert_contains( 'await refreshState()', $payment );
		assert_contains( 'ggaia/v1/payment-state', $php );
		assert_contains( 'ggaia_refresh_payment_state', $php );
		assert_false( false !== strpos( $payment, 'last_payment_error' ) );
	}
);

test(
	'confirm: the fee line has a space between the label and the amount',
	static function () {
		$js = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-confirm.js' );

		assert_contains( "querySelector('span')", $js );
		assert_contains( "querySelector('strong')", $js );
		assert_contains( ".join(' ')", $js );
		assert_false( false !== strpos( $js, 'last.textContent' ) );
	}
);

test(
	'payment: the Stripe step opens as a dialog in front of the page',
	static function () {
		$html    = (string) file_get_contents( GGAIA_DIR . '/page-templates/template-entry.php' );
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );
		$css     = (string) file_get_contents( GGAIA_DIR . '/assets/css/payment.css' );

		assert_contains( 'id="ggaia-pay-dialog"', $html );
		assert_contains( 'id="ggaia-pay-copy"', $html );
		assert_contains( 'id="ggaia-pay-close"', $html );
		assert_contains( 'id="ggaia-pay-actions"', $html );
		assert_contains( 'id="ggaia-pay-sheet"', $html );
		assert_contains( 'openPayDialog', $payment );
		assert_contains( 'sheet.focus', $payment );
		assert_false( false !== strpos( $payment, 'title.focus' ) );
		assert_contains( 'Enter your card details to pay the fee.', $payment );
		assert_false( false !== strpos( $payment, 'Complete the payment below.' ) );
		assert_contains( 'position:fixed', $css );
		assert_contains( '#ggaia-pay-dialog:not([hidden]){display:flex}', $css );
		assert_contains( '#ggaia-pay-sheet:focus{outline:none}', $css );
		assert_contains( '#ggaia-pay-sheet:focus-visible', $css );
		assert_contains( '#ggaia-pay-actions', $css );
		assert_contains( 'overflow-x:hidden', $css );
		assert_contains( "result.error.type === 'card_error'", $payment );
	}
);
