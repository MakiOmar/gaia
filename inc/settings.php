<?php
/**
 * The cycle settings screen (plan 4.4).
 *
 * Values that appear on more than one page and change once a year live in one
 * option array, so no template carries a date or a fee of its own.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'ggaia_settings_menu' );

/**
 * Settings → Award cycle.
 */
function ggaia_settings_menu(): void {
	add_options_page(
		__( 'Award cycle', 'ggaia' ),
		__( 'Award cycle', 'ggaia' ),
		'manage_options',
		'ggaia-cycle',
		'ggaia_settings_page'
	);
}

add_action( 'admin_init', 'ggaia_register_settings' );

/**
 * One option, one sanitizer.
 */
function ggaia_register_settings(): void {
	register_setting(
		'ggaia_cycle_group',
		'ggaia_cycle',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'ggaia_sanitize_cycle',
			'default'           => array(),
		)
	);
}

/**
 * Sanitize the cycle values by field type.
 *
 * @param array $input Raw input.
 * @return array
 */
function ggaia_sanitize_cycle( $input ): array {
	$input   = is_array( $input ) ? $input : array();
	// Raw option only: ggaia_cycle() overlays key-date roles and must not be written back.
	$stored  = get_option( 'ggaia_cycle', array() );
	$current = wp_parse_args( is_array( $stored ) ? $stored : array(), array() );
	$clean   = array();

	$text = array( 'cycle_number', 'cycle_year', 'entry_page' );

	foreach ( $text as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$clean[ $key ] = sanitize_text_field( $input[ $key ] );
		}
	}

	foreach ( array( 'entries_open', 'early_deadline', 'final_deadline', 'winners_announced' ) as $key ) {
		$owner = function_exists( 'ggaia_key_date_role_owner' ) ? ggaia_key_date_role_owner( $key ) : null;

		if ( $owner ) {
			// Keep the stored fallback while a published key date owns the role.
			$clean[ $key ] = ggaia_normalize_date( (string) ( $current[ $key ] ?? '' ) );
			continue;
		}

		$value = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		$date  = ggaia_normalize_date( $value );

		if ( '' !== $value && '' === $date ) {
			// A typo used to look accepted: the old value was kept and the screen said
			// "Settings saved". Say which field was refused instead.
			add_settings_error(
				'ggaia_cycle',
				'ggaia_bad_date_' . $key,
				sprintf( /* translators: %s: field name. */ __( '%s was not a date, so the stored value was kept.', 'ggaia' ), $key ),
				'error'
			);
		}

		$clean[ $key ] = '' !== $date ? $date : ggaia_normalize_date( (string) ( $current[ $key ] ?? '' ) );
	}

	// Limits: whole numbers, clamped to a sane range so a typo cannot lock the site.
	$limits = array(
		'entry_max_per_hour' => array( 1, 200 ),
		'entry_max_fails'    => array( 1, 1000 ),
		'entry_bytes_mb'     => array( 1, 1024 ),
	);

	foreach ( $limits as $key => $range ) {
		if ( isset( $input[ $key ] ) ) {
			$clean[ $key ] = (string) max( $range[0], min( $range[1], absint( $input[ $key ] ) ) );
		}
	}

	foreach ( array( 'fee_early', 'fee_standard', 'fee_additional', 'fee_package', 'fee_feedback' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$clean[ $key ] = (string) absint( $input[ $key ] );
		}
	}

	foreach ( array( 'contact_email', 'notify_email' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$clean[ $key ] = sanitize_email( $input[ $key ] );
		}
	}

	if ( isset( $input['linkedin_url'] ) ) {
		$clean['linkedin_url'] = esc_url_raw( $input['linkedin_url'] );
	}

	// Hidden empty field posts '' when unticked, so the off state is stored.
	foreach ( array( 'payments_enabled', 'applicant_confirm', 'applicant_receipt' ) as $key ) {
		if ( array_key_exists( $key, $input ) ) {
			$clean[ $key ] = '1' === (string) $input[ $key ] ? '1' : '';
		}
	}

	if ( array_key_exists( 'newsletter_enabled', $input ) ) {
		$clean['newsletter_enabled'] = '1' === (string) $input['newsletter_enabled'] ? '1' : '';
	}

	return array_merge( $current, $clean );
}

/**
 * The screen.
 */
function ggaia_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$stored = get_option( 'ggaia_cycle', array() );
	$stored = is_array( $stored ) ? $stored : array();
	$cycle  = ggaia_cycle();

	$date_roles = array( 'entries_open', 'early_deadline', 'final_deadline', 'winners_announced' );

	$fields = array(
		'cycle_number'       => array( __( 'Cycle number', 'ggaia' ), 'text', __( 'Word used in kickers, for example Five.', 'ggaia' ) ),
		'cycle_year'         => array( __( 'Cycle year', 'ggaia' ), 'text', __( 'Used in kickers, the edition label and the calendar file name.', 'ggaia' ) ),
		'entries_open'       => array( __( 'Entries open', 'ggaia' ), 'date', '' ),
		'early_deadline'     => array( __( 'Early deadline', 'ggaia' ), 'date', '' ),
		'final_deadline'     => array( __( 'Final deadline', 'ggaia' ), 'date', '' ),
		'winners_announced'  => array( __( 'Winners announced', 'ggaia' ), 'date', '' ),
		'fee_early'          => array( __( 'Fee: early', 'ggaia' ), 'number', '' ),
		'fee_standard'       => array( __( 'Fee: standard', 'ggaia' ), 'number', '' ),
		'fee_additional'     => array( __( 'Fee: additional project', 'ggaia' ), 'number', '' ),
		'fee_package'        => array( __( 'Fee: three-project package', 'ggaia' ), 'number', '' ),
		'fee_feedback'       => array( __( 'Fee: feedback report', 'ggaia' ), 'number', '' ),
		'contact_email'      => array( __( 'Contact email', 'ggaia' ), 'email', __( 'Contact page and footer.', 'ggaia' ) ),
		'notify_email'       => array( __( 'Entry notifications', 'ggaia' ), 'email', __( 'Where a new entry is announced. Defaults to the address the contact page publishes.', 'ggaia' ) ),
		'linkedin_url'       => array( __( 'LinkedIn URL', 'ggaia' ), 'url', '' ),
		'entry_page'         => array( __( 'Entry page path', 'ggaia' ), 'text', __( 'For example /apply-now/.', 'ggaia' ) ),
		'entry_max_per_hour' => array( __( 'Accepted submissions per IP per hour', 'ggaia' ), 'number', __( 'Default 20 (same as the theme constant). How many entries one network address may submit in an hour.', 'ggaia' ) ),
		'entry_max_fails'    => array( __( 'Rejected attempts per IP per hour', 'ggaia' ), 'number', __( 'Default 40. How many invalid attempts one address may make before it is refused for an hour.', 'ggaia' ) ),
		'entry_bytes_mb'     => array( __( 'Upload bytes per IP per hour (MB)', 'ggaia' ), 'number', __( 'Default 120. Total upload size one address may send in an hour. A three-project entry can send three 30 MB PDFs.', 'ggaia' ) ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Award cycle', 'ggaia' ); ?></h1>
		<p class="description"><?php esc_html_e( 'These values feed the kickers, the fee tables, the entry button and the footer. Operational dates are overridden by a published Key date that claims the matching role.', 'ggaia' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'ggaia_cycle_group' ); ?>
			<table class="form-table" role="presentation">
				<tbody>
				<?php foreach ( $fields as $key => $meta ) : ?>
					<?php
					$is_date = in_array( $key, $date_roles, true );
					$owner   = $is_date ? ggaia_key_date_role_owner( $key ) : null;
					$value   = $is_date ? ( $stored[ $key ] ?? ( $cycle[ $key ] ?? '' ) ) : ( $cycle[ $key ] ?? '' );
					$readonly = (bool) $owner;
					?>
					<tr>
						<th scope="row"><label for="ggaia-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $meta[0] ); ?></label></th>
						<td>
							<input
								type="<?php echo esc_attr( $meta[1] ); ?>"
								id="ggaia-<?php echo esc_attr( $key ); ?>"
								name="ggaia_cycle[<?php echo esc_attr( $key ); ?>]"
								value="<?php echo esc_attr( (string) $value ); ?>"
								class="regular-text"
								<?php echo $readonly ? 'readonly' : ''; ?>
							>
							<?php if ( $owner ) : ?>
								<p class="description">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: effective date, 2: key date title. */
											__( 'Effective: %1$s, from Key date “%2$s”.', 'ggaia' ),
											$owner['date'],
											$owner['title']
										)
									);
									?>
									<a href="<?php echo esc_url( get_edit_post_link( $owner['id'], 'raw' ) ); ?>"><?php esc_html_e( 'Edit key date', 'ggaia' ); ?></a>
								</p>
							<?php elseif ( $is_date ) : ?>
								<p class="description"><?php esc_html_e( 'Effective: this setting. No published key date has this role.', 'ggaia' ); ?></p>
							<?php elseif ( $meta[2] ) : ?>
								<p class="description"><?php echo esc_html( $meta[2] ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Payments', 'ggaia' ); ?></th>
						<td>
							<input type="hidden" name="ggaia_cycle[payments_enabled]" value="">
							<label for="ggaia-payments-enabled">
								<input
									type="checkbox"
									id="ggaia-payments-enabled"
									name="ggaia_cycle[payments_enabled]"
									value="1"
									<?php checked( '1', (string) ( $cycle['payments_enabled'] ?? '' ) ); ?>
								>
								<?php esc_html_e( 'Take payments for entries', 'ggaia' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. When on, the entry form asks for the fee through Stripe and offers only the paid path. Payments still need the Stripe keys in wp-config.php; without them this stays off, so the form never shows a pay button it cannot honour.', 'ggaia' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Applicant emails', 'ggaia' ); ?></th>
						<td>
							<input type="hidden" name="ggaia_cycle[applicant_confirm]" value="">
							<label for="ggaia-applicant-confirm">
								<input
									type="checkbox"
									id="ggaia-applicant-confirm"
									name="ggaia_cycle[applicant_confirm]"
									value="1"
									<?php checked( '1', (string) ( $cycle['applicant_confirm'] ?? '1' ) ); ?>
								>
								<?php esc_html_e( 'Email a confirmation when an entry is stored', 'ggaia' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'On by default. Sends the applicant their reference, organisation, projects, fee and what happens next. A mail failure is logged and never rolls back the stored entry.', 'ggaia' ); ?></p>
							<input type="hidden" name="ggaia_cycle[applicant_receipt]" value="">
							<label for="ggaia-applicant-receipt">
								<input
									type="checkbox"
									id="ggaia-applicant-receipt"
									name="ggaia_cycle[applicant_receipt]"
									value="1"
									<?php checked( '1', (string) ( $cycle['applicant_receipt'] ?? '1' ) ); ?>
								>
								<?php esc_html_e( 'Email a receipt when payment is confirmed', 'ggaia' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'On by default. Sends once when the entry actually becomes paid, whichever route performs the transition. A declined or abandoned payment sends nothing.', 'ggaia' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Newsletter', 'ggaia' ); ?></th>
						<td>
							<input type="hidden" name="ggaia_cycle[newsletter_enabled]" value="">
							<label for="ggaia-newsletter-enabled">
								<input
									type="checkbox"
									id="ggaia-newsletter-enabled"
									name="ggaia_cycle[newsletter_enabled]"
									value="1"
									<?php checked( '1', (string) ( $cycle['newsletter_enabled'] ?? '' ) ); ?>
								>
								<?php esc_html_e( 'Offer newsletter signup on the entry form', 'ggaia' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. When on, applicants may opt in on the review step and the server adds them to MailerLite. Requires GGAIA_MAILERLITE_API_TOKEN and GGAIA_MAILERLITE_GROUP_ID in wp-config.php; without them the checkbox stays hidden.', 'ggaia' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
