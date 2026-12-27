<?php
/**
 * The entry form: routing, assets and the payment seam.
 *
 * The form itself is the design's markup in page-templates/template-entry.php with the
 * design's own entry.css and entry.js. This file makes the theme serve it on the entry
 * page, hands the category list to the script, and holds the Stripe wiring that stays
 * switched off until launch.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

const GGAIA_PAYMENT_MAX_PER_HOUR = 10;

/**
 * Slug of the entry page, from the cycle settings.
 *
 * @return string
 */
function ggaia_entry_slug(): string {
	$path = (string) ggaia_cycle( 'entry_page' );

	return trim( (string) wp_parse_url( $path, PHP_URL_PATH ), '/' );
}

/**
 * Whether the current request is the entry page.
 *
 * @return bool
 */
function ggaia_is_entry_page(): bool {
	return is_page() && get_post_field( 'post_name', get_queried_object_id() ) === ggaia_entry_slug();
}

add_filter(
	'template_include',
	function ( $template ) {
		if ( ! ggaia_is_entry_page() ) {
			return $template;
		}

		$entry = GGAIA_DIR . '/page-templates/template-entry.php';

		return is_readable( $entry ) ? $entry : $template;
	}
);

add_action( 'wp_enqueue_scripts', 'ggaia_enqueue_entry', 20 );

/**
 * The design's form stylesheet and script, on the entry page only.
 */
function ggaia_enqueue_entry(): void {
	if ( ! ggaia_is_entry_page() ) {
		return;
	}

	wp_enqueue_style( 'ggaia-entry', ggaia_asset( 'css/entry.css' ), array( 'ggaia-theme' ), ggaia_asset_version( 'css/entry.css' ) );

	wp_enqueue_script(
		'ggaia-country-picker',
		ggaia_asset( 'js/country-picker.js' ),
		array(),
		ggaia_asset_version( 'js/country-picker.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_enqueue_script(
		'ggaia-entry',
		ggaia_asset( 'js/entry.js' ),
		array( 'ggaia-country-picker' ),
		ggaia_asset_version( 'js/entry.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	// Slug, readable name, and the form route label from the entry_route term.
	$categories = ggaia_entry_form_categories();

	wp_enqueue_script(
		'ggaia-entry-confirm',
		ggaia_asset( 'js/entry-confirm.js' ),
		array( 'ggaia-entry' ),
		ggaia_asset_version( 'js/entry-confirm.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_enqueue_style(
		'ggaia-entry-confirm',
		ggaia_asset( 'css/entry-confirm.css' ),
		array( 'ggaia-entry' ),
		ggaia_asset_version( 'css/entry-confirm.css' )
	);

	wp_enqueue_script(
		'ggaia-entry-payment',
		ggaia_asset( 'js/entry-payment.js' ),
		array( 'ggaia-entry-confirm' ),
		ggaia_asset_version( 'js/entry-payment.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_add_inline_script(
		'ggaia-entry',
		'window.entryCategories=' . wp_json_encode( $categories ) . ';',
		'before'
	);

	if ( ggaia_entry_payment_available() ) {
		wp_enqueue_style( 'ggaia-payment', ggaia_asset( 'css/payment.css' ), array( 'ggaia-entry' ), ggaia_asset_version( 'css/payment.css' ) );
	}

	wp_enqueue_script(
		'ggaia-entry-submit',
		ggaia_asset( 'js/entry-submit.js' ),
		array( 'ggaia-entry-confirm' ),
		ggaia_asset_version( 'js/entry-submit.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_localize_script(
		'ggaia-entry',
		'ggaiaEntry',
		array(
			'paymentAvailable' => ggaia_entry_payment_available(),
			'isEarly'          => ggaia_entry_is_early(),
			'earlyDeadline'    => (string) ggaia_cycle( 'early_deadline' ),
			'entriesOpen'      => ggaia_entry_window()['is_open'],
			'entriesOpenDate'  => (string) ggaia_cycle( 'entries_open' ),
			'restUrl'          => esc_url_raw( rest_url( 'ggaia/v1/payment-intent' ) ),
			'stateUrl'         => esc_url_raw( rest_url( 'ggaia/v1/payment-state' ) ),
			'entriesUrl'       => esc_url_raw( rest_url( 'ggaia/v1/entries' ) ),
			'fees'             => array(
				'early'      => (string) (int) ggaia_cycle( 'fee_early' ),
				'standard'   => (string) (int) ggaia_cycle( 'fee_standard' ),
				'additional' => (string) (int) ggaia_cycle( 'fee_additional' ),
				'package'    => (string) (int) ggaia_cycle( 'fee_package' ),
				'feedback'   => (string) (int) ggaia_cycle( 'fee_feedback' ),
			),
			'nonce'            => wp_create_nonce( 'wp_rest' ),
		)
	);
}

/**
 * Whether live Stripe charges are enabled.
 *
 * Off by default. Set GGAIA_STRIPE_LIVE to true in wp-config.php at go-live, and put
 * live keys in the existing Stripe constants. While this is false, only test keys are
 * accepted and livemode events are refused.
 *
 * @return bool
 */
function ggaia_stripe_is_live(): bool {
	$live = defined( 'GGAIA_STRIPE_LIVE' ) && GGAIA_STRIPE_LIVE;

	return (bool) apply_filters( 'ggaia_stripe_live', $live );
}

/**
 * Raw secret from the constant/filter before the mode prefix check.
 *
 * @return string
 */
function ggaia_stripe_raw_secret(): string {
	$key = defined( 'GGAIA_STRIPE_TEST_SECRET' ) ? (string) GGAIA_STRIPE_TEST_SECRET : '';

	return (string) apply_filters( 'ggaia_stripe_test_secret', $key );
}

/**
 * Raw publishable key from the constant/filter before the mode prefix check.
 *
 * @return string
 */
function ggaia_stripe_raw_publishable(): string {
	$key = defined( 'GGAIA_STRIPE_TEST_PUBLISHABLE' ) ? (string) GGAIA_STRIPE_TEST_PUBLISHABLE : '';

	return (string) apply_filters( 'ggaia_stripe_test_publishable', $key );
}

/**
 * The Stripe secret for the current mode.
 *
 * Test mode accepts sk_test_ only; live mode accepts sk_live_ only. The UI keeps the
 * design's disabled button until both the key and the enable switch exist.
 *
 * @return string
 */
function ggaia_stripe_test_secret(): string {
	$key    = ggaia_stripe_raw_secret();
	$prefix = ggaia_stripe_is_live() ? 'sk_live_' : 'sk_test_';

	return 0 === strpos( $key, $prefix ) ? $key : '';
}

/**
 * The publishable key for the current mode.
 *
 * @return string
 */
function ggaia_stripe_test_publishable(): string {
	$key    = ggaia_stripe_raw_publishable();
	$prefix = ggaia_stripe_is_live() ? 'pk_live_' : 'pk_test_';

	return 0 === strpos( $key, $prefix ) ? $key : '';
}

/**
 * Webhook signing secrets (current plus optional previous for rotation).
 *
 * @return string[]
 */
function ggaia_stripe_webhook_secrets(): array {
	$secrets = array();

	foreach ( array( 'GGAIA_STRIPE_WEBHOOK_SECRET', 'GGAIA_STRIPE_WEBHOOK_SECRET_PREVIOUS' ) as $const ) {
		if ( defined( $const ) && 0 === strpos( (string) constant( $const ), 'whsec_' ) ) {
			$secrets[] = (string) constant( $const );
		}
	}

	/**
	 * Filters the list of Stripe webhook signing secrets.
	 *
	 * @param string[] $secrets Secrets beginning with whsec_.
	 */
	$secrets = apply_filters( 'ggaia_stripe_webhook_secrets', $secrets );

	$out = array();

	foreach ( (array) $secrets as $secret ) {
		$secret = (string) $secret;

		if ( 0 === strpos( $secret, 'whsec_' ) ) {
			$out[] = $secret;
		}
	}

	return array_values( array_unique( $out ) );
}

/**
 * Whether a Stripe PaymentIntent object matches a stored entry for marking paid.
 *
 * @param array $intent Stripe PaymentIntent (or event object).
 * @param array $entry  Entry row.
 * @return bool
 */
function ggaia_stripe_event_matches_entry( array $intent, array $entry ): bool {
	$livemode = ! empty( $intent['livemode'] );

	// Live events only count when live mode is on; test events only when it is off.
	if ( $livemode !== ggaia_stripe_is_live() ) {
		return false;
	}

	$currency = strtolower( (string) ( $intent['currency'] ?? '' ) );
	$amount   = (int) ( $intent['amount'] ?? 0 );
	$expected = (int) $entry['total'] * 100;
	$meta_id  = isset( $intent['metadata']['entry_id'] ) ? (int) $intent['metadata']['entry_id'] : 0;
	$entry_id = (int) ( $entry['id'] ?? 0 );

	if ( 'usd' !== $currency || $amount !== $expected || $meta_id !== $entry_id || $entry_id < 1 ) {
		return false;
	}

	$stored = (string) ( $entry['payment_intent'] ?? '' );
	$intent_id = (string) ( $intent['id'] ?? '' );

	if ( '' !== $stored && ! hash_equals( $stored, $intent_id ) ) {
		return false;
	}

	return '' !== $intent_id;
}

/**
 * Parse Stripe-Signature header into timestamp and every v1 signature.
 *
 * @param string $header Header value.
 * @return array{t:string,v1:string[]}
 */
function ggaia_stripe_parse_signature_header( string $header ): array {
	$t  = '';
	$v1 = array();

	foreach ( explode( ',', $header ) as $pair ) {
		$bits = explode( '=', $pair, 2 );

		if ( 2 !== count( $bits ) ) {
			continue;
		}

		if ( 't' === $bits[0] ) {
			$t = $bits[1];
		}

		if ( 'v1' === $bits[0] ) {
			$v1[] = $bits[1];
		}
	}

	return array(
		't'  => $t,
		'v1' => $v1,
	);
}

/**
 * Whether any configured webhook secret matches any v1 signature.
 *
 * @param string   $payload   Raw body.
 * @param string   $timestamp Stripe t= value.
 * @param string[] $signatures v1 signatures.
 * @param string[] $secrets    whsec_ secrets.
 * @return bool
 */
function ggaia_stripe_signature_valid( string $payload, string $timestamp, array $signatures, array $secrets ): bool {
	if ( '' === $timestamp || ! $signatures || ! $secrets ) {
		return false;
	}

	$signed = $timestamp . '.' . $payload;

	foreach ( $secrets as $secret ) {
		$expected = hash_hmac( 'sha256', $signed, $secret );

		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, (string) $signature ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Whether the entry form may take a payment at all.
 *
 * Needs the Stripe keys for the current mode and the "Take payments for entries"
 * checkbox in Settings → Award cycle. The ggaia_stripe_enable filter can override
 * the checkbox; missing keys still keep the paid path off, so the form never
 * offers a pay button it cannot honour.
 *
 * @return bool
 */
function ggaia_entry_payment_available(): bool {
	$keys = '' !== ggaia_stripe_test_secret() && '' !== ggaia_stripe_test_publishable();

	return $keys && (bool) apply_filters( 'ggaia_stripe_enable', '1' === (string) ggaia_cycle( 'payments_enabled' ) );
}

/**
 * What the Entries list should show in the Stripe column.
 *
 * The payment_state column is written by the webhook, a new PaymentIntent, and Check Stripe.
 * Older paid rows may have an empty state, so the list falls back to the entry
 * status and whether an intent exists rather than showing a dash for both
 * "never started" and "paid".
 *
 * @param array $row Entry row.
 * @return string
 */
function ggaia_entry_stripe_label( array $row ): string {
	$state = trim( (string) ( $row['payment_state'] ?? '' ) );

	if ( '' !== $state ) {
		return $state;
	}

	if ( 'paid' === (string) ( $row['status'] ?? '' ) ) {
		return 'succeeded';
	}

	if ( '' !== (string) ( $row['payment_intent'] ?? '' ) ) {
		return 'started';
	}

	return '—';
}

/**
 * Stripe's own status, with a declined card called out.
 *
 * After a card is declined Stripe often leaves the PaymentIntent on
 * requires_payment_method, the same status as an intent that was created and never
 * confirmed. last_payment_error is what distinguishes the two, and it comes from
 * Stripe, not from the browser.
 *
 * @param array $intent PaymentIntent object from Stripe.
 * @return string
 */
function ggaia_entry_stripe_state_from_intent( array $intent ): string {
	$status = sanitize_text_field( (string) ( $intent['status'] ?? '' ) );

	if ( 'succeeded' === $status ) {
		return 'succeeded';
	}

	if ( 'canceled' === $status ) {
		return 'canceled';
	}

	$error = $intent['last_payment_error'] ?? null;

	if ( is_array( $error ) ) {
		$code    = sanitize_text_field( (string) ( $error['code'] ?? '' ) );
		$message = sanitize_text_field( (string) ( $error['message'] ?? '' ) );

		if ( '' !== $code || '' !== $message ) {
			return 'payment_failed';
		}
	}

	return $status;
}

/**
 * Write Stripe's view of an intent onto the entry.
 *
 * @param int   $id     Entry id.
 * @param array $intent PaymentIntent object from Stripe.
 * @return string The state that was stored.
 */
function ggaia_entry_record_stripe_state( int $id, array $intent ): string {
	global $wpdb;

	$state = ggaia_entry_stripe_state_from_intent( $intent );

	if ( '' === $state ) {
		$state = 'requires_payment_method';
	}

	$table = ggaia_entries_table();
	$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$table,
		array(
			'payment_state'   => $state,
			'payment_checked' => current_time( 'mysql' ),
		),
		array( 'id' => $id ),
		array( '%s', '%s' ),
		array( '%d' )
	);

	return $state;
}

/**
 * Fetch a PaymentIntent from Stripe.
 *
 * @param string $intent_id Stripe id.
 * @param int    $timeout   Seconds.
 * @return array|WP_Error
 */
function ggaia_stripe_retrieve_intent( string $intent_id, int $timeout = 20 ) {
	$intent_id = sanitize_text_field( $intent_id );

	if ( '' === $intent_id ) {
		return new WP_Error( 'ggaia_no_intent', __( 'No payment has been started.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$response = wp_remote_get(
		'https://api.stripe.com/v1/payment_intents/' . rawurlencode( $intent_id ),
		array(
			'timeout' => $timeout,
			'headers' => array(
				'Authorization' => 'Bearer ' . ggaia_stripe_test_secret(),
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'ggaia_stripe_unreachable', __( 'Payment is temporarily unavailable. Try again in a moment.', 'ggaia' ), array( 'status' => 502 ) );
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $body ) || empty( $body['id'] ) ) {
		return new WP_Error( 'ggaia_stripe_error', __( 'We could not read that payment. Try again in a moment.', 'ggaia' ), array( 'status' => 502 ) );
	}

	return $body;
}

/**
 * Entry row for a payer who holds the access token.
 *
 * @param int    $id    Entry id.
 * @param string $token Access token issued when the entry was stored.
 * @return array|null
 */
function ggaia_entry_by_id_and_token( int $id, string $token ): ?array {
	global $wpdb;

	if ( $id < 1 || '' === $token ) {
		return null;
	}

	$table = ggaia_entries_table();
	$entry = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB

	if ( ! $entry || ! hash_equals( (string) $entry['access_token'], $token ) ) {
		return null;
	}

	return $entry;
}

/**
 * Whether configured Stripe keys look live while live mode is still off.
 *
 * @return bool
 */
function ggaia_stripe_live_keys_while_test(): bool {
	if ( ggaia_stripe_is_live() ) {
		return false;
	}

	$secret = ggaia_stripe_raw_secret();
	$pub    = ggaia_stripe_raw_publishable();

	return 0 === strpos( $secret, 'sk_live_' ) || 0 === strpos( $pub, 'pk_live_' );
}

add_action( 'admin_init', 'ggaia_stripe_warn_live_keys_misconfig' );

/**
 * Log (at most once an hour) and surface an admin notice when live keys sit under test mode.
 */
function ggaia_stripe_warn_live_keys_misconfig(): void {
	if ( ! ggaia_stripe_live_keys_while_test() ) {
		return;
	}

	if ( false === get_transient( 'ggaia_stripe_live_keys_logged' ) ) {
		ggaia_log_security( 'stripe misconfig: live keys present while GGAIA_STRIPE_LIVE is off' );
		set_transient( 'ggaia_stripe_live_keys_logged', 1, HOUR_IN_SECONDS );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	add_action( 'admin_notices', 'ggaia_stripe_live_keys_notice' );
}

/**
 * Admin notice for live keys under test mode.
 */
function ggaia_stripe_live_keys_notice(): void {
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Stripe live keys are configured but GGAIA_STRIPE_LIVE is off, so payments stay in test mode and live events are ignored. Set GGAIA_STRIPE_LIVE to true at go-live, or replace the keys with sk_test_ / pk_test_ values.', 'ggaia' );
	echo '</p></div>';
}

/**
 * Mark an entry paid once, and write one audit row naming the route that did it.
 *
 * Safe to call again: an already-paid entry is unchanged and gets no second audit.
 *
 * @param int    $id        Entry id.
 * @param string $intent_id Stripe PaymentIntent id.
 * @param string $route     webhook|reconcile|intent_reuse.
 * @return bool True when this call performed the transition.
 */
function ggaia_entry_mark_paid( int $id, string $intent_id, string $route ): bool {
	global $wpdb;

	$id        = (int) $id;
	$intent_id = sanitize_text_field( $intent_id );
	$route     = sanitize_key( $route );

	if ( $id < 1 || '' === $intent_id ) {
		return false;
	}

	$table = ggaia_entries_table();
	$paid  = current_time( 'mysql' );

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"UPDATE {$table} SET status = %s, payment_intent = %s, paid_at = %s, payment_state = %s, payment_checked = %s WHERE id = %d AND status <> %s",
			'paid',
			$intent_id,
			$paid,
			'succeeded',
			$paid,
			$id,
			'paid'
		)
	);

	if ( (int) $wpdb->rows_affected < 1 ) {
		return false;
	}

	if ( function_exists( 'ggaia_audit' ) ) {
		ggaia_audit( 'entry_marked_paid', 'entry', $id, '', 'paid via ' . $route . ' (' . $intent_id . ')' );
	}

	ggaia_mail_applicant_receipt( $id );

	return true;
}

/**
 * Public reference printed on the form, in mail, and in the admin.
 *
 * @param int $id Entry id.
 * @return string
 */
function ggaia_entry_reference( int $id ): string {
	return sprintf( 'GGAIA-%04d', $id );
}

/**
 * A cycle date as the site prints it, or empty when the setting is empty.
 *
 * @param string $key Cycle date key.
 * @return string
 */
function ggaia_cycle_date_label( string $key ): string {
	$raw = (string) ggaia_cycle( $key );

	if ( '' === $raw ) {
		return '';
	}

	$stamp = strtotime( $raw . ' 12:00:00 UTC' );

	if ( false === $stamp ) {
		$stamp = strtotime( $raw );
	}

	return false === $stamp ? $raw : date_i18n( 'j F Y', $stamp );
}

/**
 * Whether an applicant email of this kind is switched on.
 *
 * @param string $kind confirm|receipt.
 * @return bool
 */
function ggaia_applicant_mail_enabled( string $kind ): bool {
	$key = 'receipt' === $kind ? 'applicant_receipt' : 'applicant_confirm';

	return '1' === (string) ggaia_cycle( $key );
}

/**
 * Send mail to the applicant. A failure is logged and never thrown.
 *
 * @param int    $id      Entry id.
 * @param string $email   Applicant address.
 * @param string $subject Subject.
 * @param string $body    Plain-text body.
 */
function ggaia_mail_applicant( int $id, string $email, string $subject, string $body ): void {
	$email = sanitize_email( $email );

	if ( ! is_email( $email ) ) {
		if ( function_exists( 'ggaia_log_security' ) ) {
			ggaia_log_security( 'applicant mail skipped: no address', array( 'entry' => $id ) );
		}

		return;
	}

	$reply   = sanitize_email( (string) ggaia_cycle( 'contact_email' ) );
	$headers = array();

	if ( is_email( $reply ) ) {
		$headers[] = 'Reply-To: ' . $reply;
	}

	$sent = wp_mail( $email, $subject, $body, $headers );

	if ( ! $sent && function_exists( 'ggaia_log_security' ) ) {
		ggaia_log_security( 'applicant mail failed', array( 'entry' => $id ) );
	}
}

/**
 * Confirmation body for a stored entry.
 *
 * @param int   $id    Entry id.
 * @param array $row   Stored row.
 * @param array $valid Validated fields.
 * @return string
 */
function ggaia_applicant_confirmation_body( int $id, array $row, array $valid ): string {
	$ref     = ggaia_entry_reference( $id );
	$contact = trim( (string) ( $row['contact'] ?? '' ) );
	$org     = (string) ( $row['organization'] ?? '' );
	$total   = (int) ( $row['total'] ?? 0 );
	$year    = (string) ggaia_cycle( 'cycle_year' );
	$period  = ! empty( $row['early'] ) ? __( 'early period', 'ggaia' ) : __( 'standard period', 'ggaia' );
	$early   = ggaia_cycle_date_label( 'early_deadline' );
	$close   = ggaia_cycle_date_label( 'final_deadline' );
	$winners = ggaia_cycle_date_label( 'winners_announced' );
	$help    = sanitize_email( (string) ggaia_cycle( 'contact_email' ) );

	$project_lines = array();

	foreach ( (array) ( $valid['projects'] ?? array() ) as $i => $project ) {
		$project_lines[] = sprintf(
			/* translators: 1: project number, 2: project name, 3: route, 4: category. */
			__( 'Project %1$d: %2$s (%3$s · %4$s)', 'ggaia' ),
			$i + 1,
			(string) ( $project['project'] ?? '' ),
			(string) ( $project['route'] ?? '' ),
			ggaia_entry_category_label(
				(string) ( $project['category'] ?? '' ),
				(string) ( $project['category_name'] ?? '' )
			)
		);
	}

	if ( ! $project_lines ) {
		$project_lines[] = sprintf(
			/* translators: %s: project name. */
			__( 'Project: %s', 'ggaia' ),
			(string) ( $valid['project'] ?? '' )
		);
	}

	$lines = array();

	if ( '' !== $contact ) {
		$lines[] = sprintf(
			/* translators: %s: contact name. */
			__( 'Hello %s,', 'ggaia' ),
			$contact
		);
		$lines[] = '';
	}

	$lines[] = sprintf(
		/* translators: 1: organisation, 2: cycle year, 3: entry reference. */
		__( 'We have received the application from %1$s for the %2$s cycle. Your reference is %3$s. Keep this reference.', 'ggaia' ),
		$org,
		$year,
		$ref
	);
	$lines[] = '';
	$lines[] = __( 'Projects', 'ggaia' );
	$lines   = array_merge( $lines, $project_lines );
	$lines[] = '';
	$lines[] = sprintf(
		/* translators: 1: amount in whole dollars, 2: early or standard period. */
		__( 'Fee: USD %1$d (%2$s)', 'ggaia' ),
		$total,
		$period
	);

	if ( '' !== $early ) {
		$lines[] = sprintf(
			/* translators: %s: early deadline date. */
			__( 'The early period ends on %s.', 'ggaia' ),
			$early
		);
	}

	if ( '' !== $close ) {
		$lines[] = sprintf(
			/* translators: %s: final deadline date. */
			__( 'Entries close on %s.', 'ggaia' ),
			$close
		);
	}

	if ( '' !== $winners ) {
		$lines[] = sprintf(
			/* translators: %s: winners announced date. */
			__( 'Winners are announced on %s.', 'ggaia' ),
			$winners
		);
	}

	$lines[] = '';
	$lines[] = __( 'The award team will review your entry.', 'ggaia' );

	if ( is_email( $help ) ) {
		$lines[] = sprintf(
			/* translators: %s: contact email. */
			__( 'Write to %s if you have a question.', 'ggaia' ),
			$help
		);
	}

	if ( ggaia_entry_payment_available() && 'paid' !== (string) ( $row['status'] ?? '' ) ) {
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %d: amount in whole dollars. */
			__( 'The fee of USD %d is still outstanding. The award team will follow up about payment.', 'ggaia' ),
			$total
		);
	}

	return implode( "\n", $lines );
}

/**
 * Receipt body after an entry becomes paid.
 *
 * @param int   $id  Entry id.
 * @param array $row Stored row.
 * @return string
 */
function ggaia_applicant_receipt_body( int $id, array $row ): string {
	$ref     = ggaia_entry_reference( $id );
	$contact = trim( (string) ( $row['contact'] ?? '' ) );
	$org     = (string) ( $row['organization'] ?? '' );
	$total   = (int) ( $row['total'] ?? 0 );
	$paid    = (string) ( $row['paid_at'] ?? '' );
	$help    = sanitize_email( (string) ggaia_cycle( 'contact_email' ) );
	$when    = '';

	if ( '' !== $paid ) {
		$stamp = strtotime( $paid );
		$when  = false === $stamp ? $paid : date_i18n( 'j F Y', $stamp );
	}

	$lines = array();

	if ( '' !== $contact ) {
		$lines[] = sprintf(
			/* translators: %s: contact name. */
			__( 'Hello %s,', 'ggaia' ),
			$contact
		);
		$lines[] = '';
	}

	$lines[] = sprintf(
		/* translators: 1: amount in whole dollars, 2: organisation, 3: entry reference. */
		__( 'We have received the payment of USD %1$d for the application from %2$s. Your reference is %3$s. This entry is now complete.', 'ggaia' ),
		$total,
		$org,
		$ref
	);

	if ( '' !== $when ) {
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: paid date. */
			__( 'Paid on %s.', 'ggaia' ),
			$when
		);
	}

	if ( is_email( $help ) ) {
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: contact email. */
			__( 'Write to %s if you have a question.', 'ggaia' ),
			$help
		);
	}

	return implode( "\n", $lines );
}

/**
 * Email the applicant after the entry is stored. Never blocks the insert.
 *
 * @param int   $id    Entry id.
 * @param array $row   Stored row.
 * @param array $valid Validated fields.
 */
function ggaia_mail_applicant_confirmation( int $id, array $row, array $valid ): void {
	if ( ! ggaia_applicant_mail_enabled( 'confirm' ) ) {
		return;
	}

	$subject = sprintf(
		/* translators: %s: entry reference. */
		__( 'Your entry %s has been received', 'ggaia' ),
		ggaia_entry_reference( $id )
	);

	ggaia_mail_applicant(
		$id,
		(string) ( $row['email'] ?? '' ),
		$subject,
		ggaia_applicant_confirmation_body( $id, $row, $valid )
	);
}

/**
 * Email a receipt only when this call is the paid transition.
 *
 * Callers that did not flip the row must pass false so a webhook retry, a
 * state refresh, or Check Stripe cannot send a second copy.
 *
 * @param bool  $transitioned Whether this call marked the entry paid.
 * @param int   $id           Entry id.
 * @param array $row          Stored row when already loaded.
 */
function ggaia_maybe_mail_applicant_receipt( bool $transitioned, int $id, array $row = array() ): void {
	if ( ! $transitioned || ! ggaia_applicant_mail_enabled( 'receipt' ) ) {
		return;
	}

	if ( ! $row ) {
		global $wpdb;

		$table = ggaia_entries_table();
		$found = $wpdb->get_row( $wpdb->prepare( "SELECT email, organization, contact, total, paid_at FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB

		if ( ! is_array( $found ) ) {
			if ( function_exists( 'ggaia_log_security' ) ) {
				ggaia_log_security( 'applicant receipt skipped: missing row', array( 'entry' => $id ) );
			}

			return;
		}

		$row = $found;
	}

	$subject = sprintf(
		/* translators: %s: entry reference. */
		__( 'Payment received for entry %s', 'ggaia' ),
		ggaia_entry_reference( $id )
	);

	ggaia_mail_applicant(
		$id,
		(string) ( $row['email'] ?? '' ),
		$subject,
		ggaia_applicant_receipt_body( $id, $row )
	);
}

/**
 * Load the row and send the receipt after a successful paid transition.
 *
 * @param int $id Entry id.
 */
function ggaia_mail_applicant_receipt( int $id ): void {
	ggaia_maybe_mail_applicant_receipt( true, $id );
}

/**
 * The design's fee arithmetic, server side, so an amount is never taken from the browser.
 *
 * @param int  $projects Number of projects in the application.
 * @param bool $early    Early entry period.
 * @param int  $reports  Optional feedback reports.
 * @return int Total in whole US dollars.
 */
function ggaia_entry_total( int $projects, bool $early, int $reports = 0 ): int {
	$early_fee    = (int) ggaia_cycle( 'fee_early' );
	$standard_fee = (int) ggaia_cycle( 'fee_standard' );
	$additional   = (int) ggaia_cycle( 'fee_additional' );
	$package      = (int) ggaia_cycle( 'fee_package' );
	$feedback     = (int) ggaia_cycle( 'fee_feedback' );

	$projects = max( 1, $projects );
	$total    = $projects >= 3
		? $package + ( $projects - 3 ) * $additional
		: ( $early ? $early_fee : $standard_fee ) + ( $projects - 1 ) * $additional;

	return $total + max( 0, $reports ) * $feedback;
}

add_action( 'rest_api_init', 'ggaia_register_payment_route' );

/**
 * The payment route. Registered always, refused unless payments are on.
 */
function ggaia_register_payment_route(): void {
	$entry_args = array(
		'entry' => array(
			'type'     => 'integer',
			'required' => true,
			'minimum'  => 1,
		),
		'token' => array(
			'type'     => 'string',
			'required' => true,
		),
	);

	register_rest_route(
		'ggaia/v1',
		'/payment-intent',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'ggaia_payment_intent_permission',
			'callback'            => 'ggaia_create_payment_intent',
			'args'                => $entry_args,
		)
	);

	register_rest_route(
		'ggaia/v1',
		'/payment-state',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'ggaia_payment_page_permission',
			'callback'            => 'ggaia_refresh_payment_state',
			'args'                => $entry_args,
		)
	);
}

/**
 * Guard for the payment page routes: payments on and a valid REST nonce.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function ggaia_payment_page_permission( WP_REST_Request $request ) {
	if ( ! ggaia_entry_payment_available() ) {
		return new WP_Error( 'ggaia_payments_off', __( 'Payment is not enabled.', 'ggaia' ), array( 'status' => 403 ) );
	}

	$nonce = (string) $request->get_header( 'x_wp_nonce' );

	if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		ggaia_log_security( 'payment intent refused: bad nonce', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_bad_nonce', __( 'This page has expired. Reload it and try again.', 'ggaia' ), array( 'status' => 403 ) );
	}

	return true;
}

/**
 * Guard for creating a PaymentIntent: the page guard, then a bounded number of
 * intents per IP per hour. Refreshing a declined card does not count against this.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function ggaia_payment_intent_permission( WP_REST_Request $request ) {
	$ok = ggaia_payment_page_permission( $request );

	if ( is_wp_error( $ok ) ) {
		return $ok;
	}

	$key = 'ggaia_pi_' . md5( ggaia_client_ip() );

	if ( ggaia_counter_get( $key ) >= GGAIA_PAYMENT_MAX_PER_HOUR ) {
		ggaia_log_security( 'payment intent refused: rate limit', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_rate_limited', __( 'Too many attempts. Try again later.', 'ggaia' ), array( 'status' => 429 ) );
	}

	return true;
}

/**
 * Whether the early fee applies, decided by the clock and the cycle settings,
 * never by the browser: an amount must not depend on a value the client picked.
 *
 * @return bool
 */
function ggaia_entry_is_early( ?int $now = null ): bool {
	$deadline = (string) ggaia_cycle( 'early_deadline' );

	if ( '' === $deadline ) {
		return false;
	}

	// The page promises 23:59 GMT, so the decision is made in UTC, not in the site's
	// local timezone: a site set to UTC+4 would otherwise charge the standard fee for
	// the last four hours of the early period.
	$stamp = strtotime( $deadline . ' 23:59:59 UTC' );

	return false !== $stamp && ( $now ?? time() ) <= $stamp;
}

/**
 * The entry window in UTC.
 *
 * @return array{open:int,close:int,is_open:bool}
 */
function ggaia_entry_window( ?int $now = null ): array {
	$open  = strtotime( (string) ggaia_cycle( 'entries_open' ) . ' 00:00:00 UTC' );
	$close = strtotime( (string) ggaia_cycle( 'final_deadline' ) . ' 23:59:59 UTC' );
	$now   = $now ?? time();

	$is_open = ( ! $open || $now >= $open ) && ( ! $close || $now <= $close );
	$state   = $is_open ? 'open' : ( ( $open && $now < $open ) ? 'before' : 'after' );

	/**
	 * Filters whether the entry form accepts submissions right now.
	 *
	 * @param bool $is_open Whether the window is open.
	 */
	return array(
		'open'    => (int) $open,
		'close'   => (int) $close,
		'state'   => $state,
		'is_open' => (bool) apply_filters( 'ggaia_accept_entries', $is_open ),
	);
}

/**
 * Create a Stripe test PaymentIntent for the application's fee.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ggaia_create_payment_intent( WP_REST_Request $request ) {
	global $wpdb;

	$table = ggaia_entries_table();
	$id    = (int) $request['entry'];
	$token = (string) $request['token'];
	$entry = ggaia_entry_by_id_and_token( $id, $token );

	if ( ! $entry ) {
		ggaia_log_security( 'payment intent refused: entry token', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_bad_entry', __( 'That entry could not be found. Reload the page and try again.', 'ggaia' ), array( 'status' => 403 ) );
	}

	if ( 'paid' === $entry['status'] ) {
		return new WP_REST_Response(
			array(
				'status'    => 'paid',
				'amount'    => (int) $entry['total'],
				'reference' => sprintf( 'GGAIA-%04d', $id ),
			),
			200
		);
	}

	// The amount is the one computed when the entry was stored, never a value from
	// the browser, and the description names the entry it belongs to.
	$amount = (int) $entry['total'];

	if ( $amount <= 0 ) {
		return new WP_Error( 'ggaia_bad_amount', __( 'That entry has no fee to pay.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$pi_key = 'ggaia_pi_' . md5( ggaia_client_ip() );

	if ( ! ggaia_counter_add( $pi_key, 1, GGAIA_PAYMENT_MAX_PER_HOUR, HOUR_IN_SECONDS ) ) {
		ggaia_log_security( 'payment intent refused: rate limit', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_rate_limited', __( 'Too many attempts. Try again later.', 'ggaia' ), array( 'status' => 429 ) );
	}

	$reuse_statuses = array( 'requires_payment_method', 'requires_confirmation', 'requires_action', 'processing' );

	if ( '' !== (string) $entry['payment_intent'] ) {
		$body = ggaia_stripe_retrieve_intent( (string) $entry['payment_intent'] );

		if ( ! is_wp_error( $body ) && ggaia_stripe_event_matches_entry( $body, $entry ) ) {
			ggaia_entry_record_stripe_state( $id, $body );
			$status = (string) ( $body['status'] ?? '' );

			if ( 'succeeded' === $status ) {
				ggaia_entry_mark_paid( $id, (string) $entry['payment_intent'], 'intent_reuse' );

				return new WP_REST_Response(
					array(
						'status'    => 'paid',
						'amount'    => $amount,
						'reference' => sprintf( 'GGAIA-%04d', $id ),
					),
					200
				);
			}

			if ( in_array( $status, $reuse_statuses, true ) && ! empty( $body['client_secret'] ) ) {
				return new WP_REST_Response(
					array(
						'client_secret' => (string) $body['client_secret'],
						'publishable'   => ggaia_stripe_test_publishable(),
						'amount'        => $amount,
						'currency'      => 'usd',
						'reference'     => sprintf( 'GGAIA-%04d', $id ),
					),
					200
				);
			}
		}
	}

	$response = wp_remote_post(
		'https://api.stripe.com/v1/payment_intents',
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . ggaia_stripe_test_secret(),
			),
			'body'    => array(
				'amount'                             => $amount * 100,
				'currency'                           => 'usd',
				'description'                        => sprintf( 'Global Generative AI Award 2027 · entry %04d', $id ),
				'receipt_email'                      => (string) $entry['email'],
				'automatic_payment_methods[enabled]' => 'true',
				'metadata[entry_id]'                 => (string) $id,
				'metadata[reference]'                => sprintf( 'GGAIA-%04d', $id ),
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		ggaia_log_security( 'stripe unreachable', array( 'ip' => ggaia_client_ip(), 'error' => $response->get_error_message() ) );

		return new WP_Error( 'ggaia_stripe_unreachable', __( 'Payment is temporarily unavailable. Try again in a moment.', 'ggaia' ), array( 'status' => 502 ) );
	}

	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $body ) || empty( $body['client_secret'] ) ) {
		ggaia_log_security(
			'stripe error',
			array(
				'ip'    => ggaia_client_ip(),
				'error' => is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : 'no client_secret',
			)
		);

		return new WP_Error( 'ggaia_stripe_error', __( 'We could not start the payment. Try again in a moment.', 'ggaia' ), array( 'status' => 502 ) );
	}

	$pi_status = ggaia_entry_stripe_state_from_intent( $body );

	if ( '' === $pi_status ) {
		$pi_status = 'requires_payment_method';
	}

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare(
			"UPDATE {$table} SET payment_intent = %s, status = %s, payment_state = %s, payment_checked = %s WHERE id = %d AND status <> %s",
			sanitize_text_field( (string) $body['id'] ),
			'awaiting_payment',
			$pi_status,
			current_time( 'mysql' ),
			$id,
			'paid'
		)
	);

	return new WP_REST_Response(
		array(
			'client_secret' => (string) $body['client_secret'],
			'publishable'   => ggaia_stripe_test_publishable(),
			'amount'        => $amount,
			'currency'      => 'usd',
			'reference'     => sprintf( 'GGAIA-%04d', $id ),
		),
		200
	);
}

/**
 * Ask Stripe what happened to this entry's PaymentIntent and store that state.
 *
 * The browser may call this after a card is declined. The outcome is still
 * Stripe's: the client only names the entry it already holds a token for.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ggaia_refresh_payment_state( WP_REST_Request $request ) {
	$id    = (int) $request['entry'];
	$token = (string) $request['token'];
	$entry = ggaia_entry_by_id_and_token( $id, $token );

	if ( ! $entry ) {
		ggaia_log_security( 'payment state refused: entry token', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_bad_entry', __( 'That entry could not be found. Reload the page and try again.', 'ggaia' ), array( 'status' => 403 ) );
	}

	$reference = sprintf( 'GGAIA-%04d', $id );

	if ( 'paid' === $entry['status'] ) {
		return new WP_REST_Response(
			array(
				'status'        => 'paid',
				'payment_state' => 'succeeded',
				'reference'     => $reference,
			),
			200
		);
	}

	if ( '' === (string) $entry['payment_intent'] ) {
		return new WP_REST_Response(
			array(
				'status'        => (string) $entry['status'],
				'payment_state' => (string) ( $entry['payment_state'] ?? '' ),
				'reference'     => $reference,
			),
			200
		);
	}

	$body = ggaia_stripe_retrieve_intent( (string) $entry['payment_intent'] );

	if ( is_wp_error( $body ) ) {
		return $body;
	}

	if ( ! ggaia_stripe_event_matches_entry( $body, $entry ) ) {
		ggaia_log_security( 'payment state ignored: mismatch', array( 'entry' => $id ) );

		return new WP_REST_Response(
			array(
				'status'        => (string) $entry['status'],
				'payment_state' => (string) ( $entry['payment_state'] ?? '' ),
				'reference'     => $reference,
			),
			200
		);
	}

	if ( 'succeeded' === (string) ( $body['status'] ?? '' ) ) {
		ggaia_entry_mark_paid( $id, (string) $body['id'], 'state_refresh' );

		return new WP_REST_Response(
			array(
				'status'        => 'paid',
				'payment_state' => 'succeeded',
				'reference'     => $reference,
			),
			200
		);
	}

	$state = ggaia_entry_record_stripe_state( $id, $body );

	return new WP_REST_Response(
		array(
			'status'        => (string) $entry['status'],
			'payment_state' => $state,
			'reference'     => $reference,
		),
		200
	);
}

add_action( 'rest_api_init', 'ggaia_register_stripe_webhook' );

/**
 * Stripe calls this. There is no nonce and no cookie, so the signature is the
 * authentication: an unsigned or wrongly signed body is refused before anything
 * is read.
 */
function ggaia_register_stripe_webhook(): void {
	register_rest_route(
		'ggaia/v1',
		'/stripe-webhook',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => 'ggaia_handle_stripe_webhook',
		)
	);
}

/**
 * Verify the signature, then move the entry's status. Idempotent: a repeated
 * event finds the entry already paid and changes nothing.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ggaia_handle_stripe_webhook( WP_REST_Request $request ) {
	$secrets = ggaia_stripe_webhook_secrets();

	if ( ! $secrets ) {
		return new WP_Error( 'ggaia_webhook_off', __( 'Webhook is not configured.', 'ggaia' ), array( 'status' => 503 ) );
	}

	$payload   = (string) $request->get_body();
	$signature = (string) $request->get_header( 'stripe-signature' );
	$parts     = ggaia_stripe_parse_signature_header( $signature );

	if ( '' === $parts['t'] || ! $parts['v1'] ) {
		return new WP_Error( 'ggaia_no_signature', __( 'Missing signature.', 'ggaia' ), array( 'status' => 400 ) );
	}

	if ( abs( time() - (int) $parts['t'] ) > 300 ) {
		return new WP_Error( 'ggaia_stale_signature', __( 'Signature too old.', 'ggaia' ), array( 'status' => 400 ) );
	}

	if ( ! ggaia_stripe_signature_valid( $payload, $parts['t'], $parts['v1'], $secrets ) ) {
		ggaia_log_security( 'stripe webhook refused: signature', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_bad_signature', __( 'Signature does not match.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$event = json_decode( $payload, true );

	if ( ! is_array( $event ) || empty( $event['type'] ) ) {
		return new WP_Error( 'ggaia_bad_event', __( 'Unreadable event.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$intent    = is_array( $event['data']['object'] ?? null ) ? $event['data']['object'] : array();
	$id        = isset( $intent['metadata']['entry_id'] ) ? (int) $intent['metadata']['entry_id'] : 0;
	$intent_id = isset( $intent['id'] ) ? sanitize_text_field( (string) $intent['id'] ) : '';

	if ( ! $id ) {
		return new WP_REST_Response( array( 'received' => true, 'ignored' => 'no entry in metadata' ), 200 );
	}

	global $wpdb;

	$table = ggaia_entries_table();
	$entry = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, payment_intent, total FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB

	if ( ! $entry ) {
		return new WP_REST_Response( array( 'received' => true, 'ignored' => 'unknown entry' ), 200 );
	}

	if ( 'payment_intent.succeeded' === $event['type'] ) {
		if ( 'paid' === $entry['status'] ) {
			return new WP_REST_Response( array( 'received' => true, 'already' => 'paid' ), 200 );
		}

		if ( ! ggaia_stripe_event_matches_entry( $intent, $entry ) ) {
			ggaia_log_security( 'stripe webhook ignored: mismatch', array( 'entry' => $id, 'intent' => $intent_id ) );

			return new WP_REST_Response( array( 'received' => true, 'ignored' => 'mismatch' ), 200 );
		}

		ggaia_entry_mark_paid( $id, $intent_id, 'webhook' );

		return new WP_REST_Response( array( 'received' => true, 'status' => 'paid' ), 200 );
	}

	if ( in_array( $event['type'], array( 'payment_intent.payment_failed', 'payment_intent.canceled' ), true ) ) {
		if ( 'paid' === $entry['status'] ) {
			return new WP_REST_Response( array( 'received' => true, 'status' => 'paid' ), 200 );
		}

		$stored = (string) $entry['payment_intent'];

		if ( '' !== $stored && '' !== $intent_id && ! hash_equals( $stored, $intent_id ) ) {
			return new WP_REST_Response( array( 'received' => true, 'ignored' => 'intent mismatch' ), 200 );
		}

		$fail_state = ggaia_entry_stripe_state_from_intent( $intent );

		if ( 'payment_intent.canceled' === $event['type'] ) {
			$fail_state = 'canceled';
		} elseif ( 'succeeded' !== $fail_state ) {
			$fail_state = 'payment_failed';
		}

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'payment_state'   => $fail_state,
				'payment_checked' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return new WP_REST_Response( array( 'received' => true, 'status' => (string) $entry['status'] ), 200 );
	}

	return new WP_REST_Response( array( 'received' => true, 'ignored' => $event['type'] ), 200 );
}

const GGAIA_ENTRY_MAX_PROJECTS = 10;

/**
 * Word limits the design prints in the form, so the server and the page agree.
 *
 * @return array<string,int>
 */
function ggaia_entry_limits(): array {
	return array(
		'summary' => 100,
		'a1'      => 200,
		'a2'      => 150,
		'a3'      => 150,
		'a4'      => 150,
		'a5'      => 100,
	);
}

/**
 * Categories for the entry form: slug, readable name, form route label.
 *
 * Names come from the stored title, not get_the_title(), so an ampersand stays
 * an ampersand when the script inserts it as plain text. Tags are stripped: the
 * select inserts the string as text. Route membership comes from the entry_route
 * term, not from the item's position in the list. Creators and untagged
 * categories are omitted: the form only offers the two applicant routes.
 *
 * @return array<int, array{0: string, 1: string, 2: string}>
 */
function ggaia_entry_form_categories(): array {
	$labels = array_flip( ggaia_entry_route_map() );
	$list   = array();

	foreach ( get_posts(
		array(
			'post_type'      => 'award_category',
			'posts_per_page' => 20,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
		)
	) as $category ) {
		$id   = is_object( $category ) ? (int) $category->ID : (int) $category;
		$slug = ( is_object( $category ) && isset( $category->post_name ) && '' !== (string) $category->post_name )
			? (string) $category->post_name
			: (string) get_post_field( 'post_name', $id );

		if ( '' === $slug ) {
			continue;
		}

		$title = ( is_object( $category ) && isset( $category->post_title ) )
			? (string) $category->post_title
			: (string) get_post_field( 'post_title', $id );
		$title = ggaia_entry_readable_category_title( $title );

		$terms      = wp_get_post_terms( $id, 'entry_route' );
		$route_slug = '';

		if ( is_array( $terms ) && isset( $terms[0] ) && is_object( $terms[0] ) && ! empty( $terms[0]->slug ) ) {
			$route_slug = (string) $terms[0]->slug;
		}

		$route_label = $labels[ $route_slug ] ?? '';

		if ( '' === $route_label ) {
			continue;
		}

		$list[] = array( $slug, $title, $route_label );
	}

	return $list;
}

/**
 * Decode entities and strip tags from a category title before it is shown or stored.
 *
 * @param string $title Stored post title.
 * @return string
 */
function ggaia_entry_readable_category_title( string $title ): string {
	$title = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	return trim( wp_strip_all_tags( $title ) );
}

/**
 * Category name as submitted, or the slug when no snapshot was stored.
 *
 * @param string $slug Category slug.
 * @param string $name Snapshot of the title at submit, if any.
 * @return string
 */
function ggaia_entry_category_label( string $slug, string $name = '' ): string {
	$name = trim( $name );

	return '' !== $name ? $name : $slug;
}

/**
 * Known award categories with their titles as they should be snapshotted.
 *
 * @return array<string, string> category slug => readable title.
 */
function ggaia_entry_category_titles(): array {
	$map = array();

	foreach ( get_posts(
		array(
			'post_type'      => 'award_category',
			'posts_per_page' => 50,
		)
	) as $category ) {
		$id   = is_object( $category ) ? (int) $category->ID : (int) $category;
		$slug = ( is_object( $category ) && isset( $category->post_name ) && '' !== (string) $category->post_name )
			? (string) $category->post_name
			: (string) get_post_field( 'post_name', $id );

		if ( '' === $slug ) {
			continue;
		}

		$title = ( is_object( $category ) && isset( $category->post_title ) )
			? (string) $category->post_title
			: (string) get_post_field( 'post_title', $id );

		$map[ $slug ] = ggaia_entry_readable_category_title( $title );
	}

	return $map;
}

/**
 * Known award categories with their entry_route term slugs.
 *
 * @return array<string, string> category slug => route term slug.
 */
function ggaia_entry_category_routes(): array {
	$map = array();

	foreach ( get_posts(
		array(
			'post_type'      => 'award_category',
			'posts_per_page' => 50,
			'fields'         => 'ids',
		)
	) as $category_id ) {
		$slug = (string) get_post_field( 'post_name', $category_id );

		if ( '' === $slug ) {
			continue;
		}

		$terms = wp_get_post_terms( (int) $category_id, 'entry_route' );
		$route = '';

		if ( is_array( $terms ) && isset( $terms[0] ) && is_object( $terms[0] ) && ! empty( $terms[0]->slug ) ) {
			$route = (string) $terms[0]->slug;
		}

		$map[ $slug ] = $route;
	}

	return $map;
}

/**
 * Form route labels mapped to entry_route term slugs.
 *
 * @return array<string, string>
 */
function ggaia_entry_route_map(): array {
	return array(
		'Solution providers' => 'solution-providers',
		'Implementers'       => 'implementers',
	);
}

/**
 * Route label on the form → term slug on the category.
 *
 * @param string $label Form route label.
 * @return string
 */
function ggaia_entry_route_slug( string $label ): string {
	$map = ggaia_entry_route_map();

	return $map[ $label ] ?? '';
}

/**
 * Normalize one project row from either flat fields or a projects_detail item.
 *
 * @param array $raw Raw project fields.
 * @return array
 */
function ggaia_entry_normalize_project_raw( array $raw ): array {
	$answers = array();

	foreach ( array( 'a1', 'a2', 'a3', 'a4', 'a5' ) as $i => $key ) {
		$from_answer = (string) ( $raw[ 'answer' . $i ] ?? '' );
		$answers[ $key ] = '' !== trim( (string) ( $raw[ $key ] ?? '' ) ) ? (string) $raw[ $key ] : $from_answer;
	}

	return array(
		'route'    => (string) ( $raw['route'] ?? '' ),
		'category' => (string) ( $raw['category'] ?? '' ),
		'project'  => (string) ( $raw['project'] ?? '' ),
		'summary'  => (string) ( $raw['summary'] ?? '' ),
		'a1'       => $answers['a1'],
		'a2'       => $answers['a2'],
		'a3'       => $answers['a3'],
		'a4'       => $answers['a4'],
		'a5'       => $answers['a5'],
		'report'   => ! empty( $raw['report'] ),
		'video'    => (string) ( $raw['video'] ?? '' ),
	);
}

/**
 * Validate one project's required fields, word limits, route and category.
 *
 * @param array                $raw        Normalized project.
 * @param array<string,string> $cat_routes Category slug → route term slug.
 * @param array<string,string> $cat_titles Category slug → readable title at submit.
 * @param array<string,bool>   $names      Lowercased project names already seen.
 * @param int                  $index      1-based index for messages.
 * @return array|WP_Error
 */
function ggaia_entry_validate_one_project( array $raw, array $cat_routes, array $cat_titles, array &$names, int $index ) {
	$routes = array_keys( ggaia_entry_route_map() );
	$route  = (string) $raw['route'];

	if ( ! in_array( $route, $routes, true ) ) {
		return new WP_Error( 'ggaia_bad_route', __( 'Choose an entry route.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$category = (string) $raw['category'];

	if ( ! array_key_exists( $category, $cat_routes ) ) {
		return new WP_Error( 'ggaia_bad_category', __( 'Choose an award category.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$expected = ggaia_entry_route_slug( $route );
	$actual   = (string) $cat_routes[ $category ];

	// When the category has no route term yet, accept the label alone; otherwise they must match.
	if ( '' !== $actual && $actual !== $expected ) {
		return new WP_Error( 'ggaia_bad_category', __( 'Choose an award category.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$project = sanitize_text_field( (string) $raw['project'] );

	if ( '' === $project ) {
		return new WP_Error( 'ggaia_missing', sprintf( /* translators: %s: field. */ __( 'Missing %s.', 'ggaia' ), 'project' ), array( 'status' => 400 ) );
	}

	$key = strtolower( $project );

	if ( isset( $names[ $key ] ) ) {
		return new WP_Error( 'ggaia_bad_payload', __( 'Use a distinct project name for each project.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$names[ $key ] = true;

	$clean = array(
		'route'         => $route,
		'category'      => $category,
		'category_name' => sanitize_text_field( (string) ( $cat_titles[ $category ] ?? '' ) ),
		'project'       => $project,
		'report'        => ! empty( $raw['report'] ),
	);

	foreach ( array( 'summary', 'a1', 'a2', 'a3', 'a4', 'a5' ) as $field ) {
		if ( '' === trim( (string) ( $raw[ $field ] ?? '' ) ) ) {
			return new WP_Error(
				'ggaia_missing',
				sprintf(
					/* translators: 1: field, 2: project number. */
					__( 'Missing %1$s on project %2$d.', 'ggaia' ),
					$field,
					$index
				),
				array( 'status' => 400 )
			);
		}
	}

	foreach ( ggaia_entry_limits() as $field => $limit ) {
		$value = sanitize_textarea_field( (string) ( $raw[ $field ] ?? '' ) );
		$words = preg_split( '/\s+/', trim( $value ), -1, PREG_SPLIT_NO_EMPTY );

		if ( count( (array) $words ) > $limit ) {
			return new WP_Error(
				'ggaia_too_long',
				sprintf( /* translators: 1: field, 2: limit. */ __( '%1$s is over its %2$d word limit.', 'ggaia' ), $field, $limit ),
				array( 'status' => 400 )
			);
		}

		$clean[ $field ] = $value;
	}

	$video = trim( (string) ( $raw['video'] ?? '' ) );

	if ( '' !== $video ) {
		$video = esc_url_raw( $video );

		if ( '' === $video || ! wp_http_validate_url( $video ) ) {
			return new WP_Error( 'ggaia_bad_url', __( 'A valid website address is required.', 'ggaia' ), array( 'status' => 400 ) );
		}
	}

	$clean['video'] = $video;

	return $clean;
}

/**
 * True only for an explicit yes. The string "false" must not count as agreement.
 *
 * @param mixed $value Raw flag.
 * @return bool
 */
function ggaia_entry_consent_flag( $value ): bool {
	return true === $value || 1 === $value || '1' === $value;
}

/**
 * Whether the applicant ticked both consent boxes, and when.
 *
 * The boxes are the applicant's agreement to the terms and to the accuracy of
 * the submission, so the server requires them even though the form also checks:
 * the client can be bypassed, and the stored payload is the record of what was
 * agreed.
 *
 * @param array $payload Decoded payload.
 * @return array|WP_Error
 */
function ggaia_entry_consent_state( array $payload ) {
	$truth = ggaia_entry_consent_flag( $payload['consent_truth'] ?? false );
	$terms = ggaia_entry_consent_flag( $payload['consent_terms'] ?? false );

	if ( ! $truth || ! $terms ) {
		return new WP_Error(
			'ggaia_missing_consent',
			__( 'Tick both boxes to confirm the information and accept the terms before submitting.', 'ggaia' ),
			array( 'status' => 400 )
		);
	}

	return array(
		'truth' => true,
		'terms' => true,
		'at'    => gmdate( 'c' ),
	);
}

/**
 * Human-readable consent line for the Entries screen.
 *
 * @param array $payload Stored payload.
 * @return string
 */
function ggaia_entry_consent_label( array $payload ): string {
	$consent = is_array( $payload['consent'] ?? null ) ? $payload['consent'] : array();

	if ( empty( $consent['truth'] ) || empty( $consent['terms'] ) || '' === (string) ( $consent['at'] ?? '' ) ) {
		return __( 'Not recorded', 'ggaia' );
	}

	return sprintf(
		/* translators: %s: ISO 8601 timestamp. */
		__( 'Accuracy and terms accepted at %s', 'ggaia' ),
		(string) $consent['at']
	);
}

/**
 * Validate a submission server side. The browser's own validation is a
 * convenience; this is the check that decides.
 *
 * Client project and report integers are ignored. Counts come from
 * projects_detail when present, otherwise from the flat top-level fields.
 *
 * @param array $data Raw submission.
 * @return array|WP_Error Clean values, or the first problem.
 */
function ggaia_entry_validate_submission( array $data ) {
	$text_fields = array( 'organization', 'country', 'city', 'type', 'industry', 'first', 'last', 'title', 'phone' );

	foreach ( $text_fields as $field ) {
		if ( '' === trim( (string) ( $data[ $field ] ?? '' ) ) ) {
			return new WP_Error( 'ggaia_missing', sprintf( /* translators: %s: field. */ __( 'Missing %s.', 'ggaia' ), $field ), array( 'status' => 400 ) );
		}
	}

	// The browser requires a leading + and 7 to 15 digits; the server holds the same line.
	$phone = preg_replace( '/[\s().-]/', '', (string) ( $data['phone'] ?? '' ) );

	if ( ! preg_match( '/^\+[1-9]\d{6,14}$/', (string) $phone ) ) {
		return new WP_Error( 'ggaia_bad_phone', __( 'Enter a phone number with its country code, for example +971 50 123 4567.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$email = sanitize_email( (string) ( $data['email'] ?? '' ) );

	if ( ! is_email( $email ) ) {
		return new WP_Error( 'ggaia_bad_email', __( 'A valid email is required.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$website = esc_url_raw( (string) ( $data['website'] ?? '' ) );

	if ( '' === $website || ! wp_http_validate_url( $website ) ) {
		return new WP_Error( 'ggaia_bad_url', __( 'A valid website address is required.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$sizes = array( '', '1 to 49', '50 to 249', '250 to 999', '1,000 or more' );
	$size  = sanitize_text_field( (string) ( $data['size'] ?? '' ) );

	if ( ! in_array( $size, $sizes, true ) ) {
		$size = '';
	}

	$channels = array( '', 'Search engine', 'LinkedIn', 'Email', 'Colleague or referral', 'Previous participation', 'Event', 'Other' );
	$channel  = sanitize_text_field( (string) ( $data['channel'] ?? '' ) );

	if ( ! in_array( $channel, $channels, true ) ) {
		$channel = '';
	}

	$alternate = sanitize_email( (string) ( $data['alternate'] ?? '' ) );

	if ( '' !== (string) ( $data['alternate'] ?? '' ) && ! is_email( $alternate ) ) {
		return new WP_Error( 'ggaia_bad_email', __( 'A valid email is required.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$clean = array(
		'organization' => sanitize_text_field( (string) $data['organization'] ),
		'country'      => sanitize_text_field( (string) $data['country'] ),
		'city'         => sanitize_text_field( (string) $data['city'] ),
		'website'      => $website,
		'type'         => sanitize_text_field( (string) ( $data['type'] ?? '' ) ),
		'industry'     => sanitize_text_field( (string) $data['industry'] ),
		'size'         => $size,
		'first'        => sanitize_text_field( (string) $data['first'] ),
		'last'         => sanitize_text_field( (string) $data['last'] ),
		'title'        => sanitize_text_field( (string) $data['title'] ),
		'department'   => sanitize_text_field( (string) ( $data['department'] ?? '' ) ),
		'email'        => $email,
		'phone'        => (string) $phone,
		'alternate'    => $alternate,
		'channel'      => $channel,
	);

	$cat_routes = ggaia_entry_category_routes();
	$cat_titles = ggaia_entry_category_titles();
	$raw_list   = array();

	if ( array_key_exists( 'projects_detail', $data ) ) {
		if ( ! is_array( $data['projects_detail'] ) || array() === $data['projects_detail'] ) {
			return new WP_Error( 'ggaia_bad_payload', __( 'The entry did not arrive intact. Reload the page and try again.', 'ggaia' ), array( 'status' => 400 ) );
		}

		foreach ( $data['projects_detail'] as $item ) {
			if ( ! is_array( $item ) ) {
				return new WP_Error( 'ggaia_bad_payload', __( 'The entry did not arrive intact. Reload the page and try again.', 'ggaia' ), array( 'status' => 400 ) );
			}

			$raw_list[] = ggaia_entry_normalize_project_raw( $item );
		}
	} else {
		$raw_list[] = ggaia_entry_normalize_project_raw( $data );
	}

	if ( count( $raw_list ) > GGAIA_ENTRY_MAX_PROJECTS ) {
		return new WP_Error( 'ggaia_bad_payload', __( 'Too many projects in this entry.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$projects = array();
	$names    = array();
	$reports  = 0;

	foreach ( $raw_list as $i => $raw ) {
		$one = ggaia_entry_validate_one_project( $raw, $cat_routes, $cat_titles, $names, $i + 1 );

		if ( is_wp_error( $one ) ) {
			return $one;
		}

		if ( ! empty( $one['report'] ) ) {
			$reports++;
		}

		$projects[] = $one;
	}

	$first = $projects[0];

	$clean['route']          = $first['route'];
	$clean['category']       = $first['category'];
	$clean['category_name']  = $first['category_name'];
	$clean['project']        = $first['project'];
	$clean['summary']   = $first['summary'];
	$clean['a1']        = $first['a1'];
	$clean['a2']        = $first['a2'];
	$clean['a3']        = $first['a3'];
	$clean['a4']        = $first['a4'];
	$clean['a5']        = $first['a5'];
	$clean['projects']  = $projects;
	$clean['project_count'] = count( $projects );
	$clean['report_count']  = $reports;

	$video = '';

	foreach ( $projects as $project ) {
		if ( '' !== (string) ( $project['video'] ?? '' ) ) {
			$video = (string) $project['video'];
			break;
		}
	}

	$clean['video'] = $video;

	return $clean;
}

/**
 * Upload rules for the 30 MB PDF. The file type is decided by the bytes on disk,
 * never by the browser's Content-Type or the name alone.
 *
 * @param array $file One entry from $_FILES.
 * @return true|WP_Error
 */
function ggaia_entry_validate_upload( array $file ) {
	if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
		return new WP_Error( 'ggaia_no_file', __( 'The file did not arrive. Try again.', 'ggaia' ), array( 'status' => 400 ) );
	}

	if ( ! empty( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return new WP_Error( 'ggaia_upload_error', __( 'The upload failed. Try again.', 'ggaia' ), array( 'status' => 400 ) );
	}

	return ggaia_entry_validate_upload_bytes( (string) ( $file['name'] ?? '' ), (int) $file['size'], (string) $file['tmp_name'] );
}

/**
 * The checks that can be made on any file on disk: name, size, type and header.
 * Split out from the upload handler so it can be tested without an HTTP upload.
 *
 * @param string $name Original file name.
 * @param int    $size Size in bytes.
 * @param string $path Path to the file.
 * @return true|WP_Error
 */
function ggaia_entry_validate_upload_bytes( string $name, int $size, string $path ) {
	if ( $size > 30 * MB_IN_BYTES ) {
		return new WP_Error( 'ggaia_too_big', __( 'The PDF must be 30 MB or smaller.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$name = sanitize_file_name( $name );

	// One extension, and it is pdf: rejects report.pdf.php and report.pdf.exe.
	if ( ! preg_match( '/^[A-Za-z0-9._-]+\.pdf$/i', $name ) ) {
		return new WP_Error( 'ggaia_bad_name', __( 'Upload a PDF file.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$check = wp_check_filetype_and_ext( $path, $name, array( 'pdf' => 'application/pdf' ) );

	if ( 'application/pdf' !== $check['type'] || 'pdf' !== strtolower( (string) $check['ext'] ) ) {
		return new WP_Error( 'ggaia_bad_type', __( 'That file is not a PDF.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$head = (string) file_get_contents( $path, false, null, 0, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	if ( '%PDF-' !== $head ) {
		return new WP_Error( 'ggaia_bad_magic', __( 'That file is not a PDF.', 'ggaia' ), array( 'status' => 400 ) );
	}

	return true;
}
