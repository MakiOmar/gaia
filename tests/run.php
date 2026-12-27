<?php
/**
 * The test runner. Plain PHP, no composer, no WordPress.
 *
 *   php tests/run.php
 *
 * Prints one line per test, then a count, and exits non-zero if anything failed.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

// Command line only: these files are inside the theme and must not answer a URL.
if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 404 );
	exit;
}

require_once __DIR__ . '/wp-stubs.php';

require_once GGAIA_DIR . '/inc/queries.php';
require_once GGAIA_DIR . '/inc/cycle.php';
require_once GGAIA_DIR . '/inc/entry.php';
require_once GGAIA_DIR . '/inc/taxonomies.php';
require_once GGAIA_DIR . '/inc/rewrite.php';

$GLOBALS['ggaia_results'] = array( 'pass' => 0, 'fail' => 0, 'names' => array() );

/**
 * Run one named test.
 */
function test( string $name, callable $fn ): void {
	$GLOBALS['ggaia_results']['names'][] = $name;

	try {
		$fn();
		$GLOBALS['ggaia_results']['pass']++;
		printf( "pass  %s\n", $name );
	} catch ( Throwable $e ) {
		$GLOBALS['ggaia_results']['fail']++;
		printf( "FAIL  %s — %s\n", $name, $e->getMessage() );
	}
}

function assert_same( $expected, $actual, string $what = '' ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException(
			sprintf(
				'%sexpected %s, got %s',
				'' === $what ? '' : $what . ': ',
				var_export( $expected, true ),
				var_export( $actual, true )
			)
		);
	}
}

function assert_true( $value, string $what = '' ): void {
	assert_same( true, $value, $what );
}

function assert_false( $value, string $what = '' ): void {
	assert_same( false, $value, $what );
}

function assert_contains( string $needle, string $haystack, string $what = '' ): void {
	if ( false === strpos( $haystack, $needle ) ) {
		throw new RuntimeException( sprintf( '%sexpected to find %s in %s', '' === $what ? '' : $what . ': ', var_export( $needle, true ), var_export( $haystack, true ) ) );
	}
}

/**
 * Reset the stubbed state between tests.
 */
function stub_reset( array $options = array() ): void {
	$GLOBALS['ggaia_stub']['options']      = $options;
	$GLOBALS['ggaia_stub']['posts']        = array();
	$GLOBALS['ggaia_stub']['meta']         = array();
	$GLOBALS['ggaia_stub']['terms']        = array();
	$GLOBALS['ggaia_stub']['mail']         = array();
	$GLOBALS['ggaia_stub']['mail_fail']    = false;
	$GLOBALS['ggaia_stub']['security_log'] = array();
	$GLOBALS['ggaia_request_cache']        = array();
}

foreach ( glob( __DIR__ . '/test-*.php' ) as $file ) {
	require_once $file;
}

$results = $GLOBALS['ggaia_results'];
$total   = $results['pass'] + $results['fail'];

printf( "\n%d tests, %d passed, %d failed\n", $total, $results['pass'], $results['fail'] );

exit( $results['fail'] > 0 ? 1 : 0 );
