<?php
/**
 * The activity log: who changed a fee, a date, an entry or a page, and what it
 * was before.
 *
 * One table, one writer, one read-only screen. The log is written from the hooks
 * that own each change, so it records what actually happened rather than what a
 * screen said it would do.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

const GGAIA_AUDIT_DB_VERSION = '1';
const GGAIA_AUDIT_CAP        = 'ggaia_view_audit';

/**
 * The log table.
 *
 * @return string
 */
function ggaia_audit_table(): string {
	global $wpdb;

	return $wpdb->prefix . 'ggaia_audit';
}

add_action( 'admin_init', 'ggaia_maybe_install_audit', 5 );

/**
 * Create the table and grant the capability once.
 */
function ggaia_maybe_install_audit(): void {
	if ( GGAIA_AUDIT_DB_VERSION === get_option( 'ggaia_audit_db' ) ) {
		return;
	}

	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = ggaia_audit_table();
	$charset = $wpdb->get_charset_collate();

	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_login varchar(60) NOT NULL DEFAULT '',
			action varchar(60) NOT NULL DEFAULT '',
			object_type varchar(40) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			before_value longtext NOT NULL,
			after_value longtext NOT NULL,
			ip_hash char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY object_type (object_type, object_id),
			KEY user_id (user_id)
		) {$charset};"
	);

	update_option( 'ggaia_audit_db', GGAIA_AUDIT_DB_VERSION );

	$role = get_role( 'administrator' );

	if ( $role && ! $role->has_cap( GGAIA_AUDIT_CAP ) ) {
		$role->add_cap( GGAIA_AUDIT_CAP );
	}
}

/**
 * Write one row. Never throws, never blocks the change it describes.
 *
 * @param string $action      What happened, for example fee_changed.
 * @param string $object_type What it happened to.
 * @param int    $object_id   Object id.
 * @param mixed  $before      Value before.
 * @param mixed  $after       Value after.
 */
function ggaia_audit( string $action, string $object_type, int $object_id, $before = '', $after = '' ): void {
	global $wpdb;

	$user = wp_get_current_user();

	$encode = static function ( $value ): string {
		if ( is_scalar( $value ) || null === $value ) {
			return (string) $value;
		}

		return (string) wp_json_encode( $value );
	};

	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		ggaia_audit_table(),
		array(
			'created_at'   => current_time( 'mysql' ),
			'user_id'      => (int) $user->ID,
			'user_login'   => (string) $user->user_login,
			'action'       => substr( $action, 0, 60 ),
			'object_type'  => substr( $object_type, 0, 40 ),
			'object_id'    => $object_id,
			'before_value' => $encode( $before ),
			'after_value'  => $encode( $after ),
			'ip_hash'      => hash( 'sha256', ggaia_client_ip() . wp_salt( 'auth' ) ),
		),
		array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
	);
}

add_action( 'update_option_ggaia_cycle', 'ggaia_audit_cycle_change', 10, 2 );

/**
 * The cycle settings: log each key that actually changed, with both values.
 *
 * @param mixed $old Old value.
 * @param mixed $new New value.
 */
function ggaia_audit_cycle_change( $old, $new ): void {
	$old = is_array( $old ) ? $old : array();
	$new = is_array( $new ) ? $new : array();

	foreach ( $new as $key => $value ) {
		$before = $old[ $key ] ?? '';

		if ( (string) $before === (string) $value ) {
			continue;
		}

		ggaia_audit( 'setting_changed', 'ggaia_cycle', 0, $key . ': ' . $before, $key . ': ' . $value );
	}
}

add_action( 'post_updated', 'ggaia_audit_post_change', 10, 3 );

/**
 * Key dates and pages: log the fields that matter, not every save.
 *
 * @param int     $post_id     Post id.
 * @param WP_Post $post_after  After.
 * @param WP_Post $post_before Before.
 */
function ggaia_audit_post_change( int $post_id, $post_after, $post_before ): void {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	$type = (string) $post_after->post_type;

	if ( 'key_date' === $type ) {
		ggaia_audit(
			'key_date_saved',
			'key_date',
			$post_id,
			$post_before->post_title . ' · ' . (string) get_post_meta( $post_id, 'date', true ),
			$post_after->post_title . ' · ' . (string) get_post_meta( $post_id, 'date', true )
		);

		return;
	}

	if ( 'page' === $type || 'winner' === $type ) {
		if ( $post_before->post_title !== $post_after->post_title || $post_before->post_status !== $post_after->post_status ) {
			ggaia_audit(
				'content_saved',
				$type,
				$post_id,
				$post_before->post_title . ' (' . $post_before->post_status . ')',
				$post_after->post_title . ' (' . $post_after->post_status . ')'
			);
		}
	}
}

add_action( 'before_delete_post', 'ggaia_audit_post_delete', 10, 2 );

/**
 * A post deleted for good.
 *
 * @param int    $post_id Post id.
 * @param WP_Post $post   Post.
 */
function ggaia_audit_post_delete( int $post_id, $post = null ): void {
	if ( ! $post || in_array( $post->post_type, array( 'revision', 'nav_menu_item' ), true ) ) {
		return;
	}

	ggaia_audit( 'post_deleted', (string) $post->post_type, $post_id, (string) $post->post_title, '' );
}

add_action( 'admin_menu', 'ggaia_audit_menu' );

/**
 * Entries → Activity log.
 */
function ggaia_audit_menu(): void {
	add_submenu_page(
		'ggaia-entries',
		__( 'Activity log', 'ggaia' ),
		__( 'Activity log', 'ggaia' ),
		GGAIA_AUDIT_CAP,
		'ggaia-audit',
		'ggaia_audit_screen'
	);
}

/**
 * Read-only list, filterable by user and object type.
 */
function ggaia_audit_screen(): void {
	if ( ! current_user_can( GGAIA_AUDIT_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to see the activity log.', 'ggaia' ) );
	}

	global $wpdb;

	$table = ggaia_audit_table();

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
	$user   = isset( $_GET['audit_user'] ) ? absint( $_GET['audit_user'] ) : 0;
	$object = isset( $_GET['audit_object'] ) ? sanitize_key( wp_unslash( $_GET['audit_object'] ) ) : '';
	// phpcs:enable

	$where = 'WHERE 1=1';
	$args  = array();

	if ( $user ) {
		$where .= ' AND user_id = %d';
		$args[] = $user;
	}

	if ( '' !== $object ) {
		$where .= ' AND object_type = %s';
		$args[] = $object;
	}

	$sql  = "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT 300";
	$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB

	$users   = $wpdb->get_results( "SELECT DISTINCT user_id, user_login FROM {$table} WHERE user_id > 0 ORDER BY user_login", ARRAY_A ); // phpcs:ignore WordPress.DB
	$objects = $wpdb->get_col( "SELECT DISTINCT object_type FROM {$table} ORDER BY object_type" ); // phpcs:ignore WordPress.DB
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Activity log', 'ggaia' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Every recorded change to fees, dates, entries and content, with who made it and what it was before.', 'ggaia' ); ?></p>
		<form method="get">
			<input type="hidden" name="page" value="ggaia-audit">
			<select name="audit_user">
				<option value="0"><?php esc_html_e( 'All users', 'ggaia' ); ?></option>
				<?php foreach ( (array) $users as $row ) : ?>
					<option value="<?php echo esc_attr( (string) $row['user_id'] ); ?>" <?php selected( $user, (int) $row['user_id'] ); ?>><?php echo esc_html( (string) $row['user_login'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="audit_object">
				<option value=""><?php esc_html_e( 'All objects', 'ggaia' ); ?></option>
				<?php foreach ( (array) $objects as $type ) : ?>
					<option value="<?php echo esc_attr( (string) $type ); ?>" <?php selected( $object, (string) $type ); ?>><?php echo esc_html( (string) $type ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'ggaia' ), 'secondary', '', false ); ?>
		</form>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'When', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'User', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Action', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Object', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'Before', 'ggaia' ); ?></th>
					<th><?php esc_html_e( 'After', 'ggaia' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'Nothing recorded yet.', 'ggaia' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
						<td><?php echo esc_html( '' !== (string) $row['user_login'] ? (string) $row['user_login'] : '—' ); ?></td>
						<td><?php echo esc_html( (string) $row['action'] ); ?></td>
						<td><?php echo esc_html( (string) $row['object_type'] . ( (int) $row['object_id'] ? ' #' . (int) $row['object_id'] : '' ) ); ?></td>
						<td><?php echo esc_html( (string) $row['before_value'] ); ?></td>
						<td><?php echo esc_html( (string) $row['after_value'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}
