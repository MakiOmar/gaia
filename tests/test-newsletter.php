<?php
/**
 * Newsletter opt-in on the entry form and MailerLite integration.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_sanitize_cycle' ) ) {
	require_once GGAIA_DIR . '/inc/settings.php';
}

require_once GGAIA_DIR . '/inc/mailerlite.php';

/**
 * Stub MailerLite credentials in filters/constants style.
 */
function stub_newsletter_keys( bool $on = true ): void {
	if ( $on ) {
		$GLOBALS['ggaia_stub']['filters']['ggaia_mailerlite_api_token'] = array(
			array(
				'callback' => static function () {
					return 'ml-token-test';
				},
			),
		);
		$GLOBALS['ggaia_stub']['filters']['ggaia_mailerlite_group_id'] = array(
			array(
				'callback' => static function () {
					return '4243829086487936';
				},
			),
		);
		return;
	}

	unset(
		$GLOBALS['ggaia_stub']['filters']['ggaia_mailerlite_api_token'],
		$GLOBALS['ggaia_stub']['filters']['ggaia_mailerlite_group_id'],
		$GLOBALS['ggaia_stub']['filters']['ggaia_mailerlite_enable']
	);
}

test(
	'newsletter: off by default even when MailerLite constants are present',
	static function () {
		stub_reset();
		stub_newsletter_keys( true );

		assert_false( ggaia_entry_newsletter_available() );

		stub_newsletter_keys( false );
	}
);

test(
	'newsletter: the checkbox plus credentials turns the offer on',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'newsletter_enabled' => '1' ) ) );
		stub_newsletter_keys( true );

		assert_true( ggaia_entry_newsletter_available() );

		stub_newsletter_keys( false );
	}
);

test(
	'newsletter: unticked submit stores no marketing block',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'newsletter_enabled' => '1' ) ) );
		stub_newsletter_keys( true );

		assert_same( array(), ggaia_entry_newsletter_consent_fragment( array( 'consent_newsletter' => false ) ) );

		stub_newsletter_keys( false );
	}
);

test(
	'newsletter: ticked submit records consent evidence',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'newsletter_enabled' => '1' ) ) );
		stub_newsletter_keys( true );

		$fragment = ggaia_entry_newsletter_consent_fragment( array( 'consent_newsletter' => true ) );

		assert_true( ! empty( $fragment['opted_in'] ) );
		assert_true( is_string( $fragment['at'] ) && '' !== $fragment['at'] );
		assert_contains( 'newsletter', strtolower( $fragment['text'] ) );
		assert_same( GGAIA_NEWSLETTER_CONSENT_VERSION, $fragment['version'] );

		stub_newsletter_keys( false );
	}
);

test(
	'newsletter: outcome maps unsubscribed without resubscribe',
	static function () {
		assert_same( 'left_unsubscribed', ggaia_mailerlite_outcome_for_status( 'unsubscribed', true ) );
		assert_same( 'left_unsubscribed', ggaia_mailerlite_outcome_for_status( 'bounced', false ) );
		assert_same( 'subscribed', ggaia_mailerlite_outcome_for_status( 'active', true ) );
		assert_same( 'already_subscribed', ggaia_mailerlite_outcome_for_status( 'active', false ) );
	}
);

test(
	'newsletter: upsert interprets 201 active as subscribed',
	static function () {
		$result = ggaia_mailerlite_interpret_response(
			201,
			array(
				'data' => array(
					'id'     => '99',
					'status' => 'active',
				),
			)
		);

		assert_false( is_wp_error( $result ) );
		assert_same( 'subscribed', $result['outcome'] );
		assert_same( '99', $result['subscriber_id'] );
	}
);

test(
	'newsletter: subscribe never sends resubscribe',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'newsletter_enabled' => '1' ) ) );
		stub_newsletter_keys( true );

		$GLOBALS['ggaia_stub']['http_post'] = static function ( $url, $args ) {
			$body = json_decode( (string) ( $args['body'] ?? '' ), true );

			assert_false( array_key_exists( 'resubscribe', $body ) );
			assert_same( 'active', $body['status'] );
			assert_same( 'new@example.com', $body['email'] );

			return array(
				'response' => array( 'code' => 201 ),
				'body'     => wp_json_encode(
					array(
						'data' => array(
							'id'     => '1',
							'status' => 'active',
						),
					)
				),
			);
		};

		$result = ggaia_mailerlite_subscribe_email( 'new@example.com' );

		assert_false( is_wp_error( $result ) );
		assert_same( 'subscribed', $result['outcome'] );

		unset( $GLOBALS['ggaia_stub']['http_post'] );
		stub_newsletter_keys( false );
	}
);

test(
	'newsletter: settings sanitize stores the switch',
	static function () {
		stub_reset( array( 'ggaia_cycle' => array( 'newsletter_enabled' => '' ) ) );

		assert_same( '1', ggaia_sanitize_cycle( array( 'newsletter_enabled' => '1' ) )['newsletter_enabled'] );
		assert_same( '', ggaia_sanitize_cycle( array( 'newsletter_enabled' => '' ) )['newsletter_enabled'] );
	}
);

test(
	'newsletter: template checkbox only when available is modeled in PHP',
	static function () {
		$html = (string) file_get_contents( GGAIA_DIR . '/page-templates/template-entry.php' );

		assert_contains( 'ggaia_entry_newsletter_available()', $html );
		assert_contains( 'id="newsletter"', $html );
		assert_false( false !== strpos( $html, 'name="consent_newsletter"' ) );
	}
);

test(
	'newsletter: submit scripts send consent_newsletter',
	static function () {
		$submit  = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-submit.js' );
		$payment = (string) file_get_contents( GGAIA_DIR . '/assets/js/entry-payment.js' );

		assert_contains( 'consent_newsletter', $submit );
		assert_contains( 'consent_newsletter', $payment );
	}
);