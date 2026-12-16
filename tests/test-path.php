<?php
/**
 * Private entries path reachability.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_path_is_web_reachable' ) ) {
	require_once GGAIA_DIR . '/inc/security.php';
	require_once GGAIA_DIR . '/inc/submissions.php';
}

test(
	'path: a path inside ABSPATH is web-reachable',
	static function () {
		assert_true( ggaia_path_is_web_reachable( ABSPATH . 'wp-content/ggaia-entries' ) );
	}
);

test(
	'path: a path outside ABSPATH and document root is private',
	static function () {
		$outside = sys_get_temp_dir() . '/ggaia-private-entries-test-' . getmypid();
		assert_false( ggaia_path_is_web_reachable( $outside ) );
	}
);

test(
	'path: DOCUMENT_ROOT also counts as web-reachable',
	static function () {
		$_SERVER['DOCUMENT_ROOT'] = sys_get_temp_dir() . '/ggaia-docroot-' . getmypid();
		wp_mkdir_p( $_SERVER['DOCUMENT_ROOT'] );
		$inside = $_SERVER['DOCUMENT_ROOT'] . '/nested/entries';
		assert_true( ggaia_path_is_web_reachable( $inside ) );
		unset( $_SERVER['DOCUMENT_ROOT'] );
	}
);
