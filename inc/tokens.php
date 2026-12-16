<?php
/**
 * Design tokens.
 *
 * tokens.json is the single source of truth. tools/build-tokens.mjs turns it into
 * three artefacts: assets/css/tokens.css (custom properties), theme.json (editor
 * presets) and inc/tokens.generated.php (this file's data). Templates read tokens
 * through ggaia_token() so a colour or a measure is never typed twice.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

/**
 * All design tokens.
 *
 * @return array<string, array<string, string>>
 */
function ggaia_tokens(): array {
	static $tokens = null;

	if ( null === $tokens ) {
		$file   = GGAIA_DIR . '/inc/tokens.generated.php';
		$tokens = is_readable( $file ) ? require $file : array();
	}

	return $tokens;
}

/**
 * One token by dotted path, for example ggaia_token( 'color.ink' ).
 *
 * @param string $path     Dotted path inside tokens.json.
 * @param string $fallback Value when the path is missing.
 * @return string
 */
function ggaia_token( string $path, string $fallback = '' ): string {
	$value = ggaia_tokens();

	foreach ( explode( '.', $path ) as $key ) {
		if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
			return $fallback;
		}
		$value = $value[ $key ];
	}

	return is_scalar( $value ) ? (string) $value : $fallback;
}
