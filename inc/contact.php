<?php
/**
 * Contact page form: server delivery to the award contact address.
 *
 * The contact page carries a shortcode that replaces the old mailto-only form.
 * Submissions use the same wp_mail path as entry notifications (SMTP plugin on site).
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

const GGAIA_CONTACT_MAX_PER_HOUR = 10;

add_shortcode( 'ggaia_contact_form', 'ggaia_contact_form_shortcode' );

/**
 * Whether the request is the public contact page.
 */
function ggaia_is_contact_page(): bool {
	return is_page() && 'contact' === get_post_field( 'post_name', get_queried_object_id() );
}

/**
 * Allowed topic values (must match the select in the form markup).
 *
 * @return string[]
 */
function ggaia_contact_topics(): array {
	return array(
		__( 'Category selection', 'ggaia' ),
		__( 'Eligibility', 'ggaia' ),
		__( 'Entry fees', 'ggaia' ),
		__( 'Winners', 'ggaia' ),
		__( 'Privacy', 'ggaia' ),
		__( 'Other', 'ggaia' ),
	);
}

/**
 * Print the contact form markup.
 *
 * @return string
 */
function ggaia_contact_form_shortcode(): string {
	ggaia_enqueue_contact_assets();

	$topics = ggaia_contact_topics();
	ob_start();
	?>
	<form id="mail" novalidate>
		<label><?php esc_html_e( 'Your name', 'ggaia' ); ?>
			<input type="text" name="name" required maxlength="120" autocomplete="name">
		</label>
		<label><?php esc_html_e( 'Email', 'ggaia' ); ?>
			<input type="email" name="email" required maxlength="190" autocomplete="email">
		</label>
		<label><?php esc_html_e( 'Topic', 'ggaia' ); ?>
			<select name="topic" required>
				<?php foreach ( $topics as $topic ) : ?>
					<option><?php echo esc_html( $topic ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><?php esc_html_e( 'Message', 'ggaia' ); ?>
			<textarea name="message" rows="6" required maxlength="1400"></textarea>
		</label>
		<label class="screen-reader-text"><?php esc_html_e( 'Leave this field empty', 'ggaia' ); ?>
			<input type="text" name="ggaia_hp" id="ggaia_contact_hp" value="" tabindex="-1" autocomplete="off">
		</label>
		<button type="submit" class="primary"><?php esc_html_e( 'Submit', 'ggaia' ); ?></button>
		<p id="mail-status" class="muted" role="status" aria-live="polite" hidden></p>
		<p class="muted"><?php esc_html_e( 'Your message is sent to the award team. We aim to reply from the contact address published on this page.', 'ggaia' ); ?></p>
	</form>
	<?php
	return (string) ob_get_clean();
}

/**
 * Scripts and REST settings for the contact form.
 */
function ggaia_enqueue_contact_assets(): void {
	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;

	wp_enqueue_script(
		'ggaia-contact-form',
		ggaia_asset( 'js/contact-form.js' ),
		array(),
		ggaia_asset_version( 'js/contact-form.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	wp_add_inline_script(
		'ggaia-contact-form',
		'window.ggaiaContact=' . wp_json_encode(
			array(
				'endpoint' => esc_url_raw( rest_url( 'ggaia/v1/contact' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		) . ';',
		'before'
	);
}

/**
 * Counter key for contact submissions per IP per hour.
 */
function ggaia_contact_rate_key(): string {
	return 'ggaia_contact_' . md5( ggaia_client_ip() );
}

add_action( 'rest_api_init', 'ggaia_register_contact_route' );

/**
 * POST /wp-json/ggaia/v1/contact
 */
function ggaia_register_contact_route(): void {
	register_rest_route(
		'ggaia/v1',
		'/contact',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'ggaia_contact_submit_permission',
			'callback'            => 'ggaia_receive_contact',
		)
	);
}

/**
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function ggaia_contact_submit_permission( WP_REST_Request $request ) {
	$nonce = (string) $request->get_header( 'x_wp_nonce' );

	if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		ggaia_log_security( 'contact refused: bad nonce', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_bad_nonce', __( 'This page has expired. Reload it and try again.', 'ggaia' ), array( 'status' => 403 ) );
	}

	$hits = ggaia_counter_get( ggaia_contact_rate_key() );

	if ( $hits >= GGAIA_CONTACT_MAX_PER_HOUR ) {
		ggaia_log_security( 'contact refused: rate limit', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error(
			'ggaia_rate_limited',
			sprintf(
				/* translators: %s: contact email. */
				__( 'Too many messages from this network. Try again later, or write to the award team at %s.', 'ggaia' ),
				(string) ggaia_cycle( 'contact_email' )
			),
			array( 'status' => 429 )
		);
	}

	return true;
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ggaia_receive_contact( WP_REST_Request $request ) {
	if ( '' !== trim( (string) $request->get_param( 'ggaia_hp' ) ) ) {
		ggaia_log_security( 'contact refused: honeypot', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_spam', __( 'Your message could not be sent.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$name    = sanitize_text_field( (string) $request->get_param( 'name' ) );
	$email   = sanitize_email( (string) $request->get_param( 'email' ) );
	$topic   = sanitize_text_field( (string) $request->get_param( 'topic' ) );
	$message = sanitize_textarea_field( (string) $request->get_param( 'message' ) );

	if ( '' === $name || '' === $message ) {
		return new WP_Error( 'ggaia_missing', __( 'Enter your name and message.', 'ggaia' ), array( 'status' => 400 ) );
	}

	if ( ! is_email( $email ) ) {
		return new WP_Error( 'ggaia_bad_email', __( 'Enter a valid email address.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$allowed = ggaia_contact_topics();

	if ( ! in_array( $topic, $allowed, true ) ) {
		return new WP_Error( 'ggaia_bad_topic', __( 'Choose a topic from the list.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$to = sanitize_email( (string) ggaia_cycle( 'contact_email' ) );

	if ( ! is_email( $to ) ) {
		ggaia_log_security( 'contact skipped: no contact address configured' );

		return new WP_Error( 'ggaia_no_recipient', __( 'The contact form is not configured yet. Please write to the team by email.', 'ggaia' ), array( 'status' => 503 ) );
	}

	if ( ! ggaia_counter_add( ggaia_contact_rate_key(), 1, GGAIA_CONTACT_MAX_PER_HOUR, HOUR_IN_SECONDS ) ) {
		ggaia_log_security( 'contact refused: rate limit at send', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error(
			'ggaia_rate_limited',
			sprintf(
				/* translators: %s: contact email. */
				__( 'Too many messages from this network. Try again later, or write to the award team at %s.', 'ggaia' ),
				$to
			),
			array( 'status' => 429 )
		);
	}

	$subject = sprintf(
		/* translators: 1: topic, 2: sender name. */
		__( 'Contact form: %1$s — %2$s', 'ggaia' ),
		$topic,
		$name
	);

	$body_lines = array(
		'Topic: ' . $topic,
		'From: ' . $name . ' <' . $email . '>',
		'',
		$message,
		'',
		'Sent from: ' . home_url( '/contact/' ),
	);

	$sent = wp_mail(
		$to,
		$subject,
		implode( "\n", $body_lines ),
		array(
			'Reply-To: ' . $name . ' <' . $email . '>',
		)
	);

	if ( ! $sent ) {
		ggaia_log_security( 'contact mail failed', array( 'ip' => ggaia_client_ip() ) );
		ggaia_counter_refund( ggaia_contact_rate_key(), 1 );

		return new WP_Error(
			'ggaia_mail_failed',
			__( 'Your message could not be sent. Try again in a moment or write to the award team by email.', 'ggaia' ),
			array( 'status' => 502 )
		);
	}

	return new WP_REST_Response(
		array(
			'ok' => true,
		),
		200
	);
}

add_action( 'admin_init', 'ggaia_migrate_contact_form', 15 );

/**
 * Replace the mailto-only form on the contact page with the live shortcode once.
 */
function ggaia_migrate_contact_form(): void {
	if ( '1' === get_option( 'ggaia_contact_form_version' ) ) {
		return;
	}

	$pages = get_posts(
		array(
			'name'           => 'contact',
			'post_type'      => 'page',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);

	if ( ! $pages ) {
		update_option( 'ggaia_contact_form_version', '1', false );

		return;
	}

	$post_id = (int) $pages[0];
	$content = (string) get_post_field( 'post_content', $post_id );
	$short   = '[ggaia_contact_form]';

	if ( false !== strpos( $content, $short ) ) {
		update_option( 'ggaia_contact_form_version', '1', false );

		return;
	}

	if ( preg_match( '#<form id="mail"[\s\S]*?</form>#', $content ) ) {
		$content = (string) preg_replace( '#<form id="mail"[\s\S]*?</form>#', $short, $content, 1 );
	} elseif ( false === strpos( $content, '<form' ) ) {
		$content = $content . "\n" . $short;
	}

	wp_update_post(
		array(
			'ID'           => $post_id,
			'post_content' => $content,
		)
	);

	update_option( 'ggaia_contact_form_version', '1', false );
}