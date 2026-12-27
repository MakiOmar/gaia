<?php
/**
 * MailerLite newsletter signup from the entry form.
 *
 * API token and group id live in wp-config.php. The feature is gated by a settings
 * switch and never blocks entry storage.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

const GGAIA_NEWSLETTER_CONSENT_VERSION = '2027-entry-v2';
const GGAIA_MAILERLITE_API_URL         = 'https://connect.mailerlite.com/api/subscribers';
const GGAIA_MAILERLITE_TIMEOUT         = 8;

/**
 * API token from wp-config.php (never stored in the database).
 *
 * @return string
 */
function ggaia_mailerlite_api_token(): string {
	$token = defined( 'GGAIA_MAILERLITE_API_TOKEN' ) ? (string) GGAIA_MAILERLITE_API_TOKEN : '';

	return (string) apply_filters( 'ggaia_mailerlite_api_token', $token );
}

/**
 * Target group id from wp-config.php.
 *
 * @return string
 */
function ggaia_mailerlite_group_id(): string {
	$id = defined( 'GGAIA_MAILERLITE_GROUP_ID' ) ? (string) GGAIA_MAILERLITE_GROUP_ID : '';

	return (string) apply_filters( 'ggaia_mailerlite_group_id', $id );
}

/**
 * Whether the entry form may offer the newsletter checkbox.
 *
 * Needs MailerLite credentials and the settings switch. Missing credentials keep
 * the control hidden, like the pay button without Stripe keys.
 *
 * @return bool
 */
function ggaia_entry_newsletter_available(): bool {
	$ready = '' !== ggaia_mailerlite_api_token() && '' !== ggaia_mailerlite_group_id();

	return $ready && (bool) apply_filters( 'ggaia_mailerlite_enable', '1' === (string) ggaia_cycle( 'newsletter_enabled' ) );
}

/**
 * Consent wording shown beside the checkbox (also stored on the entry).
 *
 * @return string
 */
function ggaia_entry_newsletter_consent_text(): string {
	return (string) apply_filters(
		'ggaia_entry_newsletter_consent_text',
		__( 'Send me the award newsletter and announcements. You can unsubscribe at any time.', 'ggaia' )
	);
}

/**
 * Whether the applicant ticked the newsletter box in a payload we will honour.
 *
 * @param array $payload Decoded submission payload.
 * @return bool
 */
function ggaia_entry_newsletter_opted_in( array $payload ): bool {
	if ( ! ggaia_entry_newsletter_available() ) {
		return false;
	}

	return ggaia_entry_consent_flag( $payload['consent_newsletter'] ?? false );
}

/**
 * Newsletter consent evidence to merge into the stored consent block.
 *
 * Empty when the box was not ticked or the feature is off. selected_by is
 * 'applicant' only when the payload says so; anything else is 'default'.
 *
 * @param array $payload Decoded submission payload.
 * @return array<string,mixed>
 */
function ggaia_entry_newsletter_consent_fragment( array $payload ): array {
	if ( ! ggaia_entry_newsletter_opted_in( $payload ) ) {
		return array();
	}

	return array(
		'opted_in'    => true,
		'at'          => gmdate( 'c' ),
		'text'        => ggaia_entry_newsletter_consent_text(),
		'version'     => GGAIA_NEWSLETTER_CONSENT_VERSION,
		'selected_by' => 'applicant' === ( $payload['consent_newsletter_selected_by'] ?? '' ) ? 'applicant' : 'default',
	);
}

/**
 * Map a MailerLite status to our stored outcome after an upsert.
 *
 * @param string $status Subscriber status from the API.
 * @param bool   $created True when the API returned 201 Created.
 * @return string One of subscribed, already_subscribed, left_unsubscribed.
 */
function ggaia_mailerlite_outcome_for_status( string $status, bool $created ): string {
	$status = strtolower( trim( $status ) );

	if ( in_array( $status, array( 'unsubscribed', 'bounced', 'junk' ), true ) ) {
		return 'left_unsubscribed';
	}

	if ( $created ) {
		return 'subscribed';
	}

	return 'already_subscribed';
}

/**
 * Interpret a MailerLite upsert HTTP response.
 *
 * @param int                  $code HTTP status.
 * @param array<string,mixed>|null $body Decoded JSON body.
 * @return array<string,mixed>|WP_Error
 */
function ggaia_mailerlite_interpret_response( int $code, $body ) {
	if ( ! is_array( $body ) || ! is_array( $body['data'] ?? null ) ) {
		return new WP_Error(
			'ggaia_mailerlite_bad_response',
			'mailerlite response not understood',
			array( 'status' => $code )
		);
	}

	$data    = $body['data'];
	$status  = (string) ( $data['status'] ?? '' );
	$created = 201 === $code;

	return array(
		'outcome'       => ggaia_mailerlite_outcome_for_status( $status, $created ),
		'subscriber_id' => (string) ( $data['id'] ?? '' ),
		'ml_status'     => $status,
		'at'            => gmdate( 'c' ),
	);
}

/**
 * Upsert one subscriber into the configured group. Never sends resubscribe.
 *
 * @param string               $email Valid applicant email.
 * @param array<string,string> $fields Optional MailerLite field values.
 * @return array<string,mixed>|WP_Error
 */
function ggaia_mailerlite_subscribe_email( string $email, array $fields = array() ) {
	$token = ggaia_mailerlite_api_token();
	$group = ggaia_mailerlite_group_id();

	if ( '' === $token || '' === $group || ! is_email( $email ) ) {
		return new WP_Error( 'ggaia_mailerlite_config', 'mailerlite not configured' );
	}

	$body = array(
		'email'  => $email,
		'groups' => array( $group ),
		'status' => 'active',
	);

	if ( $fields ) {
		$body['fields'] = $fields;
	}

	$response = wp_remote_post(
		GGAIA_MAILERLITE_API_URL,
		array(
			'timeout' => GGAIA_MAILERLITE_TIMEOUT,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = (string) wp_remote_retrieve_body( $response );
	$json = json_decode( $raw, true );

	if ( 200 !== $code && 201 !== $code ) {
		return new WP_Error(
			'ggaia_mailerlite_http',
			'mailerlite request failed',
			array( 'status' => $code )
		);
	}

	return ggaia_mailerlite_interpret_response( $code, is_array( $json ) ? $json : null );
}

/**
 * After an entry is stored, attempt MailerLite signup and persist the outcome.
 *
 * @param int                  $entry_id Entry row id.
 * @param string               $email    Applicant email.
 * @param array<string,mixed>  $consent  Consent block (updated in place).
 * @param array<string,string> $fields   Optional subscriber fields.
 */
function ggaia_entry_newsletter_fulfill( int $entry_id, string $email, array &$consent, array $fields = array() ): void {
	if ( empty( $consent['newsletter']['opted_in'] ) ) {
		return;
	}

	$result = ggaia_mailerlite_subscribe_email( $email, $fields );

	if ( is_wp_error( $result ) ) {
		$consent['newsletter']['mailerlite'] = array(
			'outcome' => 'failed',
			'at'      => gmdate( 'c' ),
		);
		ggaia_log_security(
			'mailerlite subscribe failed',
			array(
				'entry' => $entry_id,
				'code'  => (string) ( $result->get_error_data()['status'] ?? $result->get_error_code() ),
			)
		);
	} else {
		$consent['newsletter']['mailerlite'] = $result;
	}
}

/**
 * Human-readable newsletter line for the entry detail screen.
 *
 * @param array $payload Stored payload.
 * @return string
 */
function ggaia_entry_newsletter_detail_label( array $payload ): string {
	$newsletter = is_array( $payload['consent']['newsletter'] ?? null ) ? $payload['consent']['newsletter'] : array();

	if ( empty( $newsletter['opted_in'] ) ) {
		return __( 'No marketing consent recorded', 'ggaia' );
	}

	$at = (string) ( $newsletter['at'] ?? '' );
	$ml = is_array( $newsletter['mailerlite'] ?? null ) ? $newsletter['mailerlite'] : array();
	$outcome = (string) ( $ml['outcome'] ?? 'pending' );

	$labels = array(
		'subscribed'           => __( 'Subscribed', 'ggaia' ),
		'already_subscribed'   => __( 'Already on the list', 'ggaia' ),
		'left_unsubscribed'    => __( 'Left unsubscribed', 'ggaia' ),
		'failed'               => __( 'MailerLite failed', 'ggaia' ),
		'pending'              => __( 'Pending', 'ggaia' ),
	);

	$line = sprintf(
		/* translators: 1: consent timestamp, 2: MailerLite outcome label. */
		__( 'Opted in at %1$s · %2$s', 'ggaia' ),
		$at,
		$labels[ $outcome ] ?? $outcome
	);

	if ( ! empty( $ml['subscriber_id'] ) ) {
		$line .= ' · ID ' . $ml['subscriber_id'];
	}

	$selected_by = array(
		'default'   => __( 'Left ticked by default', 'ggaia' ),
		'applicant' => __( 'Ticked by the applicant', 'ggaia' ),
	);
	$source      = (string) ( $newsletter['selected_by'] ?? '' );

	if ( isset( $selected_by[ $source ] ) ) {
		$line .= ' · ' . $selected_by[ $source ];
	}

	$text = (string) ( $newsletter['text'] ?? '' );

	if ( '' !== $text ) {
		$line .= ' · ' . $text;
	}

	return $line;
}

/**
 * One line for the team notification email.
 *
 * @param array $payload Stored payload.
 * @return string
 */
function ggaia_entry_newsletter_notify_line( array $payload ): string {
	$newsletter = is_array( $payload['consent']['newsletter'] ?? null ) ? $payload['consent']['newsletter'] : array();

	if ( empty( $newsletter['opted_in'] ) ) {
		return 'Newsletter: no opt-in';
	}

	$ml = is_array( $newsletter['mailerlite'] ?? null ) ? $newsletter['mailerlite'] : array();

	return 'Newsletter: opted in at ' . (string) ( $newsletter['at'] ?? '' ) . ' · ' . (string) ( $ml['outcome'] ?? 'pending' );
}