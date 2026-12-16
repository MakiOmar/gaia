<?php
/**
 * Login rate limiter registration.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_login_rate_limit' ) ) {
	require_once GGAIA_DIR . '/inc/security.php';
}

test(
	'login: rate limiter is registered on authenticate at priority 1',
	static function () {
		$priorities = ggaia_stub_filter_priorities( 'authenticate', 'ggaia_login_rate_limit' );
		assert_true( in_array( 1, $priorities, true ) );
	}
);
