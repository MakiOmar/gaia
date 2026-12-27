<?php
/**
 * Submission limit helpers (pure parsing and TTL).
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_limits_parse_counter_key' ) ) {
	require_once GGAIA_DIR . '/inc/limits.php';
}

test(
	'limits: parse accepted counter key',
	static function () {
		$parsed = ggaia_limits_parse_counter_key( 'ggaia_entry_' . md5( '203.0.113.7' ) );
		assert_true( is_array( $parsed ) );
		assert_same( 'accepted', $parsed['kind'] );
		assert_same( 32, strlen( $parsed['hash'] ) );
	}
);

test(
	'limits: merge rows per hash',
	static function () {
		$hash = md5( '203.0.113.7' );
		$exp  = gmdate( 'Y-m-d H:i:s', time() + 3600 );
		$rows = array(
			array(
				'counter_key' => 'ggaia_entry_' . $hash,
				'hits'        => 3,
				'expires'     => $exp,
			),
			array(
				'counter_key' => 'ggaia_bytes_' . $hash,
				'hits'        => 1024,
				'expires'     => $exp,
			),
		);

		$merged = ggaia_limits_merge_counter_rows( $rows );
		assert_true( isset( $merged[ $hash ] ) );
		assert_same( 3, $merged[ $hash ]['accepted'] );
		assert_same( 1024, $merged[ $hash ]['bytes'] );
		assert_false( $merged[ $hash ]['expired'] );
	}
);

test(
	'limits: seconds remaining drops after expiry',
	static function () {
		$past = gmdate( 'Y-m-d H:i:s', time() - 10 );
		assert_same( 0, ggaia_limits_seconds_remaining( $past, time() ) );
		$future = gmdate( 'Y-m-d H:i:s', time() + 90 );
		assert_true( ggaia_limits_seconds_remaining( $future, time() ) >= 89 );
	}
);