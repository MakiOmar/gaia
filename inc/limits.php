<?php
/**
 * Submission limits: settings, live counters and clearing, on its own admin screen.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'ggaia_limits_menu' );

/**
 * Entries → Submission limits.
 */
function ggaia_limits_menu(): void {
	add_submenu_page(
		'ggaia-entries',
		__( 'Submission limits', 'ggaia' ),
		__( 'Submission limits', 'ggaia' ),
		GGAIA_ENTRY_CAP,
		'ggaia-limits',
		'ggaia_limits_screen'
	);
}

/**
 * Parse a stored counter key into kind and address hash.
 *
 * @param string $key Counter key.
 * @return array{kind:string,hash:string}|null
 */
function ggaia_limits_parse_counter_key( string $key ): ?array {
	$patterns = array(
		'accepted' => '/^ggaia_entry_([a-f0-9]{32})$/',
		'rejected' => '/^ggaia_entryfail_([a-f0-9]{32})$/',
		'bytes'    => '/^ggaia_bytes_([a-f0-9]{32})$/',
		'pi'       => '/^ggaia_pi_([a-f0-9]{32})$/',
	);

	foreach ( $patterns as $kind => $pattern ) {
		if ( preg_match( $pattern, $key, $m ) ) {
			return array(
				'kind' => $kind,
				'hash' => (string) $m[1],
			);
		}
	}

	return null;
}

/**
 * Seconds until a counter row expires (0 when already expired or invalid).
 *
 * @param string $expires MySQL datetime (UTC).
 * @param int    $now     Unix timestamp.
 * @return int
 */
function ggaia_limits_seconds_remaining( string $expires, int $now ): int {
	$stamp = strtotime( $expires . ' UTC' );

	if ( false === $stamp ) {
		return 0;
	}

	return max( 0, $stamp - $now );
}

/**
 * Human-readable time left for an active counter.
 *
 * @param int $seconds Seconds remaining.
 * @return string
 */
function ggaia_limits_format_ttl( int $seconds ): string {
	if ( $seconds <= 0 ) {
		return __( 'Expired', 'ggaia' );
	}

	$now = time();

	return human_time_diff( $now, $now + $seconds );
}

/**
 * Known address for an md5 hash, from the index option.
 *
 * @param string $hash Md5 of the address.
 * @return string Empty when unknown.
 */
function ggaia_limits_ip_for_hash( string $hash ): string {
	$index = get_option( 'ggaia_limiter_ips', array() );
	$index = is_array( $index ) ? $index : array();

	return isset( $index[ $hash ] ) ? (string) $index[ $hash ] : '';
}

/**
 * Merge raw counter rows into one row per address hash.
 *
 * @param array<int,array<string,mixed>> $rows From the counters table.
 * @return array<string,array<string,mixed>>
 */
function ggaia_limits_merge_counter_rows( array $rows ): array {
	$grouped = array();
	$now     = time();

	foreach ( $rows as $row ) {
		$parsed = ggaia_limits_parse_counter_key( (string) ( $row['counter_key'] ?? '' ) );

		if ( ! $parsed ) {
			continue;
		}

		$hash = $parsed['hash'];

		if ( ! isset( $grouped[ $hash ] ) ) {
			$grouped[ $hash ] = array(
				'hash'     => $hash,
				'accepted' => 0,
				'rejected' => 0,
				'bytes'    => 0,
				'pi'       => 0,
				'expires'  => '',
				'expired'  => true,
			);
		}

		$expires  = (string) ( $row['expires'] ?? '' );
		$active   = ggaia_limits_seconds_remaining( $expires, $now ) > 0;
		$hits     = (int) ( $row['hits'] ?? 0 );
		$kind     = $parsed['kind'];
		$grouped[ $hash ][ $kind ] = $hits;

		if ( $active && ( '' === $grouped[ $hash ]['expires'] || $expires > $grouped[ $hash ]['expires'] ) ) {
			$grouped[ $hash ]['expires'] = $expires;
		}

		if ( $active ) {
			$grouped[ $hash ]['expired'] = false;
		}
	}

	foreach ( $grouped as $hash => $row ) {
		$ip = ggaia_limits_ip_for_hash( $hash );
		$grouped[ $hash ]['ip']           = $ip;
		$grouped[ $hash ]['ttl_seconds']  = $row['expired'] ? 0 : ggaia_limits_seconds_remaining( (string) $row['expires'], $now );
		$grouped[ $hash ]['search_label'] = '' !== $ip ? $ip : $hash;
	}

	return $grouped;
}

/**
 * Listed counter rows with search and pagination.
 *
 * @param string $search         Address substring.
 * @param int    $page           1-based page.
 * @param int    $per_page       Page size.
 * @param bool   $include_expired Include hashes whose counters have all expired.
 * @return array{rows:array<int,array<string,mixed>>,total:int,pages:int}
 */
function ggaia_limits_table_page( string $search, int $page, int $per_page, bool $include_expired ): array {
	global $wpdb;

	$table = ggaia_counters_table();
	$like  = array(
		$wpdb->esc_like( 'ggaia_entry_' ) . '%',
		$wpdb->esc_like( 'ggaia_entryfail_' ) . '%',
		$wpdb->esc_like( 'ggaia_bytes_' ) . '%',
		$wpdb->esc_like( 'ggaia_pi_' ) . '%',
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$raw = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT counter_key, hits, expires FROM {$table}
			WHERE counter_key LIKE %s OR counter_key LIKE %s OR counter_key LIKE %s OR counter_key LIKE %s",
			$like[0],
			$like[1],
			$like[2],
			$like[3]
		),
		ARRAY_A
	);

	$grouped = ggaia_limits_merge_counter_rows( is_array( $raw ) ? $raw : array() );
	$rows    = array_values( $grouped );

	if ( ! $include_expired ) {
		$rows = array_values(
			array_filter(
				$rows,
				static function ( array $row ): bool {
					return ! $row['expired'];
				}
			)
		);
	} else {
		$rows = array_values(
			array_filter(
				$rows,
				static function ( array $row ): bool {
					return (int) $row['accepted'] > 0 || (int) $row['rejected'] > 0 || (int) $row['bytes'] > 0 || (int) $row['pi'] > 0;
				}
			)
		);
	}

	if ( '' !== $search ) {
		$needle = strtolower( $search );

		$rows = array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $needle ): bool {
					return false !== strpos( strtolower( (string) $row['search_label'] ), $needle );
				}
			)
		);
	}

	usort(
		$rows,
		static function ( array $a, array $b ): int {
			if ( $a['expired'] !== $b['expired'] ) {
				return $a['expired'] ? 1 : -1;
			}

			return strcmp( (string) $b['expires'], (string) $a['expires'] );
		}
	);

	$total = count( $rows );
	$pages = max( 1, (int) ceil( $total / max( 1, $per_page ) ) );
	$page  = max( 1, min( $page, $pages ) );
	$slice = array_slice( $rows, ( $page - 1 ) * $per_page, $per_page );

	return array(
		'rows'  => $slice,
		'total' => $total,
		'pages' => $pages,
	);
}

/**
 * Clear every submission counter and the address index.
 *
 * @return int Addresses affected.
 */
function ggaia_clear_all_limits(): int {
	global $wpdb;

	$table = ggaia_counters_table();
	$like  = array(
		$wpdb->esc_like( 'ggaia_entry_' ) . '%',
		$wpdb->esc_like( 'ggaia_entryfail_' ) . '%',
		$wpdb->esc_like( 'ggaia_bytes_' ) . '%',
		$wpdb->esc_like( 'ggaia_pi_' ) . '%',
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$raw     = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT counter_key FROM {$table}
			WHERE counter_key LIKE %s OR counter_key LIKE %s OR counter_key LIKE %s OR counter_key LIKE %s",
			$like[0],
			$like[1],
			$like[2],
			$like[3]
		),
		ARRAY_A
	);
	$grouped = ggaia_limits_merge_counter_rows( is_array( $raw ) ? $raw : array() );
	$count   = count( $grouped );

	foreach ( array_keys( $grouped ) as $hash ) {
		ggaia_counter_delete( 'ggaia_entry_' . $hash );
		ggaia_counter_delete( 'ggaia_entryfail_' . $hash );
		ggaia_counter_delete( 'ggaia_bytes_' . $hash );
		ggaia_counter_delete( 'ggaia_pi_' . $hash );
	}

	update_option( 'ggaia_limiter_ips', array(), false );

	ggaia_audit( 'limits_cleared_all', 'ip', 0, '', (string) $count );

	return $count;
}

/**
 * Admin screen.
 */
function ggaia_limits_screen(): void {
	if ( ! current_user_can( GGAIA_ENTRY_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to manage submission limits.', 'ggaia' ) );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
	$search          = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$paged           = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
	$include_expired = isset( $_GET['expired'] ) && '1' === (string) wp_unslash( $_GET['expired'] );
	$cleared         = isset( $_GET['ggaia_cleared'] ) ? sanitize_text_field( wp_unslash( $_GET['ggaia_cleared'] ) ) : '';
	$cleared_all     = isset( $_GET['ggaia_cleared_all'] );
	// phpcs:enable

	$per_page   = 50;
	$page_data  = ggaia_limits_table_page( $search, $paged, $per_page, $include_expired );
	$rows       = $page_data['rows'];
	$total      = $page_data['total'];
	$pages      = $page_data['pages'];
	$paged      = min( $paged, $pages );
	$can_edit = current_user_can( 'manage_options' );
	$accepted = ggaia_entry_limit( 'entry_max_per_hour', GGAIA_ENTRY_MAX_PER_HOUR );
	$rejected = ggaia_entry_limit( 'entry_max_fails', GGAIA_ENTRY_MAX_FAILS );
	$megs     = ggaia_entry_limit( 'entry_bytes_mb', GGAIA_ENTRY_BYTES_MB );
	$pi_max   = GGAIA_PAYMENT_MAX_PER_HOUR;
	$stored   = get_option( 'ggaia_cycle', array() );
	$stored   = is_array( $stored ) ? $stored : array();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Submission limits', 'ggaia' ); ?></h1>
		<?php if ( $can_edit ) : ?>
			<?php settings_errors( 'ggaia_cycle' ); ?>
		<?php endif; ?>
		<p class="description">
			<?php esc_html_e( 'Per network address, per hour. Counters come from the database, not a short index, so a limited address stays visible until you clear it or the hour expires.', 'ggaia' ); ?>
		</p>

		<?php if ( '' !== $cleared ) : ?>
			<div class="notice notice-success is-dismissible"><p>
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

		<?php if ( $cleared_all ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All submission limits were cleared.', 'ggaia' ); ?></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Limit values', 'ggaia' ); ?></h2>
		<?php if ( $can_edit ) : ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'ggaia_cycle_group' ); ?>
				<table class="form-table" role="presentation">
					<tbody>
					<?php
					$limit_fields = array(
						'entry_max_per_hour' => array(
							__( 'Accepted submissions per hour', 'ggaia' ),
							GGAIA_ENTRY_MAX_PER_HOUR,
						),
						'entry_max_fails'    => array(
							__( 'Rejected attempts per hour', 'ggaia' ),
							GGAIA_ENTRY_MAX_FAILS,
						),
						'entry_bytes_mb'     => array(
							__( 'Upload volume per hour (MB)', 'ggaia' ),
							GGAIA_ENTRY_BYTES_MB,
						),
					);

					foreach ( $limit_fields as $key => $meta ) :
						$value = isset( $stored[ $key ] ) && (int) $stored[ $key ] > 0 ? (string) $stored[ $key ] : (string) $meta[1];
						?>
						<tr>
							<th scope="row"><label for="ggaia-limit-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $meta[0] ); ?></label></th>
							<td>
								<input
									type="number"
									class="small-text"
									id="ggaia-limit-<?php echo esc_attr( $key ); ?>"
									name="ggaia_cycle[<?php echo esc_attr( $key ); ?>]"
									value="<?php echo esc_attr( $value ); ?>"
									min="1"
								>
								<p class="description">
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: default from the theme constant. */
											__( 'Default when unset: %d.', 'ggaia' ),
											(int) $meta[1]
										)
									);
									?>
								</p>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Payment intents per hour', 'ggaia' ); ?></th>
						<td>
							<code><?php echo esc_html( (string) $pi_max ); ?></code>
							<p class="description"><?php esc_html_e( 'Fixed in code (GGAIA_PAYMENT_MAX_PER_HOUR). Shown here so operators can compare live payment-intent counters.', 'ggaia' ); ?></p>
						</td>
					</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save limits', 'ggaia' ) ); ?>
			</form>
		<?php else : ?>
			<ul>
				<li><?php echo esc_html( sprintf( /* translators: 1: current, 2: default. */ __( 'Accepted per hour: %1$d (default %2$d)', 'ggaia' ), $accepted, GGAIA_ENTRY_MAX_PER_HOUR ) ); ?></li>
				<li><?php echo esc_html( sprintf( /* translators: 1: current, 2: default. */ __( 'Rejected attempts per hour: %1$d (default %2$d)', 'ggaia' ), $rejected, GGAIA_ENTRY_MAX_FAILS ) ); ?></li>
				<li><?php echo esc_html( sprintf( /* translators: 1: current MB, 2: default MB. */ __( 'Upload volume per hour: %1$d MB (default %2$d MB)', 'ggaia' ), $megs, GGAIA_ENTRY_BYTES_MB ) ); ?></li>
				<li><?php echo esc_html( sprintf( /* translators: %d: max intents. */ __( 'Payment intents per hour: %d (code constant)', 'ggaia' ), $pi_max ) ); ?></li>
			</ul>
			<p class="description"><?php esc_html_e( 'Changing these values needs an administrator.', 'ggaia' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Live counters', 'ggaia' ); ?></h2>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:end">
			<input type="hidden" name="page" value="ggaia-limits">
			<label><?php esc_html_e( 'Search address', 'ggaia' ); ?>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" class="regular-text" placeholder="<?php esc_attr_e( '203.0.113.7', 'ggaia' ); ?>">
			</label>
			<label>
				<input type="checkbox" name="expired" value="1" <?php checked( $include_expired ); ?>>
				<?php esc_html_e( 'Include expired counters', 'ggaia' ); ?>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'ggaia' ); ?></button>
		</form>

		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Address', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Accepted', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Rejected', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Uploads', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Payment intents', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Resets in', 'ggaia' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'No counters match this filter.', 'ggaia' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$display_ip = '' !== (string) $row['ip']
						? (string) $row['ip']
						: sprintf(
							/* translators: %s: md5 hash prefix. */
							__( 'Unknown address (%s…)', 'ggaia' ),
							substr( (string) $row['hash'], 0, 8 )
						);
					$clear_ip   = '' !== (string) $row['ip'] ? (string) $row['ip'] : '';
					?>
					<tr>
						<td><?php echo esc_html( $display_ip ); ?></td>
						<td><?php echo esc_html( (string) (int) $row['accepted'] ); ?> <span class="description">/ <?php echo esc_html( (string) $accepted ); ?></span></td>
						<td><?php echo esc_html( (string) (int) $row['rejected'] ); ?> <span class="description">/ <?php echo esc_html( (string) $rejected ); ?></span></td>
						<td><?php echo esc_html( size_format( (float) $row['bytes'] ) ); ?> <span class="description">/ <?php echo esc_html( (string) $megs ); ?> MB</span></td>
						<td><?php echo esc_html( (string) (int) $row['pi'] ); ?> <span class="description">/ <?php echo esc_html( (string) $pi_max ); ?></span></td>
						<td><?php echo esc_html( ggaia_limits_format_ttl( (int) $row['ttl_seconds'] ) ); ?></td>
						<td>
							<?php if ( '' !== $clear_ip ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
									<input type="hidden" name="action" value="ggaia_clear_limits">
									<input type="hidden" name="ip" value="<?php echo esc_attr( $clear_ip ); ?>">
									<input type="hidden" name="redirect" value="limits">
									<?php wp_nonce_field( 'ggaia_clear_limits' ); ?>
									<button type="submit" class="button-link"><?php esc_html_e( 'Clear', 'ggaia' ); ?></button>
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
										'page'    => 'ggaia-limits',
										's'       => $search,
										'expired' => $include_expired ? '1' : '',
										'paged'   => '%#%',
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
						sprintf(
							/* translators: %s: count. */
							_n( '%s address', '%s addresses', $total, 'ggaia' ),
							number_format_i18n( $total )
						)
					);
					?>
				</span>
			</div></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Clear limits', 'ggaia' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:12px">
			<input type="hidden" name="action" value="ggaia_clear_limits">
			<input type="hidden" name="redirect" value="limits">
			<?php wp_nonce_field( 'ggaia_clear_limits' ); ?>
			<label><?php esc_html_e( 'Address', 'ggaia' ); ?>
				<input type="text" name="ip" class="regular-text" placeholder="203.0.113.7" required>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Clear limits for this address', 'ggaia' ); ?></button>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Clear every submission counter for every address?', 'ggaia' ) ); ?>');">
			<input type="hidden" name="action" value="ggaia_clear_all_limits">
			<?php wp_nonce_field( 'ggaia_clear_all_limits' ); ?>
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Clear all limits', 'ggaia' ); ?></button>
		</form>
		<p class="description"><?php esc_html_e( 'Every clear is written to the activity log.', 'ggaia' ); ?></p>
	</div>
	<?php
}

add_action( 'admin_post_ggaia_clear_limits', 'ggaia_handle_clear_limits' );
add_action( 'admin_post_ggaia_clear_all_limits', 'ggaia_handle_clear_all_limits' );

/**
 * Redirect target after a clear action.
 *
 * @return string Admin URL.
 */
function ggaia_limits_clear_redirect(): string {
	$to = isset( $_POST['redirect'] ) ? sanitize_key( wp_unslash( $_POST['redirect'] ) ) : 'entries';

	if ( 'limits' === $to ) {
		return admin_url( 'admin.php?page=ggaia-limits' );
	}

	return admin_url( 'admin.php?page=ggaia-entries' );
}

/**
 * Clear one address's counters from the limits screen (or Entries legacy redirect).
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
				'ggaia_cleared' => rawurlencode( $cleared ? $ip : '' ),
			),
			ggaia_limits_clear_redirect()
		)
	);
	exit;
}

/**
 * Clear every counter after explicit confirmation.
 */
function ggaia_handle_clear_all_limits(): void {
	if ( ! is_user_logged_in() || ! current_user_can( GGAIA_ENTRY_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'ggaia' ), 403 );
	}

	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
		wp_die( esc_html__( 'Invalid request method.', 'ggaia' ), 405 );
	}

	check_admin_referer( 'ggaia_clear_all_limits' );

	ggaia_clear_all_limits();

	wp_safe_redirect( admin_url( 'admin.php?page=ggaia-limits&ggaia_cleared_all=1' ) );
	exit;
}

/**
 * Short pointer on the Entries list.
 */
function ggaia_limits_entries_pointer(): void {
	$url = admin_url( 'admin.php?page=ggaia-limits' );
	?>
	<p>
		<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Submission limits', 'ggaia' ); ?></a>
		<span class="description">
			<?php esc_html_e( '— view live counters, change limits, or clear a blocked address.', 'ggaia' ); ?>
		</span>
	</p>
	<?php
}