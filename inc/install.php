<?php
/**
 * Schema upgrades.
 *
 * A theme has no activation hook that runs when the files are replaced, so the
 * schema work is keyed to a version option and runs once on the first request
 * after GGAIA_SCHEMA_VERSION changes.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ggaia_maybe_upgrade_schema', 20 );

/**
 * Seed terms and flush rewrites once per schema version.
 */
function ggaia_maybe_upgrade_schema(): void {
	$schema_done = GGAIA_SCHEMA_VERSION === get_option( 'ggaia_schema_version' );
	$routes_done = GGAIA_ROUTES_VERSION === get_option( 'ggaia_routes_version' );

	if ( $schema_done && $routes_done ) {
		return;
	}

	ggaia_seed_terms();

	// The winner permalink carries %cycle%, so the rules have to be rebuilt after registration.
	flush_rewrite_rules( false );

	update_option( 'ggaia_schema_version', GGAIA_SCHEMA_VERSION, false );
	update_option( 'ggaia_routes_version', GGAIA_ROUTES_VERSION, false );
}
