<?php
/**
 * Client IP trust and proxy allowlist.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_client_ip_from' ) ) {
	require_once GGAIA_DIR . '/inc/security.php';
}

test(
	'ip: empty allowlist ignores X-Forwarded-For',
	static function () {
		$ip = ggaia_client_ip_from( '127.0.0.1', '203.0.113.7', '', array() );
		assert_same( '127.0.0.1', $ip );
	}
);

test(
	'ip: trusted proxy walks X-Forwarded-For from the right',
	static function () {
		$ip = ggaia_client_ip_from( '203.0.113.1', '198.51.100.9, 203.0.113.7', '', array( '203.0.113.1' ) );
		assert_same( '203.0.113.7', $ip );
	}
);

test(
	'ip: trusted hops in the chain are skipped',
	static function () {
		$ip = ggaia_client_ip_from(
			'203.0.113.1',
			'198.51.100.9, 203.0.113.7',
			'',
			array( '203.0.113.1', '203.0.113.7' )
		);
		assert_same( '198.51.100.9', $ip );
	}
);

test(
	'ip: CIDR allowlist matches',
	static function () {
		assert_true( ggaia_ip_in_rule( '10.1.2.3', '10.0.0.0/8' ) );
		assert_false( ggaia_ip_in_rule( '11.1.2.3', '10.0.0.0/8' ) );
	}
);

test(
	'ip: CF-Connecting-IP is a fallback when XFF is empty',
	static function () {
		$ip = ggaia_client_ip_from( '203.0.113.1', '', '198.51.100.44', array( '203.0.113.1' ) );
		assert_same( '198.51.100.44', $ip );
	}
);

test(
	'ip: forged left-hand XFF is not used when the peer is untrusted',
	static function () {
		$ip = ggaia_client_ip_from( '198.51.100.1', '203.0.113.9, 198.51.100.1', '', array() );
		assert_same( '198.51.100.1', $ip );
	}
);