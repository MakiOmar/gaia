<?php
/**
 * Login rate limiter behaviour.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_login_rate_limit' ) ) {
	require_once GGAIA_DIR . '/inc/security.php';
}

/**
 * Point the stubbed client IP at a fixed address for one test.
 *
 * @param string $ip Address.
 */
function ggaia_test_set_ip( string $ip ): void {
	$_SERVER['REMOTE_ADDR'] = $ip;
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['PHP_AUTH_USER'] );
	$GLOBALS['ggaia_login_blocked'] = false;
}

test(
	'login: rate limiter is registered on authenticate at priority 1',
	static function () {
		$priorities = ggaia_stub_filter_priorities( 'authenticate', 'ggaia_login_rate_limit' );
		assert_true( in_array( 1, $priorities, true ) );
	}
);

test(
	'login: five failures from one address block that address',
	static function () {
		stub_reset();
		ggaia_test_set_ip( '203.0.113.10' );

		for ( $i = 0; $i < GGAIA_LOGIN_MAX_ATTEMPTS; $i++ ) {
			ggaia_count_login_failure( 'admin' );
		}

		$result = ggaia_login_rate_limit( null, 'admin', 'correct-password' );
		assert_true( is_wp_error( $result ) );
		assert_same( 'ggaia_rate_limited', $result->get_error_code() );
	}
);

test(
	'login: username failures from one address do not block another address',
	static function () {
		stub_reset();
		ggaia_test_set_ip( '203.0.113.10' );

		for ( $i = 0; $i < GGAIA_LOGIN_MAX_ATTEMPTS; $i++ ) {
			ggaia_count_login_failure( 'admin' );
		}

		ggaia_test_set_ip( '198.51.100.20' );
		$result = ggaia_login_rate_limit( null, 'admin', 'correct-password' );
		assert_false( is_wp_error( $result ) );
		assert_same( null, $result );
	}
);

test(
	'login: refused attempts while blocked do not extend the counter',
	static function () {
		stub_reset();
		ggaia_test_set_ip( '203.0.113.30' );

		for ( $i = 0; $i < GGAIA_LOGIN_MAX_ATTEMPTS; $i++ ) {
			ggaia_count_login_failure( 'editor' );
		}

		$ip_key   = ggaia_login_key( 'ip', '203.0.113.30' );
		$user_key = ggaia_login_user_key( 'editor', '203.0.113.30' );
		assert_same( GGAIA_LOGIN_MAX_ATTEMPTS, (int) get_transient( $ip_key ) );
		assert_same( GGAIA_LOGIN_MAX_ATTEMPTS, (int) get_transient( $user_key ) );

		$GLOBALS['ggaia_login_blocked'] = true;
		ggaia_count_login_failure( 'editor' );
		ggaia_count_login_failure( 'editor' );

		assert_same( GGAIA_LOGIN_MAX_ATTEMPTS, (int) get_transient( $ip_key ) );
		assert_same( GGAIA_LOGIN_MAX_ATTEMPTS, (int) get_transient( $user_key ) );
	}
);

test(
	'login: user key is scoped to username and IP together',
	static function () {
		$key_a = ggaia_login_user_key( 'Admin', '1.2.3.4' );
		$key_b = ggaia_login_user_key( 'admin', '1.2.3.4' );
		$key_c = ggaia_login_user_key( 'admin', '5.6.7.8' );

		assert_same( $key_a, $key_b );
		assert_false( $key_a === $key_c );
	}
);
