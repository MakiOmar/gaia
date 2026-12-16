<?php
/**
 * Small template helpers.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Public URL of a file inside the theme's assets directory.
 *
 * @param string $path Path relative to assets/, for example "img/weave.svg".
 * @return string
 */
function ggaia_asset( string $path ): string {
	return GGAIA_URI . '/assets/' . ltrim( $path, '/' );
}

/**
 * Cache-busting version for one asset: its modification time, so a changed file
 * always gets a new URL, falling back to the theme version when the file is missing.
 *
 * @param string $path Path relative to assets/.
 * @return string
 */
function ggaia_asset_version( string $path ): string {
	$file = GGAIA_DIR . '/assets/' . ltrim( $path, '/' );

	return is_readable( $file ) ? (string) filemtime( $file ) : GGAIA_VERSION;
}

/**
 * The lead paragraph for a page, when the editor wrote an excerpt.
 *
 * @return string
 */
function ggaia_page_lead(): string {
	if ( is_singular() && has_excerpt() ) {
		return get_the_excerpt();
	}

	return '';
}

/**
 * Whether a URL points at the current request, used by the no-menu fallback.
 *
 * @param string $url URL to test.
 * @return bool
 */
function ggaia_is_current_url( string $url ): bool {
	$path = wp_parse_url( $url, PHP_URL_PATH );
	$path = $path ? untrailingslashit( $path ) : '';
	$here = untrailingslashit( (string) wp_parse_url( home_url( add_query_arg( array() ) ), PHP_URL_PATH ) );

	return '' !== $path && $path === $here;
}
