<?php
/**
 * Cycle values.
 *
 * Phase 1 needs the shell to know the cycle year, the kicker and the entry button,
 * so this file reads one option array with the plan's defaults. The settings screen
 * that writes that option is phase 2; until it exists get_option() returns false and
 * the defaults below apply, which is why the shell already renders correctly.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cycle values, or one of them.
 *
 * @param string $key Optional key.
 * @return mixed
 */
function ggaia_cycle( string $key = '' ) {
	// Resolved once per request: the value only changes when the settings are saved,
	// and the kicker, fees, dates, entry button and footer all ask for it.
	global $ggaia_request_cache;

	if ( ! is_array( $ggaia_request_cache ) ) {
		$ggaia_request_cache = array();
	}

	if ( isset( $ggaia_request_cache['cycle'] ) ) {
		$cycle = $ggaia_request_cache['cycle'];
	} else {
		$defaults = array(
			'cycle_number'      => 'Five',
			'cycle_year'        => 2027,
			'entries_open'      => '2027-01-01',
			'early_deadline'    => '2027-03-31',
			'final_deadline'    => '2027-06-30',
			'winners_announced' => '2027-09-15',
			'fee_early'         => '549',
			'fee_standard'      => '599',
			'fee_additional'    => '499',
			'fee_package'       => '1499',
			'fee_feedback'      => '299',
			'contact_email'     => 'info@generativeaiawards.com',
			'notify_email'      => 'info@generativeaiawards.com',
			'linkedin_url'      => 'https://www.linkedin.com/company/ai-award/',
			'entry_page'        => '/apply-now/',
			'payments_enabled'   => '',
			'newsletter_enabled' => '',
			'applicant_confirm'  => '1',
			'applicant_receipt'  => '1',
			'entry_max_per_hour' => 20,
			'entry_max_fails'    => 40,
			'entry_bytes_mb'     => 120,
		);

		$stored = get_option( 'ggaia_cycle', array() );
		$cycle  = wp_parse_args( is_array( $stored ) ? $stored : array(), $defaults );

		// The four dates that drive logic come from the Key dates list, which is what an
		// editor actually edits. The options above are the fallback for a site whose
		// list has not been filled in yet, so the two cannot disagree.
		foreach ( ggaia_key_date_roles() as $role => $date ) {
			if ( array_key_exists( $role, $defaults ) && '' !== $date ) {
				$cycle[ $role ] = $date;
			}
		}

		/**
		 * Filters the cycle values.
		 *
		 * @param array $cycle Cycle values.
		 */
		$cycle = apply_filters( 'ggaia_cycle', $cycle );

		$ggaia_request_cache['cycle'] = $cycle;
	}

	if ( '' === $key ) {
		return $cycle;
	}

	return $cycle[ $key ] ?? '';
}

/**
 * The section kicker every template prints, for example "CYCLE FIVE · 2027".
 *
 * @return string
 */
function ggaia_kicker(): string {
	return strtoupper(
		sprintf(
			/* translators: 1: cycle number word, 2: cycle year. */
			__( 'Cycle %1$s · %2$s', 'ggaia' ),
			ggaia_cycle( 'cycle_number' ),
			ggaia_cycle( 'cycle_year' )
		)
	);
}

/**
 * URL of the entry page.
 *
 * @return string
 */
function ggaia_entry_url(): string {
	return home_url( ggaia_cycle( 'entry_page' ) );
}

/**
 * Entry button label: "Apply Now" once entries are open, "Prepare entry" before that.
 * The static build did this with a hardcoded date in site.js; here it compares today
 * with the cycle's own dates, so it cannot drift.
 *
 * @return string
 */
function ggaia_entry_label(): string {
	$opens  = strtotime( ggaia_cycle( 'entries_open' ) . ' 00:00:00 UTC' );
	$closes = strtotime( ggaia_cycle( 'final_deadline' ) . ' 23:59:59 UTC' );
	$now    = time();

	if ( $opens && $closes && $now >= $opens && $now <= $closes ) {
		return __( 'Apply Now', 'ggaia' );
	}

	return __( 'Prepare entry', 'ggaia' );
}

/**
 * The key dates that carry a role, by role. Cached per request.
 *
 * @return array<string,string>
 */
function ggaia_key_date_roles(): array {
	return ggaia_request_cached( 'key_date_roles', 'ggaia_build_key_date_roles' );
}

/**
 * Build the role → date map. Cached by ggaia_key_date_roles(), so a save in the
 * same request clears it through ggaia_flush_request_cache().
 *
 * Only published key dates apply. When two published rows share a role, the
 * lowest post ID wins so the map cannot flap with get_posts order.
 *
 * @return array<string,string>
 */
function ggaia_build_key_date_roles(): array {
	$roles = array();
	$owners = array();

	foreach ( get_posts(
		array(
			'post_type'      => 'key_date',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		)
	) as $date_id ) {
		$date_id = (int) $date_id;
		$role    = (string) get_post_meta( $date_id, 'role', true );
		// ACF stores a date picker as Ymd; everything else in the theme expects Y-m-d.
		$date = ggaia_normalize_date( (string) get_post_meta( $date_id, 'date', true ) );

		if ( '' === $role || '' === $date ) {
			continue;
		}

		if ( isset( $owners[ $role ] ) && $owners[ $role ] < $date_id ) {
			continue;
		}

		$owners[ $role ] = $date_id;
		$roles[ $role ]  = $date;
	}

	return $roles;
}

/**
 * Published key-date post that owns a role, if any.
 *
 * @param string $role Role key.
 * @return array{id:int,title:string,date:string}|null
 */
function ggaia_key_date_role_owner( string $role ): ?array {
	if ( '' === $role ) {
		return null;
	}

	$owner_id = 0;
	$owner    = null;

	foreach ( get_posts(
		array(
			'post_type'      => 'key_date',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		)
	) as $date_id ) {
		$date_id = (int) $date_id;

		if ( (string) get_post_meta( $date_id, 'role', true ) !== $role ) {
			continue;
		}

		$date = ggaia_normalize_date( (string) get_post_meta( $date_id, 'date', true ) );

		if ( '' === $date ) {
			continue;
		}

		if ( 0 === $owner_id || $date_id < $owner_id ) {
			$owner_id = $date_id;
			$owner    = array(
				'id'    => $date_id,
				'title' => (string) get_the_title( $date_id ),
				'date'  => $date,
			);
		}
	}

	return $owner;
}

add_action( 'save_post_key_date', 'ggaia_guard_key_date_role', 30, 2 );
add_filter( 'acf/validate_value/name=role', 'ggaia_validate_key_date_role', 10, 4 );

/**
 * Reject a role another key date already owns.
 *
 * @param bool   $valid Whether valid so far.
 * @param mixed  $value Field value.
 * @param array  $field Field.
 * @param string $input Input name.
 * @return bool|string
 */
function ggaia_validate_key_date_role( $valid, $value, $field, $input ) {
	if ( true !== $valid || '' === (string) $value ) {
		return $valid;
	}

	$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	foreach ( get_posts(
		array(
			'post_type'      => 'key_date',
			'post_status'    => 'any',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'post__not_in'   => $post_id ? array( $post_id ) : array(),
		)
	) as $other_id ) {
		if ( (string) get_post_meta( (int) $other_id, 'role', true ) === (string) $value ) {
			return __( 'Another key date already has this role.', 'ggaia' );
		}
	}

	return $valid;
}

/**
 * Clear a duplicate role after save and tell the editor.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function ggaia_guard_key_date_role( int $post_id, $post ): void {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
		return;
	}

	$role = (string) get_post_meta( $post_id, 'role', true );

	if ( '' === $role ) {
		return;
	}

	foreach ( get_posts(
		array(
			'post_type'      => 'key_date',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'post__not_in'   => array( $post_id ),
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	) as $other_id ) {
		$other_id = (int) $other_id;

		if ( (string) get_post_meta( $other_id, 'role', true ) !== $role ) {
			continue;
		}

		if ( $other_id < $post_id ) {
			delete_post_meta( $post_id, 'role' );
			ggaia_key_date_notice(
				sprintf(
					/* translators: %s: key date title. */
					__( 'That role is already owned by “%s”, so it was cleared on this date.', 'ggaia' ),
					get_the_title( $other_id )
				)
			);
			return;
		}
	}
}

/**
 * Queue a one-shot admin notice for the user who just saved a key date.
 *
 * @param string $message Message text.
 */
function ggaia_key_date_notice( string $message ): void {
	$user_id = get_current_user_id();

	if ( $user_id < 1 || '' === $message ) {
		return;
	}

	set_transient( 'ggaia_key_date_notice_' . $user_id, $message, 60 );
}

add_action( 'admin_notices', 'ggaia_key_date_notice_render' );

/**
 * Show and clear a pending key-date notice for the current admin.
 */
function ggaia_key_date_notice_render(): void {
	$user_id = get_current_user_id();

	if ( $user_id < 1 ) {
		return;
	}

	$key     = 'ggaia_key_date_notice_' . $user_id;
	$message = get_transient( $key );

	if ( ! is_string( $message ) || '' === $message ) {
		return;
	}

	delete_transient( $key );

	echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
}

/**
 * Accept Ymd, Y-m-d or a timestamp and return Y-m-d, or '' when it is not a date.
 *
 * @param string $value Raw value.
 * @return string
 */
function ggaia_normalize_date( string $value ): string {
	$value = trim( $value );

	if ( '' === $value ) {
		return '';
	}

	if ( preg_match( '/^\d{8}$/', $value ) ) {
		$value = substr( $value, 0, 4 ) . '-' . substr( $value, 4, 2 ) . '-' . substr( $value, 6, 2 );
	}

	$date = DateTime::createFromFormat( 'Y-m-d', $value );

	return ( $date && $date->format( 'Y-m-d' ) === $value ) ? $value : '';
}
