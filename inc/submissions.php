<?php
/**
 * Entry submissions: storage, the private PDF, notification and the admin screen.
 *
 * A submission arrives by POST from the entry form, is validated server side with
 * the same rules the browser applies, is written to one table, and its PDF goes to
 * a directory that the web server refuses to serve. The only way to read a file
 * back is the download handler below, which needs the capability and a nonce.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

const GGAIA_ENTRIES_DB_VERSION = '7';
const GGAIA_ENTRY_CAP           = 'ggaia_view_entries';
const GGAIA_ENTRY_DELETE_CAP    = 'ggaia_delete_entries';
const GGAIA_ENTRY_MAX_PER_HOUR = 20;
const GGAIA_ENTRY_BYTES_MB     = 120;
const GGAIA_ENTRY_MAX_FAILS    = 40;

/**
 * The submissions table name.
 *
 * @return string
 */
function ggaia_entries_table(): string {
	global $wpdb;

	return $wpdb->prefix . 'ggaia_entries';
}

add_action( 'init', 'ggaia_maybe_install_entries', 5 );
add_action( 'admin_init', 'ggaia_maybe_install_entries' );

/**
 * Create the table and grant capabilities. Runs on init so the public entry
 * route can create the table before anyone opens wp-admin after a schema bump.
 */
function ggaia_maybe_install_entries(): void {
	$role = get_role( 'administrator' );

	if ( $role ) {
		if ( ! $role->has_cap( GGAIA_ENTRY_CAP ) ) {
			$role->add_cap( GGAIA_ENTRY_CAP );
		}

		if ( ! $role->has_cap( GGAIA_ENTRY_DELETE_CAP ) ) {
			$role->add_cap( GGAIA_ENTRY_DELETE_CAP );
		}
	}

	if ( GGAIA_ENTRIES_DB_VERSION === get_option( 'ggaia_entries_db' ) ) {
		return;
	}

	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = ggaia_entries_table();
	$charset = $wpdb->get_charset_collate();

	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'received',
			payment_intent varchar(190) NOT NULL DEFAULT '',
			paid_at datetime DEFAULT NULL,
			payment_state varchar(40) NOT NULL DEFAULT '',
			payment_checked datetime DEFAULT NULL,
			access_token char(64) NOT NULL DEFAULT '',
			organization varchar(190) NOT NULL DEFAULT '',
			contact varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			route varchar(60) NOT NULL DEFAULT '',
			category varchar(190) NOT NULL DEFAULT '',
			category_name varchar(190) NOT NULL DEFAULT '',
			projects int NOT NULL DEFAULT 1,
			early tinyint(1) NOT NULL DEFAULT 0,
			total int NOT NULL DEFAULT 0,
			payload longtext NOT NULL,
			pdf_path varchar(255) NOT NULL DEFAULT '',
			pdf_name varchar(190) NOT NULL DEFAULT '',
			pdf_size bigint(20) unsigned NOT NULL DEFAULT 0,
			video_url varchar(255) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			draft_id varchar(20) DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY email (email),
			KEY payment_intent (payment_intent),
			UNIQUE KEY draft_id (draft_id)
		) {$charset};"
	);

	$counters = $wpdb->prefix . 'ggaia_counters';

	// InnoDB is required: ggaia_counter_add() uses START TRANSACTION and SELECT FOR UPDATE.
	dbDelta(
		"CREATE TABLE {$counters} (
			counter_key varchar(191) NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			expires datetime NOT NULL,
			PRIMARY KEY  (counter_key)
		) {$charset} ENGINE=InnoDB;"
	);

	// Existing installs may still be on MyISAM; force the engine the counters rely on.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "ALTER TABLE {$counters} ENGINE=InnoDB" );

	$engine = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare(
			'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			$counters
		)
	);

	if ( $engine && 'InnoDB' !== $engine ) {
		ggaia_log_security(
			'counters table is not InnoDB; rate limits are not atomic under concurrency',
			array( 'engine' => (string) $engine )
		);
	}

	update_option( 'ggaia_entries_db', GGAIA_ENTRIES_DB_VERSION );
}

/**
 * Counters table name.
 *
 * @return string
 */
function ggaia_counters_table(): string {
	global $wpdb;

	return $wpdb->prefix . 'ggaia_counters';
}

/**
 * Atomically add to a rate-limit counter. Returns false when the new total would
 * exceed $limit (nothing is written in that case).
 *
 * @param string $key    Counter key.
 * @param int    $amount Amount to add (at least 1).
 * @param int    $limit  Inclusive maximum after the add.
 * @param int    $ttl    Seconds until the counter resets.
 * @return bool
 */
function ggaia_counter_add( string $key, int $amount, int $limit, int $ttl ): bool {
	global $wpdb;

	$key    = substr( $key, 0, 191 );
	$amount = max( 1, $amount );
	$limit  = max( 1, $limit );
	$ttl    = max( 1, $ttl );
	$table  = ggaia_counters_table();
	$now    = gmdate( 'Y-m-d H:i:s' );
	$expiry = gmdate( 'Y-m-d H:i:s', time() + $ttl );

	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare( "SELECT hits, expires FROM {$table} WHERE counter_key = %s FOR UPDATE", $key ),
		ARRAY_A
	);

	$hits = 0;

	if ( $row && (string) $row['expires'] > $now ) {
		$hits = (int) $row['hits'];
	}

	if ( ( $hits + $amount ) > $limit ) {
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return false;
	}

	$new_hits = $hits + $amount;
	$new_exp  = ( $row && (string) $row['expires'] > $now ) ? (string) $row['expires'] : $expiry;

	if ( $row ) {
		$ok = false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'hits'    => $new_hits,
				'expires' => $new_exp,
			),
			array( 'counter_key' => $key ),
			array( '%d', '%s' ),
			array( '%s' )
		);
	} else {
		$ok = false !== $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'counter_key' => $key,
				'hits'        => $new_hits,
				'expires'     => $new_exp,
			),
			array( '%s', '%d', '%s' )
		);
	}

	if ( ! $ok ) {
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return false;
	}

	$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	return true;
}

/**
 * Atomically subtract from a rate-limit counter after a failed submission.
 *
 * Used to give back an accept slot or byte charge that was taken before storage
 * failed. Never goes below zero; missing or expired rows are a no-op.
 *
 * @param string $key    Counter key.
 * @param int    $amount Amount to subtract (at least 1).
 * @return void
 */
function ggaia_counter_refund( string $key, int $amount ): void {
	global $wpdb;

	$key    = substr( $key, 0, 191 );
	$amount = max( 1, $amount );
	$table  = ggaia_counters_table();
	$now    = gmdate( 'Y-m-d H:i:s' );

	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare( "SELECT hits, expires FROM {$table} WHERE counter_key = %s FOR UPDATE", $key ),
		ARRAY_A
	);

	if ( ! $row || (string) $row['expires'] <= $now ) {
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return;
	}

	$new_hits = max( 0, (int) $row['hits'] - $amount );

	$ok = false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$table,
		array( 'hits' => $new_hits ),
		array( 'counter_key' => $key ),
		array( '%d' ),
		array( '%s' )
	);

	if ( ! $ok ) {
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return;
	}

	$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Current counter value, or 0 when missing/expired.
 *
 * @param string $key Counter key.
 * @return int
 */
function ggaia_counter_get( string $key ): int {
	global $wpdb;

	$table = ggaia_counters_table();
	$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare( "SELECT hits, expires FROM {$table} WHERE counter_key = %s", substr( $key, 0, 191 ) ),
		ARRAY_A
	);

	if ( ! $row || (string) $row['expires'] <= gmdate( 'Y-m-d H:i:s' ) ) {
		return 0;
	}

	return (int) $row['hits'];
}

/**
 * Delete one counter row.
 *
 * @param string $key Counter key.
 */
function ggaia_counter_delete( string $key ): void {
	global $wpdb;

	$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		ggaia_counters_table(),
		array( 'counter_key' => substr( $key, 0, 191 ) ),
		array( '%s' )
	);
}

/**
 * Whether an absolute path sits inside a web-reachable root.
 *
 * @param string $path Absolute path.
 * @return bool
 */
function ggaia_path_is_web_reachable( string $path ): bool {
	$real = realpath( $path );

	if ( false === $real ) {
		$parent = realpath( dirname( $path ) );
		$real   = false !== $parent ? $parent . DIRECTORY_SEPARATOR . basename( $path ) : $path;
	}

	$real  = wp_normalize_path( $real );
	$roots = array(
		wp_normalize_path( rtrim( ABSPATH, '/\\' ) ),
	);

	if ( defined( 'WP_CONTENT_DIR' ) ) {
		$roots[] = wp_normalize_path( rtrim( (string) WP_CONTENT_DIR, '/\\' ) );
	}

	$uploads = wp_upload_dir( null, false );

	if ( ! empty( $uploads['basedir'] ) ) {
		$roots[] = wp_normalize_path( rtrim( (string) $uploads['basedir'], '/\\' ) );
	}

	if ( defined( 'GGAIA_WEB_ROOT' ) && '' !== (string) GGAIA_WEB_ROOT ) {
		$roots[] = wp_normalize_path( rtrim( (string) GGAIA_WEB_ROOT, '/\\' ) );
	}

	if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
		$roots[] = wp_normalize_path( rtrim( (string) wp_unslash( $_SERVER['DOCUMENT_ROOT'] ), '/\\' ) );
	}

	foreach ( array_unique( $roots ) as $root ) {
		if ( '' === $root ) {
			continue;
		}

		if ( $real === $root || 0 === strpos( $real . '/', $root . '/' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * The private directory for uploaded evidence.
 *
 * Must sit outside the web root. Set GGAIA_ENTRIES_DIR (or the ggaia_entries_path
 * filter) to an absolute path the web server cannot serve. When unset, the theme
 * tries a sibling of ABSPATH named ggaia-private-entries, and refuses it when that
 * sibling is still web-reachable (common on WAMP when WordPress lives in a subfolder).
 *
 * @return string Absolute path with no trailing slash, or '' when none can be made.
 */
function ggaia_entries_dir(): string {
	static $resolved = null;

	if ( null !== $resolved ) {
		return $resolved;
	}

	$resolved = '';

	$custom = defined( 'GGAIA_ENTRIES_DIR' ) ? (string) GGAIA_ENTRIES_DIR : '';

	if ( '' === $custom ) {
		/** Filters the absolute path of the private entries directory. */
		$custom = (string) apply_filters( 'ggaia_entries_path', '' );
	}

	$candidates = array();

	if ( '' !== $custom ) {
		$candidates[] = $custom;
	} else {
		$candidates[] = trailingslashit( dirname( rtrim( ABSPATH, '/\\' ) ) ) . 'ggaia-private-entries';
	}

	foreach ( $candidates as $candidate ) {
		$candidate = rtrim( $candidate, '/\\' );

		if ( ggaia_path_is_web_reachable( $candidate ) ) {
			ggaia_log_security( 'entry dir refused: web reachable', array( 'path' => $candidate ) );
			continue;
		}

		if ( is_dir( $candidate ) || wp_mkdir_p( $candidate ) ) {
			if ( is_dir( $candidate ) && is_writable( $candidate ) ) {
				$resolved = $candidate;
				break;
			}
		}
	}

	return $resolved;
}

/**
 * Stored PDF basenames for one entry row (payload files list, or legacy pdf_path).
 *
 * @param array $entry Row.
 * @return array<int, array{path:string,name:string,size:int}>
 */
function ggaia_entry_files_from_row( array $entry ): array {
	$payload = json_decode( (string) ( $entry['payload'] ?? '' ), true );
	$files   = array();

	if ( is_array( $payload ) && ! empty( $payload['files'] ) && is_array( $payload['files'] ) ) {
		foreach ( $payload['files'] as $file ) {
			if ( ! is_array( $file ) ) {
				continue;
			}

			$path = basename( (string) ( $file['path'] ?? '' ) );

			if ( ! preg_match( '/^[A-Za-z0-9]{32}\.pdf$/', $path ) ) {
				continue;
			}

			$files[] = array(
				'path' => $path,
				'name' => sanitize_file_name( (string) ( $file['name'] ?? $path ) ),
				'size' => (int) ( $file['size'] ?? 0 ),
			);
		}
	}

	if ( $files ) {
		return $files;
	}

	$path = basename( (string) ( $entry['pdf_path'] ?? '' ) );

	if ( preg_match( '/^[A-Za-z0-9]{32}\.pdf$/', $path ) ) {
		$files[] = array(
			'path' => $path,
			'name' => sanitize_file_name( (string) ( $entry['pdf_name'] ?? $path ) ),
			'size' => (int) ( $entry['pdf_size'] ?? 0 ),
		);
	}

	return $files;
}

/**
 * Normalize uploaded PDF fields into a map of project index → $_FILES-shaped array.
 *
 * Prefers explicit pdf_0, pdf_1, … keys so each file is tied to a project index.
 * Falls back to a legacy pdf[] list as sequential indices.
 *
 * @param array $files From WP_REST_Request::get_file_params().
 * @return array<int, array>
 */
function ggaia_entry_uploaded_pdfs( array $files ): array {
	$out = array();

	foreach ( $files as $key => $file ) {
		if ( ! is_string( $key ) || ! preg_match( '/^pdf_(\d+)$/', $key, $m ) || ! is_array( $file ) ) {
			continue;
		}

		$out[ (int) $m[1] ] = $file;
	}

	if ( $out ) {
		ksort( $out );

		return $out;
	}

	if ( isset( $files['pdf'] ) && is_array( $files['pdf'] ) ) {
		$pdf = $files['pdf'];

		if ( isset( $pdf['tmp_name'] ) && is_array( $pdf['tmp_name'] ) ) {
			foreach ( $pdf['tmp_name'] as $i => $tmp ) {
				$out[ (int) $i ] = array(
					'name'     => $pdf['name'][ $i ] ?? '',
					'type'     => $pdf['type'][ $i ] ?? '',
					'tmp_name' => $tmp,
					'error'    => $pdf['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
					'size'     => $pdf['size'][ $i ] ?? 0,
				);
			}

			ksort( $out );

			return $out;
		}

		if ( ! empty( $pdf['tmp_name'] ) ) {
			return array( 0 => $pdf );
		}
	}

	return array();
}

/**
 * Whether uploaded PDFs line up 1:1 with the project list by index and ref.
 *
 * @param array    $uploads Keyed by project index.
 * @param int      $needed  Project count.
 * @param string[] $refs    Project refs in the same order as projects_detail.
 * @return true|WP_Error
 */
function ggaia_entry_uploads_match_projects( array $uploads, int $needed, array $refs ) {
	if ( $needed < 1 || count( $uploads ) !== $needed || count( $refs ) !== $needed ) {
		return new WP_Error(
			'ggaia_no_file',
			__( 'Attach one evidence PDF for each project before submitting.', 'ggaia' ),
			array( 'status' => 400 )
		);
	}

	for ( $i = 0; $i < $needed; $i++ ) {
		if ( ! isset( $uploads[ $i ] ) ) {
			return new WP_Error(
				'ggaia_no_file',
				__( 'Attach one evidence PDF for each project before submitting.', 'ggaia' ),
				array( 'status' => 400 )
			);
		}

		$ref = (string) ( $refs[ $i ] ?? '' );

		if ( ! preg_match( '/^[A-F0-9]{8}$/', $ref ) ) {
			return new WP_Error(
				'ggaia_bad_payload',
				__( 'The entry did not arrive intact. Reload the page and try again.', 'ggaia' ),
				array( 'status' => 400 )
			);
		}
	}

	return true;
}

/**
 * Deterministic 8-hex refs by project index (00000001, 00000002, …).
 *
 * Used when a legacy client sends projects without pdf_refs / ref fields, so a
 * partial deploy does not blame the applicant with a misleading payload error.
 *
 * @param int $needed Project count.
 * @return string[]
 */
function ggaia_entry_synthesise_pdf_refs( int $needed ): array {
	$refs = array();

	for ( $i = 1; $i <= $needed; $i++ ) {
		$refs[] = sprintf( '%08X', $i );
	}

	return $refs;
}

/**
 * Whether every ref is missing or not a valid 8-hex token.
 *
 * @param string[] $refs Candidate refs.
 * @return bool
 */
function ggaia_entry_refs_all_empty( array $refs ): bool {
	foreach ( $refs as $ref ) {
		if ( preg_match( '/^[A-F0-9]{8}$/', (string) $ref ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Project refs for evidence binding, from pdf_refs, projects_detail, or a legacy payload.
 *
 * Explicit pdf_refs and projects_detail[].ref win. When neither supplies any valid
 * ref, synthesise one per project index so old clients (projects_detail without ref,
 * files as pdf[]) still bind by position.
 *
 * @param array $payload Decoded submission payload.
 * @param int   $needed  Project count from validation.
 * @return string[] Uppercase 8-hex refs.
 */
function ggaia_entry_pdf_refs_from_payload( array $payload, int $needed ): array {
	$needed = max( 0, $needed );

	if ( isset( $payload['pdf_refs'] ) && is_array( $payload['pdf_refs'] ) ) {
		$refs = array();

		foreach ( $payload['pdf_refs'] as $ref ) {
			$refs[] = strtoupper( (string) $ref );
		}

		return $refs;
	}

	if ( ! empty( $payload['projects_detail'] ) && is_array( $payload['projects_detail'] ) ) {
		$refs = array();

		foreach ( $payload['projects_detail'] as $item ) {
			$refs[] = isset( $item['ref'] ) ? strtoupper( (string) $item['ref'] ) : '';
		}

		if ( $needed > 0 && ggaia_entry_refs_all_empty( $refs ) ) {
			return ggaia_entry_synthesise_pdf_refs( $needed );
		}

		return $refs;
	}

	if ( $needed > 0 ) {
		return ggaia_entry_synthesise_pdf_refs( $needed );
	}

	return array();
}

/**
 * Normalize a client draft id (APP-XXXXXXXX) for storage, or '' when invalid.
 *
 * @param mixed $raw Raw value.
 * @return string
 */
function ggaia_entry_normalize_draft_id( $raw ): string {
	$id = strtoupper( trim( (string) $raw ) );

	return preg_match( '/^APP-[A-F0-9]{8}$/', $id ) ? $id : '';
}

/**
 * Find an entry previously stored for this draft id.
 *
 * @param string $draft_id Normalized APP-XXXXXXXX value.
 * @return array|null
 */
function ggaia_entry_by_draft_id( string $draft_id ): ?array {
	global $wpdb;

	if ( '' === $draft_id ) {
		return null;
	}

	$table = ggaia_entries_table();
	$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT id, status, total, access_token FROM {$table} WHERE draft_id = %s LIMIT 1",
			$draft_id
		),
		ARRAY_A
	);

	return is_array( $row ) ? $row : null;
}

add_action( 'rest_api_init', 'ggaia_register_entry_route' );

/**
 * POST /wp-json/ggaia/v1/entries
 */
function ggaia_register_entry_route(): void {
	register_rest_route(
		'ggaia/v1',
		'/entries',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'ggaia_entry_submit_permission',
			'callback'            => 'ggaia_receive_entry',
		)
	);
}

/**
 * Nonce plus a bounded number of submissions per IP per hour.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function ggaia_entry_submit_permission( WP_REST_Request $request ) {
	$nonce = (string) $request->get_header( 'x_wp_nonce' );

	if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
		ggaia_log_security( 'entry refused: bad nonce', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_bad_nonce', __( 'This page has expired. Reload it and try again.', 'ggaia' ), array( 'status' => 403 ) );
	}

	$fails = ggaia_counter_get( ggaia_entry_fail_key() );
	$max_fails = ggaia_entry_limit( 'entry_max_fails', GGAIA_ENTRY_MAX_FAILS );

	if ( $fails > $max_fails ) {
		ggaia_log_security( 'entry refused: too many rejected attempts', array( 'ip' => ggaia_client_ip(), 'fails' => $fails ) );

		return new WP_Error(
			'ggaia_rate_limited',
			sprintf(
				/* translators: %s: contact email. */
				__( 'This network has made too many rejected attempts; try again in an hour, or contact the award team at %s if you need help.', 'ggaia' ),
				(string) ggaia_cycle( 'contact_email' )
			),
			array( 'status' => 429 )
		);
	}

	$hits  = ggaia_counter_get( ggaia_entry_rate_key() );
	$limit = ggaia_entry_limit( 'entry_max_per_hour', GGAIA_ENTRY_MAX_PER_HOUR );

	if ( $hits >= $limit ) {
		ggaia_log_security( 'entry refused: rate limit', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error(
			'ggaia_rate_limited',
			sprintf(
				/* translators: 1: limit, 2: contact email. */
				__( 'This network has reached its limit of %1$d entries an hour. The limit is per network, not per person, so another connection will work. If you need to enter more from one connection, contact the award team at %2$s.', 'ggaia' ),
				$limit,
				(string) ggaia_cycle( 'contact_email' )
			),
			array( 'status' => 429 )
		);
	}

	return true;
}

/**
 * Transient key for the per-IP submission count.
 *
 * @return string
 */
function ggaia_entry_rate_key(): string {
	return 'ggaia_entry_' . md5( ggaia_client_ip() );
}

/**
 * Transient key for the rejected-attempt count.
 *
 * @return string
 */
function ggaia_entry_fail_key(): string {
	return 'ggaia_entryfail_' . md5( ggaia_client_ip() );
}

/**
 * Take one submission: validate, store the PDF privately, write the row, notify.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ggaia_receive_entry( WP_REST_Request $request ) {
	$result = ggaia_receive_entry_inner( $request );

	// Only a rejection the applicant caused counts against the failure allowance. A
	// closed window, a honeypot hit or a storage failure is not their fault, and
	// counting them would let an address that probed the form before opening day lock
	// out the first real applicant behind it.
	$countable = array(
		'ggaia_bad_payload',
		'ggaia_missing',
		'ggaia_bad_phone',
		'ggaia_bad_email',
		'ggaia_bad_url',
		'ggaia_bad_route',
		'ggaia_bad_category',
		'ggaia_too_long',
		'ggaia_spam',
		'ggaia_missing_consent',
		// File rejections are the applicant's upload, so they count too: otherwise a
		// flood of oversized or wrong-type uploads escapes the allowance entirely.
		'ggaia_no_file',
		'ggaia_upload_error',
		'ggaia_too_big',
		'ggaia_bad_name',
		'ggaia_bad_type',
		'ggaia_bad_magic',
	);

	if ( is_wp_error( $result ) && in_array( $result->get_error_code(), $countable, true ) ) {
		$key       = ggaia_entry_fail_key();
		$max_fails = ggaia_entry_limit( 'entry_max_fails', GGAIA_ENTRY_MAX_FAILS );
		// Always record the attempt; the permission callback blocks once over the ceiling.
		ggaia_counter_add( $key, 1, $max_fails + 1000, HOUR_IN_SECONDS );
		ggaia_note_limited_ip();

		$fails = ggaia_counter_get( $key );

		if ( $fails > $max_fails ) {
			ggaia_log_security( 'entry refused: too many rejected attempts', array( 'ip' => ggaia_client_ip(), 'fails' => $fails ) );

			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message() . ' ' . sprintf(
					/* translators: %s: contact email. */
					__( 'This network has made too many rejected attempts; try again in an hour, or contact the award team at %s if you need help.', 'ggaia' ),
					(string) ggaia_cycle( 'contact_email' )
				),
				array( 'status' => 429 )
			);
		}
	}

	return $result;
}

/**
 * The handler itself.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ggaia_receive_entry_inner( WP_REST_Request $request ) {
	$raw     = (string) $request->get_param( 'payload' );
	$payload = json_decode( $raw, true );

	if ( ! is_array( $payload ) ) {
		return new WP_Error( 'ggaia_bad_payload', __( 'The entry did not arrive intact. Reload the page and try again.', 'ggaia' ), array( 'status' => 400 ) );
	}

	// The window is checked on the server, not only in the template: a request that
	// arrives outside it is refused whatever the page looked like when it was loaded.
	$window = ggaia_entry_window();

	if ( ! $window['is_open'] ) {
		return new WP_Error(
			'ggaia_closed',
			'after' === $window['state']
				? sprintf(
					/* translators: 1: cycle year, 2: date. */
					__( 'Entries are closed. The %1$s entry period ended on %2$s.', 'ggaia' ),
					(string) ggaia_cycle( 'cycle_year' ),
					date_i18n( 'j F Y', (int) $window['close'] )
				)
				: sprintf(
					/* translators: %s: date. */
					__( 'Entries are closed. The form opens on %s.', 'ggaia' ),
					date_i18n( 'j F Y', (int) $window['open'] )
				),
			array( 'status' => 403 )
		);
	}

	// A field a person never sees and never fills. Bots fill every input they find.
	if ( '' !== trim( (string) $request->get_param( 'ggaia_hp' ) ) ) {
		ggaia_log_security( 'entry refused: honeypot', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error( 'ggaia_spam', __( 'Your entry could not be accepted. Reload the page and try again.', 'ggaia' ), array( 'status' => 400 ) );
	}

	$draft_id = ggaia_entry_normalize_draft_id( $payload['draft_id'] ?? '' );

	if ( '' !== $draft_id ) {
		$existing = ggaia_entry_by_draft_id( $draft_id );

		if ( $existing ) {
			return new WP_REST_Response(
				array(
					'id'        => (int) $existing['id'],
					'reference' => 'GGAIA-' . str_pad( (string) $existing['id'], 4, '0', STR_PAD_LEFT ),
					'status'    => (string) $existing['status'],
					'total'     => (int) $existing['total'],
					'token'     => (string) $existing['access_token'],
				),
				200
			);
		}
	}

	$valid = ggaia_entry_validate_submission( $payload );

	if ( is_wp_error( $valid ) ) {
		return $valid;
	}

	$consent = ggaia_entry_consent_state( $payload );

	if ( is_wp_error( $consent ) ) {
		return $consent;
	}

	$newsletter_consent = ggaia_entry_newsletter_consent_fragment( $payload );

	if ( $newsletter_consent ) {
		$consent['newsletter'] = $newsletter_consent;
	}

	$uploads = ggaia_entry_uploaded_pdfs( $request->get_file_params() );
	$needed  = (int) $valid['project_count'];
	$refs    = ggaia_entry_pdf_refs_from_payload( $payload, $needed );

	$aligned = ggaia_entry_uploads_match_projects( $uploads, $needed, $refs );

	if ( is_wp_error( $aligned ) ) {
		return $aligned;
	}

	ksort( $uploads );

	foreach ( $uploads as $pdf ) {
		$check = ggaia_entry_validate_upload( $pdf );

		if ( is_wp_error( $check ) ) {
			return $check;
		}
	}

	$size = 0;

	foreach ( $uploads as $pdf ) {
		$size += (int) ( $pdf['size'] ?? 0 );
	}

	$budget_mb  = ggaia_entry_limit( 'entry_bytes_mb', GGAIA_ENTRY_BYTES_MB );
	$budget     = $budget_mb * 1024 * 1024;
	$budget_key = 'ggaia_bytes_' . md5( ggaia_client_ip() );
	$accept_key = ggaia_entry_rate_key();
	$accept_max = ggaia_entry_limit( 'entry_max_per_hour', GGAIA_ENTRY_MAX_PER_HOUR );

	// Authoritative takes after validation and before any file is moved.
	if ( ! ggaia_counter_add( $accept_key, 1, $accept_max, HOUR_IN_SECONDS ) ) {
		ggaia_log_security( 'entry refused: rate limit', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error(
			'ggaia_rate_limited',
			sprintf(
				/* translators: 1: limit, 2: contact email. */
				__( 'This network has reached its limit of %1$d entries an hour. The limit is per network, not per person, so another connection will work. If you need to enter more from one connection, contact the award team at %2$s.', 'ggaia' ),
				$accept_max,
				(string) ggaia_cycle( 'contact_email' )
			),
			array( 'status' => 429 )
		);
	}

	$bytes_charged = false;

	if ( $size > 0 && ! ggaia_counter_add( $budget_key, $size, $budget, HOUR_IN_SECONDS ) ) {
		ggaia_counter_refund( $accept_key, 1 );
		ggaia_log_security( 'entry refused: byte budget', array( 'ip' => ggaia_client_ip() ) );

		return new WP_Error(
			'ggaia_rate_limited',
			sprintf(
				/* translators: 1: megabytes, 2: contact email. */
				__( 'This network has reached its limit of %1$d MB of uploads an hour. The limit is per network, not per person, so another connection will work. If you need to send more from one connection, contact the award team at %2$s.', 'ggaia' ),
				$budget_mb,
				(string) ggaia_cycle( 'contact_email' )
			),
			array( 'status' => 429 )
		);
	}

	$bytes_charged = $size > 0;

	ggaia_note_limited_ip();

	$dir = ggaia_entries_dir();

	if ( '' === $dir ) {
		ggaia_counter_refund( $accept_key, 1 );

		if ( $bytes_charged ) {
			ggaia_counter_refund( $budget_key, $size );
		}

		ggaia_log_security( 'entry failed: no private directory' );

		return new WP_Error( 'ggaia_storage', __( 'We could not store the file. Try again in a moment.', 'ggaia' ), array( 'status' => 500 ) );
	}

	$stored_files = array();

	foreach ( $uploads as $index => $pdf ) {
		$stored = wp_generate_password( 32, false, false ) . '.pdf';

		if ( ! move_uploaded_file( $pdf['tmp_name'], $dir . '/' . $stored ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			foreach ( $stored_files as $prior ) {
				@unlink( $dir . '/' . $prior['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			}

			ggaia_counter_refund( $accept_key, 1 );

			if ( $bytes_charged ) {
				ggaia_counter_refund( $budget_key, $size );
			}

			ggaia_log_security( 'entry failed: move_uploaded_file' );

			return new WP_Error( 'ggaia_storage', __( 'We could not store the file. Try again in a moment.', 'ggaia' ), array( 'status' => 500 ) );
		}

		@chmod( $dir . '/' . $stored, 0640 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		$stored_files[] = array(
			'path' => $stored,
			'name' => sanitize_file_name( (string) $pdf['name'] ),
			'size' => (int) $pdf['size'],
			'ref'  => (string) ( $refs[ (int) $index ] ?? '' ),
		);
	}

	$projects = (int) $valid['project_count'];
	$reports  = (int) $valid['report_count'];
	$early    = ggaia_entry_is_early();
	$total    = ggaia_entry_total( $projects, $early, $reports );

	$clean_payload            = $valid;
	$clean_payload['files']   = $stored_files;
	$clean_payload['consent'] = $consent;
	unset( $clean_payload['project_count'], $clean_payload['report_count'] );

	global $wpdb;

	$token = bin2hex( random_bytes( 32 ) );
	$first = $stored_files[0];

	$row = array(
		'created_at'   => current_time( 'mysql' ),
		'status'       => 'received',
		'access_token' => $token,
		'organization' => $valid['organization'],
		'contact'      => trim( $valid['first'] . ' ' . $valid['last'] ),
		'email'        => $valid['email'],
		'route'         => $valid['route'],
		'category'      => $valid['category'],
		'category_name' => (string) ( $valid['category_name'] ?? '' ),
		'projects'      => $projects,
		'early'        => $early ? 1 : 0,
		'total'        => $total,
		'payload'      => wp_json_encode( $clean_payload ),
		'pdf_path'     => $first['path'],
		'pdf_name'     => $first['name'],
		'pdf_size'     => $first['size'],
		'video_url'    => (string) ( $valid['video'] ?? '' ),
		'ip_hash'      => hash( 'sha256', ggaia_client_ip() . wp_salt( 'auth' ) ),
		'draft_id'     => '' !== $draft_id ? $draft_id : null,
	);

	$inserted = $wpdb->insert( ggaia_entries_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( ! $inserted ) {
		foreach ( $stored_files as $file ) {
			@unlink( $dir . '/' . $file['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}

		// A parallel retry with the same draft id may have won the unique key.
		if ( '' !== $draft_id ) {
			$existing = ggaia_entry_by_draft_id( $draft_id );

			if ( $existing ) {
				ggaia_counter_refund( $accept_key, 1 );

				if ( $bytes_charged ) {
					ggaia_counter_refund( $budget_key, $size );
				}

				return new WP_REST_Response(
					array(
						'id'        => (int) $existing['id'],
						'reference' => 'GGAIA-' . str_pad( (string) $existing['id'], 4, '0', STR_PAD_LEFT ),
						'status'    => (string) $existing['status'],
						'total'     => (int) $existing['total'],
						'token'     => (string) $existing['access_token'],
					),
					200
				);
			}
		}

		ggaia_counter_refund( $accept_key, 1 );

		if ( $bytes_charged ) {
			ggaia_counter_refund( $budget_key, $size );
		}

		ggaia_log_security( 'entry failed: db insert' );

		return new WP_Error( 'ggaia_storage', __( 'We could not store the entry. Try again in a moment.', 'ggaia' ), array( 'status' => 500 ) );
	}

	$id = (int) $wpdb->insert_id;

	ggaia_audit( 'entry_received', 'entry', $id, '', $row['organization'] . ' · USD ' . $total );

	if ( ! empty( $consent['newsletter']['opted_in'] ) ) {
		$ml_fields = array();

		if ( '' !== trim( $valid['first'] ) ) {
			$ml_fields['name'] = $valid['first'];
		}

		if ( '' !== trim( $valid['last'] ) ) {
			$ml_fields['last_name'] = $valid['last'];
		}

		ggaia_entry_newsletter_fulfill( $id, $valid['email'], $consent, $ml_fields );
		$clean_payload['consent'] = $consent;
		$row['payload']           = wp_json_encode( $clean_payload );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			ggaia_entries_table(),
			array( 'payload' => $row['payload'] ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	ggaia_notify_entry( $id, $row, $valid, $clean_payload );
	ggaia_mail_applicant_confirmation( $id, $row, $valid );

	return new WP_REST_Response(
		array(
			'id'        => $id,
			'reference' => 'GGAIA-' . str_pad( (string) $id, 4, '0', STR_PAD_LEFT ),
			'status'    => 'received',
			'total'     => $total,
			'token'     => $token,
		),
		201
	);
}

/**
 * Tell the award's own address that an entry arrived. The address comes from the
 * settings, which default to what the contact page publishes.
 *
 * @param int   $id             Entry id.
 * @param array $row            Stored row.
 * @param array $valid          Validated fields.
 * @param array $stored_payload Payload as stored (after any MailerLite update).
 */
function ggaia_notify_entry( int $id, array $row, array $valid, array $stored_payload = array() ): void {
	$to = sanitize_email( (string) ggaia_cycle( 'notify_email' ) );

	if ( ! is_email( $to ) ) {
		$to = sanitize_email( (string) ggaia_cycle( 'contact_email' ) );
	}

	if ( ! is_email( $to ) ) {
		ggaia_log_security( 'entry notification skipped: no address', array( 'entry' => $id ) );

		return;
	}

	$project_lines = array();

	foreach ( (array) ( $valid['projects'] ?? array() ) as $i => $project ) {
		$project_lines[] = sprintf(
			'Project %d: %s (%s · %s)%s',
			$i + 1,
			(string) ( $project['project'] ?? '' ),
			(string) ( $project['route'] ?? '' ),
			ggaia_entry_category_label(
				(string) ( $project['category'] ?? '' ),
				(string) ( $project['category_name'] ?? '' )
			),
			! empty( $project['report'] ) ? ' · feedback report' : ''
		);
	}

	if ( ! $project_lines ) {
		$project_lines[] = 'Project: ' . (string) ( $valid['project'] ?? '' );
	}

	$lines = array(
		sprintf( 'A new entry arrived: GGAIA-%04d', $id ),
		'',
		'Organization: ' . $row['organization'],
		'Contact: ' . $row['contact'] . ' <' . $row['email'] . '>',
		'Projects: ' . $row['projects'],
		'Fee total: USD ' . $row['total'] . ( $row['early'] ? ' (early period)' : ' (standard period)' ),
		'',
		...$project_lines,
		'',
		'Summary (project 1):',
		(string) ( $valid['summary'] ?? '' ),
		'',
		'Open the entry in the admin: ' . admin_url( 'admin.php?page=ggaia-entries&entry=' . $id ),
		ggaia_entry_newsletter_notify_line( $stored_payload ),
	);

	$sent = wp_mail(
		$to,
		sprintf(
			'New GGAIA entry: %s · %s',
			$row['organization'],
			ggaia_entry_category_label( (string) $row['category'], (string) ( $row['category_name'] ?? '' ) )
		),
		implode( "\n", $lines ),
		array(
			'Reply-To: ' . $row['contact'] . ' <' . $row['email'] . '>',
		)
	);

	if ( ! $sent ) {
		ggaia_log_security( 'entry notification failed', array( 'entry' => $id ) );
	}
}

add_action( 'admin_menu', 'ggaia_entries_menu' );

/**
 * Entries → the submissions list.
 */
function ggaia_entries_menu(): void {
	add_menu_page(
		__( 'Entries', 'ggaia' ),
		__( 'Entries', 'ggaia' ),
		GGAIA_ENTRY_CAP,
		'ggaia-entries',
		'ggaia_entries_screen',
		'dashicons-email-alt',
		26
	);
}

/**
 * The list, and one entry in full.
 */
function ggaia_entries_screen(): void {
	if ( ! current_user_can( GGAIA_ENTRY_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to see entries.', 'ggaia' ) );
	}

	global $wpdb;

	$table = ggaia_entries_table();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view.
	$id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;

	if ( $id ) {
		$entry = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB

		if ( ! $entry ) {
			echo '<div class="wrap"><p>' . esc_html__( 'That entry does not exist.', 'ggaia' ) . '</p></div>';

			return;
		}

		ggaia_entry_detail( $entry );

		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view.
	$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
	$allowed_status = array( 'received', 'awaiting_payment', 'paid' );

	if ( ! in_array( $status, $allowed_status, true ) ) {
		$status = '';
	}

	$per_page = 100;
	$where    = array( '1=1' );
	$params   = array();

	if ( '' !== $status ) {
		$where[]  = 'status = %s';
		$params[] = $status;
	}

	if ( '' !== $search ) {
		$id_from_ref = 0;

		if ( preg_match( '/^GGAIA-0*(\d+)$/i', $search, $m ) || preg_match( '/^\d+$/', $search, $m ) ) {
			$id_from_ref = (int) end( $m );
		}

		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$where[]  = '( organization LIKE %s OR contact LIKE %s OR email LIKE %s OR category LIKE %s OR category_name LIKE %s OR payload LIKE %s OR id = %d )';
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
		$params[] = $id_from_ref;
	}

	$where_sql = implode( ' AND ', $where );
	$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
	$list_sql  = "SELECT id, created_at, status, payment_state, payment_intent, organization, contact, email, category, category_name, projects, total, pdf_path FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";

	if ( $params ) {
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB
	} else {
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB
	}

	$pages  = max( 1, (int) ceil( $total / $per_page ) );
	$paged  = min( $paged, $pages );
	$offset = ( $paged - 1 ) * $per_page;

	$list_params   = $params;
	$list_params[] = $per_page;
	$list_params[] = $offset;
	$rows          = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A ); // phpcs:ignore WordPress.DB
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Entries', 'ggaia' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Every entry received through the entry form. Files are stored privately and are only reachable from here.', 'ggaia' ); ?></p>
		<?php if ( '' === ggaia_entries_dir() ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'The private entries directory is not available. Set GGAIA_ENTRIES_DIR in wp-config.php to an absolute path outside the web root.', 'ggaia' ); ?></p></div>
		<?php endif; ?>
		<?php
		$ggaia_next = wp_next_scheduled( GGAIA_RECONCILE_HOOK );
		$ggaia_last = get_transient( 'ggaia_reconcile_result_' . get_current_user_id() );
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:end">
			<input type="hidden" name="page" value="ggaia-entries">
			<label><?php esc_html_e( 'Search', 'ggaia' ); ?>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Organization, email, GGAIA-0001…', 'ggaia' ); ?>">
			</label>
			<label><?php esc_html_e( 'Status', 'ggaia' ); ?>
				<select name="status">
					<option value=""><?php esc_html_e( 'All statuses', 'ggaia' ); ?></option>
					<?php foreach ( $allowed_status as $ggaia_st ) : ?>
						<option value="<?php echo esc_attr( $ggaia_st ); ?>" <?php selected( $status, $ggaia_st ); ?>><?php echo esc_html( ggaia_entry_status_label( $ggaia_st ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'ggaia' ); ?></button>
		</form>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ggaia_reconcile' ), 'ggaia_reconcile' ) ); ?>"><?php esc_html_e( 'Check Stripe', 'ggaia' ); ?></a>
			<span class="description">
				<?php
				echo esc_html(
					$ggaia_next
						? sprintf( /* translators: %s: date. */ __( 'Next automatic check: %s.', 'ggaia' ), (string) wp_date( 'j F Y H:i', (int) $ggaia_next ) )
						: __( 'Automatic checks are not scheduled.', 'ggaia' )
				);
				?>
			</span>
		</p>
		<?php if ( is_array( $ggaia_last ) ) : ?>
			<div class="notice notice-info">
				<p>
					<?php
					echo esc_html(
						sprintf( /* translators: 1: count checked, 2: count paid, 3: time. */ __( 'Checked %1$d entries at %3$s: %2$d marked paid.', 'ggaia' ), (int) $ggaia_last['checked'], (int) $ggaia_last['paid'], (string) $ggaia_last['at'] )
					);
					?>
					<?php if ( ! empty( $ggaia_last['rows'] ) ) : ?>
						<br>
						<?php
						$ggaia_parts = array();

						foreach ( (array) $ggaia_last['rows'] as $ggaia_row ) {
							$ggaia_parts[] = 'GGAIA-' . str_pad( (string) $ggaia_row['id'], 4, '0', STR_PAD_LEFT ) . ': ' . $ggaia_row['result'];
						}

						echo esc_html( implode( ' · ', $ggaia_parts ) );
						?>
					<?php endif; ?>
				</p>
			</div>
		<?php endif; ?>
		<?php ggaia_limits_panel(); ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Reference', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Received', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Organization', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Contact', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Category', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Projects', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Fee total', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Status', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Stripe says', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'ggaia' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="10"><?php esc_html_e( 'No entries yet.', 'ggaia' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ggaia-entries&entry=' . (int) $row['id'] ) ); ?>"><?php echo esc_html( sprintf( 'GGAIA-%04d', (int) $row['id'] ) ); ?></a></td>
						<td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
						<td><?php echo esc_html( (string) $row['organization'] ); ?></td>
						<td><?php echo esc_html( (string) $row['contact'] ); ?><br><span class="description"><?php echo esc_html( (string) $row['email'] ); ?></span></td>
						<td><?php echo esc_html( ggaia_entry_category_label( (string) $row['category'], (string) ( $row['category_name'] ?? '' ) ) ); ?></td>
						<td><?php echo esc_html( (string) (int) $row['projects'] ); ?></td>
						<td><?php echo esc_html( 'USD ' . number_format_i18n( (int) $row['total'] ) ); ?></td>
						<td><?php echo esc_html( ggaia_entry_status_label( (string) $row['status'] ) ); ?></td>
						<td><?php echo esc_html( ggaia_entry_stripe_label( $row ) ); ?></td>
						<td>
							<?php if ( current_user_can( GGAIA_ENTRY_DELETE_CAP ) ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('Delete this entry and its file?');">
									<input type="hidden" name="action" value="ggaia_entry_delete">
									<input type="hidden" name="entry" value="<?php echo esc_attr( (string) (int) $row['id'] ); ?>">
									<?php wp_nonce_field( 'ggaia_entry_delete_' . (int) $row['id'] ); ?>
									<button type="submit" class="button-link-delete"><?php esc_html_e( 'Delete', 'ggaia' ); ?></button>
								</form>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
		<?php if ( $pages > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						array(
							'base'      => add_query_arg(
								array_filter(
									array(
										'page'   => 'ggaia-entries',
										's'      => $search,
										'status' => $status,
										'paged'  => '%#%',
									)
								)
							),
							'format'    => '',
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
							'total'     => $pages,
							'current'   => $paged,
						)
					)
				);
				?>
				<span class="displaying-num">
					<?php
					echo esc_html(
						sprintf( /* translators: %s: count. */ _n( '%s entry', '%s entries', $total, 'ggaia' ), number_format_i18n( $total ) )
					);
					?>
				</span>
			</div></div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * One entry: the answers, the fee, and gated download links.
 *
 * @param array $entry Row.
 */
function ggaia_entry_detail( array $entry ): void {
	$payload  = json_decode( (string) $entry['payload'], true );
	$payload  = is_array( $payload ) ? $payload : array();
	$projects = array();

	if ( ! empty( $payload['projects'] ) && is_array( $payload['projects'] ) && isset( $payload['projects'][0] ) && is_array( $payload['projects'][0] ) ) {
		$projects = $payload['projects'];
	} else {
		$projects[] = array(
			'route'         => $payload['route'] ?? $entry['route'],
			'category'      => $payload['category'] ?? $entry['category'],
			'category_name' => $payload['category_name'] ?? ( $entry['category_name'] ?? '' ),
			'project'       => $payload['project'] ?? '',
			'summary'  => $payload['summary'] ?? '',
			'a1'       => $payload['a1'] ?? '',
			'a2'       => $payload['a2'] ?? '',
			'a3'       => $payload['a3'] ?? '',
			'a4'       => $payload['a4'] ?? '',
			'a5'       => $payload['a5'] ?? '',
			'report'   => false,
			'video'    => $payload['video'] ?? $entry['video_url'],
		);
	}

	$files = ggaia_entry_files_from_row( $entry );
	?>
	<div class="wrap">
		<h1><?php echo esc_html( sprintf( 'Entry GGAIA-%04d', (int) $entry['id'] ) ); ?></h1>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=ggaia-entries' ) ); ?>"><?php esc_html_e( 'Back to all entries', 'ggaia' ); ?></a></p>
		<table class="widefat striped" style="max-width:900px">
			<tbody>
			<?php
			$fields = array(
				__( 'Received', 'ggaia' )      => $entry['created_at'],
				__( 'Status', 'ggaia' )        => ggaia_entry_status_label( (string) $entry['status'] ),
				__( 'Organization', 'ggaia' )  => $entry['organization'],
				__( 'Contact', 'ggaia' )       => $entry['contact'] . ' <' . $entry['email'] . '>',
				__( 'Projects', 'ggaia' )      => (string) $entry['projects'],
				__( 'Fee total', 'ggaia' )     => 'USD ' . number_format_i18n( (int) $entry['total'] ) . ( (int) $entry['early'] ? ' (early)' : ' (standard)' ),
				__( 'Payment', 'ggaia' )       => ( 'paid' === $entry['status'] ? __( 'Paid', 'ggaia' ) : __( 'Not paid', 'ggaia' ) ) . ( '' !== (string) $entry['payment_intent'] ? ' · ' . $entry['payment_intent'] : '' ),
				__( 'Paid at', 'ggaia' )       => (string) ( $entry['paid_at'] ?? '' ),
				__( 'Stripe status', 'ggaia' ) => ggaia_entry_stripe_label( $entry ) . ( ! empty( $entry['payment_checked'] ) ? ' · checked ' . (string) $entry['payment_checked'] : '' ),
				__( 'Consent', 'ggaia' )       => ggaia_entry_consent_label( $payload ),
				__( 'Newsletter', 'ggaia' )    => ggaia_entry_newsletter_detail_label( $payload ),
			);

			foreach ( $fields as $label => $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( (string) $value ) . '</td></tr>';
			}
			?>
			</tbody>
		</table>

		<?php foreach ( $projects as $i => $project ) : ?>
			<h2><?php echo esc_html( sprintf( /* translators: %d: project number. */ __( 'Project %d', 'ggaia' ), $i + 1 ) ); ?></h2>
			<table class="widefat striped" style="max-width:900px">
				<tbody>
				<?php
				$answers = array(
					__( 'Name', 'ggaia' )                       => $project['project'] ?? '',
					__( 'Route', 'ggaia' )                      => $project['route'] ?? '',
					__( 'Category', 'ggaia' )                   => ggaia_entry_category_label(
						(string) ( $project['category'] ?? '' ),
						(string) ( $project['category_name'] ?? '' )
					),
					__( 'Feedback report', 'ggaia' )            => ! empty( $project['report'] ) ? __( 'Yes', 'ggaia' ) : __( 'No', 'ggaia' ),
					__( 'Video URL', 'ggaia' )                  => $project['video'] ?? '',
					__( 'Summary', 'ggaia' )                    => $project['summary'] ?? '',
					__( 'Measurable impact', 'ggaia' )          => $project['a1'] ?? '',
					__( 'Innovation', 'ggaia' )                 => $project['a2'] ?? '',
					__( 'Quality & reliability', 'ggaia' )      => $project['a3'] ?? '',
					__( 'Responsible AI', 'ggaia' )             => $project['a4'] ?? '',
					__( 'Scalability & sustainability', 'ggaia' ) => $project['a5'] ?? '',
				);

				foreach ( $answers as $label => $value ) {
					echo '<tr><th scope="row" style="width:220px">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( (string) $value ) ) . '</td></tr>';
				}
				?>
				</tbody>
			</table>
			<?php if ( isset( $files[ $i ] ) ) : ?>
				<p>
					<?php echo esc_html( $files[ $i ]['name'] ); ?>
					(<?php echo esc_html( size_format( (int) $files[ $i ]['size'] ) ); ?>)
					<br>
					<a class="button" href="<?php echo esc_url( ggaia_entry_file_url( (int) $entry['id'], $i ) ); ?>"><?php esc_html_e( 'Download PDF', 'ggaia' ); ?></a>
				</p>
			<?php endif; ?>
		<?php endforeach; ?>

		<?php if ( ! $files ) : ?>
			<h2><?php esc_html_e( 'Evidence file', 'ggaia' ); ?></h2>
			<p><?php esc_html_e( 'No file was stored with this entry.', 'ggaia' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Signed download URL for one entry's PDF.
 *
 * @param int $id    Entry id.
 * @param int $index File index (0-based).
 * @return string
 */
function ggaia_entry_file_url( int $id, int $index = 0 ): string {
	return wp_nonce_url(
		admin_url( 'admin-post.php?action=ggaia_entry_file&entry=' . $id . '&file=' . $index ),
		'ggaia_entry_file_' . $id . '_' . $index
	);
}

add_action( 'admin_post_ggaia_entry_file', 'ggaia_serve_entry_file' );

/**
 * Serve a stored PDF. Capability first, then nonce, then the file itself. There is
 * no nopriv handler: a logged-out request gets nothing.
 */
function ggaia_serve_entry_file(): void {
	if ( ! is_user_logged_in() || ! current_user_can( GGAIA_ENTRY_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to download this file.', 'ggaia' ), 403 );
	}

	$id    = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
	$index = isset( $_GET['file'] ) ? absint( $_GET['file'] ) : 0;

	check_admin_referer( 'ggaia_entry_file_' . $id . '_' . $index );

	global $wpdb;

	$table = ggaia_entries_table();
	$entry = $wpdb->get_row( $wpdb->prepare( "SELECT pdf_path, pdf_name, pdf_size, payload FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB

	if ( ! $entry ) {
		wp_die( esc_html__( 'That file does not exist.', 'ggaia' ), 404 );
	}

	$files = ggaia_entry_files_from_row( $entry );

	if ( ! isset( $files[ $index ] ) ) {
		wp_die( esc_html__( 'That file does not exist.', 'ggaia' ), 404 );
	}

	$name = $files[ $index ]['path'];
	$path = ggaia_entries_dir() . '/' . $name;

	if ( ! preg_match( '/^[A-Za-z0-9]{32}\.pdf$/', $name ) || ! is_readable( $path ) ) {
		wp_die( esc_html__( 'That file does not exist.', 'ggaia' ), 404 );
	}

	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( (string) $files[ $index ]['name'] ) . '"' );
	header( 'Content-Length: ' . (string) filesize( $path ) );
	header( 'X-Content-Type-Options: nosniff' );

	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	exit;
}

add_action( 'admin_post_ggaia_entry_delete', 'ggaia_delete_entry' );

/**
 * Delete one entry and its stored file. Capability, then nonce, then the row.
 */
function ggaia_delete_entry(): void {
	if ( ! is_user_logged_in() || ! current_user_can( GGAIA_ENTRY_DELETE_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to delete entries.', 'ggaia' ), 403 );
	}

	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
		wp_die( esc_html__( 'Invalid request method.', 'ggaia' ), 405 );
	}

	$id = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0;

	check_admin_referer( 'ggaia_entry_delete_' . $id );

	global $wpdb;

	$table = ggaia_entries_table();
	$entry = $wpdb->get_row( $wpdb->prepare( "SELECT pdf_path, pdf_name, pdf_size, payload FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB

	if ( $entry ) {
		$dir = ggaia_entries_dir();

		foreach ( ggaia_entry_files_from_row( $entry ) as $file ) {
			$path = $dir . '/' . $file['path'];

			if ( is_readable( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			}
		}
	}

	ggaia_audit( 'entry_deleted', 'entry', $id, (string) ( $entry['pdf_path'] ?? '' ), '' );

	$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB

	wp_safe_redirect( admin_url( 'admin.php?page=ggaia-entries' ) );
	exit;
}

/**
 * A readable label for an entry status.
 *
 * @param string $status Stored status.
 * @return string
 */
function ggaia_entry_status_label( string $status ): string {
	$labels = array(
		'received'         => __( 'Received, not paid', 'ggaia' ),
		'awaiting_payment' => __( 'Awaiting payment', 'ggaia' ),
		'paid'             => __( 'Paid', 'ggaia' ),
	);

	return $labels[ $status ] ?? $status;
}

const GGAIA_RECONCILE_HOOK = 'ggaia_reconcile_entries';

add_action( 'admin_init', 'ggaia_schedule_reconcile', 20 );

/**
 * A nightly sweep, so reconciliation does not depend on someone clicking.
 */
function ggaia_schedule_reconcile(): void {
	if ( ! wp_next_scheduled( GGAIA_RECONCILE_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', GGAIA_RECONCILE_HOOK );
	}
}

add_action( GGAIA_RECONCILE_HOOK, 'ggaia_reconcile_entries' );

/**
 * Ask Stripe about every entry that says it is awaiting payment, and believe the
 * answer. Idempotent, never downgrades a paid entry, and logs what it changed.
 *
 * @return array<int,array<string,string>> One row per entry checked.
 */
function ggaia_reconcile_entries(): array {
	$secret = ggaia_stripe_test_secret();

	if ( '' === $secret ) {
		return array();
	}

	global $wpdb;

	$table = ggaia_entries_table();
	$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT id, status, payment_intent, total FROM {$table} WHERE status = 'awaiting_payment' AND payment_intent <> '' ORDER BY id ASC LIMIT 200",
		ARRAY_A
	);

	$results = array();
	$started = time();

	foreach ( (array) $rows as $row ) {
		// A hard budget for the whole run: whatever is left stays awaiting_payment and
		// is picked up next time, instead of one PHP process running for an hour.
		if ( ( time() - $started ) > 25 ) {
			ggaia_log_security( 'reconcile stopped at its time budget', array( 'checked' => count( $results ) ) );
			break;
		}

		$id     = (int) $row['id'];
		$intent = (string) $row['payment_intent'];

		$body = ggaia_stripe_retrieve_intent( $intent, 8 );

		if ( is_wp_error( $body ) ) {
			$results[] = array( 'id' => (string) $id, 'result' => 'unreachable' );
			continue;
		}

		$state = ggaia_entry_stripe_state_from_intent( $body );

		if ( '' === $state ) {
			$state = 'unknown';
		}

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

		if ( 'succeeded' === $state && is_array( $body ) ) {
			$entry_for_match = array(
				'id'             => $id,
				'total'          => (int) $row['total'],
				'payment_intent' => $intent,
			);

			if ( ! ggaia_stripe_event_matches_entry( $body, $entry_for_match ) ) {
				ggaia_log_security( 'reconcile ignored: mismatch', array( 'entry' => $id ) );
				$results[] = array( 'id' => (string) $id, 'result' => 'mismatch' );
				continue;
			}

			if ( ggaia_entry_mark_paid( $id, $intent, 'reconcile' ) ) {
				ggaia_log_security( 'entry reconciled to paid', array( 'entry' => $id ) );
			}

			$results[] = array( 'id' => (string) $id, 'result' => 'paid' );
			continue;
		}

		$results[] = array( 'id' => (string) $id, 'result' => $state );
	}

	return $results;
}

add_action( 'admin_post_ggaia_reconcile', 'ggaia_handle_reconcile_request' );

/**
 * The "Check Stripe" button on the Entries screen.
 */
function ggaia_handle_reconcile_request(): void {
	if ( ! is_user_logged_in() || ! current_user_can( GGAIA_ENTRY_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'ggaia' ), 403 );
	}

	check_admin_referer( 'ggaia_reconcile' );

	$results = ggaia_reconcile_entries();
	$paid    = 0;

	foreach ( $results as $row ) {
		if ( 'paid' === $row['result'] ) {
			$paid++;
		}
	}

	set_transient(
		'ggaia_reconcile_result_' . get_current_user_id(),
		array(
			'checked' => count( $results ),
			'paid'    => $paid,
			'rows'    => $results,
			'at'      => current_time( 'mysql' ),
		),
		5 * MINUTE_IN_SECONDS
	);

	wp_safe_redirect( admin_url( 'admin.php?page=ggaia-entries&reconciled=1' ) );
	exit;
}

const GGAIA_PRUNE_HOOK       = 'ggaia_prune_unpaid_files';
const GGAIA_PRUNE_AFTER_DAYS = 180;

add_action( 'admin_init', 'ggaia_schedule_prune', 21 );

/**
 * Schedule the nightly prune of files whose entry was never paid.
 */
function ggaia_schedule_prune(): void {
	if ( ! wp_next_scheduled( GGAIA_PRUNE_HOOK ) ) {
		wp_schedule_event( time() + ( 2 * HOUR_IN_SECONDS ), 'daily', GGAIA_PRUNE_HOOK );
	}
}

add_action( GGAIA_PRUNE_HOOK, 'ggaia_prune_unpaid_files' );

/**
 * Delete stored PDFs belonging to entries that were never paid and are older than
 * GGAIA_PRUNE_AFTER_DAYS. An entry that carries a payment intent is never pruned:
 * a payment retried later still needs its evidence. The entry row stays and is
 * marked as having no file, so the submission is not lost, only the disk space.
 *
 * @return int Files removed.
 */
function ggaia_prune_unpaid_files(): int {
	global $wpdb;

	$table = ggaia_entries_table();
	$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT id, pdf_path, pdf_name, pdf_size, payload FROM {$table} WHERE status <> 'paid' AND pdf_path <> '' AND payment_intent = '' AND created_at < %s LIMIT 200",
			// created_at is written with current_time( 'mysql' ), so the cutoff is built
			// from the same clock. Mixing it with gmdate() made the window fire early.
			gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( GGAIA_PRUNE_AFTER_DAYS * DAY_IN_SECONDS ) )
		),
		ARRAY_A
	);

	$removed = 0;

	foreach ( (array) $rows as $row ) {
		$dir = ggaia_entries_dir();

		foreach ( ggaia_entry_files_from_row( $row ) as $file ) {
			$path = $dir . '/' . $file['path'];

			if ( is_readable( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			}
		}

		$payload = json_decode( (string) ( $row['payload'] ?? '' ), true );

		if ( is_array( $payload ) ) {
			$payload['files'] = array();
		}

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'pdf_path' => '',
				'pdf_name' => '',
				'pdf_size' => 0,
				'payload'  => is_array( $payload ) ? wp_json_encode( $payload ) : (string) $row['payload'],
			),
			array( 'id' => (int) $row['id'] ),
			array( '%s', '%s', '%d', '%s' ),
			array( '%d' )
		);

		$removed++;
	}

	if ( $removed > 0 ) {
		ggaia_audit( 'unpaid_file_pruned', 'entry', 0, '', $removed . ' files' );
	}

	return $removed;
}

/**
 * One of the entry limits, from the cycle settings with a fallback.
 *
 * @param string $key      Setting key.
 * @param int    $fallback Default.
 * @return int
 */
function ggaia_entry_limit( string $key, int $fallback ): int {
	$value = (int) ggaia_cycle( $key );

	return $value > 0 ? $value : $fallback;
}

/**
 * Remember which address a limit belongs to.
 *
 * The counters are keyed by a hash, so without this an admin could see that someone
 * was limited but not who. The list is capped and holds addresses only.
 */
function ggaia_note_limited_ip(): void {
	$ip = ggaia_client_ip();

	if ( '' === $ip ) {
		return;
	}

	$index = get_option( 'ggaia_limiter_ips', array() );
	$index = is_array( $index ) ? $index : array();

	$index[ md5( $ip ) ] = $ip;

	if ( count( $index ) > 300 ) {
		$index = array_slice( $index, -300, null, true );
	}

	update_option( 'ggaia_limiter_ips', $index, false );
}

/**
 * Every address that currently holds a counter, with what it holds.
 *
 * @return array<string, array{accepted: int, rejected: int, bytes: int}>
 */
function ggaia_limited_ips(): array {
	$index = get_option( 'ggaia_limiter_ips', array() );
	$index = is_array( $index ) ? $index : array();
	$out   = array();

	foreach ( $index as $hash => $ip ) {
		$row = array(
			'accepted' => ggaia_counter_get( 'ggaia_entry_' . $hash ),
			'rejected' => ggaia_counter_get( 'ggaia_entryfail_' . $hash ),
			'bytes'    => ggaia_counter_get( 'ggaia_bytes_' . $hash ),
		);

		if ( $row['accepted'] || $row['rejected'] || $row['bytes'] ) {
			$out[ (string) $ip ] = $row;
		}
	}

	return $out;
}

/**
 * Clear every counter for one address.
 *
 * @param string $ip Address.
 * @return array{accepted: int, rejected: int, bytes: int}|null What was cleared, or null for a bad address.
 */
function ggaia_clear_limits_for_ip( string $ip ): ?array {
	$ip = trim( $ip );

	if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return null;
	}

	$hash = md5( $ip );

	$cleared = array(
		'accepted' => ggaia_counter_get( 'ggaia_entry_' . $hash ),
		'rejected' => ggaia_counter_get( 'ggaia_entryfail_' . $hash ),
		'bytes'    => ggaia_counter_get( 'ggaia_bytes_' . $hash ),
	);

	ggaia_counter_delete( 'ggaia_entry_' . $hash );
	ggaia_counter_delete( 'ggaia_entryfail_' . $hash );
	ggaia_counter_delete( 'ggaia_bytes_' . $hash );
	delete_transient( 'ggaia_entry_' . $hash );
	delete_transient( 'ggaia_entryfail_' . $hash );
	delete_transient( 'ggaia_bytes_' . $hash );

	$index = get_option( 'ggaia_limiter_ips', array() );
	$index = is_array( $index ) ? $index : array();

	unset( $index[ $hash ] );

	update_option( 'ggaia_limiter_ips', $index, false );

	ggaia_audit( 'limits_cleared', 'ip', 0, $ip, sprintf( 'accepted %1$d, rejected %2$d, bytes %3$d', $cleared['accepted'], $cleared['rejected'], $cleared['bytes'] ) );

	return $cleared;
}

/**
 * The limits panel on the Entries screen.
 */
function ggaia_limits_panel(): void {
	$ips      = ggaia_limited_ips();
	$accepted = ggaia_entry_limit( 'entry_max_per_hour', GGAIA_ENTRY_MAX_PER_HOUR );
	$rejected = ggaia_entry_limit( 'entry_max_fails', GGAIA_ENTRY_MAX_FAILS );
	$megs     = ggaia_entry_limit( 'entry_bytes_mb', GGAIA_ENTRY_BYTES_MB );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice.
	$cleared = isset( $_GET['ggaia_cleared'] ) ? sanitize_text_field( wp_unslash( $_GET['ggaia_cleared'] ) ) : '';
	?>
	<div class="card" style="max-width:100%;padding:0 12px 12px;margin:16px 0">
		<h2><?php esc_html_e( 'Submission limits', 'ggaia' ); ?></h2>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: accepted, 2: rejected, 3: megabytes. */
					__( 'Per network address, per hour: %1$d accepted entries, %2$d rejected attempts, %3$d MB of uploads. Change them in Settings → Award cycle.', 'ggaia' ),
					$accepted,
					$rejected,
					$megs
				)
			);
			?>
		</p>
		<?php if ( '' !== $cleared ) : ?>
			<div class="notice notice-success inline"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: address. */
						__( 'Limits cleared for %s.', 'ggaia' ),
						$cleared
					)
				);
				?>
			</p></div>
		<?php endif; ?>
		<table class="widefat striped" style="max-width:760px">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Address', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Accepted', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Rejected', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Uploads', 'ggaia' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $ips ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No address is holding a counter right now.', 'ggaia' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $ips as $ip => $row ) : ?>
					<tr>
						<td><?php echo esc_html( $ip ); ?></td>
						<td><?php echo esc_html( (string) $row['accepted'] ); ?></td>
						<td><?php echo esc_html( (string) $row['rejected'] ); ?></td>
						<td><?php echo esc_html( size_format( (float) $row['bytes'] ) ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<input type="hidden" name="action" value="ggaia_clear_limits">
								<input type="hidden" name="ip" value="<?php echo esc_attr( (string) $ip ); ?>">
								<?php wp_nonce_field( 'ggaia_clear_limits' ); ?>
								<button type="submit" class="button-link"><?php esc_html_e( 'Clear limits', 'ggaia' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
			<input type="hidden" name="action" value="ggaia_clear_limits">
			<?php wp_nonce_field( 'ggaia_clear_limits' ); ?>
			<label><?php esc_html_e( 'Address', 'ggaia' ); ?>
				<input type="text" name="ip" class="regular-text" placeholder="203.0.113.7" required>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Clear limits for this address', 'ggaia' ); ?></button>
		</form>
	</div>
	<?php
}

add_action( 'admin_post_ggaia_clear_limits', 'ggaia_handle_clear_limits' );

/**
 * Clear one address's counters from the Entries screen.
 */
function ggaia_handle_clear_limits(): void {
	if ( ! is_user_logged_in() || ! current_user_can( GGAIA_ENTRY_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'ggaia' ), 403 );
	}

	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
		wp_die( esc_html__( 'Invalid request method.', 'ggaia' ), 405 );
	}

	check_admin_referer( 'ggaia_clear_limits' );

	$ip      = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
	$cleared = ggaia_clear_limits_for_ip( $ip );

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'          => 'ggaia-entries',
				'ggaia_cleared' => rawurlencode( $cleared ? $ip : '' ),
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}
